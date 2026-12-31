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

namespace Socly\Controllers;

use Socly\Core\Http\Request;
use Socly\Core\View;
use Socly\Services\BudgetForecastService;
use Socly\Services\BudgetService;
use Socly\Services\ComponentService;
use Socly\Services\CurrencyService;
use Socly\Services\FileRepositoryService;
use Socly\Services\MemberService;
use Socly\Services\RecurringService;
use Socly\Services\TreasuryService;
use Socly\Services\VersionService;

final class TreasuryController extends BaseController
{
    /** Source section used by the bank-statement add-on for the excerpt images. */
    private const STATEMENT_SOURCE_SECTION = 'bank_statement_import';
    /** Source section of the product photos some add-ons link to a movement (e.g. Amazon orders). */
    private const PRODUCT_IMAGE_SOURCE_SECTION = 'amazon_orders_reconciliation';

    public function __construct(
        View $view,
        private readonly TreasuryService $treasury,
        private readonly MemberService $members,
        private readonly ComponentService $components,
        private readonly CurrencyService $currency,
        private readonly BudgetService $budgets,
        private readonly BudgetForecastService $forecasts,
        private readonly VersionService $versions,
        private readonly RecurringService $recurring,
        private readonly FileRepositoryService $files
    ) {
        parent::__construct($view);
    }

