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
 * @var array<string,mixed> $values
 * @var list<array{key:string,label:string,builtin?:bool}> $categories
 * @var list<array{label:string,keys:list<string>}>|null $category_groups
 * @var list<array{key:string,label:string}>|null $accounts
 * @var list<array{label:string,keys:list<string>}>|null $payment_method_groups
 * @var list<array{key:string,label:string,active:bool,balance:float}>|null $account_balances
 * @var list<array> $members
 * @var list<string> $beneficiaries
 * @var list<array{label:string,options:list<array{value:string,label:string,direction:string,category:string}>}>|null $budget_items
 * @var array{auto_from_payments?:bool}|null $config
 * @var \Socly\Services\CurrencyService $currency
 */
$selectedCategory = (string) ($values['category'] ?? 'membership_fee');
$showNewCategory = $selectedCategory === '__new__';
$today = date('Y-m-d');
$selectedDirection = (string) ($values['direction'] ?? 'income');
$isTransfer = $selectedDirection === 'transfer';
$categoryGroups = $category_groups ?? [];
$methodGroups = $payment_method_groups ?? [];
$categoryMap = [];
foreach ($categories as $cat) {
    $categoryMap[(string) $cat['key']] = (string) $cat['label'];
}
$groupedCategoryKeys = [];
foreach ($categoryGroups as $group) {
    foreach ($group['keys'] as $key) {
        $groupedCategoryKeys[$key] = true;
    }
}
$customCategories = array_values(array_filter(
    $categories,
    static fn (array $cat): bool => empty($cat['builtin']) || !isset($groupedCategoryKeys[(string) $cat['key']])
));
$baseCurrency = $currency->code();
$displayAmount = (string) ($values['amount'] ?? '');
if (isset($values['amount_entered']) && $values['amount_entered'] !== '' && $values['amount_entered'] !== null) {
    $displayAmount = (string) $values['amount_entered'];
}
$memberInvolved = !empty($values['member_involved']) || trim((string) ($values['member_id'] ?? '')) !== '';
$selectedDocumentType = \Socly\Services\TreasuryService::normalizeDocumentType((string) ($values['document_type'] ?? ''));
$documentTypeOptions = [];
foreach (\Socly\Services\TreasuryService::DOCUMENT_TYPES as $documentTypeKey) {
    $documentTypeOptions[] = [
        'value' => (string) $documentTypeKey,
        'label' => (string) __('treasury.document_type_' . $documentTypeKey),
    ];
}
$hasAttachment = !empty($values['attachment_path']) && empty($values['detach_invoice_pdf']);
$attachmentName = $hasAttachment
    ? (trim((string) ($values['attachment_name'] ?? '')) ?: basename((string) $values['attachment_path']))
    : '';
$attachmentPreviewUrl = trim((string) ($values['attachment_preview_url'] ?? ''));
$attachmentIsImage = $hasAttachment
    && preg_match('/\.(?:jpe?g|png|webp)$/i', (string) ($values['attachment_path'] ?? '')) === 1;
$documentEditUrl = trim((string) ($values['document_edit_url'] ?? ''));
$fileReady = $hasAttachment;
// Filled by `initTreasuryPatternHints()` from the fingerprint of similar movements.
$patternSlot = static fn (string $field): string => '<span class="tmf-pattern-slot" data-tmf-pattern-field="'
    . e($field) . '"></span>';

// Ledger anomalies (duplicate / future date / missing Model D / missing excerpt…): same triangle
// mark as the cash-book list, pinned next to the field that needs attention.
$movementAnomalies = is_array($movement_anomalies ?? null) ? $movement_anomalies : [];
$anomalyByField = [];
foreach ($movementAnomalies as $anomalyItem) {
    if (!is_array($anomalyItem)) {
        continue;
    }
    $code = (string) ($anomalyItem['code'] ?? '');
    $message = trim((string) ($anomalyItem['message'] ?? ''));
    if ($message === '') {
        continue;
    }
    $targets = match ($code) {
        'future_date' => ['movement_date'],
        'no_runts' => ['runts_line'],
        'missing_excerpt' => ['statement_evidence'],
        'duplicate' => ['amount', 'movement_date', 'description', 'beneficiary'],
        'classification' => [], // already covered by the pattern warning buttons
        default => [],
    };
    foreach ($targets as $targetField) {
        $anomalyByField[$targetField][] = $message;
    }
}
$anomalyMark = static function (string $field) use ($anomalyByField): string {
    $messages = $anomalyByField[$field] ?? [];
    if ($messages === []) {
        return '';
    }
    $text = implode(' · ', array_values(array_unique($messages)));

    return '<span class="member-anomaly-mark is-static tmf-field-anomaly"'
        . ' tabindex="0" role="img"'
        . ' aria-label="' . e(__('treasury.anomaly_aria') . ': ' . $text) . '"'
        . ' title="' . e($text) . '">'
        . '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">'
        . '<path fill="currentColor" d="M12 3.2 22 20.5H2L12 3.2zm0 5.3c-.7 0-1.2.5-1.1 1.2l.4 5.1h1.4l.4-5.1c.1-.7-.4-1.2-1.1-1.2zm0 8.3a1.15 1.15 0 1 0 0 2.3 1.15 1.15 0 0 0 0-2.3z"/>'
        . '</svg>'
        . '<span class="member-anomaly-tooltip">' . e($text) . '</span>'
        . '</span>';
};

$treasuryCategoryGroups = [];
$treasuryCategoryFlat = [];
if ($categoryGroups !== []) {
    foreach ($categoryGroups as $group) {
        $opts = [];
        foreach ($group['keys'] as $key) {
            if ($key === 'other' || !isset($categoryMap[$key])) {
                continue;
            }
            $opts[] = ['value' => (string) $key, 'label' => $categoryMap[$key]];
        }
        if ($opts !== []) {
            $treasuryCategoryGroups[] = ['label' => (string) $group['label'], 'options' => $opts];
        }
    }
    if ($customCategories !== []) {
        $opts = [];
        foreach ($customCategories as $cat) {
            if (($cat['key'] ?? '') === 'other') {
                continue;
            }
            $opts[] = ['value' => (string) $cat['key'], 'label' => (string) $cat['label']];
        }
        if ($opts !== []) {
            $treasuryCategoryGroups[] = ['label' => (string) __('treasury.cat_group_custom'), 'options' => $opts];
        }
    }
    $otherOpts = [];
    if (isset($categoryMap['other'])) {
        $otherOpts[] = ['value' => 'other', 'label' => $categoryMap['other']];
    }
    $otherOpts[] = ['value' => '__new__', 'label' => (string) __('treasury.category_new')];
    $treasuryCategoryGroups[] = ['label' => (string) __('treasury.cat_group_other'), 'options' => $otherOpts];
} else {
    foreach ($categories as $cat) {
        $treasuryCategoryFlat[] = ['value' => (string) $cat['key'], 'label' => (string) $cat['label']];
    }
    $treasuryCategoryFlat[] = ['value' => '__new__', 'label' => (string) __('treasury.category_new')];
}

