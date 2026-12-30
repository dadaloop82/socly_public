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
 * Pre-flight checks for the stand-alone (desktop) edition.
 *
 * The launcher runs this script with the bundled PHP *before* starting the built-in web server,
 * so the operator sees a progress list instead of a blank browser page when something is wrong.
 * Every step is emitted as its own line as soon as it finishes (the launcher renders the bar):
 *
 *   {"step":"database","status":"ok","text":"db_detail","params":{"size":42,"pending":0},"ms":12}
 *
 * Status values: `ok`, `warn` (the app still starts, a feature is limited), `fail` (do not start).
 * The step ids are stable and machine-readable: the wording (`text` + `params`) is a key of
 * `translations.php` (English, one table for every OS), so the launcher prints plain sentences.
 *
 * Usage:
 *   php desktop/preloader.php [--data-dir=<path>] [--port=8080] [--timeout=2] [--lang=xx]
 *                             [--lock-held] [--json|--text]
 * Exit codes: 0 = ready (warnings allowed), 1 = blocked, 2 = bad usage.
 *
 * No dependency on vendor/ or on the app bootstrap: the preloader must be able to report a
 * broken installation, so it only uses plain PHP + PDO.
 */

require_once __DIR__ . '/support.php';

const PRELOADER_MIN_PHP = '8.2.0';
const PRELOADER_REQUIRED_EXT = ['pdo_sqlite', 'mbstring', 'openssl', 'json', 'fileinfo'];
/**
 * Optional extensions: the app guards every use with `class_exists()`, so a missing one only
 * limits a feature (dates fall back to the plain formatter without `intl`, and Ed25519 checks
 * work through `paragonie/sodium_compat` when `sodium` is not in the runtime). `pdo_sqlite` is
 * not in this list: without it — and without PDO::sqliteCreateFunction() — the app cannot run.
 */
const PRELOADER_RECOMMENDED_EXT = ['curl', 'zip', 'gd', 'xml', 'bcmath'];
const PRELOADER_MIN_FREE_BYTES = 200 * 1024 * 1024;
const PRELOADER_DEFAULT_PORT = 8080;
const PRELOADER_NET_HOSTS = ['github.com', '1.1.1.1'];
const PRELOADER_SITE_URL = 'https://socly.it/';

/**
 * Is the extension usable? `pdo_sqlite` is checked by behaviour, not by module name: some static
 * builds register the driver without an extension of that name, so `extension_loaded()` alone
 * would block a good bundle.
 */
function preloader_has_ext(string $ext): bool
{
    if ($ext === 'pdo_sqlite') {
        return preloader_sqlite_usable();   // always probed: the module name proves nothing
    }
    return extension_loaded($ext);
}

/**
 * SQLite is usable when PDO opens a database **and** accepts `sqliteCreateFunction()`: the app
 * registers its MySQL-compatible functions on the connection (`Socly\Core\SqliteFunctions`,
 * deterministic flag included). The call is the check — on PHP 8 the driver methods are not in
 * `method_exists()` (they go through `PDO::__call`), so asking method_exists() would reject good
 * runtimes — and Swoole's SQLite hook, bundled by the static-php-cli `bulk` flavour, throws
 * "Call to undefined method PDO::sqliteCreateFunction()": every page answered 500 (desktop
 * 1.17.29 … 1.17.37). Such a runtime is reported here, before the server starts.
 */
function preloader_sqlite_usable(): bool
{
    try {
        if (!class_exists(PDO::class) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return false;
        }
        if (!defined('PDO::SQLITE_DETERMINISTIC')) {
            return false;
        }
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->sqliteCreateFunction('SOCLY_PROBE', static fn (): string => 'ok', 0, PDO::SQLITE_DETERMINISTIC);

        return (string) $pdo->query('SELECT SOCLY_PROBE()')->fetchColumn() === 'ok';
    } catch (\Throwable) {
        return false;
    }
}

