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
 * Usage: php desktop/instance.php [--data-dir=<path>] [--port=8080] [--json|--text] [--force]
 * Exit codes: 0 = ready, 1 = refused/failed, 2 = bad usage.
 *
 * Plain PHP, no vendor/ dependency (it runs before the app is known to work).
 */

const INSTANCE_DIRS = ['', '/storage', '/storage/logs', '/storage/cache', '/storage/sessions', '/storage/uploads'];

/** @return array{data_dir:string,port:int,json:bool,force:bool} */
function instance_options(array $argv): array
{
    $home = getenv('HOME') ?: getenv('USERPROFILE') ?: sys_get_temp_dir();
    if (PHP_OS_FAMILY === 'Windows') {
        $default = (getenv('APPDATA') ?: $home) . DIRECTORY_SEPARATOR . 'Socly';
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        $default = $home . '/Library/Application Support/Socly';
    } else {
        $default = (getenv('XDG_DATA_HOME') ?: $home . '/.local/share') . '/socly';
    }
    $opts = ['data_dir' => $default, 'port' => 8080, 'json' => false, 'force' => false];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $opts['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--port=')) {
            $opts['port'] = max(1, min(65535, (int) substr($arg, 7)));
        } elseif ($arg === '--json') {
            $opts['json'] = true;
        } elseif ($arg === '--text') {
            $opts['json'] = false;
        } elseif ($arg === '--force') {
            $opts['force'] = true;
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, "Usage: php desktop/instance.php [--data-dir=<path>] [--port=8080] [--json|--text] [--force]\n");
            exit(0);
        } else {
            fwrite(STDERR, "Unknown option: {$arg}\n");
            exit(2);
        }
    }
    return $opts;
}

function instance_emit(string $step, string $status, string $detail, bool $json): void
{
    if ($json) {
        fwrite(STDOUT, json_encode(
            ['step' => $step, 'status' => $status, 'detail' => $detail],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . "\n");
        return;
    }
    fwrite(STDOUT, sprintf("[%-4s] %-8s %s\n", strtoupper($status), $step, $detail));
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
        $failed = $dir . ' (not writable)';
        break;
    }
}
if ($failed !== '') {
    instance_emit('folders', 'fail', $failed, $opts['json']);
    exit(1);
}
instance_emit('folders', 'ok', $dataDir, $opts['json']);

// 2. .env ---------------------------------------------------------------------------------------
$existing = instance_read_env($envPath);
$driver = strtolower(trim((string) ($existing['DB_DRIVER'] ?? '')));
if ($driver === 'mysql' && !$opts['force']) {
    instance_emit(
        'env',
        'fail',
        'existing .env is a hosted (MySQL) instance: refusing to rewrite it (use --force to override)',
        $opts['json']
    );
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
// Desktop build: a new version arrives as a new installer, not as a `git pull`.
$env['UPDATE_ENABLED'] = 'false';
$env['UPDATE_DISABLED'] = 'true';
$env['UPDATE_NOTIFY'] = (string) ($existing['UPDATE_NOTIFY'] ?? 'true');
// No maintenance super-admin credential in a single-operator local instance.
$env['SOCLY_DISABLE_PLATFORM_MASTER'] = 'true';

if (!instance_write_env($envPath, $env)) {
    instance_emit('env', 'fail', 'cannot write ' . $envPath, $opts['json']);
    exit(1);
}
instance_emit('env', 'ok', $envPath, $opts['json']);
instance_emit('key', 'ok', $keyGenerated ? 'APP_KEY generated' : 'APP_KEY kept', $opts['json']);
exit(0);