$selectedMethod = trim((string) ($values['payment_method'] ?? ''));
if ($selectedMethod !== '') {
    $selectedMethod = \Socly\Services\TreasuryService::normalizePaymentMethod($selectedMethod);
}
$selectedAccount = \Socly\Services\TreasuryService::normalizeAccount((string) ($values['account'] ?? ''));
$selectedTransferAccount = \Socly\Services\TreasuryService::normalizeAccount((string) ($values['transfer_account'] ?? ''));

// The balance of each account appears within the option label ("Bank: €1,234.56").
$accountBalanceLabels = [];
foreach (($account_balances ?? []) as $balanceRow) {
    $balanceKey = (string) ($balanceRow['key'] ?? '');
    if ($balanceKey !== '') {
        $accountBalanceLabels[$balanceKey] = (string) $currency->format((float) ($balanceRow['balance'] ?? 0));
    }
}
$accountLabelWithBalance = static function (string $label, string $accountKey) use ($accountBalanceLabels): string {
    $amount = $accountBalanceLabels[$accountKey] ?? '';
    return $amount !== ''
        ? (string) __('treasury.account_option_balance', ['label' => $label, 'amount' => $amount])
        : $label;
};

$accountOptions = [];
// Only active wallets are selectable; the ones already saved on this movement stay
// visible (and valid) even when they have been deactivated meanwhile.
foreach (($accounts ?? []) as $accountOption) {
    $accountKey = (string) ($accountOption['key'] ?? '');
    if ($accountKey === '') {
        continue;
    }
    $accountActive = !empty($accountOption['active']);
    if (!$accountActive && $accountKey !== $selectedAccount && $accountKey !== $selectedTransferAccount) {
        continue;
    }
    $plainLabel = (string) ($accountOption['label'] ?? $accountKey);
    if (!$accountActive) {
        $plainLabel .= ' (' . (string) __('treasury.account_inactive_suffix') . ')';
    }
    $accountOptions[] = [
        'value' => $accountKey,
        'label' => $accountLabelWithBalance($plainLabel, $accountKey),
        'attrs' => ['data-label' => $plainLabel],
    ];
}
if ($accountOptions === []) {
    foreach (\Socly\Services\TreasuryService::BUILTIN_ACCOUNTS as $accountKey) {
        $plainLabel = treasury_account_label($accountKey);
        $accountOptions[] = [
            'value' => $accountKey,
            'label' => $accountLabelWithBalance($plainLabel, $accountKey),
            'attrs' => ['data-label' => $plainLabel],
        ];
    }
}
$paymentMethodGroups = [];
$paymentMethodFlat = [];
if ($methodGroups !== []) {
    foreach ($methodGroups as $group) {
        $opts = [];
        foreach ($group['keys'] as $method) {
            $opts[] = ['value' => (string) $method, 'label' => (string) __('treasury.method_' . $method)];
        }
        $paymentMethodGroups[] = ['label' => (string) $group['label'], 'options' => $opts];
    }
} else {
    foreach (\Socly\Services\TreasuryService::METHODS as $method) {
        $paymentMethodFlat[] = ['value' => (string) $method, 'label' => (string) __('treasury.method_' . $method)];
    }
}

$treasuryMemberOptions = [];
foreach ($members as $member) {
    $label = trim(($member['last_name'] ?? '') . ' ' . ($member['first_name'] ?? ''));
    if (!empty($member['member_number'])) {
        $label .= ' (#' . (string) $member['member_number'] . ')';
    }
    $treasuryMemberOptions[] = [
        'value' => (string) (int) $member['id'],
        'label' => $label,
    ];
}
?>
<?= field('radio_cards', [
    'name' => 'direction',
    'label' => (string) __('treasury.direction_sign'),
    'value' => $selectedDirection,
    'required' => true,
    'wrapper_class' => 'treasury-direction-field tmf-direction',
    'cards_class' => 'treasury-direction-cards',
    'options' => [
        [
            'value' => 'income',
            'label' => (string) __('treasury.direction_sign_income'),
            'card_class' => 'is-income',
            'icon' => '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M12 3.5 5.5 11h4v9.5h5V11h4z"/></svg>',
        ],
        [
            'value' => 'expense',
            'label' => (string) __('treasury.direction_sign_expense'),
            'card_class' => 'is-expense',
            'icon' => '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M12 20.5 18.5 13h-4V3.5h-5V13h-4z"/></svg>',
        ],
        [
            'value' => 'transfer',
            'label' => (string) __('treasury.direction_sign_transfer'),
            'card_class' => 'is-transfer',
            'icon' => '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M3 6h12V3l5 4-5 4V8H3V6zM21 15H9v-3l-5 4 5 4v-3h12v-2z"/></svg>',
        ],
    ],
    'attrs' => ['data-treasury-direction' => true],
]) ?>
<?= field('hidden', [
    'name' => 'amount_currency',
    'value' => $baseCurrency,
]) ?>
<div class="tmf">
<section class="tmf-card tmf-card--economy">
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_economy')) ?></h2>
    </header>
    <div class="tmf-grid tmf-grid--2">
        <div class="treasury-amount-field">
            <?= field('text', [
                'name' => 'amount',
                'label' => (string) __('treasury.amount'),
                'label_extra' => $anomalyMark('amount'),
                'value' => $displayAmount,
                'required' => true,
                'placeholder' => '0,00',
                'attrs' => ['data-treasury-amount' => true, 'inputmode' => 'decimal'],
            ]) ?>
        </div>
        <?= field('date', [
            'name' => 'movement_date',
            'label' => (string) __('treasury.operation_date'),
            'label_extra' => $anomalyMark('movement_date'),
            'value' => (string) ($values['movement_date'] ?? $today),
            'required' => true,
        ]) ?>
    </div>
    <?php if ($selectedDirection === 'expense'): ?>
        <?php // Withholding on: what leaves the wallet (movement amount, grey) beside what counts in the budget (gross). ?>
        <div class="treasury-amount-preview" data-treasury-amount-preview hidden>
            <div class="treasury-amount-preview-side">
                <span class="treasury-amount-preview-label">
                    <?= e(__('treasury.amount_preview_movement')) ?>
                    <span class="treasury-amount-preview-note"><?= e(__('treasury.amount_preview_movement_note')) ?></span>
                </span>
                <span class="treasury-amount-preview-figure" data-treasury-preview-net>—</span>
            </div>
            <span class="treasury-amount-preview-arrow" aria-hidden="true">→</span>
            <div class="treasury-amount-preview-side is-budget">
                <span class="treasury-amount-preview-label">
                    <?= e(__('treasury.amount_preview_budget')) ?>
                    <span class="treasury-amount-preview-note"><?= e(__('treasury.amount_preview_budget_note')) ?></span>
                </span>
                <strong class="treasury-amount-preview-figure" data-treasury-preview-gross>—</strong>
            </div>
        </div>
    <?php endif; ?>