/** @return array{data_dir:string,port:int,timeout:float,lock_held:bool} */
function preloader_options(array $argv): array
{
    $out = [
        'data_dir' => desktop_default_data_dir(),
        'port' => PRELOADER_DEFAULT_PORT,
        'timeout' => 2.0,
        'lock_held' => false,
    ];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $out['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--port=')) {
            $out['port'] = (int) substr($arg, 7);
        } elseif (str_starts_with($arg, '--timeout=')) {
            $out['timeout'] = max(0.2, (float) substr($arg, 10));
        } elseif (str_starts_with($arg, '--lang=')) {
            desktop_lang(substr($arg, 7));
        } elseif ($arg === '--lock-held') {
            $out['lock_held'] = true;   // the launcher already owns the instance lock
        } elseif ($arg === '--text' || $arg === '--json') {
            continue;                   // handled by desktop_row_emit()
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, "Usage: php desktop/preloader.php [--data-dir=<path>] [--port=8080] [--lang=xx] [--lock-held] [--text]\n");
            exit(0);
        } else {
            fwrite(STDERR, "Unknown option: {$arg}\n");
            exit(2);
        }
    }
    if ($out['port'] < 1 || $out['port'] > 65535) {
        $out['port'] = PRELOADER_DEFAULT_PORT;
    }
    return $out;
}

/** TCP probe: [reachable, milliseconds]. */
function preloader_tcp(string $host, int $port, float $timeout): array
{
    $errno = 0;
    $errstr = '';
    $started = microtime(true);
    set_error_handler(static fn (): bool => true);
    $socket = stream_socket_client(sprintf('tcp://%s:%d', $host, $port), $errno, $errstr, $timeout);
    restore_error_handler();
    $ms = (int) round((microtime(true) - $started) * 1000);
    if (is_resource($socket)) {
        fclose($socket);
        return [true, $ms];
    }
    return [false, $ms];
}

/** @return array{ok:bool,code:?int,ms:int,error:string} */
function preloader_https(string $url, float $timeout): array
{
    $started = microtime(true);
    $response = desktop_http($url, $timeout, true);
    $ms = (int) round((microtime(true) - $started) * 1000);
    $code = $response['status'];
    if ($code !== null && $code > 0) {
        return ['ok' => true, 'code' => $code, 'ms' => $ms, 'error' => ''];
    }
    return [
        'ok' => false,
        'code' => $code,
        'ms' => $ms,
        'error' => $response['error'] !== '' ? $response['error'] : 'no response',
    ];
}

/** @return array{0:bool,1:string} free, reason */
function preloader_port_free(int $port): array
{
    $errno = 0;
    $errstr = '';
    set_error_handler(static fn (): bool => true);
    $server = stream_socket_server(sprintf('tcp://127.0.0.1:%d', $port), $errno, $errstr);
    restore_error_handler();
    if (is_resource($server)) {
        fclose($server);
        return [true, ''];
    }
    return [false, $errstr !== '' ? $errstr : 'in use'];
}

// ---------------------------------------------------------------------------------------------
// Steps
// ---------------------------------------------------------------------------------------------

$opt = preloader_options($argv);
$codeRoot = dirname(__DIR__);
$failures = 0;
$warnings = 0;
$online = false;

/**
 * One row. `$text` is a key of `desktop/translations.php` (plain words, no technical detail) or
 * `null` for a check that simply passed: the launcher then prints `OK  <label>`.
 *
 * @param array<string, string|int|float> $params
 */
$emit = static function (string $step, string $status, ?string $text, array $params, float $started)
    use (&$failures, &$warnings): void {
    $fields = $text === null ? [] : ['text' => $text, 'params' => $params];
    desktop_row_emit($step, $status, $fields, (microtime(true) - $started) * 1000);
    if ($status === 'fail') {
        $failures++;
    } elseif ($status === 'warn') {
        $warnings++;
    }
};

