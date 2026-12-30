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
 * Final report — printable sheet (browser print → PDF) on the provincial
 * financial plan layout: budgeted, settled, supporting documents.
 *
 * @var array<string,mixed> $comparison
 * @var array<int,list<array<string,mixed>>> $evidence
 * @var \Socly\Services\CurrencyService $currency
 * @var string $assocName
 * @var string $assocLegalCode
 * @var string $assocLegalLabel
 * @var string $assocFiscalCode
 * @var string $assocCity
 * @var string|null $brandPrimary
 * @var string|null $brandAccent
 * @var string $generatedAt
 */
$budget = is_array($comparison['budget'] ?? null) ? $comparison['budget'] : [];
$sections = is_array($comparison['sections'] ?? null) ? $comparison['sections'] : [];
$totals = is_array($comparison['totals'] ?? null) ? $comparison['totals'] : [];
$unallocated = is_array($comparison['unallocated'] ?? null) ? $comparison['unallocated'] : [];
$evidence = is_array($evidence ?? null) ? $evidence : [];
$assocName = trim((string) ($assocName ?? '')) !== '' ? (string) $assocName : 'SOCLY';
$assocLegalCode = strtoupper(trim((string) ($assocLegalCode ?? '')));
$assocLegalLabel = trim((string) ($assocLegalLabel ?? ''));
$brandStyle = brand_root_style_decls($brandPrimary ?? null, $brandAccent ?? null);
// Plan lines offered one by one in the builder: every line of the sheet, label + section when
// two lines of different sections share the same label.
$planItemOptions = [];
$planItemLabelCounts = [];
foreach ($sections as $planSection) {
    foreach ((array) ($planSection['items'] ?? []) as $planItem) {
        $planItemLabel = (string) ($planItem['label'] ?? '');
        $planItemLabelCounts[$planItemLabel] = ($planItemLabelCounts[$planItemLabel] ?? 0) + 1;
    }
}
foreach ($sections as $planSection) {
    foreach ((array) ($planSection['items'] ?? []) as $planItem) {
        $planItemLabel = (string) ($planItem['label'] ?? '');
        if (($planItemLabelCounts[$planItemLabel] ?? 0) > 1) {
            $planItemLabel .= ' · ' . (string) ($planSection['title'] ?? '');
        }
        $planItemOptions[(string) (int) ($planItem['id'] ?? 0)] = $planItemLabel;
    }
}
// Language + sections builder: the sheet is generated only after the operator confirms it. Two
// extra groups travel with it: the columns printed on the income rows (Preventivo / Consuntivo /
// Residuo) and which plan lines to print (all of them by default).
if (\Socly\Support\PdfBuilder::gate('budget_rendiconto', [], [
    [
        'key' => 'income_cols',
        'label' => (string) __('pdfbuilder.opt_income_columns'),
        'hint' => (string) __('pdfbuilder.opt_income_columns_hint'),
        'values' => [
            'planned' => (string) __('budget.planned'),
            'actual' => (string) __('budget.actual'),
            'residual' => (string) __('budget.residual'),
        ],
    ],
    [
        'key' => 'items',
        'label' => (string) __('pdfbuilder.opt_plan_items'),
        'hint' => (string) __('pdfbuilder.opt_plan_items_hint'),
        'values' => $planItemOptions,
        'scroll' => true,
    ],
])) {
    return;
}
$pdf = static fn (string $section): bool => \Socly\Support\PdfBuilder::enabled('budget_rendiconto', $section);
$incomeCol = static fn (string $col): bool => \Socly\Support\PdfBuilder::optionEnabled('budget_rendiconto', 'income_cols', $col);
$itemShown = static fn (int $itemId): bool => \Socly\Support\PdfBuilder::optionEnabled('budget_rendiconto', 'items', (string) $itemId);
?>
<!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(__('budget.rendiconto_title', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?> — <?= e($assocName) ?></title>
    <style>
        :root { <?= $brandStyle ?> }
        * { box-sizing: border-box; }
        body {
          margin: 0;
          padding: 20px 24px 28px;
          font: 12.5px/1.45 "Segoe UI", Helvetica, Arial, sans-serif;
          color: #16181d;
          background: #f4f1ef;
        }
        .sheet {
          max-width: 900px;
          margin: 0 auto;
          background: #fff;
          border: 1px solid color-mix(in srgb, var(--brand-primary) 18%, #d8d5d2);
          border-radius: 16px;
          padding: 1.15rem 1.35rem 1.5rem;
        }
        .toolbar {
          max-width: 900px;
          margin: 0 auto 0.85rem;
          display: flex;
          justify-content: flex-end;
          gap: 0.5rem;
        }
        .toolbar button, .toolbar a {
          font: inherit;
          font-weight: 600;
          border-radius: 10px;
          border: 1px solid color-mix(in srgb, var(--brand-primary) 35%, #ccc);
          background: #fff;
          color: #16181d;
          padding: 0.45rem 0.9rem;
          cursor: pointer;
          text-decoration: none;
        }
        .doc-head { border-bottom: 2px solid var(--brand-primary); padding-bottom: 0.7rem; margin-bottom: 1rem; }
        .doc-assoc { font-size: 1.05rem; font-weight: 700; }
        .doc-meta { color: #555; font-size: 0.85rem; }
        h1 { font-size: 1.15rem; margin: 0.5rem 0 0.15rem; }
        h2 { font-size: 0.98rem; margin: 1.1rem 0 0.45rem; }
        table { width: 100%; border-collapse: collapse; margin: 0.35rem 0 0.6rem; }
        th, td { border: 1px solid #d9d5d1; padding: 0.32rem 0.45rem; vertical-align: top; text-align: left; }
        th { background: #f6f3f1; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        tr.section-total td { background: #faf8f7; font-weight: 600; }
        tr.grand-total td { background: color-mix(in srgb, var(--brand-primary) 10%, #fff); font-weight: 700; }
        .evidence { font-size: 0.78rem; color: #444; }
        .evidence span { display: block; white-space: nowrap; }
        .evidence-table th, .evidence-table td { font-size: 0.78rem; }
        .evidence-table .evidence-code { font-weight: 700; white-space: nowrap; }
        .evidence-table tr.evidence-section td {
          background: color-mix(in srgb, var(--brand-primary) 10%, #fff);
          font-weight: 700;
          text-transform: uppercase;
          letter-spacing: 0.03em;
        }
        .evidence-table tr.evidence-item td { background: #faf8f7; font-weight: 600; }
        .sign { margin-top: 2.2rem; display: flex; justify-content: space-between; gap: 2rem; }
        .sign div { flex: 1; border-top: 1px solid #333; padding-top: 0.4rem; font-size: 0.82rem; }
        .doc-note { margin-top: 1.2rem; font-size: 0.72rem; color: #666; }
        /* Phones: keep the accounting columns readable via horizontal scroll. */
        @media screen and (max-width: 720px) {
          body { padding: 10px 8px 18px; }
          .toolbar { flex-wrap: wrap; justify-content: flex-start; }
          .sheet {
            padding: 0.85rem 0.7rem 1rem;
            border-radius: 12px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
          }
          table { min-width: 44rem; }
          .evidence span { white-space: normal; }
          .sign { flex-direction: column; gap: 1.2rem; }
        }
        @media print {
          body { background: #fff; padding: 0; }
          .sheet { border: none; border-radius: 0; padding: 0; max-width: none; }
          .toolbar { display: none; }
          tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button type="button" data-print><?= e(__('budget.print')) ?></button>
    <a href="?"><?= e(__('common.cancel')) ?></a>
</div>
<div class="sheet">
    <header class="doc-head">
        <div class="doc-assoc"><?= e($assocName) ?><?= $assocLegalCode !== '' ? ' — ' . e($assocLegalCode) : '' ?></div>
        <?php if ($assocLegalLabel !== '' || $assocFiscalCode !== ''): ?>
            <div class="doc-meta">
                <?= e($assocLegalLabel) ?>
                <?= $assocFiscalCode !== '' ? ' · ' . e(__('budget.cf_label')) . ' ' . e($assocFiscalCode) : '' ?>
            </div>
        <?php endif; ?>
        <h1><?= e(__('budget.rendiconto_title', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?></h1>
        <div class="doc-meta"><?= e(__('budget.rendiconto_generated', ['date' => (string) ($generatedAt ?? '')])) ?></div>
    </header>

    <?php if ($pdf('plan')): ?>
    <?php foreach ($sections as $section): ?>
        <?php
        // Lines kept for the print: the builder can leave some out (all of them by default).
        $sectionItems = array_values(array_filter(
            (array) ($section['items'] ?? []),
            static fn (array $item): bool => $itemShown((int) ($item['id'] ?? 0))
        ));
        if ($sectionItems === []) {
            continue;
        }
        // The column choice (Preventivo / Consuntivo / Residuo) belongs to the income rows: a
        // section with any expense row keeps all three columns, so the table stays aligned.
        $sectionHasExpense = false;
        foreach ($sectionItems as $sectionItem) {
            if ((string) ($sectionItem['direction'] ?? '') !== 'income') {
                $sectionHasExpense = true;
                break;
            }
        }
        $showPlanned = $sectionHasExpense || $incomeCol('planned');
        $showActual = $sectionHasExpense || $incomeCol('actual');
        $showResidual = $sectionHasExpense || $incomeCol('residual');
        // Section totals follow the printed lines: hidden rows are not in the printed sum.
        $sectionPlannedNeed = 0.0;
        $sectionActualNeed = 0.0;
        foreach ($sectionItems as $sectionItem) {
            $sectionSign = (string) ($sectionItem['direction'] ?? '') === 'income' ? -1 : 1;
            $sectionPlannedNeed += $sectionSign * (float) ($sectionItem['planned'] ?? 0);
            $sectionActualNeed += $sectionSign * (float) ($sectionItem['actual'] ?? 0);
        }
        $sectionPlannedNeed = round($sectionPlannedNeed, 2);
        $sectionActualNeed = round($sectionActualNeed, 2);
        $sectionResidualNeed = round($sectionPlannedNeed - $sectionActualNeed, 2);
        ?>
        <h2><?= e((string) ($section['title'] ?? '')) ?></h2>
        <table>
            <thead>
            <tr>
                <th><?= e(__('budget.item_label')) ?></th>
                <?php if ($showPlanned): ?><th class="num"><?= e(__('budget.planned')) ?></th><?php endif; ?>
                <?php if ($showActual): ?><th class="num"><?= e(__('budget.actual')) ?></th><?php endif; ?>
                <?php if ($showResidual): ?><th class="num"><?= e(__('budget.residual')) ?></th><?php endif; ?>
                <th><?= e(__('budget.evidence')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($sectionItems as $item): ?>
                <tr>
                    <td><?= e((string) $item['label']) ?></td>
                    <?php if ($showPlanned): ?><td class="num"><?= e($currency->format((float) $item['planned'])) ?></td><?php endif; ?>
                    <?php if ($showActual): ?><td class="num"><?= e($currency->format((float) $item['actual'])) ?></td><?php endif; ?>
                    <?php if ($showResidual): ?><td class="num"><?= e($currency->format((float) $item['residual'])) ?></td><?php endif; ?>
                    <td class="evidence">
                        <?php $rows = $evidence[(int) $item['id']] ?? []; ?>
                        <?php if ($rows === []): ?>
                            <span>—</span>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <?php
                                // Compact reference in the plan: the receipt code + amount. The full
                                // details (document date/number, payment date, counterparty) live in
                                // the appendix below the statement.
                                $evidenceParts = [
                                    (string) ($row['code'] ?? ''),
                                    $currency->format((float) ($row['amount'] ?? 0)),
                                ];
                                ?>
                                <span><?= e(implode(' · ', array_filter($evidenceParts, static fn (string $part): bool => $part !== ''))) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr class="section-total">
                <td><?= e(__('budget.section_total_row')) ?></td>
                <?php if ($showPlanned): ?><td class="num"><?= e($currency->format($sectionPlannedNeed)) ?></td><?php endif; ?>
                <?php if ($showActual): ?><td class="num"><?= e($currency->format($sectionActualNeed)) ?></td><?php endif; ?>
                <?php if ($showResidual): ?><td class="num"><?= e($currency->format($sectionResidualNeed)) ?></td><?php endif; ?>
                <td></td>
            </tr>
            </tbody>
        </table>
    <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($unallocated !== [] && $pdf('unallocated')): ?>
        <h2><?= e(__('budget.unallocated_title', ['year' => (string) ($budget['fiscal_year'] ?? '')])) ?></h2>
        <table>
            <thead>
            <tr>
                <th><?= e(__('treasury.category')) ?></th>
                <th><?= e(__('budget.direction')) ?></th>
                <th class="num"><?= e(__('budget.movements')) ?></th>
                <th class="num"><?= e(__('budget.actual')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($unallocated as $row): ?>
                <tr>
                    <td><?= e((string) $row['label']) ?></td>
                    <td><?= e((string) $row['direction'] === 'income' ? __('budget.direction_income') : __('budget.direction_expense')) ?></td>
                    <td class="num"><?= e((string) $row['movements']) ?></td>
                    <td class="num"><?= e($currency->format((float) $row['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($pdf('totals')): ?>
    <table>
        <tbody>
        <tr class="grand-total">
            <td><?= e(__('budget.planned_expense')) ?></td>
            <td class="num"><?= e($currency->format((float) ($totals['planned_expense'] ?? 0))) ?></td>
        </tr>
        <tr class="grand-total">
            <td><?= e(__('budget.actual_expense')) ?></td>
            <td class="num"><?= e($currency->format((float) ($totals['actual_expense_all'] ?? 0))) ?></td>
        </tr>
        <tr class="grand-total">
            <td><?= e(__('budget.planned_income')) ?></td>
            <td class="num"><?= e($currency->format((float) ($totals['planned_income'] ?? 0))) ?></td>
        </tr>
        <tr class="grand-total">
            <td><?= e(__('budget.actual_income')) ?></td>
            <td class="num"><?= e($currency->format((float) ($totals['actual_income_all'] ?? 0))) ?></td>
        </tr>
        <tr class="grand-total">
            <td><?= e(__('budget.planned_need')) ?> / <?= e(__('budget.actual_need')) ?></td>
            <td class="num">
                <?= e($currency->format((float) ($totals['planned_need'] ?? 0))) ?>
                /
                <?= e($currency->format((float) ($totals['actual_need_all'] ?? 0))) ?>
            </td>
        </tr>
        </tbody>
    </table>
    <?php endif; ?>

    <?php
    // Appendix: the supporting documents in a readable table (code, document date/number,
    // payment date, counterparty, amount), grouped by cost centre as in the plan above.
    $evidenceCount = 0;
    foreach ($sections as $sectionRow) {
        foreach ((array) ($sectionRow['items'] ?? []) as $itemRow) {
            if (!$itemShown((int) ($itemRow['id'] ?? 0))) {
                continue;
            }
            $evidenceCount += count($evidence[(int) ($itemRow['id'] ?? 0)] ?? []);
        }
    }
    $evidenceDate = static function (string $value): string {
        if ($value === '') {
            return '—';
        }
        return (string) (format_date($value) ?: $value);
    };
    ?>
    <?php if ($evidenceCount > 0 && $pdf('evidence')): ?>
        <h2><?= e(__('budget.evidence_annex_title')) ?></h2>
        <table class="evidence-table">
            <thead>
            <tr>
                <th><?= e(__('budget.evidence_code')) ?></th>
                <th><?= e(__('budget.evidence_document_date')) ?></th>
                <th><?= e(__('budget.evidence_document_number')) ?></th>
                <th><?= e(__('budget.evidence_payment_date')) ?></th>
                <th><?= e(__('budget.evidence_counterparty')) ?></th>
                <th class="num"><?= e(__('budget.evidence_amount')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($sections as $sectionRow): ?>
                <?php
                $sectionRows = [];
                foreach ((array) ($sectionRow['items'] ?? []) as $itemRow) {
                    // A line left out of the plan table leaves its documents out of the annex too.
                    if (!$itemShown((int) ($itemRow['id'] ?? 0))) {
                        continue;
                    }
                    $itemEvidence = $evidence[(int) ($itemRow['id'] ?? 0)] ?? [];
                    if ($itemEvidence !== []) {
                        $sectionRows[] = ['label' => (string) ($itemRow['label'] ?? ''), 'rows' => $itemEvidence];
                    }
                }
                if ($sectionRows === []) {
                    continue;
                }
                ?>
                <tr class="evidence-section">
                    <td colspan="6"><?= e((string) ($sectionRow['title'] ?? '')) ?></td>
                </tr>
                <?php foreach ($sectionRows as $sectionRowItem): ?>
                    <tr class="evidence-item">
                        <td colspan="6"><?= e((string) $sectionRowItem['label']) ?></td>
                    </tr>
                    <?php foreach ((array) $sectionRowItem['rows'] as $row): ?>
                        <tr>
                            <td class="evidence-code"><?= e((string) ($row['code'] ?? '')) ?></td>
                            <td><?= e($evidenceDate((string) ($row['invoice_date'] ?? ''))) ?></td>
                            <td><?= e((string) ($row['invoice_number'] ?? '') !== '' ? (string) $row['invoice_number'] : '—') ?></td>
                            <td><?= e($evidenceDate((string) ($row['movement_date'] ?? ''))) ?></td>
                            <td><?= e((string) ($row['counterparty'] ?? '') !== '' ? (string) $row['counterparty'] : '—') ?></td>
                            <td class="num"><?= e($currency->format((float) ($row['amount'] ?? 0))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php
    $withholdingRows = is_array($withholding['rows'] ?? null) ? $withholding['rows'] : [];
    ?>
    <?php if ($withholdingRows !== [] && $pdf('withholding')): ?>
        <h2><?= e(__('treasury.withholding_f24_title')) ?></h2>
        <p class="doc-meta">
            <?= e(__('treasury.withholding_f24_tax')) ?>: <?= e($currency->format((float) ($withholding['tax_total'] ?? 0))) ?>
            · <?= e(__('treasury.withholding_f24_paid')) ?>: <?= e($currency->format((float) ($withholding['f24_paid_total'] ?? 0))) ?>
            · <?= e(__('treasury.withholding_f24_outstanding')) ?>: <?= e($currency->format((float) ($withholding['outstanding_total'] ?? 0))) ?>
        </p>
        <table>
            <thead>
            <tr>
                <th><?= e(__('treasury.date')) ?></th>
                <th><?= e(__('treasury.description')) ?></th>
                <th class="num"><?= e(__('treasury.withholding_gross')) ?></th>
                <th class="num"><?= e(__('treasury.withholding_tax')) ?></th>
                <th class="num"><?= e(__('treasury.withholding_net')) ?></th>
                <th><?= e(__('treasury.withholding_f24_due_header')) ?></th>
                <th><?= e(__('treasury.withholding_f24_linked_header')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($withholdingRows as $whRow): ?>
                <?php
                $whLinked = is_array($whRow['f24'] ?? null) ? $whRow['f24'] : null;
                $whDueDate = (string) ($whRow['due_date'] ?? '');
                ?>
                <tr>
                    <td><?= e($evidenceDate((string) ($whRow['movement_date'] ?? ''))) ?></td>
                    <td><?= e((string) ($whRow['description'] ?? '')) ?></td>
                    <td class="num"><?= e($currency->format((float) ($whRow['gross'] ?? 0))) ?></td>
                    <td class="num"><?= e($currency->format((float) ($whRow['tax'] ?? 0))) ?></td>
                    <td class="num"><?= e($currency->format((float) ($whRow['net'] ?? 0))) ?></td>
                    <td><?= e($whDueDate !== '' ? $evidenceDate($whDueDate) : '—') ?></td>
                    <td>
                        <?php if ($whLinked !== null): ?>
                            <?= e($evidenceDate((string) ($whLinked['date'] ?? ''))) ?> · <?= e($currency->format((float) ($whLinked['amount'] ?? 0))) ?>
                        <?php else: ?>
                            <?= e(__('treasury.withholding_f24_outstanding')) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($pdf('signatures')): ?>
    <div class="sign">
        <div>
            <?= e(__('budget.sign_place')) ?><?= trim((string) ($assocCity ?? '')) !== '' ? ': ' . e((string) $assocCity) : '' ?>
        </div>
        <div><?= e(__('budget.sign_role')) ?></div>
    </div>
    <?php endif; ?>

    <?php if ($pdf('note')): ?>
    <p class="doc-note"><?= e(__('budget.rendiconto_note')) ?></p>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/print.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/print.js')) ?: time())) ?>"></script>
</body>
</html>

