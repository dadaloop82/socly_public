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
/** @var string $site_url */
$siteUrl = trim((string) ($site_url ?? ''));
if ($siteUrl === '' || preg_match('#^https?://#i', $siteUrl) !== 1) {
    $siteUrl = 'https://socly.it/';
}
?>
<div class="page-header">
    <div class="titles">
        <h1 class="page-title"><?= e(__('addon_offer.unavailable_title')) ?></h1>
        <p class="page-lede"><?= e(__('addon_offer.unavailable_body')) ?></p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= e(url('/dashboard')) ?>"><?= e(__('nav.back_to_dashboard')) ?></a>
    </div>
</div>

<section class="panel addon-offer">
    <div class="addon-offer-main">
        <div class="addon-offer-actions">
            <a class="btn" href="<?= e($siteUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('addon_offer.site_cta')) ?></a>
        </div>
        <?php if (can('addons.manage')): ?>
            <p class="addon-offer-hint">
                <?= e(__('addon_offer.license_hint')) ?>
                <a href="<?= e(url('/settings/addons')) ?>"><?= e(__('addon_offer.open_settings')) ?></a>
            </p>
        <?php endif; ?>
    </div>
</section>
