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

/** @var array{movements:list<array>,balance:float,income:float,expense:float} $ledger */
/** @var list<array{key:string,label:string,items:list<array>}> $movement_groups */
/** @var array{auto_from_payments?:bool} $config */
/** @var list<array> $members */
/** @var list<array{key:string,label:string,builtin:bool}> $categories */
/** @var list<array{label:string,keys:list<string>}> $category_groups */
/** @var list<array{label:string,options:list<array{value:string,label:string}>}>|null $bulk_category_groups */
/** @var list<array{key:string,label:string,active:bool}> $accounts */
/** @var list<array{key:string,label:string,active:bool,income:float,expense:float,transfer_in:float,transfer_out:float,balance:float}> $account_balances */
/**
 * Top band of the page: today's liquidity plus the selected fiscal year.
 *
 * @var array{
 *     year:int,
 *     years:array<string,string>,
 *     fiscal:array<string,mixed>,
 *     budget:array<string,mixed>|null,
 *     budget_expense_percent:float,
 *     budget_income_percent:float,
 *     budget_expense_status:string,
 *     budget_income_status:string,
 *     cash_liquidity:float,
 *     bank_liquidity:float,
 *     wallets_year:array<string,array<string,mixed>>
 * } $overview
 */
/** @var list<array{label:string,keys:list<string>}> $payment_method_groups */
/** @var string $default_category */
/** @var string $search_query */
/** @var list<string> $beneficiaries */
/** @var bool $hasAnyMovements */
/** @var \Socly\Services\CurrencyService $currency */
$canManage = can('treasury.manage');
$sort = (string) ($ledger_sort ?? 'date_desc');
$filterPeriod = (string) ($filters['period'] ?? '');
$filterDirection = (string) ($filters['direction'] ?? '');
$filterCategory = (string) ($filters['category'] ?? '');
$filterAccount = (string) ($filters['account'] ?? '');
$advancedCount = (int) ($advanced_filters_count ?? 0);
$filterMonth = (string) ($filters['month'] ?? '');
$filterYear = (string) ($filters['year'] ?? '');
$filterBudget = (string) ($filters['budget_item_id'] ?? '');
$filterRunts = (string) ($filters['runts_line'] ?? '');
$filterApproval = (string) ($filters['approval'] ?? '');
$filterAnomaly = (string) ($filters['anomaly'] ?? '');
$filterBeneficiary = (string) ($filters['beneficiary'] ?? '');
$filterCounterparty = (string) ($filters['counterparty'] ?? '');
$filterAmountFrom = (string) ($filters['amount_from'] ?? '');
$filterAmountTo = (string) ($filters['amount_to'] ?? '');
// “Mostra questi movimenti” on a merge group filters by several spellings at once (`names[]`).
// They must travel with the pager, the drill-down links and the `ret` handed to the edit page:
// otherwise the prev/next arrows of a movement navigate the whole register.
$filterBeneficiaries = [];
if (is_array($filters['beneficiaries'] ?? null)) {
    foreach ($filters['beneficiaries'] as $beneficiaryName) {
        $beneficiaryName = trim((string) $beneficiaryName);
        if ($beneficiaryName !== '') {
            $filterBeneficiaries[] = $beneficiaryName;
        }
    }
}
$filterNoCounterparty = (string) ($filters['no_counterparty'] ?? '');
$rowAnomaliesMap = is_array($row_anomalies ?? null) ? $row_anomalies : [];
$filterIds = trim((string) ($filters['ids'] ?? ''));
$hasActiveFilters = trim((string) ($search_query ?? '')) !== ''
    || $filterPeriod !== ''
    || $filterDirection !== ''
    || $filterCategory !== ''
    || $filterAccount !== ''
    || $filterMonth !== ''
    || $filterYear !== ''
    || $filterBudget !== ''
    || $filterRunts !== ''
    || $filterApproval !== ''
    || $filterAnomaly !== ''
    || $filterCounterparty !== ''
    || $filterBeneficiary !== ''
    || $filterBeneficiaries !== []
    || $filterNoCounterparty !== ''
    || $filterAmountFrom !== ''
    || $filterAmountTo !== ''
    || $filterIds !== '';
// Pager: keep search, filters and sort when moving between pages (cost centre and Model D line too:
// the drill-down from budgets opens the ledger already filtered).
$pagerQuery = array_filter([
    'q' => (string) ($search_query ?? ''),
    'counterparty' => $filterCounterparty,
    'period' => $filterPeriod,
    'direction' => $filterDirection,
    'category' => $filterCategory,
    'account' => $filterAccount,
    'approval' => $filterApproval,
    'anomaly' => $filterAnomaly,
    'month' => $filterMonth,
    'year' => $filterYear,
    'budget_item_id' => $filterBudget,
    'runts_line' => $filterRunts,
    'beneficiary' => $filterBeneficiary,
    'no_counterparty' => $filterNoCounterparty,
    'amount_from' => $filterAmountFrom,
    'amount_to' => $filterAmountTo,
    'sort' => $sort,
    'group' => !empty($group_by_category) ? '1' : '0',
], static fn ($value): bool => (string) $value !== '');
// The multi-spelling supplier filter is a list, so it is added after the string filter above.
if ($filterBeneficiaries !== []) {
    $pagerQuery['names'] = $filterBeneficiaries;
}
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$pageUrl = static fn (int $p): string => url('/treasury?' . http_build_query(array_merge($pagerQuery, ['page' => $p])));
// “ret”: the ledger state (filters, sort, page) handed to the create/edit pages, so “Back”, a retry
// after a validation error and the redirect after a save come back to the same view.
$listQuery = $pagerQuery;
if ($currentPage > 1) {
    $listQuery['page'] = (string) $currentPage;
}
$listPath = '/treasury' . ($listQuery === [] ? '' : '?' . http_build_query($listQuery));
$retSuffix = '?ret=' . rawurlencode($listPath);
$pageWindow = $totalPages > 1 ? range(max(1, $currentPage - 2), min($totalPages, $currentPage + 2)) : [];
// Sortable column headers: the ledger keeps the order in a single `sort` key (`<column>_asc|_desc`),
// so a click on the active column flips the direction and a click on another column starts over.
$sortUrl = static function (string $next) use ($pagerQuery): string {
    $params = $pagerQuery;
    $params['sort'] = $next;
    unset($params['page']);

    return url('/treasury') . '?' . http_build_query($params);
};
$sortHeader = static function (string $column, string $labelKey, string $firstDirection = 'asc') use ($sort, $sortUrl): string {
    $active = str_starts_with($sort, $column . '_');
    $direction = $active ? substr($sort, strlen($column) + 1) : '';
    $next = $active
        ? $column . ($direction === 'asc' ? '_desc' : '_asc')
        : $column . ($firstDirection === 'desc' ? '_desc' : '_asc');
    $icon = $active ? ($direction === 'asc' ? '↑' : '↓') : '↕';
    $hint = $active
        ? (string) __($direction === 'asc' ? 'treasury.sort_current_asc' : 'treasury.sort_current_desc')
        : (string) __('treasury.sort_hint');

    return '<th class="th-sort' . ($active ? ' is-sorted' : '') . '">'
        . '<a href="' . e($sortUrl($next)) . '" title="' . e($hint) . '"'
        . ' aria-label="' . e(__($labelKey) . ' — ' . $hint) . '">'
        . e(__($labelKey)) . ' <span class="th-sort-icon" aria-hidden="true">' . $icon . '</span></a></th>';
};
$accountFilterOptions = [];
foreach (($accounts ?? []) as $accountOption) {
    $accountFilterOptions[(string) ($accountOption['key'] ?? '')] = (string) ($accountOption['label'] ?? '');
}
// Keeps the current filters (and the grouping) when jumping from a wallet card to the filtered ledger.
$ledgerParams = [];
$ledgerParams['group'] = !empty($group_by_category) ? '1' : '0';
if (trim((string) ($search_query ?? '')) !== '') {
    $ledgerParams['q'] = (string) $search_query;
}
if ($filterCounterparty !== '') {
    $ledgerParams['counterparty'] = $filterCounterparty;
}
if ($filterDirection !== '') {
    $ledgerParams['direction'] = $filterDirection;
}
if ($filterCategory !== '') {
    $ledgerParams['category'] = $filterCategory;
}
if ($filterPeriod !== '') {
    $ledgerParams['period'] = $filterPeriod;
}
if ($filterMonth !== '') {
    $ledgerParams['month'] = $filterMonth;
}
if ($filterYear !== '') {
    $ledgerParams['year'] = $filterYear;
}
if ($filterAnomaly !== '') {
    $ledgerParams['anomaly'] = '1';
}
if ($filterBeneficiary !== '') {
    $ledgerParams['beneficiary'] = $filterBeneficiary;
}
if ($filterBeneficiaries !== []) {
    $ledgerParams['names'] = $filterBeneficiaries;
}
if ($filterNoCounterparty !== '') {
    $ledgerParams['no_counterparty'] = '1';
}
if ($sort !== 'date_desc') {
    $ledgerParams['sort'] = $sort;
}
$accountFilterUrl = static function (string $accountKey) use ($ledgerParams): string {
    $params = $ledgerParams;
    if ($accountKey !== '') {
        $params['account'] = $accountKey;
    }
    return url('/treasury') . ($params !== [] ? '?' . http_build_query($params) : '');
};
// Supplier drill-down: “show every movement again” keeps the other filters.
$supplierResetParams = $ledgerParams;
unset($supplierResetParams['beneficiary'], $supplierResetParams['names'], $supplierResetParams['no_counterparty']);
$supplierResetUrl = url('/treasury') . ($supplierResetParams !== [] ? '?' . http_build_query($supplierResetParams) : '');
// Register drill-down for a row without any counterparty: clearing the filter keeps the rest.
$noCounterpartyResetParams = $ledgerParams;
unset($noCounterpartyResetParams['no_counterparty'], $noCounterpartyResetParams['beneficiary'], $noCounterpartyResetParams['names']);
$noCounterpartyResetUrl = url('/treasury') . ($noCounterpartyResetParams !== [] ? '?' . http_build_query($noCounterpartyResetParams) : '');
// “Spese previste”: the forecasts of the exercise live in its estimate — the header button opens
// that panel directly; without an estimate the budgets page is where the document is created.
$forecastBudgetId = (int) ($forecast_budget_id ?? 0);
$forecastYearLabel = (string) (int) ($overview['year'] ?? date('Y'));
$forecastButtonHref = $forecastBudgetId > 0
    ? url('/budgets/' . $forecastBudgetId) . '#budget-previsioni'
    : url('/budgets');
$forecastButtonHint = $forecastBudgetId > 0
    ? (string) __('treasury.forecasts_button_hint', ['year' => $forecastYearLabel])
    : (string) __('treasury.forecasts_button_no_budget', ['year' => $forecastYearLabel]);
