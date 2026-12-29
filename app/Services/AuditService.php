<?php
/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */


declare(strict_types=1);

namespace Socly\Services;

use Socly\Core\Database;

final class AuditService
{
    /**
     * Job currently running as a periodic operation (null on ordinary requests). While it is set,
     * every row written goes out with `actor_label = cron:<job>`: the activity log names the job
     * (“Cron: …”) instead of the anonymous “Sistema” actor.
     */
    private static ?string $cronJob = null;

    /** Whether audit_logs has the actor_label column (migrations may not have run yet on CLI). */
    private static ?bool $actorLabelColumn = null;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Runs $callback marking every audit row it writes as produced by the periodic job $job.
     * The previous context is restored even when the job throws.
     */
    public static function runAsCron(string $job, callable $callback): mixed
    {
        $previous = self::$cronJob;
        self::$cronJob = $job;
        try {
            return $callback();
        } finally {
            self::$cronJob = $previous;
        }
    }

    public function log(
        string $action,
        string $entityType,
        int|string|null $entityId = null,
        mixed $before = null,
        mixed $after = null,
        ?string $ip = null
    ): void {
        // Add-ons may pass the numeric id of the row they changed: the audit column stores text.
        $entityId = $entityId === null ? null : (string) $entityId;
        $userId = auth_user()['id'] ?? null;
        if ($userId !== null) {
            $alive = $this->db->fetch('SELECT id FROM users WHERE id = :id LIMIT 1', ['id' => (int) $userId]);
            if (!$alive) {
                $userId = null;
            }
        }
        $payload = [
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_json' => $before === null ? null : json_encode($this->redact($before), JSON_UNESCAPED_UNICODE),
            'after_json' => $after === null ? null : json_encode($this->redact($after), JSON_UNESCAPED_UNICODE),
            'ip' => $ip,
        ];
        if ($this->actorLabelSupported()) {
            $payload['actor_label'] = self::$cronJob !== null ? 'cron:' . self::$cronJob : null;
        }
        $this->db->insert('audit_logs', $payload);
        $this->forwardToWorkflow($action, $entityType, $entityId, $before, $after, $ip);
    }

    /**
     * A CLI process can write before any HTTP request ran the migrations: without the column the
     * entry is still stored, simply with the user-based actor.
     */
    private function actorLabelSupported(): bool
    {
        if (self::$actorLabelColumn === null) {
            try {
                $row = $this->db->fetch(
                    "SELECT COUNT(*) AS c FROM information_schema.columns
                     WHERE table_schema = DATABASE() AND table_name = 'audit_logs' AND column_name = 'actor_label'"
                );
                self::$actorLabelColumn = (int) ($row['c'] ?? 0) > 0;
            } catch (\Throwable) {
                self::$actorLabelColumn = false;
            }
        }

        return self::$actorLabelColumn;
    }

    /**
     * An audit row is also a domain event: Workflow can send an email for the actions listed in
     * WorkflowService::auditEventMap() (core and enabled plugins). Never break the write.
     */
    private function forwardToWorkflow(
        string $action,
        string $entityType,
        ?string $entityId,
        mixed $before,
        mixed $after,
        ?string $ip
    ): void {
        if (str_starts_with($action, 'workflow.')) {
            return;
        }
        try {
            if (!function_exists('app') || !app()->isInstalled()) {
                return;
            }
            app(WorkflowService::class)->dispatchAudit($action, $entityType, $entityId, $before, $after, $ip);
        } catch (\Throwable) {
            // A mail/workflow failure must never undo an audit entry (or the business write).
        }
    }

