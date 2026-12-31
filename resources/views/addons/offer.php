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

/** @var string $title */
/** @var string $addon_id */
/** @var string $addon_name */
/** @var string $version */
/** @var string $min_core */
/** @var array{image:string,price:string,title:string,premise:string,body:string,footer:string} $offer */
/** @var list<array{url:string,label:string}> $buttons */
/** @var string $site_url */
$offer = is_array($offer ?? null) ? $offer : [];
$buttons = is_array($buttons ?? null) ? $buttons : [];
$siteUrl = trim((string) ($site_url ?? ''));
if ($siteUrl === '' || preg_match('#^https?://#i', $siteUrl) !== 1) {
    $siteUrl = 'https://socly.it/';
}
$offerTitle = trim((string) ($offer['title'] ?? '')) !== '' ? (string) $offer['title'] : (string) $title;
$offerPrice = trim((string) ($offer['price'] ?? '')) !== ''
    ? (string) $offer['price']
    : (string) __('addon_offer.price_missing');
?>
<div class="page-header">
    <?php /* Picture in the page header, never wider than a quarter of it: the text leads the page. */ ?>
    <?php if (trim((string) ($offer['image'] ?? '')) !== ''): ?>
        <figure class="addon-offer-figure">
            <img src="<?= e((string) $offer['image']) ?>" alt="<?= e($offerTitle) ?>" loading="eager" decoding="async">
        </figure>
    <?php endif; ?>
    <div class="titles">
        <h1 class="page-title"><?= e($offerTitle) ?></h1>
        <?php if (trim((string) ($offer['premise'] ?? '')) !== ''): ?>
            <p class="page-lede"><?= e((string) $offer['premise']) ?></p>
        <?php endif; ?>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= e(url('/dashboard')) ?>"><?= e(__('nav.back_to_dashboard')) ?></a>
    </div>
</div>

<section class="panel addon-offer">
    <div class="addon-offer-main">
        <p class="addon-offer-price">
            <span class="addon-offer-price-label"><?= e(__('addon_offer.price_label')) ?></span>
            <strong><?= e($offerPrice) ?></strong>
        </p>
        <?php if (trim((string) ($offer['body'] ?? '')) !== ''): ?>
            <?php /* HTML written in the socly.it admin and covered by the catalogue signature. */ ?>
            <div class="addon-offer-body"><?= (string) $offer['body'] ?></div>
        <?php endif; ?>
        <?php if (trim((string) ($offer['footer'] ?? '')) !== ''): ?>
            <p class="addon-offer-footer"><?= e((string) $offer['footer']) ?></p>
        <?php endif; ?>
        <?php if ($buttons !== []): ?>
            <div class="addon-offer-actions">
                <?php foreach ($buttons as $index => $button): ?>
                    <?php $buttonLabel = trim((string) ($button['label'] ?? '')) !== ''
                        ? (string) $button['label']
                        : (string) __('addon_offer.buy_default'); ?>
                    <a class="btn<?= $index === 0 ? '' : ' btn-ghost' ?>"
                       href="<?= e((string) $button['url']) ?>"
                       target="_blank" rel="noopener noreferrer"><?= e($buttonLabel) ?></a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-warn">
                <span class="alert-body"><?= e(__('addon_offer.no_link')) ?></span>
            </div>
            <div class="addon-offer-actions">
                <a class="btn" href="<?= e($siteUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('addon_offer.site_cta')) ?></a>
            </div>
        <?php endif; ?>
        <?php if (can('addons.manage')): ?>
            <p class="addon-offer-hint">
                <?= e(__('addon_offer.license_hint')) ?>
                <a href="<?= e(url('/settings/addons')) ?>"><?= e(__('addon_offer.open_settings')) ?></a>
            </p>
        <?php endif; ?>
    </div>
</section>
