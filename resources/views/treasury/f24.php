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
 * “F24 e ritenute”: the section the button at the top of the cash book opens. Two lists answer
 * the question of the withholdings: what is still to be paid (every withholding without an F24,
 * grouped by the day the form is due, with the outgoing movements that may settle it) and what
 * has already been paid in the exercise (the linked F24 movements, each with the withholding it
 * settles). Linking keeps the cash book and the budget telling the same story: both debits in
 * the bank, the gross counted once.
 *
 * @var int $year
 * @var array<string,string> $year_options
 * @var array<string,mixed> $section
 * @var \Socly\Services\CurrencyService $currency
 */
$year = (int) ($year ?? (int) date('Y'));
$section = is_array($section ?? null) ? $section : [];
$overview = is_array($section['overview'] ?? null) ? $section['overview'] : [];
$payableGroups = is_array($section['payable'] ?? null) ? $section['payable'] : [];
$payableTotal = (float) ($section['payable_total'] ?? 0);
$paidRows = is_array($section['paid'] ?? null) ? $section['paid'] : [];
$paidTotal = (float) ($section['paid_total'] ?? 0);
$nextDue = is_array($overview['next_due'] ?? null) ? $overview['next_due'] : null;
$yearOptions = is_array($year_options ?? null) && $year_options !== []
    ? $year_options
    : [(string) $year => (string) $year];
$canManage = can('treasury.manage');
?>
<div class="page-header">
    <div class="titles">
        <h1 class="page-title"><?= e(__('treasury.f24_title')) ?></h1>
        <p class="page-lede"><?= e(__('treasury.withholding_f24_lede')) ?></p>
    </div>
    <div class="actions">
        <form class="treasury-overview-year" method="get" action="<?= e(url('/treasury/f24')) ?>" data-live-filter>
            <?= field('select', [
                'name' => 'year',
                'id' => 'f24-year',
                'label' => '',
                'value' => (string) $year,
                'context' => 'filter',
                'include_empty' => false,
                'options' => $yearOptions,
                'input_class' => 'treasury-overview-year-input',
                'attrs' => ['aria-label' => (string) __('treasury.overview_period_label')],
            ]) ?>
            <noscript>
                <button type="submit" class="btn btn-ghost btn-sm"><?= e(__('treasury.overview_year_apply')) ?></button>
            </noscript>
        </form>
        <a class="btn btn-ghost" href="<?= e(url('/treasury')) ?>"><?= e(__('treasury.suppliers_back')) ?></a>
    </div>
</div>

