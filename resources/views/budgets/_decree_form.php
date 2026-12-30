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
 * Budget — one public-grant decree form (add a new decree or edit an existing one).
 *
 * @var int $budgetId
 * @var array<string,mixed>|null $decree Row from BudgetService::decrees(); null for a new decree.
 * @var list<array{label:string,options:list<array{value:string,label:string}>}> $itemGroups
 * @var callable(float):string $decreeAmount
 */
$decreeRow = is_array($decree ?? null) ? $decree : [];
$decreeId = (int) ($decreeRow['id'] ?? 0);
$decreeFigures = is_array($decreeRow['figures'] ?? null)
    ? $decreeRow['figures']
    : \Socly\Services\BudgetService::decreeFigures([]);
$decreeAmount = is_callable($decreeAmount ?? null)
    ? $decreeAmount
    : static fn (float $value): string => number_format($value, 2, ',', '.');
$decreeBases = [
    'admitted' => (string) __('budget.decree_volunteer_base_admitted'),
    'planned' => (string) __('budget.decree_volunteer_base_planned'),
];
?>
<form method="post" action="<?= e(url('/budgets/' . (int) $budgetId . '/decree')) ?>" class="budget-decree-form">
    <?= csrf_field() ?>
    <?php if ($decreeId > 0): ?>
        <?= field('hidden', ['name' => 'decree_id', 'value' => (string) $decreeId]) ?>
    <?php endif; ?>
    <div class="budget-decree-grid">
        <?= field('select', [
            'name' => 'budget_item_id',
            'label' => (string) __('budget.decree_item'),
            'value' => (string) (int) ($decreeRow['budget_item_id'] ?? 0),
            'empty_label' => (string) __('budget.decree_item_none'),
            'groups' => $itemGroups,
            'options' => [],
            'hint' => (string) __('budget.decree_item_hint'),
            'context' => 'setup',
            'wrapper_class' => 'budget-decree-item-select',
        ]) ?>
        <?= field('text', [
            'name' => 'decree_reference',
            'label' => (string) __('budget.decree_reference'),
            'value' => (string) ($decreeRow['decree_reference'] ?? ''),
            'placeholder' => (string) __('budget.decree_reference_placeholder'),
            'context' => 'setup',
        ]) ?>
        <?= field('date', [
            'name' => 'decree_date',
            'label' => (string) __('budget.decree_date'),
            'value' => (string) ($decreeRow['decree_date'] ?? ''),
            'context' => 'setup',
        ]) ?>
    </div>
    <div class="budget-decree-grid">
        <?= field('text', [
            'name' => 'admitted_expense',
            'label' => (string) __('budget.decree_admitted'),
            'value' => (float) ($decreeFigures['admitted_expense'] ?? 0) > 0
                ? $decreeAmount((float) $decreeFigures['admitted_expense'])
                : '',
            'hint' => (string) __('budget.decree_admitted_hint'),
            'context' => 'setup',
            'wrapper_class' => 'budget-decree-amount',
            'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0,00'],
        ]) ?>
        <?= field('text', [
            'name' => 'grant_awarded',
            'label' => (string) __('budget.decree_grant'),
            'value' => (float) ($decreeFigures['grant_awarded'] ?? 0) > 0
                ? $decreeAmount((float) $decreeFigures['grant_awarded'])
                : '',
            'hint' => (string) __('budget.decree_grant_hint'),
            'context' => 'setup',
            'wrapper_class' => 'budget-decree-amount',
            'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0,00'],
        ]) ?>
    </div>
    <div class="budget-decree-grid">
        <?= field('checkbox', [
            'name' => 'volunteer_quota_enabled',
            'label' => (string) __('budget.decree_volunteer_enabled'),
            'checked' => (bool) ($decreeFigures['volunteer_quota_enabled'] ?? false),
            'context' => 'setup',
            'label_class' => 'checkbox-row setup-check',
            'wrapper_class' => 'budget-decree-volunteer-toggle',
        ]) ?>
        <?= field('text', [
            'name' => 'volunteer_quota_rate',
            'label' => (string) __('budget.decree_volunteer_rate'),
            'value' => (float) ($decreeFigures['volunteer_quota_rate'] ?? 0) > 0
                ? $decreeAmount((float) $decreeFigures['volunteer_quota_rate'])
                : '',
            'context' => 'setup',
            'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0'],
        ]) ?>
        <?= field('select', [
            'name' => 'volunteer_quota_base',
            'label' => (string) __('budget.decree_volunteer_base'),
            'value' => (string) ($decreeFigures['volunteer_quota_base'] ?? 'admitted'),
            'options' => $decreeBases,
            'include_empty' => false,
            'context' => 'setup',
        ]) ?>
    </div>
    <div class="budget-decree-actions">
        <button class="btn btn-sm" type="submit">
            <?= e($decreeId > 0 ? __('budget.decree_save_changes') : __('budget.decree_save')) ?>
        </button>
    </div>
</form>
