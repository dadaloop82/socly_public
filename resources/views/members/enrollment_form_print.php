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

/** @var array<string,mixed> $member */
/** @var array{name:string,fiscal_code:string,vat_number:string,address:string,email:string,phone:string,website?:string} $association */
/** @var list<array{label:string,value:string}> $fields */
/** @var string $type_label */
/** @var string $period_label */
/** @var string $privacy_text */
/** @var string $statute_text */
/** @var string $generated_at */
$memberName = trim(
    trim((string) ($member['fields']['first_name'] ?? '')) . ' ' . trim((string) ($member['fields']['last_name'] ?? ''))
);
// The statute and information can be very long: in the printed form a maximum of 10 lines are shown, then
// "read more on the website". The association website is used if configured, otherwise the installation
// address.
$siteUrl = trim((string) ($association['website'] ?? ''));
if ($siteUrl !== '' && !preg_match('#^https?://#i', $siteUrl)) {
    $siteUrl = 'https://' . ltrim($siteUrl, '/');
}
if ($siteUrl === '') {
    $siteUrl = trim((string) config('app.url', ''));
}
if ($siteUrl === '') {
    $siteUrl = rtrim((string) url('/'), '/');
}
$clipText = static function (string $text, int $maxLines = 10) use ($siteUrl): array {
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    if ($text === '') {
        return ['text' => '', 'truncated' => false];
    }
    $text = (string) (preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    $perLine = 92;
    $limit = $maxLines * $perLine;
    $lines = count(explode("\n", $text));
    if (mb_strlen($text) <= $limit && $lines <= $maxLines) {
        return ['text' => $text, 'truncated' => false];
    }
    $cut = mb_substr($text, 0, $limit);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > (int) ($limit * 0.6)) {
        $cut = mb_substr($cut, 0, $space);
    }
    return ['text' => rtrim($cut) . '…', 'truncated' => true];
};
$statuteBlock = $clipText((string) ($statute_text ?? ''));
$privacyBlock = $clipText((string) ($privacy_text ?? ''));
// Language + sections builder: the form is generated only after the operator confirms it.
if (\Socly\Support\PdfBuilder::gate('members_enrollment')) {
    return;
}
$pdf = static fn (string $section): bool => \Socly\Support\PdfBuilder::enabled('members_enrollment', $section);
?>
<!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(__('members.enrollment_print_form_title')) ?> — <?= e($association['name'] ?: 'SOCLY') ?></title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            font: 14px/1.5 "Segoe UI", system-ui, sans-serif;
            color: #111;
            background: #fff;
        }
        .sheet {
            max-width: 780px;
            margin: 0 auto;
        }
        .toolbar {
            display: flex;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }
        .toolbar button {
            border: 1px solid #ccc;
            background: #f7f7f7;
            border-radius: 8px;
            padding: 0.45rem 0.85rem;
            cursor: pointer;
            font: inherit;
        }
        header {
            border-bottom: 2px solid #111;
            padding-bottom: 0.75rem;
            margin-bottom: 1.25rem;
        }
        header h1 {
            margin: 0 0 0.35rem;
            font-size: 1.15rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        header p { margin: 0.15rem 0; color: #444; }
        h2 {
            margin: 1.5rem 0 0.65rem;
            font-size: 1rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 0.5rem 0 1rem;
        }
        th, td {
            border: 1px solid #bbb;
            padding: 0.45rem 0.55rem;
            vertical-align: top;
            text-align: left;
        }
        th { width: 34%; background: #f5f5f5; font-weight: 600; }
        .declaration {
            border: 1px solid #bbb;
            padding: 0.85rem;
            margin: 0.75rem 0;
            background: #fafafa;
        }
        .signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-top: 2rem;
        }
        .sign-box {
            min-height: 5.5rem;
            border-top: 1px solid #111;
            padding-top: 0.35rem;
            margin-top: 3rem;
        }
        .sign-label { font-size: 0.85rem; color: #444; }
        .declaration-more {
            margin: 0.5rem 0 0;
            font-size: 0.85rem;
            font-weight: 600;
            color: #444;
            word-break: break-word;
        }
        .meta { color: #666; font-size: 0.85rem; margin-top: 1.5rem; }
        /* Phones: readable paddings and stacked signature boxes (screen only). */
        @media screen and (max-width: 640px) {
            body { padding: 12px 10px 20px; }
            .toolbar { flex-wrap: wrap; gap: 0.5rem; }
            th { width: 40%; }
            th, td { padding: 0.35rem 0.4rem; font-size: 13px; }
            .signatures { grid-template-columns: 1fr; gap: 1rem; }
            .sign-box { margin-top: 1.5rem; }
        }
        @media print {
            .toolbar { display: none; }
            body { padding: 0; }
        }
    </style>
</head>
<body>
<div class="sheet">
    <div class="toolbar">
        <button type="button" data-print><?= e(__('members.enrollment_print_form')) ?></button>
        <button type="button" data-close-window><?= e(__('common.cancel')) ?></button>
    </div>

    <header>
        <h1><?= e($association['name'] ?: '—') ?></h1>
        <?php if ($association['address'] !== ''): ?><p><?= e($association['address']) ?></p><?php endif; ?>
        <?php if ($association['fiscal_code'] !== ''): ?><p><?= e(__('members.enrollment_form_fiscal')) ?>: <?= e($association['fiscal_code']) ?></p><?php endif; ?>
        <?php if ($association['vat_number'] !== ''): ?><p><?= e(__('members.enrollment_form_vat')) ?>: <?= e($association['vat_number']) ?></p><?php endif; ?>
        <?php if ($association['email'] !== '' || $association['phone'] !== ''): ?>
            <p><?= e(trim($association['email'] . ($association['phone'] !== '' ? ' · ' . $association['phone'] : ''))) ?></p>
        <?php endif; ?>
    </header>

    <h2><?= e(__('members.enrollment_print_form_title')) ?></h2>
    <?php if ($pdf('intro')): ?>
    <p><?= e(__('members.enrollment_form_intro', [
        'name' => $memberName !== '' ? $memberName : '________________________',
        'type' => $type_label !== '' ? $type_label : '—',
        'period' => $period_label !== '' ? $period_label : '—',
        'number' => (string) ($member['member_number'] ?? '—'),
    ])) ?></p>
    <?php endif; ?>

    <?php if ($pdf('data')): ?>
    <h2><?= e(__('members.enrollment_form_data')) ?></h2>
    <table>
        <tbody>
        <?php foreach ($fields as $field): ?>
            <tr>
                <th><?= e($field['label']) ?></th>
                <td><?= e($field['value']) ?></td>
            </tr>
        <?php endforeach; ?>
        <tr>
            <th><?= e(__('members.type')) ?></th>
            <td><?= e($type_label) ?></td>
        </tr>
        <tr>
            <th><?= e(__('members.period')) ?></th>
            <td><?= e($period_label) ?></td>
        </tr>
        <tr>
            <th><?= e(__('members.member_number')) ?></th>
            <td><?= e((string) ($member['member_number'] ?? '—')) ?></td>
        </tr>
        </tbody>
    </table>
    <?php endif; ?>

    <h2><?= e(__('members.enrollment_form_declarations')) ?></h2>
    <?php if ($statuteBlock['text'] !== '' && $pdf('statute')): ?>
        <div class="declaration">
            <strong><?= e(__('members.enrollment_form_statute_ack')) ?></strong>
            <p style="margin:0.5rem 0 0;white-space:pre-wrap"><?= e($statuteBlock['text']) ?></p>
            <?php if (!empty($statuteBlock['truncated'])): ?>
                <p class="declaration-more"><?= e(__('members.enrollment_form_read_more', ['url' => $siteUrl])) ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($privacyBlock['text'] !== '' && $pdf('privacy')): ?>
        <div class="declaration">
            <strong><?= e(__('members.enrollment_form_privacy_ack')) ?></strong>
            <p style="margin:0.5rem 0 0;white-space:pre-wrap"><?= e($privacyBlock['text']) ?></p>
            <?php if (!empty($privacyBlock['truncated'])): ?>
                <p class="declaration-more"><?= e(__('members.enrollment_form_read_more', ['url' => $siteUrl])) ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($pdf('declaration')): ?>
    <p><?= e(__('members.enrollment_form_declaration_body')) ?></p>
    <?php endif; ?>

    <?php if ($pdf('signatures')): ?>
    <div class="signatures">
        <div>
            <p class="sign-label"><?= e(__('members.enrollment_form_place_date')) ?></p>
            <p>________________________</p>
            <div class="sign-box">
                <span class="sign-label"><?= e(__('members.enrollment_form_signature_member')) ?></span>
            </div>
        </div>
        <div>
            <p class="sign-label"><?= e(__('members.enrollment_form_board_section')) ?></p>
            <p><?= e(__('members.enrollment_form_board_body')) ?></p>
            <div class="sign-box">
                <span class="sign-label"><?= e(__('members.enrollment_form_signature_assoc')) ?></span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($pdf('meta')): ?>
    <p class="meta"><?= e(__('members.enrollment_form_generated', ['date' => $generated_at])) ?></p>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/print.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/print.js')) ?: time())) ?>"></script>
</body>
</html>
