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

/**
 * Budget control - estimate vs final balance with deviation traffic lights.
 *
 * @var array<string,mixed> $comparison
 * @var \Socly\Services\CurrencyService $currency
 */
$budget = is_array($comparison['budget'] ?? null) ? $comparison['budget'] : [];
$budgetId = (int) ($budget['id'] ?? 0);
$sections = is_array($comparison['sections'] ?? null) ? $comparison['sections'] : [];
$totals = is_array($comparison['totals'] ?? null) ? $comparison['totals'] : [];
$unallocated = is_array($comparison['unallocated'] ?? null) ? $comparison['unallocated'] : [];
$statusLabels = [
    'ok' => __('budget.status_ok'),
    'warning' => __('budget.status_warning'),
    'over' => __('budget.status_over'),
];
$percentLabel = static fn (float $value): string => number_format($value, 0, ',', '.') . '%';
// Drill-down: every line opens the ledger with the movements that compose the “actual” figure.
$fiscalYear = (int) ($budget['fiscal_year'] ?? 0);
$openTitle = (string) __('budget.open_movements');
// The type saved in the estimate is a key (rent, utilities, ...): it must be shown translated.
$categoryLabels = is_array($category_labels ?? null) ? $category_labels : [];
$categoryText = static function (string $key) use ($categoryLabels): string {
    $key = trim($key);
    if ($key === '') {
        return '';
    }
    if (isset($categoryLabels[$key])) {
        return (string) $categoryLabels[$key];
    }
    try {
        $resolved = app(\Socly\Services\TreasuryService::class)->resolveCategoryFromLabel($key);
        if ($resolved !== null && isset($categoryLabels[$resolved])) {
            return (string) $categoryLabels[$resolved];
        }
    } catch (\Throwable) {
        // free label: it shows itself as it is
    }
    return str_replace('_', ' ', $key);
};
?>
<div class="page-header">
    <div class="titles">
        <p class="budget-eyebrow"><?= e(__('budget.compare_eyebrow')) ?></p>
        <h1 class="page-title"><?= e(__('budget.compare_title', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?></h1>
        <p class="page-lede"><?= e(__('budget.compare_lede')) ?></p>
    </div>
    <div class="actions budget-header-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/budgets/' . $budgetId)) ?>"><?= e(__('budget.open')) ?></a>
        <?= page_action_icon([
            'icon' => 'file',
            'label' => (string) __('budget.rendiconto_export'),
            'href' => url('/budgets/' . $budgetId . '/rendiconto'),
            'target' => '_blank',
            'rel' => 'noopener',
        ]) ?>
    </div>
</div>

<div class="budget-kpis">
    <div class="budget-kpi">
        <span class="budget-kpi-label"><?= e(__('budget.planned_expense')) ?></span>
        <strong><?= e($currency->format((float) ($totals['planned_expense'] ?? 0))) ?></strong>
    </div>
    <div class="budget-kpi">
        <span class="budget-kpi-label"><?= e(__('budget.actual_expense')) ?></span>
        <strong><?= e($currency->format((float) ($totals['actual_expense'] ?? 0))) ?></strong>
        <span class="budget-kpi-meta"><?= e($percentLabel((float) ($totals['expense_percent'] ?? 0))) ?></span>
    </div>
    <div class="budget-kpi">
        <span class="budget-kpi-label"><?= e(__('budget.planned_income')) ?></span>
        <strong><?= e($currency->format((float) ($totals['planned_income'] ?? 0))) ?></strong>
    </div>
    <div class="budget-kpi">
        <span class="budget-kpi-label"><?= e(__('budget.actual_income')) ?></span>
        <strong><?= e($currency->format((float) ($totals['actual_income'] ?? 0))) ?></strong>
        <span class="budget-kpi-meta"><?= e($percentLabel((float) ($totals['income_percent'] ?? 0))) ?></span>
    </div>
    <div class="budget-kpi">
        <span class="budget-kpi-label"><?= e(__('budget.compare_coverage')) ?></span>
        <strong><?= e($percentLabel((float) ($totals['coverage'] ?? 0))) ?></strong>
        <span class="budget-kpi-meta"><?= e(__('budget.compare_coverage_meta')) ?></span>
    </div>
    <div class="budget-kpi budget-kpi-need">
        <span class="budget-kpi-label"><?= e(__('budget.need_residual')) ?></span>
        <strong><?= e($currency->format((float) ($totals['planned_need'] ?? 0) - (float) ($totals['actual_need'] ?? 0))) ?></strong>
        <span class="budget-kpi-meta"><?= e(__('budget.need_planned_meta', ['amount' => $currency->format((float) ($totals['planned_need'] ?? 0))])) ?></span>
    </div>
</div>

<?php foreach ($sections as $section): ?>
    <section class="panel budget-compare-section">
        <header class="budget-compare-head">
            <h2 class="section-title"><?= e((string) ($section['title'] ?? '')) ?></h2>
            <span class="budget-compare-totals muted">
                <?= e(__('budget.section_totals', [
                    'planned' => $currency->format((float) ($section['planned_need'] ?? 0)),
                    'actual' => $currency->format((float) ($section['actual_need'] ?? 0)),
                ])) ?>
            </span>
        </header>
        <div class="table-wrap embedded">
            <table class="budget-compare-table">
                <thead>
                <tr>
                    <th><?= e(__('budget.item_label')) ?></th>
                    <th class="budget-th-amount"><?= e(__('budget.planned')) ?></th>
                    <th class="budget-th-amount"><?= e(__('budget.actual')) ?></th>
                    <th class="budget-th-amount"><?= e(__('budget.residual')) ?></th>
                    <th class="budget-th-progress"><?= e(__('budget.progress')) ?></th>
                    <th><?= e(__('budget.status')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($section['items'] as $item): ?>
                    <?php
                    $status = (string) $item['status'];
                    $percent = (float) $item['percent'];
                    $barWidth = max(0.0, min(100.0, $percent));
                    // Income above the plan is good news: show it as a positive figure, never with a minus sign.
                    $isIncomeItem = (string) ($item['direction'] ?? '') === 'income';
                    $residualValue = (float) $item['residual'];
                    $residualOvershoot = $isIncomeItem && $residualValue < 0;
                    $residualText = $isIncomeItem
                        ? ($residualOvershoot ? '+' : '') . $currency->format(abs($residualValue))
                        : $currency->format($residualValue);
                    $residualClass = $residualOvershoot
                        ? ' is-positive'
                        : (!$isIncomeItem && $residualValue < 0 ? ' is-negative' : '');
                    ?>
                    <tr class="budget-compare-row is-<?= e($status) ?> clickable-row"
                        data-href="<?= e(ledger_url(['budget_item_id' => (int) $item['id'], 'year' => $fiscalYear])) ?>"
                        data-movements-popup
                        data-movements-url="<?= e(movements_url([
                            'budget_item_id' => (int) $item['id'],
                            'year' => $fiscalYear,
                            'label' => (string) $item['label'],
                        ])) ?>"
                        data-movements-title="<?= e((string) $item['label']) ?>"
                        tabindex="0" role="link" title="<?= e($openTitle) ?>">
                        <td>
                            <span class="budget-compare-label"><?= e((string) $item['label']) ?></span>
                            <?php if ((string) ($item['category'] ?? '') !== ''): ?>
                                <span class="budget-compare-category muted"><?= e($categoryText((string) $item['category'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="budget-th-amount"><?= e($currency->format((float) $item['planned'])) ?></td>
                        <td class="budget-th-amount"><?= e($currency->format((float) $item['actual'])) ?></td>
                        <td class="budget-th-amount<?= $residualClass ?>"><?= e($residualText) ?></td>
                        <td class="budget-th-progress">
                            <div class="budget-progress" data-status="<?= e($status) ?>" style="--pct: <?= e(number_format($barWidth, 1, '.', '')) ?>">
                                <span class="budget-progress-track"><span class="budget-progress-bar"></span></span>
                                <span class="budget-progress-label"><?= e($percentLabel($percent)) ?></span>
                            </div>
                        </td>
                        <td><span class="budget-status <?= e($status) ?>"><?= e((string) ($statusLabels[$status] ?? $status)) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($section['items'] === []): ?>
                    <tr><td colspan="6" class="muted"><?= e(__('budget.section_empty')) ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>

<?php if ($unallocated !== []): ?>
    <section class="panel budget-compare-section budget-unallocated">
        <header class="budget-compare-head">
            <h2 class="section-title"><?= e(__('budget.unallocated_title', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?></h2>
            <p class="section-lede"><?= e(__('budget.unallocated_lede')) ?></p>
        </header>
        <div class="table-wrap embedded">
            <table class="budget-compare-table">
                <thead>
                <tr>
                    <th><?= e(__('treasury.category')) ?></th>
                    <th><?= e(__('budget.direction')) ?></th>
                    <th><?= e(__('budget.unallocated_reason')) ?></th>
                    <th class="budget-th-amount"><?= e(__('budget.movements')) ?></th>
                    <th class="budget-th-amount"><?= e(__('budget.actual')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($unallocated as $row): ?>
                    <?php
                    $reason = (string) ($row['reason'] ?? 'missing_line');
                    $reasonLabel = $reason === 'ambiguous'
                        ? (string) __('budget.unallocated_reason_ambiguous')
                        : (string) __('budget.unallocated_reason_missing');
                    ?>
                    <tr class="clickable-row"
                        data-href="<?= e(ledger_url([
                            'category' => (string) ($row['category'] ?? '') !== '' ? (string) $row['category'] : '__none__',
                            'direction' => (string) ($row['direction'] ?? ''),
                            'budget_item_id' => '__none__',
                            'year' => $fiscalYear,
                        ])) ?>"
                        data-movements-popup
                        data-movements-url="<?= e(movements_url([
                            'category' => (string) ($row['category'] ?? '') !== '' ? (string) $row['category'] : '__none__',
                            'direction' => (string) ($row['direction'] ?? ''),
                            'budget_item_id' => '__none__',
                            'year' => $fiscalYear,
                            'label' => (string) $row['label'],
                        ])) ?>"
                        data-movements-title="<?= e((string) $row['label']) ?>"
                        tabindex="0" role="link" title="<?= e($openTitle) ?>">
                        <td><?= e((string) $row['label']) ?></td>
                        <td><?= e((string) $row['direction'] === 'income' ? __('budget.direction_income') : __('budget.direction_expense')) ?></td>
                        <td class="muted"><?= e($reasonLabel) ?></td>
                        <td class="budget-th-amount"><?= e((string) $row['movements']) ?></td>
                        <td class="budget-th-amount"><?= e($currency->format((float) $row['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="setup-hint muted"><?= e(__('budget.unallocated_hint')) ?></p>
    </section>
<?php endif; ?>

<div class="budget-compare-footer">
    <p class="muted">
        <?= e(__('budget.reconcile_note', [
            'expense' => $currency->format((float) ($totals['actual_expense_all'] ?? 0)),
            'income' => $currency->format((float) ($totals['actual_income_all'] ?? 0)),
            'unallocated' => $currency->format(
                (float) ($totals['unallocated_expense'] ?? 0) + (float) ($totals['unallocated_income'] ?? 0)
            ),
        ])) ?>
    </p>
</div>

