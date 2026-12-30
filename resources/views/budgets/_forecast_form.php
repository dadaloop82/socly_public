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
 * Budget — one “previsione” form (add a new hypothesis or edit an existing one).
 *
 * Same operation sheet as “Nuovo movimento” in the cash book: the two direction cards on top,
 * then the .tmf cards (amount/date, the hypothesis, the counterparty, the document).
 *
 * @var int $budgetId
 * @var array<string,mixed>|null $forecast Row from BudgetForecastService::forBudget(); null for a new one.
 * @var list<array{label:string,options:list<array{value:string,label:string}>}> $itemGroups
 */
$forecastRow = is_array($forecast ?? null) ? $forecast : [];
$forecastId = (int) ($forecastRow['id'] ?? 0);
$forecastItemId = (int) ($forecastRow['budget_item_id'] ?? 0);
$forecastDirection = (string) ($forecastRow['direction'] ?? 'expense') === 'income' ? 'income' : 'expense';
$forecastAmount = (float) ($forecastRow['amount'] ?? 0) > 0
    ? number_format((float) $forecastRow['amount'], 2, ',', '.')
    : '';
$basisOptions = [];
foreach (\Socly\Services\BudgetForecastService::BASES as $basisKey) {
    $basisOptions[$basisKey] = \Socly\Services\BudgetForecastService::basisLabel($basisKey);
}
// `committed` and `settled` follow the confirmed links: they are not typed by hand.
$statusOptions = [];
foreach (\Socly\Services\BudgetForecastService::STATUSES as $statusKey) {
    if (in_array($statusKey, ['committed', 'settled'], true)) {
        continue;
    }
    $statusOptions[$statusKey] = \Socly\Services\BudgetForecastService::statusLabel($statusKey);
}
$forecastStatus = (string) ($forecastRow['status'] ?? 'hypothesis');
if (!isset($statusOptions[$forecastStatus])) {
    // `committed` / `settled` follow the confirmed links: shown as they are, not editable here.
    $statusOptions[$forecastStatus] = \Socly\Services\BudgetForecastService::statusLabel($forecastStatus);
}
$action = $forecastId > 0
    ? url('/budgets/' . $budgetId . '/forecasts/' . $forecastId)
    : url('/budgets/' . $budgetId . '/forecasts');