?>
<div class="page-header">
    <div class="titles">
        <h1 class="page-title"><?= e(__('treasury.title')) ?></h1>
        <p class="page-lede"><?= e(__('treasury.lede')) ?></p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= e($forecastButtonHref) ?>" title="<?= e($forecastButtonHint) ?>"><?= e(__('treasury.forecasts_button')) ?></a>
        <a class="btn btn-ghost" href="<?= e(url('/treasury/f24')) ?>"><?= e(__('treasury.f24_title')) ?></a>
        <a class="btn btn-ghost" href="<?= e(url('/treasury/loans')) ?>"><?= e(__('treasury.loans_manage')) ?></a>
        <a class="btn btn-ghost" href="<?= e(url('/treasury/deposits')) ?>"><?= e(__('treasury.deposits_manage')) ?></a>
        <a class="btn btn-ghost" href="<?= e(url('/treasury/suppliers')) ?>"><?= e(__('treasury.suppliers_manage')) ?></a>
        <?php if ($canManage): ?>
            <a class="btn<?= empty($hasAnyMovements) ? ' is-first-cta' : '' ?>" href="<?= e(url('/treasury/create') . $retSuffix) ?>"><?= e(__('treasury.add_movement')) ?></a>
            <a class="btn-action-icon" href="<?= e(url('/treasury/import')) ?>" aria-label="<?= e(__('treasury.csv_import_button')) ?>" title="<?= e(__('treasury.csv_import_button')) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3l5 5h-3v6h-4V8H7l5-5zM5 19h14v2H5v-2z"/></svg>
            </a>
        <?php endif; ?>
        <a class="btn-action-icon" href="<?= e(url('/treasury/export')) ?>" aria-label="<?= e(__('treasury.csv_export_button')) ?>" title="<?= e(__('treasury.csv_export_button')) ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 21l-5-5h3v-6h4v6h3l-5 5zM5 3h14v2H5V3z"/></svg>
        </a>
    </div>
</div>

<?php
// ── Top band: “today” (liquidity) and “this year” (fiscal result) on two perspectives ──
$overviewData = is_array($overview ?? null) ? $overview : [];
$overviewYear = (int) ($overviewData['year'] ?? date('Y'));
$overviewYearOptions = is_array($overviewData['years'] ?? null) ? $overviewData['years'] : [];
$overviewPrevYear = isset($overviewData['prev_year']) && $overviewData['prev_year'] !== null
    ? (int) $overviewData['prev_year']
    : null;
$overviewNextYear = isset($overviewData['next_year']) && $overviewData['next_year'] !== null
    ? (int) $overviewData['next_year']
    : null;
// The stepper keeps every other filter (search, category, wallet, …) and only swaps the exercise.
$overviewYearUrl = static function (int $target) use ($pagerQuery): string {
    $params = $pagerQuery;
    unset($params['year']);
    $params['year'] = (string) $target;
    return url('/treasury?' . http_build_query($params));
};
$fiscal = is_array($overviewData['fiscal'] ?? null) ? $overviewData['fiscal'] : [];
$fiscalIncome = (float) ($fiscal['income'] ?? 0);
$fiscalExpense = (float) ($fiscal['expense'] ?? 0);
$fiscalResult = (float) ($fiscal['result'] ?? 0);
$fiscalOpening = (float) ($fiscal['opening'] ?? 0);
$fiscalClosing = (float) ($fiscal['closing'] ?? 0);
$restricted = is_array($fiscal['restricted'] ?? null) ? $fiscal['restricted'] : [];
$restrictedDeposits = (float) ($restricted['deposits'] ?? 0);
$restrictedLoans = (float) ($restricted['loans'] ?? 0);
$restrictedTotal = (float) ($restricted['total'] ?? 0);
$budgetSummary = is_array($overviewData['budget'] ?? null) ? $overviewData['budget'] : null;
$budgetExpensePercent = (float) ($overviewData['budget_expense_percent'] ?? 0);
$budgetIncomePercent = (float) ($overviewData['budget_income_percent'] ?? 0);
$walletYearFlows = is_array($overviewData['wallets_year'] ?? null) ? $overviewData['wallets_year'] : [];
// Same helpers of the budget comparison page: one bar per ceiling, traffic-light status.
$percentLabel = static fn (float $value): string => number_format($value, 0, ',', '.') . '%';
$barWidth = static fn (float $value): string => number_format(max(0.0, min(100.0, $value)), 1, '.', '');
$freeLiquidity = (float) $ledger['balance'] - $restrictedTotal;
?>
<section class="panel treasury-overview" data-treasury-kpi-scope="<?= (int) $overviewYear ?>">
    <div class="treasury-overview-head">
        <div class="treasury-overview-balance">
            <span class="treasury-overview-label"><?= e(__('treasury.overview_liquidity')) ?></span>
            <strong class="treasury-overview-value<?= (float) $ledger['balance'] < 0 ? ' is-negative' : '' ?>" data-treasury-kpi="balance"><?= e($currency->format((float) $ledger['balance'])) ?></strong>
            <?php if (!empty($account_balances)): ?>
                <?php // Every wallet under the liquidity figure: the small cards are the same drill-down as the filter. ?>
                <div class="treasury-wallets-grid is-compact" data-treasury-wallets>
                    <?php foreach ($account_balances as $wallet): ?>
                        <?php
                        $walletKey = (string) ($wallet['key'] ?? '');
                        $walletBalance = (float) ($wallet['balance'] ?? 0);
                        $walletActive = !empty($wallet['active']);
                        $walletSelected = $walletKey !== '' && $filterAccount === $walletKey;
                        $walletFlow = $walletYearFlows[$walletKey] ?? [];
                        $walletIncome = (float) ($walletFlow['income'] ?? 0);
                        $walletExpense = (float) ($walletFlow['expense'] ?? 0);
                        $walletTransfer = (float) ($walletFlow['transfer_in'] ?? 0) - (float) ($walletFlow['transfer_out'] ?? 0);
                        ?>
                        <a class="treasury-wallet<?= $walletSelected ? ' is-active' : '' ?><?= $walletActive ? '' : ' is-inactive' ?>"
                           href="<?= e($accountFilterUrl($walletSelected ? '' : $walletKey)) ?>"
                           title="<?= e($walletSelected ? __('treasury.filter_reset') : __('treasury.accounts_filter_hint')) ?>">
                            <span class="treasury-wallet-label">
                                <?= e((string) ($wallet['label'] ?? '')) ?>
                                <?php if (!$walletActive): ?>
                                    <span class="treasury-wallet-flag"><?= e(__('treasury.account_inactive_suffix')) ?></span>
                                <?php endif; ?>
                            </span>
                            <strong class="treasury-wallet-balance<?= $walletBalance < 0 ? ' is-negative' : '' ?>"><?= e($currency->format($walletBalance)) ?></strong>
                            <span class="treasury-wallet-meta">
                                <span class="is-income">+ <?= e($currency->format($walletIncome)) ?></span>
                                <span class="is-expense">− <?= e($currency->format($walletExpense)) ?></span>
                                <?php if ($walletTransfer !== 0.0): ?>
                                    <span class="is-transfer">↔ <?= e($currency->format($walletTransfer)) ?></span>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="treasury-overview-period">
            <label class="treasury-overview-period-label" for="treasury-overview-year"><?= e(__('treasury.overview_period_label')) ?></label>
            <div class="treasury-overview-period-controls">
                <?php if ($overviewPrevYear !== null): ?>
                    <a class="treasury-overview-year-step" href="<?= e($overviewYearUrl($overviewPrevYear)) ?>"
                       title="<?= e(__('treasury.overview_year_prev')) ?>" aria-label="<?= e(__('treasury.overview_year_prev')) ?>">‹</a>
                <?php else: ?>
                    <span class="treasury-overview-year-step is-disabled" aria-hidden="true">‹</span>
                <?php endif; ?>
                <form class="treasury-overview-year" method="get" action="<?= e(url('/treasury')) ?>" data-live-filter>
                    <?php foreach ($pagerQuery as $hiddenName => $hiddenValue): ?>
                        <?php if ((string) $hiddenName === 'year') { continue; } ?>
                        <?php if (is_array($hiddenValue)): ?>
                            <?php foreach ($hiddenValue as $hiddenItem): ?>
                                <input type="hidden" name="<?= e((string) $hiddenName) ?>[]" value="<?= e((string) $hiddenItem) ?>">
                            <?php endforeach; ?>
                        <?php else: ?>
                            <input type="hidden" name="<?= e((string) $hiddenName) ?>" value="<?= e((string) $hiddenValue) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?= field('select', [
                        'name' => 'year',
                        'id' => 'treasury-overview-year',
                        'label' => '',
                        'value' => (string) $overviewYear,
                        'context' => 'filter',
                        'include_empty' => false,
                        'options' => $overviewYearOptions,
                        'input_class' => 'treasury-overview-year-input',
                        'attrs' => ['aria-label' => (string) __('treasury.overview_period_label')],
                    ]) ?>
                    <noscript>
                        <button type="submit" class="btn btn-ghost btn-sm"><?= e(__('treasury.overview_year_apply')) ?></button>
                    </noscript>
                </form>
                <?php if ($overviewNextYear !== null): ?>
                    <a class="treasury-overview-year-step" href="<?= e($overviewYearUrl($overviewNextYear)) ?>"
                       title="<?= e(__('treasury.overview_year_next')) ?>" aria-label="<?= e(__('treasury.overview_year_next')) ?>">›</a>
                <?php else: ?>
                    <span class="treasury-overview-year-step is-disabled" aria-hidden="true">›</span>
                <?php endif; ?>
            </div>
            <?php if ($canManage || can('settings.manage')): ?>
                <div class="treasury-overview-actions">
                    <?php if ($canManage): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('/budgets')) ?>"><?= e(__('budget.title')) ?></a>
                    <?php endif; ?>
                    <?php if (can('settings.manage')): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('/settings#treasury-accounts')) ?>"><?= e(__('settings.treasury_accounts_title')) ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="treasury-overview-kpis">
        <article class="treasury-kpi">
            <span class="treasury-kpi-label"><?= e(__('treasury.overview_exercise', ['year' => (string) $overviewYear])) ?></span>
            <strong class="treasury-kpi-value<?= $fiscalResult < 0 ? ' is-negative' : '' ?>" data-treasury-kpi="result"><?= e($currency->format($fiscalResult)) ?></strong>
            <div class="treasury-overview-flows">
                <span class="is-income" data-treasury-kpi="income"><span aria-hidden="true">↓</span> <?= e($currency->format($fiscalIncome)) ?></span>
                <span class="is-expense" data-treasury-kpi="expense"><span aria-hidden="true">↑</span> <?= e($currency->format($fiscalExpense)) ?></span>
            </div>
            <p class="treasury-kpi-hint">
                <?= e(__('treasury.overview_opening', ['amount' => $currency->format($fiscalOpening)])) ?><br>
                <?= e(__('treasury.overview_closing', ['amount' => $currency->format($fiscalClosing)])) ?>
            </p>
        </article>
        <article class="treasury-kpi">
            <span class="treasury-kpi-label"><?= e(__('treasury.overview_budget', ['year' => (string) $overviewYear])) ?></span>
            <?php if ($budgetSummary === null): ?>
                <p class="treasury-kpi-hint"><?= e(__('treasury.overview_budget_none', ['year' => (string) $overviewYear])) ?></p>
                <a class="treasury-kpi-link" href="<?= e(url('/budgets')) ?>"><?= e(__('treasury.overview_budget_create')) ?> →</a>
            <?php else: ?>
                <div class="treasury-kpi-bars">
                    <div class="budget-progress" data-status="<?= e((string) ($overviewData['budget_expense_status'] ?? 'ok')) ?>" style="--pct: <?= e($barWidth($budgetExpensePercent)) ?>">
                        <span class="budget-progress-track"><span class="budget-progress-bar"></span></span>
                        <span class="budget-progress-label"><?= e($percentLabel($budgetExpensePercent)) ?></span>
                    </div>
                    <span class="treasury-kpi-bar-label"><?= e(__('treasury.overview_budget_expense', [
                        'spent' => $currency->format($fiscalExpense),
                        'planned' => $currency->format((float) ($budgetSummary['planned_expense'] ?? 0)),
                    ])) ?></span>
                    <div class="budget-progress" data-status="<?= e((string) ($overviewData['budget_income_status'] ?? 'ok')) ?>" style="--pct: <?= e($barWidth($budgetIncomePercent)) ?>">
                        <span class="budget-progress-track"><span class="budget-progress-bar"></span></span>
                        <span class="budget-progress-label"><?= e($percentLabel($budgetIncomePercent)) ?></span>
                    </div>
                    <span class="treasury-kpi-bar-label"><?= e(__('treasury.overview_budget_income', [
                        'actual' => $currency->format($fiscalIncome),
                        'planned' => $currency->format((float) ($budgetSummary['planned_income'] ?? 0)),
                    ])) ?></span>
                </div>
                <a class="treasury-kpi-link" href="<?= e(url('/budgets/' . (int) ($budgetSummary['id'] ?? 0))) ?>"><?= e(__('treasury.overview_budget_open')) ?> →</a>
            <?php endif; ?>
        </article>
        <article class="treasury-kpi">
            <span class="treasury-kpi-label"><?= e(__('treasury.overview_restricted')) ?></span>
            <?php if ($restrictedTotal > 0): ?>
                <strong class="treasury-kpi-value"><?= e($currency->format($restrictedTotal)) ?></strong>
                <p class="treasury-kpi-hint"><?= e(__('treasury.overview_restricted_meta', [
                    'deposits' => $currency->format($restrictedDeposits),
                    'loans' => $currency->format($restrictedLoans),
                ])) ?></p>
                <p class="treasury-kpi-hint"><?= e(__('treasury.overview_free', ['amount' => $currency->format($freeLiquidity)])) ?></p>
            <?php else: ?>
                <strong class="treasury-kpi-value is-muted"><?= e($currency->format(0.0)) ?></strong>
                <p class="treasury-kpi-hint"><?= e(__('treasury.overview_restricted_none')) ?></p>
            <?php endif; ?>
            <p class="treasury-kpi-hint muted"><?= e(__('treasury.overview_restricted_hint')) ?></p>
            <div class="treasury-kpi-links">
                <a class="treasury-kpi-link" href="<?= e(url('/treasury/deposits')) ?>"><?= e(__('treasury.deposits_manage')) ?></a>
                <a class="treasury-kpi-link" href="<?= e(url('/treasury/loans')) ?>"><?= e(__('treasury.loans_manage')) ?></a>
            </div>
        </article>
    </div>