    public function index(Request $request): void
    {
        require_component('treasury');
        $query = trim((string) $request->input('q', ''));
        if (mb_strlen($query) > 120) {
            $query = mb_substr($query, 0, 120);
        }
        // Grouping by category is a reading preference: it starts switched off.
        $groupByCategory = (string) $request->input('group', '0') === '1';
        $sort = (string) $request->input('sort', 'date_desc');
        if (!in_array($sort, TreasuryService::SORTS, true)) {
            $sort = 'date_desc';
        }
        $filters = $this->ledgerFilters($request);
        // Endless ledger: five rows per batch, appended while scrolling (the pager stays as a
        // no-JS fallback and is hidden by the feed).
        $perPage = 5;
        $totalRows = $this->treasury->ledgerTotal($query, $filters);
        $pages = max(1, (int) ceil($totalRows / $perPage));
        $page = min($pages, max(1, (int) $request->input('page', 1)));
        $offset = ($page - 1) * $perPage;
        $ledger = $this->treasury->ledger($perPage, $query, $sort, $filters, $offset);
        // “Verifica movimenti doppi”: an explicit id list needs the whole group, not just the page
        // the endless feed has loaded.
        $duplicateGroup = [];
        if (trim((string) ($filters['ids'] ?? '')) !== '') {
            $duplicateGroup = $this->treasury->movementsByIds($this->idList((string) $filters['ids']));
        }
        $config = $this->components->config('treasury', ['auto_from_payments' => true]);
        // After a classified save: “apply to similar movements” proposal calculated server-side (no JS, no
        // card reload).
        $similarProbe = $this->similarProbe((int) $request->input('similar', 0));
        // Only the enabled wallets (+ deactivated ones with movements) are listed.
        $wallets = $this->treasury->overviewWallets();
        // ── Top band: two perspectives, "today" and "this year" ──
        // The year selector and the ledger share the same `year` filter, so the KPIs and the list
        // below always describe the same period; today's year is the default when none is chosen.
        $filterYear = (int) ($filters['year'] ?? 0);
        $overviewYear = $filterYear > 0 ? $filterYear : (int) date('Y');
        $movementYears = $this->treasury->movementYears();
        $overviewYearOptions = [];
        foreach ($movementYears as $movementYear) {
            $overviewYearOptions[(string) (int) $movementYear] = (string) (int) $movementYear;
        }
        // A year typed by hand (or a drill-down from another page) stays selectable even when the
        // cash book has no movement in it yet.
        $overviewYearOptions[(string) $overviewYear] = (string) $overviewYear;
        krsort($overviewYearOptions, SORT_NUMERIC);
        // Stepper of the band: the closest exercises actually listed around the selected one.
        $overviewYearsAscending = array_map('intval', array_keys($overviewYearOptions));
        sort($overviewYearsAscending, SORT_NUMERIC);
        $overviewPrevYear = null;
        $overviewNextYear = null;
        foreach ($overviewYearsAscending as $overviewCandidate) {
            if ($overviewCandidate < $overviewYear) {
                $overviewPrevYear = $overviewCandidate;
            } elseif ($overviewCandidate > $overviewYear && $overviewNextYear === null) {
                $overviewNextYear = $overviewCandidate;
            }
        }
        $fiscal = $this->treasury->yearSnapshot($overviewYear);
        $budgetSummary = $this->budgets->yearSummary($overviewYear);
        $budgetExpensePercent = 0.0;
        $budgetIncomePercent = 0.0;
        if ($budgetSummary !== null) {
            // Same convention as the comparison page: a movement without a matching ceiling already
            // counts as “limit reached”, not as 0 %.
            $plannedExpense = (float) $budgetSummary['planned_expense'];
            $plannedIncome = (float) $budgetSummary['planned_income'];
            $budgetExpensePercent = $plannedExpense > 0
                ? ((float) $fiscal['expense'] / $plannedExpense) * 100
                : ((float) $fiscal['expense'] > 0 ? 100.0 : 0.0);
            $budgetIncomePercent = $plannedIncome > 0
                ? ((float) $fiscal['income'] / $plannedIncome) * 100
                : ((float) $fiscal['income'] > 0 ? 100.0 : 0.0);
        }
        // Wallet cards: the balance is today's liquidity, the small +/- pills follow the chosen year.
        $walletYearFlows = [];
        foreach ($this->treasury->accountBalances([
            'from' => sprintf('%04d-01-01', $overviewYear),
            'to' => sprintf('%04d-12-31', $overviewYear),
        ]) as $walletYearRow) {
            $walletYearFlows[(string) ($walletYearRow['key'] ?? '')] = $walletYearRow;
        }
        // Liquidity split: cash on hand vs every other account (bank, postal, PayPal, cards, other).
        $cashLiquidity = 0.0;
        $bankLiquidity = 0.0;
        foreach ($wallets['balances'] as $walletBalanceRow) {
            $walletAmount = (float) ($walletBalanceRow['balance'] ?? 0);
            if ((string) ($walletBalanceRow['key'] ?? '') === 'cash') {
                $cashLiquidity += $walletAmount;
            } else {
                $bankLiquidity += $walletAmount;
            }
        }
        $this->render('treasury/index', [
            'title' => __('treasury.title'),
            'ledger' => $ledger,
            // “Spese previste” entry in the page header: the forecasts of the chosen exercise live in
            // its estimate, so the button opens that document (0 = no estimate for the year yet).
            'forecast_budget_id' => (int) ($budgetSummary['id'] ?? 0),
            'movement_groups' => $groupByCategory
                ? $this->treasury->groupedByCategory($perPage, $query, $sort, $filters, $offset)
                : [[
                    'key' => 'all',
                    'label' => __('treasury.group_by_category_off'),
                    'items' => $ledger['movements'],
                ]],
            'group_by_category' => $groupByCategory,
            'ledger_sort' => $sort,
            'filters' => $filters,
            'config' => $config,
            'members' => $this->members->listForSelect(),
            'categories' => $this->treasury->categoryOptions(),
            'category_groups' => $this->treasury->categoryGroups(),
            // Ready-made macro-groups (income / expense / financial / custom / other) for the bulk
            // classification sheet: the same list the movement form shows, without “create new”.
            'bulk_category_groups' => $this->treasury->categorySelectGroups(false),
            'accounts' => $wallets['accounts'],
            'account_balances' => $wallets['balances'],
            'overview' => [
                'year' => $overviewYear,
                'years' => $overviewYearOptions,
                'prev_year' => $overviewPrevYear,
                'next_year' => $overviewNextYear,
                'fiscal' => $fiscal,
                'budget' => $budgetSummary,
                'budget_expense_percent' => $budgetExpensePercent,
                'budget_income_percent' => $budgetIncomePercent,
                'budget_expense_status' => BudgetService::budgetStatus('expense', $budgetExpensePercent),
                'budget_income_status' => BudgetService::budgetStatus('income', $budgetIncomePercent),
                'cash_liquidity' => $cashLiquidity,
                'bank_liquidity' => $bankLiquidity,
                'wallets_year' => $walletYearFlows,
            ],
            'payment_method_groups' => $this->treasury->paymentMethodGroups(),
            'default_category' => $this->treasury->defaultCategory(),
            'search_query' => $query,
            'beneficiaries' => $this->treasury->beneficiaries(),
            'currency' => $this->currency,
            'hasAnyMovements' => $this->treasury->movementCount() > 0,
            'runts_filter_groups' => $this->runtsFilterGroups(),
            'budget_filter_groups' => $this->treasury->budgetItemFilterGroups(),
            'filter_years' => $movementYears,
            'advanced_filters_count' => $this->advancedFilterCount($filters),
            'pending_count' => $this->treasury->pendingCount(),
            'row_anomalies' => $this->treasury->ledgerAnomaliesById(
                array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $ledger['movements'])
            ),
            // Whole duplicate group when the list is filtered on explicit ids (“Verifica …”).
            'duplicate_group' => $duplicateGroup,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
            'total_rows' => $totalRows,
            'recurring_rules' => $this->recurring->all(),
            'similar_probe' => $similarProbe,
        ]);
    }

    /** Sospende o riattiva un'operazione ricorrente. */
    public function toggleRecurring(Request $request, string $id): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $rule = $this->recurring->find((int) $id);
        if ($rule !== null) {
            $this->recurring->setActive((int) $id, empty($rule['is_active']), $request->ip());
            $this->flash('success', empty($rule['is_active']) ? __('treasury.recurring_resumed') : __('treasury.recurring_paused'));
        }
        redirect('/treasury');
    }

    public function deleteRecurring(Request $request, string $id): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $this->recurring->delete((int) $id, $request->ip());
        $this->flash('success', __('treasury.recurring_deleted'));
        redirect('/treasury');
    }

    public function create(Request $request): void
    {
        require_component('treasury');
        if ((string) $request->input('retry', '') !== '1') {
            $this->clearOld();
        }
        $returnPath = $this->listReturnPath($request);
        // Quick create inside an add-on dialog (`embed=1`): bare layout, same as embed edit.
        $embed = trim((string) $request->input('embed', '')) === '1';
        $embedSaved = $embed && (string) $request->input('saved', '') === '1';
        // The loan/deposit registers open the form already on their category (and on the right
        // direction: money received vs money paid back). Prefill query params (e.g. statement
        // “add missing”) seed a synthetic movement so the form opens fully filled like a copy.
        $categories = $this->treasury->categoryOptions();
        $requestedCategory = trim((string) $request->input('category', ''));
        $defaultCategory = $this->treasury->defaultCategory();
        foreach ($categories as $categoryOption) {
            if ((string) ($categoryOption['key'] ?? '') === $requestedCategory) {
                $defaultCategory = $requestedCategory;
                break;
            }
        }
        $requestedDirection = (string) $request->input('direction', '');
        $defaultDirection = in_array($requestedDirection, ['income', 'expense', 'transfer'], true)
            ? $requestedDirection
            : 'income';
        $prefill = $this->createPrefillFromRequest($request, $defaultCategory, $defaultDirection);
        $budgetSource = is_array($prefill) ? $prefill : [
            'movement_date' => date('Y-m-d'),
            'category' => $defaultCategory,
            'direction' => $defaultDirection,
            'budget_item_id' => null,
        ];
        $budgetItems = $this->budgetItemsAlignedToMovement($budgetSource);
        if (is_array($prefill)) {
            $prefill['budget_item_id'] = $budgetSource['budget_item_id'] ?? ($prefill['budget_item_id'] ?? null);
        }
        $this->render('treasury/form', [
            'title' => __('treasury.add_movement'),
            'isEdit' => false,
            'action' => url('/treasury'),
            'return_url' => url($returnPath),
            'return_path' => $returnPath,
            'movement' => $prefill,
            'default_category' => $defaultCategory,
            'default_direction' => $defaultDirection,
            'categories' => $categories,
            'category_groups' => $this->treasury->categoryGroups(),
            'accounts' => $this->treasury->accountOptions(),
            'account_balances' => $this->treasury->accountBalances(),
            'payment_method_groups' => $this->treasury->paymentMethodGroups(),
            'members' => $this->members->listForSelect(),
            'config' => $this->components->config('treasury', ['auto_from_payments' => true]),
            'beneficiaries' => $this->treasury->beneficiaries(),
            'currency' => $this->currency,
            'budget_items' => $budgetItems,
            'budget_items_prev' => $this->budgetItemsPreviousYear($budgetSource),
            'repository_documents' => $this->files->listForPicker('treasury', '', null, 80),
            'embed' => $embed,
            'embed_saved' => $embedSaved,
        ], $embed ? 'layouts/embed' : 'layouts/app');
    }

    /**
     * Cost centres for the movement form, keyed to the year of the given date (JSON for live refresh).
     */
    public function budgetItemsForDate(Request $request): void
    {
        require_component('treasury');
        $date = $this->isoDate((string) $request->input('date', ''));
        if ($date === '') {
            $date = date('Y-m-d');
        }
        // `prev=1`: the “Riferito all’anno precedente” select asks for last year’s preventivo.
        $prevYear = (string) $request->input('prev', '') === '1';
        $year = (int) substr($date, 0, 4);
        if ($prevYear) {
            $year = max(1, $year - 1);
        }
        $assigned = max(0, (int) $request->input('assigned', 0));
        $category = trim((string) $request->input('category', ''));
        $direction = (string) $request->input('direction', '');
        if ($assigned > 0) {
            $assigned = $this->budgets->alignItemToYear($assigned, $year, $category, $direction);
        }
        $groups = $this->budgets->itemOptionsForMovement($year, $assigned);
        $options = [];
        foreach ($groups as $group) {
            $section = trim((string) ($group['label'] ?? ''));
            foreach (($group['options'] ?? []) as $option) {
                $item = trim((string) ($option['label'] ?? ''));
                $label = $section !== '' && $item !== ''
                    ? $section . ' · ' . $item
                    : ($item !== '' ? $item : $section);
                if ($label === '') {
                    continue;
                }
                $options[] = [
                    'value' => (string) ($option['value'] ?? ''),
                    'label' => $label,
                    'category' => (string) ($option['category'] ?? ''),
                    'direction' => (string) ($option['direction'] ?? ''),
                    'year' => (string) ($option['year'] ?? $year),
                ];
            }
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'year' => $year,
            'selected' => $assigned > 0 ? (string) $assigned : '',
            'options' => $options,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function edit(Request $request, string $id): void
    {
        require_component('treasury');
        if ((string) $request->input('retry', '') !== '1') {
            $this->clearOld();
        }
        $movement = $this->treasury->find((int) $id);
        if ($movement === null) {
            http_response_code(404);
            $this->flash('errors', ['treasury' => __('errors.404')]);
            redirect('/treasury');
        }
        $categories = $this->treasury->categoryOptions();
        $catKey = trim((string) ($movement['category'] ?? ''));
        if ($catKey !== '' && !in_array($catKey, array_column($categories, 'key'), true)) {
            $categories[] = [
                'key' => $catKey,
                'label' => $this->treasury->categoryLabel($catKey),
                'builtin' => false,
            ];
        }
        $conflictVersion = (int) $request->input('v', 0);
        $conflictActive = (string) $request->input('conflict', '') !== '' && $conflictVersion > 0;
        $returnPath = $this->listReturnPath($request);
        // Quick edit inside an add-on dialog (`embed=1`): bare layout without the panel chrome and a
        // “saved” marker so the parent page can refresh its data when the operator closes the popup.
        $embed = trim((string) $request->input('embed', '')) === '1';
        $embedSaved = $embed && (string) $request->input('saved', '') === '1';
        // The previous/next arrows follow the ledger the operator came from: same sort, filters,
        // search and grouping — not a fixed date order.
        $returnQuery = $this->listReturnQuery($request);
        $listSort = (string) ($returnQuery['sort'] ?? 'date_desc');
        if (!in_array($listSort, TreasuryService::SORTS, true)) {
            $listSort = 'date_desc';
        }
        $listRequest = new Request('GET', '/treasury', $returnQuery, [], [], []);
        $adjacent = $this->treasury->adjacentMovements(
            (int) $movement['id'],
            $listSort,
            $this->ledgerFilters($listRequest),
            (string) ($returnQuery['q'] ?? ''),
            ($returnQuery['group'] ?? '') === '1'
        );
        $conflict = null;
        if ($conflictActive) {
            $editor = $this->versions->lastEditor('treasury', (int) $movement['id']);
            $conflict = [
                'user' => $editor['name'],
                'at' => $editor['at'],
                'current' => $conflictVersion,
                'reload_url' => url(self::withQuery('/treasury/' . (int) $movement['id'] . '/edit', ['ret' => $returnPath])),
            ];
        }
        $this->render('treasury/form', [
            'title' => __('treasury.edit'),
            'isEdit' => true,
            'action' => url('/treasury/' . (int) $movement['id']),
            'return_url' => url($returnPath),
            'return_path' => $returnPath,
            'movement' => $movement,
            'movement_version' => $conflictActive ? $conflictVersion : (int) ($movement['row_version'] ?? 0),
            'movement_conflict' => $conflict,
            // “Just created/modified by …” (last 15 minutes): the form refreshes it by polling.
            'movement_activity' => $this->versions->recentActivity('treasury', (int) $movement['id'], 15),
            'adjacent' => $adjacent,
            // “Similar movements” proposal (after an update that changed the classification): it is
            // rendered above the form so the operator can stay on the card.
            'similar_probe' => $this->similarProbe((int) $request->input('similar', 0)),
            'just_saved' => (string) flash('treasury_saved') === (string) (int) ($movement['id'] ?? 0),
            'default_category' => (string) ($movement['category'] ?? 'membership_fee'),
            'categories' => $categories,
            'category_groups' => $this->treasury->categoryGroups(),
            'accounts' => $this->treasury->accountOptions(),
            'account_balances' => $this->treasury->accountBalances(),
            'payment_method_groups' => $this->treasury->paymentMethodGroups(),
            'members' => $this->members->listForSelect(),
            'config' => $this->components->config('treasury', ['auto_from_payments' => true]),
            'beneficiaries' => $this->treasury->beneficiaries(),
            'currency' => $this->currency,
            'budget_items' => $this->budgetItemsAlignedToMovement($movement),
            'budget_items_prev' => $this->budgetItemsPreviousYear($movement),
            'pattern_profile' => $this->treasury->classificationProfile($movement, (int) $movement['id'], 24),
            'embed' => $embed,
            'embed_saved' => $embedSaved,
            'repository_documents' => $this->files->listForPicker('treasury', '', null, 80),
            'attachment_name' => (int) ($movement['document_id'] ?? 0) > 0
                ? (string) (($this->files->fileInfo((int) $movement['document_id']) ?? [])['original_name'] ?? '')
                : '',
            // Small print under the attachment: the other elements using the same file.
            'attachment_references' => $this->attachmentReferences($movement),
            'statement_crops' => $this->files->linkedDocumentsForRefs(
                'treasury',
                ['movement:' . (int) $movement['id']],
                self::STATEMENT_SOURCE_SECTION
            )['movement:' . (int) $movement['id']] ?? [],
            // Photos of the products the charge paid for (Amazon orders add-on): read-only strip on the
            // card, shown only when an add-on linked some to this movement.
            'product_images' => $this->files->linkedDocumentsForRefs(
                'treasury',
                ['movement:' . (int) $movement['id']],
                self::PRODUCT_IMAGE_SOURCE_SECTION
            )['movement:' . (int) $movement['id']] ?? [],
            // “Previsioni”: the estimate forecasts that look like this movement, or the one it is
            // already matched to. Suggestions only: the operator confirms the link.
            'forecast_probe' => $this->forecasts->probeForMovement((int) $movement['id']),
            // Optional bank-statement add-on: the form offers “Genera ritaglio da estratto conto”
            // only when the excerpt is missing and the add-on can cut it.
            'statement_excerpt_repair' => statement_excerpt_gap(),
            // Same ledger anomalies as the list warning mark: shown next to the relevant fields.
            'movement_anomalies' => $this->treasury->ledgerAnomaliesById([(int) $movement['id']])[(int) $movement['id']] ?? [],
        ], $embed ? 'layouts/embed' : 'layouts/app');
    }

    public function copy(Request $request, string $id): void
    {
        require_component('treasury');
        $this->clearOld();
        $movement = $this->treasury->find((int) $id);
        if ($movement === null) {
            http_response_code(404);
            $this->flash('errors', ['treasury' => __('errors.404')]);
            redirect('/treasury');
        }
        $returnPath = $this->listReturnPath($request);
        $categories = $this->treasury->categoryOptions();
        $catKey = trim((string) ($movement['category'] ?? ''));
        if ($catKey !== '' && !in_array($catKey, array_column($categories, 'key'), true)) {
            $categories[] = [
                'key' => $catKey,
                'label' => $this->treasury->categoryLabel($catKey),
                'builtin' => false,
            ];
        }
        // A copy is a new movement dated today: the original document/attachment is never carried.
        $copy = $movement;
        $copy['id'] = 0;
        $copy['movement_date'] = date('Y-m-d');
        $copy['attachment_path'] = '';
        $copy['document_id'] = null;
        $copy['payment_id'] = null;
        $direction = (string) ($movement['direction'] ?? '');
        $this->render('treasury/form', [
            'title' => __('treasury.copy_movement'),
            'isEdit' => false,
            'copy_source' => (int) $movement['id'],
            'action' => url('/treasury'),
            'return_url' => url($returnPath),
            'return_path' => $returnPath,
            'movement' => $copy,
            'default_category' => (string) ($movement['category'] ?? ''),
            'default_direction' => in_array($direction, ['income', 'expense', 'transfer'], true) ? $direction : 'income',
            'categories' => $categories,
            'category_groups' => $this->treasury->categoryGroups(),
            'accounts' => $this->treasury->accountOptions(),
            'account_balances' => $this->treasury->accountBalances(),
            'payment_method_groups' => $this->treasury->paymentMethodGroups(),
            'members' => $this->members->listForSelect(),
            'config' => $this->components->config('treasury', ['auto_from_payments' => true]),
            'beneficiaries' => $this->treasury->beneficiaries(),
            'currency' => $this->currency,
            'budget_items' => $this->budgetItemsAlignedToMovement($copy),
            'budget_items_prev' => $this->budgetItemsPreviousYear($copy),
        ]);
    }

    public function delete(Request $request, string $id): void
    {
        require_component('treasury');
        $returnPath = $this->listReturnPath($request);
        $movement = $this->treasury->find((int) $id);
        if ($movement === null) {
            $this->flash('errors', ['treasury' => __('errors.404')]);
            redirect($returnPath);
        }
        $deleted = $this->treasury->delete((int) $id, $request->ip(), auth_user()['id'] ?? null);
        if ($deleted) {
            $this->flash('success', __('treasury.deleted'));
        } else {
            $this->flash('errors', ['treasury' => __('errors.404')]);
        }
        redirect($returnPath);
    }

    public function update(Request $request, string $id): void
    {
        require_component('treasury');
        // Errors of a previous attempt belong to the page that opened this form: they describe the
        // old submission and must not be printed next to this request's outcome (the embedded dialog
        // renders both in the same page, so red + green together read as a failure).
        unset($_SESSION['_flash']['errors']);
        // Ledger state to come back to (filters, sort, page) after the save or a validation error.
        $returnPath = $this->listReturnPath($request);
        $editPath = '/treasury/' . (int) $id . '/edit';
        // `embed=1`: the form runs inside an add-on iframe, so every redirect keeps the bare layout.
        $embed = trim((string) $request->input('embed', '')) === '1';
        $embedParams = $embed ? ['embed' => '1'] : [];
        if (upload_post_too_large()) {
            $this->flash('errors', [
                'invoice_pdf' => __('documents.upload_too_large', ['max' => upload_max_mb()]),
            ]);
            $this->rememberOld($request->all());
            redirect(self::withQuery($editPath, ['retry' => '1', 'ret' => $returnPath] + $embedParams));
        }
        $posted = $request->all();
        $before = $this->treasury->find((int) $id);
        $result = $this->treasury->update(
            (int) $id,
            $posted,
            $request->file('invoice_pdf'),
            $request->ip(),
            auth_user()['id'] ?? null,
            (int) ($posted['row_version'] ?? 0),
            !empty($posted['force'])
        );
        if (empty($result['ok'])) {
            $this->rememberOld($posted);
            if (!empty($result['conflict'])) {
                $this->flash('errors', ['concurrency' => __('concurrency.conflict_flash', [
                    'user' => (string) ($result['editor']['name'] ?? ''),
                    'at' => (string) ($result['editor']['at'] ?? ''),
                ])]);
                redirect(self::withQuery($editPath, [
                    'retry' => '1',
                    'conflict' => '1',
                    'v' => (string) (int) ($result['current_version'] ?? 0),
                    'ret' => $returnPath,
                ] + $embedParams));
            }
            $this->flash('errors', $result['errors'] ?? []);
            redirect(self::withQuery($editPath, ['retry' => '1', 'ret' => $returnPath] + $embedParams));
        }
        $this->clearOld();
        $this->flash('success', __('treasury.updated'));
        // One-shot marker for the persistent status next to the save button (the layout flash
        // auto-dismisses and the operator is often scrolled to the bottom of the card).
        $this->flash('treasury_saved', (string) (int) $id);
        // “Aggiorna e vai al prossimo”: the form posts the movement the › arrow was pointing at,
        // so the save lands on that card instead of staying here. If someone deleted it in the
        // meantime find() returns null and the operator simply stays on the card just saved.
        $gotoNextId = (int) ($posted['goto_next'] ?? 0);
        if (!$embed && $gotoNextId > 0 && $gotoNextId !== (int) $id && $this->treasury->find($gotoNextId) !== null) {
            redirect(self::withQuery('/treasury/' . $gotoNextId . '/edit', ['ret' => $returnPath]));
        }
        // Modification with classification: the tab with the proposal on similar movements reopens.
        $classificationChanged = trim((string) ($posted['category'] ?? '')) !== trim((string) ($before['category'] ?? ''))
            || strtoupper(trim((string) ($posted['runts_line'] ?? ''))) !== strtoupper(trim((string) ($before['runts_line'] ?? '')))
            || (int) ($posted['budget_item_id'] ?? 0) !== (int) ($before['budget_item_id'] ?? 0);
        $hasClassification = trim((string) ($posted['category'] ?? '')) !== ''
            || trim((string) ($posted['runts_line'] ?? '')) !== ''
            || (int) ($posted['budget_item_id'] ?? 0) > 0;
        if ($classificationChanged || $hasClassification) {
            $changedFields = [];
            if (trim((string) ($posted['category'] ?? '')) !== trim((string) ($before['category'] ?? ''))) {
                $changedFields[] = 'category';
            }
            if (strtoupper(trim((string) ($posted['runts_line'] ?? ''))) !== strtoupper(trim((string) ($before['runts_line'] ?? '')))) {
                $changedFields[] = 'runts_line';
            }
            if ((int) ($posted['budget_item_id'] ?? 0) !== (int) ($before['budget_item_id'] ?? 0)) {
                $changedFields[] = 'budget_item_id';
            }
            if ($changedFields === []) {
                foreach (['category', 'runts_line', 'budget_item_id'] as $probeField) {
                    $probeValue = (string) ($posted[$probeField] ?? '');
                    if ($probeField === 'budget_item_id' ? (int) $probeValue > 0 : trim($probeValue) !== '') {
                        $changedFields[] = $probeField;
                    }
                }
            }
            $_SESSION['_similar_probe'][(int) $id] = [
                'fields' => $changedFields,
                'originals' => [
                    'category' => (string) ($before['category'] ?? ''),
                    'runts_line' => (string) ($before['runts_line'] ?? ''),
                    'budget_item_id' => (string) (int) ($before['budget_item_id'] ?? 0),
                ],
            ];
            // Stay on the card: the “similar movements” proposal is shown right above the form.
            // The embedded quick edit must still mark the reload, otherwise the add-on dialog stays
            // open after a save that changed the classification.
            redirect(self::withQuery($editPath, array_merge([
                'ret' => $returnPath,
                'similar' => (string) (int) $id,
            ], $embedParams, $embed ? ['saved' => '1'] : [])));
        }
        // Stay on the card after saving: the operator keeps working on the same record. An embedded
        // quick edit marks the reload so the parent dialog can refresh the data it shows.
        redirect(self::withQuery($editPath, array_merge(
            ['ret' => $returnPath],
            $embedParams,
            $embed ? ['saved' => '1'] : []
        )));
    }

    public function store(Request $request): void
    {
        require_component('treasury');
        // Same as update(): a stale error flash from the previous attempt is not about this save.
        unset($_SESSION['_flash']['errors']);
        // Ledger state to come back to (filters, sort, page) after the save or a validation error.
        $returnPath = $this->listReturnPath($request);
        $embed = trim((string) $request->input('embed', '')) === '1';
        $embedParams = $embed ? ['embed' => '1'] : [];
        if (upload_post_too_large()) {
            $this->flash('errors', [
                'invoice_pdf' => __('documents.upload_too_large', ['max' => upload_max_mb()]),
            ]);
            $this->rememberOld($request->all());
            redirect(self::withQuery('/treasury/create', ['retry' => '1', 'ret' => $returnPath] + $embedParams));
        }
        $result = $this->treasury->create(
            $request->all(),
            $request->file('invoice_pdf'),
            $request->ip(),
            auth_user()['id'] ?? null
        );
        if (empty($result['ok'])) {
            $this->flash('errors', $result['errors'] ?? ['treasury' => __('validation.required')]);
            $this->rememberOld($request->all());
            redirect(self::withQuery('/treasury/create', ['retry' => '1', 'ret' => $returnPath] + $embedParams));
        }
        // Recurring operation: the rule starts from the date of the just saved movement.
        if (!empty($request->input('recurring'))) {
            try {
                $this->recurring->createFromInput(
                    $request->all(),
                    (string) ($request->input('movement_date', date('Y-m-d'))),
                    auth_user()['id'] ?? null,
                    $request->ip()
                );
            } catch (\Throwable) {
                $this->flash('errors', ['recurring' => __('treasury.recurring_create_failed')]);
            }
        }
        $this->clearOld();
        $this->flash('success', __('treasury.saved'));
        // Classified movement: the form reopens with the proposal "also applies to similar".
        $classified = trim((string) $request->input('category', '')) !== ''
            || trim((string) $request->input('runts_line', '')) !== ''
            || (int) $request->input('budget_item_id', 0) > 0;
        $newId = (int) ($result['id'] ?? 0);
        if ($embed && $newId > 0) {
            // Stay in the dialog on the new card and mark `saved=1` so the parent can close/refresh.
            $this->flash('treasury_saved', (string) $newId);
            redirect(self::withQuery('/treasury/' . $newId . '/edit', array_merge(
                ['ret' => $returnPath, 'saved' => '1'],
                $classified ? ['similar' => (string) $newId] : []
            )));
        }
        if ($newId > 0) {
            // Back to the ledger pointing at the new row (copies included): the list scrolls to it
            // and blinks it. The page is dropped so the first batch really contains it.
            redirect(self::ledgerFocusPath(
                $returnPath,
                $newId,
                $classified ? ['similar' => (string) $newId] : []
            ));
        }
        redirect($returnPath);
    }

    /**
     * Moves similar to the current one: used by the “apply to others too” panel.
     */
    public function similar(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            $this->jsonResponse(['ok' => false, 'error' => __('errors.403')], 403);
            return;
        }
        $data = $request->all();
        // Fields that the user actually changed (sent by the client): those not touched do not filter similar
        // and do not appear in the summary.
        $fieldsToApply = [];
        $rawApplying = $data['applying'] ?? null;
        if (is_array($rawApplying)) {
            foreach ($rawApplying as $field) {
                if (in_array($field, ['category', 'runts_line', 'budget_item_id'], true)) {
                    $fieldsToApply[$field] = (string) $field;
                }
            }
            $fieldsToApply = array_values($fieldsToApply);
        }
        if ($fieldsToApply === []) {
            $fieldsToApply = array_values(array_filter([
                trim((string) ($data['category'] ?? '')) !== '' && (string) $data['category'] !== '__new__' ? 'category' : '',
                trim((string) ($data['runts_line'] ?? '')) !== '' ? 'runts_line' : '',
                    (int) ($data['budget_item_id'] ?? 0) > 0 ? 'budget_item_id' : '',
            ]));
        }

        $result = $this->treasury->similarMovements([
            'direction' => (string) ($data['direction'] ?? ''),
            'description' => (string) ($data['description'] ?? ''),
            'beneficiary' => (string) ($data['beneficiary'] ?? ''),
            'member_id' => (int) ($data['member_id'] ?? 0),
        ], 3, (int) ($data['exclude_id'] ?? 0), $fieldsToApply, $this->originals($data));

        $this->jsonResponse([
            'ok' => true,
            'total' => (int) $result['total'],
            'skipped' => (int) ($result['skipped'] ?? 0),
            'ids' => $result['ids'],
            'matches' => $result['matches'],
            'changes' => $this->describeClassification($data, $fieldsToApply),
        ]);
    }

    /**
     * Typical values for the four classification fields, computed from similar movements.
     * Used by the per-field hints on the movement form (new and edit).
     */
    public function pattern(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            $this->jsonResponse(['ok' => false, 'error' => __('errors.403')], 403);
            return;
        }
        $data = $request->all();
        $movement = [
            'id' => (int) ($data['movement_id'] ?? 0),
            'direction' => (string) ($data['direction'] ?? ''),
            'description' => (string) ($data['description'] ?? ''),
            'beneficiary' => (string) ($data['beneficiary'] ?? ''),
            'payment_method' => (string) ($data['payment_method'] ?? ''),
            'category' => (string) ($data['category'] ?? ''),
            'runts_line' => (string) ($data['runts_line'] ?? ''),
            'budget_item_id' => (int) ($data['budget_item_id'] ?? 0),
            'amount' => (float) ($data['amount'] ?? 0),
        ];
        if ($movement['category'] === '__new__') {
            $movement['category'] = '';
        }
        $profile = $this->treasury->classificationProfile(
            $movement,
            (int) $movement['id'],
            24
        );
        $this->jsonResponse(['ok' => true] + $profile);
    }

    /**
     * “The current value is correct”: silence one anomaly for this movement/field.
     */
    public function acknowledgePattern(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            $this->jsonResponse(['ok' => false, 'error' => __('errors.403')], 403);
            return;
        }
        $ok = $this->treasury->acknowledgePattern(
            (int) $request->input('movement_id', 0),
            (string) $request->input('field', ''),
            (string) $request->input('current', ''),
            (string) $request->input('typical', ''),
            auth_user()['id'] ?? null,
            $request->ip()
        );
        $this->jsonResponse([
            'ok' => $ok,
            'message' => $ok
                ? (string) __('treasury.pattern_acknowledged')
                : (string) __('errors.403'),
        ], $ok ? 200 : 422);
    }

    /**
     * Apply type / item Model D / cost center to the similar movements chosen.
     */
    public function applySimilar(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            $this->jsonResponse(['ok' => false, 'error' => __('errors.403')], 403);
            return;
        }
        $data = $request->all();
        $rawIds = $data['ids'] ?? [];
        $ids = [];
        if (is_array($rawIds)) {
            foreach ($rawIds as $value) {
                $id = (int) $value;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }
        if ($ids === []) {
            $this->jsonResponse(['ok' => false, 'error' => __('treasury.similar_none_selected')], 422);
            return;
        }
        $updated = $this->treasury->applyClassification(array_values($ids), [
            'category' => (string) ($data['category'] ?? ''),
            'runts_line' => (string) ($data['runts_line'] ?? ''),
            'budget_item_id' => (string) ($data['budget_item_id'] ?? ''),
        ], $request->ip(), $this->originals($data));

        $this->jsonResponse([
            'ok' => true,
            'updated' => $updated,
            'message' => (string) __('treasury.similar_applied', ['count' => (string) $updated]),
        ]);
    }

    /**
     * Original values ​​of the record (sent by the form): they are used to understand which values
     * ​​are "automatic" and therefore still updatable.
     *
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    private function originals(array $data): array
    {
        return [
            'category' => trim((string) ($data['original_category'] ?? '')),
            'runts_line' => strtoupper(trim((string) ($data['original_runts_line'] ?? ''))),
            'budget_item_id' => (string) (int) ($data['original_budget_item_id'] ?? 0),
        ];
    }

    /**
     * Readable summary of the changes that will be applied.
     *
     * @param array<string,mixed> $data
     * @return list<array{field:string,label:string,value:string}>
     */
    private function describeClassification(array $data, array $only = []): array
    {
        $changes = [];
        $wanted = static fn (string $field): bool => $only === [] || in_array($field, $only, true);
        $category = trim((string) ($data['category'] ?? ''));
        if ($category !== '' && $category !== '__new__' && $wanted('category')) {
            $changes[] = ['field' => 'category', 'label' => (string) __('treasury.category'), 'value' => $this->treasury->categoryLabel($category)];
        }
        $runtsLine = strtoupper(trim((string) ($data['runts_line'] ?? '')));
        if ($runtsLine !== '' && $wanted('runts_line')) {
            $changes[] = ['field' => 'runts_line', 'label' => (string) __('runts.line_label'), 'value' => \Socly\Services\RuntsReportService::lineLabel($runtsLine)];
        }
        $budgetItemId = (int) ($data['budget_item_id'] ?? 0);
        if ($budgetItemId > 0 && $wanted('budget_item_id')) {
            $budgetLabel = $this->treasury->budgetItemLabel($budgetItemId);
            if ($budgetLabel !== '') {
                $changes[] = ['field' => 'budget_item_id', 'label' => (string) __('treasury.budget_item'), 'value' => $budgetLabel];
            }
        }

        return $changes;
    }

    /** Approve a pending first-note movement (only approved movements count). */
    public function approve(Request $request, string $id): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $result = $this->treasury->approve((int) $id, $request->ip(), auth_user()['id'] ?? null);
        $ok = !empty($result['ok']);
        if ((string) $request->input('ajax', '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => $ok,
                'id' => (int) $id,
                'message' => $ok ? (string) __('treasury.approved') : (string) ($result['message'] ?? __('validation.required')),
                'totals' => $ok ? $this->totalsPayload() : null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!$ok) {
            $this->flash('errors', [(string) ($result['message'] ?? __('validation.required'))]);
        } else {
            $this->flash('success', __('treasury.approved'));
        }
        redirect('/treasury');
    }

    public function dismissHealthAlert(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $issueKey = trim((string) $request->input('issue_key', ''));
        $fingerprint = trim((string) $request->input('fingerprint', ''));
        $ok = $this->treasury->dismissHealthAlert(
            $issueKey,
            $fingerprint,
            auth_user()['id'] ?? null,
            $request->ip()
        );
        if ($ok) {
            $this->flash('success', __('treasury.health_dismissed'));
        } else {
            $this->flash('errors', ['treasury' => __('treasury.health_dismiss_failed')]);
        }
        redirect('/treasury');
    }

    /** Bulk actions on the first note: approve or delete the selected movements. */
    public function bulk(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $raw = $request->input('movement_ids', []);
        $ids = [];
        if (is_array($raw)) {
            foreach ($raw as $value) {
                $id = (int) $value;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }
        // “Select all” on a ledger that is still loading: the browser cannot send rows it has not
        // seen yet, so the server resolves the whole filtered set with the same conditions of the
        // list. Only an explicit choice of the operator ends up here.
        if ((string) $request->input('select_all', '') === '1') {
            // An explicit “all filtered” action can touch far more rows than one page: give the
            // per-row loop the time to finish instead of stopping half-way.
            @set_time_limit(300);
            // The list filters come from their own field, never from this body: the bulk editor
            // posts the values to apply here too, and `account`, `category`, `budget_item_id`,
            // `runts_line`, `beneficiary`, `from`/`to`… are ledger filters as well. Read as
            // filters they would narrow the selection to the rows that already carry the new
            // value (usually none → “select at least one movement”).
            $scopeRequest = $this->selectScopeRequest($request);
            $selectQuery = trim((string) $scopeRequest->input('q', ''));
            if (mb_strlen($selectQuery) > 120) {
                $selectQuery = mb_substr($selectQuery, 0, 120);
            }
            foreach ($this->treasury->ledgerIds($selectQuery, $this->ledgerFilters($scopeRequest)) as $id) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            if ((string) $request->input('ajax', '') === '1') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => (string) __('treasury.bulk_none')], JSON_UNESCAPED_UNICODE);
                return;
            }
            $this->flash('errors', ['treasury' => __('treasury.bulk_none')]);
            redirect('/treasury');
        }
        $action = (string) $request->input('action', '');
        $isAjax = (string) $request->input('ajax', '') === '1';
        $count = 0;
        $skipped = 0;
        if ($action === 'transfer') {
            $transfer = $this->treasury->transferSelected(array_values($ids), (string) $request->input('target_account', ''), $request->ip(), auth_user()['id'] ?? null);
            if (empty($transfer['ok'])) {
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => false, 'message' => (string) ($transfer['error'] ?? __('validation.required'))], JSON_UNESCAPED_UNICODE);
                    return;
                }
                $this->flash('errors', ['transfer' => (string) ($transfer['error'] ?? __('validation.required'))]);
                redirect('/treasury');
            }
            $count = (int) ($transfer['count'] ?? 0);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'action' => 'transfer', 'count' => $count, 'message' => (string) __('treasury.transfer_done', ['count' => (string) $count])], JSON_UNESCAPED_UNICODE);
                return;
            }
            $this->flash('success', __('treasury.transfer_done', ['count' => (string) $count]));
            redirect('/treasury');
        } elseif ($action === 'unapprove') {
            $count = $this->treasury->setApprovalMany(array_values($ids), false, $request->ip(), auth_user()['id'] ?? null);
            if ($count === 0) {
                // Only cash rows were selected: the cash desk never needs the first-note approval.
                $message = (string) __('treasury.bulk_unapproved_cash');
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'action' => 'unapprove', 'count' => 0, 'message' => $message], JSON_UNESCAPED_UNICODE);
                    return;
                }
                $this->flash('success', $message);
                redirect('/treasury');
            }
        } elseif ($action === 'approve') {
            $count = $this->treasury->approveMany(array_values($ids), $request->ip(), auth_user()['id'] ?? null);
        } elseif ($action === 'delete') {
            $count = $this->treasury->deleteMany(array_values($ids), $request->ip());
        } elseif ($action === 'update') {
            // Bulk classification: only the fields left on “keep” stay untouched, everything else
            // overwrites the current value (explicit confirmation in the UI).
            $result = $this->treasury->updateMany(array_values($ids), [
                'account' => (string) $request->input('account', ''),
                'category' => (string) $request->input('category', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'runts_line' => (string) $request->input('runts_line', ''),
                'budget_item_id' => (string) $request->input('budget_item_id', ''),
                'description' => (string) $request->input('description', ''),
                'description_action' => (string) $request->input('description_action', ''),
                'notes' => (string) $request->input('notes', ''),
                'notes_action' => (string) $request->input('notes_action', ''),
                // Counterparty: a linked member (`__none__` unlinks) or a free-text supplier; the
                // two exclude each other, exactly like in the movement form.
                'member_id' => (string) $request->input('member_id', ''),
                'beneficiary' => (string) $request->input('beneficiary', ''),
                'beneficiary_action' => (string) $request->input('beneficiary_action', ''),
            ], $request->ip());
            $count = (int) ($result['count'] ?? 0);
            $skipped = (int) ($result['skipped'] ?? 0);
        } else {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => (string) __('validation.required')], JSON_UNESCAPED_UNICODE);
                return;
            }
            $this->flash('errors', ['treasury' => __('validation.required')]);
            redirect('/treasury');
        }
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => true,
                'action' => $action,
                'count' => $count,
                'skipped' => $skipped,
                'ids' => array_values($ids),
                'message' => $action === 'update' && $count > 0
                    ? ($skipped > 0
                        ? __('treasury.bulk_edit_done_skipped', ['count' => (string) $count, 'skipped' => (string) $skipped])
                        : __('treasury.bulk_edit_done', ['count' => (string) $count]))
                    : null,
                'totals' => $action === 'approve' ? $this->totalsPayload() : null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($action === 'unapprove') {
            $this->flash('success', __('treasury.bulk_unapproved', ['count' => (string) $count]));
        } elseif ($action === 'approve') {
            $this->flash('success', __('treasury.bulk_approved', ['count' => (string) $count]));
        } elseif ($action === 'update') {
            $this->flash('success', $skipped > 0
                ? __('treasury.bulk_edit_done_skipped', ['count' => (string) $count, 'skipped' => (string) $skipped])
                : __('treasury.bulk_edit_done', ['count' => (string) $count]));
        } else {
            $this->flash('success', __('treasury.bulk_deleted', ['count' => (string) $count]));
        }
        redirect('/treasury');
    }

    /**
     * “Verifica movimenti doppi”: keep the chosen movement of a duplicate group and delete the
     * others. The deletion goes through TreasuryService::deleteMany(), so every removed row is
     * written to the activity log; the kept movement is left untouched.
     */
    public function resolveDuplicates(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $ids = $this->idList((string) $request->input('ids', ''));
        $keepId = (int) $request->input('keep_id', 0);
        if (count($ids) < 2 || $keepId < 1 || !in_array($keepId, $ids, true)) {
            $this->flash('errors', ['treasury' => __('treasury.duplicates_missing')]);
            redirect('/treasury');
        }
        $toDelete = array_values(array_filter($ids, static fn (int $id): bool => $id !== $keepId));
        @set_time_limit(120);
        $deleted = $this->treasury->deleteMany($toDelete, $request->ip());
        $this->flash('success', __('treasury.duplicates_resolved', [
            'count' => (string) $deleted,
            'id' => (string) $keepId,
        ]));
        redirect('/treasury');
    }

    /**
     * Ids of an explicit list (“12,18,241”), deduplicated and capped like the ledger filter.
     *
     * @return list<int>
     */
    private function idList(string $raw): array
    {
        $ids = [];
        foreach (explode(',', $raw) as $piece) {
            $id = (int) trim($piece);
            if ($id > 0) {
                $ids[$id] = $id;
            }
            if (count($ids) >= 200) {
                break;
            }
        }

        return array_values($ids);
    }

    /**
     * Updated totals (balance, income, expenses, to be approved) for updating in place after an
     * approval: the page does not need to reload to show them.
     *
     * The top band of “Prima cassa” shows the flows of one fiscal year, so the payload also carries
     * the figures of the current year: the front-end updates those pills only while that year is on
     * screen (for any other year the page keeps its own numbers until the next load).
     *
     * @return array{balance:string,income:string,expense:string,balance_negative:bool,pending:int,year:int,year_income:string,year_expense:string,year_result:string,year_result_negative:bool}
     */
    private function totalsPayload(): array
    {
        $ledger = $this->treasury->ledger(1);
        $fiscal = $this->treasury->yearSnapshot((int) date('Y'));

        return [
            'balance' => $this->currency->format((float) $ledger['balance']),
            'income' => $this->currency->format((float) $ledger['income']),
            'expense' => $this->currency->format((float) $ledger['expense']),
            'balance_negative' => (float) $ledger['balance'] < 0,
            'pending' => $this->treasury->pendingCount(),
            'year' => (int) $fiscal['year'],
            'year_income' => $this->currency->format((float) $fiscal['income']),
            'year_expense' => $this->currency->format((float) $fiscal['expense']),
            'year_result' => $this->currency->format((float) $fiscal['result']),
            'year_result_negative' => (float) $fiscal['result'] < 0,
        ];
    }

    /**
     * Live wallet balances for the movement form (the "From account" select).
     */
    public function accountBalances(Request $request): void
    {
        require_component('treasury');
        $accounts = [];
        foreach ($this->treasury->accountBalances() as $row) {
            $accounts[(string) $row['key']] = [
                'label' => (string) $row['label'],
                'active' => (bool) $row['active'],
                'balance' => (float) $row['balance'],
                'formatted' => $this->currency->format((float) $row['balance']),
            ];
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'accounts' => $accounts], JSON_UNESCAPED_UNICODE);
    }

    public function attachment(Request $request, string $id): void
    {
        require_component('treasury');
        $path = $this->treasury->attachmentFilePath((int) $id);
        if ($path === null) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $detected = mime_content_type($path);
        $mime = is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . basename($path) . '"');
        readfile($path);
    }

    /**
     * Serves the bank-statement excerpt (or the product photo) linked to a cash-book movement. Both
     * are stored in the central document repository, but the document archive can be closed to the
     * role that manages the cash book (e.g. the treasurer): this route keeps the evidence readable
     * with treasury.view and exposes only the documents an add-on linked to a movement.
     */
    public function statementExcerpt(Request $request, string $id): void
    {
        require_component('treasury');
        $documentId = (int) $id;
        $row = $documentId > 0 ? $this->files->fileInfo($documentId) : null;
        $path = $documentId > 0 ? $this->files->absolutePath($documentId) : null;
        $sourceSection = $row !== null ? (string) ($row['source_section'] ?? '') : '';
        if ($row === null || $path === null
            || !in_array($sourceSection, [self::STATEMENT_SOURCE_SECTION, self::PRODUCT_IMAGE_SOURCE_SECTION], true)) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $linkedToMovement = false;
        foreach ($this->files->linksFor($documentId) as $link) {
            if ((string) ($link['section'] ?? '') === 'treasury'
                && preg_match('/^movement:\d+$/', (string) ($link['context_ref'] ?? '')) === 1) {
                $linkedToMovement = true;
                break;
            }
        }
        if (!$linkedToMovement) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $this->files->registerDownload($documentId);
        $detected = mime_content_type($path);
        $mime = is_string($detected) && $detected !== '' ? $detected : 'image/png';
        $name = trim((string) ($row['original_name'] ?? '')) ?: basename($path);
        $name = str_replace(['"', "\r", "\n"], '', $name);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . (string) (filesize($path) ?: 0));
        readfile($path);
    }

    /**
     * Small clickable references of the movement attachment: where else the same file is used
     * (another movement, a forecast, a poll…). The movement being edited is not listed.
     *
     * @param array<string,mixed> $movement
     * @return list<array{section:string,section_label:string,label:string,url:string}>
     */
    private function attachmentReferences(array $movement): array
    {
        $documentId = (int) ($movement['document_id'] ?? 0);
        if ($documentId < 1) {
            return [];
        }
        $ownUrl = url('/treasury/' . (int) ($movement['id'] ?? 0) . '/edit');
        $references = $this->files->referenceTargetsFor([$documentId])[$documentId] ?? [];

        return array_values(array_filter(
            $references,
            static fn (array $reference): bool => (string) ($reference['url'] ?? '') !== $ownUrl
        ));
    }

    /**
     * Ledger filters from the query string (validated; period presets expand to a date range).
     *
     * @return array{direction:string,category:string,runts_line:string,budget_item_id:string,account:string,from:string,to:string,period:string,month:string,year:string,approval:string,anomaly:string,pattern_ids?:list<int>}
     */
    /**
     * Grouped Model D entries (Expenses / Revenues) for advanced filtering.
     *
     * @return list<array{label:string,options:list<array{value:string,label:string}>}>
     */
    private function runtsFilterGroups(): array
    {
        $groups = [];
        foreach (['expense' => 'runts.expenses', 'income' => 'runts.incomes'] as $direction => $headingKey) {
            foreach (\Socly\Services\RuntsReportService::selectGroups($direction) as $group) {
                $groups[] = [
                    'label' => (string) __($headingKey) . ' · ' . (string) ($group['label'] ?? ''),
                    'options' => $group['options'] ?? [],
                ];
            }
        }

        return $groups;
    }

    /** How many “advanced” filters are active (shown on the button). */
    private function advancedFilterCount(array $filters): int
    {
        $count = 0;
        foreach (['category', 'runts_line', 'budget_item_id', 'account', 'approval', 'anomaly', 'beneficiary', 'no_counterparty', 'amount_from', 'amount_to'] as $key) {
            if (trim((string) ($filters[$key] ?? '')) !== '') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * “Ritenute fiscali”: the page the button at the top of the cash book opens. The year by kind
     * of withholding, the withholdings still waiting for their F24 (grouped by the due day, with
     * the payments that may settle them), the F24 already paid and the annual tax deadlines.
     */
    public function f24(Request $request): void
    {
        require_component('treasury');
        $year = (int) $request->input('year', 0);
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }
        $section = $this->treasury->f24Section($year);
        // Year selector of the “paid” list: every exercise of the cash book, plus the one asked
        // for (it may have no movement yet).
        $yearOptions = [];
        foreach ($this->treasury->movementYears() as $movementYear) {
            $yearOptions[(string) (int) $movementYear] = (string) (int) $movementYear;
        }
        $yearOptions[(string) $year] = (string) $year;
        krsort($yearOptions, SORT_NUMERIC);
        $this->render('treasury/f24', [
            'title' => __('treasury.f24_title'),
            'year' => $year,
            'year_options' => $yearOptions,
            'section' => $section,
            'currency' => $this->currency,
        ]);
    }

    /** “Collega F24” from the F24 page: same link the balance tab stores. */
    public function linkF24(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $result = $this->treasury->linkWithholdingF24(
            (int) $request->input('withholding_id', 0),
            (int) $request->input('f24_id', 0),
            $request->ip()
        );
        if (!empty($result['ok'])) {
            $this->flash('success', __('treasury.withholding_f24_linked'));
        } else {
            $this->flash('errors', ['withholding_f24' => (string) ($result['error'] ?? __('treasury.withholding_f24_invalid'))]);
        }
        redirect($this->f24ReturnPath($request));
    }

    /** “Sgancia” from the F24 page: the movement goes back to being an ordinary cost. */
    public function unlinkF24(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $result = $this->treasury->unlinkWithholdingF24((int) $request->input('f24_id', 0), $request->ip());
        if (!empty($result['ok'])) {
            $this->flash('success', __('treasury.withholding_f24_unlinked'));
        } else {
            $this->flash('errors', ['withholding_f24' => (string) ($result['error'] ?? __('treasury.withholding_f24_invalid'))]);
        }
        redirect($this->f24ReturnPath($request));
    }

    /** Back to the F24 page of the exercise the operator was reading. */
    private function f24ReturnPath(Request $request): string
    {
        $year = (int) $request->input('year', 0);
        return '/treasury/f24' . ($year >= 2000 && $year <= 2100 ? '?year=' . $year : '');
    }

    /**
     * “Gestione controparti”: every counterparty of the register with its income/expense shares,
     * a member badge (and member filter) and a link to the ledger filtered on that counterparty.
     */
    public function suppliers(Request $request): void
    {
        require_component('treasury');
        $query = trim((string) $request->input('q', ''));
        if (mb_strlen($query) > 120) {
            $query = mb_substr($query, 0, 120);
        }
        $sort = (string) $request->input('sort', 'movements');
        if (!in_array($sort, ['movements', 'volume', 'name'], true)) {
            $sort = 'movements';
        }
        // Members in / members out: '' = all, 'members' = only members, 'others' = exclude them.
        $party = (string) $request->input('party', '');
        if (!in_array($party, ['members', 'others'], true)) {
            $party = '';
        }
        $overview = $this->treasury->supplierOverview($query, $sort, $party);
        $this->render('treasury/suppliers', [
            'title' => __('treasury.suppliers_title'),
            'suppliers' => $overview['rows'],
            'supplier_totals' => $overview['totals'],
            'merge_suggestions' => $overview['merge_suggestions'] ?? [],
            'search_query' => $query,
            'sort' => $sort,
            'party' => $party,
            'currency' => $this->currency,
        ]);
    }

    /**
     * Aggregate similar free-text counterparties into one canonical spelling.
     */
    public function mergeSuppliers(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->flash('errors', ['treasury' => __('errors.403')]);
            redirect('/treasury/suppliers');
        }
        $canonical = trim((string) $request->input('canonical', ''));
        $from = $request->input('from', []);
        if (!is_array($from)) {
            $from = [];
        }
        $result = $this->treasury->mergeCounterparties(
            $canonical,
            array_map('strval', $from),
            $request->ip(),
            auth_user()['id'] ?? null
        );
        if (empty($result['ok'])) {
            $this->flash('errors', ['treasury' => __('treasury.suppliers_merge_failed')]);
            redirect('/treasury/suppliers');
        }
        $updated = (int) ($result['updated'] ?? 0);
        $this->flash('success', __('treasury.suppliers_merge_done', [
            'count' => (string) $updated,
            'name' => mb_ucfirst($canonical),
        ]));
        redirect('/treasury/suppliers');
    }

    /**
     * Link the free-text counterparties that are members to their member card, so every movement
     * shows the member instead of a generic supplier (both “First Last” and “Last First”).
     */
    public function linkSupplierMembers(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->flash('errors', ['treasury' => __('errors.403')]);
            redirect('/treasury/suppliers');
        }
        $result = $this->treasury->linkCounterpartiesToMembers($request->ip());
        $movements = (int) ($result['movements'] ?? 0);
        if ($movements < 1) {
            $this->flash('success', __('treasury.suppliers_link_members_none'));
        } else {
            $this->flash('success', __('treasury.suppliers_link_members_done', [
                'movements' => (string) $movements,
                'members' => (string) (int) ($result['members'] ?? 0),
            ]));
        }
        redirect('/treasury/suppliers');
    }

    /**
     * Movements of one counterparty (or several spellings from a merge suggestion), shown in the
     * dialog opened from “Gestione controparti”. Read-only and compact: the operator keeps the
     * counterparty list behind the popup, while the full ledger stays one click away.
     */
    public function supplierMovements(Request $request): void
    {
        require_component('treasury');
        $names = [];
        $rawNames = $request->input('names', []);
        if (!is_array($rawNames)) {
            $rawNames = [];
        }
        foreach ($rawNames as $piece) {
            $piece = trim((string) preg_replace('/\s+/u', ' ', (string) $piece));
            if ($piece === '') {
                continue;
            }
            if (mb_strlen($piece) > 190) {
                $piece = mb_substr($piece, 0, 190);
            }
            $names[mb_strtolower($piece)] = $piece;
            if (count($names) >= 40) {
                break;
            }
        }
        $single = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('name', '')));
        if ($single !== '') {
            if (mb_strlen($single) > 190) {
                $single = mb_substr($single, 0, 190);
            }
            $names[mb_strtolower($single)] = $single;
        }
        $names = array_values($names);
        if ($names === []) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $label = count($names) === 1 ? $names[0] : implode(' · ', $names);
        // Same filter the ledger drill-down uses, so the popup and “Apri in Prima cassa” agree.
        $query = count($names) === 1
            ? ['beneficiary' => $names[0]]
            : ['names' => $names];
        $this->renderMovementsPopup($query, $label, count($names) > 1);
    }

    /**
     * Ledger drill-down behind any figure: every row/link built with `movements_url()` lands here
     * and gets the same read-only list inside the movements dialog. The filters are the ledger
     * ones, so the popup and “Apri in Prima cassa” always list the same movements. `label` only
     * travels for the dialog heading and is dropped before the ledger link is rebuilt.
     */
    public function ledgerMovements(Request $request): void
    {
        require_component('treasury');
        $query = [];
        foreach ($request->all() as $key => $value) {
            if ((string) $key === 'label') {
                continue;
            }
            $query[(string) $key] = $value;
        }
        $label = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('label', '')));
        if (mb_strlen($label) > 190) {
            $label = mb_substr($label, 0, 190);
        }
        $this->renderMovementsPopup($query, $label, true);
    }

    /**
     * Bare movements list for the dialog (`layouts/embed`): the counterparty popup shows the name
     * in the page head, the generic drill-down only the count (the dialog head carries the title).
     *
     * @param array<string,mixed> $query ledger query string (same parameters as `/treasury`)
     */
    private function renderMovementsPopup(array $query, string $label, bool $showCounterparty): void
    {
        $filters = $this->ledgerFilters(new Request('GET', '/treasury', $query, [], [], []));
        $limit = 100;
        $total = $this->treasury->ledgerTotal('', $filters);
        $ledger = $this->treasury->ledger($limit, '', 'date_desc', $filters, 0);
        $queryString = $query === [] ? '' : '?' . http_build_query($query);
        $this->render('treasury/supplier_movements', [
            'title' => $label !== '' ? $label : (string) __('treasury.movements_popup_title'),
            'popup_title' => $showCounterparty ? $label : '',
            'show_counterparty' => $showCounterparty,
            'movements' => is_array($ledger['movements'] ?? null) ? $ledger['movements'] : [],
            'total' => $total,
            'currency' => $this->currency,
            'ledger_url' => url('/treasury' . $queryString),
            'ledger_return' => '/treasury' . $queryString,
        ], 'layouts/embed');
    }

    public function loans(Request $request): void
    {
        $this->renderPositions($request, 'loan');
    }

    public function deposits(Request $request): void
    {
        $this->renderPositions($request, 'deposit');
    }

    /**
     * Loan and security-deposit registers share one view: same shape as the supplier page, with
     * the two flows of the category and the amount still open for each counterparty.
     */
    private function renderPositions(Request $request, string $kind): void
    {
        require_component('treasury');
        $query = trim((string) $request->input('q', ''));
        if (mb_strlen($query) > 120) {
            $query = mb_substr($query, 0, 120);
        }
        $sort = (string) $request->input('sort', 'volume');
        if (!in_array($sort, ['volume', 'name'], true)) {
            $sort = 'volume';
        }
        $isLoan = $kind === 'loan';
        $overview = $isLoan
            ? $this->treasury->loanOverview($query, $sort)
            : $this->treasury->depositOverview($query, $sort);
        $this->render('treasury/positions', [
            'title' => $isLoan ? __('treasury.loans_title') : __('treasury.deposits_title'),
            'kind' => $isLoan ? 'loan' : 'deposit',
            // The loan register drills down on the whole group of “Rapporti finanziari con i soci”:
            // the ledger filter collects all its fixed categories in one screen.
            'category' => $isLoan ? TreasuryService::MEMBER_FINANCIAL_FILTER : 'security_deposit',
            'positions' => $overview['rows'],
            'position_totals' => $overview['totals'],
            // Loans are shown in two sections (received / given), each with its own rows and sums.
            'loan_sections' => $isLoan ? (array) ($overview['sections'] ?? []) : [],
            'loan_link_candidates' => $isLoan && can('treasury.manage') ? $this->treasury->loanLinkCandidates() : [],
            'search_query' => $query,
            'sort' => $sort,
            'currency' => $this->currency,
        ]);
    }

    /**
     * “Collega a prestito”: the chosen settlement closes the picked open loan, even of another
     * counterparty. The link is stored and the register reads it back on the next render.
     */
    public function linkLoan(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $ok = $this->treasury->linkLoan(
            (int) $request->input('movement_id', 0),
            (int) $request->input('loan_id', 0),
            $request->ip()
        );
        if ($ok) {
            $this->flash('success', __('treasury.loans_link_done'));
        } else {
            $this->flash('errors', ['loan_link' => __('treasury.loans_link_failed')]);
        }
        redirect($this->loansReturnPath($request));
    }

    /** Removes the manual link of a settlement: the register matches it on the counterparty again. */
    public function unlinkLoan(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        if ($this->treasury->unlinkLoan((int) $request->input('movement_id', 0), $request->ip())) {
            $this->flash('success', __('treasury.loans_unlink_done'));
        } else {
            $this->flash('errors', ['loan_link' => __('treasury.loans_unlink_failed')]);
        }
        redirect($this->loansReturnPath($request));
    }

    /**
     * “Registra restituzione / rimborso”: settlements already in the cash book that can close an open
     * loan of that side (JSON for the search of the dialog). The query follows the ledger search and
     * also matches amount and date, so the operator finds the movement that already exists instead of
     * recording a duplicate. Linking itself goes through POST /treasury/loans/link.
     */
    public function loanSettlements(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $side = (string) $request->input('side', 'received') === 'given' ? 'given' : 'received';
        $query = trim((string) $request->input('q', ''));
        $movements = [];
        foreach ($this->treasury->loanSettlementSearch($side, $query, 20) as $row) {
            $amount = (float) ($row['amount'] ?? 0);
            $amountFormatted = $this->currency->format($amount);
            $dateFormatted = (string) ($row['date_formatted'] ?? '');
            $label = (string) ($row['description'] ?? '');
            $movements[] = [
                'id' => (int) ($row['id'] ?? 0),
                'date' => (string) ($row['date'] ?? ''),
                'date_formatted' => $dateFormatted,
                'amount' => $amount,
                'amount_formatted' => $amountFormatted,
                'party' => (string) ($row['party'] ?? ''),
                'label' => $label,
                'category_label' => (string) ($row['category_label'] ?? ''),
                'linked' => !empty($row['linked']),
                'context' => (string) __('treasury.loans_link_context', [
                    'date' => $dateFormatted,
                    'amount' => $amountFormatted,
                    'movement' => $label,
                ]),
            ];
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'side' => $side,
            'movements' => $movements,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Back to the loan register with its search and sort. Only that screen (path + query) is
     * accepted, so the action never turns into an open redirect.
     */
    private function loansReturnPath(Request $request): string
    {
        $raw = trim((string) $request->input('ret', ''));
        if ($raw === '' || mb_strlen($raw) > 200) {
            return '/treasury/loans';
        }

        return preg_match('#^/treasury/loans(\?[^\s"\'<>]*)?$#', $raw) === 1 ? $raw : '/treasury/loans';
    }

    /**
     * Proposal “also apply to similar movements” calculated server-side for a movement.
     *
     * @return array<string,mixed>|null
     */
    private function similarProbe(int $movementId): ?array
    {
        if ($movementId < 1 || !can('treasury.manage')) {
            return null;
        }
        $movement = $this->treasury->find($movementId);
        if ($movement === null) {
            return null;
        }
        $values = [
            'category' => (string) ($movement['category'] ?? ''),
            'runts_line' => (string) ($movement['runts_line'] ?? ''),
            'budget_item_id' => (string) (int) ($movement['budget_item_id'] ?? 0),
        ];
        $context = $_SESSION['_similar_probe'][$movementId] ?? null;
        unset($_SESSION['_similar_probe'][$movementId]);
        if (is_array($context)) {
            $fields = array_values(array_intersect((array) ($context['fields'] ?? []), ['category', 'runts_line', 'budget_item_id']));
            $originals = (array) ($context['originals'] ?? $values);
        } else {
            $fields = [];
            foreach ($values as $field => $value) {
                if ($field === 'budget_item_id' ? (int) $value > 0 : trim($value) !== '') {
                    $fields[] = $field;
                }
            }
            $originals = $values;
        }
        if ($fields === []) {
            return null;
        }
        $result = $this->treasury->similarMovements([
            'direction' => (string) ($movement['direction'] ?? ''),
            'description' => (string) ($movement['description'] ?? ''),
            'beneficiary' => (string) ($movement['beneficiary'] ?? ''),
            'member_id' => (int) ($movement['member_id'] ?? 0),
        ], TreasuryService::SIMILAR_LIST_LIMIT, $movementId, $fields, $originals);
        if (($result['total'] ?? 0) < 1) {
            return null;
        }

        return [
            'movement' => $movement,
            'ids' => $result['ids'],
            'matches' => $result['matches'],
            'total' => (int) $result['total'],
            'skipped' => (int) ($result['skipped'] ?? 0),
            'fields' => $result['fields'] ?? $fields,
            'amount_total_formatted' => (string) ($result['amount_total_formatted'] ?? ''),
            'date_from_formatted' => (string) ($result['date_from_formatted'] ?? ''),
            'date_to_formatted' => (string) ($result['date_to_formatted'] ?? ''),
            'originals' => $originals,
            'changes' => $this->describeClassification([
                'category' => $values['category'],
                'runts_line' => $values['runts_line'],
                'budget_item_id' => $values['budget_item_id'],
            ], $fields),
        ];
    }

    /**
     * Apply the proposed classification (classic form, without JS).
     */
    public function applySimilarForm(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $ids = [];
        foreach ((array) $request->input('ids', []) as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $movementId = (int) $request->input('movement_id', 0);
        $originals = [];
        $movement = $movementId > 0 ? $this->treasury->find($movementId) : null;
        if ($movement !== null) {
            $originals = [
                'category' => (string) ($movement['category'] ?? ''),
                'runts_line' => (string) ($movement['runts_line'] ?? ''),
                'budget_item_id' => (string) (int) ($movement['budget_item_id'] ?? 0),
            ];
        }
        $updated = $this->treasury->applyClassification(array_values($ids), [
            'category' => (string) $request->input('category', ''),
            'runts_line' => (string) $request->input('runts_line', ''),
            'budget_item_id' => (string) $request->input('budget_item_id', ''),
        ], $request->ip(), $originals);
        $this->flash('success', __('treasury.similar_applied', ['count' => (string) $updated]));
        // Applying the proposal keeps the operator where they are: on the card that started it,
        // otherwise on the ledger.
        $backPath = $this->recordReturnPath($request);
        if ($backPath !== '') {
            redirect(self::withQuery($backPath, ['ret' => $this->listReturnPath($request)]));
        }
        redirect($this->listReturnPath($request));
    }

    /**
     * The list the operator was looking at when they chose “all filtered”, as a request.
     *
     * The browser sends the page query string in `select_scope`. The bulk sheet posts the values
     * to apply in the same request and several of them share their name with a ledger filter
     * (`account`, `category`, `runts_line`, `budget_item_id`, `beneficiary`, `from`/`to`,
     * `amount_from`/`amount_to`, `approval`…): reading the filters from that body would restrict
     * the selection to the rows that already carry the new value. Older pages (assets still in the
     * browser cache) post the filters as plain fields: keep that behaviour as a fallback.
     */
    private function selectScopeRequest(Request $request): Request
    {
        $scope = (string) $request->input('select_scope', '');
        if ($scope === '') {
            return $request;
        }
        if (str_starts_with($scope, '?')) {
            $scope = substr($scope, 1);
        }
        if (mb_strlen($scope) > 8000) {
            $scope = mb_substr($scope, 0, 8000);
        }
        $query = [];
        parse_str($scope, $query);
        // Only the list state belongs to the scope; the action payload never does.
        unset(
            $query['page'],
            $query['select_all'],
            $query['select_scope'],
            $query['movement_ids'],
            $query['target_account'],
            $query['_token'],
            $query['action'],
            $query['ajax']
        );

        return new Request('GET', '/treasury', $query, [], [], []);
    }

    private function ledgerFilters(Request $request): array
    {
        $direction = (string) $request->input('direction', '');
        if (!in_array($direction, TreasuryService::DIRECTIONS, true)) {
            $direction = '';
        }
        $account = \Socly\Services\TreasuryService::normalizeAccount((string) $request->input('account', ''));
        if ($account !== '' && !$this->treasury->accountExists($account)) {
            $account = '';
        }
        $category = trim((string) $request->input('category', ''));
        if ($category !== '' && $category !== '__none__'
            && $category !== TreasuryService::MEMBER_FINANCIAL_FILTER
            && !in_array($category, array_column($this->treasury->categoryOptions(), 'key'), true)) {
            $category = '';
        }
        $runtsLine = strtoupper(trim((string) $request->input('runts_line', '')));
        if ($runtsLine !== '' && $runtsLine !== '__NONE__' && !\Socly\Services\RuntsReportService::isKnownLine($runtsLine, 'expense')
            && !\Socly\Services\RuntsReportService::isKnownLine($runtsLine, 'income')) {
            $runtsLine = '';
        }
        if ($runtsLine === '__NONE__') {
            $runtsLine = '__none__';
        }
        $budgetItem = trim((string) $request->input('budget_item_id', ''));
        if ($budgetItem !== '__none__' && $budgetItem !== '__excluded__'
            && $budgetItem !== '__prev_year__' && (int) $budgetItem <= 0) {
            $budgetItem = '';
        }
        $period = (string) $request->input('period', '');
        if (!in_array($period, ['month', 'year', 'days30'], true)) {
            $period = '';
        }
        $approval = (string) $request->input('approval', '');
        if (!in_array($approval, ['pending', 'approved'], true)) {
            $approval = '';
        }
        $anomaly = (string) $request->input('anomaly', '') === '1' ? '1' : '';
        // Supplier drill-down from “Gestione Controparti”: exact name, case/space insensitive.
        // Merge suggestions can pass several spellings (`names[]`) so the popup lists every variant.
        $beneficiary = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('beneficiary', '')));
        if (mb_strlen($beneficiary) > 190) {
            $beneficiary = mb_substr($beneficiary, 0, 190);
        }
        // Free-text counterparty search of the visible filter bar: partial, case-insensitive, every
        // word must hit the same counterparty (free-text beneficiary or linked member).
        $counterparty = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('counterparty', '')));
        if (mb_strlen($counterparty) > 190) {
            $counterparty = mb_substr($counterparty, 0, 190);
        }
        $beneficiaries = [];
        $rawNames = $request->input('names', []);
        if (!is_array($rawNames)) {
            $rawNames = [];
        }
        foreach ($rawNames as $piece) {
            $piece = trim((string) preg_replace('/\s+/u', ' ', (string) $piece));
            if ($piece === '') {
                continue;
            }
            if (mb_strlen($piece) > 190) {
                $piece = mb_substr($piece, 0, 190);
            }
            $beneficiaries[mb_strtolower($piece)] = $piece;
            if (count($beneficiaries) >= 40) {
                break;
            }
        }
        $beneficiaries = array_values($beneficiaries);
        $from = $this->isoDate((string) $request->input('from', ''));
        $to = $this->isoDate((string) $request->input('to', ''));
        // Amount range (“da / a”): parsed like the movement form accepts money (1.234,56 / 1234.56).
        $amountFrom = TreasuryService::normalizeAmountFilter((string) $request->input('amount_from', ''));
        $amountTo = TreasuryService::normalizeAmountFilter((string) $request->input('amount_to', ''));
        if ($amountFrom !== '' && $amountTo !== '' && (float) $amountFrom > (float) $amountTo) {
            // A reversed range still means “between”: swap it instead of returning nothing.
            [$amountFrom, $amountTo] = [$amountTo, $amountFrom];
        }
        $month = (int) $request->input('month', 0);
        if ($month < 1 || $month > 12) {
            $month = 0;
        }
        $year = (int) $request->input('year', 0);
        if ($year < 1900 || $year > 2200) {
            $year = 0;
        }
        // An explicit month/year replaces the relative presets (“this month”, “last 30 days”…).
        if ($month > 0 || $year > 0) {
            $period = '';
        }
        if ($from === '' && $to === '' && $period !== '') {
            [$from, $to] = match ($period) {
                'month' => [date('Y-m-01'), date('Y-m-t')],
                'year' => [date('Y-01-01'), date('Y-12-31')],
                default => [date('Y-m-d', strtotime('-30 days')), date('Y-m-d')],
            };
        }
        // Explicit id list (Apri gruppo for identical duplicates).
        $ids = $this->idList((string) $request->input('ids', ''));
        $filters = [
            'direction' => $direction,
            'category' => $category,
            'runts_line' => $runtsLine,
            'budget_item_id' => $budgetItem,
            'account' => $account,
            'from' => $from,
            'to' => $to,
            'amount_from' => $amountFrom,
            'amount_to' => $amountTo,
            'period' => $period,
            'month' => $month > 0 ? (string) $month : '',
            'year' => $year > 0 ? (string) $year : '',
            'approval' => $approval,
            'anomaly' => $anomaly,
            'beneficiary' => $beneficiary,
            'counterparty' => $counterparty,
            'beneficiaries' => $beneficiaries,
            'no_counterparty' => (string) $request->input('no_counterparty', '') === '1' ? '1' : '',
            'ids' => $ids !== [] ? implode(',', array_values($ids)) : '',
        ];
        if ($anomaly === '1') {
            $filters['pattern_ids'] = $this->treasury->ledgerAnomalyIds();
        } elseif ($ids !== []) {
            $filters['pattern_ids'] = array_values($ids);
        }

        return $filters;
    }

    private function isoDate(string $value): string
    {
        $value = trim($value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    /**
     * Optional GET prefill for `/treasury/create` (statement “add missing”, loan/deposit shortcuts).
     * Returns a synthetic movement array so the form opens filled like a copy; null when empty.
     *
     * @return array<string,mixed>|null
     */
    private function createPrefillFromRequest(Request $request, string $defaultCategory, string $defaultDirection): ?array
    {
        $date = $this->isoDate((string) $request->input('movement_date', $request->input('date', '')));
        $amountRaw = trim((string) $request->input('amount', ''));
        $beneficiary = trim((string) $request->input('beneficiary', ''));
        $description = trim((string) $request->input('description', ''));
        $notes = trim((string) $request->input('notes', ''));
        $account = trim((string) $request->input('account', ''));
        $paymentMethod = trim((string) $request->input('payment_method', ''));
        $runtsLine = trim((string) $request->input('runts_line', ''));
        $budgetItemId = (int) $request->input('budget_item_id', 0);
        $direction = (string) $request->input('direction', $defaultDirection);
        if (!in_array($direction, ['income', 'expense', 'transfer'], true)) {
            $direction = $defaultDirection;
        }
        $category = trim((string) $request->input('category', $defaultCategory));
        $hasAny = $date !== '' || $amountRaw !== '' || $beneficiary !== '' || $description !== ''
            || $notes !== '' || $account !== '' || $paymentMethod !== '' || $runtsLine !== ''
            || $budgetItemId > 0
            || ($category !== '' && $category !== $defaultCategory)
            || ($direction !== '' && $direction !== $defaultDirection);
        if (!$hasAny) {
            return null;
        }
        $amount = '';
        if ($amountRaw !== '') {
            $normalized = str_replace(["\xc2\xa0", ' ', '€'], '', $amountRaw);
            if (str_contains($normalized, ',') && str_contains($normalized, '.')) {
                $normalized = str_replace(['.', ','], ['', '.'], $normalized);
            } elseif (str_contains($normalized, ',')) {
                $normalized = str_replace(',', '.', $normalized);
            }
            if (is_numeric($normalized)) {
                $amount = number_format((float) $normalized, 2, '.', '');
            }
        }

        return [
            'direction' => $direction,
            'amount' => $amount,
            'movement_date' => $date !== '' ? $date : date('Y-m-d'),
            'category' => $category !== '' ? $category : $defaultCategory,
            'runts_line' => $runtsLine,
            'budget_item_id' => $budgetItemId > 0 ? $budgetItemId : '',
            'payment_method' => $paymentMethod,
            'account' => $account,
            'description' => mb_substr($description, 0, 500),
            'notes' => mb_substr($notes, 0, 2000),
            'beneficiary' => mb_substr($beneficiary, 0, 190),
        ];
    }

    /**
     * Ledger state carried by the `ret` parameter, cleaned (only a relative `/treasury` path with the
     * ledger keys survives; no external host, scheme, fragment, backslash or unknown parameter).
     *
     * @return array<string,string>
     */
    private function listReturnQuery(Request $request): array
    {
        $raw = trim((string) $request->input('ret', ''));
        if ($raw === '' || mb_strlen($raw) > 2000 || preg_match('/[\x00-\x1f\x7f\\\\]/', $raw) === 1) {
            return [];
        }
        $parts = parse_url($raw);
        if (!is_array($parts)
            || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])
            || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
            return [];
        }
        if (rtrim((string) ($parts['path'] ?? ''), '/') !== '/treasury') {
            return [];
        }
        $query = is_string($parts['query'] ?? null) ? $parts['query'] : '';
        $parsed = [];
        if ($query !== '') {
            parse_str($query, $parsed);
        }
        $clean = [];
        foreach (['q', 'period', 'direction', 'category', 'account', 'approval', 'anomaly', 'month', 'year', 'sort', 'group', 'page', 'runts_line', 'budget_item_id', 'beneficiary', 'no_counterparty', 'ids', 'from', 'to', 'amount_from', 'amount_to'] as $key) {
            $value = $parsed[$key] ?? null;
            if (!is_scalar($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value === '' || mb_strlen($value) > 120) {
                continue;
            }
            $clean[$key] = $value;
        }
        if (isset($clean['sort']) && !in_array($clean['sort'], TreasuryService::SORTS, true)) {
            unset($clean['sort']);
        }
        if (isset($clean['group']) && $clean['group'] !== '1') {
            unset($clean['group']);
        }
        if (isset($clean['page'])) {
            $page = (int) $clean['page'];
            if ($page < 2) {
                unset($clean['page']);
            } else {
                $clean['page'] = (string) $page;
            }
        }
        // Multi-spelling supplier drill-down (“Mostra questi movimenti” on a merge group): the
        // filter is a list, so it cannot pass the scalar loop above. Keeping it here means the
        // prev/next arrows of a movement stay inside that counterparty group.
        $rawNames = $parsed['names'] ?? null;
        if (is_string($rawNames)) {
            $rawNames = [$rawNames];
        }
        if (is_array($rawNames)) {
            $names = [];
            foreach ($rawNames as $piece) {
                if (!is_scalar($piece)) {
                    continue;
                }
                $piece = trim((string) preg_replace('/\s+/u', ' ', (string) $piece));
                if ($piece === '' || mb_strlen($piece) > 190) {
                    continue;
                }
                $names[mb_strtolower($piece)] = $piece;
                if (count($names) >= 40) {
                    break;
                }
            }
            if ($names !== []) {
                $clean['names'] = array_values($names);
            }
        }

        return $clean;
    }

    private function listReturnPath(Request $request): string
    {
        // A movement corrected from the member card comes back to that card, not to the ledger.
        $raw = trim((string) $request->input('ret', ''));
        if (preg_match('#^/members/[0-9]+$#', $raw) === 1) {
            return $raw;
        }
        $clean = $this->listReturnQuery($request);

        return '/treasury' . ($clean === [] ? '' : '?' . http_build_query($clean));
    }

    /**
     * Card the panel came from (“/treasury/12/edit”), used by the “apply to similar movements”
     * action so the operator stays on the record. Only that exact shape is accepted: no host, no
     * query (the ledger state is re-attached by the caller), no other screen.
     */
    private function recordReturnPath(Request $request): string
    {
        $raw = trim((string) $request->input('back', ''));
        if ($raw === '' || mb_strlen($raw) > 200) {
            return '';
        }
        $parts = parse_url($raw);
        if (!is_array($parts)
            || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])
            || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
            || isset($parts['query'])) {
            return '';
        }
        $path = (string) ($parts['path'] ?? '');

        return preg_match('#^/treasury/[0-9]+/edit$#', $path) === 1 ? $path : '';
    }

    /**
     * Append parameters to a relative path, keeping the existing query string.
     *
     * @param array<string,string> $params
     */
    private static function withQuery(string $path, array $params): string
    {
        $params = array_filter($params, static fn (string $value): bool => $value !== '');
        if ($params === []) {
            return $path;
        }

        return $path . (str_contains($path, '?') ? '&' : '?') . http_build_query($params);
    }

    /**
     * Cost centres for the movement year (preventivo of that year when it exists). Aligns any
     * already stored line onto that year before the select is rendered — except a line saved as
     * “Riferito all’anno precedente”, which belongs to last year’s preventivo on purpose.
     *
     * @param array<string,mixed> $movement
     * @return list<array{label:string,options:list<array{value:string,label:string,direction:string,category:string,year?:string}>}>
     */
    private function budgetItemsAlignedToMovement(array &$movement): array
    {
        $date = (string) ($movement['movement_date'] ?? date('Y-m-d'));
        $year = (int) substr($date !== '' ? $date : date('Y-m-d'), 0, 4);
        $assigned = (int) ($movement['budget_item_id'] ?? 0);
        // “Riferito all’anno precedente”: keep the line of last year’s preventivo as it is.
        if (!empty($movement['budget_item_prev_year'])
            && $assigned > 0
            && $this->budgets->itemYear($assigned) === $year - 1) {
            return $this->budgets->itemOptionsForMovement($year, 0);
        }
        $aligned = $this->budgets->alignItemToYear(
            $assigned,
            $year,
            (string) ($movement['category'] ?? ''),
            (string) ($movement['direction'] ?? '')
        );
        if ($aligned !== $assigned) {
            $movement['budget_item_id'] = $aligned > 0 ? $aligned : null;
        }

        return $this->budgets->itemOptionsForMovement($year, $aligned);
    }

    /**
     * Cost centres of the previous year’s preventivo: the “Riferito all’anno precedente” select.
     *
     * @param array<string,mixed> $movement
     * @return list<array{label:string,options:list<array{value:string,label:string,direction:string,category:string,year?:string}>}>
     */
    private function budgetItemsPreviousYear(array $movement): array
    {
        $date = (string) ($movement['movement_date'] ?? date('Y-m-d'));
        $year = (int) substr($date !== '' ? $date : date('Y-m-d'), 0, 4);
        if ($year < 2) {
            return [];
        }

        return $this->budgets->itemOptionsForMovement($year - 1);
    }

    /**
     * Ledger URL after a save, pointing at the row that was just created: the current filters and
     * sort are kept, the page is dropped (the new movement sits in the first batch) and
     * `highlight=<id>` drives the scroll + blink in the ledger script. Other return paths (e.g. the
     * member card) are left untouched: there is no ledger row to point at.
     *
     * @param array<string,string> $extra
     */
    private static function ledgerFocusPath(string $returnPath, int $movementId, array $extra = []): string
    {
        if ($movementId < 1 || !str_starts_with($returnPath, '/treasury')) {
            return $returnPath;
        }
        $path = $returnPath;
        $query = [];
        $mark = strpos($path, '?');
        if ($mark !== false) {
            parse_str(substr($path, $mark + 1), $query);
            $path = substr($path, 0, $mark);
        }
        unset($query['page']);
        $query = array_merge($query, $extra, ['highlight' => (string) $movementId]);

        return $path . '?' . http_build_query($query);
    }
}
