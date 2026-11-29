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
/** @var bool $showNewsWidget */
/** @var bool $showSetupPrep */
/** @var string $newsApiUrl */
$branding = app()->branding();
$assocName = trim((string) ($branding['name'] ?? ''));
$hasAssoc = $assocName !== '' && strcasecmp($assocName, 'SOCLY') !== 0;
$showSetupPrep = !empty($showSetupPrep);
$showNewsWidget = !empty($showNewsWidget) && !$showSetupPrep;
$year = date('Y');
 $version = app_version();
 $siteName = (string) __('app.name');

 if ($hasAssoc) {
     $assocLegal = trim((string) ($branding['legal_name'] ?? ''));
     $assocPlain = assoc_capitalize_name($assocName) . ($assocLegal !== '' ? ' ' . $assocLegal : '');
     $assocPart = trim((string) __('auth.for') . ' ' . $assocPlain);
 } else {
     $assocPart = trim((string) __('auth.for_new_prefix') . (string) __('auth.for_new_highlight') . (string) __('auth.for_new_suffix'));
 }
 $computedTitle = $siteName . ' · ' . $assocPart . ' · © ' . $year . ' · v' . $version;
?>
<!DOCTYPE html>
<html lang="<?= e(app('translator')->getLocale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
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
    <?= view_partial('partials/password_i18n_meta') ?>
    <?= view_partial('partials/confirm_i18n_meta') ?>
    <title><?= e($computedTitle) ?></title>
    <link rel="icon" href="<?= e(socly_icon_url()) ?>" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,560;9..144,700&family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/css/app.css')) ?: time())) ?>">
    <style>:root {
      <?= brand_root_style_decls($branding['primary'] ?? null, $branding['accent'] ?? null) ?>
      --brand-socly: #0B4875;
    }</style>
</head>
<body
    <?php if (!empty($demoLoginNotice)): ?>
    data-demo-login-notice="1"
    data-demo-expires="<?= e((string) ($demoLoginNotice['expires_label'] ?? '')) ?>"
    data-demo-login-notice-text="<?= e(__(!empty($demoLoginNotice['permanent']) ? 'auth.demo_login_notice_permanent' : 'auth.demo_login_notice')) ?>"
    data-demo-login-notice-ok="<?= e(__('auth.demo_login_notice_ok')) ?>"
    <?php endif; ?>
    data-max-upload-bytes="<?= (int) upload_limit_bytes() ?>"