</section>

<?php if (!empty($hasAnyMovements)): ?>
<?php
$categoryFilterOptions = [];
foreach ($categories as $categoryOption) {
    $categoryFilterOptions[(string) ($categoryOption['key'] ?? '')] = (string) ($categoryOption['label'] ?? '');
}
// “Rapporti finanziari con i soci” as a whole: the ledger filter that lists every category of the
// group in one screen (the drill-down of “Gestione prestiti”).
$categoryFilterOptions = [\Socly\Services\TreasuryService::MEMBER_FINANCIAL_FILTER => (string) __('treasury.cat_group_member_financial')]
    + $categoryFilterOptions;
// Month/year of the operation date: two extra visible filters for the most common reading
// (“March 2025”), next to the relative period presets.
$monthFilterOptions = [];
for ($monthIndex = 1; $monthIndex <= 12; $monthIndex++) {
    $monthFilterOptions[(string) $monthIndex] = (string) __('common.month_' . $monthIndex);
}
$yearFilterOptions = [];
foreach (($filter_years ?? []) as $yearValue) {
    $yearFilterOptions[(string) (int) $yearValue] = (string) (int) $yearValue;
}
if ($filterYear !== '' && !isset($yearFilterOptions[$filterYear])) {
    $yearFilterOptions = [$filterYear => $filterYear] + $yearFilterOptions;
}
?>
<form class="panel filter-bar members-filter treasury-filter" method="get" action="<?= e(url('/treasury')) ?>" role="search" data-treasury-filter>
    <div class="members-filter-row treasury-filter-row">
        <div class="members-filter-q">
            <?= field('search', [
                'name' => 'q',
                'id' => 'treasury-q',
                'label' => (string) __('treasury.search'),
                'value' => (string) ($search_query ?? ''),
                'context' => 'filter',
                'placeholder' => (string) __('treasury.search_placeholder'),
                'maxlength' => 120,
                'attrs' => ['enterkeyhint' => 'search', 'autocomplete' => 'off'],
            ]) ?>
        </div>
        <div class="members-filter-q treasury-filter-counterparty">
            <?= field('search', [
                'name' => 'counterparty',
                'id' => 'treasury-counterparty',
                'label' => (string) __('treasury.filter_counterparty'),
                'value' => $filterCounterparty,
                'context' => 'filter',
                'placeholder' => (string) __('treasury.filter_counterparty_placeholder'),
                'maxlength' => 190,
                'attrs' => ['enterkeyhint' => 'search', 'autocomplete' => 'off'],
            ]) ?>
        </div>
        <?= field('select', [
            'name' => 'period',
            'id' => 'treasury-period',
            'label' => (string) __('treasury.filter_period'),
            'value' => $filterPeriod,
            'context' => 'filter',
            'empty_label' => (string) __('treasury.period_all'),
            'options' => [
                'month' => (string) __('treasury.period_month'),
                'year' => (string) __('treasury.period_year'),
                'days30' => (string) __('treasury.period_days30'),
            ],
        ]) ?>
        <?= field('select', [
            'name' => 'direction',
            'id' => 'treasury-direction',
            'label' => (string) __('treasury.filter_direction'),
            'value' => $filterDirection,
            'context' => 'filter',
            'empty_label' => (string) __('treasury.direction_all'),
            'options' => [
                'income' => (string) __('treasury.income'),
                'expense' => (string) __('treasury.expense'),
                'transfer' => (string) __('treasury.direction_transfer'),
            ],
        ]) ?>
        <?= field('select', [
            'name' => 'month',
            'id' => 'treasury-month',
            'label' => (string) __('treasury.filter_month'),
            'value' => $filterMonth,
            'context' => 'filter',
            'empty_label' => (string) __('treasury.filter_month_all'),
            'options' => $monthFilterOptions,
        ]) ?>
        <?= field('select', [
            'name' => 'year',
            'id' => 'treasury-year',
            'label' => (string) __('treasury.filter_year'),
            'value' => $filterYear,
            'context' => 'filter',
            'empty_label' => (string) __('treasury.filter_year_all'),
            'options' => $yearFilterOptions,
        ]) ?>
        <div class="treasury-filter-tools">
            <button type="button" class="btn btn-ghost btn-sm treasury-filter-toggle" data-treasury-advanced-toggle
                    aria-controls="treasury-advanced-filters" aria-expanded="<?= $advancedCount > 0 ? 'true' : 'false' ?>">
                <?= e(__('treasury.filters_button')) ?>
                <?php if ($advancedCount > 0): ?><span class="treasury-filter-count"><?= $advancedCount ?></span><?php endif; ?>
            </button>
            <div class="treasury-group-toggle">
                <?= field('hidden', ['name' => 'group', 'value' => '0']) ?>
                <?= field('checkbox', [
                    'name' => 'group',
                    'id' => 'treasury-group',
                    'label' => (string) __('treasury.group_toggle'),
                    'value' => !empty($group_by_category) ? '1' : '',
                    'check_value' => '1',
                    'context' => 'inline',
                    'label_class' => 'treasury-group-toggle-text',
                ]) ?>
            </div>
            <?php if ($hasActiveFilters): ?>
                <a class="btn btn-ghost btn-sm treasury-filter-reset" href="<?= e(url('/treasury')) ?>"><?= e(__('treasury.filter_reset')) ?></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="treasury-advanced<?= $advancedCount > 0 ? ' is-open' : '' ?>" id="treasury-advanced-filters" data-treasury-advanced <?= $advancedCount > 0 ? '' : 'hidden' ?>>
        <div class="treasury-advanced-fields">
        <?php
        $categoryFilterOptions = $categoryFilterOptions ?? [];
        $categoryFilterOptions['__none__'] = (string) __('treasury.filter_none');
        ?>
        <?= field('select', [
            'name' => 'category',
            'id' => 'treasury-category-filter',
            'label' => (string) __('treasury.filter_category'),
            'value' => $filterCategory,
            'context' => 'filter',
            'empty_label' => (string) __('treasury.filter_all'),
            'options' => $categoryFilterOptions,
        ]) ?>
        <?php
        $runtsFilterGroups = is_array($runts_filter_groups ?? null) ? $runts_filter_groups : [];
        $runtsNoneGroup = [['label' => (string) __('treasury.filter_none_group'), 'options' => [['value' => '__none__', 'label' => (string) __('treasury.filter_none')]]]];
        $runtsGroupsForFilter = array_merge([], $runtsFilterGroups, $runtsNoneGroup);
        ?>
        <?= field('select', [
            'name' => 'runts_line',
            'id' => 'treasury-runts-filter',
            'label' => (string) __('runts.line_label'),
            'value' => (string) ($filters['runts_line'] ?? ''),
            'context' => 'filter',
            'empty_label' => (string) __('treasury.filter_all'),
            'groups' => $runtsGroupsForFilter,
            'options' => [],
        ]) ?>
        <?php
        // Cost centre filter: when the ledger already filters by year, only that preventivo.
        $budgetFilterGroups = is_array($budget_filter_groups ?? null) ? $budget_filter_groups : [];
        $filterYearInt = (int) $filterYear;
        if ($filterYearInt > 0) {
            $budgetFilterGroups = array_values(array_filter(
                $budgetFilterGroups,
                static function (array $group) use ($filterYearInt): bool {
                    foreach ((array) ($group['options'] ?? []) as $option) {
                        if ((int) ($option['year'] ?? 0) === $filterYearInt) {
                            return true;
                        }
                    }
                    $label = trim((string) ($group['label'] ?? ''));

                    return str_starts_with($label, (string) $filterYearInt);
                }
            ));
        }
        $budgetNoneGroup = [['label' => (string) __('treasury.filter_none_group'), 'options' => [
            ['value' => '__none__', 'label' => (string) __('treasury.filter_none')],
            ['value' => '__excluded__', 'label' => (string) __('treasury.filter_excluded')],
            ['value' => '__prev_year__', 'label' => (string) __('treasury.filter_prev_year')],
        ]]];
        $budgetGroupsForFilter = array_merge([], $budgetFilterGroups, $budgetNoneGroup);
        ?>
        <?= field('select', [
            'name' => 'budget_item_id',
            'id' => 'treasury-budget-filter',
            'label' => (string) __('treasury.budget_item'),
            'value' => (string) ($filters['budget_item_id'] ?? ''),
            'context' => 'filter',
            'empty_label' => (string) __('treasury.filter_all'),
            'groups' => $budgetGroupsForFilter,
            'options' => [],
        ]) ?>
        <?= field('select', [
            'name' => 'account',
            'id' => 'treasury-account-filter',
            'label' => (string) __('treasury.filter_account'),
            'value' => $filterAccount,
            'context' => 'filter',
            'empty_label' => (string) __('treasury.filter_all'),
            'options' => $accountFilterOptions,
        ]) ?>
        <?php
        // Size of the movement: the register stores the absolute amount, the direction is separate,
        // so this pair reads “da / a” for both income and expenses.
        $amountFilterAttrs = [
            'inputmode' => 'decimal',
            'autocomplete' => 'off',
            'data-treasury-amount-filter' => true,
        ];
        ?>
        <?= field('text', [
            'name' => 'amount_from',
            'id' => 'treasury-amount-from',
            'label' => (string) __('treasury.filter_amount_from'),
            'value' => $filterAmountFrom,
            'context' => 'filter',
            'placeholder' => (string) __('treasury.filter_amount_placeholder'),
            'maxlength' => 15,
            'attrs' => $amountFilterAttrs,
        ]) ?>
        <?= field('text', [
            'name' => 'amount_to',
            'id' => 'treasury-amount-to',
            'label' => (string) __('treasury.filter_amount_to'),
            'value' => $filterAmountTo,
            'context' => 'filter',
            'placeholder' => (string) __('treasury.filter_amount_placeholder'),
            'maxlength' => 15,
            'attrs' => $amountFilterAttrs,
        ]) ?>
        <?= field('text', [
            'name' => 'beneficiary',
            'id' => 'treasury-beneficiary-filter',
            'label' => (string) __('treasury.filter_beneficiary'),
            'value' => $filterBeneficiary,
            'context' => 'filter',
            'placeholder' => (string) __('treasury.filter_beneficiary_placeholder'),
            'maxlength' => 190,
            'list' => 'treasury-filter-beneficiaries',
            'attrs' => [
                'data-treasury-beneficiary-filter' => true,
                'autocomplete' => 'off',
            ],
        ]) ?>
        <datalist id="treasury-filter-beneficiaries">
            <?php foreach ((array) ($beneficiaries ?? []) as $beneficiaryOption): ?>
                <option value="<?= e((string) $beneficiaryOption) ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <?= field('select', [
            'name' => 'sort',
            'id' => 'treasury-sort',
            'label' => (string) __('treasury.sort_by'),
            'value' => $sort,
            'context' => 'filter',
            'include_empty' => false,
            'groups' => [
                [
                    'label' => (string) __('treasury.sort_group_date'),
                    'options' => [
                        ['value' => 'date_desc', 'label' => (string) __('treasury.sort_date_desc')],
                        ['value' => 'date_asc', 'label' => (string) __('treasury.sort_date_asc')],
                        ['value' => 'created_desc', 'label' => (string) __('treasury.sort_created_desc')],
                        ['value' => 'updated_desc', 'label' => (string) __('treasury.sort_updated_desc')],
                        ['value' => 'updated_asc', 'label' => (string) __('treasury.sort_updated_asc')],
                        ['value' => 'invoice_desc', 'label' => (string) __('treasury.sort_invoice_desc')],
                    ],
                ],
                [
                    'label' => (string) __('treasury.sort_group_columns'),
                    'options' => [
                        ['value' => 'description_asc', 'label' => (string) __('treasury.sort_description_asc')],
                        ['value' => 'description_desc', 'label' => (string) __('treasury.sort_description_desc')],
                        ['value' => 'method_asc', 'label' => (string) __('treasury.sort_method_asc')],
                        ['value' => 'method_desc', 'label' => (string) __('treasury.sort_method_desc')],
                        ['value' => 'income_desc', 'label' => (string) __('treasury.sort_income_desc')],
                        ['value' => 'income_asc', 'label' => (string) __('treasury.sort_income_asc')],
                        ['value' => 'expense_desc', 'label' => (string) __('treasury.sort_expense_desc')],
                        ['value' => 'expense_asc', 'label' => (string) __('treasury.sort_expense_asc')],
                    ],
                ],
            ],
        ]) ?>
        <?= field('select', [
            'name' => 'approval',
            'id' => 'treasury-approval',
            'label' => (string) __('treasury.filter_approval'),
            'include_empty' => false,
            'value' => (string) ($filters['approval'] ?? ''),
            'options' => [
                ['value' => '', 'label' => (string) __('treasury.approval_all')],
                ['value' => 'pending', 'label' => (string) __('treasury.approval_pending')],
                ['value' => 'approved', 'label' => (string) __('treasury.approval_approved')],
            ],
            'context' => 'filter',
        ]) ?>
        </div>
        <div class="treasury-advanced-flags">
        <?= field('checkbox', [
            'name' => 'no_counterparty',
            'id' => 'treasury-no-counterparty-filter',
            'label' => (string) __('treasury.filter_no_counterparty'),
            'hint' => (string) __('treasury.filter_no_counterparty_hint'),
            'value' => $filterNoCounterparty === '1' ? '1' : '',
            'check_value' => '1',
            'context' => 'filter',
            'label_class' => 'checkbox-row-lg',
            'attrs' => ['data-treasury-no-counterparty-filter' => true],
        ]) ?>
        <?= field('checkbox', [
            'name' => 'anomaly',
            'id' => 'treasury-anomaly-filter',
            'label' => (string) __('treasury.pattern_filter'),
            'hint' => (string) __('treasury.pattern_filter_hint'),
            'value' => $filterAnomaly === '1' ? '1' : '',
            'check_value' => '1',
            'context' => 'filter',
            'label_class' => 'checkbox-row-lg',
        ]) ?>
        </div>
    </div>
