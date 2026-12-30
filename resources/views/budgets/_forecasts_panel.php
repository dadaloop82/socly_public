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

use Socly\Services\BudgetForecastService;

/**
 * Budget — “Previsioni” panel of the estimate: the documented hypotheses that build up the lines and
 * the cash movements confirmed for them. A forecast is never a cash movement: it stays on the
 * estimate side, the links are only the operator’s confirmation.
 *
 * @var array{budget:array<string,mixed>,rows:list<array<string,mixed>>,totals:array<string,float>,by_status:array<string,int>} $forecasts
 * @var array<int,list<array<string,mixed>>> $forecast_suggestions
 * @var list<array{label:string,options:list<array{value:string,label:string}>}> $forecast_item_options
 * @var \Socly\Services\CurrencyService $currency
 * @var bool $canManage
 * @var int $budgetId
 */
$forecastData = is_array($forecasts ?? null) ? $forecasts : [];
$forecastRows = is_array($forecastData['rows'] ?? null) ? $forecastData['rows'] : [];
$forecastTotals = is_array($forecastData['totals'] ?? null) ? $forecastData['totals'] : [];
$forecastSuggestions = is_array($forecast_suggestions ?? null) ? $forecast_suggestions : [];
$forecastItemOptions = is_array($forecast_item_options ?? null) ? $forecast_item_options : [];
$budgetId = (int) ($budgetId ?? 0);
$canManage = (bool) ($canManage ?? false);
$forecastIsApproved = (string) ($forecastData['budget']['status'] ?? '') === 'approved';
// A forecast is an expectation, not the approved document: it is editable on a draft and on an
// approved estimate alike (an approved estimate keeps its line amounts, see recomputeItemAmount).
$forecastEditable = $canManage;
$forecastBackPath = '/budgets/' . $budgetId . '#budget-previsioni';
$forecastStatusOptions = [];
foreach (['hypothesis', 'planned', 'approved', 'cancelled'] as $forecastStatusKey) {
    $forecastStatusOptions[$forecastStatusKey] = BudgetForecastService::statusLabel($forecastStatusKey);
}
?>
<section class="panel budget-forecasts" id="budget-previsioni">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('budget.forecasts_title')) ?></h2>
            <p class="section-lede"><?= e(__('budget.forecasts_lede')) ?></p>
        </div>
    </header>
    <dl class="budget-forecast-totals">
        <?php foreach (['expense' => 'budget.planned_expense', 'income' => 'budget.planned_income'] as $forecastDir => $forecastDirLabel): ?>
            <div>
                <dt><?= e(__($forecastDirLabel)) ?></dt>
                <dd><?= e($currency->format((float) ($forecastTotals[$forecastDir] ?? 0))) ?></dd>
                <span class="budget-forecast-total-meta">
                    <?= e(__('budget.forecast_total_meta', [
                        'matched' => $currency->format((float) ($forecastTotals['matched_' . $forecastDir] ?? 0)),
                        'open' => $currency->format((float) ($forecastTotals['open_' . $forecastDir] ?? 0)),
                    ])) ?>
                </span>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php if ($forecastIsApproved && $canManage): ?>
        <p class="setup-hint muted"><?= e(__('budget.forecasts_approved_note')) ?></p>
    <?php endif; ?>
    <?php if ($forecastRows === []): ?>
        <p class="setup-hint muted"><?= e(__('budget.forecasts_none')) ?></p>
    <?php else: ?>
        <ul class="budget-forecast-list">
            <?php foreach ($forecastRows as $forecastRow): ?>
                <?php
                $fId = (int) $forecastRow['id'];
                $fStatus = (string) $forecastRow['status'];
                $fLinks = is_array($forecastRow['links'] ?? null) ? $forecastRow['links'] : [];
                $fSuggestions = is_array($forecastSuggestions[$fId] ?? null) ? $forecastSuggestions[$fId] : [];
                $fExpected = trim((string) ($forecastRow['expected_date'] ?? ''));
                $fExpectedTo = trim((string) ($forecastRow['expected_date_to'] ?? ''));
                $fItemId = (int) ($forecastRow['budget_item_id'] ?? 0);
                $fCounterparty = trim((string) ($forecastRow['counterparty'] ?? ''));
                $fHypothesis = trim((string) ($forecastRow['hypothesis'] ?? ''));
                $fDocumentId = (int) ($forecastRow['document_id'] ?? 0);
                $fDocumentName = trim((string) ($forecastRow['document_name'] ?? ''));
                $fIsIncome = (string) $forecastRow['direction'] === 'income';
                ?>
                <li class="budget-forecast is-<?= e($fStatus) ?>" id="budget-forecast-<?= e((string) $fId) ?>">
                    <div class="budget-forecast-head">
                        <div class="budget-forecast-headline">
                            <span class="badge budget-forecast-status is-<?= e($fStatus) ?>"><?= e(BudgetForecastService::statusLabel($fStatus)) ?></span>
                            <strong class="budget-forecast-title"><?= e((string) $forecastRow['title']) ?></strong>
                            <span class="budget-forecast-amount<?= $fIsIncome ? ' is-income' : '' ?>">
                                <span aria-hidden="true"><?= $fIsIncome ? '+' : '−' ?></span>
                                <?= e($currency->format((float) $forecastRow['amount'])) ?>
                            </span>
                        </div>
                        <div class="budget-forecast-meta muted">
                            <span><?= e(BudgetForecastService::basisLabel((string) $forecastRow['basis'])) ?></span>
                            <?php if ($fExpected !== ''): ?>
                                <span>· <?= e(format_date($fExpected)) ?><?= $fExpectedTo !== '' && $fExpectedTo !== $fExpected ? ' – ' . e(format_date($fExpectedTo)) : '' ?></span>
                            <?php endif; ?>
                            <?php if ($fCounterparty !== ''): ?>
                                <span>· <?= e($fCounterparty) ?></span>
                            <?php endif; ?>
                            <?php if ($fItemId > 0): ?>
                                <span>· <?= e((string) ($forecastRow['item_label'] ?? '')) ?></span>
                            <?php endif; ?>
                            <?php if ($fDocumentId > 0): ?>
                                <span>· <a href="<?= e(url('/files/' . $fDocumentId)) ?>" target="_blank" rel="noopener"><?= e($fDocumentName !== '' ? $fDocumentName : __('budget.forecast_document_open')) ?></a></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($fHypothesis !== ''): ?>
                        <p class="budget-forecast-hypothesis"><?= nl2br(e($fHypothesis)) ?></p>
                    <?php endif; ?>
                    <p class="budget-forecast-progress muted">
                        <?= e(__('budget.forecast_matched_of', [
                            'matched' => $currency->format((float) ($forecastRow['linked_amount'] ?? 0)),
                            'total' => $currency->format((float) $forecastRow['amount']),
                        ])) ?>
                    </p>
                    <?php if ($fLinks !== []): ?>
                        <ul class="budget-forecast-links">
                            <?php foreach ($fLinks as $fLink): ?>
                                <?php
                                $fLinkDesc = (string) (($fLink['description'] ?? '') !== ''
                                    ? $fLink['description']
                                    : ($fLink['beneficiary'] ?? ''));
                                ?>
                                <li class="budget-forecast-link">
                                    <span class="budget-forecast-link-date"><?= e(format_date((string) $fLink['movement_date'])) ?></span>
                                    <a class="budget-forecast-link-desc" href="<?= e(url('/treasury/' . (int) $fLink['movement_id'] . '/edit')) ?>"><?= e(mb_substr($fLinkDesc, 0, 90)) ?></a>
                                    <span class="budget-forecast-link-amount"><?= e($currency->format((float) ($fLink['budget_amount'] ?? 0))) ?></span>
                                    <?php if ($canManage): ?>
                                        <form method="post" action="<?= e(url('/budgets/forecasts/links/' . (int) $fLink['id'] . '/delete')) ?>"
                                              data-confirm="<?= e(__('budget.forecast_unlink_confirm')) ?>">
                                            <?= csrf_field() ?>
                                            <?= field('hidden', ['name' => 'redirect', 'value' => $forecastBackPath]) ?>
                                            <button class="btn btn-ghost btn-sm" type="submit"><?= e(__('budget.forecast_unlink')) ?></button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="setup-hint muted"><?= e(__('budget.forecast_links_none')) ?></p>
                    <?php endif; ?>
                    <?php if ($fSuggestions !== []): ?>
                        <div class="budget-forecast-suggestions">
                            <p class="budget-forecast-suggestions-title"><?= e(__('budget.forecast_suggestions')) ?></p>
                            <p class="setup-hint muted"><?= e(__('budget.forecast_suggestions_hint')) ?></p>
                            <ul class="budget-forecast-suggestion-list">
                                <?php foreach ($fSuggestions as $fSuggestion): ?>
                                    <?php
                                    $fSuggestionText = (string) (($fSuggestion['description'] ?? '') !== ''
                                        ? $fSuggestion['description']
                                        : ($fSuggestion['party'] ?? ''));
                                    ?>
                                    <li class="budget-forecast-suggestion">
                                        <span class="budget-forecast-suggestion-main">
                                            <?= e(format_date((string) $fSuggestion['date'])) ?> ·
                                            <?= e(mb_substr($fSuggestionText, 0, 80)) ?> ·
                                            <strong><?= e($currency->format((float) $fSuggestion['amount'])) ?></strong>
                                        </span>
                                        <span class="budget-forecast-suggestion-why muted"><?= e(BudgetForecastService::matchReasonLabel((string) $fSuggestion['reason'])) ?></span>
                                        <?php if ($canManage): ?>
                                            <form method="post" action="<?= e(url('/budgets/forecasts/' . $fId . '/link')) ?>">
                                                <?= csrf_field() ?>
                                                <?= field('hidden', ['name' => 'movement_id', 'value' => (string) (int) $fSuggestion['id']]) ?>
                                                <?= field('hidden', ['name' => 'score', 'value' => (string) (float) $fSuggestion['score']]) ?>
                                                <?= field('hidden', ['name' => 'reason', 'value' => (string) $fSuggestion['reason']]) ?>
                                                <?= field('hidden', ['name' => 'redirect', 'value' => $forecastBackPath]) ?>
                                                <button class="btn btn-sm" type="submit"><?= e(__('budget.forecast_link')) ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <?php if ($canManage && $forecastEditable): ?>
                        <div class="budget-forecast-actions">
                            <details class="budget-forecast-edit">
                                <summary class="btn btn-ghost btn-sm"><?= e(__('budget.forecast_edit')) ?></summary>
                                <?= view_partial('budgets/_forecast_form', [
                                    'budgetId' => $budgetId,
                                    'forecast' => $forecastRow,
                                    'itemGroups' => $forecastItemOptions,
                                ]) ?>
                            </details>
                            <form method="post" action="<?= e(url('/budgets/' . $budgetId . '/forecasts/' . $fId . '/status')) ?>" class="budget-forecast-status-form">
                                <?= csrf_field() ?>
                                <?= field('select', [
                                    'name' => 'status',
                                    'label' => (string) __('budget.forecast_status'),
                                    'value' => in_array($fStatus, array_keys($forecastStatusOptions), true) ? $fStatus : 'planned',
                                    'options' => $forecastStatusOptions,
                                    'include_empty' => false,
                                    'context' => 'setup',
                                ]) ?>
                                <button class="btn btn-ghost btn-sm" type="submit"><?= e(__('budget.forecast_status_update')) ?></button>
                            </form>
                            <form method="post" action="<?= e(url('/budgets/' . $budgetId . '/forecasts/' . $fId . '/delete')) ?>"
                                  data-confirm="<?= e(__('budget.forecast_delete_confirm')) ?>" data-confirm-danger="1">
                                <?= csrf_field() ?>
                                <button class="btn btn-danger btn-sm" type="submit"><?= e(__('common.delete')) ?></button>
                            </form>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($forecastEditable): ?>
        <details class="budget-forecast-add"<?= $forecastRows === [] ? ' open' : '' ?>>
            <summary class="btn btn-sm"><?= e(__('budget.forecast_add')) ?></summary>
            <?= view_partial('budgets/_forecast_form', [
                'budgetId' => $budgetId,
                'forecast' => null,
                'itemGroups' => $forecastItemOptions,
            ]) ?>
        </details>
    <?php endif; ?>
</section>