// 1. runtime ------------------------------------------------------------------------------------
$started = microtime(true);
$missing = array_values(array_filter(PRELOADER_REQUIRED_EXT, static fn (string $e): bool => !preloader_has_ext($e)));
$optional = array_values(array_filter(PRELOADER_RECOMMENDED_EXT, static fn (string $e): bool => !preloader_has_ext($e)));
if (version_compare(PHP_VERSION, PRELOADER_MIN_PHP, '<')) {
    $emit('php_runtime', 'fail', 'php_too_old', ['min' => PRELOADER_MIN_PHP], $started);
} elseif ($missing !== []) {
    $emit('php_runtime', 'fail', 'php_missing', ['list' => implode(', ', $missing)], $started);
} else {
    // A clean pass: the version facts are not something a normal user can read (and the launcher
    // puts them in the error report, where they belong).
    $emit('php_runtime', 'ok', null, [], $started);
    if ($optional !== []) {
        $emit('php_runtime', 'warn', 'php_optional', ['list' => implode(', ', $optional)], $started);
    }
}

// 2. installation files -------------------------------------------------------------------------
$started = microtime(true);
$requiredFiles = [
    $codeRoot . '/bootstrap/app.php',
    $codeRoot . '/bootstrap/routes.php',
    $codeRoot . '/public/index.php',
    $codeRoot . '/database/migrations_sqlite',
];
$missingFiles = array_values(array_filter($requiredFiles, static fn (string $p): bool => !file_exists($p)));
$mirrorCount = count(glob($codeRoot . '/database/migrations_sqlite/*.sql') ?: []);
$version = desktop_version_of($codeRoot);
if ($missingFiles === [] && $mirrorCount > 0) {
    $emit('code_files', 'ok', 'code_detail', ['version' => $version, 'count' => $mirrorCount], $started);
} else {
    $emit('code_files', 'fail', 'code_missing', ['list' => implode(', ', $missingFiles) ?: 'database/migrations_sqlite'], $started);
}

// 3. data folder --------------------------------------------------------------------------------
$started = microtime(true);
$dataDir = $opt['data_dir'];
$dirs = [
    $dataDir,
    $dataDir . '/run',
    $dataDir . '/storage',
    $dataDir . '/storage/logs',
    $dataDir . '/storage/cache',
    $dataDir . '/storage/sessions',
    $dataDir . '/storage/uploads',
    $dataDir . '/storage/backups',
];
$createFailed = '';
foreach ($dirs as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        $createFailed = $dir;
        break;
    }
}
$probe = $dataDir . '/storage/.preloader-probe';
$notWritable = '';
if ($createFailed === '') {
    if (file_put_contents($probe, 'ok') === false || file_get_contents($probe) !== 'ok') {
        $notWritable = $dataDir;
    }
    if (is_file($probe)) {
        unlink($probe);
    }
}
$freeBytes = (float) (disk_free_space($dataDir) ?: 0);
$freeMb = (int) round($freeBytes / 1048576);
$minFreeMb = (int) (PRELOADER_MIN_FREE_BYTES / 1048576);
if ($createFailed !== '') {
    $emit('data_dir', 'fail', 'data_cannot_create', [], $started);
} elseif ($notWritable !== '') {
    $emit('data_dir', 'fail', 'data_not_writable', [], $started);
} else {
    $emit('data_dir', 'ok', 'data_detail', ['free' => $freeMb], $started);
    if ($freeBytes > 0 && $freeBytes < PRELOADER_MIN_FREE_BYTES) {
        $emit('data_dir', 'warn', 'data_low_space', ['min' => $minFreeMb], $started);
    }
}


