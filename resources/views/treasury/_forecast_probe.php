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
 * Treasury — “Previsione del preventivo”: the forecast this movement is matched to, or the ones
 * that look like it. A proposal only: the operator confirms the link and can undo it.
 *
 * @var array{linked:array<string,mixed>|null,suggestions:list<array<string,mixed>>} $probe
 * @var string $back_path
 * @var int $movement_id
 * @var \Socly\Services\CurrencyService $currency
 */
$probeData = is_array($probe ?? null) ? $probe : [];
$probeLinked = is_array($probeData['linked'] ?? null) ? $probeData['linked'] : null;
$probeSuggestions = is_array($probeData['suggestions'] ?? null) ? $probeData['suggestions'] : [];
$probeBack = (string) ($back_path ?? '/budgets');
$probeMovementId = (int) ($movement_id ?? 0);
$probeCanManage = can('treasury.manage');
?>
<section class="panel treasury-forecast-probe" id="treasury-forecast-probe">
    <header class="treasury-forecast-probe-head">
        <h2 class="section-title"><?= e(__('budget.probe_title')) ?></h2>
    </header>
    <?php if ($probeLinked !== null): ?>
        <p class="treasury-forecast-probe-linked">
            <span class="badge badge-muted"><?= e(BudgetForecastService::statusLabel((string) ($probeLinked['forecast_status'] ?? ''))) ?></span>
            <?= e(__('budget.probe_linked', [
                'title' => (string) ($probeLinked['title'] ?? ''),
                'year' => (string) ((int) ($probeLinked['fiscal_year'] ?? 0)),
                'amount' => $currency->format((float) ($probeLinked['amount_applied'] ?? 0)),
            ])) ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/budgets/' . (int) ($probeLinked['budget_id'] ?? 0) . '#budget-forecast-' . (int) ($probeLinked['forecast_id'] ?? 0))) ?>"><?= e(__('budget.probe_open')) ?></a>
        </p>
        <?php if ($probeCanManage): ?>
            <form method="post" action="<?= e(url('/budgets/forecasts/links/' . (int) ($probeLinked['link_id'] ?? 0) . '/delete')) ?>"
                  data-confirm="<?= e(__('budget.forecast_unlink_confirm')) ?>">
                <?= csrf_field() ?>
                <?= field('hidden', ['name' => 'redirect', 'value' => $probeBack]) ?>
                <button class="btn btn-ghost btn-sm" type="submit"><?= e(__('budget.forecast_unlink')) ?></button>
            </form>
        <?php endif; ?>
    <?php elseif ($probeSuggestions !== []): ?>
        <p class="setup-hint muted"><?= e(__('budget.probe_hint')) ?></p>
        <ul class="treasury-forecast-probe-list">
            <?php foreach ($probeSuggestions as $probeSuggestion): ?>
                <li class="treasury-forecast-probe-item">
                    <span class="treasury-forecast-probe-main">
                        <strong><?= e((string) $probeSuggestion['title']) ?></strong>
                        · <?= e(__('budget.probe_year', ['year' => (string) ((int) $probeSuggestion['fiscal_year'])])) ?>
                        · <?= e($currency->format((float) $probeSuggestion['amount'])) ?>
                        <?php if ((string) ($probeSuggestion['expected_date'] ?? '') !== ''): ?>
                            · <?= e(format_date((string) $probeSuggestion['expected_date'])) ?>
                        <?php endif; ?>
                    </span>
                    <span class="muted"><?= e(BudgetForecastService::matchReasonLabel((string) $probeSuggestion['reason'])) ?></span>
                    <?php if ($probeCanManage): ?>
                        <form method="post" action="<?= e(url('/budgets/forecasts/' . (int) $probeSuggestion['id'] . '/link')) ?>">
                            <?= csrf_field() ?>
                            <?= field('hidden', ['name' => 'movement_id', 'value' => (string) $probeMovementId]) ?>
                            <?= field('hidden', ['name' => 'score', 'value' => (string) (float) $probeSuggestion['score']]) ?>
                            <?= field('hidden', ['name' => 'reason', 'value' => (string) $probeSuggestion['reason']]) ?>
                            <?= field('hidden', ['name' => 'redirect', 'value' => $probeBack]) ?>
                            <button class="btn btn-sm" type="submit"><?= e(__('budget.probe_link')) ?></button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
