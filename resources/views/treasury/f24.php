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
 * “Ritenute fiscali”: the section the button at the top of the cash book opens. A withholding is
 * the tax an association withholds on a payment (professional 20%, IRPEF on wages, INPS/INAIL
 * contributions, prizes) and pays to the State later: the page answers, in order, how much each
 * kind weighs in the exercise, what still waits for its F24 — grouped by due day, with the
 * outgoing movements that may settle it — what was already paid, and which annual tax deadlines
 * (Certificazione Unica, Modello 770, RUNTS balance sheet, Redditi ENC) come with all of it.
 * Linking keeps the cash book and the budget telling the same story: both debits in the bank,
 * the gross counted once.
 *
 * @var int $year
 * @var array<string,string> $year_options
 * @var array<string,mixed> $section
 * @var \Socly\Services\CurrencyService $currency
 */
$year = (int) ($year ?? (int) date('Y'));
$section = is_array($section ?? null) ? $section : [];
$overview = is_array($section['overview'] ?? null) ? $section['overview'] : [];
$kinds = is_array($section['kinds'] ?? null) ? $section['kinds'] : [];
$payableGroups = is_array($section['payable'] ?? null) ? $section['payable'] : [];
$payableTotal = (float) ($section['payable_total'] ?? 0);
$paidRows = is_array($section['paid'] ?? null) ? $section['paid'] : [];
$paidTotal = (float) ($section['paid_total'] ?? 0);
$calendar = is_array($section['calendar'] ?? null) ? $section['calendar'] : [];
$nextDue = is_array($overview['next_due'] ?? null) ? $overview['next_due'] : null;
$withholdingCount = (int) ($overview['count'] ?? 0);
$taxTotal = (float) ($overview['tax_total'] ?? 0);
$today = (string) ($section['today'] ?? date('Y-m-d'));
$yearOptions = is_array($year_options ?? null) && $year_options !== []
    ? $year_options
    : [(string) $year => (string) $year];
$canManage = can('treasury.manage');
// Countdown of a due day: “in 5 days”, “due today”, “5 days overdue”. Used by the KPI and by the
// header of every group of the payable list, so both read the same.
$duePhrase = static function (string $dueDate) use ($today): string {
    if ($dueDate === '') {
        return (string) __('treasury.f24_payable_due_unknown');
    }
    $days = (int) round((strtotime($dueDate) - strtotime($today)) / 86400);
    if ($days < 0) {
        return (string) __('treasury.withholding_due_days_ago', ['days' => (string) abs($days)]);
    }
    if ($days === 0) {
        return (string) __('treasury.withholding_due_today');
    }
    if ($days === 1) {
        return (string) __('treasury.withholding_due_tomorrow');
    }
    return (string) __('treasury.withholding_due_in_days', ['days' => (string) $days]);
};
$nextDueDays = $nextDue !== null
    ? (int) round((strtotime((string) ($nextDue['due_date'] ?? '')) - strtotime($today)) / 86400)
    : 0;