<div class="panel" id="f24-summary">
    <div class="stats">
        <div class="stat">
            <div class="label"><?= e(__('treasury.withholding_f24_tax')) ?></div>
            <div class="value"><?= e($currency->format((float) ($overview['tax_total'] ?? 0))) ?></div>
            <div class="stat-hint"><?= e(__('budget.annual_year_hint', ['year' => (string) $year])) ?></div>
        </div>
        <div class="stat">
            <div class="label"><?= e(__('treasury.f24_paid_total')) ?></div>
            <div class="value"><?= e($currency->format($paidTotal)) ?></div>
            <div class="stat-hint"><?= e(__('treasury.withholding_f24_paid_hint')) ?></div>
        </div>
        <div class="stat<?= $payableTotal > 0 ? ' is-warn' : '' ?>">
            <div class="label"><?= e(__('treasury.withholding_f24_outstanding')) ?></div>
            <div class="value"><?= e($currency->format($payableTotal)) ?></div>
            <div class="stat-hint"><?= e(__('treasury.withholding_f24_outstanding_hint')) ?></div>
        </div>
        <div class="stat<?= !empty($overview['overdue']) ? ' is-alert' : '' ?>">
            <div class="label"><?= e(__('treasury.withholding_f24_next')) ?></div>
            <?php if ($nextDue === null): ?>
                <div class="value"><?= e(__('treasury.withholding_f24_none_due')) ?></div>
            <?php else: ?>
                <div class="value"><?= e($currency->format((float) ($nextDue['amount'] ?? 0))) ?></div>
                <div class="stat-hint">
                    <?= e(__('treasury.withholding_f24_due_on', ['date' => format_date((string) ($nextDue['due_date'] ?? ''))])) ?>
                    <?php if (!empty($overview['overdue'])): ?>
                        <span class="badge badge-warn"><?= e(__('treasury.withholding_f24_overdue')) ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel" id="f24-payable">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('treasury.f24_payable_title')) ?></h2>
            <p class="section-lede"><?= e(__('treasury.f24_payable_lede')) ?></p>
        </div>
        <div class="treasury-overview-flows">
            <span class="loan-card-open"><?= e(__('treasury.f24_payable_total')) ?> <?= e($currency->format($payableTotal)) ?></span>
        </div>
    </header>
    <?php if ($payableGroups === []): ?>
        <div class="empty-state compact"><?= e(__('treasury.f24_payable_none')) ?></div>
    <?php else: ?>
        <div class="loan-register">
            <?php foreach ($payableGroups as $group): ?>
                <?php
                $groupDue = (string) ($group['due_date'] ?? '');
                $groupRows = is_array($group['rows'] ?? null) ? $group['rows'] : [];
                ?>
                <section class="loan-section">
                    <header class="loan-section-head">
                        <div class="loan-section-heading">
                            <h3 class="loan-section-title">
                                <?= e($groupDue !== ''
                                    ? __('treasury.f24_payable_due', ['date' => format_date($groupDue)])
                                    : __('treasury.f24_payable_due_unknown')) ?>
                                <?php if (!empty($group['overdue'])): ?>
                                    <span class="badge badge-warn"><?= e(__('treasury.withholding_f24_overdue')) ?></span>
                                <?php endif; ?>
                            </h3>
                            <p class="muted"><?= e(__('treasury.f24_payable_group_count', ['count' => (string) (int) ($group['count'] ?? 0)])) ?></p>
                        </div>
                        <div class="loan-section-bar">
                            <div class="loan-card-flows loan-section-flows">
                                <span class="loan-card-open"><?= e(__('treasury.withholding_tax')) ?> <?= e($currency->format((float) ($group['amount'] ?? 0))) ?></span>
                            </div>
                        </div>
                    </header>
                    <div class="table-wrap embedded">
                        <table class="data-table statistics-table">
                            <thead>
                            <tr>
                                <th><?= e(__('treasury.date')) ?></th>
                                <th><?= e(__('treasury.description')) ?></th>
                                <th class="num"><?= e(__('treasury.withholding_gross')) ?></th>
                                <th class="num"><?= e(__('treasury.withholding_tax')) ?></th>
                                <th class="num"><?= e(__('treasury.withholding_net')) ?></th>
                                <th><?= e(__('treasury.withholding_f24_linked_header')) ?></th>
                            </tr>
                            </thead>
                            <tbody>

                            <?php foreach ($groupRows as $whRow): ?>
                                <?php
                                $whId = (int) ($whRow['id'] ?? 0);
                                $whCandidates = is_array($whRow['f24_candidates'] ?? null) ? $whRow['f24_candidates'] : [];
                                $whOptions = [];
                                foreach ($whCandidates as $candidate) {
                                    $whOptions[] = [
                                        'value' => (string) (int) ($candidate['id'] ?? 0),
                                        'label' => (string) __('treasury.withholding_f24_option', [
                                            'date' => format_date((string) ($candidate['movement_date'] ?? '')),
                                            'amount' => $currency->format((float) ($candidate['amount'] ?? 0)),
                                            'description' => (string) ($candidate['description'] ?? ''),
                                        ]),
                                    ];
                                }
                                ?>
                                <tr>
                                    <td><?= e(format_date((string) ($whRow['movement_date'] ?? ''))) ?></td>
                                    <td>
                                        <a href="<?= e(url('/treasury/' . $whId . '/edit')) ?>"><?= e((string) ($whRow['description'] ?? '')) ?></a>
                                        <?php if (trim((string) ($whRow['beneficiary'] ?? '')) !== ''): ?>
                                            <div class="muted"><?= e((string) $whRow['beneficiary']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num"><?= e($currency->format((float) ($whRow['gross'] ?? 0))) ?></td>
                                    <td class="num"><?= e($currency->format((float) ($whRow['tax'] ?? 0))) ?></td>
                                    <td class="num"><?= e($currency->format((float) ($whRow['net'] ?? 0))) ?></td>
                                    <td>
                                        <?php if (!$canManage): ?>
                                            <span class="muted">—</span>
                                        <?php elseif ($whOptions === []): ?>
                                            <span class="muted"><?= e(__('treasury.withholding_f24_no_candidates')) ?></span>
                                        <?php else: ?>
                                            <form class="inline-form" method="post" action="<?= e(url('/treasury/f24/link')) ?>">
                                                <?= csrf_field() ?>
                                                <?= field('hidden', ['name' => 'withholding_id', 'value' => (string) $whId]) ?>
                                                <?= field('hidden', ['name' => 'year', 'value' => (string) $year]) ?>
                                                <?= field('select', [
                                                    'name' => 'f24_id',
                                                    'id' => 'f24-link-' . $whId,
                                                    'label' => (string) __('treasury.withholding_f24_pick'),
                                                    'include_empty' => true,
                                                    'empty_label' => (string) __('treasury.withholding_f24_pick_empty'),
                                                    'options' => $whOptions,
                                                ]) ?>
                                                <button type="submit" class="btn btn-sm"><?= e(__('treasury.withholding_f24_link')) ?></button>
                                            </form>
                                        <?php endif; ?>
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
</div>


<div class="panel" id="f24-paid">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('treasury.withholding_f24_paid')) ?></h2>
            <p class="section-lede"><?= e(__('treasury.f24_paid_lede', ['year' => (string) $year])) ?></p>
        </div>
        <div class="treasury-overview-flows">
            <span class="loan-card-open"><?= e(__('treasury.f24_paid_total')) ?> <?= e($currency->format($paidTotal)) ?></span>
        </div>
    </header>
    <?php if ($paidRows === []): ?>
        <div class="empty-state compact"><?= e(__('treasury.f24_paid_none', ['year' => (string) $year])) ?></div>
    <?php else: ?>
        <div class="table-wrap embedded">
            <table class="data-table statistics-table">
                <thead>
                <tr>
                    <th><?= e(__('treasury.f24_paid_date_header')) ?></th>
                    <th><?= e(__('treasury.description')) ?></th>
                    <th class="num"><?= e(__('treasury.f24_paid_amount_header')) ?></th>
                    <th><?= e(__('treasury.f24_paid_settles_header')) ?></th>
                    <th class="num"><?= e(__('treasury.withholding_tax')) ?></th>
                    <?php if ($canManage): ?>
                        <th></th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>

                <?php foreach ($paidRows as $paidRow): ?>
                    <?php
                    $paidId = (int) ($paidRow['id'] ?? 0);
                    $parentId = (int) ($paidRow['parent_id'] ?? 0);
                    $paidAccount = trim((string) ($paidRow['account_label'] ?? ''));
                    ?>
                    <tr>
                        <td><?= e(format_date((string) ($paidRow['movement_date'] ?? ''))) ?></td>
                        <td>
                            <a href="<?= e(url('/treasury/' . $paidId . '/edit')) ?>"><?= e((string) ($paidRow['description'] ?? '')) ?></a>
                            <?php if ($paidAccount !== ''): ?>
                                <div class="muted"><?= e($paidAccount) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= e($currency->format((float) ($paidRow['amount'] ?? 0))) ?></td>
                        <td>
                            <?php if ($parentId > 0): ?>
                                <a href="<?= e(url('/treasury/' . $parentId . '/edit')) ?>">
                                    <?= e(format_date((string) ($paidRow['parent_date'] ?? ''))) ?>
                                    <?php if (trim((string) ($paidRow['parent_description'] ?? '')) !== ''): ?>
                                        · <?= e((string) $paidRow['parent_description']) ?>
                                    <?php endif; ?>
                                </a>
                                <?php if (trim((string) ($paidRow['parent_beneficiary'] ?? '')) !== ''): ?>
                                    <div class="muted"><?= e((string) $paidRow['parent_beneficiary']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="num">
                            <?= e($currency->format((float) ($paidRow['parent_tax'] ?? 0))) ?>
                            <?php if (!empty($paidRow['amount_mismatch'])): ?>
                                <span class="badge badge-warn" title="<?= e(__('treasury.f24_paid_amount_mismatch_hint')) ?>"><?= e(__('treasury.f24_paid_amount_mismatch')) ?></span>
                            <?php endif; ?>
                        </td>
                        <?php if ($canManage): ?>
                            <td>
                                <form class="inline-form" method="post" action="<?= e(url('/treasury/f24/unlink')) ?>">
                                    <?= csrf_field() ?>
                                    <?= field('hidden', ['name' => 'f24_id', 'value' => (string) $paidId]) ?>
                                    <?= field('hidden', ['name' => 'year', 'value' => (string) $year]) ?>
                                    <button type="submit" class="btn btn-ghost btn-sm"><?= e(__('treasury.withholding_f24_unlink')) ?></button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

