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

/** @var string $content */
$branding = app()->branding();
$user = auth_user();
$assocName = (string) ($branding['name'] ?? 'SOCLY');
$hasAssoc = $assocName !== '' && strcasecmp($assocName, 'SOCLY') !== 0;
$uri = $_SERVER['REQUEST_URI'] ?? '';
$pluginMenu = [];
$componentMenu = [];
try {
    if (app()->isInstalled()) {
        $pluginMenu = app('plugins')->menuItems();
        $componentMenu = app(\Socly\Services\ComponentService::class)->menuItems();
    }
} catch (\Throwable) {
}
$navActive = static function (string $needle) use ($uri): string {
    return str_contains($uri, $needle) ? 'active' : '';
};
$isAdminConfig = $user && can('settings.manage');
$configActive = str_contains($uri, '/settings') || str_contains($uri, '/users') || str_contains($uri, '/plugins');
// Add-on menu entries may declare a `group` matching a core component key
// (e.g. `members`): they are rendered as sub-links of that nav item.
$pluginSubItems = [];
$pluginStandalone = [];
foreach ($pluginMenu as $item) {
    if (!empty($item['permission']) && !can($item['permission'])) {
        continue;
    }
    $group = (string) ($item['group'] ?? '');
    if ($group !== '') {
        $pluginSubItems[$group][] = $item;
        continue;
    }
    $pluginStandalone[] = $item;
}
// Add-ons that are on sale but not owned yet: the entry is always visible and opens the
// offer page. Labels, icons and permissions come from the signed catalogue; when the
// catalogue cannot be fetched or verified the list is empty and nothing is shown.
$catalogueLocale = 'it';
$lockedSubItems = [];
$lockedStandalone = [];
try {
    $catalogueLocale = app('translator')->getLocale();
    if (app()->isInstalled()) {
        $ownedIds = array_merge(
            array_map('strval', array_keys(app('plugins')->discover())),
            app(\Socly\Core\Addon\LicenseService::class)->licensedAddonIds()
        );
        $componentKeys = array_map(static fn (array $row): string => (string) ($row['key'] ?? ''), $componentMenu);
        foreach (app(\Socly\Core\Addon\AddonCatalogueService::class)->lockedEntries($ownedIds) as $locked) {
            if ($locked['permission'] !== '' && !can($locked['permission'])) {
                continue;
            }
            $locked['label'] = (string) ($locked['labels'][$catalogueLocale] ?? $locked['labels']['it']);
            $group = $locked['group'];
            if ($group !== '' && in_array($group, $componentKeys, true)) {
                $lockedSubItems[$group][] = $locked;
                continue;
            }
            $lockedStandalone[] = $locked;
        }
    }
} catch (\Throwable) {
}
?>
<!DOCTYPE html>
<html lang="<?= e(app('translator')->getLocale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <?= view_partial('partials/password_i18n_meta') ?>
    <?= view_partial('partials/confirm_i18n_meta') ?>
    <meta name="session-ping-url" content="<?= e(url('/session/ping')) ?>">
    <meta name="login-url" content="<?= e(url('/login')) ?>">
    <meta name="session-idle-seconds" content="<?= (int) session_idle_seconds() ?>">
    <meta name="session-warning-i18n" content="<?= e((string) json_encode([
        'title' => (string) __('session_warning.title'),
        'text' => (string) __('session_warning.text'),
        'stay' => (string) __('session_warning.stay'),
    ], JSON_UNESCAPED_UNICODE)) ?>">
    <meta name="busy-wait-title" content="<?= e(__('common.busy_title')) ?>">
    <meta name="busy-wait-text" content="<?= e(__('common.busy_text')) ?>">
    <meta name="busy-messages" content="<?= e((string) json_encode([
        'default_title' => (string) __('common.busy_title'),
        'default_text' => (string) __('common.busy_text'),
        'filter_title' => (string) __('common.busy_filter_title'),
        'filter_text' => (string) __('common.busy_filter_text'),
        'open_title' => (string) __('common.busy_open_title'),
        'open_text' => (string) __('common.busy_open_text'),
        // Plain copy for back/close/pager links: quoting “Indietro” in the wait card is noise.
        'open_text_plain' => (string) __('common.busy_open_text_plain'),
        'generic_labels' => array_values(array_filter([
            (string) __('common.back'),
            (string) __('common.close'),
            (string) __('common.cancel'),
            (string) __('common.pager_prev'),
            (string) __('common.pager_next'),
        ])),
        'save_title' => (string) __('common.busy_save_title'),
        'save_text' => (string) __('common.busy_save_text'),
        'login_title' => (string) __('common.busy_login_title'),
        'login_text' => (string) __('common.busy_login_text'),
        'delete_title' => (string) __('common.busy_delete_title'),
        'delete_text' => (string) __('common.busy_delete_text'),
        'export_title' => (string) __('common.busy_export_title'),
        'export_text' => (string) __('common.busy_export_text'),
        'search_title' => (string) __('common.busy_search_title'),
        'search_text' => (string) __('common.busy_search_text'),
    ], JSON_UNESCAPED_UNICODE)) ?>">
    <meta name="bulk-select-messages" content="<?= e((string) json_encode([
        // “Select all” on a list that is still loading: ask the operator whether the whole filtered
        // set is meant or just the rows already on screen.
        'text' => (string) __('common.bulk_select_all_text'),
        'visible' => (string) __('common.bulk_select_all_visible'),
        'all' => (string) __('common.bulk_select_all_all'),
    ], JSON_UNESCAPED_UNICODE)) ?>">
    <title><?= e(($title ?? 'SOCLY') . ' · ' . $assocName) ?></title>
    <link rel="icon" href="<?= e(socly_icon_url()) ?>" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,560;9..144,700&family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=<?= e((string) (@filemtime(code_path('public/assets/css/app.css')) ?: time())) ?>">
    <style>:root {
      <?= brand_root_style_decls($branding['primary'] ?? null, $branding['accent'] ?? null) ?>
    }</style>