// 4. database -----------------------------------------------------------------------------------
$started = microtime(true);
$dbFile = $dataDir . '/storage/socly.sqlite';
if (!is_file($dbFile)) {
    $emit('database', 'ok', 'db_new', [], $started);
} else {
    try {
        $pdo = new PDO('sqlite:' . $dbFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $check = strtolower((string) $pdo->query('PRAGMA quick_check')->fetchColumn());
        // The wizard creates the schema: a file that exists but has no `migrations` table yet is a
        // fresh instance, not a broken one.
        $hasTable = (int) $pdo->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'migrations'"
        )->fetchColumn() > 0;
        $applied = $hasTable ? (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn() : 0;
        $pending = max(0, $mirrorCount - $applied);
        $pdo = null;
        if ($check !== 'ok') {
            $emit('database', 'fail', 'db_integrity', [], $started);
        } elseif ($applied === 0) {
            $emit('database', 'ok', 'db_new', [], $started);
        } else {
            $emit('database', 'ok', 'db_detail', ['pending' => $pending], $started);
            if ($applied > $mirrorCount) {
                $emit('database', 'warn', 'db_newer', [], $started);
            }
        }
    } catch (\Throwable $e) {
        $emit('database', 'fail', 'db_cannot_open', [], $started);
    }
}

// 5. local port ---------------------------------------------------------------------------------
$started = microtime(true);
$port = (int) $opt['port'];
[$free, $reason] = preloader_port_free($port);
if ($free) {
    $emit('local_port', 'ok', 'port_free', ['port' => $port], $started);
} elseif (desktop_socly_on_port($port, $opt['timeout'])) {
    $emit('local_port', 'ok', 'port_reuse', ['port' => $port], $started);
} else {
    $emit('local_port', 'fail', 'port_busy', ['port' => $port, 'reason' => $reason], $started);
}

// 6. single instance ----------------------------------------------------------------------------
$started = microtime(true);
if ($opt['lock_held']) {
    $emit('instance_lock', 'ok', 'lock_mine', [], $started);
} else {
    $lockFile = $dataDir . '/run/socly.lock';
    $handle = desktop_lock_try($lockFile);
    if ($handle === false) {
        $pid = desktop_lock_pid($lockFile);
        if ($pid > 0) {
            $emit('instance_lock', 'warn', 'lock_other', ['pid' => $pid], $started);
        } else {
            $emit('instance_lock', 'warn', 'lock_error', ['path' => $lockFile], $started);
        }
    } else {
        fclose($handle);
        $emit('instance_lock', 'ok', 'lock_free', [], $started);
    }
}

// 7. internet -----------------------------------------------------------------------------------
$started = microtime(true);
$netMs = 0;
foreach (PRELOADER_NET_HOSTS as $host) {
    [$reachable, $ms] = preloader_tcp($host, 443, $opt['timeout']);
    $netMs = $ms;
    if ($reachable) {
        $online = true;
        break;
    }
}
if ($online) {
    $emit('internet', 'ok', 'net_ok', ['ms' => $netMs], $started);
} else {
    $emit('internet', 'warn', 'net_offline', [], $started);
}

// 8. socly.it -----------------------------------------------------------------------------------
$started = microtime(true);
if (!$online) {
    $emit('socly_site', 'warn', 'site_skipped', [], $started);
} else {
    $site = preloader_https(PRELOADER_SITE_URL, $opt['timeout']);
    if ($site['ok']) {
        $emit('socly_site', 'ok', 'site_ok', ['code' => (int) $site['code'], 'ms' => $site['ms']], $started);
    } else {
        $emit('socly_site', 'warn', 'site_fail', ['error' => $site['error']], $started);
    }
}

// 9. what stays available -----------------------------------------------------------------------
$started = microtime(true);
$emit(
    'network_features',
    $online ? 'ok' : 'warn',
    $online ? 'net_features_online' : 'net_features_offline',
    [],
    $started
);

// verdict ---------------------------------------------------------------------------------------
if ($failures > 0) {
    $emit('ready', 'fail', 'ready_fail', ['count' => $failures], microtime(true));
} elseif ($warnings > 0) {
    $emit('ready', 'warn', 'ready_warn', ['count' => $warnings], microtime(true));
} else {
    $emit('ready', 'ok', 'ready_all', [], microtime(true));
}

exit($failures === 0 ? 0 : 1);