?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="budget-forecast-form">
    <?= csrf_field() ?>
    <?= field('radio_cards', [
        'name' => 'direction',
        'label' => (string) __('budget.forecast_direction'),
        'value' => $forecastDirection,
        'required' => true,
        'wrapper_class' => 'treasury-direction-field tmf-direction',
        'cards_class' => 'treasury-direction-cards budget-forecast-direction-cards',
        // Same two cards as the cash book: money out in red, money in in green.
        'options' => [
            [
                'value' => 'expense',
                'label' => (string) __('budget.kind_expense'),
                'card_class' => 'is-expense',
                'icon' => '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M12 20.5 18.5 13h-4V3.5h-5V13h-4z"/></svg>',
            ],
            [
                'value' => 'income',
                'label' => (string) __('budget.kind_income'),
                'card_class' => 'is-income',
                'icon' => '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M12 3.5 5.5 11h4v9.5h5V11h4z"/></svg>',
            ],
        ],
    ]) ?>
    <div class="tmf">
        <section class="tmf-card tmf-card--economy">
            <header class="tmf-card-head">
                <h2 class="tmf-card-title"><?= e(__('budget.forecast_section_amount')) ?></h2>
            </header>
            <div class="tmf-grid tmf-grid--3">
                <div class="treasury-amount-field">
                    <?= field('text', [
                        'name' => 'amount',
                        'label' => (string) __('budget.forecast_amount'),
                        'value' => $forecastAmount,
                        'required' => true,
                        'placeholder' => '0,00',
                        'attrs' => ['inputmode' => 'decimal'],
                    ]) ?>
                </div>
                <?= field('date', [
                    'name' => 'expected_date',
                    'label' => (string) __('budget.forecast_expected_date'),
                    'value' => (string) ($forecastRow['expected_date'] ?? ''),
                ]) ?>
                <?= field('date', [
                    'name' => 'expected_date_to',
                    'label' => (string) __('budget.forecast_expected_date_to'),
                    'value' => (string) ($forecastRow['expected_date_to'] ?? ''),
                    'hint' => (string) __('budget.forecast_expected_date_hint'),
                ]) ?>
            </div>
        </section>
        <section class="tmf-card">
            <header class="tmf-card-head">
                <h2 class="tmf-card-title"><?= e(__('budget.forecast_section_forecast')) ?></h2>
            </header>
            <div class="tmf-grid tmf-grid--2">
                <?= field('text', [
                    'name' => 'title',
                    'label' => (string) __('budget.forecast_title'),
                    'value' => (string) ($forecastRow['title'] ?? ''),
                    'placeholder' => (string) __('budget.forecast_title_placeholder'),
                    'required' => true,
                ]) ?>
                <?= field('select', [
                    'name' => 'budget_item_id',
                    'label' => (string) __('budget.forecast_item'),
                    'value' => (string) $forecastItemId,
                    'empty_label' => (string) __('budget.forecast_item_none'),
                    'groups' => $itemGroups,
                    'options' => [],
                    'hint' => (string) __('budget.forecast_item_hint'),
                ]) ?>
                <?= field('select', [
                    'name' => 'basis',
                    'label' => (string) __('budget.forecast_basis'),
                    'value' => (string) ($forecastRow['basis'] ?? 'estimate'),
                    'options' => $basisOptions,
                    'include_empty' => false,
                ]) ?>
                <?= field('select', [
                    'name' => 'status',
                    'label' => (string) __('budget.forecast_status'),
                    'value' => $forecastStatus,
                    'options' => $statusOptions,
                    'include_empty' => false,
                    'hint' => (string) __('budget.forecast_status_hint'),
                ]) ?>
                <div class="tmf-span-2">
                    <?= field('textarea', [
                        'name' => 'hypothesis',
                        'label' => (string) __('budget.forecast_hypothesis'),
                        'value' => (string) ($forecastRow['hypothesis'] ?? ''),
                        'placeholder' => (string) __('budget.forecast_hypothesis_placeholder'),
                        'rows' => 3,
                    ]) ?>
                </div>
            </div>
        </section>
        <section class="tmf-card">
            <header class="tmf-card-head">
                <h2 class="tmf-card-title"><?= e(__('budget.forecast_section_party')) ?></h2>
            </header>
            <?= field('text', [
                'name' => 'counterparty',
                'label' => (string) __('budget.forecast_counterparty'),
                'value' => (string) ($forecastRow['counterparty'] ?? ''),
            ]) ?>
        </section>
        <section class="tmf-card">
            <header class="tmf-card-head">
                <h2 class="tmf-card-title"><?= e(__('budget.forecast_section_document')) ?></h2>
            </header>
            <?php if ((int) ($forecastRow['document_id'] ?? 0) > 0): ?>
                <p class="setup-hint">
                    <a href="<?= e(url('/files/' . (int) $forecastRow['document_id'])) ?>" target="_blank" rel="noopener">
                        <?= e((string) (($forecastRow['document_name'] ?? '') !== ''
                            ? $forecastRow['document_name']
                            : ($forecastRow['document_title'] ?? ''))) ?>
                    </a>
                </p>
                <?= field('checkbox', [
                    'name' => 'remove_document',
                    'label' => (string) __('budget.forecast_document_remove'),
                    'checked' => false,
                ]) ?>
            <?php endif; ?>
            <?= field('file', [
                'name' => 'forecast_document',
                'label' => (string) __('budget.forecast_document'),
                'hint' => (string) __('budget.forecast_document_hint'),
                'accept' => '.pdf,image/jpeg,image/png,image/webp,application/pdf',
                'button_label' => (string) __('budget.forecast_document_pick'),
                'button_class' => 'btn btn-ghost file-btn sf-field__file-btn',
                'as_button' => true,
            ]) ?>
        </section>
    </div>
    <div class="form-actions form-actions-end">
        <button class="btn" type="submit">
            <?= e($forecastId > 0 ? __('budget.forecast_save_changes') : __('budget.forecast_save')) ?>
        </button>
    </div>
</form>
