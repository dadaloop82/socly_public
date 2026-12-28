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
 * Bare movements list, rendered with `layouts/embed` inside the movements dialog. It serves both
 * the counterparty popup (“Gestione controparti”, name in the page head) and the generic ledger
 * drill-down opened from budgets/reports (only the count: the dialog head carries the title).
 * The list is read-only; the movement card opens in this same popup (`embed=1`) and the dialog
 * head brings the operator back to the list.
 *
 * @var string $popup_title        counterparty name ('' in the generic drill-down)
 * @var bool $show_counterparty    print the counterparty column
 * @var list<array<string,mixed>> $movements
 * @var int $total
 * @var \Socly\Services\CurrencyService $currency
 * @var string $ledger_url          full ledger URL (“Apri in Prima cassa”)
 * @var string $ledger_return       ledger path the movement card returns to
 */
$popupTitle = (string) ($popup_title ?? '');
$showCounterparty = (bool) ($show_counterparty ?? false);
$movements = is_array($movements ?? null) ? $movements : [];
$total = (int) ($total ?? 0);
$ledgerUrl = (string) ($ledger_url ?? url('/treasury'));
$ledgerReturnPath = (string) ($ledger_return ?? '/treasury');
$canManage = can('treasury.manage');
$editUrl = static fn (int $id): string => url('/treasury/' . $id . '/edit?' . http_build_query([
    'embed' => '1',
    'ret' => $ledgerReturnPath,
]));
?>
<div class="supplier-movements-page">
    <header class="supplier-movements-head">
        <div>
            <?php if ($popupTitle !== ''): ?>
                <h1 class="supplier-movements-name"><?= e($popupTitle) ?></h1>
            <?php endif; ?>
            <p class="muted"><?= e(__('treasury.supplier_movements_count', ['count' => (string) $total])) ?></p>
        </div>
        <a class="btn btn-sm btn-ghost" href="<?= e($ledgerUrl) ?>" target="_top"><?= e(__('treasury.supplier_movements_open')) ?></a>
    </header>

    <?php if ($movements === []): ?>
        <p class="empty-state"><?= e($showCounterparty ? __('treasury.supplier_movements_none') : __('treasury.movements_popup_none')) ?></p>
    <?php else: ?>
        <div class="table-wrap embedded">
            <table class="data-table supplier-movements-table">
                <thead>
                <tr>
                    <th><?= e(__('treasury.date')) ?></th>
                    <?php if ($showCounterparty): ?>
                        <th><?= e(__('treasury.counterparty_short')) ?></th>
                    <?php endif; ?>
                    <th><?= e(__('treasury.description')) ?></th>
                    <th><?= e(__('treasury.category')) ?></th>
                    <th class="is-num"><?= e(__('treasury.amount')) ?></th>
                    <?php if ($canManage): ?>
                        <th><span class="visually-hidden"><?= e(__('treasury.actions')) ?></span></th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($movements as $movement): ?>
                    <?php
                    $movementId = (int) ($movement['id'] ?? 0);
                    $direction = (string) ($movement['direction'] ?? 'expense');
                    $amount = (float) ($movement['amount'] ?? 0);
                    $rowBeneficiary = trim((string) ($movement['beneficiary'] ?? ''));
                    // A movement is linked to a member OR carries a free-text supplier (the form
                    // never stores both): the register prints the member name, so the dialog does
                    // the same instead of showing “Nessuno” on every member-linked row.
                    $memberLabel = trim((string) (($movement['last_name'] ?? '') . ' ' . ($movement['first_name'] ?? '')));
                    $rowCounterparty = $memberLabel !== '' ? $memberLabel : $rowBeneficiary;
                    $description = trim((string) ($movement['description'] ?? ''));
                    if ($description === '') {
                        $description = trim((string) ($movement['invoice_title'] ?? ''));
                    }
                    $accountKey = \Socly\Services\TreasuryService::normalizeAccount((string) ($movement['account'] ?? ''));
                    $accountLabel = $accountKey !== '' ? treasury_account_label($accountKey) : '';
                    $categoryKey = trim((string) ($movement['category'] ?? ''));
                    $categoryLabel = $categoryKey !== '' ? treasury_category_label($categoryKey) : '';
                    $sign = $direction === 'income' ? '+' : ($direction === 'transfer' ? '↔ ' : '−');
                    ?>
                    <tr>
                        <td class="supplier-movements-date"><?= e(format_date($movement['movement_date'] ?? null) ?: (string) ($movement['movement_date'] ?? '')) ?></td>
                        <?php if ($showCounterparty): ?>
                            <td><?= e($rowCounterparty !== '' ? $rowCounterparty : (string) __('treasury.none')) ?></td>
                        <?php endif; ?>
                        <td>
                            <span class="supplier-movements-description"><?= e($description !== '' ? $description : (string) __('treasury.none')) ?></span>
                            <?php if ($accountLabel !== ''): ?>
                                <span class="muted supplier-movements-meta"><?= e($accountLabel) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($movement['withholding'])): ?>
                                <span class="muted supplier-movements-meta"><?= e(__('treasury.withholding_formula', [
                                    'net' => $currency->format($amount),
                                    'tax' => $currency->format((float) ($movement['withholding_amount'] ?? 0)),
                                    'gross' => $currency->format((float) ($movement['gross_amount'] ?? 0)),
                                ])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($categoryLabel !== '' ? $categoryLabel : (string) __('treasury.none')) ?></td>
                        <td class="is-num <?= $direction === 'income' ? 'is-income' : ($direction === 'transfer' ? '' : 'is-expense') ?>">
                            <?= e($sign . $currency->format($amount)) ?>
                        </td>
                        <?php if ($canManage): ?>
                            <td class="supplier-movements-actions">
                                <?php if ($movementId > 0): ?>
                                    <a class="btn btn-sm btn-ghost" href="<?= e($editUrl($movementId)) ?>"><?= e(__('treasury.edit')) ?></a>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($movements) < $total): ?>
            <p class="muted supplier-movements-more">
                <?= e(__('treasury.supplier_movements_limited', [
                    'shown' => (string) count($movements),
                    'total' => (string) $total,
                ])) ?>
            </p>
        <?php endif; ?>
    <?php endif; ?>
</div>
