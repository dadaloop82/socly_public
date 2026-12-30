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
use Socly\Support\TextSimilarity;

/**
 * “Previsioni”: documented expectations (a quote, a contract, a historical figure, an estimate)
 * that build up an estimate line. A forecast is NOT a cash movement: it never enters the cash book
 * (`treasury_movements`), the final balance or the Model D — it only concurs to the “preventivo”.
 *
 * A forecast is matched to the movement that settles it by explicit operator confirmation: the
 * suggestion engine only proposes candidates (deterministic score on gross amount, counterparty,
 * description and date) and never applies anything by itself. The link is reversible and applies
 * to any direction (income and expense), on approved estimates too: it does not change the plan.
 */
final class BudgetForecastService
{
    /** Lifecycle of a forecast. `committed` / `settled` follow the links (see deriveLinkedStatus()). */
    public const STATUSES = ['hypothesis', 'planned', 'approved', 'committed', 'settled', 'cancelled'];

    /** What the figure is based on. */
    public const BASES = ['quote', 'contract', 'historical', 'estimate'];

    /** @var list<string> */
    public const DIRECTIONS = ['income', 'expense'];

    /** A cancelled forecast no longer counts in the amount derived for its line. */
    public const INACTIVE_STATUS = 'cancelled';

    /** Amounts are compared with a two-cent tolerance (rounding of the parsed figures). */
    private const AMOUNT_TOLERANCE = 0.02;

    /** Movements read at most when looking for candidates (newest first). */
    private const CANDIDATE_LIMIT = 400;

    /** Suggestions shown per forecast / per movement (the operator confirms, never an automatic pick). */
    public const SUGGESTION_LIMIT = 3;

    public function __construct(
        private readonly Database $db,
        private readonly AuditService $audit,
        private readonly FileRepositoryService $files,
        private readonly TreasuryService $treasury
    ) {
    }

    /** @return array{id:int,fiscal_year:int,status:string}|null */
    public function budgetMeta(int $budgetId): ?array
    {
        if ($budgetId < 1) {
            return null;
        }
        $row = $this->db->fetch('SELECT id, fiscal_year, status FROM budgets WHERE id = :id', ['id' => $budgetId]);
        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'fiscal_year' => (int) $row['fiscal_year'],
            'status' => (string) ($row['status'] ?? BudgetService::STATUS_DRAFT),
        ];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $row = $this->db->fetch(
            'SELECT f.*, i.label AS item_label, i.direction AS item_direction, i.amount_source AS item_amount_source,
                    s.title AS section_title, d.title AS document_title, d.original_name AS document_name
             FROM budget_forecasts f
             LEFT JOIN budget_items i ON i.id = f.budget_item_id
             LEFT JOIN budget_sections s ON s.id = i.section_id
             LEFT JOIN association_documents d ON d.id = f.document_id AND d.deleted_at IS NULL
             WHERE f.id = :id',
            ['id' => $id]
        );
        if ($row === null) {
            return null;
        }
        $forecast = $this->castRow($row);
        $forecast['links'] = $this->linksForForecastIds([$id])[$id] ?? [];
        $forecast = $this->withLinksSummary($forecast);