</section>
<section class="tmf-card">
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_accounts')) ?></h2>
    </header>
    <div class="tmf-grid tmf-grid--3">
    <div data-treasury-account-wrap>
        <?= field('select', [
            'name' => 'account',
            'label' => (string) ($isTransfer ? __('treasury.transfer_from') : __('treasury.account')),
            'value' => $selectedAccount,
            'required' => true,
            'include_empty' => true,
            'empty_label' => (string) __('treasury.account_select'),
            'options' => $accountOptions,
            'attrs' => [
                'data-treasury-account' => true,
                'data-label-default' => (string) __('treasury.account'),
                'data-label-transfer' => (string) __('treasury.transfer_from'),
            ],
        ]) ?>
    </div>
    <div data-treasury-method-wrap>
        <?= field('select', [
            'name' => 'payment_method',
            'label' => (string) __('treasury.payment_method_label'),
            'label_extra' => $patternSlot('payment_method') . $anomalyMark('payment_method'),
            'value' => $selectedMethod,
            'include_empty' => true,
            'empty_label' => (string) __('treasury.method_unspecified'),
            'groups' => $paymentMethodGroups !== [] ? $paymentMethodGroups : null,
            'options' => $paymentMethodGroups === [] ? $paymentMethodFlat : [],
            'attrs' => ['data-treasury-method' => true],
        ]) ?>
    </div>
    <div data-treasury-transfer-fields <?= $isTransfer ? '' : 'hidden' ?>>
        <?= field('select', [
            'name' => 'transfer_account',
            'label' => (string) __('treasury.transfer_to'),
            'value' => $selectedTransferAccount,
            'required' => $isTransfer,
            'include_empty' => true,
            'empty_label' => (string) __('treasury.account_select'),
            'options' => $accountOptions,
            'attrs' => ['data-treasury-transfer-account' => true],
        ]) ?>
        <p class="treasury-transfer-notice" data-treasury-transfer-notice hidden><?= e(__('treasury.transfer_same_account')) ?></p>
    </div>
    </div>
</section>
<?php
// The “Controparte” card sits right under the wallet/instrument card: who the money came from or went
// to is the natural next question after “where and how”, so it comes before the details.
?>
<section class="tmf-card">
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_party')) ?></h2>
    </header>
    <div class="treasury-soggetto-fields">
        <?= field('checkbox', [
            'name' => 'member_involved',
            'label' => (string) __('treasury.member_involved'),
            'hint' => (string) __('treasury.member_involved_hint'),
            'checked' => $memberInvolved,
            'label_class' => 'checkbox-row-lg',
            'attrs' => ['data-treasury-member-toggle' => true],
        ]) ?>
        <div data-treasury-beneficiary-wrap <?= $memberInvolved ? 'hidden' : '' ?>
             data-msg-suggest="<?= e(__('treasury.counterparty_suggest')) ?>"
             data-msg-yes="<?= e(__('treasury.counterparty_suggest_yes')) ?>"
             data-msg-no="<?= e(__('treasury.counterparty_suggest_no')) ?>">
            <?= field('text', [
                'name' => 'beneficiary',
                'label' => (string) __('treasury.counterparty'),
                'label_extra' => $anomalyMark('beneficiary'),
                'value' => (string) ($values['beneficiary'] ?? ''),
                'maxlength' => 190,
                'placeholder' => (string) __('treasury.supplier_placeholder'),
                'attrs' => [
                    'list' => 'treasury-beneficiaries',
                    'data-treasury-beneficiary-input' => true,
                ],
            ]) ?>
            <datalist id="treasury-beneficiaries">
                <?php
                // Same candidate sources as the bank-statement review: counterparties already used
                // in the cash book + member names. Without this the typo suggestion is inert on an
                // installation whose movements have no free-text counterparty yet.
                $beneficiaryOptions = [];
                foreach ((array) $beneficiaries as $beneficiaryName) {
                    $beneficiaryName = trim((string) $beneficiaryName);
                    if ($beneficiaryName !== '') {
                        $beneficiaryOptions[mb_strtolower($beneficiaryName)] = $beneficiaryName;
                    }
                }
                foreach ((array) ($members ?? []) as $memberRow) {
                    $memberName = trim((string) ($memberRow['last_name'] ?? '') . ' ' . (string) ($memberRow['first_name'] ?? ''));
                    if ($memberName !== '') {
                        $beneficiaryOptions[mb_strtolower($memberName)] ??= $memberName;
                    }
                }
                ?>
                <?php foreach ($beneficiaryOptions as $beneficiary): ?>
                    <option value="<?= e((string) $beneficiary) ?>">
                <?php endforeach; ?>
            </datalist>
            <div class="treasury-counterparty-suggest" data-treasury-beneficiary-suggest hidden role="status" aria-live="polite">
                <p data-treasury-beneficiary-suggest-text></p>
                <div class="treasury-counterparty-suggest-actions">
                    <button class="btn btn-sm" type="button" data-treasury-beneficiary-accept></button>
                    <button class="btn btn-sm btn-ghost" type="button" data-treasury-beneficiary-keep></button>
                </div>
            </div>
        </div>
        <div data-treasury-member-fields <?= $memberInvolved ? '' : 'hidden' ?>>
            <?= field('select', [
                'name' => 'member_id',
                'label' => (string) __('treasury.member'),
                'value' => (string) ($values['member_id'] ?? ''),
                'empty_label' => (string) __('treasury.member_select'),
                'options' => $treasuryMemberOptions,
                'attrs' => ['data-treasury-member-select' => true],
            ]) ?>
        </div>
    </div>
</section>
<?php
// "Documento" box: the paper behind the movement (invoice, receipt, contract, ...) always lives in
// one block, on incoming and outgoing entries alike, with its type, number and date. The invoice
// flag and the payment terms only make sense on an expense; the attachment also works on transfers.
$invoiceActive = $selectedDirection === 'expense' && !empty($values['invoice_payment']);
// “Does this movement have a document?”: the box stays on only when the document has a real
// identity — a document number or a selected document type. A date, a title or an attachment
// alone no longer count: without number and type the toggle stays off.
$hasDocument = trim((string) ($values['invoice_number'] ?? '')) !== ''
    || $selectedDocumentType !== '';
if (array_key_exists('has_document', $values)) {
    // A retry after a validation error keeps the operator's choice (also when it was “off”).
    $hasDocument = !empty($values['has_document']);
}
?>