$payableCount = array_sum(array_map(
    static fn (array $group): int => (int) ($group['count'] ?? 0),
    $payableGroups
));
?>
<div class="page-header">
    <div class="titles">
        <h1 class="page-title"><?= e(__('treasury.f24_title')) ?></h1>
        <p class="page-lede"><?= e(__('treasury.withholding_page_lede')) ?></p>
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
            <div class="value"><?= e($currency->format($taxTotal)) ?></div>
            <div class="stat-hint"><?= e($withholdingCount > 0
                ? __('treasury.withholding_kpi_count', ['count' => (string) $withholdingCount])
                : __('budget.annual_year_hint', ['year' => (string) $year])) ?></div>
        </div>
        <div class="stat">
            <div class="label"><?= e(__('treasury.withholding_f24_paid')) ?></div>
            <div class="value"><?= e($currency->format($paidTotal)) ?></div>
            <div class="stat-hint"><?= e(__('treasury.withholding_f24_paid_hint')) ?></div>
        </div>
        <div class="stat<?= $payableTotal > 0 ? ' is-warn' : '' ?>">
            <div class="label"><?= e(__('treasury.withholding_f24_outstanding')) ?></div>
            <div class="value"><?= e($currency->format($payableTotal)) ?></div>
            <div class="stat-hint"><?= e($payableCount > 0
                ? __('treasury.withholding_outstanding_count', ['count' => (string) $payableCount])
                : __('treasury.withholding_f24_outstanding_hint')) ?></div>
        </div>
        <div class="stat<?= !empty($overview['overdue']) ? ' is-alert' : ($nextDue !== null && $nextDueDays <= 7 ? ' is-warn' : '') ?>">
            <div class="label"><?= e(__('treasury.withholding_f24_next')) ?></div>
            <?php if ($nextDue === null): ?>
                <div class="value"><?= e(__('treasury.withholding_f24_none_due')) ?></div>
            <?php else: ?>
                <div class="value"><?= e($currency->format((float) ($nextDue['amount'] ?? 0))) ?></div>
                <div class="stat-hint">
                    <?= e($duePhrase((string) ($nextDue['due_date'] ?? ''))) ?>
                    <?php if (!empty($overview['overdue'])): ?>
                        <span class="badge badge-warn"><?= e(__('treasury.withholding_f24_overdue')) ?></span>
                    <?php endif; ?>
                </div>
                <div class="stat-hint"><?= e(__('treasury.withholding_f24_due_on', ['date' => format_date((string) ($nextDue['due_date'] ?? ''))])) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel" id="f24-kinds">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('treasury.withholding_kinds_title')) ?></h2>
            <p class="section-lede"><?= e(__('treasury.withholding_kinds_lede')) ?></p>
        </div>
    </header>
    <?php if ($kinds === []): ?>
        <div class="empty-state compact">
            <?= e(__('treasury.withholding_kinds_empty', ['year' => (string) $year])) ?>
            <div class="muted"><?= e(__('treasury.withholding_kinds_empty_hint')) ?></div>
        </div>
    <?php else: ?>
        <div class="table-wrap embedded">
            <table class="data-table statistics-table">
                <thead>
                <tr>
                    <th><?= e(__('treasury.withholding_col_kind')) ?></th>
                    <th class="num"><?= e(__('treasury.withholding_col_movements')) ?></th>
                    <th class="num"><?= e(__('treasury.withholding_col_year')) ?></th>
                    <th class="num"><?= e(__('treasury.withholding_col_outstanding')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($kinds as $kindRow): ?>
                    <?php $kindSlug = (string) ($kindRow['kind'] ?? \Socly\Services\TreasuryService::WITHHOLDING_KIND_DEFAULT); ?>
                    <tr>
                        <td>
                            <strong><?= e(__('treasury.withholding_kind_' . $kindSlug)) ?></strong>
                            <div class="muted"><?= e(__('treasury.withholding_kind_' . $kindSlug . '_hint')) ?></div>
                        </td>
                        <td class="num"><?= e((string) (int) ($kindRow['count'] ?? 0)) ?></td>
                        <td class="num"><?= e($currency->format((float) ($kindRow['amount'] ?? 0))) ?></td>
                        <td class="num">
                            <?php if ((float) ($kindRow['outstanding'] ?? 0) > 0): ?>
                                <span class="badge badge-warn"><?= e($currency->format((float) $kindRow['outstanding'])) ?></span>
                            <?php else: ?>
                                <span class="badge badge-ok"><?= e(__('treasury.withholding_kinds_settled')) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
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
                $groupDays = (int) ($group['days'] ?? 0);
                $groupRows = is_array($group['rows'] ?? null) ? $group['rows'] : [];
                $groupBadge = !empty($group['overdue']) ? 'badge-warn' : ($groupDays <= 7 ? 'badge-due' : 'badge-muted');
                ?>
                <section class="loan-section">
                    <header class="loan-section-head">
                        <div class="loan-section-heading">
                            <h3 class="loan-section-title">
                                <?= e($groupDue !== ''
                                    ? __('treasury.f24_payable_due', ['date' => format_date($groupDue)])
                                    : __('treasury.f24_payable_due_unknown')) ?>
                                <span class="badge <?= e($groupBadge) ?>"><?= e($duePhrase($groupDue)) ?></span>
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
                                <th><?= e(__('treasury.withholding_col_kind')) ?></th>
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
                                $whKind = (string) ($whRow['kind'] ?? \Socly\Services\TreasuryService::WITHHOLDING_KIND_DEFAULT);
                                $whRate = (float) ($whRow['withholding_rate'] ?? 0);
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
                                    <td>
                                        <span class="badge badge-muted"><?= e(__('treasury.withholding_kind_' . $whKind)) ?></span>
                                        <?php if ($whRate > 0): ?>
                                            <div class="muted"><?= e(rtrim(rtrim(number_format($whRate, 2, ',', ''), '0'), ',')) ?>%</div>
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
                    $paidKind = (string) ($paidRow['parent_kind'] ?? \Socly\Services\TreasuryService::WITHHOLDING_KIND_DEFAULT);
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
                                <div class="muted">
                                    <span class="badge badge-muted"><?= e(__('treasury.withholding_kind_' . $paidKind)) ?></span>
                                    <?php if (trim((string) ($paidRow['parent_beneficiary'] ?? '')) !== ''): ?>
                                        <?= e((string) $paidRow['parent_beneficiary']) ?>
                                    <?php endif; ?>
                                </div>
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


<div class="panel" id="f24-calendar">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('treasury.withholding_cal_title', ['year' => (string) $year])) ?></h2>
            <p class="section-lede"><?= e(__('treasury.withholding_cal_lede')) ?></p>
        </div>
    </header>
    <p class="section-lede">
        <strong><?= e(__('treasury.withholding_cal_monthly_label')) ?></strong>
        <?= e(__('treasury.withholding_cal_monthly_desc')) ?>
    </p>
    <div class="table-wrap embedded">
        <table class="data-table statistics-table">
            <thead>
            <tr>
                <th><?= e(__('treasury.withholding_cal_date_header')) ?></th>
                <th><?= e(__('treasury.withholding_cal_due_header')) ?></th>
                <th><?= e(__('treasury.withholding_cal_applies_header')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($calendar as $calRow): ?>
                <?php
                $calKey = (string) ($calRow['key'] ?? '');
                $calDate = (string) ($calRow['date'] ?? '');
                $calApplies = !empty($calRow['applies']);
                $calCount = (int) ($calRow['count'] ?? 0);
                ?>
                <tr>
                    <td><?= e(format_date($calDate)) ?></td>
                    <td>
                        <strong><?= e(__('treasury.withholding_cal_' . $calKey . '_label')) ?></strong>
                        <div class="muted"><?= e(__('treasury.withholding_cal_' . $calKey . '_desc')) ?></div>
                    </td>
                    <td>
                        <?php if ($calApplies): ?>
                            <span class="badge badge-ok"><?= e(__('treasury.withholding_cal_applies')) ?></span>
                            <?php if ($calKey === 'cu' || $calKey === 'model_770'): ?>
                                <div class="muted"><?= e(__('treasury.withholding_cal_prev_count', ['count' => (string) $calCount, 'year' => (string) ($year - 1)])) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="badge badge-muted"><?= e(__('treasury.withholding_cal_not_applies')) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (can('deadlines.view')): ?>
        <p class="section-lede f24-calendar-deadlines">
            <?= e(__('treasury.withholding_cal_deadlines_note')) ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/deadlines')) ?>"><?= e(__('deadlines.title')) ?></a>
        </p>
    <?php endif; ?>
</div>

<div class="panel" id="f24-other">
    <header class="panel-header">
        <div>
            <h2 class="section-title"><?= e(__('treasury.withholding_other_title')) ?></h2>
            <p class="section-lede"><?= e(__('treasury.withholding_other_lede')) ?></p>
        </div>
    </header>
    <div class="table-wrap embedded">
        <table class="data-table statistics-table">
            <thead>
            <tr>
                <th><?= e(__('treasury.withholding_other_tax_header')) ?></th>
                <th><?= e(__('treasury.withholding_other_when_header')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach (['ires', 'irap', 'iva', 'locali'] as $otherKey): ?>
                <tr>
                    <td><strong><?= e(__('treasury.withholding_other_' . $otherKey . '_label')) ?></strong></td>
                    <td><?= e(__('treasury.withholding_other_' . $otherKey . '_desc')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

