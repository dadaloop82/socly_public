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
 * Add-ons of the stand-alone (desktop) edition: before the built-in server starts, the launcher
 * runs this script to install and update the packages the licence grants — the same engine as the
 * Add-ons page of the app and `bin/addons-update.php` (`AddonManager::autoInstall()`).
 *
 * Only the facts travel back to the launcher: every row is NDJSON with a key of
 * `desktop/translations.php`, so the window shows plain sentences (“Add-on bank_statement updated
 * to 1.7.0”). An installation without a licence key answers `offline` at once and nothing is
 * downloaded; a data folder that has not been configured yet is skipped.
 *
 * Usage: php desktop/addons.php [--data-dir=<path>] [--text]
 * Exit codes: 0 = checked (warnings allowed), 1 = an add-on failed, 2 = bad usage.
 */

require_once __DIR__ . '/support.php';

$dataDir = desktop_default_data_dir();
foreach (array_slice($argv ?? [], 1) as $arg) {
    $arg = (string) $arg;
    if (str_starts_with($arg, '--data-dir=')) {
        $dataDir = rtrim(substr($arg, 11), '/\\');
    } elseif ($arg === '--text' || $arg === '--json' || str_starts_with($arg, '--lang=')) {
        continue;   // rendering mode is handled by desktop_row_emit()
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Usage: php desktop/addons.php [--data-dir=<folder>] [--text]\n");
        exit(0);
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}

$codeRoot = dirname(__DIR__);

// First start: the installer has not created the database yet, there is nothing to update.
$dbFile = $dataDir . '/storage/socly.sqlite';
$ready = is_file($dataDir . '/storage/installed.lock') && is_file($dbFile);
if ($ready) {
    // A touched lock file (or an interrupted installer) leaves a database without tables: the
    // add-on table is the one this script needs, so it decides on its own instead of booting.
    try {
        $pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $ready = (int) $pdo->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'addons'"
        )->fetchColumn() > 0;
        $pdo = null;
    } catch (\Throwable $e) {
        $ready = false;
    }
}
if (!$ready) {
    desktop_row_emit('addon_check', 'ok', ['text' => 'addon_not_ready']);
    exit(0);
}

desktop_row_emit('addon_check', 'run', ['text' => 'addon_checking']);

if (!defined('SOCLY_CODE_PATH')) {
    define('SOCLY_CODE_PATH', $codeRoot);
}
if (!defined('SOCLY_INSTANCE_PATH')) {
    define('SOCLY_INSTANCE_PATH', $dataDir);
}

@set_time_limit(120);

try {
    require $codeRoot . '/vendor/autoload.php';
    $app = require $codeRoot . '/bootstrap/app.php';
    $manager = $app->get(\Socly\Core\Addon\AddonManager::class);
    $installedBefore = count($manager->installed());
    $result = $manager->autoInstall('desktop', true, true);
} catch (\Throwable $e) {
    desktop_row_emit('addon_check', 'warn', [
        'text' => 'addon_error',
        'detail' => $e->getMessage(),
    ]);
    exit(1);
}

$reason = (string) ($result['reason'] ?? '');
if ($reason === 'offline') {
    // No licence key: with no add-on installed this is simply the base edition, not a warning.
    desktop_row_emit('addon_check', $installedBefore > 0 ? 'warn' : 'ok', [
        'text' => $installedBefore > 0 ? 'addon_offline' : 'addon_none',
    ]);
    exit(0);
}

$updated = 0;
$failed = 0;
foreach (is_array($result['installed'] ?? null) ? $result['installed'] : [] as $row) {
    $id = (string) ($row['id'] ?? '');
    $from = (string) ($row['from'] ?? '');
    $to = (string) ($row['to'] ?? '');
    desktop_row_emit('addon_install', 'ok', [
        'text' => $from !== '' ? 'addon_updated' : 'addon_installed',
        'params' => ['id' => $id, 'version' => $to],
    ]);
    $updated++;
}
foreach (is_array($result['pending'] ?? null) ? $result['pending'] : [] as $row) {
    desktop_row_emit('addon_install', 'warn', [
        'text' => 'addon_pending',
        'params' => ['id' => (string) ($row['id'] ?? ''), 'min' => (string) ($row['min_core'] ?? '')],
    ]);
}
foreach (is_array($result['errors'] ?? null) ? $result['errors'] : [] as $error) {
    desktop_row_emit('addon_install', 'warn', [
        'text' => 'addon_failed',
        'params' => ['id' => (string) strstr((string) $error, ':', true)],
        'detail' => (string) $error,
    ]);
    $failed++;
}
if ($updated === 0 && $failed === 0 && ($result['pending'] ?? []) === []) {
    desktop_row_emit('addon_check', 'ok', [
        'text' => $installedBefore > 0 ? 'addon_uptodate' : 'addon_none',
    ]);
}

exit($failed === 0 ? 0 : 1);