<section class="tmf-card" data-treasury-docs-row <?= $isTransfer ? 'hidden' : '' ?>>
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_details')) ?></h2>
    </header>
    <div class="tmf-grid tmf-grid--2 tmf-grid--top">
    <div data-treasury-category-wrap <?= $isTransfer ? 'hidden' : '' ?>>
        <?php
        // “Gestione prestiti” reads the fixed categories of “Rapporti finanziari con i soci”: there is
        // no flag to switch on — choosing one of those categories is what puts a movement in the
        // register, and the direction has to match the category.
        ?>
        <?= field('select', [
            'name' => 'category',
            'label' => (string) __('treasury.category'),
            'label_extra' => $patternSlot('category') . $anomalyMark('category'),
            'value' => $selectedCategory,
            'include_empty' => false,
            'groups' => $treasuryCategoryGroups !== [] ? $treasuryCategoryGroups : null,
            'options' => $treasuryCategoryGroups === [] ? $treasuryCategoryFlat : [],
            'attrs' => ['data-treasury-category' => true],
        ]) ?>
        <div class="doc-new-category" data-treasury-new-category <?= $showNewCategory ? '' : 'hidden' ?>>
            <?= field('text', [
                'name' => 'new_category',
                'label' => (string) __('treasury.category_new_label'),
                'value' => (string) ($values['new_category'] ?? ''),
                'maxlength' => 80,
                'placeholder' => (string) __('treasury.category_new_placeholder'),
                'required' => $showNewCategory,
                'attrs' => ['data-treasury-new-category-input' => true],
            ]) ?>
        </div>
        <?php
        // Model D entry (RUNTS): the exit and entry entries all remain available, the service realigns the
        // choice to the direction of movement.
        $runtsGroups = [];
        foreach (['expense' => 'runts.expenses', 'income' => 'runts.incomes'] as $runtsDirection => $runtsHeading) {
            foreach (\Socly\Services\RuntsReportService::selectGroups($runtsDirection) as $runtsGroup) {
                $runtsGroups[] = [
                    'label' => (string) __($runtsHeading) . ' · ' . (string) ($runtsGroup['label'] ?? ''),
                    'options' => $runtsGroup['options'] ?? [],
                ];
            }
        }
        ?>
        <?php
        // Magic-wand button at the end of the label row: it opens the mini-wizard that finds the
        // Model D line with at most two questions and writes the answer straight into the select.
        $runtsWizardOpenLabel = (string) __('runts.wizard_open');
        $runtsWizardButton = '<button type="button" class="btn-icon runts-help-btn" data-runts-wizard-open'
            . ' aria-label="' . e($runtsWizardOpenLabel) . '" title="' . e($runtsWizardOpenLabel) . '">'
            . '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"'
            . ' fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
            . '<path d="M3.5 20.5 14 10" stroke-width="2.4"/>'
            . '<path d="M18.5 3v3.5M16.75 4.75h3.5"/>'
            . '<path d="M21 10.5v2.5M19.75 11.75h2.5"/>'
            . '<path d="M9 3.5v2.5M7.75 4.75h2.5"/>'
            . '</svg></button>';
        ?>
        <?= field('select', [
            'name' => 'runts_line',
            'label' => (string) __('runts.line_label'),
            'label_extra' => $runtsWizardButton . $patternSlot('runts_line') . $anomalyMark('runts_line'),
            'wrapper_class' => 'runts-line-field',
            'value' => (string) ($values['runts_line'] ?? ''),
            'include_empty' => true,
            'empty_label' => (string) __('runts.line_auto'),
            'groups' => $runtsGroups,
            'hint' => (string) __('runts.line_hint'),
            'attrs' => ['data-treasury-runts' => true],
        ]) ?>
        <?= view_partial('treasury/_runts_wizard', ['direction' => $selectedDirection]) ?>
        <?php
        // Cost centre / project: a flat list whose label always starts with the budget section and
        // then the line, so the chosen value keeps its context even when the field is collapsed
        // (“2027 · Spese di gestione e funzionamento · Affitto della Sede”). Sections stay contiguous,
        // and each option keeps the category/direction used by the automatic imputation.
        $buildBudgetItemOptions = static function ($groups): array {
            $items = [];
            foreach ((array) $groups as $budgetGroup) {
                $budgetSection = trim((string) ($budgetGroup['label'] ?? ''));
                foreach (($budgetGroup['options'] ?? []) as $budgetOption) {
                    $budgetItemLabel = trim((string) ($budgetOption['label'] ?? ''));
                    $budgetLabel = $budgetSection !== '' && $budgetItemLabel !== ''
                        ? $budgetSection . ' · ' . $budgetItemLabel
                        : ($budgetItemLabel !== '' ? $budgetItemLabel : $budgetSection);
                    if ($budgetLabel === '') {
                        continue;
                    }
                    $items[] = [
                        'value' => (string) ($budgetOption['value'] ?? ''),
                        'label' => $budgetLabel,
                        'attrs' => [
                            'data-category' => (string) ($budgetOption['category'] ?? ''),
                            'data-direction' => (string) ($budgetOption['direction'] ?? ''),
                            'data-section' => $budgetSection,
                            'data-year' => (string) ($budgetOption['year'] ?? ''),
                        ],
                    ];
                }
            }
            return $items;
        };
        $budgetItemOptions = $buildBudgetItemOptions($budget_items ?? []);
        // Previous year’s preventivo: the “Riferito all’anno precedente” checkbox swaps the select.
        $budgetPrevItemOptions = $buildBudgetItemOptions($budget_items_prev ?? []);
        $budgetMovementYear = (int) substr((string) ($values['movement_date'] ?? date('Y-m-d')), 0, 4);
        $budgetPrevYear = $budgetMovementYear > 1 ? $budgetMovementYear - 1 : 0;
        // “Riferito all’anno precedente” also survives with no line: last year may have no preventivo
        // at all (the checkbox still flags the movement), or the line has not been chosen yet.
        $budgetPrevYearSelected = !empty($values['budget_prev_year'])
            && ($budgetPrevItemOptions === []
                || trim((string) ($values['budget_item_id'] ?? '')) === ''
                || in_array((string) ($values['budget_item_id'] ?? ''), array_column($budgetPrevItemOptions, 'value'), true));
        ?>
        <?php if ($budgetItemOptions !== [] || $budgetPrevItemOptions !== []): ?>
            <?php $budgetPrevAvailable = $budgetPrevItemOptions !== []; ?>
            <div class="budget-impute-field" data-treasury-budget-field>
                <div class="budget-prev-year-flag">
                    <?= field('hidden', ['name' => 'budget_prev_year', 'value' => '0']) ?>
                    <?= field('checkbox', [
                        'name' => 'budget_prev_year',
                        'label' => (string) __('treasury.budget_item_prev_year'),
                        'hint' => $budgetPrevAvailable
                            ? (string) __('treasury.budget_item_prev_year_hint', ['year' => (string) $budgetPrevYear])
                            : (string) __('treasury.budget_item_prev_year_none', ['year' => (string) $budgetPrevYear]),
                        'value' => $budgetPrevYearSelected ? '1' : '',
                        'check_value' => '1',
                        'label_class' => 'checkbox-row-lg',
                        'attrs' => ['data-treasury-budget-prev-toggle' => true],
                    ]) ?>
                </div>
                <div data-treasury-budget-current <?= $budgetPrevYearSelected ? 'hidden' : '' ?>>
                    <?= field('select', [
                        'name' => 'budget_item_id',
                        'id' => 'budget-item-current',
                        'label' => (string) __('treasury.budget_item'),
                        'label_extra' => $patternSlot('budget_item_id') . $anomalyMark('budget_item_id'),
                        'value' => $budgetPrevYearSelected ? '' : (string) ($values['budget_item_id'] ?? ''),
                        'empty_label' => (string) __('treasury.budget_item_none'),
                        'options' => $budgetItemOptions,
                        'hint' => (string) __('treasury.budget_item_hint'),
                        'disabled' => $budgetPrevYearSelected,
                        'attrs' => ['data-treasury-budget-item' => true],
                    ]) ?>
                </div>
                <?php if ($budgetPrevItemOptions !== []): ?>
                    <div data-treasury-budget-prev-wrap <?= $budgetPrevYearSelected ? '' : 'hidden' ?>>
                        <?= field('select', [
                            'name' => 'budget_item_id',
                            'id' => 'budget-item-prev',
                            'label' => (string) __('treasury.budget_item_prev_label', ['year' => (string) $budgetPrevYear]),
                            'value' => $budgetPrevYearSelected ? (string) ($values['budget_item_id'] ?? '') : '',
                            'empty_label' => (string) __('treasury.budget_item_none'),
                            'options' => $budgetPrevItemOptions,
                            'hint' => (string) __('treasury.budget_item_prev_label_hint', ['year' => (string) $budgetPrevYear]),
                            'disabled' => !$budgetPrevYearSelected,
                            'attrs' => ['data-treasury-budget-item-prev' => true],
                        ]) ?>
                    </div>
                <?php endif; ?>
                <?php // “Nessun progetto” and “nothing chosen” both post an empty value: the marker tells the server that the empty select is a deliberate choice (the JS sets it on change). ?>
                <?php // Survives a validation-error retry: the select keeps showing “Nessun progetto”. ?>
                <?= field('hidden', [
                    'name' => 'budget_item_explicit',
                    'value' => trim((string) ($values['budget_item_explicit'] ?? '')) === '1' ? '1' : '0',
                    'attrs' => ['data-treasury-budget-explicit' => true],
                ]) ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="tmf-details-side">
        <?= field('textarea', [
            'name' => 'description',
            'label' => (string) __('treasury.description'),
            'label_extra' => $anomalyMark('description'),
            'value' => (string) ($values['description'] ?? ''),
            'maxlength' => 500,
            'rows' => 4,
        ]) ?>
        <?= field('textarea', [
            'name' => 'notes',
            'label' => (string) __('treasury.notes'),
            'hint' => (string) __('treasury.notes_hint'),
            'placeholder' => (string) __('treasury.notes_placeholder'),
            'value' => (string) ($values['notes'] ?? ''),
            'maxlength' => 2000,
            'rows' => 4,
        ]) ?>
    </div>
    </div>