        return $forecast;
    }

    /**
     * Forecasts of one estimate with their links, the derived totals and the budget row.
     *
     * @return array{
     *   budget:array{id:int,fiscal_year:int,status:string},
     *   rows:list<array<string,mixed>>,
     *   totals:array{income:float,expense:float,matched_income:float,matched_expense:float,open_income:float,open_expense:float},
     *   by_status:array<string,int>
     * }
     */
    public function forBudget(int $budgetId): array
    {
        $totals = [
            'income' => 0.0, 'expense' => 0.0,
            'matched_income' => 0.0, 'matched_expense' => 0.0,
            'open_income' => 0.0, 'open_expense' => 0.0,
        ];
        $out = [
            'budget' => ['id' => $budgetId, 'fiscal_year' => 0, 'status' => BudgetService::STATUS_DRAFT],
            'rows' => [],
            'totals' => $totals,
            'by_status' => [],
        ];
        $budget = $this->budgetMeta($budgetId);
        if ($budget === null) {
            return $out;
        }
        $out['budget'] = $budget;
        $rows = $this->db->fetchAll(
            'SELECT f.*, i.label AS item_label, i.direction AS item_direction, i.amount_source AS item_amount_source,
                    s.title AS section_title, d.title AS document_title, d.original_name AS document_name
             FROM budget_forecasts f
             LEFT JOIN budget_items i ON i.id = f.budget_item_id
             LEFT JOIN budget_sections s ON s.id = i.section_id
             LEFT JOIN association_documents d ON d.id = f.document_id AND d.deleted_at IS NULL
             WHERE f.budget_id = :budget_id
             ORDER BY f.expected_date IS NULL, f.expected_date ASC, f.id ASC',
            ['budget_id' => $budgetId]
        );
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $links = $this->linksForForecastIds($ids);
        $byStatus = [];
        foreach ($rows as $index => $row) {
            $forecast = $this->castRow($row);
            $forecast['fiscal_year'] = $budget['fiscal_year'];
            $forecast['links'] = $links[(int) $forecast['id']] ?? [];
            $forecast = $this->withLinksSummary($forecast);
            $rows[$index] = $forecast;
            $status = (string) $forecast['status'];
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
            if ($status === self::INACTIVE_STATUS) {
                continue;
            }
            $direction = (string) $forecast['direction'];
            $totals[$direction] += (float) $forecast['amount'];
            $totals['matched_' . $direction] += (float) $forecast['linked_amount'];
        }
        foreach (self::DIRECTIONS as $direction) {
            $totals['open_' . $direction] = round(max(0.0, $totals[$direction] - $totals['matched_' . $direction]), 2);
            $totals[$direction] = round($totals[$direction], 2);
            $totals['matched_' . $direction] = round($totals['matched_' . $direction], 2);
        }
        $out['rows'] = $rows;
        $out['totals'] = $totals;
        $out['by_status'] = $byStatus;

        return $out;
    }

    /**
     * Estimate lines of a budget split by direction (income first, then expense): the forecast form
     * picks the line a forecast belongs to from here.
     *
     * @return list<array{label:string,options:list<array{value:string,label:string}>}>
     */
    public function itemOptions(int $budgetId): array
    {
        if ($budgetId < 1) {
            return [];
        }
        $groups = ['income' => [], 'expense' => []];
        foreach ($this->db->fetchAll(
            'SELECT id, direction, label FROM budget_items WHERE budget_id = :budget_id ORDER BY sort_order ASC, id ASC',
            ['budget_id' => $budgetId]
        ) as $row) {
            $direction = (string) ($row['direction'] ?? '') === 'income' ? 'income' : 'expense';
            $label = trim((string) ($row['label'] ?? ''));
            $groups[$direction][] = [
                'value' => (string) (int) $row['id'],
                'label' => $label !== '' ? $label : ('#' . (int) $row['id']),
            ];
        }
        $out = [];
        foreach (['income' => 'budget.decree_items_income', 'expense' => 'budget.decree_items_expense'] as $direction => $labelKey) {
            if ($groups[$direction] === []) {
                continue;
            }
            $out[] = ['label' => (string) __($labelKey), 'options' => $groups[$direction]];
        }

        return $out;
    }

    /**
     * Confirmed links of the given forecasts, with the movement each one settles.
     *
     * @param list<int> $ids
     * @return array<int, list<array<string,mixed>>>
     */
    public function linksForForecastIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll(
            'SELECT l.id, l.forecast_id, l.movement_id, l.amount_applied, l.match_score, l.match_reason,
                    l.matched_by, l.matched_at,
                    m.movement_date, m.description, m.beneficiary, m.amount AS movement_amount,
                    m.direction AS movement_direction, ' . TreasuryService::BUDGET_AMOUNT_SQL . ' AS movement_budget_amount
             FROM budget_forecast_links l
             INNER JOIN treasury_movements m ON m.id = l.movement_id
             WHERE l.forecast_id IN (' . implode(', ', $ids) . ')
             ORDER BY m.movement_date ASC, l.id ASC'
        ) as $row) {
            $forecastId = (int) $row['forecast_id'];
            $out[$forecastId][] = [
                'id' => (int) $row['id'],
                'forecast_id' => $forecastId,
                'movement_id' => (int) $row['movement_id'],
                'amount_applied' => round((float) ($row['amount_applied'] ?? 0), 2),
                'match_score' => $row['match_score'] !== null ? (float) $row['match_score'] : null,
                'match_reason' => (string) ($row['match_reason'] ?? ''),
                'matched_at' => (string) ($row['matched_at'] ?? ''),
                'movement_date' => (string) ($row['movement_date'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'beneficiary' => (string) ($row['beneficiary'] ?? ''),
                'movement_amount' => round((float) ($row['movement_amount'] ?? 0), 2),
                'budget_amount' => round((float) ($row['movement_budget_amount'] ?? 0), 2),
                'movement_direction' => (string) ($row['movement_direction'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * How much of a forecast is matched by confirmed movements, and whether it is covered.
     *
     * @param array<string,mixed> $forecast
     * @return array<string,mixed>
     */
    public function withLinksSummary(array $forecast): array
    {
        $linked = 0.0;
        $links = is_array($forecast['links'] ?? null) ? $forecast['links'] : [];
        foreach ($links as $link) {
            $linked += (float) ($link['amount_applied'] ?? 0);
        }
        $amount = round((float) ($forecast['amount'] ?? 0), 2);
        $linked = round($linked, 2);
        $forecast['linked_amount'] = $linked;
        $forecast['linked_count'] = count($links);
        $forecast['remaining_amount'] = round(max(0.0, $amount - $linked), 2);
        $forecast['is_covered'] = $amount > 0 && $linked + self::AMOUNT_TOLERANCE >= $amount;

        return $forecast;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function castRow(array $row): array
    {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['budget_id'] = (int) ($row['budget_id'] ?? 0);
        $row['budget_item_id'] = (int) ($row['budget_item_id'] ?? 0);
        $row['amount'] = round((float) ($row['amount'] ?? 0), 2);
        $row['document_id'] = (int) ($row['document_id'] ?? 0);
        $row['row_version'] = (int) ($row['row_version'] ?? 0);
        $row['direction'] = (string) ($row['direction'] ?? 'expense') === 'income' ? 'income' : 'expense';
        $row['status'] = in_array((string) ($row['status'] ?? ''), self::STATUSES, true)
            ? (string) $row['status']
            : 'hypothesis';
        $row['basis'] = in_array((string) ($row['basis'] ?? ''), self::BASES, true)
            ? (string) $row['basis']
            : 'estimate';

        return $row;
    }

    /**
     * Create or update a forecast. A forecast is an expectation, not the approved document: it can
     * be recorded on a draft estimate and on an approved one alike. On an approved estimate the
     * amounts of its lines stay frozen (see recomputeItemAmount()), the forecast only adds
     * information.
     *
     * @param array<string,mixed> $input
     * @param array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int}|null $file
     * @return array{ok:bool,error?:string,id?:int}
     */
    public function save(int $budgetId, array $input, string $ip, ?int $userId = null, ?array $file = null): array
    {
        $budget = $this->budgetMeta($budgetId);
        if ($budget === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $forecastId = (int) ($input['forecast_id'] ?? 0);
        $existing = null;
        if ($forecastId > 0) {
            $existing = $this->db->fetch(
                'SELECT * FROM budget_forecasts WHERE id = :id AND budget_id = :budget_id',
                ['id' => $forecastId, 'budget_id' => $budgetId]
            );
            if ($existing === null) {
                return ['ok' => false, 'error' => 'not_found'];
            }
        }
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 190);
        if ($title === '') {
            return ['ok' => false, 'error' => 'title'];
        }
        $amount = BudgetService::parseAmount((string) ($input['amount'] ?? ''));
        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'amount'];
        }
        $direction = (string) ($input['direction'] ?? 'expense') === 'income' ? 'income' : 'expense';
        $basis = strtolower(trim((string) ($input['basis'] ?? 'estimate')));
        if (!in_array($basis, self::BASES, true)) {
            $basis = 'estimate';
        }
        $itemId = (int) ($input['budget_item_id'] ?? 0);
        if ($itemId > 0) {
            $item = $this->db->fetch(
                'SELECT id, direction FROM budget_items WHERE id = :id AND budget_id = :budget_id',
                ['id' => $itemId, 'budget_id' => $budgetId]
            );
            if ($item === null) {
                return ['ok' => false, 'error' => 'item'];
            }
            if ((string) ($item['direction'] ?? '') !== $direction) {
                return ['ok' => false, 'error' => 'item_direction'];
            }
        }
        $rawFrom = trim((string) ($input['expected_date'] ?? ''));
        $rawTo = trim((string) ($input['expected_date_to'] ?? ''));
        $expectedFrom = $rawFrom !== '' ? self::isoDate($rawFrom) : '';
        $expectedTo = $rawTo !== '' ? self::isoDate($rawTo) : '';
        if (($rawFrom !== '' && $expectedFrom === '') || ($rawTo !== '' && $expectedTo === '')) {
            return ['ok' => false, 'error' => 'date'];
        }
        if ($expectedFrom !== '' && $expectedTo !== '' && $expectedTo < $expectedFrom) {
            return ['ok' => false, 'error' => 'date_range'];
        }
        $hypothesis = trim((string) ($input['hypothesis'] ?? ''));
        if (mb_strlen($hypothesis) > 2000) {
            $hypothesis = mb_substr($hypothesis, 0, 2000);
        }
        $counterparty = mb_substr(trim((string) ($input['counterparty'] ?? '')), 0, 190);
        $oldDocumentId = (int) ($existing['document_id'] ?? 0);
        $oldItemId = (int) ($existing['budget_item_id'] ?? 0);
        $documentId = $oldDocumentId;
        if (!empty($input['remove_document'])) {
            $documentId = 0;
        }
        if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadMime = strtolower((string) ($file['type'] ?? ''));
            $uploadExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
            $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($uploadMime, $allowedMimes, true) && !in_array($uploadExt, $allowedExts, true)) {
                return ['ok' => false, 'error' => 'document'];
            }
            $stored = $this->files->storeUpload($file, [
                'section' => 'budget_forecasts',
                'ref' => '',
                'category' => 'other',
                'title' => $title,
                'date' => $expectedFrom,
                'actor_type' => 'operator',
                'actor_id' => $userId,
            ], $ip);
            if (empty($stored['ok'])) {
                return ['ok' => false, 'error' => 'document', 'message' => (string) ($stored['error'] ?? '')];
            }
            $documentId = (int) ($stored['document_id'] ?? 0);
        }

        $values = [
            'budget_item_id' => $itemId > 0 ? $itemId : null,
            'direction' => $direction,
            'title' => $title,
            'hypothesis' => $hypothesis !== '' ? $hypothesis : null,
            'amount' => $amount,
            'basis' => $basis,
            'expected_date' => $expectedFrom !== '' ? $expectedFrom : null,
            'expected_date_to' => $expectedTo !== '' ? $expectedTo : null,
            'counterparty' => $counterparty !== '' ? $counterparty : null,
            'document_id' => $documentId > 0 ? $documentId : null,
        ];
        if ($existing === null) {
            $status = strtolower(trim((string) ($input['status'] ?? 'hypothesis')));
            $values['budget_id'] = $budgetId;
            $values['status'] = in_array($status, self::STATUSES, true) ? $status : 'hypothesis';
            $values['created_by'] = $userId;
            $forecastId = (int) $this->db->insert('budget_forecasts', $values);
            $statusAfter = (string) $values['status'];
        } else {
            $statusBefore = (string) ($existing['status'] ?? 'hypothesis');
            // The edit form may change the declared status, but never one that follows the links
            // (`committed` / `settled`): those move only through link() / unlink().
            $posted = strtolower(trim((string) ($input['status'] ?? '')));
            $operatorStatuses = ['hypothesis', 'planned', 'approved', 'cancelled'];
            if ($posted !== '' && $posted !== $statusBefore
                && in_array($posted, $operatorStatuses, true)
                && in_array($statusBefore, $operatorStatuses, true)) {
                $values['status'] = $posted;
            }
            $this->db->update('budget_forecasts', $values, 'id = :id', ['id' => $forecastId]);
            $statusAfter = (string) ($values['status'] ?? $statusBefore);
        }
        $this->db->updateVersioned('budget_forecasts', [], 'id', $forecastId, 0);
        if ($documentId > 0) {
            $this->files->link($documentId, 'budget_forecasts', 'forecast:' . $forecastId, [
                'actor_type' => 'operator',
                'actor_id' => $userId,
            ]);
        }
        if ($oldDocumentId > 0 && $oldDocumentId !== $documentId) {
            $this->files->unlink($oldDocumentId, 'budget_forecasts', 'forecast:' . $forecastId);
        }
        $this->recomputeItemAmount($oldItemId);
        $this->recomputeItemAmount($itemId);
        $this->touchBudget($budgetId);
        $this->audit->log(
            $existing === null ? 'budget_forecast.created' : 'budget_forecast.updated',
            'budget_forecast',
            (string) $forecastId,
            $existing !== null ? [
                'budget_id' => $budgetId,
                'budget_item_id' => $oldItemId,
                'direction' => (string) ($existing['direction'] ?? ''),
                'amount' => (float) ($existing['amount'] ?? 0),
                'status' => (string) ($existing['status'] ?? ''),
            ] : null,
            [
                'budget_id' => $budgetId,
                'budget_item_id' => $itemId,
                'direction' => $direction,
                'amount' => $amount,
                'basis' => $basis,
                'status' => $statusAfter,
            ],
            $ip
        );

        return ['ok' => true, 'id' => $forecastId];
    }

    /** @return array{ok:bool,error?:string} */
    public function delete(int $id, string $ip): array
    {
        $row = $this->db->fetch('SELECT * FROM budget_forecasts WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $budgetId = (int) $row['budget_id'];
        $budget = $this->budgetMeta($budgetId);
        if ($budget === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $links = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS c FROM budget_forecast_links WHERE forecast_id = :id',
            ['id' => $id]
        )['c'] ?? 0);
        // The links go with the forecast (ON DELETE CASCADE): the cash movements stay untouched.
        $this->db->query('DELETE FROM budget_forecasts WHERE id = :id', ['id' => $id]);
        if ((int) ($row['document_id'] ?? 0) > 0) {
            $this->files->unlink((int) $row['document_id'], 'budget_forecasts', 'forecast:' . $id);
        }
        $this->recomputeItemAmount((int) ($row['budget_item_id'] ?? 0));
        $this->touchBudget($budgetId);
        $this->audit->log('budget_forecast.deleted', 'budget_forecast', (string) $id, [
            'budget_id' => $budgetId,
            'budget_item_id' => (int) ($row['budget_item_id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'amount' => (float) ($row['amount'] ?? 0),
            'status' => (string) ($row['status'] ?? ''),
            'links' => $links,
        ], null, $ip);

        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string,status?:string} */
    public function setStatus(int $id, string $status, string $ip): array
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'status'];
        }
        $row = $this->db->fetch('SELECT * FROM budget_forecasts WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $budget = $this->budgetMeta((int) $row['budget_id']);
        if ($budget === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $before = (string) ($row['status'] ?? '');
        if ($before === $status) {
            return ['ok' => true, 'status' => $status];
        }
        $this->db->update('budget_forecasts', ['status' => $status], 'id = :id', ['id' => $id]);
        $this->recomputeItemAmount((int) ($row['budget_item_id'] ?? 0));
        $this->touchBudget((int) $row['budget_id']);
        $this->audit->log('budget_forecast.status_changed', 'budget_forecast', (string) $id, [
            'budget_id' => (int) $row['budget_id'],
            'status' => $before,
        ], [
            'budget_id' => (int) $row['budget_id'],
            'status' => $status,
        ], $ip);

        return ['ok' => true, 'status' => $status];
    }

    /**
     * Sum of the active forecasts of an estimate line: the amount the line shows when its
     * `amount_source` is `forecasts`.
     */
    public function derivedAmountForItem(int $itemId): float
    {
        if ($itemId < 1) {
            return 0.0;
        }
        $row = $this->db->fetch(
            "SELECT COALESCE(SUM(amount), 0) AS total FROM budget_forecasts
             WHERE budget_item_id = :id AND status <> 'cancelled'",
            ['id' => $itemId]
        );

        return round((float) ($row['total'] ?? 0), 2);
    }

    /**
     * Keep the amount of a forecast-driven line aligned with its forecasts. An approved estimate is
     * frozen: its line amounts are the ones the members approved, so a forecast recorded later
     * never rewrites them.
     */
    public function recomputeItemAmount(int $itemId): void
    {
        if ($itemId < 1) {
            return;
        }
        $item = $this->db->fetch(
            'SELECT i.id, i.amount_source, b.status AS budget_status
               FROM budget_items i
               INNER JOIN budgets b ON b.id = i.budget_id
              WHERE i.id = :id',
            ['id' => $itemId]
        );
        if ($item === null || (string) ($item['amount_source'] ?? 'manual') !== 'forecasts') {
            return;
        }
        if ((string) ($item['budget_status'] ?? '') === BudgetService::STATUS_APPROVED) {
            return;
        }
        $this->db->update(
            'budget_items',
            ['amount' => $this->derivedAmountForItem($itemId)],
            'id = :id',
            ['id' => $itemId]
        );
    }

    /** Advance the version of the estimate: the document changed (record trail and conflict check). */
    private function touchBudget(int $budgetId): void
    {
        if ($budgetId > 0) {
            $this->db->updateVersioned('budgets', [], 'id', $budgetId, 0);
        }
    }

    /**
     * Forecast figures per estimate line, read-only annotation for the comparison: they never feed
     * the final balance (which stays the sum of the cash movements imputed to the line).
     *
     * @return array<int, array{count:int,total:float,matched:float,open:float}>
     */
    public function lineSummary(int $budgetId): array
    {
        $forecasts = $this->db->fetchAll(
            'SELECT id, budget_item_id, amount, status FROM budget_forecasts WHERE budget_id = :budget_id',
            ['budget_id' => $budgetId]
        );
        if ($forecasts === []) {
            return [];
        }
        $matchedByForecast = [];
        foreach ($this->db->fetchAll(
            'SELECT l.forecast_id, COALESCE(SUM(l.amount_applied), 0) AS matched
             FROM budget_forecast_links l
             INNER JOIN budget_forecasts f ON f.id = l.forecast_id
             WHERE f.budget_id = :budget_id
             GROUP BY l.forecast_id',
            ['budget_id' => $budgetId]
        ) as $link) {
            $matchedByForecast[(int) $link['forecast_id']] = (float) ($link['matched'] ?? 0);
        }
        $out = [];
        foreach ($forecasts as $forecast) {
            $itemId = (int) ($forecast['budget_item_id'] ?? 0);
            if ($itemId < 1 || (string) ($forecast['status'] ?? '') === self::INACTIVE_STATUS) {
                continue;
            }
            if (!isset($out[$itemId])) {
                $out[$itemId] = ['count' => 0, 'total' => 0.0, 'matched' => 0.0, 'open' => 0.0];
            }
            $out[$itemId]['count']++;
            $out[$itemId]['total'] = round($out[$itemId]['total'] + (float) ($forecast['amount'] ?? 0), 2);
            $out[$itemId]['matched'] = round(
                $out[$itemId]['matched'] + (float) ($matchedByForecast[(int) $forecast['id']] ?? 0),
                2
            );
        }
        foreach ($out as $itemId => $figures) {
            $out[$itemId]['open'] = round(max(0.0, $figures['total'] - $figures['matched']), 2);
        }

        return $out;
    }

    /** A posted date as Y-m-d, or '' when it is not a real date. */
    public static function isoDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
        }
        if (preg_match('/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})$/', $value, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3])
                ? sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1])
                : '';
        }

        return '';
    }

    /**
     * Confirm that a cash movement settles a forecast. Works on approved estimates too: the link
     * does not change the plan, it only records how much of the forecast actually went through the
     * cash book. One movement settles one forecast only.
     *
     * @return array{ok:bool,error?:string,status?:string,forecast_title?:string,forecast_id?:int}
     */
    public function link(int $forecastId, int $movementId, string $ip, int $userId = 0, float $score = 0.0, string $reason = ''): array
    {
        $forecast = $this->find($forecastId);
        if ($forecast === null) {
            return ['ok' => false, 'error' => 'forecast_not_found'];
        }
        if ((string) $forecast['status'] === self::INACTIVE_STATUS) {
            return ['ok' => false, 'error' => 'forecast_cancelled'];
        }
        $movement = $this->db->fetch(
            'SELECT m.id, m.movement_date, m.direction, m.amount, m.approved_at, m.superseded_at,
                    m.f24_for_movement_id, ' . TreasuryService::BUDGET_AMOUNT_SQL . ' AS budget_amount
             FROM treasury_movements m WHERE m.id = :id',
            ['id' => $movementId]
        );
        if ($movement === null) {
            return ['ok' => false, 'error' => 'movement_not_found'];
        }
        if (empty($movement['approved_at'])) {
            return ['ok' => false, 'error' => 'movement_unapproved'];
        }
        if (!empty($movement['superseded_at'])) {
            return ['ok' => false, 'error' => 'movement_superseded'];
        }
        if (!empty($movement['f24_for_movement_id'])) {
            return ['ok' => false, 'error' => 'movement_f24'];
        }
        if ((string) ($movement['direction'] ?? '') !== (string) $forecast['direction']) {
            return ['ok' => false, 'error' => 'direction'];
        }
        $already = $this->db->fetch(
            'SELECT l.id, l.forecast_id, f.title
             FROM budget_forecast_links l
             INNER JOIN budget_forecasts f ON f.id = l.forecast_id
             WHERE l.movement_id = :movement_id',
            ['movement_id' => $movementId]
        );
        if ($already !== null) {
            return [
                'ok' => false,
                'error' => 'movement_linked',
                'forecast_id' => (int) ($already['forecast_id'] ?? 0),
                'forecast_title' => (string) ($already['title'] ?? ''),
            ];
        }
        $applied = round((float) ($movement['budget_amount'] ?? 0), 2);
        $this->db->insert('budget_forecast_links', [
            'forecast_id' => $forecastId,
            'movement_id' => $movementId,
            'amount_applied' => $applied,
            'match_score' => $score > 0 ? round(min(1.0, $score), 3) : null,
            'match_reason' => $reason !== '' ? mb_substr($reason, 0, 190) : null,
            'matched_by' => $userId > 0 ? $userId : null,
            'matched_at' => date('Y-m-d H:i:s'),
        ]);
        $statusBefore = (string) $forecast['status'];
        $statusAfter = $this->deriveLinkedStatus($forecastId, $statusBefore);
        if ($statusAfter !== $statusBefore) {
            $this->db->update('budget_forecasts', ['status' => $statusAfter], 'id = :id', ['id' => $forecastId]);
        }
        $this->audit->log('budget_forecast.linked', 'budget_forecast', (string) $forecastId, [
            'budget_id' => (int) $forecast['budget_id'],
            'movement_id' => null,
            'amount_applied' => 0.0,
            'status' => $statusBefore,
        ], [
            'budget_id' => (int) $forecast['budget_id'],
            'movement_id' => $movementId,
            'amount_applied' => $applied,
            'match_score' => $score > 0 ? round(min(1.0, $score), 3) : null,
            'match_reason' => $reason,
            'status' => $statusAfter,
        ], $ip);

        return ['ok' => true, 'status' => $statusAfter];
    }

    /** @return array{ok:bool,error?:string,status?:string} */
    public function unlink(int $linkId, string $ip): array
    {
        $link = $this->db->fetch(
            'SELECT l.*, f.status AS forecast_status, f.budget_id
             FROM budget_forecast_links l
             INNER JOIN budget_forecasts f ON f.id = l.forecast_id
             WHERE l.id = :id',
            ['id' => $linkId]
        );
        if ($link === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $forecastId = (int) $link['forecast_id'];
        $this->db->query('DELETE FROM budget_forecast_links WHERE id = :id', ['id' => $linkId]);
        $statusBefore = (string) ($link['forecast_status'] ?? '');
        $statusAfter = $this->deriveLinkedStatus($forecastId, $statusBefore);
        if ($statusAfter !== $statusBefore) {
            $this->db->update('budget_forecasts', ['status' => $statusAfter], 'id = :id', ['id' => $forecastId]);
        }
        $this->audit->log('budget_forecast.unlinked', 'budget_forecast', (string) $forecastId, [
            'budget_id' => (int) ($link['budget_id'] ?? 0),
            'movement_id' => (int) ($link['movement_id'] ?? 0),
            'amount_applied' => round((float) ($link['amount_applied'] ?? 0), 2),
            'status' => $statusBefore,
        ], [
            'budget_id' => (int) ($link['budget_id'] ?? 0),
            'movement_id' => null,
            'amount_applied' => 0.0,
            'status' => $statusAfter,
        ], $ip);

        return ['ok' => true, 'status' => $statusAfter];
    }

    /**
     * Status of a forecast given its confirmed links: `settled` when the linked movements cover the
     * amount, `committed` when they cover part of it, back to `planned` when nothing is linked any
     * more (an unlink is a full reversal, nothing is left half-way).
     */
    private function deriveLinkedStatus(int $forecastId, string $current): string
    {
        if ($current === self::INACTIVE_STATUS) {
            return self::INACTIVE_STATUS;
        }
        $forecast = $this->db->fetch('SELECT amount FROM budget_forecasts WHERE id = :id', ['id' => $forecastId]);
        $amount = round((float) ($forecast['amount'] ?? 0), 2);
        $linked = round((float) ($this->db->fetch(
            'SELECT COALESCE(SUM(amount_applied), 0) AS total FROM budget_forecast_links WHERE forecast_id = :id',
            ['id' => $forecastId]
        )['total'] ?? 0), 2);
        if ($linked <= 0.0) {
            return in_array($current, ['committed', 'settled'], true) ? 'planned' : $current;
        }
        if ($amount > 0 && $linked + self::AMOUNT_TOLERANCE >= $amount) {
            return 'settled';
        }

        return 'committed';
    }

    /**
     * Movements that could settle a forecast of the given exercise: approved, not superseded, not
     * an F24 payment of another movement, not already matched. Amounts are the budget ones (gross
     * with withholding), the same figure the comparison reads.
     *
     * @return list<array{id:int,date:string,description:string,party:string,beneficiary:string,budget_amount:float,direction:string}>
     */
    private function candidatesForYear(int $fiscalYear): array
    {
        if ($fiscalYear < 2000 || $fiscalYear > 2100) {
            return [];
        }
        // Date ranges instead of YEAR(): a function has no column affinity, so on SQLite the bound
        // year (bound as text) would never match the integer the function returns. Ranges work on
        // both databases and can use the index on movement_date.
        $rows = $this->db->fetchAll(
            'SELECT m.id, m.movement_date, m.description, m.beneficiary, m.member_id, m.direction,
                    ' . TreasuryService::BUDGET_AMOUNT_SQL . ' AS budget_amount
             FROM treasury_movements m
             WHERE m.approved_at IS NOT NULL AND m.superseded_at IS NULL
               AND ' . TreasuryService::BUDGET_ROW_SQL . "
               AND m.direction IN ('income', 'expense')
               AND ((m.movement_date >= :start AND m.movement_date < :end)
                    OR (m.budget_item_prev_year = 1
                        AND m.movement_date >= :next_start AND m.movement_date < :next_end))
               AND NOT EXISTS (SELECT 1 FROM budget_forecast_links l WHERE l.movement_id = m.id)
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT " . self::CANDIDATE_LIMIT,
            [
                'start' => $fiscalYear . '-01-01',
                'end' => ($fiscalYear + 1) . '-01-01',
                'next_start' => ($fiscalYear + 1) . '-01-01',
                'next_end' => ($fiscalYear + 2) . '-01-01',
            ]
        );

        return $this->normalizeMovements($rows);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{id:int,date:string,description:string,party:string,beneficiary:string,budget_amount:float,direction:string}>
     */
    private function normalizeMovements(array $rows): array
    {
        $memberIds = [];
        foreach ($rows as $row) {
            $memberId = (int) ($row['member_id'] ?? 0);
            if ($memberId > 0) {
                $memberIds[$memberId] = true;
            }
        }
        $memberNames = $this->memberNames(array_keys($memberIds));
        $out = [];
        foreach ($rows as $row) {
            $memberId = (int) ($row['member_id'] ?? 0);
            $beneficiary = (string) ($row['beneficiary'] ?? '');
            $party = $memberId > 0 ? (string) ($memberNames[$memberId] ?? '') : $beneficiary;
            if ($party === '') {
                $party = $beneficiary;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'date' => (string) ($row['movement_date'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'party' => $party,
                'beneficiary' => $beneficiary,
                'budget_amount' => round((float) ($row['budget_amount'] ?? $row['amount'] ?? 0), 2),
                'direction' => (string) ($row['direction'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int,string>
     */
    private function memberNames(array $ids): array
    {
        return $this->treasury->memberDisplayNames($ids);
    }

    /**
     * Deterministic score of a movement against a forecast: amount (gross) is the strongest signal,
     * then the counterparty, the description and the expected date. A candidate is only proposed
     * when the score reaches TextSimilarity::THRESHOLD; nothing is ever applied automatically.
     *
     * @param array<string,mixed> $forecast
     * @param array<string,mixed> $movement Row from normalizeMovements()
     * @return array{score:float,reasons:list<string>}
     */
    private function computeMatch(array $forecast, array $movement): array
    {
        $score = 0.0;
        $reasons = [];
        $target = (float) ($forecast['remaining_amount'] ?? 0) > 0
            ? (float) $forecast['remaining_amount']
            : (float) ($forecast['amount'] ?? 0);
        $movementAmount = (float) ($movement['budget_amount'] ?? 0);
        if ($target > 0 && $movementAmount > 0) {
            $delta = abs($target - $movementAmount);
            if ($delta <= self::AMOUNT_TOLERANCE) {
                $score += 0.45;
                $reasons[] = 'amount_exact';
            } elseif ($delta / $target <= 0.05) {
                $score += 0.30;
                $reasons[] = 'amount_close';
            } elseif ($delta / $target <= 0.5) {
                $score += 0.10;
                $reasons[] = 'amount_partial';
            } else {
                $score -= 0.15;
            }
        }
        $forecastParty = TextSimilarity::counterpartyKey((string) ($forecast['counterparty'] ?? ''));
        $movementParty = TextSimilarity::counterpartyKey((string) ($movement['party'] ?? ''));
        if ($forecastParty !== '' && $movementParty !== '') {
            if ($forecastParty === $movementParty) {
                $score += 0.30;
                $reasons[] = 'party';
            } elseif (TextSimilarity::score(explode(' ', $forecastParty), explode(' ', $movementParty)) >= 0.6) {
                $score += 0.18;
                $reasons[] = 'party_similar';
            }
        }
        $forecastTokens = TextSimilarity::tokens(trim(
            (string) ($forecast['title'] ?? '') . ' ' . (string) ($forecast['hypothesis'] ?? '')
        ));
        $movementTokens = TextSimilarity::tokens(trim(
            (string) ($movement['description'] ?? '') . ' ' . (string) ($movement['beneficiary'] ?? '')
        ));
        $text = TextSimilarity::score($forecastTokens, $movementTokens);
        if ($text >= 0.30) {
            $score += round(0.25 * $text, 3);
            $reasons[] = 'text';
        }
        $dateReason = $this->dateReason(
            (string) ($forecast['expected_date'] ?? ''),
            (string) ($forecast['expected_date_to'] ?? ''),
            (string) ($movement['date'] ?? '')
        );
        if ($dateReason !== '') {
            $score += $dateReason === 'date' ? 0.15 : 0.05;
            $reasons[] = $dateReason;
        }

        return ['score' => max(0.0, min(1.0, round($score, 3))), 'reasons' => $reasons];
    }

    /** `date` when the movement falls in the expected window, `date_near` within two months. */
    private function dateReason(string $expectedFrom, string $expectedTo, string $movementDate): string
    {
        $from = self::isoDate($expectedFrom);
        if ($from === '') {
            return '';
        }
        $to = self::isoDate($expectedTo);
        if ($to === '' || $to < $from) {
            $to = $from;
        }
        $date = self::isoDate($movementDate);
        if ($date === '') {
            return '';
        }
        $movement = strtotime($date);
        $start = strtotime($from);
        $end = strtotime($to);
        if ($movement === false || $start === false || $end === false) {
            return '';
        }
        if ($movement >= $start - 15 * 86400 && $movement <= $end + 15 * 86400) {
            return 'date';
        }

        return abs($movement - $start) <= 60 * 86400 ? 'date_near' : '';
    }

    /**
     * Treasury side of the pairing: the forecasts that look like this movement, or the forecast this
     * movement is already matched to (only approved, non-superseded, non-F24 movements get proposals).
     *
     * @return array{linked:array<string,mixed>|null,suggestions:list<array<string,mixed>>}
     */
    public function probeForMovement(int $movementId, int $limit = self::SUGGESTION_LIMIT): array
    {
        $out = ['linked' => null, 'suggestions' => []];
        $movement = $this->db->fetch(
            'SELECT m.id, m.movement_date, m.description, m.beneficiary, m.member_id, m.direction, m.amount,
                    m.approved_at, m.superseded_at, m.f24_for_movement_id, m.budget_item_prev_year,
                    ' . TreasuryService::BUDGET_AMOUNT_SQL . ' AS budget_amount
             FROM treasury_movements m WHERE m.id = :id',
            ['id' => $movementId]
        );
        if ($movement === null) {
            return $out;
        }
        $linked = $this->db->fetch(
            'SELECT l.id AS link_id, l.amount_applied, l.match_score, l.match_reason, l.matched_at,
                    f.id AS forecast_id, f.title, f.amount AS forecast_amount, f.status AS forecast_status,
                    f.budget_id, b.fiscal_year
             FROM budget_forecast_links l
             INNER JOIN budget_forecasts f ON f.id = l.forecast_id
             INNER JOIN budgets b ON b.id = f.budget_id
             WHERE l.movement_id = :movement_id',
            ['movement_id' => $movementId]
        );
        if ($linked !== null) {
            $out['linked'] = [
                'link_id' => (int) $linked['link_id'],
                'forecast_id' => (int) $linked['forecast_id'],
                'budget_id' => (int) $linked['budget_id'],
                'fiscal_year' => (int) $linked['fiscal_year'],
                'title' => (string) ($linked['title'] ?? ''),
                'forecast_amount' => round((float) ($linked['forecast_amount'] ?? 0), 2),
                'forecast_status' => (string) ($linked['forecast_status'] ?? ''),
                'amount_applied' => round((float) ($linked['amount_applied'] ?? 0), 2),
                'match_score' => $linked['match_score'] !== null ? (float) $linked['match_score'] : null,
                'match_reason' => (string) ($linked['match_reason'] ?? ''),
                'matched_at' => (string) ($linked['matched_at'] ?? ''),
            ];

            return $out;
        }
        if (empty($movement['approved_at']) || !empty($movement['superseded_at']) || !empty($movement['f24_for_movement_id'])) {
            return $out;
        }
        $direction = (string) ($movement['direction'] ?? '');
        $date = self::isoDate((string) ($movement['movement_date'] ?? ''));
        if (!in_array($direction, self::DIRECTIONS, true) || $date === '') {
            return $out;
        }
        $year = (int) substr($date, 0, 4) - (!empty($movement['budget_item_prev_year']) ? 1 : 0);
        $forecasts = $this->db->fetchAll(
            'SELECT f.*, i.label AS item_label, b.fiscal_year
             FROM budget_forecasts f
             INNER JOIN budgets b ON b.id = f.budget_id
             LEFT JOIN budget_items i ON i.id = f.budget_item_id
             WHERE b.fiscal_year = :year AND f.direction = :direction AND f.status <> :inactive
             ORDER BY f.expected_date IS NULL, f.expected_date ASC, f.id ASC',
            ['year' => $year, 'direction' => $direction, 'inactive' => self::INACTIVE_STATUS]
        );
        if ($forecasts === []) {
            return $out;
        }
        $idList = implode(', ', array_map(static fn (array $row): int => (int) $row['id'], $forecasts));
        $linkedByForecast = [];
        foreach ($this->db->fetchAll(
            'SELECT forecast_id, COALESCE(SUM(amount_applied), 0) AS total FROM budget_forecast_links
             WHERE forecast_id IN (' . $idList . ') GROUP BY forecast_id'
        ) as $row) {
            $linkedByForecast[(int) $row['forecast_id']] = (float) ($row['total'] ?? 0);
        }
        $normalized = $this->normalizeMovements([$movement])[0] ?? null;
        if ($normalized === null) {
            return $out;
        }
        $scored = [];
        foreach ($forecasts as $row) {
            $forecast = $this->castRow($row);
            $forecast['fiscal_year'] = (int) ($row['fiscal_year'] ?? $year);
            $linkedAmount = round($linkedByForecast[(int) $forecast['id']] ?? 0.0, 2);
            $forecast['remaining_amount'] = round(max(0.0, $forecast['amount'] - $linkedAmount), 2);
            $match = $this->computeMatch($forecast, $normalized);
            if ($match['score'] < TextSimilarity::THRESHOLD) {
                continue;
            }
            $scored[] = [
                'id' => (int) $forecast['id'],
                'budget_id' => (int) $forecast['budget_id'],
                'fiscal_year' => (int) $forecast['fiscal_year'],
                'title' => (string) $forecast['title'],
                'item_label' => (string) ($row['item_label'] ?? ''),
                'amount' => $forecast['remaining_amount'],
                'full_amount' => (float) $forecast['amount'],
                'expected_date' => (string) ($forecast['expected_date'] ?? ''),
                'counterparty' => (string) ($forecast['counterparty'] ?? ''),
                'status' => (string) $forecast['status'],
                'score' => $match['score'],
                'reason' => implode('+', $match['reasons']),
            ];
        }
        usort($scored, static fn (array $a, array $b): int => $a['score'] === $b['score']
            ? strcmp((string) $a['expected_date'], (string) $b['expected_date'])
            : ($a['score'] < $b['score'] ? 1 : -1));
        $out['suggestions'] = array_slice($scored, 0, max(1, $limit));

        return $out;
    }

    /**
     * Candidates for every forecast of one estimate, read once: the panel proposes them and the
     * operator confirms. Forecasts already covered, cancelled or without an exercise get nothing.
     *
     * @param list<array<string,mixed>> $forecasts Rows from forBudget()
     * @return array<int, list<array<string,mixed>>>
     */
    public function suggestionsForForecasts(array $forecasts, int $limit = self::SUGGESTION_LIMIT): array
    {
        $out = [];
        $candidatesByYear = [];
        foreach ($forecasts as $forecast) {
            $forecastId = (int) ($forecast['id'] ?? 0);
            if ($forecastId < 1) {
                continue;
            }
            $out[$forecastId] = [];
            if ((string) ($forecast['status'] ?? '') === self::INACTIVE_STATUS || !empty($forecast['is_covered'])) {
                continue;
            }
            $fiscalYear = (int) ($forecast['fiscal_year'] ?? 0);
            if ($fiscalYear < 2000) {
                continue;
            }
            if (!isset($candidatesByYear[$fiscalYear])) {
                $candidatesByYear[$fiscalYear] = $this->candidatesForYear($fiscalYear);
            }
            $scored = [];
            foreach ($candidatesByYear[$fiscalYear] as $candidate) {
                if ($candidate['direction'] !== (string) $forecast['direction']) {
                    continue;
                }
                $match = $this->computeMatch($forecast, $candidate);
                if ($match['score'] < TextSimilarity::THRESHOLD) {
                    continue;
                }
                $scored[] = [
                    'id' => $candidate['id'],
                    'date' => $candidate['date'],
                    'description' => $candidate['description'],
                    'party' => $candidate['party'],
                    'amount' => $candidate['budget_amount'],
                    'score' => $match['score'],
                    'reason' => implode('+', $match['reasons']),
                ];
            }
            usort($scored, static fn (array $a, array $b): int => $a['score'] === $b['score']
                ? strcmp((string) $b['date'], (string) $a['date'])
                : ($a['score'] < $b['score'] ? 1 : -1));
            $out[$forecastId] = array_slice($scored, 0, max(1, $limit));
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function suggestions(int $forecastId, int $limit = self::SUGGESTION_LIMIT): array
    {
        $forecast = $this->find($forecastId);
        if ($forecast === null) {
            return [];
        }
        $budget = $this->budgetMeta((int) $forecast['budget_id']);
        if ($budget === null) {
            return [];
        }
        $forecast['fiscal_year'] = $budget['fiscal_year'];

        return $this->suggestionsForForecasts([$forecast], $limit)[$forecastId] ?? [];
    }

    /** Readable label of a stored reason code (`amount_exact+party+date`). */
    public static function matchReasonLabel(string $reason): string
    {
        $parts = [];
        foreach (explode('+', trim($reason)) as $code) {
            $code = trim($code);
            if ($code === '') {
                continue;
            }
            $parts[] = (string) __('budget.forecast_match_' . $code);
        }

        return implode(' · ', $parts);
    }

    public static function statusLabel(string $status): string
    {
        $status = in_array($status, self::STATUSES, true) ? $status : 'hypothesis';

        return (string) __('budget.forecast_status_' . $status);
    }

    public static function basisLabel(string $basis): string
    {
        $basis = in_array($basis, self::BASES, true) ? $basis : 'estimate';

        return (string) __('budget.forecast_basis_' . $basis);
    }
}