</form>
<?php endif; ?>

<?php if ($filterAnomaly === '1'): ?>
    <div class="setup-hint muted treasury-anomaly-notice">
        <?= e(__('treasury.pattern_filter_active', ['count' => (string) (int) ($total_rows ?? 0)])) ?>
    </div>
<?php endif; ?>

<?php $supplierFilterLabel = $filterBeneficiary !== '' ? $filterBeneficiary : implode(' · ', $filterBeneficiaries); ?>
<?php if ($supplierFilterLabel !== ''): ?>
    <div class="setup-hint muted treasury-supplier-notice" data-treasury-supplier-notice>
        <span><?= e(__('treasury.suppliers_filter_active', [
            'name' => $supplierFilterLabel,
            'count' => (string) (int) ($total_rows ?? 0),
        ])) ?></span>
        <a class="btn btn-ghost btn-sm" href="<?= e($supplierResetUrl) ?>"><?= e(__('treasury.suppliers_filter_clear')) ?></a>
    </div>
<?php endif; ?>

<?php if ($filterNoCounterparty === '1'): ?>
    <div class="setup-hint muted treasury-no-counterparty-notice">
        <span><?= e(__('treasury.no_counterparty_filter_active', ['count' => (string) (int) ($total_rows ?? 0)])) ?></span>
        <a class="btn btn-ghost btn-sm" href="<?= e($noCounterpartyResetUrl) ?>"><?= e(__('treasury.no_counterparty_filter_clear')) ?></a>
    </div>
<?php endif; ?>

<?= view_partial('treasury/_similar_probe', [
    'probe' => $similar_probe ?? null,
    'ret_path' => $listPath,
    'back_path' => '',
    'dismiss_url' => url($listPath),
]) ?>

<?php
// “Verifica movimenti doppi”: the drill-down from a duplicate warning opens the whole group with a
// decision — which row to keep — instead of a plain filtered list. The deletion keeps the chosen
// row untouched and is audited one row at a time by TreasuryService::deleteMany().
$duplicateGroup = is_array($duplicate_group ?? null) ? $duplicate_group : [];
if ($filterIds !== '' && count($duplicateGroup) > 1):
    $duplicateKeepOptions = [];
    foreach ($duplicateGroup as $duplicateOption) {
        $duplicateOptionId = (int) ($duplicateOption['id'] ?? 0);
        $duplicateOptionDesc = trim((string) ($duplicateOption['description'] ?? ''));
        $duplicateKeepOptions[(string) $duplicateOptionId] = trim(
            (format_date($duplicateOption['movement_date'] ?? null) ?: '—')
            . ' · ' . ($duplicateOptionDesc !== '' ? $duplicateOptionDesc : '—')
            . ' · ' . $currency->format((float) ($duplicateOption['amount'] ?? 0))
            . ' · #' . $duplicateOptionId
        );
    }
    // The oldest record is the default keeper: later copies are the ones imported twice.
    $duplicateKeeperId = (int) ($duplicateGroup[0]['id'] ?? 0);
    $duplicateExtraCount = max(1, count($duplicateGroup) - 1);
    // Every row opens its own card and comes back to this comparison, so the copies can be read
    // side by side before choosing the keeper.
    $dupesRetSuffix = '?ret=' . rawurlencode('/treasury?' . http_build_query(['ids' => $filterIds]));
    ?>