    /**
     * Paginated audit trail: “who did what, when”.
     *
     * @param array<string,mixed> $filters
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int,per_page:int,filters:array<string,string>}
     */
    public function search(array $filters, int $page = 1, int $perPage = 50): array
    {
        $filters = $this->normalizeFilters($filters);
        $perPage = max(1, min(200, $perPage));
        [$where, $params] = $this->whereClause($filters);
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countRow = $this->db->fetch(
            'SELECT COUNT(*) AS total FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id' . $whereSql,
            $params
        );
        $total = (int) ($countRow['total'] ?? 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $actorSelect = $this->actorLabelSupported() ? 'a.actor_label, ' : 'NULL AS actor_label, ';
        $rows = $this->db->fetchAll(
            'SELECT a.id, a.created_at, a.action, a.entity_type, a.entity_id, a.ip, a.user_id, '
            . $actorSelect
            . ' SUBSTR(a.before_json, 1, 4000) AS before_json, SUBSTR(a.after_json, 1, 4000) AS after_json,'
            . ' u.name, u.first_name, u.last_name, u.email'
            . ' FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id'
            . $whereSql
            . ' ORDER BY a.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        foreach ($rows as $index => $row) {
            $rows[$index]['actor'] = $this->actorLabel($row);
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
            'filters' => $filters,
        ];
    }

    /**
     * Values for the filter selects: only actors/areas actually present in the log.
     *
     * @return array{users:list<array{id:string,label:string}>,entities:list<string>}
     */
    public function filterOptions(): array
    {
        $users = [];
        $rows = $this->db->fetchAll(
            "SELECT u.id, u.name, u.first_name, u.last_name, u.email
             FROM users u
             WHERE EXISTS (SELECT 1 FROM audit_logs a WHERE a.user_id = u.id)
             ORDER BY COALESCE(NULLIF(u.name, ''), NULLIF(CONCAT_WS(' ', u.first_name, u.last_name), ''), u.email)"
        );
        foreach ($rows as $row) {
            $users[] = ['id' => (string) (int) $row['id'], 'label' => $this->actorLabel($row)];
        }
        $systemRow = $this->db->fetch('SELECT COUNT(*) AS total FROM audit_logs WHERE user_id IS NULL');
        if ((int) ($systemRow['total'] ?? 0) > 0) {
            // “system” = operations without a session (login failures, install, demo seed).
            $users[] = ['id' => 'system', 'label' => ''];
        }
        $cronRow = $this->actorLabelSupported()
            ? $this->db->fetch("SELECT COUNT(*) AS total FROM audit_logs WHERE actor_label LIKE 'cron:%'")
            : ['total' => 0];
        if ((int) ($cronRow['total'] ?? 0) > 0) {
            // Periodic jobs: one filter of their own, so they don't hide inside “Sistema”.
            $users[] = ['id' => 'cron', 'label' => ''];
        }

        $entities = [];
        foreach ($this->db->fetchAll('SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type') as $row) {
            $entity = trim((string) ($row['entity_type'] ?? ''));
            if ($entity !== '') {
                $entities[] = $entity;
            }
        }

        return ['users' => $users, 'entities' => $entities];
    }

    /**
     * Header counters of the audit screen.
     *
     * @return array{total:int,today:int,week:int,actors:int}
     */
    public function summary(): array
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(a.created_at >= CURDATE()), 0) AS today,
                    COALESCE(SUM(a.created_at >= :week_ago), 0) AS week,
                    COUNT(DISTINCT a.user_id) AS actors
             FROM audit_logs a',
            ['week_ago' => date('Y-m-d H:i:s', time() - 7 * 86400)]
        );

        return [
            'total' => (int) ($row['total'] ?? 0),
            'today' => (int) ($row['today'] ?? 0),
            'week' => (int) ($row['week'] ?? 0),
            'actors' => (int) ($row['actors'] ?? 0),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{q:string,user_id:string,entity_type:string,date_from:string,date_to:string}
     */
    private function normalizeFilters(array $filters): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        if (mb_strlen($q) > 120) {
            $q = mb_substr($q, 0, 120);
        }
        $userId = trim((string) ($filters['user_id'] ?? ''));
        if (!in_array($userId, ['', 'system', 'cron'], true)
            && (!ctype_digit($userId) || (int) $userId < 1)
        ) {
            $userId = '';
        }
        $entityType = trim((string) ($filters['entity_type'] ?? ''));
        if (mb_strlen($entityType) > 100) {
            $entityType = '';
        }

        return [
            'q' => $q,
            'user_id' => $userId,
            'entity_type' => $entityType,
            'date_from' => $this->normalizeDate($filters['date_from'] ?? null),
            'date_to' => $this->normalizeDate($filters['date_to'] ?? null),
        ];
    }

    /**
     * @param array<string,string> $filters
     * @return array{0:list<string>,1:array<string,string>}
     */
    private function whereClause(array $filters): array
    {
        $where = [];
        $params = [];
        $hasActorLabel = $this->actorLabelSupported();
        if ($filters['q'] !== '') {
            $like = '%' . $this->escapeLike($filters['q']) . '%';
            $where[] = "(a.action LIKE :q_action OR a.entity_type LIKE :q_entity"
                . " OR a.entity_id LIKE :q_id OR a.ip LIKE :q_ip"
                . ($hasActorLabel ? " OR a.actor_label LIKE :q_actor" : '')
                . " OR CONCAT_WS(' ', u.first_name, u.last_name, u.name, u.email) LIKE :q_user)";
            $params['q_action'] = $like;
            $params['q_entity'] = $like;
            $params['q_id'] = $like;
            $params['q_ip'] = $like;
            if ($hasActorLabel) {
                $params['q_actor'] = $like;
            }
            $params['q_user'] = $like;
        }
        if ($filters['user_id'] === 'system') {
            // Everything without a session, except the periodic jobs (they have their own filter).
            $where[] = $hasActorLabel
                ? "a.user_id IS NULL AND (a.actor_label IS NULL OR a.actor_label = '')"
                : 'a.user_id IS NULL';
        } elseif ($filters['user_id'] === 'cron') {
            $where[] = $hasActorLabel ? "a.actor_label LIKE 'cron:%'" : '1 = 0';
        } elseif ($filters['user_id'] !== '') {
            $where[] = 'a.user_id = :user_id';
            $params['user_id'] = (int) $filters['user_id'];
        }
        if ($filters['entity_type'] !== '') {
            $where[] = 'a.entity_type = :entity_type';
            $params['entity_type'] = $filters['entity_type'];
        }
        if ($filters['date_from'] !== '') {
            // Index-friendly range (no DATE() on the column) on the audit_created index.
            $where[] = 'a.created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to'] !== '') {
            $where[] = 'a.created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        return [$where, $params];
    }

    private function normalizeDate(mixed $value): string
    {
        $value = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value ? $value : '';
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /** @param array<string,mixed> $row */
    private function actorLabel(array $row): string
    {
        // Periodic jobs write `cron:<job>`: the view translates it into “Cron: <job>”.
        $label = trim((string) ($row['actor_label'] ?? ''));
        if ($label !== '') {
            return $label;
        }
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            $name = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
        }
        if ($name === '') {
            $name = trim((string) ($row['email'] ?? ''));
        }

        return $name;
    }

    private function redact(mixed $payload): mixed
    {
        if (!is_array($payload)) {
            return $payload;
        }
        foreach (['password', 'password_confirmation', 'admin_password', 'app_key', '_token'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = '[redacted]';
            }
        }
        return $payload;
    }
}