</head>
<body
    data-cities-url="<?= e(url('/api/geo/cities')) ?>"
    data-addresses-url="<?= e(url('/api/geo/addresses')) ?>"
    data-cap-url="<?= e(url('/api/geo/cap')) ?>"
    data-provinces-url="<?= e(url('/api/geo/provinces')) ?>"
    data-max-upload-bytes="<?= (int) upload_limit_bytes() ?>"
    data-msg-city-first="<?= e(__('members.address_city_first')) ?>"
    data-msg-geo-address-searching="<?= e(__('members.geo_address_searching')) ?>"
    data-msg-geo-address-none="<?= e(__('members.geo_address_none')) ?>"
    data-msg-geo-confirm-city="<?= e(__('members.geo_confirm_city')) ?>"
    data-msg-geo-confirm-address="<?= e(__('members.geo_confirm_address')) ?>"
    data-msg-geo-confirm-birth="<?= e(__('members.geo_confirm_birth')) ?>"
    data-msg-geo-confirm-province="<?= e(__('members.geo_confirm_province')) ?>"
    data-msg-geo-city-not-found="<?= e(__('members.geo_city_not_found')) ?>"
    data-msg-geo-address-not-found="<?= e(__('members.geo_address_not_found')) ?>"
    data-msg-geo-address-not-found-hint="<?= e(__('members.geo_address_not_found_hint')) ?>"
    data-msg-geo-address-force="<?= e(__('members.geo_address_force')) ?>"
    data-msg-geo-address-force-named="<?= e(__('members.geo_address_force_named')) ?>"
    data-msg-geo-address-use-suggestion="<?= e(__('members.geo_address_use_suggestion')) ?>"
    data-msg-geo-address-forced-ok="<?= e(__('members.geo_address_forced_ok')) ?>"
    data-msg-geo-province-not-found="<?= e(__('members.geo_province_not_found')) ?>"
    data-msg-geo-province-city-mismatch="<?= e(__('members.geo_province_city_mismatch')) ?>"
    data-msg-geo-cap-city-mismatch="<?= e(__('members.geo_cap_city_mismatch')) ?>"
    data-msg-geo-cap-not-found="<?= e(__('members.geo_cap_not_found')) ?>"
    data-msg-geo-city-not-found-ok="<?= e(__('members.geo_city_not_found_ok')) ?>"
    data-msg-geo-confirm-yes="<?= e(__('members.geo_confirm_yes')) ?>"
    data-msg-geo-confirm-no="<?= e(__('members.geo_confirm_no')) ?>"
    data-msg-geo-city-required="<?= e(__('members.geo_city_required')) ?>"
    data-msg-geo-address-required="<?= e(__('members.geo_address_required')) ?>"
    data-msg-birth-future="<?= e(__('validation.birth_date_future')) ?>"
    data-msg-birth-minor="<?= e(__('validation.birth_date_minor')) ?>"
    data-msg-birth-too-old="<?= e(__('validation.birth_date_too_old')) ?>"