>
<div class="auth-shell">
    <div class="auth-main">
        <aside class="auth-brand">
            <div class="auth-brand-inner">
                <?= socly_mark_img('auth-mark', 'SOCLY', 'light') ?>
                <?php if ($hasAssoc): ?>
                    <?= assoc_logo_img('auth-assoc-logo') ?>
                <?php endif; ?>
                <h1 class="auth-product">
                    <?php if ($hasAssoc): ?>
                        <span class="auth-product-line">
                            <span class="per" data-i18n="auth.for"><?= e(__('auth.for')) ?></span>
                            <?= assoc_lockup_html(['class' => 'assoc-lockup-auth']) ?>
                        </span>
                    <?php else: ?>
                        <span class="auth-product-line">
                            <span class="per" data-i18n="auth.for_new_prefix"><?= e(__('auth.for_new_prefix')) ?></span>
                            <span class="assoc-new" data-i18n="auth.for_new_highlight"><?= e(__('auth.for_new_highlight')) ?></span>
                            <span class="per" data-i18n="auth.for_new_suffix"><?= e(__('auth.for_new_suffix')) ?></span>
                        </span>
                    <?php endif; ?>
                </h1>
                <?php if ($showSetupPrep): ?>
                    <p class="auth-motto" data-i18n="auth.setup_prep_title"><?= e(__('auth.setup_prep_title')) ?></p>
                    <p class="auth-desc auth-setup-prep-lede" data-i18n="auth.setup_prep_lede"><?= e(__('auth.setup_prep_lede')) ?></p>
                <?php else: ?>
                    <p class="auth-motto" data-i18n-html="auth.motto"><?= with_auth_asterisk(e(__('auth.motto'))) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($showSetupPrep): ?>
            <div class="auth-setup-prep" data-auth-setup-prep>
                <p class="auth-setup-prep-ready" data-i18n="auth.setup_prep_ready"><?= e(__('auth.setup_prep_ready')) ?></p>
                <ul class="auth-setup-prep-list">
                    <li data-i18n="auth.setup_prep_item_name"><?= e(__('auth.setup_prep_item_name')) ?></li>
                    <li data-i18n="auth.setup_prep_item_tax"><?= e(__('auth.setup_prep_item_tax')) ?></li>
                    <li data-i18n="auth.setup_prep_item_pec"><?= e(__('auth.setup_prep_item_pec')) ?></li>
                    <li data-i18n="auth.setup_prep_item_seat"><?= e(__('auth.setup_prep_item_seat')) ?></li>
                    <li data-i18n="auth.setup_prep_item_roles"><?= e(__('auth.setup_prep_item_roles')) ?></li>
                </ul>
                <?php if (is_file(code_path('resources/views/auth/extra_setup_cta.php'))): ?>
                    <p class="auth-setup-prep-demo" data-i18n="auth.setup_prep_demo"><?= e(__('auth.setup_prep_demo')) ?></p>
                <?php endif; ?>
            </div>
            <?php elseif ($showNewsWidget): ?>
            <div
                class="auth-news-slot"
                data-auth-news
                data-news-api="<?= e((string) ($newsApiUrl ?? socly_news_api_url())) ?>"
                data-news-unavailable="<?= e(__('auth.news_unavailable')) ?>"
                data-news-error-prefix="<?= e(__('auth.news_error_prefix')) ?>"
                data-news-read-more="<?= e(__('auth.news_read_more')) ?>"
                hidden
            ></div>
            <?php endif; ?>
        </aside>
        <section class="auth-panel">
            <div class="auth-card">
                <?php if ($msg = flash('success')): ?><div class="alert alert-success"><?= e((string)$msg) ?></div><?php endif; ?>
                <?php if ($errors = flash('errors')): ?>
                    <div class="alert alert-error">
                        <?php foreach ((array)$errors as $err): ?><div><?= e(is_array($err)?implode(', ',$err):(string)$err) ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?= $content ?>
            </div>
            <?php if ($showNewsWidget): ?>
            <div
                class="auth-news-slot auth-news-slot--compact"
                data-auth-news
                data-auth-news-compact="1"
                data-news-api="<?= e((string) ($newsApiUrl ?? socly_news_api_url())) ?>"
                data-news-unavailable="<?= e(__('auth.news_unavailable')) ?>"
                data-news-error-prefix="<?= e(__('auth.news_error_prefix')) ?>"
                data-news-read-more="<?= e(__('auth.news_read_more')) ?>"
                data-news-compact-label="<?= e(__('auth.news_compact_label')) ?>"
                data-news-dismiss="<?= e(__('auth.news_dismiss')) ?>"
                hidden
            ></div>
            <?php endif; ?>
        </section>
    </div>
    <dialog class="setup-exit-dialog auth-updates-dialog" data-auth-updates-dialog
        data-i18n-checking="<?= e(__('auth.updates_checking')) ?>"
        data-i18n-none-title="<?= e(__('auth.updates_none_title')) ?>"
        data-i18n-none-text="<?= e(__('auth.updates_none_text')) ?>"
        data-i18n-error-title="<?= e(__('auth.updates_error_title')) ?>"
        data-i18n-error-text="<?= e(__('auth.updates_error_text')) ?>"
        data-i18n-available-title="<?= e(__('updates.available_title')) ?>"
        data-i18n-available-text="<?= e(__('updates.available_text')) ?>"
        data-i18n-notes="<?= e(__('updates.notes')) ?>"
        data-i18n-download="<?= e(__('updates.download')) ?>"
        data-i18n-guide="<?= e(__('updates.guide')) ?>"
        data-i18n-current-label="<?= e(__('updates.current_label')) ?>"
        data-i18n-develop-label="<?= e(__('updates.develop_label')) ?>"
        data-i18n-public-label="<?= e(__('updates.public_label')) ?>"
        data-i18n-remote-label="<?= e(__('updates.remote_label')) ?>"
        data-i18n-commit-label="<?= e(__('updates.commit_label')) ?>"
        data-i18n-commit-develop-label="<?= e(__('updates.commit_develop_label')) ?>"
        data-i18n-released-label="<?= e(__('updates.released_label')) ?>"
        data-i18n-changelog-label="<?= e(__('updates.changelog_label')) ?>"
        data-i18n-changelog-more="<?= e(__('updates.changelog_more')) ?>"
    >
        <div class="setup-exit-shell auth-updates-shell">
            <h2 class="setup-exit-title" data-auth-updates-title></h2>
            <p class="setup-exit-text" data-auth-updates-text></p>
            <dl class="auth-updates-meta" data-auth-updates-meta hidden></dl>
            <div class="setup-exit-actions auth-updates-actions" data-auth-updates-actions hidden></div>
            <div class="setup-exit-actions">
                <button type="button" class="btn" data-auth-updates-close data-i18n="common.cancel"><?= e(__('common.cancel')) ?></button>
            </div>
        </div>
    </dialog>
    <?= view_partial('partials/terms_dialog') ?>
    <footer class="auth-footer">
        <div class="auth-footer-brand">
            <?= socly_word_html('socly-word-footer') ?>
            <?php if ($hasAssoc): ?>
                <span class="auth-footer-assoc">· <span data-i18n="auth.for"><?= e(__('auth.for')) ?></span> <?= assoc_lockup_html(['class' => 'assoc-lockup-footer']) ?></span>
            <?php else: ?>
                <span class="auth-footer-assoc">· <span data-i18n="auth.for_new_prefix"><?= e(__('auth.for_new_prefix')) ?></span><span class="footer-new" data-i18n="auth.for_new_highlight"><?= e(__('auth.for_new_highlight')) ?></span><span data-i18n="auth.for_new_suffix"><?= e(__('auth.for_new_suffix')) ?></span></span>
            <?php endif; ?>
            <span class="auth-footer-meta">· © <?= e($year) ?></span>
            <span class="auth-footer-version">· v<?= e(app_version()) ?></span>
            <span class="auth-footer-sep" aria-hidden="true">·</span>
            <button type="button" class="auth-footer-terms" data-terms-open data-i18n="auth.terms_link"><?= e(__('auth.terms_link')) ?></button>
        </div>
        <?php if (!$showSetupPrep && !is_temporary_instance()): ?>
        <div class="auth-footer-status">
            <button
                type="button"
                class="auth-footer-update"
                data-auth-check-updates
                data-auth-updates-autocheck="1"
                data-updates-endpoint="<?= e(url('/api/updates/check')) ?>"
                data-msg-available="<?= e(__('auth.updates_available_short', ['version' => ':version'])) ?>"
            >
                <span class="auth-footer-update-dot" data-auth-update-dot aria-hidden="true" hidden></span>
                <span data-auth-update-label data-i18n="auth.check_updates"><?= e(__('auth.check_updates')) ?></span>
            </button>
        </div>
        <?php endif; ?>
        <nav class="auth-footer-actions">
            <?= view_partial('partials/report_problem') ?>
            <span data-i18n-html="auth.footer_tagline"><?= credit_line() ?></span>
        </nav>
    </footer>
</div>
<script src="<?= e(asset('js/confirm.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/confirm.js')) ?: time())) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>?v=<?= e((string) (@filemtime(base_path('public/assets/js/app.js')) ?: time())) ?>"></script>
</body>
</html>