</section>
<?php
// Withholding tax (ritenuta d’acconto): outgoing movements only. The checkbox opens the block with
// the rate, whether the typed figure is the net or the gross, and the maths (net + tax = gross):
// the net is what leaves the wallet, the gross is the cost that counts in the budget.
$hasWithholding = $selectedDirection === 'expense' && !empty($values['has_withholding']);
$withholdingBase = (string) ($values['withholding_base'] ?? '') === 'gross' ? 'gross' : 'net';
$withholdingRate = trim((string) ($values['withholding_rate'] ?? ''));
if ($withholdingRate === '') {
    // Never a blank rate: an old movement without one, or the box ticked on a movement that had
    // none, shows the usual 20% straight away (what gets typed is still what gets saved).
    $withholdingRate = '20';
}
// Kind of withholding (professional 20%, IRPEF, INPS/INAIL, prizes, other): the slug list lives in
// the service, the labels in the translations. The two kinds with a fixed usual rate carry it on
// the option (`data-rate`), so the form JS can propose it when the operator switches kind.
$withholdingKind = \Socly\Services\TreasuryService::withholdingKind((string) ($values['withholding_kind'] ?? ''));
$withholdingKindOptions = [];
foreach (\Socly\Services\TreasuryService::WITHHOLDING_KINDS as $withholdingKindSlug) {
    $withholdingKindOption = [
        'value' => $withholdingKindSlug,
        'label' => (string) __('treasury.withholding_kind_' . $withholdingKindSlug),
    ];
    if ($withholdingKindSlug === 'professionista') {
        $withholdingKindOption['attrs'] = ['data-rate' => '20'];
    } elseif ($withholdingKindSlug === 'contributi') {
        $withholdingKindOption['attrs'] = ['data-rate' => '4'];
    }
    $withholdingKindOptions[] = $withholdingKindOption;
}
?>
<section class="tmf-card" data-treasury-withholding-card data-treasury-expense-fields
    data-msg-withholding-formula="<?= e(__('treasury.withholding_formula', ['net' => ':net', 'tax' => ':tax', 'gross' => ':gross'])) ?>"
    data-msg-withholding-tax-label="<?= e(__('treasury.withholding_tax_rate', ['rate' => ':rate'])) ?>"
    <?= $selectedDirection === 'expense' ? '' : 'hidden' ?>>
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_withholding')) ?></h2>
    </header>
    <div class="treasury-document-flag">
        <?= field('hidden', ['name' => 'has_withholding', 'value' => '0']) ?>
        <?= field('checkbox', [
            'name' => 'has_withholding',
            'label' => (string) __('treasury.has_withholding'),
            'hint' => (string) __('treasury.has_withholding_hint'),
            'value' => $hasWithholding ? '1' : '',
            'check_value' => '1',
            'label_class' => 'checkbox-row-lg',
            'attrs' => ['data-treasury-withholding-toggle' => true],
        ]) ?>
    </div>
    <div class="treasury-invoice-block" data-treasury-withholding-fields <?= $hasWithholding ? '' : 'hidden' ?>>
        <?= field('select', [
            'name' => 'withholding_kind',
            'id' => 'withholding-kind',
            'label' => (string) __('treasury.withholding_kind_label'),
            'value' => $withholdingKind,
            'hint' => (string) __('treasury.withholding_kind_hint'),
            'include_empty' => false,
            'options' => $withholdingKindOptions,
            'attrs' => ['data-treasury-withholding-kind' => true],
        ]) ?>
        <div class="tmf-grid tmf-grid--2 tmf-grid--top">
            <?= field('radio_cards', [
                'name' => 'withholding_base',
                'label' => (string) __('treasury.withholding_base'),
                'value' => $withholdingBase,
                'cards_class' => 'treasury-withholding-base-cards',
                'options' => [
                    [
                        'value' => 'net',
                        'label' => (string) __('treasury.withholding_base_net'),
                        'description' => (string) __('treasury.withholding_base_net_hint'),
                    ],
                    [
                        'value' => 'gross',
                        'label' => (string) __('treasury.withholding_base_gross'),
                        'description' => (string) __('treasury.withholding_base_gross_hint'),
                    ],
                ],
                'attrs' => ['data-treasury-withholding-base' => true],
            ]) ?>
            <?= field('text', [
                'name' => 'withholding_rate',
                'label' => (string) __('treasury.withholding_rate'),
                'value' => $withholdingRate,
                'hint' => (string) __('treasury.withholding_rate_hint'),
                'placeholder' => '20',
                'attrs' => ['data-treasury-withholding-rate' => true, 'inputmode' => 'decimal'],
            ]) ?>
        </div>
        <div class="treasury-withholding-summary" data-treasury-withholding-summary aria-live="polite">
            <div class="treasury-withholding-line">
                <span><?= e(__('treasury.withholding_net')) ?></span>
                <strong data-treasury-withholding-net>—</strong>
            </div>
            <div class="treasury-withholding-line">
                <span data-treasury-withholding-tax-label><?= e(__('treasury.withholding_tax')) ?></span>
                <strong data-treasury-withholding-tax>—</strong>
            </div>
            <div class="treasury-withholding-line">
                <span><?= e(__('treasury.withholding_gross')) ?></span>
                <strong data-treasury-withholding-gross>—</strong>
            </div>
            <p class="muted treasury-withholding-formula" data-treasury-withholding-formula></p>
        </div>
        <div class="treasury-withholding-budget" data-treasury-withholding-budget-block hidden>
            <span class="treasury-withholding-budget-label"><?= e(__('treasury.withholding_budget_label')) ?></span>
            <strong class="treasury-withholding-budget-amount" data-treasury-withholding-budget>—</strong>
            <span class="treasury-withholding-budget-note"><?= e(__('treasury.withholding_budget_note')) ?></span>
        </div>
    </div>
