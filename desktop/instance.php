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
 * Prepares the per-user instance folder of the stand-alone (desktop) edition.
 *
 * Runs right after `desktop/preloader.php` and before the built-in web server: it creates the
 * folder tree and writes `<instance>/.env` for the SQLite edition (no credentials, no MySQL).
 * Idempotent: an existing `.env` keeps its APP_KEY and is only topped up with the keys the
 * launcher knows (port, database path). A hosted `.env` (DB_DRIVER=mysql) is never touched.
 *
 * Usage: php desktop/instance.php [--data-dir=<path>] [--port=8080] [--lang=it|de|en] [--text] [--force]
 * Exit codes: 0 = ready, 1 = refused/failed, 2 = bad usage.
 *
 * Rows are printed as NDJSON on STDOUT (step id + translation key) and rendered by the launcher;
 * with `--text` the same rows are printed for a human.
 *
 * Plain PHP, no vendor/ dependency (it runs before the app is known to work).
 */

require_once __DIR__ . '/support.php';

const INSTANCE_DIRS = ['', '/storage', '/storage/logs', '/storage/cache', '/storage/sessions', '/storage/uploads'];

/** @return array{data_dir:string,port:int,force:bool} */
function instance_options(array $argv): array
{
    $opts = ['data_dir' => desktop_default_data_dir(), 'port' => 8080, 'force' => false];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $opts['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--port=')) {
            $opts['port'] = max(1, min(65535, (int) substr($arg, 7)));
        } elseif (str_starts_with($arg, '--lang=')) {
            desktop_lang(substr($arg, 7));
        } elseif ($arg === '--force') {
            $opts['force'] = true;
        } elseif ($arg === '--json' || $arg === '--text') {
            continue;   // both are handled by desktop_row_emit()
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, "Usage: php desktop/instance.php [--data-dir=<path>] [--port=8080] [--lang=xx] [--text] [--force]\n");
            exit(0);
        } else {
            fwrite(STDERR, "Unknown option: {$arg}\n");
            exit(2);
        }
    }
    return $opts;
}

/** @return array<string, string> */
function instance_read_env(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $out = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $value = trim($value);
        if (strlen($value) > 1 && $value[0] === '"' && $value[strlen($value) - 1] === '"') {
            $value = str_replace(['\"', '\\\\'], ['"', '\\'], substr($value, 1, -1));
        } elseif (strlen($value) > 1 && $value[0] === "'" && $value[strlen($value) - 1] === "'") {
            $value = substr($value, 1, -1);
        }
        $out[trim($key)] = $value;
    }
    return $out;
}

/** @param array<string, string> $pairs */
function instance_write_env(string $path, array $pairs): bool
{
    $lines = [
        '# Socly — stand-alone (desktop) edition. Written by the launcher, safe to edit.',
        '# This instance uses a local SQLite file: no server, no credentials.',
        '',
    ];
    foreach ($pairs as $key => $value) {
        $escaped = $value;
        if ($escaped !== '' && preg_match('/[\s#"\'\\\\$]/', $escaped) === 1) {
            $escaped = '"' . str_replace(['\\', '"', '$'], ['\\\\', '\"', '\$'], $escaped) . '"';
        }
        $lines[] = $key . '=' . $escaped;
    }
    $tmp = $path . '.tmp';
    if (file_put_contents($tmp, implode("\n", $lines) . "\n") === false) {
        return false;
    }
    return rename($tmp, $path);
}

$opts = instance_options($argv);
$dataDir = $opts['data_dir'];
$envPath = $dataDir . '/.env';
$dbPath = $dataDir . '/storage/socly.sqlite';

// 1. folders ------------------------------------------------------------------------------------
$failed = '';
foreach (INSTANCE_DIRS as $sub) {
    $dir = $dataDir . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        $failed = $dir;
        break;
    }
    if (!is_writable($dir)) {
        $failed = $dir;
        break;
    }
}
if ($failed !== '') {
    desktop_row_emit('folders', 'fail', ['text' => 'inst_dir_fail', 'params' => ['path' => $failed]]);
    exit(1);
}
desktop_row_emit('folders', 'ok', ['detail' => $dataDir]);

// 2. .env ---------------------------------------------------------------------------------------
$existing = instance_read_env($envPath);
$driver = strtolower(trim((string) ($existing['DB_DRIVER'] ?? '')));
if ($driver === 'mysql' && !$opts['force']) {
    desktop_row_emit('env', 'fail', ['text' => 'inst_env_hosted']);
    exit(1);
}

$appKey = (string) ($existing['APP_KEY'] ?? '');
$keyGenerated = false;
if ($appKey === '' || strlen($appKey) < 20) {
    $appKey = 'base64:' . base64_encode(random_bytes(32));
    $keyGenerated = true;
}

$env = $existing;
$env['APP_NAME'] = (string) ($existing['APP_NAME'] ?? 'Socly');
$env['APP_ENV'] = (string) ($existing['APP_ENV'] ?? 'production');
$env['APP_DEBUG'] = (string) ($existing['APP_DEBUG'] ?? 'false');
$env['APP_URL'] = 'http://127.0.0.1:' . $opts['port'];
$env['APP_KEY'] = $appKey;
$env['APP_LOCALE'] = (string) ($existing['APP_LOCALE'] ?? 'it');
$env['SESSION_LIFETIME'] = (string) ($existing['SESSION_LIFETIME'] ?? '120');
$env['DB_DRIVER'] = 'sqlite';
$env['DB_SQLITE_PATH'] = $dbPath;
// Desktop channel: no `git pull` and no in-app installer. New code arrives from
// `desktop/update.php` (release assets) and is activated by the launcher; the in-app banner reads
// the release information the launcher caches instead of the hosted manifest.
$env['UPDATE_ENABLED'] = 'false';
$env['UPDATE_DISABLED'] = 'true';
$env['UPDATE_NOTIFY'] = (string) ($existing['UPDATE_NOTIFY'] ?? 'true');
$env['UPDATE_CHANNEL'] = 'desktop';
$env['SOCLY_DESKTOP_CHANNEL'] = '1';
$env['SOCLY_DESKTOP_UPDATE_STATE'] = $dataDir . '/update/release.json';
// No maintenance super-admin credential in a single-operator local instance.
$env['SOCLY_DISABLE_PLATFORM_MASTER'] = 'true';

if (!instance_write_env($envPath, $env)) {
    desktop_row_emit('env', 'fail', ['text' => 'inst_env_fail', 'params' => ['path' => $envPath]]);
    exit(1);
}
desktop_row_emit('env', 'ok', ['text' => 'inst_env_written', 'params' => ['path' => $envPath]]);
desktop_row_emit('key', 'ok', ['text' => $keyGenerated ? 'inst_key_new' : 'inst_key_kept']);
exit(0);