>
<?php
$temporaryInstance = false;
$demoPreview = false;
$temporaryExpiresLabel = '';
$temporaryExpiresIso = '';
$temporaryRemainingText = '';
try {
    if (app()->isInstalled()) {
        $settings = app(\Socly\Services\SettingsService::class);
        $demoPreview = (string) $settings->get('app.demo_preview', '0') === '1';
        $temporaryInstance = (string) $settings->get('app.temporary_instance', '0') === '1';
        if ($temporaryInstance) {
            $exp = (string) $settings->get('app.instance_expires_at', '');
            if ($exp !== '') {
                $ts = strtotime($exp);
                if ($ts !== false) {
                    $temporaryExpiresLabel = date('d/m/Y H:i', $ts);
                    $temporaryExpiresIso = gmdate('c', $ts);
                    $remain = $ts - time();
                    if ($remain <= 0) {
                        $temporaryRemainingText = (string) __('common.demo_banner_expired');
                    } else {
                        $days = intdiv($remain, 86400);
                        $hours = intdiv($remain % 86400, 3600);
                        if ($days === 0 && $hours === 0) {
                            $hours = 1;
                        }
                        if ($days > 0) {
                            $temporaryRemainingText = (string) __('common.demo_banner_remaining_days_hours', [
                                'days' => (string) $days,
                                'hours' => (string) $hours,
                            ]);
                        } else {
                            $temporaryRemainingText = (string) __('common.demo_banner_remaining_hours', [
                                'hours' => (string) $hours,
                            ]);
                        }
                    }
                }
            }
        }
    }
} catch (\Throwable) {
}
$updateInfo = null;
if ($user && app()->isInstalled() && !$temporaryInstance && can_manage_updates()) {
    try {
        $updateInfo = app(\Socly\Services\UpdateService::class)->check();
    } catch (\Throwable) {
        $updateInfo = null;
    }
}
// Add-on updates: the catalogue is refreshed at most once an hour (like the core check),
// so the badge shows up on every page without hammering socly.it.
$addonUpdates = ['count' => 0, 'items' => []];
if ($user && app()->isInstalled() && !$temporaryInstance && can('addons.manage')) {
    try {
        $addonUpdates = app(\Socly\Core\Addon\AddonManager::class)->pendingUpdates();
    } catch (\Throwable) {
        $addonUpdates = ['count' => 0, 'items' => []];
    }
}
// App version is always visible in the sidebar for every signed-in user — not gated by role
// (e.g. audit.view) and not hidden when an update notice is present.
$showVersionInline = $user !== null;
$showVersionFooter = true;
?>
<?php if ($demoPreview): ?>
<div class="demo-banner demo-banner--preview" data-demo-preview-banner>
  <?= e(__('auth.demo_preview_banner')) ?>
</div>
<?php elseif ($temporaryInstance): ?>
<div
  class="demo-banner"
  data-demo-banner
  <?php if ($temporaryExpiresIso !== ''): ?>
    data-demo-expires="<?= e($temporaryExpiresIso) ?>"
    data-demo-tpl-days-hours="<?= e(__('common.demo_banner_remaining_days_hours')) ?>"
    data-demo-tpl-days="<?= e(__('common.demo_banner_remaining_days')) ?>"
    data-demo-tpl-hours="<?= e(__('common.demo_banner_remaining_hours')) ?>"
    data-demo-tpl-expired="<?= e(__('common.demo_banner_expired')) ?>"
  <?php endif; ?>
>
  <?= e(__('common.demo_banner')) ?><?php if ($temporaryRemainingText !== ''): ?> — <span data-demo-countdown><?= e($temporaryRemainingText) ?></span><?php elseif ($temporaryExpiresLabel !== ''): ?> — <?= e(__('common.demo_banner_expires_on', ['date' => $temporaryExpiresLabel])) ?><?php endif; ?>. <?= e(__('common.demo_banner_suffix')) ?>