</section>
<section class="tmf-card">
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_invoice')) ?></h2>
    </header>
    <div class="treasury-document-flag">
        <?= field('hidden', ['name' => 'has_document', 'value' => '0']) ?>
        <?= field('checkbox', [
            'name' => 'has_document',
            'label' => (string) __('treasury.has_document'),
            'hint' => (string) __('treasury.has_document_hint'),
            'value' => $hasDocument ? '1' : '',
            'check_value' => '1',
            'label_class' => 'checkbox-row-lg',
            'attrs' => ['data-treasury-document-toggle' => true],
        ]) ?>
    </div>
    <div class="treasury-invoice-block" data-treasury-document-fields <?= $hasDocument ? '' : 'hidden' ?>>
        <div class="tmf-grid tmf-grid--2 tmf-grid--top" data-treasury-docs-row <?= $isTransfer ? 'hidden' : '' ?>>
            <?= field('select', [
                'name' => 'document_type',
                'label' => (string) __('treasury.document_type'),
                'value' => $selectedDocumentType,
                'include_empty' => true,
                'empty_label' => (string) __('treasury.document_type_none'),
                'options' => $documentTypeOptions,
                'hint' => (string) __('treasury.document_type_hint'),
                'attrs' => ['data-treasury-document-type' => true],
            ]) ?>
            <?= field('text', [
                'name' => 'invoice_number',
                'label' => (string) __('treasury.doc_number'),
                'value' => (string) ($values['invoice_number'] ?? ''),
                'maxlength' => 120,
                'placeholder' => (string) __('treasury.doc_number_placeholder'),
            ]) ?>
            <?= field('date', [
                'name' => 'invoice_date',
                'label' => (string) __('treasury.doc_date'),
                'value' => (string) ($values['invoice_date'] ?? ''),
            ]) ?>
            <div class="tmf-span-2" data-treasury-expense-fields <?= $selectedDirection === 'expense' ? '' : 'hidden' ?>>
                <?= field('checkbox', [
                    'name' => 'invoice_payment',
                    'label' => (string) __('treasury.invoice_payment'),
                    'hint' => (string) __('treasury.invoice_payment_hint'),
                    'checked' => !empty($values['invoice_payment']),
                    'label_class' => 'checkbox-row-lg',
                    'attrs' => ['data-treasury-invoice-toggle' => true],
                ]) ?>
            </div>
            <div class="treasury-invoice-fields tmf-span-2" data-treasury-invoice-fields <?= $invoiceActive ? '' : 'hidden' ?>>
                <?= field('text', [
                    'name' => 'invoice_title',
                    'label' => (string) __('treasury.invoice_title'),
                    'value' => (string) ($values['invoice_title'] ?? ''),
                    'maxlength' => 190,
                    'placeholder' => (string) __('treasury.invoice_title_placeholder'),
                ]) ?>
                <?= field('date', [
                    'name' => 'invoice_due_date',
                    'label' => (string) __('treasury.invoice_due_date'),
                    'value' => (string) ($values['invoice_due_date'] ?? ''),
                ]) ?>
            </div>
        </div>
        <div class="treasury-attach-fields">
        <p class="section-lede treasury-attach-lede"><?= e(__('treasury.attachment_lede')) ?></p>
            <div class="doc-file-field<?= $fileReady ? ' is-uploaded' : '' ?>" data-treasury-doc-field>
                <div class="doc-file-row">
                    <div class="doc-file-preview<?= $attachmentIsImage ? ' is-image' : '' ?>" data-treasury-doc-preview <?= ($fileReady && $attachmentPreviewUrl !== '') ? '' : 'hidden' ?>>
                        <?php if ($fileReady && $attachmentPreviewUrl !== ''): ?>
                            <button type="button" class="doc-file-thumb<?= $attachmentIsImage ? ' is-image' : ' is-pdf' ?>"
                                data-doc-preview-url="<?= e($attachmentPreviewUrl) ?>"
                                data-doc-preview-title="<?= e($attachmentName) ?>"
                                data-doc-preview-kind="<?= $attachmentIsImage ? 'image' : 'pdf' ?>"
                                title="<?= e(__('documents.file_preview_open')) ?>"
                                aria-label="<?= e(__('documents.file_preview_open')) ?>">
                                <?php if ($attachmentIsImage): ?>
                                    <img src="<?= e($attachmentPreviewUrl) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <span class="doc-file-thumb-badge" aria-hidden="true">PDF</span>
                                <?php endif; ?>
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="doc-file-meta">
                        <strong class="doc-file-name" data-treasury-doc-name <?= $attachmentName === '' ? 'hidden' : '' ?>><?= e($attachmentName) ?></strong>
                        <span class="doc-file-status muted" data-treasury-doc-status>
                            <?= e($fileReady ? __('treasury.document_attached') : __('documents.upload_idle')) ?>
                        </span>
                        <?= view_partial('partials/doc_references', [
                            'references' => is_array($attachment_references ?? null) ? $attachment_references : [],
                            'references_title' => (string) __('documents.references_also'),
                        ]) ?>
                        <?php if ($documentEditUrl !== ''): ?>
                            <a class="doc-file-archive-link" href="<?= e($documentEditUrl) ?>"><?= e(__('treasury.document_in_archive')) ?></a>
                        <?php endif; ?>
                        <span class="doc-file-hint muted"><?= e(__('documents.upload_hint', ['max' => upload_max_mb()])) ?></span>
                    </div>
                    <div class="doc-file-side">
                        <?= field('file', [
                            'label' => '',
                            'name' => 'invoice_pdf',
                            'button_label' => $fileReady ? (string) __('treasury.document_change') : (string) __('treasury.document_choose'),
                            'accept' => 'application/pdf,image/jpeg,image/png,image/webp',
                            'as_button' => true,
                            'button_class' => 'btn btn-ghost btn-sm file-btn sf-field__file-btn',
                            'attrs' => ['data-treasury-doc-input' => true],
                            'pick_label_attrs' => ['data-treasury-doc-pick-label' => true],
                        ]) ?>
                        <?php if ($fileReady || !empty($values['attachment_path'])): ?>
                            <button type="button" class="btn btn-ghost btn-sm" data-treasury-doc-detach><?= e(__('treasury.document_detach')) ?></button>
                            <?= field('hidden', [
                                'name' => 'detach_invoice_pdf',
                                'value' => '',
                                'attrs' => ['data-treasury-doc-detach-input' => true],
                            ]) ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php
            $repositoryPickerOptions = [];
            foreach ((array) ($repository_documents ?? []) as $repositoryDoc) {
                $repositoryDocId = (int) ($repositoryDoc['id'] ?? 0);
                if ($repositoryDocId < 1) {
                    continue;
                }
                $repositoryLabel = (string) ($repositoryDoc['title'] ?? '');
                if ((int) ($repositoryDoc['reference_year'] ?? 0) > 0) {
                    $repositoryLabel .= ' · ' . (int) $repositoryDoc['reference_year'];
                }
                if ((string) ($repositoryDoc['uploaded_by_name'] ?? '') !== '') {
                    $repositoryLabel .= ' · ' . (string) $repositoryDoc['uploaded_by_name'];
                }
                $repositoryPickerOptions[(string) $repositoryDocId] = $repositoryLabel;
            }
            ?>
            <?php if ($repositoryPickerOptions !== []): ?>
                <?= field('select', [
                    'name' => 'attachment_document_id',
                    'label' => (string) __('documents.reuse_existing'),
                    'value' => (string) ($values['attachment_document_id'] ?? ''),
                    'hint' => (string) __('documents.reuse_existing_hint'),
                    'empty_label' => (string) __('documents.reuse_existing_none'),
                    'options' => $repositoryPickerOptions,
                ]) ?>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php
