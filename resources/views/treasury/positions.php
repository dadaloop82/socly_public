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
 * Managed positions of the cash book: loans (financings with the members) and security deposits
 * (SIAE, municipality, rent contract…). Deposits keep the layout of the supplier register;
 * the loan register shows one card per counterparty — the loan as a macro-item with the movements
 * that settled it underneath, read straight from the categories of “Rapporti finanziari con i soci”.
 *
 * @var string $kind 'loan'|'deposit'
 * @var string $category Ledger filter of the register (member-financial group / security_deposit)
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
$category = (string) ($category ?? ($isLoan ? \Socly\Services\TreasuryService::MEMBER_FINANCIAL_FILTER : 'security_deposit'));
$query = (string) ($search_query ?? '');
$sortKey = (string) ($sort ?? 'volume') === 'name' ? 'name' : 'volume';
$key = $isLoan ? 'loans' : 'deposits';
$listPath = '/treasury/' . ($isLoan ? 'loans' : 'deposits');
$ledgerParams = static function (array $row) use ($category): array {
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
    return $params;
};
$ledgerUrl = static fn (array $row): string => ledger_url($ledgerParams($row));
// Same drill-down in the movements dialog (the register page stays behind the popup).
$movementsUrl = static fn (array $row): string => movements_url($ledgerParams($row));
$resetUrl = static function () use ($listPath, $query, $sortKey): string {
    $params = array_filter(['q' => $query, 'sort' => $sortKey === 'volume' ? '' : $sortKey]);
    return url($listPath) . ($params === [] ? '' : '?' . http_build_query($params));
};
// Each button opens the form already on the category of the operation and on its own direction: the
// category is what puts a movement in this register, there is no flag to switch on any more.
$createUrl = static function (string $createCategory, string $direction): string {
    return url('/treasury/create?' . http_build_query(['category' => $createCategory, 'direction' => $direction]));
};
$canManage = can('treasury.manage');
$moveUrl = static function (int $id): string {
    return url('/treasury/' . $id . '/edit');
};
// “Gestione prestiti” is read in two sections — money received and money given: same register,
// split by the direction of the loan, each side with its own rows, sums and actions.
$loanSections = is_array($loan_sections ?? null) ? $loan_sections : [];
$loanSectionsOrder = ['received', 'given'];
$linkCandidates = is_array($loan_link_candidates ?? null) ? $loan_link_candidates : [];
$sectionCandidates = [];
foreach ($loanSectionsOrder as $side) {
    $sideDirection = $side === 'given' ? 'expense' : 'income';
    $sectionCandidates[$side] = array_values(array_filter(
        $linkCandidates,
        static fn (array $candidate): bool => (string) ($candidate['direction'] ?? '') === $sideDirection
    ));
}
// Where “Collega a prestito” / “Scollega” come back to: the register as the operator is reading it.
$returnParams = array_filter(['q' => $query, 'sort' => $sortKey === 'volume' ? '' : $sortKey]);
$returnPath = $listPath . ($returnParams === [] ? '' : '?' . http_build_query($returnParams));
?>
<div class="page-header">
    <div class="titles">
        <h1 class="page-title"><?= e(__('treasury.' . $key . '_title')) ?></h1>
        <p class="page-lede"><?= e(__('treasury.' . $key . '_lede')) ?></p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= e(url('/treasury')) ?>"><?= e(__('treasury.suppliers_back')) ?></a>
        <?php if ($canManage && !$isLoan): ?>
            <a class="btn" href="<?= e($createUrl('security_deposit', 'expense')) ?>">
                <?= e(__('treasury.' . $key . '_new')) ?>
            </a>
            <a class="btn btn-ghost" href="<?= e($createUrl('security_deposit', 'income')) ?>">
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
            <?php foreach ($loanSectionsOrder as $side): ?>
                <?php
                $section = is_array($loanSections[$side] ?? null) ? $loanSections[$side] : [];
                $sectionRows = is_array($section['rows'] ?? null) ? $section['rows'] : [];
                $sectionTotals = is_array($section['totals'] ?? null) ? $section['totals'] : [];
                // Open loans of this side: the settlement of an unmatched movement can point at them.
                $candidates = $sectionCandidates[$side] ?? [];
                $linkOptions = [];
                foreach ($candidates as $candidate) {
                    $linkOptions[] = [
                        'value' => (string) (int) ($candidate['id'] ?? 0),
                        'label' => (string) __('treasury.loans_link_option', [
                            'party' => (string) ($candidate['party'] ?? ''),
                            'date' => (string) ($candidate['date_formatted'] ?? ''),
                            'amount' => $currency->format((float) ($candidate['amount'] ?? 0)),
                            'outstanding' => $currency->format((float) ($candidate['outstanding'] ?? 0)),
                        ]),
                    ];
                }
                ?>
                <section class="loan-section" data-loan-section="<?= e($side) ?>">
                    <header class="loan-section-head">
                        <div class="loan-section-heading">
                            <h2 class="loan-section-title"><?= e(__('treasury.loans_section_' . $side)) ?></h2>
                            <p class="muted"><?= e(__('treasury.loans_section_' . $side . '_lede')) ?></p>
                        </div>
                        <div class="loan-section-bar">
                            <div class="loan-card-flows loan-section-flows">
                                <?php if ($side === 'received'): ?>
                                    <span class="is-income"><?= e(__('treasury.loans_received')) ?> <?= e($currency->format((float) ($sectionTotals['received'] ?? 0))) ?></span>
                                    <span class="is-expense"><?= e(__('treasury.loans_repaid')) ?> <?= e($currency->format((float) ($sectionTotals['repaid'] ?? 0))) ?></span>
                                    <span class="loan-card-open"><?= e(__('treasury.loans_outstanding')) ?> <?= e($currency->format((float) ($sectionTotals['payable'] ?? 0))) ?></span>
                                <?php else: ?>
                                    <span class="is-expense"><?= e(__('treasury.loans_given')) ?> <?= e($currency->format((float) ($sectionTotals['given'] ?? 0))) ?></span>
                                    <span class="is-income"><?= e(__('treasury.loans_recovered')) ?> <?= e($currency->format((float) ($sectionTotals['recovered'] ?? 0))) ?></span>
                                    <span class="loan-card-open"><?= e(__('treasury.loans_receivable')) ?> <?= e($currency->format((float) ($sectionTotals['receivable'] ?? 0))) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($canManage && $side === 'received'): ?>
                                <div class="loan-section-actions">
                                    <a class="btn btn-sm" href="<?= e($createUrl('member_financing_received', 'income')) ?>"><?= e(__('treasury.loans_new_received')) ?></a>
                                    <?php // The settlement may already be in the cash book: the dialog asks whether to
                                    // associate an existing movement or to record a new one. Without JS the link
                                    // goes straight to the form with the category of the settlement. ?>
                                    <a class="btn btn-ghost btn-sm" href="<?= e($createUrl('member_financing_refund', 'expense')) ?>"
                                       data-loan-settle-open><?= e(__('treasury.loans_repay')) ?></a>
                                </div>
                            <?php elseif ($canManage): ?>
                                <div class="loan-section-actions">
                                    <a class="btn btn-sm" href="<?= e($createUrl('member_loan_granted', 'expense')) ?>"><?= e(__('treasury.loans_new_given')) ?></a>
                                    <a class="btn btn-ghost btn-sm" href="<?= e($createUrl('member_loan_repayment', 'income')) ?>"
                                       data-loan-settle-open><?= e(__('treasury.loans_collect')) ?></a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </header>
                    <?php if ($sectionRows === []): ?>
                        <p class="muted loan-section-empty"><?= e(__('treasury.loans_section_empty')) ?></p>
                    <?php endif; ?>
            <?php foreach ($sectionRows as $row): ?>
                <?php
                $received = (float) ($row['received'] ?? 0);
                $repaid = (float) ($row['repaid'] ?? 0);
                $payable = (float) ($row['payable'] ?? 0);
                $given = (float) ($row['given'] ?? 0);
                $recovered = (float) ($row['recovered'] ?? 0);
                $receivable = (float) ($row['receivable'] ?? 0);
                $loans = is_array($row['loans'] ?? null) ? $row['loans'] : [];
                $accessories = is_array($row['accessories'] ?? null) ? $row['accessories'] : [];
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
                                $loanLabel = (string) ($loan['category_label'] ?? '');
                                if ($loanLabel === '') {
                                    $loanLabel = (string) ($loan['direction'] ?? '') === 'income'
                                        ? __('treasury.loans_new_received')
                                        : __('treasury.loans_new_given');
                                }
                                $loanReversed = (float) ($loan['reversed'] ?? 0);
                                $loanNet = round((float) ($loan['amount'] ?? 0) - $loanReversed, 2);
                                $loanRowLink = $canManage && $loanId > 0
                                    ? ['data-href' => $moveUrl($loanId), 'tabindex' => '0', 'role' => 'link',
                                        'aria-label' => __('treasury.edit') . ': ' . $loanLabel]
                                    : [];
                                ?>
                                <tr class="is-loan<?= $canManage && $loanId > 0 ? ' doc-row-editable' : '' ?>"<?php foreach ($loanRowLink as $attr => $value): ?> <?= $attr ?>="<?= e($value) ?>"<?php endforeach; ?>>
                                    <td><?= e((string) ($loan['date_formatted'] ?? '')) ?></td>
                                    <td>
                                        <strong><?= e($loanLabel) ?></strong>
                                        <?php if ($loanReversed > 0): ?><span class="loan-tag"><?= e(__('treasury.loans_reversed')) ?></span><?php endif; ?>
                                        <?php if (!empty($loan['pending'])): ?><span class="loan-tag is-pending"><?= e(__('treasury.pending')) ?></span><?php endif; ?>
                                        <?php if ((string) ($loan['description'] ?? '') !== ''): ?><div class="muted"><?= e((string) $loan['description']) ?></div><?php endif; ?>
                                    </td>
                                    <td class="is-num">
                                        <?= e($currency->format($loanNet)) ?>
                                        <?php if ($loanReversed > 0): ?>
                                            <span class="muted">/ <?= e($currency->format((float) ($loan['amount'] ?? 0))) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="is-num"><?= (float) ($loan['outstanding'] ?? 0) > 0 ? e($currency->format((float) $loan['outstanding'])) : '—' ?></td>
                                </tr>
                                <?php foreach ((array) ($loan['repayments'] ?? []) as $repayment): ?>
                                    <?php
                                    $repaymentId = (int) ($repayment['id'] ?? 0);
                                    $repaymentReversed = (float) ($repayment['reversed'] ?? 0);
                                    $repaymentApplied = round((float) ($repayment['applied'] ?? 0) - $repaymentReversed, 2);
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
                                            <?php if ($repaymentReversed > 0): ?><span class="loan-tag"><?= e(__('treasury.loans_reversed')) ?></span><?php endif; ?>
                                            <?php if ((float) ($repayment['amount'] ?? 0) > (float) ($repayment['applied'] ?? 0)): ?>
                                                <span class="muted">/ <?= e($currency->format((float) ($repayment['amount'] ?? 0))) ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($repayment['linked'])): ?>
                                                <span class="loan-tag"><?= e(__('treasury.loans_linked_manual')) ?></span>
                                                <?php if ((string) ($repayment['linked_from'] ?? '') !== ''): ?>
                                                    <span class="muted"><?= e(__('treasury.loans_linked_from', ['party' => (string) $repayment['linked_from']])) ?></span>
                                                <?php endif; ?>
                                                <?php if ($canManage && $repaymentId > 0): ?>
                                                    <form class="inline-form" method="post" action="<?= e(url('/treasury/loans/unlink')) ?>"
                                                          data-confirm="<?= e(__('treasury.loans_unlink_confirm')) ?>">
                                                        <?= csrf_field() ?>
                                                        <?= field('hidden', ['name' => 'movement_id', 'value' => (string) $repaymentId]) ?>
                                                        <?= field('hidden', ['name' => 'ret', 'value' => $returnPath]) ?>
                                                        <button type="submit" class="btn btn-ghost btn-sm"><?= e(__('treasury.loans_unlink_action')) ?></button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="is-num"><?= e($currency->format($repaymentApplied)) ?></td>
                                        <td></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php foreach ((array) ($loan['reversals'] ?? []) as $reversal): ?>
                                    <?php
                                    $reversalId = (int) ($reversal['id'] ?? 0);
                                    $reversalText = trim((string) ($reversal['description'] ?? ''));
                                    if ($reversalText === '') {
                                        $reversalText = (string) ($reversal['category_label'] ?? '');
                                    }
                                    $reversalLink = $canManage && $reversalId > 0
                                        ? ['data-href' => $moveUrl($reversalId), 'tabindex' => '0', 'role' => 'link',
                                            'aria-label' => __('treasury.edit') . ': ' . $reversalText]
                                        : [];
                                    ?>
                                    <tr class="is-reversal<?= $canManage && $reversalId > 0 ? ' doc-row-editable' : '' ?>"<?php foreach ($reversalLink as $attr => $value): ?> <?= $attr ?>="<?= e($value) ?>"<?php endforeach; ?>>
                                        <td><?= e((string) ($reversal['date_formatted'] ?? '')) ?></td>
                                        <td>
                                            <span aria-hidden="true">↳</span> <?= e($reversalText) ?>
                                            <span class="loan-tag"><?= e(__('treasury.loans_reversion')) ?></span>
                                        </td>
                                        <td class="is-num">− <?= e($currency->format((float) ($reversal['applied'] ?? 0))) ?></td>
                                        <td></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <?php foreach ($accessories as $accessory): ?>
                                <?php
                                $accessoryId = (int) ($accessory['id'] ?? 0);
                                $accessoryText = (string) ($accessory['category_label'] ?? '');
                                $accessoryReversed = (float) ($accessory['reversed'] ?? 0);
                                $accessoryNet = round((float) ($accessory['amount'] ?? 0) - $accessoryReversed, 2);
                                $accessoryLink = $canManage && $accessoryId > 0
                                    ? ['data-href' => $moveUrl($accessoryId), 'tabindex' => '0', 'role' => 'link',
                                        'aria-label' => __('treasury.edit') . ': ' . $accessoryText]
                                    : [];
                                ?>
                                <tr class="is-accessory<?= $canManage && $accessoryId > 0 ? ' doc-row-editable' : '' ?>"<?php foreach ($accessoryLink as $attr => $value): ?> <?= $attr ?>="<?= e($value) ?>"<?php endforeach; ?>>
                                    <td><?= e((string) ($accessory['date_formatted'] ?? '')) ?></td>
                                    <td>
                                        <strong><?= e($accessoryText) ?></strong>
                                        <?php if ($accessoryReversed > 0): ?><span class="loan-tag"><?= e(__('treasury.loans_reversed')) ?></span><?php endif; ?>
                                        <?php if (!empty($accessory['pending'])): ?><span class="loan-tag is-pending"><?= e(__('treasury.pending')) ?></span><?php endif; ?>
                                        <?php if ((string) ($accessory['description'] ?? '') !== ''): ?><div class="muted"><?= e((string) $accessory['description']) ?></div><?php endif; ?>
                                    </td>
                                    <td class="is-num"><?= e($currency->format($accessoryNet)) ?></td>
                                    <td class="is-num">—</td>
                                </tr>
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
                                    <td>
                                        <span aria-hidden="true">↳</span> <?= e($legacyText) ?>
                                        <?php if (!empty($legacy['linked_from'])): ?>
                                            <span class="muted"><?= e(__('treasury.loans_linked_from', ['party' => (string) $legacy['linked_from']])) ?></span>
                                        <?php endif; ?>
                                        <?php if ($canManage && $legacyId > 0 && !empty($legacy['linked'])): ?>
                                            <form class="inline-form" method="post" action="<?= e(url('/treasury/loans/unlink')) ?>"
                                                  data-confirm="<?= e(__('treasury.loans_unlink_confirm')) ?>">
                                                <?= csrf_field() ?>
                                                <?= field('hidden', ['name' => 'movement_id', 'value' => (string) $legacyId]) ?>
                                                <?= field('hidden', ['name' => 'ret', 'value' => $returnPath]) ?>
                                                <button type="submit" class="btn btn-ghost btn-sm"><?= e(__('treasury.loans_unlink_action')) ?></button>
                                            </form>
                                        <?php elseif ($canManage && $legacyId > 0 && $linkOptions !== []): ?>
                                            <button type="button" class="btn btn-ghost btn-sm loan-link-open"
                                                    data-loan-link-open
                                                    data-movement-id="<?= e((string) $legacyId) ?>"
                                                    data-movement-context="<?= e((string) __('treasury.loans_link_context', [
                                                        'date' => (string) ($legacy['date_formatted'] ?? ''),
                                                        'amount' => $currency->format((float) ($legacy['amount'] ?? 0)),
                                                        'movement' => $legacyText,
                                                    ])) ?>">
                                                <?= e(__('treasury.loans_link_action')) ?>
                                            </button>
                                        <?php else: ?>
                                            <span class="loan-tag"><?= e(__('treasury.loans_unmatched')) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="is-num"><?= e($currency->format((float) ($legacy['amount'] ?? 0))) ?></td>
                                    <td></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="loan-card-foot">
                            <a class="btn btn-ghost btn-sm" href="<?= e($ledgerUrl($row)) ?>"
                               data-movements-popup
                               data-movements-url="<?= e($movementsUrl($row)) ?>"
                               data-movements-title="<?= e((string) ($row['name'] ?? '')) ?>"><?= e(__('treasury.loans_ledger')) ?></a>
                        </p>
                    </div>
                </details>
            <?php endforeach; ?>
                    <?php if ($canManage && $linkOptions !== []): ?>
                        <?php
                        // “Registra restituzione / rimborso”: first ask whether the settlement is
                        // already in the cash book. “Associa un movimento esistente” searches the
                        // settlements of this side (`GET /treasury/loans/settlements`) and links the
                        // picked one to an open loan; “Registra un nuovo movimento” opens the movement
                        // form on the category of the settlement, as the button did before.
                        $settleCategory = $side === 'given' ? 'member_loan_repayment' : 'member_financing_refund';
                        $settleDirection = $side === 'given' ? 'income' : 'expense';
                        $settleTitle = $side === 'given' ? __('treasury.loans_collect') : __('treasury.loans_repay');
                        ?>
                        <dialog class="member-collect-dialog loan-link-dialog loan-settle-dialog"
                                data-loan-settle-dialog
                                data-side="<?= e($side) ?>"
                                data-search-url="<?= e(url('/treasury/loans/settlements')) ?>"
                                data-empty-text="<?= e(__('treasury.loans_settle_search_empty')) ?>"
                                data-error-text="<?= e(__('treasury.loans_settle_search_error')) ?>"
                                data-linked-text="<?= e(__('treasury.loans_settle_linked')) ?>">
                            <div class="member-leave-shell">
                                <h3 class="section-title"><?= e($settleTitle) ?></h3>
                                <p class="muted"><?= e(__('treasury.loans_settle_lede')) ?></p>
                                <div class="loan-settle-choice" data-loan-settle-choice>
                                    <button type="button" class="btn" data-loan-settle-existing><?= e(__('treasury.loans_settle_existing')) ?></button>
                                    <a class="btn btn-ghost" href="<?= e($createUrl($settleCategory, $settleDirection)) ?>"><?= e(__('treasury.loans_settle_new')) ?></a>
                                </div>
                                <form method="post" action="<?= e(url('/treasury/loans/link')) ?>" data-loan-settle-form hidden>
                                    <?= csrf_field() ?>
                                    <?= field('hidden', ['name' => 'movement_id', 'id' => 'loan-settle-movement-' . $side, 'value' => '', 'attrs' => ['data-loan-settle-movement' => true]]) ?>
                                    <?= field('hidden', ['name' => 'ret', 'id' => 'loan-settle-ret-' . $side, 'value' => $returnPath]) ?>
                                    <?php // No name: the search text stays out of the POST, the dialog searches live. ?>
                                    <?= field('search', [
                                        'name' => '',
                                        'id' => 'loan-settle-query-' . $side,
                                        'label' => (string) __('treasury.loans_settle_search_label'),
                                        'placeholder' => (string) __('treasury.loans_settle_search_placeholder'),
                                        'maxlength' => 120,
                                        'attrs' => ['data-loan-settle-query' => true, 'enterkeyhint' => 'search'],
                                    ]) ?>
                                    <ul class="loan-settle-results" data-loan-settle-results></ul>
                                    <p class="muted loan-settle-status" data-loan-settle-status></p>
                                    <p class="loan-settle-picked" data-loan-settle-context hidden></p>
                                    <?= field('select', [
                                        'name' => 'loan_id',
                                        'id' => 'loan-settle-target-' . $side,
                                        'label' => (string) __('treasury.loans_link_target'),
                                        'context' => 'member',
                                        'required' => true,
                                        'include_empty' => true,
                                        'empty_label' => (string) __('treasury.loans_link_placeholder'),
                                        'options' => $linkOptions,
                                    ]) ?>
                                    <div class="member-leave-actions">
                                        <button type="button" class="btn btn-ghost" data-loan-settle-close><?= e(__('common.cancel')) ?></button>
                                        <button type="submit" class="btn" data-loan-settle-submit disabled><?= e(__('treasury.loans_link_submit')) ?></button>
                                    </div>
                                </form>
                            </div>
                        </dialog>
                        <?php // One dialog per section: it only lists the open loans of that side, so the
                        // picked settlement already has the right direction (a repayment closes a loan
                        // received, a collection closes a loan given). ?>
                        <dialog class="member-collect-dialog loan-link-dialog" data-loan-link-dialog>
                            <div class="member-leave-shell">
                                <h3 class="section-title"><?= e(__('treasury.loans_link_title')) ?></h3>
                                <p class="muted" data-loan-link-context><?= e(__('treasury.loans_link_lede')) ?></p>
                                <form method="post" action="<?= e(url('/treasury/loans/link')) ?>" data-loan-link-form>
                                    <?= csrf_field() ?>
                                    <?= field('hidden', ['name' => 'movement_id', 'id' => 'loan-link-movement-' . $side, 'value' => '', 'attrs' => ['data-loan-link-movement' => true]]) ?>
                                    <?= field('hidden', ['name' => 'ret', 'id' => 'loan-link-ret-' . $side, 'value' => $returnPath]) ?>
                                    <?= field('select', [
                                        'name' => 'loan_id',
                                        'id' => 'loan-link-target-' . $side,
                                        'label' => (string) __('treasury.loans_link_target'),
                                        'context' => 'member',
                                        'required' => true,
                                        'include_empty' => true,
                                        'empty_label' => (string) __('treasury.loans_link_placeholder'),
                                        'options' => $linkOptions,
                                    ]) ?>
                                    <div class="member-leave-actions">
                                        <button type="button" class="btn btn-ghost" data-loan-link-close><?= e(__('common.cancel')) ?></button>
                                        <button type="submit" class="btn"><?= e(__('treasury.loans_link_submit')) ?></button>
                                    </div>
                                </form>
                            </div>
                        </dialog>
                    <?php endif; ?>
                </section>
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
                        <td><a class="suppliers-name" href="<?= e($ledgerUrl($row)) ?>"
                               data-movements-popup
                               data-movements-url="<?= e($movementsUrl($row)) ?>"
                               data-movements-title="<?= e((string) ($row['name'] ?? '')) ?>"><?= e((string) ($row['name'] ?? '')) ?></a></td>
                        <td class="is-num"><?= e((string) (int) ($row['movements'] ?? 0)) ?></td>
                        <td class="is-num is-income"><?= $primary > 0 ? e($currency->format($primary)) : '—' ?></td>
                        <td class="is-num is-expense"><?= $secondary > 0 ? e($currency->format($secondary)) : '—' ?></td>
                        <td class="is-num<?= $open < 0 ? ' is-negative' : '' ?>"><?= e($currency->format($open)) ?></td>
                        <td><?= e((string) ($row['last_date_formatted'] ?? '')) ?></td>
                        <td class="suppliers-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= e($ledgerUrl($row)) ?>"
                               data-movements-popup
                               data-movements-url="<?= e($movementsUrl($row)) ?>"
                               data-movements-title="<?= e((string) ($row['name'] ?? '')) ?>"><?= e(__('treasury.suppliers_filter')) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

