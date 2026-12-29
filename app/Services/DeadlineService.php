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
use Socly\Core\Validator;
use Socly\Support\PlausibleDate;

final class DeadlineService
{
    /** @var list<string> */
    public const BUILTIN_CATEGORIES = [
        'membership',
        'membership_fee',
        'certificate',
        'medical_cert',
        'accident_insurance',
        'mandate',
        'mandate_board',
        'assembly',
        'assembly_budget',
        'runts_deposit',
        'five_per_thousand',
        'f24',
        'cu',
        'tax_return',
        'insurance_rc',
        'rent',
        'dvr',
        'pa_convention',
        'general',
    ];

    /** @var array<string, list<string>> */
    public const CATEGORY_GROUPS = [
        'members' => ['membership', 'membership_fee', 'certificate', 'medical_cert', 'accident_insurance'],
        'organs' => ['mandate', 'mandate_board', 'assembly', 'assembly_budget'],
        'runts_tax' => ['runts_deposit', 'five_per_thousand', 'f24', 'cu', 'tax_return'],
        'contracts' => ['insurance_rc', 'rent', 'dvr', 'pa_convention'],
        'other' => ['general'],
    ];

    /** @var list<string> */
    public const STATUSES = ['open', 'done', 'dismissed'];

    /**
     * Only one automatic sync per request (dashboard: counts + list).
     */
    private bool $systemSyncedThisRequest = false;

    /**
     * How many days before the end of the period does the aggregate reminder "memberships to be
     * renewed" appear (then it remains as long as there are members to be renewed). Cards expire at
     * the end of the membership period.
     */
    private const CARD_RENEWAL_LEAD_DAYS = 120;

