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
 * Budget — “Decreti” tab: the public-grant decrees of every year, one card per budget, with the
 * estimate line each decree refers to. The decrees arrive after the estimate is approved, so they
 * live here and never on the estimate page.
 *
 * @var list<array<string,mixed>> $budgets
 * @var array<int, list<array<string,mixed>>> $budget_decrees
 * @var array<int, array<string,mixed>> $decree_summaries
 * @var array<int, array{income:array<string,string>,expense:array<string,string>}> $decree_item_options
 * @var \Socly\Services\CurrencyService $currency
 * @var bool $canManage
 */
$budgets = is_array($budgets ?? null) ? $budgets : [];
$budgetDecrees = is_array($budget_decrees ?? null) ? $budget_decrees : [];
$decreeSummaries = is_array($decree_summaries ?? null) ? $decree_summaries : [];
$decreeItemOptions = is_array($decree_item_options ?? null) ? $decree_item_options : [];
$canManage = (bool) ($canManage ?? false);
$decreeAmount = static fn (float $value): string => number_format($value, 2, ',', '.');
$decreeItemGroups = static function (array $byDirection): array {
    $groups = [];
    foreach ([
        'income' => 'budget.decree_items_income',
        'expense' => 'budget.decree_items_expense',
    ] as $direction => $labelKey) {
        $options = [];
        foreach (($byDirection[$direction] ?? []) as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => (string) $label];
        }
        if ($options !== []) {
            $groups[] = ['label' => (string) __($labelKey), 'options' => $options];
        }
    }

    return $groups;
};
?>
<p class="setup-hint muted"><?= e(__('budget.decree_tab_lede')) ?></p>
<?php if ($budgets === []): ?>
    <div class="panel">
        <div class="empty-state">
            <strong><?= e(__('budget.empty_title')) ?></strong>
            <p><?= e(__('budget.empty_text')) ?></p>
        </div>
    </div>