$statementCrops = is_array($statement_crops ?? null) ? $statement_crops : [];
// Product photos linked to this movement by an add-on (Amazon orders): read-only list, rendered
// only when there is at least one picture.
$productImages = is_array($product_images ?? null) ? $product_images : [];
$showProductImages = !empty($isEdit) && $productImages !== [];
$showStatementEvidence = !empty($isEdit) && ($statementCrops !== [] || isset($anomalyByField['statement_evidence']));
$showEvidenceRow = $showStatementEvidence || $showProductImages;
?>
<?php if ($showEvidenceRow): ?>
<?php // Statement excerpt and product photos sit side by side: one row, less vertical space. ?>
<div class="treasury-evidence-grid">
<?php endif; ?>
<?php if ($showStatementEvidence): ?>
<section class="tmf-card treasury-statement-evidence">
    <header class="tmf-card-head">
        <h2 class="tmf-card-title">
            <?= e(__('treasury.statement_evidence_title')) ?>
            <?= $anomalyMark('statement_evidence') ?>
        </h2>
    </header>
    <p class="section-lede"><?= e(__('treasury.statement_evidence_hint')) ?></p>
    <?php if ($statementCrops !== []): ?>
    <div class="treasury-statement-crops">
        <?php foreach ($statementCrops as $statementCrop): ?>
            <?php $statementCropId = (int) ($statementCrop['id'] ?? 0); ?>
            <?php if ($statementCropId < 1) { continue; } ?>
            <?php $cropSrc = url('/treasury/excerpt/' . $statementCropId); ?>
            <button type="button" class="treasury-statement-crop" data-treasury-crop-open
                data-src="<?= e($cropSrc) ?>"
                title="<?= e(__('treasury.statement_evidence_preview')) ?>"
                aria-label="<?= e(__('treasury.statement_evidence_preview')) ?>">
                <img src="<?= e($cropSrc) ?>" alt="<?= e(__('treasury.statement_evidence_alt')) ?>" loading="lazy">
            </button>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php
    // Missing excerpt on a movement imported from a bank statement: offer to cut it now, scoped to
    // the statement(s) that can contain this row. Hidden when the optional add-on is not active.
    $excerptRepair = is_array($statement_excerpt_repair ?? null) ? $statement_excerpt_repair : [];
    $canRepairExcerpt = $statementCrops === []
        && !empty($isEdit)
        && (int) ($movementId ?? 0) > 0
        && isset($anomalyByField['statement_evidence'])
        && !empty($excerptRepair['available'])
        && can('documents.manage');
    ?>
    <?php if ($canRepairExcerpt): ?>
        <div class="treasury-statement-repair">
            <p class="muted"><?= e(__('documents.repair_excerpt_movement_hint')) ?></p>
            <button
                type="button"
                class="btn btn-sm"
                data-repair-excerpts
                data-no-busy
                data-repair-start="<?= e(url('/documents/repair-excerpts?movement_id=' . (int) $movementId)) ?>"
                data-repair-tick="<?= e(url('/documents/repair-excerpts/tick')) ?>"
                data-repair-missing="1"
                data-repair-addon="1"
                data-repair-title="<?= e(__('documents.repair_excerpts_title')) ?>"
                data-repair-starting="<?= e(__('documents.repair_excerpts_starting')) ?>"
                data-repair-working="<?= e(__('documents.repair_excerpts_working')) ?>"
                data-repair-eta="<?= e(__('documents.repair_excerpts_eta')) ?>"
                data-repair-done="<?= e(__('documents.repair_excerpts_done')) ?>"
                data-repair-failed="<?= e(__('documents.repair_excerpts_failed')) ?>"
                data-repair-synced="<?= e(__('documents.repair_excerpts_synced')) ?>"
                data-repair-unavailable="<?= e(__('documents.repair_excerpts_unavailable')) ?>"
                data-repair-retry="<?= e(__('documents.repair_excerpts_retry')) ?>"
            ><?= e(__('documents.repair_excerpt_movement')) ?></button>
        </div>
    <?php endif; ?>
    <?php if (can('documents.view')): ?>
        <p class="muted">
            <a href="<?= e(url('/documents?section=bank_statement_import')) ?>" target="_blank" rel="noopener"><?= e(__('treasury.statement_evidence_open')) ?></a>
        </p>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php if ($showProductImages): ?>