</div>
<?php endif; ?>
<?php if ($user): ?>
<div class="app-shell" data-app-shell>
    <div class="sidebar-backdrop" data-sidebar-close></div>
    <aside class="sidebar" id="app-sidebar" data-sidebar aria-label="<?= e(__('nav.menu')) ?>">
        <div class="sidebar-brand<?= assoc_logo_url() ? ' has-assoc-logo' : '' ?>">
            <button type="button" class="sidebar-close" data-sidebar-close aria-label="<?= e(__('nav.close_menu')) ?>">×</button>
            <button
                type="button"
                class="sidebar-rail-toggle"
                data-sidebar-rail-toggle
                aria-controls="app-sidebar"
                aria-expanded="true"
                aria-label="<?= e(__('nav.collapse_menu')) ?>"
                title="<?= e(__('nav.collapse_menu')) ?>"
                data-label-collapse="<?= e(__('nav.collapse_menu')) ?>"
                data-label-expand="<?= e(__('nav.expand_menu')) ?>"
            ><?= nav_icon_svg('chevron-left', 'sidebar-rail-icon') ?></button>
            <?php if (can('dashboard.view')): ?>
                <a class="sidebar-brand-stack sidebar-brand-home" href="<?= e(url('/dashboard')) ?>" title="<?= e(__('nav.dashboard')) ?>">
                    <?= socly_mark_img('sidebar-mark', 'SOCLY', 'light') ?>
                    <?php if ($hasAssoc): ?>
                        <p class="sidebar-for">
                            <span class="per"><?= e(__('auth.for')) ?></span>
                            <?= assoc_lockup_html(['class' => 'assoc-lockup-sidebar']) ?>
                        </p>
                    <?php endif; ?>
                    <?= assoc_logo_img('assoc-logo sidebar-assoc-logo') ?>
                </a>
            <?php else: ?>
                <div class="sidebar-brand-stack">
                    <?= socly_mark_img('sidebar-mark', 'SOCLY', 'light') ?>
                    <?php if ($hasAssoc): ?>
                        <p class="sidebar-for">
                            <span class="per"><?= e(__('auth.for')) ?></span>
                            <?= assoc_lockup_html(['class' => 'assoc-lockup-sidebar']) ?>
                        </p>
                    <?php endif; ?>
                    <?= assoc_logo_img('assoc-logo sidebar-assoc-logo') ?>
                </div>
            <?php endif; ?>
        </div>

        <nav class="nav">
            <span class="nav-label"><?= e(__('nav.menu')) ?></span>
            <?php if (can('dashboard.view')): ?>
                <a href="<?= e(url('/dashboard')) ?>" class="<?= e($navActive('/dashboard')) ?>" title="<?= e(__('nav.dashboard')) ?>">
                    <?= nav_icon_svg('home') ?>
                    <span class="nav-text"><?= e(__('nav.dashboard')) ?></span>
                </a>
            <?php endif; ?>
            <?php foreach ($componentMenu as $item): ?>
                <?php if (!empty($item['permission']) && !can($item['permission'])) continue; ?>
                <?php $navLabel = (string) __($item['label']); ?>
                <a href="<?= e(url($item['path'])) ?>" class="<?= e($navActive($item['path'])) ?>" title="<?= e($navLabel) ?>">
                    <?= nav_icon_svg((string) ($item['icon'] ?? '')) ?>
                    <span class="nav-text"><?= e($navLabel) ?></span>
                </a>
                <?php foreach ($pluginSubItems[(string) ($item['key'] ?? '')] ?? [] as $sub): ?>
                    <?php $subLabel = (string) __($sub['label']); ?>
                    <a class="nav-sub nav-addon <?= e($navActive($sub['path'])) ?>" href="<?= e(url($sub['path'])) ?>" title="<?= e($subLabel) ?>">
                        <?= nav_icon_svg((string) ($sub['icon'] ?? 'plugin'), 'nav-addon-icon') ?>
                        <span class="nav-text"><?= e($subLabel) ?></span>
                        <?php if (trim((string) ($sub['version'] ?? '')) !== ''): ?>
                            <span class="nav-addon-version">(<?= e((string) $sub['version']) ?>)</span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <?php foreach ($lockedSubItems[(string) ($item['key'] ?? '')] ?? [] as $sub): ?>
                    <a class="nav-sub nav-addon nav-addon-locked <?= e($navActive($sub['path'])) ?>" href="<?= e(url($sub['path'])) ?>" title="<?= e($sub['label']) ?>">
                        <?= nav_icon_svg((string) $sub['icon'], 'nav-addon-icon') ?>
                        <span class="nav-text"><?= e($sub['label']) ?></span>
                        <span class="nav-addon-badge"><?= e(__('nav.addon_buy')) ?></span>
                    </a>
                <?php endforeach; ?>
                <?php if (($item['key'] ?? '') === 'treasury' && can('treasury.view')): ?>
                    <?php $budgetNavClass = trim($navActive('/budgets') . ' ' . $navActive('/rendiconto')); ?>
                    <a href="<?= e(url('/budgets')) ?>" class="<?= e($budgetNavClass) ?>" title="<?= e(__('nav.bilanci')) ?>">
                        <?= nav_icon_svg('chart') ?>
                        <span class="nav-text"><?= e(__('nav.bilanci')) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php foreach ($pluginStandalone as $item): ?>
                <?php $standaloneLabel = (string) __($item['label']); ?>
                <a class="nav-addon <?= e($navActive($item['path'])) ?>" href="<?= e(url($item['path'])) ?>" title="<?= e($standaloneLabel) ?>">
                    <?= nav_icon_svg((string) ($item['icon'] ?? 'plugin'), 'nav-addon-icon') ?>
                    <span class="nav-text"><?= e($standaloneLabel) ?></span>
                    <?php if (trim((string) ($item['version'] ?? '')) !== ''): ?>
                        <span class="nav-addon-version">(<?= e((string) $item['version']) ?>)</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
            <?php foreach ($lockedStandalone as $item): ?>
                <a class="nav-addon nav-addon-locked <?= e($navActive($item['path'])) ?>" href="<?= e(url($item['path'])) ?>" title="<?= e($item['label']) ?>">
                    <?= nav_icon_svg((string) $item['icon'], 'nav-addon-icon') ?>
                    <span class="nav-text"><?= e($item['label']) ?></span>
                    <span class="nav-addon-badge"><?= e(__('nav.addon_buy')) ?></span>
                </a>
            <?php endforeach; ?>
            <?php if (can('members.view')): ?>
                <a href="<?= e(url('/statistics')) ?>" class="<?= e($navActive('/statistics')) ?>" title="<?= e(__('nav.statistics')) ?>">
                    <?= nav_icon_svg('stats') ?>
                    <span class="nav-text"><?= e(__('nav.statistics')) ?></span>
                </a>
            <?php endif; ?>
        </nav>

        <?php
        $sidebarDeadlines = [];
        try {
            if (
                app()->isInstalled()
                && function_exists('component_enabled')
                && component_enabled('deadlines')
                && can('deadlines.view')
            ) {
                $deadlineService = app(\Socly\Services\DeadlineService::class);
                $sidebarDeadlines = $deadlineService->upcoming(
                    12,
                    '',
                    true,
                    '',
                    // Window = larger notice configured, so 30 day reminders are visible.
                    date('Y-m-d', strtotime('+' . $deadlineService->maxNotifyDays() . ' days'))
                );
            }
        } catch (\Throwable) {
            $sidebarDeadlines = [];
        }
        $sidebarToday = date('Y-m-d');
        $sidebarSoon = date('Y-m-d', strtotime('+30 days'));
        ?>
        <?php if ($sidebarDeadlines !== []): ?>
            <section
                class="sidebar-deadlines"
                data-sidebar-deadlines
                data-more-template="<?= e(__('deadlines.sidebar_more')) ?>"
                aria-label="<?= e(__('nav.upcoming_deadlines')) ?>"
            >
                <div class="sidebar-deadlines-head">
                    <h2 class="sidebar-deadlines-title"><?= e(__('nav.upcoming_deadlines')) ?></h2>
                    <a class="sidebar-deadlines-link" href="<?= e(url('/deadlines')) ?>"><?= e(__('nav.all_deadlines')) ?></a>
                </div>
                <ul class="sidebar-deadlines-list" data-sidebar-deadlines-list>
                    <?php $sidebarFirst = true; ?>
                    <?php foreach ($sidebarDeadlines as $item): ?>
                        <?php
                        $due = (string) ($item['due_date'] ?? '');
                        $state = 'valid';
                        if ($due !== '' && $due < $sidebarToday) {
                            $state = 'overdue';
                        } elseif ($due !== '' && $due <= $sidebarSoon) {
                            $state = 'soon';
                        }
                        $itemId = (int) ($item['id'] ?? 0);
                        $isSystem = str_starts_with((string) ($item['source'] ?? ''), 'system:');
                        $notifyThreshold = \Socly\Services\DeadlineService::notifyAlert($item, $sidebarToday);
                        $href = can('deadlines.manage') && !$isSystem
                            ? url('/deadlines/' . $itemId . '/edit')
                            : url('/deadlines');
                        ?>
                        <li class="sidebar-deadline-item is-<?= e($state) ?><?= $sidebarFirst ? ' is-active' : '' ?>" data-sidebar-deadline-item<?= $sidebarFirst ? '' : ' hidden' ?>>
                            <a href="<?= e($href) ?>" class="sidebar-deadline-link">
                                <span class="sidebar-deadline-title"><?= e((string) ($item['title'] ?? '')) ?></span>
                                <span class="sidebar-deadline-meta">
                                    <span class="sidebar-deadline-badge"><?= e(__('deadlines.badge_' . $state)) ?></span>
                                    <time datetime="<?= e($due) ?>"><?= e(format_date($due) ?: '—') ?></time>
                                    <?php if ($notifyThreshold !== null): ?>
                                        <span class="sidebar-deadline-notify" title="<?= e(__('deadlines.notify_title')) ?>">
                                            <?= e($notifyThreshold === 0
                                                ? __('deadlines.notify_badge_today')
                                                : __('deadlines.notify_badge', ['days' => (string) $notifyThreshold])) ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                            </a>
                        </li>
                        <?php $sidebarFirst = false; ?>
                    <?php endforeach; ?>
                </ul>
                <?php $sidebarMore = count($sidebarDeadlines) - 1; ?>
                <a
                    class="sidebar-deadlines-more"
                    href="<?= e(url('/deadlines')) ?>"
                    data-sidebar-deadlines-more
                    data-collapse-label="<?= e(__('nav.all_deadlines')) ?>"
                    <?= $sidebarMore > 0 ? '' : 'hidden' ?>
                ><?= $sidebarMore > 0 ? e(__('deadlines.sidebar_more', ['count' => (string) $sidebarMore])) : '' ?></a>
            </section>
        <?php endif; ?>

        <?php if (can('audit.view')): ?>
            <a class="nav-history<?= $navActive('/audit') ? ' active' : '' ?>" href="<?= e(url('/audit')) ?>" title="<?= e(__('nav.audit')) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M13 3a9 9 0 0 0-9 9H1l3.96 3.96L9 12H6a7 7 0 1 1 7 7 6.98 6.98 0 0 1-4.9-2.03l-1.42 1.42A8.98 8.98 0 0 0 13 21a9 9 0 0 0 0-18Zm-1 5v5l4.28 2.54.72-1.21-3.5-2.08V8H12Z"/></svg>
                <span><?= e(__('audit.nav')) ?></span>
            </a>
        <?php endif; ?>
        <?php if ($showVersionInline): ?>
            <span class="nav-history-version">v<?= e(app_version()) ?></span>
        <?php endif; ?>

        <div class="sidebar-footer">
            <?php if ((int) ($addonUpdates['count'] ?? 0) > 0): ?>
                <?php
                $addonUpdateLabels = [];
                foreach (($addonUpdates['items'] ?? []) as $addonUpdate) {
                    $addonUpdateLabels[] = trim(
                        (string) ($addonUpdate['name'] ?? $addonUpdate['id'] ?? '')
                        . ' ' . (string) ($addonUpdate['from'] ?? '')
                        . ' → ' . (string) ($addonUpdate['to'] ?? '')
                    );
                }
                ?>
                <a
                    class="sidebar-update sidebar-update--link"
                    href="<?= e(url('/settings/addons')) ?>"
                    data-addons-badge="<?= e(__('addons.updates_badge', ['count' => ':count'])) ?>"
                    title="<?= e(__('addons.updates_badge_title', ['list' => implode(', ', $addonUpdateLabels)])) ?>"
                >
                    <span class="sidebar-update-summary">
                        <span class="sidebar-update-pill"><?= e(__('addons.updates_badge', ['count' => (int) $addonUpdates['count']])) ?></span>
                    </span>
                    <span class="sidebar-update-list"><?= e(implode(' · ', $addonUpdateLabels)) ?></span>
                </a>
            <?php endif; ?>
            <?php if (!empty($updateInfo['available'])): ?>
                <?php
                $updateRemote = (string) ($updateInfo['remote'] ?? '');
                $updateCurrent = (string) ($updateInfo['current'] ?? '');
                ?>
                <details
                    class="sidebar-update"
                    data-sidebar-update
                    data-update-remote="<?= e($updateRemote) ?>"
                >
                    <summary class="sidebar-update-summary">
                        <span class="sidebar-update-pill"><?= e(__('updates.sidebar_compact', [
                            'current' => $updateCurrent,
                            'remote' => $updateRemote,
                        ])) ?></span>
                        <button
                            type="button"
                            class="sidebar-update-dismiss"
                            data-sidebar-update-dismiss
                            aria-label="<?= e(__('updates.dismiss')) ?>"
                        >×</button>
                    </summary>
                    <div class="sidebar-update-body">
                        <p class="sidebar-update-copy"><?= e(__('updates.available_text', [
                            'current' => $updateCurrent,
                            'remote' => $updateRemote,
                        ])) ?></p>
                        <?php
                        $canAutoUpdate = !empty($updateInfo['install_available']);
                        $isDesktopEdition = (string) ($updateInfo['source'] ?? '') === 'desktop';
                        // `.env` SOCLY_DESKTOP_AUTO_UPDATE=false: the launcher does not install it.
                        $desktopAutoUpdate = !array_key_exists('desktop_auto_update', $updateInfo)
                            || !empty($updateInfo['desktop_auto_update']);
                        $notesUrl = trim((string) ($updateInfo['notes_url'] ?? ''));
                        $downloadUrl = trim((string) ($updateInfo['download_url'] ?? ''));
                        $guideUrl = trim((string) ($updateInfo['install_guide_url'] ?? ''));
                        $updateError = trim((string) ($updateInfo['error'] ?? ''));
                        $releasedAt = trim((string) ($updateInfo['released_at'] ?? ''));
                        $changelogItems = is_array($updateInfo['changelog'] ?? null) ? $updateInfo['changelog'] : [];
                        $releasedLabel = $releasedAt !== '' ? (string) (format_datetime($releasedAt) ?: $releasedAt) : '';
                        ?>
                        <?php if ($releasedLabel !== ''): ?>
                            <p class="sidebar-update-released muted"><?= e(__('updates.released_label')) ?>: <?= e($releasedLabel) ?></p>
                        <?php endif; ?>
                        <?php if ($changelogItems !== []): ?>
                            <?php
                            $changelogPreview = [];
                            foreach ($changelogItems as $changelogItem) {
                                $changelogItem = trim((string) $changelogItem);
                                if ($changelogItem === '') {
                                    continue;
                                }
                                $changelogPreview[] = $changelogItem;
                            }
                            $changelogTotal = count($changelogPreview);
                            $changelogShown = array_slice($changelogPreview, 0, 3);
                            $changelogRest = max(0, $changelogTotal - count($changelogShown));
                            ?>
                            <div class="sidebar-update-changelog">
                                <strong><?= e(__('updates.changelog_label')) ?></strong>
                                <ul>
                                    <?php foreach ($changelogShown as $changelogItem): ?>
                                        <li><?= e($changelogItem) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if ($changelogRest > 0): ?>
                                    <?php $changelogMore = __('updates.changelog_more', ['count' => (string) $changelogRest]); ?>
                                    <p class="sidebar-update-changelog-more">
                                        <?php if ($notesUrl !== ''): ?>
                                            <a href="<?= e($notesUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($changelogMore) ?></a>
                                        <?php else: ?>
                                            <?= e($changelogMore) ?>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!$canAutoUpdate && $isDesktopEdition): ?>
                            <p class="sidebar-update-hint"><?= e(__($desktopAutoUpdate ? 'updates.desktop_hint' : 'updates.desktop_hint_manual')) ?></p>
                        <?php elseif (!$canAutoUpdate): ?>
                            <p class="sidebar-update-hint"><?= e(__('updates.manual_hint')) ?></p>
                        <?php elseif ($updateError !== ''): ?>
                            <p class="sidebar-update-hint"><?= e($updateError) ?></p>
                        <?php endif; ?>
                        <div class="sidebar-update-actions">
                            <?php if ($canAutoUpdate): ?>
                                <form
                                    method="post"
                                    action="<?= e(url('/updates/install')) ?>"
                                    data-confirm="<?= e(__('updates.confirm_update', ['version' => $updateRemote])) ?>"
                                    data-update-form
                                    data-no-busy
                                    data-update-progress-url="<?= e(url('/api/updates/progress')) ?>"
                                    data-update-steps="<?= e((string) json_encode([
                                        'title' => __('updates.in_progress_title'),
                                        'hint' => __('updates.in_progress_hint'),
                                        'starting' => __('updates.step_starting'),
                                        'backup' => __('updates.step_backup'),
                                        'fetch' => __('updates.step_fetch'),
                                        'merge' => __('updates.step_merge'),
                                        'migrate' => __('updates.step_migrate'),
                                        'verify' => __('updates.step_verify'),
                                        'done' => __('updates.step_done'),
                                        'rollback' => __('updates.step_rollback'),
                                        'failed' => __('updates.step_failed'),
                                    ], JSON_UNESCAPED_UNICODE)) ?>"
                                >
                                    <?= csrf_field() ?>
                                    <button class="btn btn-sm" type="submit"><?= e(__('updates.install')) ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($notesUrl !== ''): ?>
                                <a class="btn btn-sm btn-ghost" href="<?= e($notesUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('updates.notes')) ?></a>
                            <?php endif; ?>
                            <?php if (!$canAutoUpdate && $downloadUrl !== ''): ?>
                                <a class="btn btn-sm btn-ghost" href="<?= e($downloadUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('updates.download')) ?></a>
                            <?php endif; ?>
                            <?php if (!$canAutoUpdate && $guideUrl !== ''): ?>
                                <a class="btn btn-sm btn-ghost" href="<?= e($guideUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('updates.guide')) ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </details>
            <?php endif; ?>
            <div class="sidebar-footer-actions">
                <?php if ($configActive && can('dashboard.view')): ?>
                    <a
                        class="sidebar-icon-link"
                        href="<?= e(url('/dashboard')) ?>"
                        title="<?= e(__('nav.back_to_dashboard')) ?>"
                        aria-label="<?= e(__('nav.back_to_dashboard')) ?>"
                    >
                        <span class="sidebar-back-icon" aria-hidden="true"></span>
                    </a>
                <?php elseif ($isAdminConfig): ?>
                    <a
                        class="sidebar-icon-link"
                        href="<?= e(url('/settings')) ?>"
                        title="<?= e(__('nav.settings')) ?>"
                        aria-label="<?= e(__('nav.settings')) ?>"
                    >
                        <span class="sidebar-settings-icon" aria-hidden="true"></span>
                    </a>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/logout')) ?>" class="sidebar-logout-form">
                    <?= csrf_field() ?>
                    <?php $logoutLabel = (string) (!empty($demoPreview) ? __('auth.demo_exit') : __('nav.logout')); ?>
                    <button class="btn btn-ghost btn-sm btn-logout" type="submit" title="<?= e($logoutLabel) ?>">
                        <?= nav_icon_svg('logout', 'btn-logout-icon') ?>
                        <span class="nav-text"><?= e($logoutLabel) ?></span>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="main-wrap">
        <?php
        $busySelfName = '';
        if (is_array($user)) {
            $busySelfName = trim((string) ($user['name'] ?? ''));
            if ($busySelfName === '') {
                $busySelfName = trim((string) ($user['email'] ?? ''));
            }
        }
        ?>
        <div class="presence" data-presence-root
            data-presence-url="<?= e(url('/presence/state')) ?>"
            data-resource-busy-url="<?= e(url('/resource-busy/status')) ?>"
            data-resource-busy-self-name="<?= e($busySelfName) ?>"
            data-resource-busy-someone="<?= e(__('resource_busy.someone')) ?>"
            data-resource-busy-started-by="<?= e(__('resource_busy.started_by', ['name' => ':name', 'time' => ':time'])) ?>"
            data-resource-busy-message="<?= e(__('resource_busy.message')) ?>"
            data-resource-busy-heading="<?= e(__('resource_busy.heading')) ?>"
            data-resource-busy-hint="<?= e(__('resource_busy.hint')) ?>"
            data-resource-busy-retry="<?= e(__('resource_busy.retry')) ?>"
            data-resource-busy-kicker="<?= e(__('resource_busy.pause_kicker')) ?>"
            data-resource-busy-pause-text="<?= e(__('resource_busy.pause_text')) ?>"
            data-resource-busy-game-url="<?= e(url('/pause-game/score')) ?>"
            data-resource-busy-logo="<?= e(socly_mark_url()) ?>"
            data-resource-busy-game-title="<?= e(__('resource_busy.game_title')) ?>"
            data-resource-busy-game-hint="<?= e(__('resource_busy.game_hint')) ?>"
            data-resource-busy-game-score-label="<?= e(__('resource_busy.game_score_label')) ?>"
            data-resource-busy-game-record-label="<?= e(__('resource_busy.game_record_label')) ?>"
            data-resource-busy-game-record-none="<?= e(__('resource_busy.game_record_none')) ?>"
            data-resource-busy-game-record-you="<?= e(__('resource_busy.game_record_you')) ?>"
            data-resource-busy-game-personal-label="<?= e(__('resource_busy.game_personal_label')) ?>"
            data-resource-busy-game-record-new="<?= e(__('resource_busy.game_record_new')) ?>"
            data-resource-busy-game-players="<?= e(__('resource_busy.game_players', ['count' => ':count'])) ?>"
            data-resource-busy-game-aria="<?= e(__('resource_busy.game_aria')) ?>"
            data-resource-busy-game-bubble="<?= e(__('resource_busy.game_bubble')) ?>"
            aria-live="polite">
            <span class="visually-hidden"><?= e(__('presence.online_label')) ?></span>
            <div class="presence-avatars" data-presence-avatars></div>
            <div class="presence-toasts" data-presence-toasts></div>
        </div>
        <header class="topbar" data-topbar>
            <button type="button" class="topbar-menu" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="<?= e(__('nav.open_menu')) ?>">
                <span class="topbar-menu-bars" aria-hidden="true"></span>
            </button>
            <div class="topbar-brand">
                <?= socly_mark_img('topbar-mark') ?>
                <?php if ($hasAssoc): ?>
                    <?= assoc_lockup_html(['class' => 'assoc-lockup-topbar']) ?>
                <?php endif; ?>
            </div>
            <div class="topbar-spacer" aria-hidden="true"></div>
        </header>
        <main class="main">
            <?php if ($msg = flash('success')): ?>
                <div
                    class="alert alert-success alert-dismissible"
                    data-flash-success
                    data-auto-dismiss-ms="4500"
                    role="status"
                >
                    <span class="alert-body"><?= e(is_string($msg) ? $msg : '') ?></span>
                    <button type="button" class="alert-dismiss" aria-label="<?= e(__('common.close')) ?>">×</button>
                </div>
            <?php endif; ?>
            <?php if ($errors = flash('errors')): ?>
                <div class="alert alert-error" data-flash-error role="alert">
                    <?php if (is_array($errors)): foreach ($errors as $err): ?>
                        <div><?= e(is_array($err) ? implode(', ', $err) : (string) $err) ?></div>
                    <?php endforeach; else: ?>
                        <div><?= e((string)$errors) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php
            $deferredIncomplete = [];
            if (can('settings.manage')) {
                try {
                    $deferredIncomplete = app(\Socly\Services\SetupService::class)->deferredIncompleteSteps();
                } catch (\Throwable) {
                    $deferredIncomplete = [];
                }
            }
            ?>
            <?php if ($deferredIncomplete !== []): ?>
                <div class="alert alert-warn setup-incomplete-banner">
                    <strong><?= e(__('setup.incomplete_banner_title')) ?></strong>
                    <p><?= e(__('setup.incomplete_banner_text')) ?></p>
                    <ul class="setup-incomplete-list">
                        <?php foreach ($deferredIncomplete as $item): ?>
                            <li>
                                <a href="<?= e(url((string) $item['setup_url'])) ?>"><?= e((string) $item['title']) ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?= $content ?>
        </main>
        <footer class="app-footer">
            <div class="app-footer-brand">
                <?= socly_word_html('socly-word-footer') ?>
                <?php if ($hasAssoc): ?>
                    <span class="footer-for">· <?= e(__('auth.for')) ?> <?= assoc_lockup_html(['class' => 'assoc-lockup-footer']) ?></span>
                <?php endif; ?>
                <?php if (!empty($demoPreview)): ?>
                    <span class="footer-operator">· <?= e(__('auth.demo_preview_user')) ?></span>
                <?php elseif ($user && (trim((string) ($user['name'] ?? '')) !== '' || trim((string) ($user['email'] ?? '')) !== '')): ?>
                    <span class="footer-operator">
                        <?php if (trim((string) ($user['name'] ?? '')) !== ''): ?>
                            · <?= e((string) $user['name']) ?>
                        <?php endif; ?>
                        <?php if (trim((string) ($user['email'] ?? '')) !== ''): ?>
                            · <?= e((string) $user['email']) ?>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
                <span class="footer-meta">· © <?= e(date('Y')) ?><?php if (!empty($showVersionFooter)): ?> · v<?= e(app_version()) ?><?php endif; ?></span>
            </div>
            <div class="app-footer-actions">
                <?= view_partial('partials/report_problem') ?>
                <div><?= credit_line() ?></div>
            </div>
        </footer>
        <?= view_partial('partials/leave_guard_dialog') ?>
        <?= view_partial('partials/movements_dialog') ?>
    </div>
</div>
<?php else: ?>
<main class="main"><?= $content ?></main>
<?php endif; ?>
<script src="<?= e(asset('js/confirm.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/confirm.js')) ?: time())) ?>"></script>
<script src="<?= e(asset('js/pause-game.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/pause-game.js')) ?: time())) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/app.js')) ?: time())) ?>"></script>
</body>
</html>
