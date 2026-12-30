#!/usr/bin/env php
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


declare(strict_types=1);

/**
 * Wording of the stand-alone (desktop) scripts: the launcher terminal output is the only place
 * where the operator reads what is happening.
 *
 * English only, on purpose: the terminal window is the same on Windows, Linux and macOS, and the
 * same sentences must appear on every machine (the application itself speaks the operator's
 * language). Plain words only — no PHP versions, paths, ports or file sizes a normal user cannot
 * read: the technical facts travel in the report the launcher sends to socly.it.
 *
 * Placeholders use `:name` (see `desktop_t()` in `support.php`).
 *
 * @return array<string, array<string, string>>
 */

return [
    'en' => [
        // banner --------------------------------------------------------------------------------
        'title' => 'Socly Desktop :version',
        'banner_website' => 'Website  https://socly.it',
        'banner_repo' => 'Source   https://github.com/dadaloop82/socly_public',
        'code_ota' => 'Running :version (installed by the automatic update, program :program)',
        // sections ------------------------------------------------------------------------------
        'sec_update' => 'Updates',
        'sec_checks' => 'Checks',
        'sec_instance' => 'Your data',
        'sec_addons' => 'Add-ons',
        'sec_run' => 'Start',
        // step labels ---------------------------------------------------------------------------
        'step_php_runtime' => 'Built-in engine',
        'step_code_files' => 'Socly files',
        'step_data_dir' => 'Data folder',
        'step_database' => 'Database',
        'step_local_port' => 'Local connection',
        'step_instance_lock' => 'Single window',
        'step_internet' => 'Internet connection',
        'step_socly_site' => 'Socly website',
        'step_network_features' => 'Online features',
        'step_ready' => 'Result',
        'step_folders' => 'Data folder',
        'step_env' => 'Settings',
        'step_key' => 'Security key',
        'step_instance' => 'Your data',
        'step_launch' => 'Start',
        'step_cleanup' => 'Previous session',
        'step_backup' => 'Backup',
        'step_update_check' => 'Updates',
        'step_update_download' => 'Download',
        'step_update_verify' => 'Verification',
        'step_update_install' => 'Installation',
        'step_addon_check' => 'Add-ons',
        'step_addon_install' => 'Add-ons',
        'step_report' => 'Error report',
        // checks --------------------------------------------------------------------------------
        'php_too_old' => 'Socly needs a newer engine (PHP :min or later). Please reinstall Socly.',
        'php_missing' => 'Some parts of Socly are missing (:list). Please reinstall Socly.',
        'php_optional' => 'Some optional features are not available (:list): Socly works without them.',
        'code_detail' => 'Socly :version',
        'code_missing' => 'Some Socly files are missing. Please reinstall Socly.',
        'data_detail' => ':free MB free',
        'data_low_space' => 'Less than :min MB free: Socly needs space for your data.',
        'data_not_writable' => 'Socly cannot write to its data folder.',
        'data_cannot_create' => 'Socly cannot create its data folder.',
        'db_new' => 'New database: Socly creates it on first start',
        'db_detail' => ':pending update(s) to apply',
        'db_integrity' => 'The database file is damaged. Restore the newest backup and start Socly again.',
        'db_newer' => 'This data was saved by a newer version of Socly',
        'db_cannot_open' => 'Socly cannot open its database. Restore the newest backup and start Socly again.',
        'port_free' => 'Ready',
        'port_busy' => 'Another program is using the local connection',
        'port_reuse' => 'Socly is already answering on this computer: reusing it',
        'port_exhausted' => 'No free local connection between :from and :to',
        'lock_free' => 'Ready',
        'lock_mine' => 'Ready',
        'lock_other' => 'Socly is already open in another window',
        'lock_error' => 'Socly cannot check whether it is already open',
        'net_ok' => 'Connected',
        'net_offline' => 'No internet connection: Socly works offline too',
        'site_ok' => 'socly.it is reachable',
        'site_fail' => 'socly.it is not reachable right now',
        'site_skipped' => 'Not checked: no internet connection',
        'net_features_online' => 'Updates, e-mail and online lookups are available',
        'net_features_offline' => 'Updates, e-mail and online lookups are not available; everything else works',
        'ready_all' => 'All checks passed',
        'ready_warn' => 'Ready, with :count warning(s)',
        'ready_fail' => ':count problem(s) found: Socly did not start',
        // data folder / settings ----------------------------------------------------------------
        'inst_env_hosted' => 'This data folder belongs to a server installation: Socly leaves it alone',
        'inst_env_written' => 'Saved',
        'inst_key_new' => 'Ready',
        'inst_key_kept' => 'Ready',
        'inst_env_fail' => 'Socly cannot save its settings in the data folder',
        'inst_dir_fail' => 'The data folder cannot be used',
        'inst_dir_detail' => 'Ready',
        // updates -------------------------------------------------------------------------------
        'upd_checking' => 'Looking for a new version of Socly…',
        'upd_uptodate' => 'Socly :version is the latest version',
        'upd_available' => 'Version :version is available (installed: :current)',
        'upd_reinstall' => 'Installing version :version again',
        'upd_disabled' => 'Update check skipped',
        'upd_failed' => 'The update check did not work: Socly tries again on the next start',
        'upd_manifest_bad' => 'The update information could not be read',
        'upd_no_asset' => 'No package available for this computer',
        'upd_downloading' => 'Downloading Socly :version (:size MB)…',
        'upd_downloaded' => 'Downloaded (:size MB in :sec s)',
        'upd_cached' => 'Already downloaded',
        'upd_download_failed' => 'The download did not complete',
        'upd_verified' => 'Download verified',
        'upd_verify_failed' => 'The downloaded file is damaged and was deleted: try again',
        'upd_sign_bad' => 'The update could not be verified, so it was not installed',
        'upd_no_space' => 'Not enough disk space: :need MB needed, :free MB free',
        'upd_installed' => 'Socly :version installed: it starts with this version',
        'upd_install_failed' => 'The update could not be installed',
        'upd_rollback' => 'Version :version did not start: Socly goes back to :fallback',
        'upd_kept' => 'Version :version did not start: :fallback stays active',
        'upd_manual_only' => 'Automatic updates are turned off: install version :version by hand from the releases page',
        'upd_usage' => 'Usage: php desktop/update.php [--check] [--no-install] [--force] [--data-dir=<folder>] [--text]',
        // add-ons -------------------------------------------------------------------------------
        'addon_checking' => 'Looking for add-on updates…',
        'addon_none' => 'No add-ons installed',
        'addon_uptodate' => 'All add-ons are up to date',
        'addon_offline' => 'No add-on licence: add-ons are not updated automatically',
        'addon_not_ready' => 'Socly is not configured yet: add-ons are checked from the next start',
        'addon_updated' => 'Add-on :id updated to :version',
        'addon_installed' => 'Add-on :id :version installed',
        'addon_failed' => 'Add-on :id could not be updated',
        'addon_error' => 'The add-ons could not be checked: Socly starts anyway',
        'addon_pending' => 'Add-on :id needs a newer version of Socly (:min)',
        // launcher ------------------------------------------------------------------------------
        'launch_already_browser' => 'Socly is already running: opening it in your browser',
        'launch_already' => 'Socly is already running: :url',
        'launch_opening' => 'Opening Socly in your browser…',
        'launch_browser_failed' => 'Open this address in your browser: :url',
        'launch_running' => 'Socly is running: :url',
        'launch_keepalive' => 'Press Ctrl+C (or close this window) to stop it.',
        'launch_stopping' => 'Stopping Socly…',
        'launch_stopped' => 'Socly stopped.',
        'launch_server_failed' => 'Socly could not start: the details were written to the log file',
        'launch_preflight_failed' => 'Socly did not start: solve the problems listed above and try again.',
        'launch_instance_failed' => 'Socly did not start: its data folder is not ready.',
        'launch_orphan' => 'Closing a Socly window left open by the previous start',
        'launch_backup_done' => 'Saved (:file)',
        'launch_backup_failed' => 'The backup did not work: Socly starts anyway',
        'launch_backup_skipped' => 'A backup from the last day is already saved (:file)',
        'launch_usage' => 'Usage: socly [--data-dir=<folder>] [--port=8080] [--no-browser] [--no-update] [--no-report] [--force] [--url] [--stop]',
        'launch_locked' => 'Another Socly window is already using this data folder',
        'launch_no_url' => 'Socly is not running',
        'launch_no_data_dir' => 'Socly cannot create its data folder',
        // what to do after a failure ------------------------------------------------------------
        'hint_default' => 'Send us the report below: the Socly team will look into it.',
        'hint_php_runtime' => 'Please reinstall Socly.',
        'hint_code_files' => 'Please reinstall Socly: some program files are missing.',
        'hint_data_dir' => 'Check that your user can write in the data folder.',
        'hint_folders' => 'Check that your user can write in the data folder.',
        'hint_database' => 'Restore the newest file of the backups folder, then start Socly again.',
        'hint_local_port' => 'Close the other program that is using the local connection, then start Socly again.',
        // error report --------------------------------------------------------------------------
        'report_sending' => 'Sending the error report to the Socly team…',
        'report_sent' => 'Error report sent: the Socly team will look into it',
        'report_sent_url' => 'Error report sent: :url',
        'report_failed' => 'The error report could not be sent (no internet connection)',
    ],
];