<section class="tmf-card treasury-product-images" data-treasury-product-images>
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.product_images_title')) ?></h2>
    </header>
    <p class="section-lede"><?= e(__('treasury.product_images_hint')) ?></p>
    <ul class="treasury-product-list">
        <?php // Newest document first from the query: the photos follow the item order of the order. ?>
        <?php foreach (array_reverse($productImages) as $productImage): ?>
            <?php $productImageId = (int) ($productImage['id'] ?? 0); ?>
            <?php if ($productImageId < 1) { continue; } ?>
            <?php $productImageSrc = url('/treasury/excerpt/' . $productImageId); ?>
            <?php
            // Archived title is “Amazon · <item title>”: the item title alone reads better here.
            $productImageTitle = trim((string) ($productImage['title'] ?? ''));
            $productImageLabel = trim((string) preg_replace('/^\s*Amazon\s*·\s*/u', '', $productImageTitle));
            if ($productImageLabel === '') {
                $productImageLabel = (string) __('treasury.product_images_alt');
            }
            $productImageAsin = strtoupper(trim((string) preg_replace('/^asin:/i', '', (string) ($productImage['source_ref'] ?? ''))));
            if (preg_match('/^[A-Z0-9]{10}$/', $productImageAsin) !== 1) {
                $productImageAsin = '';
            }
            $productImageAdded = substr(trim((string) ($productImage['created_at'] ?? '')), 0, 10);
            $productImageAdded = $productImageAdded !== '' ? (format_date($productImageAdded) ?: $productImageAdded) : '';
            ?>
            <li class="treasury-product-item">
                <div class="treasury-product-meta">
                    <strong class="treasury-product-title"><?= e($productImageLabel) ?></strong>
                    <?php if ($productImageAsin !== '' || $productImageAdded !== ''): ?>
                        <span class="treasury-product-detail muted">
                            <?php if ($productImageAsin !== ''): ?>
                                <?= e(__('treasury.product_images_asin', ['asin' => $productImageAsin])) ?>
                            <?php endif; ?>
                            <?php if ($productImageAsin !== '' && $productImageAdded !== ''): ?> · <?php endif; ?>
                            <?php if ($productImageAdded !== ''): ?>
                                <?= e(__('treasury.product_images_added', ['date' => $productImageAdded])) ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                </div>
                <button type="button" class="treasury-product-image" data-treasury-crop-open
                    data-src="<?= e($productImageSrc) ?>"
                    data-treasury-crop-title="<?= e($productImageLabel) ?>"
                    title="<?= e($productImageTitle !== '' ? $productImageTitle : __('treasury.product_images_preview')) ?>"
                    aria-label="<?= e(__('treasury.product_images_preview')) ?>">
                    <img src="<?= e($productImageSrc) ?>"
                        alt="<?= e($productImageLabel) ?>"
                        loading="lazy" decoding="async">
                </button>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php if ($showEvidenceRow): ?>
</div>
<?php endif; ?>
<?php if ($statementCrops !== [] || $showProductImages): ?>
<dialog class="treasury-crop-dialog" data-treasury-crop-dialog>
    <header class="treasury-crop-dialog-head">
        <strong><?= e(__('treasury.statement_evidence_title')) ?></strong>
        <div class="treasury-crop-dialog-tools">
            <button type="button" class="btn btn-sm btn-ghost" data-treasury-crop-zoom-out
                aria-label="<?= e(__('treasury.statement_crop_zoom_out')) ?>" title="<?= e(__('treasury.statement_crop_zoom_out')) ?>">−</button>
            <button type="button" class="btn btn-sm btn-ghost" data-treasury-crop-reset
                title="<?= e(__('treasury.statement_crop_reset')) ?>">100%</button>
            <button type="button" class="btn btn-sm btn-ghost" data-treasury-crop-zoom-in
                aria-label="<?= e(__('treasury.statement_crop_zoom_in')) ?>" title="<?= e(__('treasury.statement_crop_zoom_in')) ?>">+</button>
            <button type="button" class="btn btn-sm btn-ghost" data-treasury-crop-close><?= e(__('treasury.statement_crop_close')) ?></button>
        </div>
    </header>
    <div class="treasury-crop-dialog-body" data-treasury-crop-body>
        <img data-treasury-crop-image alt="<?= e(__('treasury.statement_evidence_alt')) ?>">
    </div>
</dialog>
<?php endif; ?>
<?php if (empty($isEdit)): ?>
<section class="tmf-card" data-treasury-recurring-card <?= $isTransfer ? 'hidden' : '' ?>>
    <header class="tmf-card-head">
        <h2 class="tmf-card-title"><?= e(__('treasury.form_section_recurring')) ?></h2>
    </header>
    <?= field('checkbox', [
        'name' => 'recurring',
        'label' => (string) __('treasury.recurring_enable'),
        'hint' => (string) __('treasury.recurring_hint'),
        'checked' => !empty($values['recurring']),
        'label_class' => 'checkbox-row-lg',
        'attrs' => ['data-treasury-recurring-toggle' => true],
    ]) ?>
    <div class="tmf-grid tmf-grid--3" data-treasury-recurring-fields <?= !empty($values['recurring']) ? '' : 'hidden' ?>>
        <?= field('select', [
            'name' => 'recurring_frequency',
            'label' => (string) __('treasury.recurring_frequency'),
            'value' => (string) ($values['recurring_frequency'] ?? 'monthly'),
            'options' => [
                'weekly' => (string) __('treasury.recurring_freq_weekly'),
                'monthly' => (string) __('treasury.recurring_freq_monthly'),
                'quarterly' => (string) __('treasury.recurring_freq_quarterly'),
                'semiannual' => (string) __('treasury.recurring_freq_semiannual'),
                'yearly' => (string) __('treasury.recurring_freq_yearly'),
            ],
        ]) ?>
        <?= field('text', [
            'name' => 'recurring_day',
            'label' => (string) __('treasury.recurring_day'),
            'value' => (string) ($values['recurring_day'] ?? '1'),
            'inputmode' => 'numeric',
            'attrs' => ['min' => '1', 'max' => '31', 'type' => 'number'],
            'hint' => (string) __('treasury.recurring_day_hint'),
        ]) ?>
        <?= field('date', [
            'name' => 'recurring_start',
            'label' => (string) __('treasury.recurring_start'),
            'value' => (string) ($values['recurring_start'] ?? ($values['movement_date'] ?? $today)),
        ]) ?>
        <?= field('date', [
            'name' => 'recurring_ends',
            'label' => (string) __('treasury.recurring_ends'),
            'value' => (string) ($values['recurring_ends'] ?? ''),
        ]) ?>
        <div class="tmf-span-2">
            <?= field('checkbox', [
                'name' => 'recurring_variable',
                'label' => (string) __('treasury.recurring_variable'),
                'hint' => (string) __('treasury.recurring_variable_hint'),
                'checked' => !empty($values['recurring_variable']),
                'label_class' => 'checkbox-row',
            ]) ?>
        </div>
    </div>
    <p class="setup-hint muted"><?= e(__('treasury.recurring_approval_hint')) ?></p>
</section>
<?php endif; ?>
<div class="tmf-similar" data-similar-panel hidden></div>
</div>
<?php if (!empty($config['auto_from_payments'])): ?>
    <p class="muted"><?= e(__('treasury.auto_hint')) ?></p>
<?php endif; ?>