    public function __construct(
        private readonly Database $db,
        private readonly AuditService $audit,
        private readonly Validator $validator,
        private readonly ComponentService $components,
        private readonly TreasuryService $treasury,
        private readonly CurrencyService $currency
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function upcoming(int $limit = 200, string $query = '', bool $openOnly = true, string $bucket = '', ?string $untilDate = null, string $category = ''): array
    {
        $this->ensureSystemSynced();
        $limitSql = ' LIMIT ' . max(1, min(500, $limit));
        $base = "SELECT d.*,
                    (SELECT v.value FROM member_field_values v
                     INNER JOIN member_field_definitions dfn ON dfn.id = v.field_definition_id AND dfn.`key` = 'first_name'
                     WHERE v.member_id = m.id LIMIT 1) AS first_name,
                    (SELECT v.value FROM member_field_values v
                     INNER JOIN member_field_definitions dln ON dln.id = v.field_definition_id AND dln.`key` = 'last_name'
                     WHERE v.member_id = m.id LIMIT 1) AS last_name,
                    m.member_number,
                    (SELECT TRIM(CONCAT(COALESCE(sp.first_name, ''), ' ', COALESCE(sp.last_name, '')))
                     FROM association_people sp
                     WHERE d.source = CONCAT('system:mandate:', sp.id)
                     ORDER BY sp.id ASC LIMIT 1) AS source_person_name
             FROM deadline_items d
             LEFT JOIN members m ON m.id = d.member_id";

        $where = [];
        $params = [];
        $bucket = trim($bucket);
        if ($bucket === 'done') {
            $where[] = "d.status = 'done'";
        } elseif ($openOnly) {
            $where[] = "d.status = 'open'";
        }
        $query = trim($query);
        if ($query !== '') {
            $where[] = $this->buildSearchWhere($query, $params);
        }
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+30 days'));
        if ($bucket === 'overdue') {
            $where[] = 'd.due_date < :bucket_today';
            $params['bucket_today'] = $today;
        } elseif ($bucket === 'soon') {
            $where[] = 'd.due_date >= :bucket_today AND d.due_date <= :bucket_soon';
            $params['bucket_today'] = $today;
            $params['bucket_soon'] = $soon;
        } elseif ($bucket === 'open') {
            // "Open" = all open deadlines (no date filter).
        }
        if ($untilDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $untilDate)) {
            $where[] = 'd.due_date <= :until_date';
            $params['until_date'] = $untilDate;
        }
        $category = trim($category);
        if ($category !== '') {
            $where[] = 'd.category = :filter_category';
            $params['filter_category'] = $category;
        }
        $sql = $base;
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY d.due_date ASC, d.id ASC' . $limitSql;
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * @return list<array{key:string,label:string,items:list<array<string,mixed>>}>
     */
    public function groupedByCategory(int $limit = 200, string $query = ''): array
    {
        $items = $this->upcoming($limit, $query, true);
        $labels = $this->categoryMap();
        $buckets = [];
        foreach ($items as $item) {
            $key = trim((string) ($item['category'] ?? 'general'));
            if ($key === '') {
                $key = 'general';
            }
            if (!isset($buckets[$key])) {
                $buckets[$key] = [];
            }
            $buckets[$key][] = $item;
        }

        $ordered = [];
        foreach ($this->categoryOptions() as $opt) {
            $key = (string) $opt['key'];
            if (!isset($buckets[$key])) {
                continue;
            }
            $ordered[] = [
                'key' => $key,
                'label' => (string) $opt['label'],
                'items' => $buckets[$key],
            ];
            unset($buckets[$key]);
        }
        ksort($buckets);
        foreach ($buckets as $key => $groupItems) {
            $ordered[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $this->humanizeSlug($key),
                'items' => $groupItems,
            ];
        }
        return $ordered;
    }

    /**
     * Automatic sync once per request: Pages that read the list and counters do not have to
     * recalculate the same system deadlines twice.
     */
    private function ensureSystemSynced(): void
    {
        if ($this->systemSyncedThisRequest) {
            return;
        }
        $this->systemSyncedThisRequest = true;
        $this->syncSystemDeadlines();
    }

    public function syncSystemDeadlines(): void
    {
        $sources = [];
        $periods = $this->db->fetchAll(
            'SELECT id, label, ends_on FROM membership_periods WHERE ends_on IS NOT NULL'
        );
        $today = date('Y-m-d');
        $leadDate = date('Y-m-d', strtotime('+' . self::CARD_RENEWAL_LEAD_DAYS . ' days'));
        foreach ($periods as $period) {
            $periodId = (int) $period['id'];
            $periodLabel = (string) ($period['label'] ?? '');
            $endsOn = (string) $period['ends_on'];

            // Cards: only one entry per period with the number of cards still to be renewed. The count goes
            // down on its own as members move on to the next period and the item disappears when they have
            // all renewed.
            $pendingCards = $this->pendingCardRenewals($periodId);
            $withinRenewalWindow = $endsOn <= $leadDate;
            $periodEnded = $endsOn < $today;
            $showCardsItem = $pendingCards > 0 && $withinRenewalWindow;

            if ($showCardsItem) {
                $cardSource = 'system:membership_cards:' . $periodId;
                $sources[] = $cardSource;
                $this->upsertSystemDeadline($cardSource, [
                    'title' => __('deadlines.auto_membership_cards', [
                        'count' => (string) $pendingCards,
                        'label' => $periodLabel,
                    ]),
                    'category' => 'membership',
                    'due_date' => $endsOn,
                    'member_id' => null,
                    'notes' => __('deadlines.auto_membership_cards_note', [
                        'count' => (string) $pendingCards,
                        'label' => $periodLabel,
                        'date' => format_date($endsOn),
                    ]),
                ]);
            }

            // Information item on the period: no duplicates when the card reminder is already there, and no
            // residue for closed and emptied periods.
            if (!$showCardsItem && !($periodEnded && $pendingCards === 0)) {
                $source = 'system:membership_period:' . $periodId;
                $sources[] = $source;
                $this->upsertSystemDeadline($source, [
                    'title' => __('deadlines.auto_membership_period', ['label' => $periodLabel]),
                    'category' => 'membership',
                    'due_date' => $endsOn,
                    'member_id' => null,
                    'notes' => __('deadlines.auto_generated_note'),
                ]);
            }
        }

        $people = $this->db->fetchAll(
            'SELECT p.id, p.first_name, p.last_name, p.mandate_ends_at, p.member_id,
                    r.label_key, r.custom_label
             FROM association_people p
             INNER JOIN association_roles r ON r.`key` = p.role_key
             WHERE p.is_active = 1 AND p.mandate_ends_at IS NOT NULL'
        );
        foreach ($people as $person) {
            $source = 'system:mandate:' . (int) $person['id'];
            $sources[] = $source;
            $role = trim((string) ($person['custom_label'] ?? ''));
            if ($role === '') {
                $role = __((string) ($person['label_key'] ?? ''));
            }
            $memberId = (int) ($person['member_id'] ?? 0);
            $this->upsertSystemDeadline($source, [
                'title' => __('deadlines.auto_mandate', [
                    'name' => trim((string) ($person['first_name'] ?? '') . ' ' . (string) ($person['last_name'] ?? '')),
                    'role' => $role,
                ]),
                'category' => 'mandate',
                'due_date' => (string) $person['mandate_ends_at'],
                'member_id' => $memberId > 0 ? $memberId : null,
                'assignee_role' => $role !== '' ? mb_substr($role, 0, 40) : null,
                'notes' => __('deadlines.auto_mandate_note'),
            ]);
        }

        $certRows = $this->db->fetchAll(
            "SELECT m.id AS member_id,
                    v.value AS cert_date,
                    dfn.`key` AS field_key,
                    (SELECT v2.value FROM member_field_values v2
                     INNER JOIN member_field_definitions dfn2 ON dfn2.id = v2.field_definition_id AND dfn2.`key` = 'first_name'
                     WHERE v2.member_id = m.id LIMIT 1) AS first_name,
                    (SELECT v2.value FROM member_field_values v2
                     INNER JOIN member_field_definitions dfn2 ON dfn2.id = v2.field_definition_id AND dfn2.`key` = 'last_name'
                     WHERE v2.member_id = m.id LIMIT 1) AS last_name
             FROM members m
             INNER JOIN member_field_values v ON v.member_id = m.id
             INNER JOIN member_field_definitions dfn ON dfn.id = v.field_definition_id
             WHERE dfn.field_type IN ('date', 'datetime')
               AND (
                    dfn.`key` LIKE '%medical%'
                 OR dfn.`key` LIKE '%certificat%'
                 OR dfn.`key` LIKE '%cert_medico%'
                 OR dfn.`key` LIKE '%medico%'
               )
               AND v.value IS NOT NULL AND TRIM(v.value) <> ''"
        );
        foreach ($certRows as $row) {
            $raw = substr(trim((string) ($row['cert_date'] ?? '')), 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                continue;
            }
            // If the stored date looks like an issue date (no "scad"/"expir" in key), assume +1 year.
            $key = strtolower((string) ($row['field_key'] ?? ''));
            $due = $raw;
            if (!str_contains($key, 'scad') && !str_contains($key, 'expir') && !str_contains($key, 'end')) {
                $due = date('Y-m-d', strtotime($raw . ' +1 year'));
            }
            $memberId = (int) ($row['member_id'] ?? 0);
            $source = 'system:member_cert:' . $memberId . ':' . $key;
            $sources[] = $source;
            $name = trim((string) (($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')));
            $this->upsertSystemDeadline($source, [
                'title' => __('deadlines.auto_medical_cert', ['name' => $name !== '' ? $name : ('#' . $memberId)]),
                'category' => 'medical_cert',
                'due_date' => $due,
                'member_id' => $memberId > 0 ? $memberId : null,
                'notes' => __('deadlines.auto_generated_note'),
            ]);
        }

        $this->syncTaxDeadlines($sources);

        $params = [];
        $keep = [];
        foreach ($sources as $i => $source) {
            $key = 'source_' . $i;
            $params[$key] = $source;
            $keep[] = ':' . $key;
        }
        // Document-sourced deadlines use source system:document:* and must not be wiped here.
        $sql = "DELETE FROM deadline_items WHERE source LIKE 'system:%' AND source NOT LIKE 'system:document:%'";
        if ($keep !== []) {
            $sql .= ' AND source NOT IN (' . implode(', ', $keep) . ')';
        }
        $this->db->query($sql, $params);
    }

    public function isSystem(array $item): bool
    {
        return str_starts_with((string) ($item['source'] ?? ''), 'system:');
    }

    /**
     * Automatic deadlines normally come and go on their own, so they are neither edited nor
     * ticked off. The tax ones are the exception: the cash book cannot know whether the
     * Certificazione Unica or the Modello 770 has actually been filed, so the association marks
     * them as done and the sync keeps that choice.
     */
    public static function isCompletableSource(string $source): bool
    {
        return str_starts_with($source, 'system:tax:');
    }

    /**
     * Tax deadlines live in the Scadenzario too: every F24 still to pay (one item per due day,
     * with the amount and the kinds it collects) and the annual calendar that comes with the
     * withholdings — Certificazione Unica, Modello 770, Redditi ENC when a commercial activity
     * makes it due, RUNTS balance sheet. The amount and the counts follow the cash book on every
     * sync, so the F24 item disappears by itself once the payment is linked.
     *
     * @param list<string> $sources
     */
    private function syncTaxDeadlines(array &$sources): void
    {
        foreach ($this->treasury->unpaidWithholdingGroups() as $group) {
            $due = (string) ($group['due_date'] ?? '');
            if ($due === '') {
                continue;
            }
            $source = 'system:tax:f24:' . $due;
            $sources[] = $source;
            $parts = [];
            foreach ((array) ($group['kinds'] ?? []) as $kind => $count) {
                $parts[] = __('deadlines.auto_tax_kind_line', [
                    'count' => (string) (int) $count,
                    'kind' => __('treasury.withholding_kind_' . (string) $kind),
                ]);
            }
            $this->upsertSystemDeadline($source, [
                'title' => __('deadlines.auto_f24_due', ['count' => (string) (int) $group['count']]),
                'category' => 'f24',
                'due_date' => $due,
                'member_id' => null,
                'notes' => __('deadlines.auto_f24_due_note', [
                    'amount' => $this->currency->format((float) $group['amount']),
                    'count' => (string) (int) $group['count'],
                    'breakdown' => implode(', ', $parts),
                ]),
                'notify_days' => '7,2',
            ], true);
        }

        $today = date('Y-m-d');
        $year = (int) date('Y');
        // The running year (what is still ahead) and the next one: the calendar is regenerated
        // every year instead of piling up as an archive of past deadlines.
        foreach ([$year, $year + 1] as $calendarYear) {
            foreach ($this->treasury->withholdingCalendar($calendarYear) as $entry) {
                $key = (string) ($entry['key'] ?? '');
                $due = (string) ($entry['date'] ?? '');
                if ($key === '' || $due === '' || $due < $today) {
                    continue;
                }
                // CU and Modello 770 only concern a year that had withholdings; the Redditi ENC
                // stays as a reminder because the cash book cannot see a commercial activity.
                if (empty($entry['applies']) && $key !== 'redditi_enc') {
                    continue;
                }
                $category = match ($key) {
                    'cu' => 'cu',
                    'bilancio_runts' => 'runts_deposit',
                    default => 'tax_return',
                };
                $dueYear = (int) substr($due, 0, 4);
                // A deadline the association already tracks with its own item (the RUNTS
                // template, or a CU entered by hand) is not doubled.
                if ($key !== 'redditi_enc' && $this->hasManualDeadlineInYear($category, $dueYear)) {
                    continue;
                }
                $source = 'system:tax:calendar:' . $key . ':' . $dueYear;
                $sources[] = $source;
                $this->upsertSystemDeadline($source, [
                    'title' => __('deadlines.auto_tax_' . $key, ['year' => (string) $dueYear]),
                    'category' => $category,
                    'due_date' => $due,
                    'member_id' => null,
                    'notes' => __('deadlines.auto_tax_' . $key . '_note', [
                        'year' => (string) $dueYear,
                        'prev' => (string) ($dueYear - 1),
                        'count' => (string) (int) ($entry['count'] ?? 0),
                    ]),
                    'notify_days' => '30,7',
                ], true);
            }
        }
    }

    /**
     * The association's own open item of that category in the year: the automatic deadline would
     * show up twice next to it.
     */
    private function hasManualDeadlineInYear(string $category, int $year): bool
    {
        try {
            $row = $this->db->fetch(
                "SELECT id FROM deadline_items
                  WHERE category = :category
                    AND source NOT LIKE 'system:%'
                    AND status = 'open'
                    AND due_date >= :year_from AND due_date <= :year_to
                  LIMIT 1",
                [
                    'category' => $category,
                    'year_from' => sprintf('%04d-01-01', $year),
                    'year_to' => sprintf('%04d-12-31', $year),
                ]
            );
        } catch (\Throwable) {
            return false;
        }
        return $row !== null;
    }

    /**
     * Reminder threshold already crossed for an item (e.g. 30, 7 or 0 days before),
     * or null when the item has no notifications configured or is already late.
     *
     * @param array<string,mixed> $item
     */
    public static function notifyAlert(array $item, ?string $today = null): ?int
    {
        $due = trim((string) ($item['due_date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
            return null;
        }
        $thresholds = [];
        foreach (preg_split('/[^\d]+/', (string) ($item['notify_days'] ?? '')) ?: [] as $chunk) {
            $chunk = trim((string) $chunk);
            if ($chunk !== '') {
                $thresholds[] = (int) $chunk;
            }
        }
        if ($thresholds === []) {
            return null;
        }
        $thresholds = array_values(array_unique($thresholds));
        // From narrowest to widest: the active alert is the first that "contains" today (e.g. with 5 days
        // remaining and [30, 7, 0] the active alert is the one with 7 days left).
        sort($thresholds);
        $today = $today !== null && $today !== '' ? $today : date('Y-m-d');
        $daysLeft = (int) floor((strtotime($due) - strtotime($today)) / 86400);
        if ($daysLeft < 0) {
            return null; // already expired: The warning is the "Expired" status, not a reminder
        }
        foreach ($thresholds as $threshold) {
            if ($daysLeft <= $threshold) {
                return $threshold;
            }
        }
        return null;
    }

    /**
     * Configured larger alert window (for sidebar deadline block).
     */
    public function maxNotifyDays(int $fallback = 7, int $max = 180): int
    {
        $rows = $this->db->fetchAll(
            "SELECT notify_days FROM deadline_items
             WHERE status = 'open' AND notify_days IS NOT NULL AND notify_days <> ''"
        );
        $maxDays = 0;
        foreach ($rows as $row) {
            foreach (preg_split('/[^\d]+/', (string) $row['notify_days']) ?: [] as $chunk) {
                $chunk = trim((string) $chunk);
                if ($chunk !== '') {
                    $maxDays = max($maxDays, (int) $chunk);
                }
            }
        }
        if ($maxDays <= 0) {
            return $fallback;
        }
        return min($max, max($fallback, $maxDays));
    }

    /** @return array{overdue:int,due_soon:int,open:int} */
    public function counts(): array
    {
        // Keep the badges on the dashboard in step with renewals (cards, mandates…).
        $this->ensureSystemSynced();
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+30 days'));
        $row = $this->db->fetch(
            'SELECT
                SUM(CASE WHEN status = \'open\' AND due_date < :today_a THEN 1 ELSE 0 END) AS overdue,
                SUM(CASE WHEN status = \'open\' AND due_date >= :today_b AND due_date <= :soon THEN 1 ELSE 0 END) AS due_soon,
                SUM(CASE WHEN status = \'open\' THEN 1 ELSE 0 END) AS open_count
             FROM deadline_items',
            ['today_a' => $today, 'today_b' => $today, 'soon' => $soon]
        );
        return [
            'overdue' => (int) ($row['overdue'] ?? 0),
            'due_soon' => (int) ($row['due_soon'] ?? 0),
            'open' => (int) ($row['open_count'] ?? 0),
        ];
    }

    /**
     * @return list<array{key:string,label:string,builtin:bool,group?:string}>
     */
    public function categoryOptions(): array
    {
        $usage = $this->categoryUsageCounts();
        $options = [];
        foreach (self::CATEGORY_GROUPS as $groupKey => $keys) {
            $groupOpts = [];
            foreach ($keys as $key) {
                $groupOpts[] = [
                    'key' => $key,
                    'label' => __('deadlines.category_' . $key),
                    'builtin' => true,
                    'group' => $groupKey,
                    'usage' => (int) ($usage[$key] ?? 0),
                ];
            }
            usort($groupOpts, static function (array $a, array $b): int {
                return ($b['usage'] <=> $a['usage']) ?: strcmp((string) $a['label'], (string) $b['label']);
            });
            foreach ($groupOpts as $opt) {
                unset($opt['usage']);
                $options[] = $opt;
            }
        }
        foreach ($this->customCategories() as $row) {
            $options[] = [
                'key' => (string) $row['slug'],
                'label' => (string) $row['label'],
                'builtin' => false,
                'group' => 'custom',
            ];
        }
        return $options;
    }

    /**
     * @return list<array{key:string,label:string,options:list<array{key:string,label:string,builtin:bool}>}>
     */
    public function categoryGroupedOptions(): array
    {
        $groups = [];
        foreach ($this->categoryOptions() as $opt) {
            $g = (string) ($opt['group'] ?? 'other');
            if (!isset($groups[$g])) {
                $groups[$g] = [
                    'key' => $g,
                    'label' => __('deadlines.category_group_' . $g),
                    'options' => [],
                ];
            }
            $groups[$g]['options'][] = [
                'key' => (string) $opt['key'],
                'label' => (string) $opt['label'],
                'builtin' => !empty($opt['builtin']),
            ];
        }
        return array_values($groups);
    }

    /** @return array<string,int> */
    private function categoryUsageCounts(): array
    {
        try {
            $rows = $this->db->fetchAll(
                'SELECT category, COUNT(*) AS c FROM deadline_items GROUP BY category'
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[(string) ($row['category'] ?? '')] = (int) ($row['c'] ?? 0);
        }
        return $out;
    }

    /** @return array<string,string> */
    public function categoryMap(): array
    {
        $map = [];
        foreach ($this->categoryOptions() as $opt) {
            $map[(string) $opt['key']] = (string) $opt['label'];
        }
        return $map;
    }

    public function categoryLabel(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            $key = 'general';
        }
        $map = $this->categoryMap();
        return $map[$key] ?? $this->humanizeSlug($key);
    }

    public function defaultCategory(): string
    {
        $cfg = $this->components->config('deadlines', ['default_category' => 'general']);
        $key = trim((string) ($cfg['default_category'] ?? 'general'));
        $valid = array_column($this->categoryOptions(), 'key');
        return in_array($key, $valid, true) ? $key : 'general';
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        return $this->db->fetch(
            "SELECT d.*,
                    (SELECT v.value FROM member_field_values v
                     INNER JOIN member_field_definitions dfn ON dfn.id = v.field_definition_id AND dfn.`key` = 'first_name'
                     WHERE v.member_id = m.id LIMIT 1) AS first_name,
                    (SELECT v.value FROM member_field_values v
                     INNER JOIN member_field_definitions dln ON dln.id = v.field_definition_id AND dln.`key` = 'last_name'
                     WHERE v.member_id = m.id LIMIT 1) AS last_name,
                    m.member_number
             FROM deadline_items d
             LEFT JOIN members m ON m.id = d.member_id
             WHERE d.id = :id",
            ['id' => $id]
        );
    }

    /** @param array<string,mixed> $input */
    public function create(array $input, string $ip): array
    {
        $parsed = $this->parseInput($input, null);
        if (empty($parsed['ok'])) {
            return ['ok' => false, 'errors' => $parsed['errors'] ?? ['title' => __('validation.required')]];
        }
        /** @var array<string,mixed> $data */
        $data = $parsed['data'];
        $data['source'] = 'manual';
        $id = $this->db->insert('deadline_items', $data);
        $this->audit->log('deadline.created', 'deadline', (string) $id, null, [
            'title' => $data['title'],
            'category' => $data['category'],
            'due_date' => $data['due_date'],
        ], $ip);
        return ['ok' => true, 'id' => $id];
    }

    /** @param array<string,mixed> $input */
    public function update(int $id, array $input, string $ip): array
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['id' => __('errors.404')]];
        }
        if ($this->isSystem($existing)) {
            return ['ok' => false, 'errors' => ['id' => __('deadlines.system_readonly')]];
        }
        $parsed = $this->parseInput($input, $existing);
        if (empty($parsed['ok'])) {
            return ['ok' => false, 'errors' => $parsed['errors'] ?? ['title' => __('validation.required')]];
        }
        /** @var array<string,mixed> $data */
        $data = $parsed['data'];
        $this->db->update('deadline_items', $data, 'id = :id', ['id' => $id]);
        $this->audit->log('deadline.updated', 'deadline', (string) $id, [
            'title' => $existing['title'] ?? null,
            'category' => $existing['category'] ?? null,
            'due_date' => $existing['due_date'] ?? null,
            'status' => $existing['status'] ?? null,
        ], [
            'title' => $data['title'],
            'category' => $data['category'],
            'due_date' => $data['due_date'],
            'status' => $data['status'],
        ], $ip);
        return ['ok' => true, 'id' => $id];
    }

    public function markDone(int $id, string $ip): void
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return;
        }
        // Automatic items are read-only, except the tax ones: filing a CU is not something the
        // cash book can notice (see isCompletableSource).
        if ($this->isSystem($existing) && !self::isCompletableSource((string) ($existing['source'] ?? ''))) {
            return;
        }
        $this->db->update('deadline_items', ['status' => 'done'], 'id = :id', ['id' => $id]);
        $this->audit->log('deadline.done', 'deadline', (string) $id, null, null, $ip);
    }

    /**
     * Mark current deadline done and create a copy one year later.
     *
     * @return array{ok:bool,id?:int,error?:string}
     */
    public function renewPlusYear(int $id, string $ip): array
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'missing'];
        }
        if ($this->isSystem($existing)) {
            return ['ok' => false, 'error' => 'system'];
        }
        $due = trim((string) ($existing['due_date'] ?? ''));
        if ($due === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
            return ['ok' => false, 'error' => 'date'];
        }
        $nextDue = date('Y-m-d', strtotime($due . ' +1 year'));
        $this->db->update('deadline_items', ['status' => 'done'], 'id = :id', ['id' => $id]);
        $newId = $this->db->insert('deadline_items', [
            'title' => (string) ($existing['title'] ?? ''),
            'category' => (string) ($existing['category'] ?? 'general'),
            'due_date' => $nextDue,
            'member_id' => $existing['member_id'] !== null ? (int) $existing['member_id'] : null,
            'assignee_role' => $existing['assignee_role'] ?? null,
            'notes' => (string) ($existing['notes'] ?? ''),
            'notify_days' => $existing['notify_days'] ?? null,
            'status' => 'open',
            'recurrence' => (string) ($existing['recurrence'] ?? 'none'),
            'source' => 'manual',
        ]);
        $this->audit->log('deadline.renewed', 'deadline', (string) $id, [
            'due_date' => $due,
            'status' => $existing['status'] ?? null,
        ], [
            'new_id' => $newId,
            'due_date' => $nextDue,
        ], $ip);
        return ['ok' => true, 'id' => (int) $newId];
    }

    /**
     * @param array<string,mixed> $input
     * @param array<string,mixed>|null $existing
     * @return array{ok:bool,errors?:array<string,string>,data?:array<string,mixed>}
     */
    private function parseInput(array $input, ?array $existing): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'errors' => ['title' => __('validation.required')]];
        }
        $due = trim((string) ($input['due_date'] ?? ''));
        if (!$this->validator->validate(['due_date' => $due], ['due_date' => 'required|date'])) {
            return ['ok' => false, 'errors' => ['due_date' => __('validation.date')]];
        }
        if (!PlausibleDate::isPlausible($due)) {
            return ['ok' => false, 'errors' => ['due_date' => __('validation.year_out_of_range', [
                'min' => (string) PlausibleDate::MIN_YEAR,
                'max' => (string) PlausibleDate::maxYear(),
            ])]];
        }

        $categoryResult = $this->resolveCategory($input, $existing);
        if (empty($categoryResult['ok'])) {
            return ['ok' => false, 'errors' => ['category' => (string) ($categoryResult['error'] ?? __('validation.required'))]];
        }

        $memberId = trim((string) ($input['member_id'] ?? ''));
        $status = trim((string) ($input['status'] ?? ($existing['status'] ?? 'open')));
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'open';
        }
        $recurrence = trim((string) ($input['recurrence'] ?? ($existing['recurrence'] ?? 'none')));
        if (!in_array($recurrence, ['none', 'monthly', 'yearly'], true)) {
            $recurrence = 'none';
        }
        $assigneeRole = trim((string) ($input['assignee_role'] ?? ($existing['assignee_role'] ?? '')));
        // Notifications arrive either as checkboxes (notify_days[]) or as a "30,7" string.
        $notifyRaw = $input['notify_days'] ?? ($existing['notify_days'] ?? '');
        if (is_array($notifyRaw)) {
            $days = [];
            foreach ($notifyRaw as $day) {
                if (is_scalar($day) && preg_match('/^\d{1,3}$/', trim((string) $day)) === 1) {
                    $days[] = (int) $day;
                }
            }
            $days = array_values(array_unique($days));
            rsort($days);
            $notifyRaw = implode(',', $days);
        }
        $notifyDays = trim((string) $notifyRaw);
        if ($notifyDays !== '' && !preg_match('/^[\d,\s]+$/', $notifyDays)) {
            $notifyDays = '';
        }

        return [
            'ok' => true,
            'data' => [
                'title' => $title,
                'category' => (string) $categoryResult['key'],
                'due_date' => $due,
                'member_id' => $memberId !== '' ? (int) $memberId : null,
                'assignee_role' => $assigneeRole !== '' ? mb_substr($assigneeRole, 0, 40) : null,
                'notes' => trim((string) ($input['notes'] ?? '')),
                'notify_days' => $notifyDays !== '' ? mb_substr($notifyDays, 0, 40) : null,
                'status' => $status,
                'recurrence' => $recurrence,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $params
     */
    private function buildSearchWhere(string $query, array &$params): string
    {
        $like = '%' . $this->escapeLike($query) . '%';
        $params['like_title'] = $like;
        $params['like_notes'] = $like;
        $params['like_category'] = $like;
        $parts = [
            'd.title LIKE :like_title',
            'd.notes LIKE :like_notes',
            'd.category LIKE :like_category',
        ];

        $boolean = $this->toBooleanFulltext($query);
        if ($boolean !== '') {
            $params['ft'] = $boolean;
            $parts[] = 'MATCH(d.title, d.notes, d.category) AGAINST (:ft IN BOOLEAN MODE)';
        }

        $needle = mb_strtolower($query);
        $catKeys = [];
        foreach ($this->categoryOptions() as $opt) {
            $label = mb_strtolower((string) $opt['label']);
            $key = mb_strtolower((string) $opt['key']);
            if (str_contains($label, $needle) || str_contains($key, $needle) || str_contains($needle, $key)) {
                $catKeys[] = (string) $opt['key'];
            }
        }
        if ($catKeys !== []) {
            $in = [];
            foreach (array_values(array_unique($catKeys)) as $i => $key) {
                $param = 'cat_' . $i;
                $params[$param] = $key;
                $in[] = ':' . $param;
            }
            $parts[] = 'd.category IN (' . implode(', ', $in) . ')';
        }

        return '(' . implode(' OR ', $parts) . ')';
    }

    private function toBooleanFulltext(string $query): string
    {
        $tokens = preg_split('/\s+/u', $query) ?: [];
        $out = [];
        foreach ($tokens as $token) {
            $token = trim($token);
            $token = preg_replace('/[^\p{L}\p{N}_-]+/u', '', $token) ?? '';
            if ($token === '' || mb_strlen($token) < 2) {
                continue;
            }
            $out[] = '+' . $token . '*';
        }
        return implode(' ', $out);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @param array<string,mixed> $input
     * @param array<string,mixed>|null $existing
     * @return array{ok:bool,key?:string,error?:string}
     */
    private function resolveCategory(array $input, ?array $existing = null): array
    {
        $selected = trim((string) ($input['category'] ?? ''));
        if ($selected === '__new__') {
            $label = trim((string) ($input['new_category'] ?? ''));
            if ($label === '') {
                return ['ok' => false, 'error' => __('deadlines.category_new_required')];
            }
            if (mb_strlen($label) > 80) {
                return ['ok' => false, 'error' => __('validation.max_string', ['max' => '80'])];
            }
            $slug = $this->slugifyCategory($label);
            if ($slug === '' || in_array($slug, self::BUILTIN_CATEGORIES, true) || $slug === '__new__') {
                return ['ok' => false, 'error' => __('deadlines.category_new_invalid')];
            }
            $this->ensureCustomCategory($slug, $label);
            return ['ok' => true, 'key' => $slug];
        }

        $valid = array_column($this->categoryOptions(), 'key');
        $current = trim((string) ($existing['category'] ?? ''));
        if ($current !== '' && !in_array($current, $valid, true)) {
            $valid[] = $current;
        }
        if ($selected === '' || !in_array($selected, $valid, true)) {
            return ['ok' => false, 'error' => __('validation.in')];
        }
        return ['ok' => true, 'key' => $selected];
    }

    /** @return list<array{slug:string,label:string}> */
    private function customCategories(): array
    {
        $cfg = $this->components->config('deadlines', []);
        $raw = $cfg['custom_categories'] ?? [];
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $slug = $this->slugifyCategory((string) ($row['slug'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));
            if ($slug === '' || $label === '' || isset($seen[$slug]) || in_array($slug, self::BUILTIN_CATEGORIES, true)) {
                continue;
            }
            $seen[$slug] = true;
            $out[] = ['slug' => $slug, 'label' => mb_substr($label, 0, 80)];
        }
        return $out;
    }

    private function ensureCustomCategory(string $slug, string $label): void
    {
        $cfg = $this->components->config('deadlines', ['warn_days' => 30, 'default_category' => 'general']);
        $list = $this->customCategories();
        foreach ($list as $row) {
            if ($row['slug'] === $slug) {
                return;
            }
        }
        $list[] = ['slug' => $slug, 'label' => mb_substr(sentence_case($label), 0, 80)];
        $cfg['custom_categories'] = $list;
        $this->components->saveConfig('deadlines', $cfg);
    }

    private function slugifyCategory(string $value): string
    {
        $value = trim(mb_strtolower($value));
        if ($value === '') {
            return '';
        }
        if (function_exists('iconv')) {
            $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($trans) && $trans !== '') {
                $value = $trans;
            }
        }
        $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';
        $value = trim($value, '_');
        return mb_substr($value, 0, 60);
    }

    private function humanizeSlug(string $slug): string
    {
        $slug = str_replace('_', ' ', trim($slug));
        return $slug !== '' ? mb_convert_case($slug, MB_CASE_TITLE, 'UTF-8') : __('deadlines.category_general');
    }

    /** @param array<string,mixed> $data */
    /**
     * Cards still to be renewed for a period: counts the active cards of members still registered
     * in that period. Anyone who moves on to the next period is no longer counted, so the reminder
     * updates automatically.
     */
    private function pendingCardRenewals(int $periodId): int
    {
        if ($periodId < 1) {
            return 0;
        }
        try {
            $row = $this->db->fetch(
                "SELECT COUNT(*) AS c
                 FROM membership_cards c
                 INNER JOIN members m ON m.id = c.member_id
                 WHERE m.membership_period_id = :pid
                   AND m.status = 'active'
                   AND c.is_active = 1",
                ['pid' => $periodId]
            );
        } catch (\Throwable) {
            // Old installations without a card table: no reminder.
            return 0;
        }
        return (int) ($row['c'] ?? 0);
    }

    private function upsertSystemDeadline(string $source, array $data, bool $preserveStatus = false): void
    {
        $existing = $this->db->fetch(
            'SELECT id, title, category, due_date, member_id, notes, status, source, assignee_role
             FROM deadline_items WHERE source = :source ORDER BY id ASC LIMIT 1',
            ['source' => $source]
        );
        $data['source'] = $source;
        // A deadline the association has already ticked off (tax ones only) stays done when the
        // sync refreshes its text, otherwise it would come back to life on every page load.
        $keepsStatus = $preserveStatus
            && in_array((string) ($existing['status'] ?? ''), ['done', 'dismissed'], true);
        if (!$keepsStatus) {
            $data['status'] = 'open';
        }
        if ($existing === null) {
            $this->db->insert('deadline_items', $data);
            return;
        }
        $changed = false;
        foreach ($data as $key => $value) {
            if ((string) ($existing[$key] ?? '') !== (string) ($value ?? '')) {
                $changed = true;
                break;
            }
        }
        if ($changed) {
            $this->db->update('deadline_items', $data, 'id = :id', ['id' => (int) $existing['id']]);
        }
        $this->db->query(
            'DELETE FROM deadline_items WHERE source = :source AND id <> :id',
            ['source' => $source, 'id' => (int) $existing['id']]
        );
    }
}