<?php else: ?>
    <div class="budget-decree-list">
        <?php foreach ($budgets as $row): ?>
            <?php
            $decreeBudgetId = (int) ($row['id'] ?? 0);
            $decreeFiscalYear = (int) ($row['fiscal_year'] ?? 0);
            $decreeRows = is_array($budgetDecrees[$decreeBudgetId] ?? null) ? $budgetDecrees[$decreeBudgetId] : [];
            $decreeSummary = is_array($decreeSummaries[$decreeBudgetId] ?? null)
                ? $decreeSummaries[$decreeBudgetId]
                : \Socly\Services\BudgetService::decreeSummary($decreeRows);
            $decreeGroups = $decreeItemGroups(
                is_array($decreeItemOptions[$decreeBudgetId] ?? null) ? $decreeItemOptions[$decreeBudgetId] : []
            );
            ?>
            <article class="panel budget-decree-card" id="budget-decreti-<?= e((string) $decreeBudgetId) ?>">
                <header class="panel-header">
                    <div>
                        <h2 class="section-title"><?= e(__('budget.decree_title_year', ['year' => (string) $decreeFiscalYear])) ?></h2>
                        <p class="section-lede">
                            <?= e(__('budget.decree_card_lede', ['count' => (string) count($decreeRows)])) ?>
                        </p>
                    </div>
                    <div class="budget-decree-card-actions">
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('/budgets/' . $decreeBudgetId)) ?>"><?= e(__('budget.open')) ?></a>
                    </div>
                </header>
                <?php if ($decreeRows === []): ?>
                    <p class="setup-hint muted"><?= e(__('budget.decree_none')) ?></p>
                <?php else: ?>
                    <dl class="budget-decree-totals">
                        <div>
                            <dt><?= e(__('budget.decree_admitted')) ?></dt>
                            <dd><?= e($currency->format((float) ($decreeSummary['admitted_expense'] ?? 0))) ?></dd>
                        </div>
                        <div>
                            <dt><?= e(__('budget.decree_grant')) ?></dt>
                            <dd><?= e($currency->format((float) ($decreeSummary['grant_awarded'] ?? 0))) ?></dd>
                        </div>
                        <?php if (!empty($decreeSummary['volunteer_quota_enabled'])): ?>
                            <div>
                                <dt><?= e(__('budget.decree_volunteer_quota')) ?></dt>
                                <dd><?= e($currency->format((float) ($decreeSummary['volunteer_quota'] ?? 0))) ?></dd>
                            </div>
                            <div>
                                <dt><?= e(__('budget.decree_admitted_net')) ?></dt>
                                <dd><?= e($currency->format((float) ($decreeSummary['admitted_net'] ?? 0))) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                <?php endif; ?>
                <?php if ($decreeRows !== []): ?>
                    <ul class="budget-decree-items">
                        <?php foreach ($decreeRows as $decreeRow): ?>
                            <?php
                            $rowDecreeId = (int) ($decreeRow['id'] ?? 0);
                            $rowFigures = is_array($decreeRow['figures'] ?? null)
                                ? $decreeRow['figures']
                                : \Socly\Services\BudgetService::decreeFigures($decreeRow);
                            $rowReference = trim((string) ($decreeRow['decree_reference'] ?? ''));
                            $rowDate = trim((string) ($decreeRow['decree_date'] ?? ''));
                            $rowItemId = (int) ($decreeRow['budget_item_id'] ?? 0);
                            $rowItemDirection = (string) ($decreeRow['item_direction'] ?? '') === 'income'
                                ? 'income'
                                : 'expense';
                            ?>
                            <li class="budget-decree-item" data-budget-decree-row="<?= e((string) $rowDecreeId) ?>">
                                <div class="budget-decree-item-head">
                                    <div>
                                        <strong><?= e($rowReference !== '' ? $rowReference : __('budget.decree_no_reference')) ?></strong>
                                        <?php if ($rowDate !== ''): ?>
                                            <span class="muted"> · <?= e(format_date($rowDate)) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="budget-decree-item-link">
                                        <?php if ($rowItemId > 0): ?>
                                            <span class="badge badge-muted"><?= e(__($rowItemDirection === 'income' ? 'budget.decree_items_income' : 'budget.decree_items_expense')) ?></span>
                                            <span><?= e((string) ($decreeRow['item_label'] ?? '')) ?></span>
                                        <?php else: ?>
                                            <span class="muted"><?= e(__('budget.decree_item_unlinked')) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <dl class="budget-decree-figures">
                                    <div>
                                        <dt><?= e(__('budget.decree_admitted')) ?></dt>
                                        <dd><?= e($currency->format((float) ($rowFigures['admitted_expense'] ?? 0))) ?></dd>
                                    </div>
                                    <div>
                                        <dt><?= e(__('budget.decree_grant')) ?></dt>
                                        <dd><?= e($currency->format((float) ($rowFigures['grant_awarded'] ?? 0))) ?></dd>
                                    </div>
                                    <?php if (!empty($rowFigures['volunteer_quota_enabled'])): ?>
                                        <div>
                                            <dt><?= e(__('budget.decree_volunteer_quota')) ?></dt>
                                            <dd><?= e($currency->format((float) ($rowFigures['volunteer_quota'] ?? 0))) ?></dd>
                                        </div>
                                        <div>
                                            <dt><?= e(__('budget.decree_admitted_net')) ?></dt>
                                            <dd><?= e($currency->format((float) ($rowFigures['admitted_net'] ?? 0))) ?></dd>
                                        </div>
                                    <?php endif; ?>
                                </dl>
                                <?php if ($canManage && $rowDecreeId > 0): ?>
                                    <div class="budget-decree-item-actions">
                                        <details class="budget-decree-edit">
                                            <summary class="btn btn-ghost btn-sm"><?= e(__('budget.decree_edit')) ?></summary>
                                            <?= view_partial('budgets/_decree_form', [
                                                'budgetId' => $decreeBudgetId,
                                                'decree' => $decreeRow,
                                                'itemGroups' => $decreeGroups,
                                                'decreeAmount' => $decreeAmount,
                                            ]) ?>
                                        </details>
                                        <form method="post"
                                              action="<?= e(url('/budgets/' . $decreeBudgetId . '/decree/' . $rowDecreeId . '/delete')) ?>"
                                              data-confirm="<?= e(__('budget.decree_delete_confirm')) ?>">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-ghost btn-sm" type="submit"><?= e(__('common.delete')) ?></button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($canManage): ?>
                    <details class="budget-decree-add"<?= $decreeRows === [] ? ' open' : '' ?>>
                        <summary class="btn btn-sm"><?= e(__('budget.decree_add')) ?></summary>
                        <?= view_partial('budgets/_decree_form', [
                            'budgetId' => $decreeBudgetId,
                            'decree' => null,
                            'itemGroups' => $decreeGroups,
                            'decreeAmount' => $decreeAmount,
                        ]) ?>
                    </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