<section class="panel treasury-dupes" data-treasury-duplicates>
    <div class="panel-header treasury-dupes-head">
        <div>
            <h2 class="section-title"><?= e(__('treasury.duplicates_title')) ?></h2>
            <p class="section-lede"><?= e(__('treasury.duplicates_lede', ['count' => (string) count($duplicateGroup)])) ?></p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/treasury')) ?>"><?= e(__('treasury.duplicates_back')) ?></a>
    </div>
    <ul class="treasury-dupes-list">
        <?php foreach ($duplicateGroup as $duplicateRow): ?>
            <?php
            $duplicateRowId = (int) ($duplicateRow['id'] ?? 0);
            $duplicateRowDesc = trim((string) ($duplicateRow['description'] ?? ''));
            $duplicateRowAccount = \Socly\Services\TreasuryService::normalizeAccount((string) ($duplicateRow['account'] ?? ''));
            $duplicateRowIncome = (string) ($duplicateRow['direction'] ?? '') === 'income';
            ?>
            <li class="treasury-dupes-row">
                <span class="treasury-dupes-date"><?= e(format_date($duplicateRow['movement_date'] ?? null) ?: '—') ?></span>
                <span class="treasury-dupes-desc"><?= e($duplicateRowDesc !== '' ? $duplicateRowDesc : '—') ?></span>
                <span class="treasury-dupes-meta">
                    <?= e($duplicateRowAccount !== '' ? treasury_account_label($duplicateRowAccount) : '') ?>
                    <?php if ($canManage && $duplicateRowId > 0): ?>
                        <a class="treasury-dupes-id" href="<?= e(url('/treasury/' . $duplicateRowId . '/edit') . $dupesRetSuffix) ?>">#<?= $duplicateRowId ?></a>
                    <?php else: ?>
                        <span class="muted">#<?= $duplicateRowId ?></span>
                    <?php endif; ?>
                </span>
                <span class="treasury-dupes-amount <?= $duplicateRowIncome ? 'amount-income' : 'amount-expense' ?>">
                    <?= $duplicateRowIncome ? '+' : '−' ?><?= e($currency->format((float) ($duplicateRow['amount'] ?? 0))) ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
    <p class="treasury-dupes-hint"><?= e(__('treasury.duplicates_hint')) ?></p>
    <?php if ($canManage): ?>
        <form class="treasury-dupes-resolve" method="post" action="<?= e(url('/treasury/duplicates/resolve')) ?>"
              data-confirm="<?= e(__('treasury.duplicates_confirm', ['count' => (string) $duplicateExtraCount])) ?>"
              data-confirm-danger="1"
              data-confirm-second="<?= e(__('treasury.duplicates_confirm_second')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="ids" value="<?= e($filterIds) ?>">
            <?= field('select', [
                'name' => 'keep_id',
                'id' => 'treasury-dupes-keep',
                'label' => (string) __('treasury.duplicates_keep'),
                'value' => (string) $duplicateKeeperId,
                'context' => 'filter',
                'include_empty' => false,
                'options' => $duplicateKeepOptions,
            ]) ?>
            <button type="submit" class="btn btn-sm btn-danger">
                <?= e(__('treasury.duplicates_resolve', ['count' => (string) $duplicateExtraCount])) ?>
            </button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php $ledgerEndless = $totalPages > 1; ?>
