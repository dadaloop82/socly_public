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
 * Managed positions of the cash book: loans (member financing) and security deposits
 * (SIAE, municipality, rent contract…). Deposits keep the layout of the supplier register;
 * the loan register shows one card per counterparty — the loan as a macro-item with the movements
 * that settled it underneath.
 *
 * @var string $kind 'loan'|'deposit'
 * @var string $category Treasury category key (member_loan / security_deposit)
 * @var list<array<string,mixed>> $positions
 * @var array<string,mixed> $position_totals
 * @var string $search_query
 * @var string $sort
 * @var \Socly\Services\CurrencyService $currency
 */
$positions = is_array($positions ?? null) ? $positions : [];
$isLoan = ($kind ?? '') === 'loan';
$totals = is_array($position_totals ?? null)
    ? $position_totals
    : ($isLoan
        ? ['count' => 0, 'movements' => 0, 'received' => 0.0, 'repaid' => 0.0, 'payable' => 0.0,
            'given' => 0.0, 'recovered' => 0.0, 'receivable' => 0.0]
        : ['count' => 0, 'movements' => 0, 'income' => 0.0, 'expense' => 0.0]);
$category = (string) ($category ?? ($isLoan ? 'member_loan' : 'security_deposit'));
$query = (string) ($search_query ?? '');
$sortKey = (string) ($sort ?? 'volume') === 'name' ? 'name' : 'volume';
$key = $isLoan ? 'loans' : 'deposits';
$listPath = '/treasury/' . ($isLoan ? 'loans' : 'deposits');
$ledgerUrl = static function (array $row) use ($category): string {
    // Free-text counterparties drill down to their own movements. Member-linked ones have no
    // beneficiary text: the ledger opens on the whole category (the member name is not a ledger
    // filter), which is still the useful next screen. A row without any counterparty must NOT
    // filter on the “Senza controparte” label (that matches nothing): use the dedicated filter.
    $params = ['category' => $category];
    if (!empty($row['counterparty_missing'])) {
        $params['no_counterparty'] = '1';
    } elseif ((int) ($row['member_id'] ?? 0) < 1) {
        $params['beneficiary'] = (string) ($row['name'] ?? '');
    }
    return url('/treasury?' . http_build_query($params));
};
$resetUrl = static function () use ($listPath, $query, $sortKey): string {
    $params = array_filter(['q' => $query, 'sort' => $sortKey === 'volume' ? '' : $sortKey]);
    return url($listPath) . ($params === [] ? '' : '?' . http_build_query($params));
};
// `$loan` opens the form with “È un prestito” already on: the flag is what puts a movement in this
// register, both for money received and for money given.
$createUrl = static function (string $direction, bool $loan = false) use ($category): string {
    $params = ['category' => $category, 'direction' => $direction];
    if ($loan) {
        $params['is_loan'] = '1';
    }
    return url('/treasury/create?' . http_build_query($params));
};
$canManage = can('treasury.manage');
$moveUrl = static function (int $id): string {
    return url('/treasury/' . $id . '/edit');
};
?>
<div class="page-header">
    <div class="titles">
        <h1 class="page-title"><?= e(__('treasury.' . $key . '_title')) ?></h1>
        <p class="page-lede"><?= e(__('treasury.' . $key . '_lede')) ?></p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= e(url('/treasury')) ?>"><?= e(__('treasury.suppliers_back')) ?></a>
        <?php if ($canManage && $isLoan): ?>
            <a class="btn" href="<?= e($createUrl('income', true)) ?>"><?= e(__('treasury.loans_new_received')) ?></a>
            <a class="btn btn-ghost" href="<?= e($createUrl('expense', true)) ?>"><?= e(__('treasury.loans_new_given')) ?></a>
            <a class="btn btn-ghost" href="<?= e($createUrl('expense')) ?>"><?= e(__('treasury.loans_repay')) ?></a>
            <a class="btn btn-ghost" href="<?= e($createUrl('income')) ?>"><?= e(__('treasury.loans_collect')) ?></a>
        <?php elseif ($canManage): ?>
            <a class="btn" href="<?= e($createUrl('expense')) ?>">
                <?= e(__('treasury.' . $key . '_new')) ?>
            </a>
            <a class="btn btn-ghost" href="<?= e($createUrl('income')) ?>">
                <?= e(__('treasury.' . $key . '_refund')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="panel treasury-overview suppliers-overview">
    <div class="treasury-overview-head">
        <div class="treasury-overview-balance">
            <span class="treasury-overview-label"><?= e(__('treasury.' . $key . '_count_label')) ?></span>
            <strong class="treasury-overview-value"><?= e((string) (int) $totals['count']) ?></strong>
        </div>
        <div class="treasury-overview-flows">
            <?php if ($isLoan): ?>
                <span class="is-expense">
                    <span aria-hidden="true">↑</span>
                    <?= e(__('treasury.loans_outstanding')) ?> <?= e($currency->format((float) ($totals['payable'] ?? 0))) ?>
                </span>
                <span class="is-income">
                    <span aria-hidden="true">↓</span>
                    <?= e(__('treasury.loans_receivable')) ?> <?= e($currency->format((float) ($totals['receivable'] ?? 0))) ?>
                </span>
            <?php else: ?>
                <span class="is-expense">
                    <span aria-hidden="true">↑</span>
                    <?= e($currency->format((float) $totals['expense'])) ?>
                </span>
                <span class="is-income">
                    <span aria-hidden="true">↓</span>
                    <?= e($currency->format((float) $totals['income'])) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>
    <p class="setup-hint muted"><?= e(__('treasury.' . $key . '_overview_hint', [
        'movements' => (string) (int) $totals['movements'],
    ])) ?></p>
</section>

<form class="panel filter-bar suppliers-filter" method="get" action="<?= e(url($listPath)) ?>" role="search" data-live-filter>
    <?= field('search', [
        'name' => 'q',
        'id' => 'positions-q',
        'label' => (string) __('treasury.' . $key . '_search'),
        'value' => $query,
        'context' => 'filter',
        'placeholder' => (string) __('treasury.' . $key . '_search_placeholder'),
        'maxlength' => 120,
        'attrs' => ['enterkeyhint' => 'search', 'autocomplete' => 'off'],
    ]) ?>
    <?= field('select', [
        'name' => 'sort',
        'id' => 'positions-sort',
        'label' => (string) __('treasury.suppliers_sort'),
        'value' => $sortKey,
        'context' => 'filter',
        'include_empty' => false,
        'options' => [
            'volume' => (string) __('treasury.suppliers_sort_volume'),
            'name' => (string) __('treasury.suppliers_sort_name'),
        ],
    ]) ?>
    <div class="suppliers-filter-actions">
        <button class="btn btn-sm" type="submit"><?= e(__('treasury.suppliers_search_action')) ?></button>
        <?php if ($query !== ''): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($resetUrl()) ?>"><?= e(__('treasury.filter_reset')) ?></a>
        <?php endif; ?>
    </div>
</form>

<div class="panel">
    <?php if ($positions === []): ?>
        <div class="empty-state">
            <strong><?= e($query !== '' ? __('treasury.' . $key . '_empty_search') : __('treasury.' . $key . '_empty')) ?></strong>
            <?php if ($query !== ''): ?>
                <p class="muted"><?= e(__('treasury.suppliers_empty_search_hint', ['q' => $query])) ?></p>
            <?php endif; ?>
        </div>
    <?php elseif ($isLoan): ?>
        <div class="loan-register">
            <?php foreach ($positions as $row): ?>
                <?php
                $received = (float) ($row['received'] ?? 0);
                $repaid = (float) ($row['repaid'] ?? 0);
                $payable = (float) ($row['payable'] ?? 0);
                $given = (float) ($row['given'] ?? 0);
                $recovered = (float) ($row['recovered'] ?? 0);
                $receivable = (float) ($row['receivable'] ?? 0);
                $loans = is_array($row['loans'] ?? null) ? $row['loans'] : [];
                $unmatched = is_array($row['unmatched'] ?? null) ? $row['unmatched'] : [];
                ?>
                <details class="loan-card"<?= $payable > 0 || $receivable > 0 ? ' open' : '' ?>>
                    <summary>
                        <span class="loan-card-name"><?= e((string) ($row['name'] ?? '')) ?></span>
                        <span class="muted"><?= e((string) ($row['last_date_formatted'] ?? '')) ?></span>
                        <span class="loan-card-flows">
                            <?php if ($received > 0 || $repaid > 0): ?>
                                <span class="is-income"><?= e(__('treasury.loans_received')) ?> <?= e($currency->format($received)) ?></span>
                                <span class="is-expense"><?= e(__('treasury.loans_repaid')) ?> <?= e($currency->format($repaid)) ?></span>
                                <span class="loan-card-open"><?= e(__('treasury.loans_outstanding')) ?> <?= e($currency->format($payable)) ?></span>
                            <?php endif; ?>
                            <?php if ($given > 0 || $recovered > 0): ?>
                                <span class="is-expense"><?= e(__('treasury.loans_given')) ?> <?= e($currency->format($given)) ?></span>
                                <span class="is-income"><?= e(__('treasury.loans_recovered')) ?> <?= e($currency->format($recovered)) ?></span>
                                <span class="loan-card-open"><?= e(__('treasury.loans_receivable')) ?> <?= e($currency->format($receivable)) ?></span>
                            <?php endif; ?>
                        </span>
                    </summary>
                    <div class="loan-card-body">
                        <table class="loan-table">
                            <thead>
                            <tr>
                                <th><?= e(__('treasury.date')) ?></th>
                                <th><?= e(__('treasury.description')) ?></th>
                                <th class="is-num"><?= e(__('treasury.amount')) ?></th>
                                <th class="is-num"><?= e(__('treasury.loans_residual')) ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($loans as $loan): ?>
                                <?php
                                $loanId = (int) ($loan['id'] ?? 0);
                                $loanLabel = (string) ($loan['direction'] ?? '') === 'income'
                                    ? __('treasury.loans_new_received')
                                    : __('treasury.loans_new_given');
                                $loanRowLink = $canManage && $loanId > 0
                                    ? ['data-href' => $moveUrl($loanId), 'tabindex' => '0', 'role' => 'link',
                                        'aria-label' => __('treasury.edit') . ': ' . $loanLabel]
                                    : [];
                                ?>
                                <tr class="is-loan<?= $canManage && $loanId > 0 ? ' doc-row-editable' : '' ?>"<?php foreach ($loanRowLink as $attr => $value): ?> <?= $attr ?>="<?= e($value) ?>"<?php endforeach; ?>>
                                    <td><?= e((string) ($loan['date_formatted'] ?? '')) ?></td>
                                    <td>
                                        <strong><?= e($loanLabel) ?></strong>
                                        <?php if ((string) ($loan['category_label'] ?? '') !== ''): ?><span class="loan-tag"><?= e((string) $loan['category_label']) ?></span><?php endif; ?>
                                        <?php if (!empty($loan['pending'])): ?><span class="loan-tag is-pending"><?= e(__('treasury.pending')) ?></span><?php endif; ?>
                                        <?php if ((string) ($loan['description'] ?? '') !== ''): ?><div class="muted"><?= e((string) $loan['description']) ?></div><?php endif; ?>
                                    </td>
                                    <td class="is-num"><?= e($currency->format((float) ($loan['amount'] ?? 0))) ?></td>
                                    <td class="is-num"><?= (float) ($loan['outstanding'] ?? 0) > 0 ? e($currency->format((float) $loan['outstanding'])) : '—' ?></td>
                                </tr>
                                <?php foreach ((array) ($loan['repayments'] ?? []) as $repayment): ?>
                                    <?php
                                    $repaymentId = (int) ($repayment['id'] ?? 0);
                                    $repaymentText = trim((string) ($repayment['description'] ?? ''));
                                    if ($repaymentText === '') {
                                        $repaymentText = (string) ($repayment['category_label'] ?? '');
                                    }
                                    $repaymentLink = $canManage && $repaymentId > 0
                                        ? ['data-href' => $moveUrl($repaymentId), 'tabindex' => '0', 'role' => 'link',
                                            'aria-label' => __('treasury.edit') . ': ' . $repaymentText]
                                        : [];
                                    ?>
                                    <tr class="is-repayment<?= $canManage && $repaymentId > 0 ? ' doc-row-editable' : '' ?>"<?php foreach ($repaymentLink as $attr => $value): ?> <?= $attr ?>="<?= e($value) ?>"<?php endforeach; ?>>
                                        <td><?= e((string) ($repayment['date_formatted'] ?? '')) ?></td>
                                        <td>
                                            <span aria-hidden="true">↳</span> <?= e($repaymentText) ?>
                                            <?php if ((float) ($repayment['amount'] ?? 0) > (float) ($repayment['applied'] ?? 0)): ?>
                                                <span class="muted">/ <?= e($currency->format((float) ($repayment['amount'] ?? 0))) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="is-num"><?= e($currency->format((float) ($repayment['applied'] ?? 0))) ?></td>
                                        <td></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <?php foreach ($unmatched as $legacy): ?>
                                <?php
                                $legacyId = (int) ($legacy['id'] ?? 0);
                                $legacyText = trim((string) ($legacy['description'] ?? ''));
                                if ($legacyText === '') {
                                    $legacyText = (string) ($legacy['category_label'] ?? '');
                                }
                                $legacyLink = $canManage && $legacyId > 0
                                    ? ['data-href' => $moveUrl($legacyId), 'tabindex' => '0', 'role' => 'link',
                                        'aria-label' => __('treasury.edit') . ': ' . $legacyText]
                                    : [];
                                ?>
                                <tr class="is-legacy<?= $canManage && $legacyId > 0 ? ' doc-row-editable' : '' ?>"<?php foreach ($legacyLink as $attr => $value): ?> <?= $attr ?>="<?= e($value) ?>"<?php endforeach; ?>>
                                    <td><?= e((string) ($legacy['date_formatted'] ?? '')) ?></td>
                                    <td><span aria-hidden="true">↳</span> <?= e($legacyText) ?> <span class="loan-tag"><?= e(__('treasury.loans_unmatched')) ?></span></td>
                                    <td class="is-num"><?= e($currency->format((float) ($legacy['amount'] ?? 0))) ?></td>
                                    <td></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="loan-card-foot">
                            <a class="btn btn-ghost btn-sm" href="<?= e($ledgerUrl($row)) ?>"><?= e(__('treasury.loans_ledger')) ?></a>
                        </p>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap embedded">
            <table class="suppliers-table">
                <thead>
                <tr>
                    <th><?= e(__('treasury.counterparty_short')) ?></th>
                    <th class="is-num"><?= e(__('treasury.suppliers_movements')) ?></th>
                    <th class="is-num"><?= e(__('treasury.deposits_paid')) ?></th>
                    <th class="is-num"><?= e(__('treasury.deposits_refunded')) ?></th>
                    <th class="is-num"><?= e(__('treasury.deposits_held')) ?></th>
                    <th><?= e(__('treasury.suppliers_last')) ?></th>
                    <th><span class="visually-hidden"><?= e(__('treasury.actions')) ?></span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($positions as $row): ?>
                    <?php
                    $income = (float) ($row['income'] ?? 0);
                    $expense = (float) ($row['expense'] ?? 0);
                    $open = $expense - $income;
                    $primary = $expense;
                    $secondary = $income;
                    ?>
                    <tr>
                        <td><a class="suppliers-name" href="<?= e($ledgerUrl($row)) ?>"><?= e((string) ($row['name'] ?? '')) ?></a></td>
                        <td class="is-num"><?= e((string) (int) ($row['movements'] ?? 0)) ?></td>
                        <td class="is-num is-income"><?= $primary > 0 ? e($currency->format($primary)) : '—' ?></td>
                        <td class="is-num is-expense"><?= $secondary > 0 ? e($currency->format($secondary)) : '—' ?></td>
                        <td class="is-num<?= $open < 0 ? ' is-negative' : '' ?>"><?= e($currency->format($open)) ?></td>
                        <td><?= e((string) ($row['last_date_formatted'] ?? '')) ?></td>
                        <td class="suppliers-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= e($ledgerUrl($row)) ?>"><?= e(__('treasury.suppliers_filter')) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

