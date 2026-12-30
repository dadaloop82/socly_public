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
$directionOptions = [
    'expense' => (string) __('budget.kind_expense'),
    'income' => (string) __('budget.kind_income'),
];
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
    <div class="budget-forecast-grid">
        <?= field('text', [
            'name' => 'title',
            'label' => (string) __('budget.forecast_title'),
            'value' => (string) ($forecastRow['title'] ?? ''),
            'placeholder' => (string) __('budget.forecast_title_placeholder'),
            'required' => true,
            'context' => 'setup',
        ]) ?>
        <?= field('text', [
            'name' => 'amount',
            'label' => (string) __('budget.forecast_amount'),
            'value' => $forecastAmount,
            'required' => true,
            'context' => 'setup',
            'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0,00'],
        ]) ?>
        <?= field('select', [
            'name' => 'budget_item_id',
            'label' => (string) __('budget.forecast_item'),
            'value' => (string) $forecastItemId,
            'empty_label' => (string) __('budget.forecast_item_none'),
            'groups' => $itemGroups,
            'options' => [],
            'hint' => (string) __('budget.forecast_item_hint'),
            'context' => 'setup',
        ]) ?>
        <?= field('select', [
            'name' => 'direction',
            'label' => (string) __('budget.forecast_direction'),
            'value' => $forecastDirection,
            'options' => $directionOptions,
            'include_empty' => false,
            'context' => 'setup',
        ]) ?>
        <?= field('select', [
            'name' => 'basis',
            'label' => (string) __('budget.forecast_basis'),
            'value' => (string) ($forecastRow['basis'] ?? 'estimate'),
            'options' => $basisOptions,
            'include_empty' => false,
            'context' => 'setup',
        ]) ?>
        <?= field('date', [
            'name' => 'expected_date',
            'label' => (string) __('budget.forecast_expected_date'),
            'value' => (string) ($forecastRow['expected_date'] ?? ''),
            'context' => 'setup',
        ]) ?>
        <?= field('date', [
            'name' => 'expected_date_to',
            'label' => (string) __('budget.forecast_expected_date_to'),
            'value' => (string) ($forecastRow['expected_date_to'] ?? ''),
            'hint' => (string) __('budget.forecast_expected_date_hint'),
            'context' => 'setup',
        ]) ?>
        <?= field('text', [
            'name' => 'counterparty',
            'label' => (string) __('budget.forecast_counterparty'),
            'value' => (string) ($forecastRow['counterparty'] ?? ''),
            'context' => 'setup',
        ]) ?>
        <?= field('select', [
            'name' => 'status',
            'label' => (string) __('budget.forecast_status'),
            'value' => $forecastStatus,
            'options' => $statusOptions,
            'include_empty' => false,
            'hint' => (string) __('budget.forecast_status_hint'),
            'context' => 'setup',
        ]) ?>
    </div>
    <?= field('textarea', [
        'name' => 'hypothesis',
        'label' => (string) __('budget.forecast_hypothesis'),
        'value' => (string) ($forecastRow['hypothesis'] ?? ''),
        'placeholder' => (string) __('budget.forecast_hypothesis_placeholder'),
        'rows' => 3,
        'context' => 'setup',
    ]) ?>
    <div class="budget-forecast-document">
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
                'context' => 'setup',
                'label_class' => 'checkbox-row setup-check',
            ]) ?>
        <?php endif; ?>
        <?= field('file', [
            'name' => 'forecast_document',
            'label' => (string) __('budget.forecast_document'),
            'hint' => (string) __('budget.forecast_document_hint'),
            'accept' => '.pdf,image/jpeg,image/png,image/webp,application/pdf',
            'button_label' => (string) __('budget.forecast_document_pick'),
            'as_button' => true,
            'context' => 'setup',
        ]) ?>
    </div>
    <div class="budget-forecast-actions">
        <button class="btn btn-sm" type="submit">
            <?= e($forecastId > 0 ? __('budget.forecast_save_changes') : __('budget.forecast_save')) ?>
        </button>
    </div>
</form>
