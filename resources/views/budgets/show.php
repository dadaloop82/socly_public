sione<?php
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
 * Budget — inline-editable grid (sections + items).
 *
 * @var array<string,mixed> $budget
 * @var list<array{key:string,label:string,builtin?:bool}> $categories
 * @var \Socly\Services\CurrencyService $currency
 * @var bool $canManage
 */
$budgetId = (int) ($budget['id'] ?? 0);
$sections = is_array($budget['sections'] ?? null) ? $budget['sections'] : [];
$isApproved = (string) ($budget['status'] ?? '') === 'approved';
$approvedAt = trim((string) ($budget['approved_at'] ?? ''));
$approvedBy = trim((string) ($budget['approver_name'] ?? ''));
$budgetTitle = trim((string) ($budget['title'] ?? ''));
$currencySymbol = $currency->display();
$categoryGroups = is_array($category_groups ?? null) ? $category_groups : [];
$rowPartial = static fn (?array $row, string $sectionKey): string => view_partial('budgets/_row', [
    'row' => $row,
    'sectionKey' => $sectionKey,
    'categories' => $categories,
    'category_groups' => $categoryGroups,
    'currencySymbol' => $currencySymbol,
]);
// Public-grant decree: admitted expense, grant awarded, volunteer quota (figurative cost).
$decree = is_array($decree ?? null) ? $decree : \Socly\Services\BudgetService::decreeFigures($budget);
$decreeAmount = static fn (float $value): string => number_format($value, 2, ',', '.');
// Percentages read clean: 20 instead of 20,00 (one decimal kept when the rate has it).
$decreeRate = static fn (float $value): string => rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
// How much of the estimate the body did not recognise (negative when the decree cuts it).
$decreePlanned = (float) ($budget['planned_expense'] ?? 0);
$decreePrevDiff = $decreePlanned > 0 ? round((float) ($decree['admitted_expense'] ?? 0) - $decreePlanned, 2) : null;
?>
<div class="page-header">
    <div class="titles">
        <p class="budget-eyebrow"><?= e(__('budget.preventivo_eyebrow')) ?></p>
        <h1 class="page-title"><?= e(__('budget.title_year', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?></h1>
        <p class="page-lede">
            <?= e($budgetTitle !== '' ? $budgetTitle : __('budget.card_title_default')) ?>
            <span class="budget-badge <?= $isApproved ? 'is-approved' : 'is-draft' ?>"><?= e($isApproved ? __('budget.status_approved') : __('budget.status_draft')) ?></span>
        </p>
        <?php if ($isApproved && $approvedAt !== ''): ?>
            <p class="setup-hint muted"><?= e(__('budget.approved_meta', ['date' => format_datetime($approvedAt), 'name' => $approvedBy])) ?></p>
        <?php endif; ?>
        <?php if ($budgetId > 0): ?>
            <?= view_partial('partials/record_trail', ['entity' => 'budget', 'id' => $budgetId]) ?>
        <?php endif; ?>
    </div>
    <div class="actions budget-header-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/budgets')) ?>"><?= e(__('budget.all_budgets')) ?></a>
        <a class="btn btn-ghost btn-sm" href="<?= e(ledger_url(['year' => (int) ($budget['fiscal_year'] ?? 0)])) ?>"
           title="<?= e(__('budget.open_year_movements', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?>"><?= e(__('budget.open_year_movements', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?></a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/budgets/' . $budgetId . '/compare')) ?>"><?= e(__('budget.compare')) ?></a>
        <?= page_action_icon([
            'icon' => 'file',
            'label' => (string) __('budget.rendiconto_export'),
            'href' => url('/budgets/' . $budgetId . '/rendiconto'),
            'target' => '_blank',
            'rel' => 'noopener',
        ]) ?>
        <?php if ($canManage && !$isApproved): ?>
            <form method="post" action="<?= e(url('/budgets/' . $budgetId . '/approve')) ?>" data-confirm="<?= e(__('budget.approve_confirm')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn-sm" type="submit"><?= e(__('budget.approve')) ?></button>
            </form>
        <?php elseif ($canManage): ?>
            <form method="post" action="<?= e(url('/budgets/' . $budgetId . '/reopen')) ?>" data-confirm="<?= e(__('budget.reopen_confirm')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit"><?= e(__('budget.reopen')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>


<section class="panel budget-decree" id="budget-decree">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('budget.decree_title')) ?></h2>
            <p class="section-lede"><?= e(__('budget.decree_lede')) ?></p>
        </div>
    </header>
    <?php if ($decree['has_decree']): ?>
        <dl class="budget-decree-figures">
            <div>
                <dt><?= e(__('budget.decree_admitted')) ?></dt>
                <dd>
                    <?= e($currency->format($decree['admitted_expense'])) ?>
                    <?php if ($decreePrevDiff !== null): ?>
                        <span class="budget-decree-meta"><?= e(__('budget.decree_compare_prev_diff', ['amount' => ($decreePrevDiff > 0 ? '+' : '') . $currency->format($decreePrevDiff)])) ?></span>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt><?= e(__('budget.decree_grant')) ?></dt>
                <dd>
                    <?= e($currency->format($decree['grant_awarded'])) ?>
                    <?php if ($decree['grant_awarded'] > 0 && $decree['admitted_expense'] > 0): ?>
                        <span class="budget-decree-meta"><?= e(__('budget.decree_grant_share', ['percent' => $decreeRate($decree['grant_share'])])) ?></span>
                    <?php endif; ?>
                </dd>
            </div>
            <?php if ($decree['volunteer_quota_enabled']): ?>
                <div>
                    <dt><?= e(__('budget.decree_volunteer_quota')) ?></dt>
                    <dd>
                        <?= e($currency->format($decree['volunteer_quota'])) ?>
                        <span class="budget-decree-meta"><?= e($decreeRate($decree['volunteer_quota_rate']) . '%') ?></span>
                    </dd>
                </div>
                <div>
                    <dt><?= e(__('budget.decree_admitted_net')) ?></dt>
                    <dd><?= e($currency->format($decree['admitted_net'])) ?></dd>
                </div>
            <?php endif; ?>
        </dl>
    <?php else: ?>
        <p class="setup-hint muted"><?= e(__('budget.decree_none')) ?></p>
    <?php endif; ?>
    <?php if ($canManage): ?>
        <?php
        $decreeBases = [
            'admitted' => (string) __('budget.decree_volunteer_base_admitted'),
            'planned' => (string) __('budget.decree_volunteer_base_planned'),
        ];
        ?>
        <h3 class="setup-subhead"><?= e(__('budget.decree_edit')) ?></h3>
        <form method="post" action="<?= e(url('/budgets/' . $budgetId . '/decree')) ?>" class="budget-decree-form">
            <?= csrf_field() ?>
            <div class="budget-decree-grid">
                <?= field('text', [
                    'name' => 'decree_reference',
                    'label' => (string) __('budget.decree_reference'),
                    'value' => (string) $decree['reference'],
                    'placeholder' => (string) __('budget.decree_reference_placeholder'),
                    'context' => 'setup',
                ]) ?>
                <?= field('date', [
                    'name' => 'decree_date',
                    'label' => (string) __('budget.decree_date'),
                    'value' => (string) $decree['date'],
                    'context' => 'setup',
                ]) ?>
                <?= field('text', [
                    'name' => 'admitted_expense',
                    'label' => (string) __('budget.decree_admitted'),
                    'value' => $decree['admitted_expense'] > 0 ? $decreeAmount($decree['admitted_expense']) : '',
                    'hint' => (string) __('budget.decree_admitted_hint'),
                    'context' => 'setup',
                    'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0,00'],
                ]) ?>
                <?= field('text', [
                    'name' => 'grant_awarded',
                    'label' => (string) __('budget.decree_grant'),
                    'value' => $decree['grant_awarded'] > 0 ? $decreeAmount($decree['grant_awarded']) : '',
                    'hint' => (string) __('budget.decree_grant_hint'),
                    'context' => 'setup',
                    'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0,00'],
                ]) ?>
            </div>
            <div class="budget-decree-grid">
                <?= field('checkbox', [
                    'name' => 'volunteer_quota_enabled',
                    'label' => (string) __('budget.decree_volunteer_enabled'),
                    'checked' => (bool) $decree['volunteer_quota_enabled'],
                    'context' => 'setup',
                    'label_class' => 'checkbox-row setup-check',
                    'wrapper_class' => 'budget-decree-volunteer-toggle',
                ]) ?>
                <?= field('text', [
                    'name' => 'volunteer_quota_rate',
                    'label' => (string) __('budget.decree_volunteer_rate'),
                    'value' => $decree['volunteer_quota_rate'] > 0 ? $decreeAmount($decree['volunteer_quota_rate']) : '',
                    'context' => 'setup',
                    'attrs' => ['inputmode' => 'decimal', 'placeholder' => '0'],
                ]) ?>
                <?= field('select', [
                    'name' => 'volunteer_quota_base',
                    'label' => (string) __('budget.decree_volunteer_base'),
                    'value' => (string) $decree['volunteer_quota_base'],
                    'options' => $decreeBases,
                    'include_empty' => false,
                    'context' => 'setup',
                ]) ?>
            </div>
            <div class="budget-decree-actions">
                <button class="btn btn-sm" type="submit"><?= e(__('budget.decree_save')) ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>

<form
    method="post"
    action="<?= e(url('/budgets/' . $budgetId)) ?>"
    class="budget-grid-form"
    data-budget-grid
    data-currency-symbol="<?= e($currencySymbol) ?>"
    data-msg-remove-section="<?= e(__('budget.remove_section_confirm')) ?>"
    data-msg-autosave-pending="<?= e(__('budget.autosave_pending')) ?>"
    data-msg-autosave-saving="<?= e(__('budget.autosave_saving')) ?>"
    data-msg-autosave-saved="<?= e(__('budget.autosave_saved')) ?>"
    data-msg-autosave-error="<?= e(__('budget.autosave_error')) ?>"
    data-category-rename-url="<?= e(url('/treasury/categories/rename')) ?>"
    data-msg-category-rename="<?= e(__('budget.category_rename_prompt')) ?>"
    data-msg-generic-error="<?= e(__('common.error_generic')) ?>"
    <?php if ($canManage): ?><?= version_attrs('budget', ['id' => $budgetId, 'row_version' => (int) ($budget_version ?? ($budget['row_version'] ?? 0))]) ?><?php endif; ?>
>
    <?= csrf_field() ?>
    <?php if ($canManage): ?>
        <?= view_partial('partials/record_lock_notice', [
            'entity' => 'budget',
            'row' => $budget,
            'recordId' => $budgetId,
            'version' => (int) ($budget_version ?? ($budget['row_version'] ?? 0)),
            'conflict' => $budget_conflict ?? null,
        ]) ?>
    <?php endif; ?>
    <div class="budget-grid">
        <?php foreach ($sections as $sectionIndex => $section): ?>
            <?php
            $sectionKey = 's' . $sectionIndex;
            $sectionId = (int) ($section['id'] ?? 0);
            $sectionItems = is_array($section['items'] ?? null) ? $section['items'] : [];
            ?>
            <section class="budget-section" data-budget-section data-section-key="<?= e($sectionKey) ?>" draggable="true">
                <header class="budget-section-head">
                    <span class="budget-section-drag" data-budget-section-drag title="<?= e(__('budget.section_drag_hint')) ?>" aria-hidden="true">⠿</span>
                    <span class="budget-section-index" aria-hidden="true"></span>
                    <input
                        type="text"
                        class="budget-section-title"
                        name="section_title[]"
                        value="<?= e((string) ($section['title'] ?? '')) ?>"
                        maxlength="190"
                        placeholder="<?= e(__('budget.section_title_placeholder')) ?>"
                        aria-label="<?= e(__('budget.section_title')) ?>"
                    >
                    <span class="budget-section-total">
                        <span data-budget-section-total="expense"><?= e($currency->format((float) ($section['planned_expense'] ?? 0))) ?></span>
                        <span class="budget-section-total-sep" aria-hidden="true">·</span>
                        <span data-budget-section-total="income"><?= e($currency->format((float) ($section['planned_income'] ?? 0))) ?></span>
                    </span>
                    <button type="button" class="budget-remove" data-budget-section-remove aria-label="<?= e(__('budget.remove_section')) ?>" title="<?= e(__('budget.remove_section')) ?>">×</button>
                </header>
                <input type="hidden" name="section_key[]" value="<?= e($sectionKey) ?>">
                <input type="hidden" name="section_id[]" value="<?= e((string) $sectionId) ?>">
                <div class="table-wrap embedded">
                    <table class="budget-table">
                        <thead>
                        <tr>
                            <th><?= e(__('budget.category_label')) ?></th>
                            <th><?= e(__('budget.item_label')) ?></th>
                            <th><?= e(__('budget.direction')) ?></th>
                            <th class="budget-th-amount"><?= e(__('budget.amount')) ?></th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody data-budget-rows>
                        <?php foreach ($sectionItems as $item): ?>
                            <?= $rowPartial($item, $sectionKey) ?>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-ghost btn-sm budget-add-row" data-budget-add-row><?= e(__('budget.add_item')) ?></button>
                <template data-budget-row-template><?= $rowPartial(null, '__KEY__') ?></template>
            </section>
        <?php endforeach; ?>
    </div>

<?php if ($isApproved): ?>
    <p class="budget-locked-note"><?= e(__('budget.locked_note')) ?></p>
<?php endif; ?>

    <div class="budget-grid-tools">
        <button type="button" class="btn btn-ghost" data-budget-add-section><?= e(__('budget.add_section')) ?></button>
    </div>

    <template data-budget-section-template>
        <section class="budget-section" data-budget-section data-section-key="__KEY__" draggable="true">
            <header class="budget-section-head">
                <span class="budget-section-drag" data-budget-section-drag aria-hidden="true">⠿</span>
                <span class="budget-section-index" aria-hidden="true"></span>
                <input type="text" class="budget-section-title" name="section_title[]" value="" maxlength="190" placeholder="<?= e(__('budget.section_title_placeholder')) ?>" aria-label="<?= e(__('budget.section_title')) ?>">
                <span class="budget-section-total">
                    <span data-budget-section-total="expense"><?= e($currency->format(0)) ?></span>
                    <span class="budget-section-total-sep" aria-hidden="true">·</span>
                    <span data-budget-section-total="income"><?= e($currency->format(0)) ?></span>
                </span>
                <button type="button" class="budget-remove" data-budget-section-remove aria-label="<?= e(__('budget.remove_section')) ?>">×</button>
            </header>
            <input type="hidden" name="section_key[]" value="__KEY__">
            <input type="hidden" name="section_id[]" value="0">
            <div class="table-wrap embedded">
                <table class="budget-table">
                    <thead>
                    <tr>
                        <th><?= e(__('budget.category_label')) ?></th>
                        <th><?= e(__('budget.item_label')) ?></th>
                        <th><?= e(__('budget.direction')) ?></th>
                        <th class="budget-th-amount"><?= e(__('budget.amount')) ?></th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody data-budget-rows></tbody>
                </table>
            </div>
            <button type="button" class="btn btn-ghost btn-sm budget-add-row" data-budget-add-row><?= e(__('budget.add_item')) ?></button>
            <template data-budget-row-template><?= $rowPartial(null, '__KEY__') ?></template>
        </section>
    </template>

    <div class="budget-summary" data-budget-summary>
        <div class="budget-summary-kpis">
            <div class="budget-summary-item">
                <span><?= e(__('budget.planned_expense')) ?></span>
                <strong data-budget-grand="expense"><?= e($currency->format((float) ($budget['planned_expense'] ?? 0))) ?></strong>
            </div>
            <div class="budget-summary-item">
                <span><?= e(__('budget.planned_income')) ?></span>
                <strong data-budget-grand="income"><?= e($currency->format((float) ($budget['planned_income'] ?? 0))) ?></strong>
            </div>
            <div class="budget-summary-item budget-summary-need">
                <span><?= e(__('budget.planned_need')) ?></span>
                <strong data-budget-grand="need"><?= e($currency->format((float) ($budget['planned_need'] ?? 0))) ?></strong>
            </div>
        </div>
        <?php if ($canManage): ?>
            <div class="budget-summary-actions">
                <p class="budget-autosave" data-budget-autosave data-state="idle" aria-live="polite"><?= e(__('budget.autosave_idle')) ?></p>
                <button class="btn" type="submit"><?= e(__('budget.save_draft')) ?></button>
            </div>
        <?php endif; ?>
    </div>
</form>

<?php if ($canManage): ?>
    <div class="budget-danger">
        <form method="post" action="<?= e(url('/budgets/' . $budgetId . '/delete')) ?>" data-confirm="<?= e(__('budget.delete_confirm')) ?>" data-confirm-danger="1">
            <?= csrf_field() ?>
            <button class="btn btn-danger btn-sm" type="submit"><?= e(__('budget.delete')) ?></button>
        </form>
    </div>
<?php endif; ?>