<div class="panel" data-treasury-list<?php if ($ledgerEndless): ?>
     data-endless-list
     data-endless-url="<?= e(url('/treasury')) ?>"
     data-endless-page="<?= (int) $currentPage ?>"
     data-endless-pages="<?= (int) $totalPages ?>"
     data-endless-target="[data-treasury-rows]"
     data-endless-groups="[data-endless-group]"
     data-endless-groups-container="[data-endless-groups-container]"
     data-msg-endless-loading="<?= e(__('common.endless_loading')) ?>"
     data-msg-endless-done="<?= e(__('common.endless_done')) ?>"
     data-msg-endless-more="<?= e(__('common.endless_more')) ?>"
     data-msg-endless-error="<?= e(__('common.endless_error')) ?>"
     data-endless-total="<?= (int) ($total_rows ?? 0) ?>"<?php endif; ?>>
    <div class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('treasury.ledger')) ?></h2>
            <p class="section-lede"><?= e(__('treasury.ledger_lede')) ?></p>
        </div>
    </div>
    <?php $recurringRules = is_array($recurring_rules ?? null) ? $recurring_rules : []; ?>
    <?php if ($recurringRules !== []): ?>
        <div class="treasury-recurring" data-treasury-recurring-list>
            <h3 class="treasury-recurring-title"><?= e(__('treasury.recurring_title')) ?></h3>
            <div class="table-wrap embedded">
                <table class="data-table statistics-table">
                    <thead>
                    <tr>
                        <th><?= e(__('treasury.description')) ?></th>
                        <th><?= e(__('treasury.amount')) ?></th>
                        <th><?= e(__('treasury.recurring_frequency')) ?></th>
                        <th><?= e(__('treasury.recurring_next')) ?></th>
                        <th><?= e(__('treasury.recurring_status')) ?></th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recurringRules as $rule): ?>
                        <?php
                        $ruleId = (int) ($rule['id'] ?? 0);
                        $ruleActive = !empty($rule['is_active']);
                        $ruleFreq = (string) ($rule['frequency'] ?? 'monthly');
                        $ruleLabel = trim((string) ($rule['description'] ?? ''));
                        if ($ruleLabel === '') {
                            $ruleLabel = (string) __('treasury.recurring_default_description');
                        }
                        ?>
                        <tr>
                            <td title="<?= e($ruleLabel) ?>">
                                <?= e($ruleLabel) ?>
                                <?php if (!empty($rule['amount_variable'])): ?>
                                    <span class="badge badge-muted"><?= e(__('treasury.recurring_variable_badge')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= e($currency->format((float) ($rule['amount'] ?? 0))) ?></td>
                            <td><?= e(__('treasury.recurring_freq_' . $ruleFreq)) ?></td>
                            <td><?= e(format_date($rule['next_run_date'] ?? null) ?: '—') ?></td>
                            <td>
                                <span class="badge <?= $ruleActive ? 'badge-ok' : 'badge-muted' ?>">
                                    <?= e($ruleActive ? __('treasury.recurring_active') : __('treasury.recurring_paused')) ?>
                                </span>
                            </td>
                            <td class="doc-row-actions">
                                <?php if ($canManage): ?>
                                    <?= row_actions([
                                        [
                                            'icon' => $ruleActive ? 'toggle' : 'renew',
                                            'label' => $ruleActive ? __('treasury.recurring_pause') : __('treasury.recurring_resume'),
                                            'form_action' => url('/treasury/recurring/' . $ruleId . '/toggle'),
                                        ],
                                        [
                                            'icon' => 'delete',
                                            'label' => __('treasury.recurring_delete'),
                                            'danger' => true,
                                            'form_action' => url('/treasury/recurring/' . $ruleId . '/delete'),
                                            'form_attrs' => ['data-confirm' => __('treasury.recurring_delete_confirm')],
                                        ],
                                    ]) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    <?php $pendingCount = (int) ($pending_count ?? 0); ?>
    <?php if ($pendingCount > 0): ?>
        <div class="alert alert-warn treasury-pending-banner" role="status" data-treasury-pending-banner>
            <span><?= str_replace(':count', '<strong data-treasury-pending-count>' . $pendingCount . '</strong>', e(__('treasury.pending_banner', ['count' => ':count']))) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($canManage): ?>
        <div class="members-bulk-bar" data-treasury-bulk-bar aria-hidden="true"
             data-currency-display="<?= e($currency->display()) ?>"
             data-msg-total-income="<?= e(__('treasury.bulk_total_income')) ?>"
             data-msg-total-expense="<?= e(__('treasury.bulk_total_expense')) ?>"
             data-msg-total-net="<?= e(__('treasury.bulk_total_net')) ?>"
             data-msg-total-transfers="<?= e(__('treasury.bulk_total_transfers')) ?>">
            <div class="members-bulk-bar-inner">
                <span class="members-bulk-count" data-treasury-bulk-count>0</span>
                <span class="muted"><?= e(__('treasury.bulk_selected')) ?></span>
                <span class="treasury-bulk-total" data-treasury-bulk-total hidden></span>
                <div class="members-bulk-actions">
                    <button type="button" class="btn btn-sm btn-ghost" data-treasury-bulk-action="approve"><?= e(__('treasury.bulk_approve')) ?></button>
                    <button type="button" class="btn btn-sm btn-ghost" data-treasury-bulk-action="unapprove"><?= e(__('treasury.bulk_unapprove')) ?></button>
                    <span class="treasury-bulk-divider" aria-hidden="true"></span>
                    <label class="treasury-transfer-pick">
                        <span class="visually-hidden"><?= e(__('treasury.transfer_target')) ?></span>
                        <select class="sf-field__control treasury-transfer-select" name="target_account" data-treasury-transfer-target>
                            <option value=""><?= e(__('treasury.transfer_target')) ?></option>
                            <?php foreach (($accounts ?? []) as $accountOption): ?><?php if (empty($accountOption['active'])) { continue; } ?><option value="<?= e((string) $accountOption['key']) ?>"><?= e((string) $accountOption['label']) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <button type="button" class="btn btn-sm" data-treasury-bulk-action="transfer" disabled>
                        <span class="treasury-transfer-arrow" aria-hidden="true">↔</span>
                        <span><?= e(__('treasury.transfer_bulk')) ?></span>
                    </button>
                    <span class="muted treasury-transfer-hint" data-treasury-transfer-hint hidden></span>
                    <span class="treasury-bulk-divider" aria-hidden="true"></span>
                    <button type="button" class="btn btn-sm btn-ghost" data-treasury-bulk-action="edit">
                        <?= row_action_icon_svg('edit') ?>
                        <span><?= e(__('treasury.bulk_edit')) ?></span>
                    </button>
                    <span class="treasury-bulk-divider" aria-hidden="true"></span>
                    <button type="button" class="btn btn-sm btn-ghost is-danger" data-treasury-bulk-action="delete" data-confirm="<?= e(__('treasury.bulk_delete_confirm')) ?>">
                        <?= row_action_icon_svg('delete') ?>
                        <span><?= e(__('treasury.bulk_delete')) ?></span>
                    </button>
                </div>
            </div>
        </div>
        <form method="post" action="<?= e(url('/treasury/bulk')) ?>" data-treasury-bulk-form hidden
              data-msg-transfer-confirm="<?= e(__('treasury.transfer_confirm')) ?>"
              data-msg-transfer-target="<?= e(__('treasury.transfer_target_required')) ?>"
              data-msg-transfer-mixed="<?= e(__('treasury.transfer_mixed')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="" data-treasury-bulk-action-input>
            <input type="hidden" name="target_account" value="" data-treasury-transfer-hidden>
            <span data-treasury-bulk-id-host></span>
        </form>
        <?php
        // Bulk classification sheet: the same fields the operator would set one by one, each with a
        // “keep” default so only the chosen ones overwrite the current value.
        $bulkAccountOptions = [];
        foreach (($accounts ?? []) as $accountOption) {
            if (empty($accountOption['active'])) {
                continue;
            }
            $bulkAccountOptions[(string) $accountOption['key']] = (string) $accountOption['label'];
        }
        // Categories keep the same macro-groups as the movement sheet (income / expense / financial /
        // custom / other), taken from the single source of truth the service already exposes; the
        // “create a new category” entry is excluded because it makes no sense in bulk.
        $bulkCategoryGroups = is_array($bulk_category_groups ?? null) ? $bulk_category_groups : [];
        $bulkNoneGroup = [['label' => (string) __('treasury.filter_none_group'), 'options' => [['value' => '__none__', 'label' => (string) __('treasury.filter_none')]]]];
        // The cost centre gets its own wording (“Nessun centro di costo / progetto”): clearing it is
        // a classification choice, not a filter reset, and in bulk it stays available on any single year.
        $bulkBudgetNoneGroup = [['label' => (string) __('treasury.filter_none_group'), 'options' => [['value' => '__none__', 'label' => (string) __('treasury.bulk_edit_budget_none')]]]];
        $bulkRuntsGroups = array_merge(is_array($runts_filter_groups ?? null) ? $runts_filter_groups : [], $bulkNoneGroup);
        $bulkBudgetGroups = array_merge(is_array($budget_filter_groups ?? null) ? $budget_filter_groups : [], $bulkBudgetNoneGroup);
        // Payment methods keep the same groups as the movement form; there is no “clear” entry
        // because the column always holds a value (cash is implied by the cash wallet).
        $bulkMethodGroups = [];
        foreach (is_array($payment_method_groups ?? null) ? $payment_method_groups : [] as $methodGroup) {
            $methodOptions = [];
            foreach ((array) ($methodGroup['keys'] ?? []) as $methodKey) {
                $methodOptions[] = [
                    'value' => (string) $methodKey,
                    'label' => (string) __('treasury.method_' . $methodKey),
                ];
            }
            if ($methodOptions !== []) {
                $bulkMethodGroups[] = ['label' => (string) ($methodGroup['label'] ?? ''), 'options' => $methodOptions];
            }
        }
        // Counterparty: a linked member or a free-text supplier. The member list uses the same
        // labels as the movement sheet; `__none__` unlinks, an empty value keeps the current one.
        $bulkMemberOptions = [['value' => '__none__', 'label' => (string) __('treasury.bulk_edit_member_none')]];
        foreach (($members ?? []) as $member) {
            $bulkMemberLabel = trim((string) ($member['last_name'] ?? '') . ' ' . (string) ($member['first_name'] ?? ''));
            if (!empty($member['member_number'])) {
                $bulkMemberLabel .= ' (#' . (string) $member['member_number'] . ')';
            }
            $bulkMemberOptions[] = [
                'value' => (string) (int) $member['id'],
                'label' => $bulkMemberLabel,
            ];
        }
        ?>
        <dialog
            class="member-bulk-email-dialog"
            data-treasury-bulk-edit-dialog
            data-msg-summary="<?= e(__('treasury.bulk_edit_summary', ['count' => ':count'])) ?>"
            data-msg-account="<?= e(__('treasury.account')) ?>"
            data-msg-category="<?= e(__('treasury.category')) ?>"
            data-msg-method="<?= e(__('treasury.payment_method_label')) ?>"
            data-msg-runts="<?= e(__('runts.line_label')) ?>"
            data-msg-budget="<?= e(__('treasury.budget_item')) ?>"
            data-msg-description="<?= e(__('treasury.description')) ?>"
            data-msg-notes="<?= e(__('treasury.notes')) ?>"
            data-msg-member="<?= e(__('treasury.member')) ?>"
            data-msg-beneficiary="<?= e(__('treasury.counterparty')) ?>"
            data-msg-confirm="<?= e(__('treasury.bulk_edit_confirm', ['changes' => ':changes', 'count' => ':count'])) ?>"
            data-msg-none="<?= e(__('treasury.bulk_edit_none')) ?>"
            data-msg-budget-mixed-years="<?= e(__('treasury.bulk_edit_budget_mixed_years')) ?>"
            data-msg-runts-mixed-years="<?= e(__('treasury.bulk_edit_runts_mixed_years')) ?>"
        >
            <div class="member-leave-shell treasury-bulk-edit-shell">
                <div class="treasury-bulk-edit-head">
                    <h3 class="section-title"><?= e(__('treasury.bulk_edit_title')) ?></h3>
                    <p class="muted" data-treasury-bulk-edit-summary></p>
                    <p class="muted"><?= e(__('treasury.bulk_edit_lede')) ?></p>
                </div>
                <div class="treasury-bulk-edit-grid">
                    <?= field('select', [
                        'name' => '',
                        'label' => (string) __('treasury.account'),
                        'include_empty' => true,
                        'empty_label' => (string) __('treasury.bulk_edit_keep'),
                        'options' => $bulkAccountOptions,
                        'attrs' => ['data-treasury-bulk-edit-account' => true],
                    ]) ?>
                    <?= field('select', [
                        'name' => '',
                        'label' => (string) __('treasury.category'),
                        'include_empty' => true,
                        'empty_label' => (string) __('treasury.bulk_edit_keep'),
                        'groups' => $bulkCategoryGroups,
                        'options' => [],
                        'attrs' => ['data-treasury-bulk-edit-category' => true],
                    ]) ?>
                    <?= field('select', [
                        'name' => '',
                        'label' => (string) __('treasury.payment_method_label'),
                        'include_empty' => true,
                        'empty_label' => (string) __('treasury.bulk_edit_keep'),
                        'groups' => $bulkMethodGroups,
                        'options' => [],
                        'attrs' => ['data-treasury-bulk-edit-method' => true],
                    ]) ?>
                    <?= field('select', [
                        'name' => '',
                        'label' => (string) __('runts.line_label'),
                        'include_empty' => true,
                        'empty_label' => (string) __('treasury.bulk_edit_keep'),
                        'groups' => $bulkRuntsGroups,
                        'options' => [],
                        'attrs' => ['data-treasury-bulk-edit-runts' => true],
                    ]) ?>
                    <p class="muted treasury-bulk-edit-runts-hint" data-treasury-bulk-edit-runts-hint hidden></p>
                    <?= field('select', [
                        'name' => '',
                        'label' => (string) __('treasury.budget_item'),
                        'include_empty' => true,
                        'empty_label' => (string) __('treasury.bulk_edit_keep'),
                        'groups' => $bulkBudgetGroups,
                        'options' => [],
                        'attrs' => ['data-treasury-bulk-edit-budget' => true],
                        'hint' => '',
                    ]) ?>
                    <p class="muted treasury-bulk-edit-budget-hint" data-treasury-bulk-edit-budget-hint hidden></p>
                </div>
                <div class="treasury-bulk-edit-optional">
                    <?= field('checkbox', [
                        'name' => '',
                        'label' => (string) __('treasury.bulk_edit_counterparty_replace'),
                        'label_class' => 'checkbox-row-lg',
                        'checked' => false,
                        'attrs' => ['data-treasury-bulk-edit-counterparty-toggle' => true],
                    ]) ?>
                    <div class="treasury-bulk-edit-optional-body" data-treasury-bulk-edit-counterparty-block hidden>
                        <p class="muted"><?= e(__('treasury.bulk_edit_counterparty_hint')) ?></p>
                        <?= field('select', [
                            'name' => '',
                            'label' => (string) __('treasury.member'),
                            'include_empty' => true,
                            'empty_label' => (string) __('treasury.bulk_edit_keep'),
                            'options' => $bulkMemberOptions,
                            'attrs' => ['data-treasury-bulk-edit-member' => true],
                        ]) ?>
                        <?= field('text', [
                            'name' => '',
                            'label' => (string) __('treasury.counterparty'),
                            'placeholder' => (string) __('treasury.bulk_edit_beneficiary_hint'),
                            'maxlength' => 190,
                            'attrs' => [
                                'list' => 'treasury-bulk-beneficiaries',
                                'data-treasury-bulk-edit-beneficiary' => true,
                            ],
                        ]) ?>
                        <datalist id="treasury-bulk-beneficiaries">
                            <?php foreach ((array) ($beneficiaries ?? []) as $beneficiary): ?>
                                <option value="<?= e((string) $beneficiary) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <?= field('checkbox', [
                            'name' => '',
                            'label' => (string) __('treasury.bulk_edit_beneficiary_clear'),
                            'label_class' => 'checkbox-row',
                            'checked' => false,
                            'attrs' => ['data-treasury-bulk-edit-beneficiary-clear' => true],
                        ]) ?>
                    </div>
                </div>
                <div class="treasury-bulk-edit-optional">
                    <?= field('checkbox', [
                        'name' => '',
                        'label' => (string) __('treasury.bulk_edit_description_replace'),
                        'label_class' => 'checkbox-row-lg',
                        'checked' => false,
                        'attrs' => ['data-treasury-bulk-edit-description-toggle' => true],
                    ]) ?>
                    <div class="treasury-bulk-edit-optional-body" data-treasury-bulk-edit-description-block hidden>
                        <?= field('textarea', [
                            'name' => '',
                            'label' => (string) __('treasury.description'),
                            'rows' => 2,
                            'maxlength' => 500,
                            'attrs' => ['data-treasury-bulk-edit-description' => true],
                        ]) ?>
                    </div>
                </div>
                <div class="treasury-bulk-edit-optional">
                    <?= field('checkbox', [
                        'name' => '',
                        'label' => (string) __('treasury.bulk_edit_notes_replace'),
                        'label_class' => 'checkbox-row-lg',
                        'checked' => false,
                        'attrs' => ['data-treasury-bulk-edit-notes-toggle' => true],
                    ]) ?>
                    <div class="treasury-bulk-edit-optional-body" data-treasury-bulk-edit-notes-block hidden>
                        <?= field('textarea', [
                            'name' => '',
                            'label' => (string) __('treasury.notes'),
                            'rows' => 2,
                            'maxlength' => 2000,
                            'attrs' => ['data-treasury-bulk-edit-notes' => true],
                        ]) ?>
                    </div>
                </div>
                <div class="member-leave-actions">
                    <button type="button" class="btn btn-ghost" data-treasury-bulk-edit-cancel><?= e(__('common.cancel')) ?></button>
                    <button type="button" class="btn" data-treasury-bulk-edit-apply><?= e(__('treasury.bulk_edit_apply')) ?></button>
                </div>
            </div>
        </dialog>
    <?php endif; ?>
    <?php if ($movement_groups === []): ?>
        <div class="empty-state">
            <?php if (trim((string) ($search_query ?? '')) !== ''): ?>
                <strong><?= e(__('treasury.search_empty_title')) ?></strong>
                <?= e(__('treasury.search_empty_text', ['q' => (string) $search_query])) ?>
            <?php else: ?>
                <strong><?= e(__('treasury.empty_title')) ?></strong>
                <?= e(__('treasury.empty_text')) ?>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="doc-archive" data-endless-groups-container>
            <?php foreach ($movement_groups as $group): ?>
                <section class="doc-archive-group" data-endless-group="<?= e((string) $group['key']) ?>">
                    <header class="doc-archive-group-head">
                        <h3 class="doc-archive-group-title"><?= e((string) $group['label']) ?></h3>
                    </header>
                    <div class="table-wrap embedded">
                        <table class="treasury-ledger">
                            <thead>
                            <tr>
                                <?php if ($canManage): ?>
                                    <th class="treasury-col-check">
                                        <input
                                            type="checkbox"
                                            data-treasury-select-all
                                            aria-label="<?= e(__('treasury.select_all')) ?>"
                                        >
                                    </th>
                                <?php endif; ?>
                                <?= $sortHeader('date', 'treasury.operation_date') ?>
                                <?= $sortHeader('description', 'treasury.description') ?>
                                <?= $sortHeader('method', 'treasury.method') ?>
                                <th><?= e(__('treasury.details')) ?></th>
                                <?= $sortHeader('income', 'treasury.income', 'desc') ?>
                                <?= $sortHeader('expense', 'treasury.expense', 'desc') ?>
                                <th><?= e(__('treasury.actions')) ?></th>
                            </tr>
                            </thead>
                            <tbody data-treasury-rows>
                            <?php foreach ($group['items'] as $row): ?>
                                <?php
                                $isIncome = ($row['direction'] ?? '') === 'income';
                                $isTransfer = ($row['direction'] ?? '') === 'transfer';
                                $amount = (float) ($row['amount'] ?? 0);
                                $memberLabel = trim((string) (($row['last_name'] ?? '') . ' ' . ($row['first_name'] ?? '')));
                                $desc = trim((string) ($row['description'] ?? ''));
                                $rowNotes = trim((string) ($row['notes'] ?? ''));
                                $invoiceTitle = trim((string) ($row['invoice_title'] ?? ''));
                                $documentTypeKey = (string) ($row['document_type'] ?? '');
                                $documentTypeLabel = '';
                                if ($documentTypeKey !== '') {
                                    $documentTypeLabel = (string) __('treasury.document_type_' . $documentTypeKey);
                                    if ($documentTypeLabel === 'treasury.document_type_' . $documentTypeKey) {
                                        $documentTypeLabel = $documentTypeKey;
                                    }
                                }
                                if ($desc === '' && $invoiceTitle !== '') {
                                    $desc = $invoiceTitle;
                                }
                                if ($desc === '' && $isTransfer) {
                                    $desc = (string) __('treasury.kind_internal_transfer');
                                }
                                if ($desc === '' && $memberLabel !== '') {
                                    $desc = $memberLabel;
                                }
                                $rowId = (int) ($row['id'] ?? 0);
                                // The cash desk never needs the approval: a cash row is never “pending”.
                                $isPending = trim((string) ($row['approved_at'] ?? '')) === ''
                                    && \Socly\Services\TreasuryService::requiresApproval((string) ($row['account'] ?? ''));
                                $isSuperseded = trim((string) ($row['superseded_at'] ?? '')) !== '';
                                $supersededNote = trim((string) ($row['superseded_note'] ?? ''));
                                $supersededAccountLabel = '';
                                $supersededAccountRaw = trim((string) ($row['superseded_account'] ?? ''));
                                if ($supersededAccountRaw !== '') {
                                    // Custom wallets carry their own name: never show the slug.
                                    $supersededAccountLabel = treasury_account_label($supersededAccountRaw);
                                }
                                $editUrl = $canManage ? url('/treasury/' . $rowId . '/edit') . $retSuffix : '';
                                $accountKey = \Socly\Services\TreasuryService::normalizeAccount((string) ($row['account'] ?? ''));
                                $accountLabel = $accountKey !== '' ? treasury_account_label($accountKey) : '';
                                $methodRaw = trim((string) ($row['payment_method'] ?? ''));
                                $methodKey = $methodRaw !== '' ? \Socly\Services\TreasuryService::normalizePaymentMethod($methodRaw) : '';
                                $methodLabel = $methodKey !== '' ? (string) __('treasury.method_' . $methodKey) : '';
                                if ($methodKey !== '' && $methodLabel === 'treasury.method_' . $methodKey) {
                                    $methodLabel = $methodKey;
                                }
                                // Wallet first, method second: cash (and internal transfers) need no method.
                                $methodCell = $accountLabel !== '' ? $accountLabel : $methodLabel;
                                if ($accountLabel !== '' && $methodLabel !== '' && $methodKey !== 'cash') {
                                    $methodCell .= ' · ' . $methodLabel;
                                }
                                $transferLabel = '';
                                $transferRaw = trim((string) ($row['transfer_account'] ?? ''));
                                if ($isTransfer && $transferRaw !== '') {
                                    $transferLabel = treasury_account_label($transferRaw);
                                }
                                // Classification of the row, stacked in one small block in “Dettagli”.
                                $rowCategoryKey = trim((string) ($row['category'] ?? ''));
                                $rowCategoryLabel = $rowCategoryKey !== '' ? treasury_category_label($rowCategoryKey) : '';
                                $rowRuntsKey = strtoupper(trim((string) ($row['runts_line'] ?? '')));
                                $rowRuntsLabel = $rowRuntsKey !== '' ? \Socly\Services\RuntsReportService::lineLabelWithSection($rowRuntsKey) : '';
                                $rowBudgetLabel = trim((string) ($row['budget_item_label'] ?? ''));
                                $rowAnomalies = is_array($rowAnomaliesMap[$rowId] ?? null) ? $rowAnomaliesMap[$rowId] : [];
                                $rowAnomalyLabels = [];
                                $rowDuplicatePeerIds = [];
                                foreach ($rowAnomalies as $issue) {
                                    if (!is_array($issue)) {
                                        continue;
                                    }
                                    $message = trim((string) ($issue['message'] ?? ''));
                                    if ($message !== '') {
                                        $rowAnomalyLabels[] = $message;
                                    }
                                    if ((string) ($issue['code'] ?? '') === 'duplicate') {
                                        foreach ((array) ($issue['peer_ids'] ?? []) as $peerId) {
                                            $peerId = (int) $peerId;
                                            if ($peerId > 0) {
                                                $rowDuplicatePeerIds[$peerId] = $peerId;
                                            }
                                        }
                                        $rowDuplicatePeerIds[$rowId] = $rowId;
                                    }
                                }
                                $rowAnomalyText = implode(' · ', $rowAnomalyLabels);
                                $rowDuplicateIds = array_values($rowDuplicatePeerIds);
                                sort($rowDuplicateIds);
                                ?>
                                <tr
                                    class="treasury-row treasury-row-<?= $isTransfer ? 'transfer' : ($isIncome ? 'income' : 'expense') ?><?= $canManage && !$isSuperseded ? ' doc-row-editable' : '' ?><?= $isSuperseded ? ' is-superseded' : '' ?><?= $rowAnomalyLabels !== [] ? ' has-anomaly' : '' ?>"
                                    data-treasury-row="<?= $rowId ?>"
                                    data-treasury-approved="<?= $isPending ? '0' : '1' ?>"
                                    data-treasury-account="<?= e($accountKey) ?>"
                                    data-movement-year="<?= e((string) (int) substr((string) ($row['movement_date'] ?? ''), 0, 4)) ?>"
                                    data-treasury-amount="<?= e(number_format($amount, 2, '.', '')) ?>"
                                    data-treasury-direction="<?= $isTransfer ? 'transfer' : ($isIncome ? 'income' : 'expense') ?>"
                                    <?php if ($canManage && !$isSuperseded): ?>
                                        data-href="<?= e($editUrl) ?>"
                                        tabindex="0"
                                        role="link"
                                        aria-label="<?= e(__('treasury.edit') . ': ' . ($desc !== '' ? $desc : (string) $rowId)) ?>"
                                    <?php endif; ?>
                                >
                                    <?php if ($canManage): ?>
                                        <td class="treasury-col-check" data-stop-row-nav>
                                            <?php if (!$isSuperseded): ?>
                                                <?= field('checkbox', [
                                                    'name' => 'treasury_pick_' . $rowId,
                                                    'check_value' => (string) $rowId,
                                                    'label' => '',
                                                    'context' => 'inline',
                                                    'attrs' => ['data-treasury-select' => true],
                                                ]) ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <?= e(format_date($row['movement_date'] ?? null) ?: '—') ?>
                                        <?php if ($isPending): ?>
                                            <span class="badge badge-warn treasury-pending-badge"><?= e(__('treasury.pending')) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="treasury-row-desc">
                                        <?php if ($rowAnomalyLabels !== []): ?>
                                            <span
                                                class="member-anomaly-mark is-static"
                                                tabindex="0"
                                                role="img"
                                                data-stop-row-nav
                                                aria-label="<?= e(__('treasury.anomaly_aria') . ': ' . $rowAnomalyText) ?>"
                                                title="<?= e($rowAnomalyText) ?>"
                                            >
                                                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
                                                    <path fill="currentColor" d="M12 3.2 22 20.5H2L12 3.2zm0 5.3c-.7 0-1.2.5-1.1 1.2l.4 5.1h1.4l.4-5.1c.1-.7-.4-1.2-1.1-1.2zm0 8.3a1.15 1.15 0 1 0 0 2.3 1.15 1.15 0 0 0 0-2.3z"/>
                                                </svg>
                                                <span class="member-anomaly-tooltip"><?= e($rowAnomalyText) ?></span>
                                            </span>
                                        <?php endif; ?>
                                        <div class="treasury-row-desc-body">
                                        <?= e($desc !== '' ? $desc : '—') ?>
                                        <?php if (count($rowDuplicateIds) > 1): ?>
                                            <div class="treasury-row-anomaly-actions" data-stop-row-nav>
                                                <a class="btn btn-ghost btn-sm" href="<?= e(url('/treasury?ids=' . implode(',', $rowDuplicateIds))) ?>">
                                                    <?= e(__('treasury.anomaly_open_group')) ?>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($rowNotes !== ''): ?>
                                            <div class="muted treasury-row-notes" title="<?= e($rowNotes) ?>">
                                                <?= e(__('treasury.notes')) ?>: <?= e(mb_strimwidth($rowNotes, 0, 120, '…')) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($isSuperseded): ?>
                                            <span class="badge badge-muted treasury-superseded-badge">
                                                <?= e($supersededAccountLabel !== ''
                                                    ? __('treasury.superseded_badge_to', ['account' => $supersededAccountLabel])
                                                    : __('treasury.superseded_badge')) ?>
                                            </span>
                                            <?php if ($supersededNote !== ''): ?>
                                                <div class="muted treasury-superseded-note"><?= e($supersededNote) ?></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php $originAccount = trim((string) ($row['transfer_origin_account'] ?? '')); ?>
                                        <?php if ($originAccount !== ''): ?>
                                            <?php $originLabel = treasury_account_label($originAccount); ?>
                                            <span class="badge badge-ok treasury-superseded-badge"><?= e(__('treasury.transfer_origin_badge')) ?></span>
                                            <div class="muted treasury-superseded-note"><?= e(__('treasury.transfer_origin_note', [
                                                'account' => $originLabel,
                                                'date' => format_date($row['transfer_origin_date'] ?? null) ?: (string) ($row['transfer_origin_date'] ?? ''),
                                            ])) ?></div>
                                        <?php endif; ?>
                                        </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($isTransfer && $transferLabel !== ''): ?>
                                            <?= e($methodCell) ?> → <?= e($transferLabel) ?>
                                        <?php else: ?>
                                            <?= e($methodCell) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="treasury-row-details">
                                        <?php if ($rowCategoryLabel !== '' || $rowRuntsLabel !== '' || $rowBudgetLabel !== ''): ?>
                                            <div class="treasury-row-classification">
                                                <?php if ($rowCategoryLabel !== ''): ?>
                                                    <div class="treasury-row-classification-item"><span class="treasury-row-classification-label"><?= e(__('treasury.category')) ?>:</span> <?= e($rowCategoryLabel) ?></div>
                                                <?php endif; ?>
                                                <?php if ($rowRuntsLabel !== ''): ?>
                                                    <div class="treasury-row-classification-item"><span class="treasury-row-classification-label"><?= e(__('runts.line_label')) ?>:</span> <?= e($rowRuntsLabel) ?></div>
                                                <?php endif; ?>
                                                <?php if ($rowBudgetLabel !== ''): ?>
                                                    <div class="treasury-row-classification-item"><span class="treasury-row-classification-label"><?= e(__('treasury.budget_item')) ?>:</span> <?= e($rowBudgetLabel) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($memberLabel !== ''): ?><div><?= e($memberLabel) ?></div><?php endif; ?>
                                        <?php if (!empty($row['beneficiary'])): ?><div><?= e(__('treasury.supplier')) ?>: <?= e((string) $row['beneficiary']) ?></div><?php endif; ?>
                                        <?php if ($invoiceTitle !== '' && $invoiceTitle !== $desc): ?><div><?= e(__('treasury.invoice_title')) ?>: <?= e($invoiceTitle) ?></div><?php endif; ?>
                                        <?php if ($documentTypeLabel !== ''): ?><div><?= e(__('treasury.document_type')) ?>: <?= e($documentTypeLabel) ?></div><?php endif; ?>
                                        <?php if (!empty($row['invoice_number'])): ?><div><?= e(__('treasury.doc_number')) ?>: <?= e((string) $row['invoice_number']) ?></div><?php endif; ?>
                                        <?php if (!empty($row['invoice_date'])): ?><div><?= e(__('treasury.doc_date')) ?>: <?= e(format_date($row['invoice_date']) ?: (string) $row['invoice_date']) ?></div><?php endif; ?>
                                        <?php if (!empty($row['invoice_due_date'])): ?><div><?= e(__('treasury.invoice_due_date')) ?>: <?= e(format_date($row['invoice_due_date']) ?: (string) $row['invoice_due_date']) ?></div><?php endif; ?>
                                        <?php if (!empty($row['amount_entered']) && !empty($row['amount_currency'])): ?><div><?= e(__('treasury.amount_original')) ?>: <?= e(number_format((float) $row['amount_entered'], 2, ',', '.')) ?> <?= e((string) $row['amount_currency']) ?></div><?php endif; ?>
                                        <?php if (!empty($row['withholding'])): ?>
                                            <?php
                                            // Withholding tax: the wallet paid the net, the gross is the cost that counts in the budget.
                                            $withholdingRateLabel = rtrim(rtrim(number_format((float) ($row['withholding_rate'] ?? 0), 2, ',', ''), '0'), ',');
                                            ?>
                                            <div><?= e(__('treasury.withholding_gross')) ?>: <?= e($currency->format((float) ($row['gross_amount'] ?? 0))) ?> · <?= e(__('treasury.withholding_tax_rate', ['rate' => $withholdingRateLabel])) ?>: <?= e($currency->format((float) ($row['withholding_amount'] ?? 0))) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($row['attachment_path'])): ?>
                                            <?php $rowAttachmentIsImage = preg_match('/\.(?:jpe?g|png|webp|gif)$/i', (string) $row['attachment_path']) === 1; ?>
                                            <div><a href="<?= e(url('/treasury/' . $rowId . '/attachment')) ?>"
                                                data-doc-preview-url="<?= e(url('/treasury/' . $rowId . '/attachment')) ?>"
                                                data-doc-preview-kind="<?= $rowAttachmentIsImage ? 'image' : 'pdf' ?>"
                                                data-doc-preview-title="<?= e(trim((string) ($row['description'] ?? '')) ?: (string) __('treasury.upload_document')) ?>"
                                                target="_blank" rel="noopener"><?= e(__('treasury.upload_document')) ?></a></div>
                                        <?php endif; ?>
                                        <?php if (empty($row['member_id']) && empty($row['beneficiary']) && empty($row['invoice_number']) && empty($row['invoice_title']) && $rowBudgetLabel === '' && $rowCategoryLabel === '' && $rowRuntsLabel === '' && empty($row['invoice_date']) && empty($row['attachment_path']) && $documentTypeLabel === ''): ?><?= e(__('treasury.none')) ?><?php endif; ?>
                                    </td>
                                    <td class="<?= $isTransfer ? 'amount-transfer' : 'amount-income' ?>"><?= $isIncome || $isTransfer ? ($isTransfer ? '↔ ' : '') . e($currency->format($amount)) : '—' ?></td>
                                    <td class="amount-expense">
                                        <?= $isIncome || $isTransfer ? '—' : e($currency->format($amount)) ?>
                                        <?php if (!$isIncome && !$isTransfer && !empty($row['withholding'])): ?>
                                            <span class="treasury-row-withholding-note muted"><?= e(__('treasury.withholding_net')) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="doc-row-actions" data-stop-row-nav>
                                        <?= row_actions([
                                            [
                                                'icon' => 'check',
                                                'label' => __('treasury.approve'),
                                                'show' => $canManage && $isPending,
                                                'form_action' => url('/treasury/' . $rowId . '/approve'),
                                                'form_attrs' => [
                                                    'data-treasury-approve' => true,
                                                    'data-treasury-id' => (string) $rowId,
                                                ],
                                            ],
                                            [
                                                'icon' => 'file',
                                                'label' => __('treasury.upload_document'),
                                                'show' => !empty($row['attachment_path']),
                                                'href' => !empty($row['attachment_path']) ? url('/treasury/' . $rowId . '/attachment') : '',
                                                'target' => '_blank',
                                                'rel' => 'noopener',
                                                'attrs' => [
                                                    'data-doc-preview-url' => !empty($row['attachment_path']) ? url('/treasury/' . $rowId . '/attachment') : '',
                                                    'data-doc-preview-kind' => preg_match('/\.(?:jpe?g|png|webp|gif)$/i', (string) ($row['attachment_path'] ?? '')) === 1 ? 'image' : 'pdf',
                                                    'data-doc-preview-title' => trim((string) ($row['description'] ?? '')),
                                                ],
                                            ],
                                            [
                                                'icon' => 'copy',
                                                'label' => __('treasury.copy_movement'),
                                                'show' => $canManage && !$isSuperseded,
                                                'href' => $canManage && !$isSuperseded ? url('/treasury/' . $rowId . '/copy') . $retSuffix : '',
                                            ],
                                            [
                                                'icon' => 'edit',
                                                'label' => __('treasury.edit'),
                                                'show' => $canManage,
                                                'href' => $editUrl,
                                            ],
                                            [
                                                'icon' => 'delete',
                                                'label' => __('treasury.delete'),
                                                'show' => $canManage && !$isSuperseded,
                                                'danger' => true,
                                                'form_action' => $canManage && !$isSuperseded ? url('/treasury/' . $rowId . '/delete') : '',
                                                'form_attrs' => [
                                                    'data-confirm' => __('treasury.delete_confirm'),
                                                    'data-confirm-danger' => '1',
                                                ],
                                                'hidden' => ['ret' => $listPath],
                                            ],
                                        ]) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($totalPages > 1): ?>
        <div class="endless-more" data-endless-sentinel>
            <span class="endless-spinner" aria-hidden="true"></span>
            <span class="endless-more-text" data-endless-status aria-live="polite"></span>
            <span class="endless-progress" aria-hidden="true"><span class="endless-progress-bar" data-endless-progress></span></span>
        </div>
        <nav class="list-pager" aria-label="<?= e(__('common.pager_aria')) ?>">
            <?php if ($currentPage > 1): ?>
                <a class="list-pager-step" href="<?= e($pageUrl($currentPage - 1)) ?>" rel="prev">← <?= e(__('common.pager_prev')) ?></a>
            <?php else: ?>
                <span class="list-pager-step is-disabled">← <?= e(__('common.pager_prev')) ?></span>
            <?php endif; ?>
            <div class="list-pager-pages">
                <?php $previousPage = 0; foreach ($pageWindow as $pageNumber): ?>
                    <?php if ($previousPage > 0 && $pageNumber > $previousPage + 1): ?>
                        <span class="list-pager-gap" aria-hidden="true">…</span>
                    <?php endif; ?>
                    <a class="list-pager-page<?= $pageNumber === $currentPage ? ' is-current' : '' ?>"
                       href="<?= e($pageUrl($pageNumber)) ?>"
                       <?= $pageNumber === $currentPage ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a>
                    <?php $previousPage = $pageNumber; ?>
                <?php endforeach; ?>
            </div>
            <?php if ($currentPage < $totalPages): ?>
                <a class="list-pager-step" href="<?= e($pageUrl($currentPage + 1)) ?>" rel="next"><?= e(__('common.pager_next')) ?> →</a>
            <?php else: ?>
                <span class="list-pager-step is-disabled"><?= e(__('common.pager_next')) ?> →</span>
            <?php endif; ?>
            <span class="muted list-pager-info"><?= e(__('common.pager_info', ['page' => (string) $currentPage, 'pages' => (string) $totalPages])) ?></span>
        </nav>
    <?php endif; ?>
</div>
