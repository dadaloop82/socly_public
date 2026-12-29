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
 *   {"step":"database","status":"ok","detail":"socly.sqlite 42 KB, 0 pending migrations","ms":12}
 *
 * Status values: `ok`, `warn` (the app still starts, a feature is limited), `fail` (do not start).
 * The step ids are stable and machine-readable: the launcher owns the localized wording.
 *
 * Usage:
 *   php desktop/preloader.php [--data-dir=<path>] [--port=8080] [--json|--text] [--timeout=2]
 * Exit codes: 0 = ready (warnings allowed), 1 = blocked, 2 = bad usage.
 *
 * No dependency on vendor/ or on the app bootstrap: the preloader must be able to report a
 * broken installation, so it only uses plain PHP + PDO.
 */

const PRELOADER_MIN_PHP = '8.2.0';
const PRELOADER_REQUIRED_EXT = ['pdo_sqlite', 'mbstring', 'openssl', 'json', 'fileinfo'];
const PRELOADER_RECOMMENDED_EXT = ['curl', 'intl', 'zip', 'gd', 'xml', 'bcmath'];
const PRELOADER_MIN_FREE_BYTES = 200 * 1024 * 1024;
const PRELOADER_DEFAULT_PORT = 8080;
const PRELOADER_NET_HOSTS = ['1.1.1.1', 'github.com'];
const PRELOADER_SITE_URL = 'https://socly.it/';

/** @return array{data_dir:string,port:int,json:bool,timeout:float} */
function preloader_options(array $argv): array
{
    $home = getenv('HOME') ?: getenv('USERPROFILE') ?: sys_get_temp_dir();
    if (PHP_OS_FAMILY === 'Windows') {
        $default = (getenv('APPDATA') ?: $home) . DIRECTORY_SEPARATOR . 'Socly';
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        $default = $home . '/Library/Application Support/Socly';
    } else {
        $default = (getenv('XDG_DATA_HOME') ?: $home . '/.local/share') . '/socly';
    }

    $out = ['data_dir' => $default, 'port' => PRELOADER_DEFAULT_PORT, 'json' => true, 'timeout' => 2.0];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $out['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--port=')) {
            $out['port'] = (int) substr($arg, 7);
        } elseif (str_starts_with($arg, '--timeout=')) {
            $out['timeout'] = max(0.2, (float) substr($arg, 10));
        } elseif ($arg === '--text') {
            $out['json'] = false;
        } elseif ($arg === '--json') {
            $out['json'] = true;
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, "Usage: php desktop/preloader.php [--data-dir=<path>] [--port=8080] [--json|--text]\n");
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

/** Write one line to stdout; false when the reader closed the pipe (the launcher stopped listening). */
function preloader_write(string $line): bool
{
    set_error_handler(static function (int $severity): bool {
        return $severity === E_NOTICE || $severity === E_WARNING;
    });
    $written = fwrite(STDOUT, $line);
    restore_error_handler();
    return $written !== false;
}

/** @param array{data_dir:string,port:int,json:bool,timeout:float} $opt */
function preloader_emit(array $opt, string $step, string $status, string $detail, float $ms = 0.0): void
{
    if ($opt['json']) {
        $line = json_encode([
            'step' => $step,
            'status' => $status,
            'detail' => $detail,
            'ms' => (int) round($ms),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    } else {
        $line = sprintf("%-4s %-14s %s\n", strtoupper($status), $step, $detail);
    }
    // The launcher may close the pipe once it has read enough: that is not an error.
    if (preloader_write($line) === false) {
        exit(0);
    }
}

/** @return array{0:bool,1:string} */
function preloader_tcp(string $host, int $port, float $timeout): array
{
    $errno = 0;
    $errstr = '';
    $started = microtime(true);
    $socket = @stream_socket_client(sprintf('tcp://%s:%d', $host, $port), $errno, $errstr, $timeout);
    $ms = (int) round((microtime(true) - $started) * 1000);
    if (is_resource($socket)) {
        fclose($socket);
        return [true, "{$host}:{$port} ok in {$ms} ms"];
    }
    return [false, "{$host}:{$port} unreachable ({$errstr})"];
}

/** @return array{0:bool,1:string} */
function preloader_https(string $url, float $timeout): array
{
    $started = microtime(true);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return [false, 'curl_init failed'];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT_MS => (int) ($timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($timeout * 1000),
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $ms = (int) round((microtime(true) - $started) * 1000);
        if ($body !== false && $code > 0) {
            return [true, "HTTP {$code} in {$ms} ms"];
        }
        return [false, $error !== '' ? $error : 'no response'];
    }
    [$ok, $detail] = preloader_tcp('socly.it', 443, $timeout);
    return [$ok, $ok ? 'TLS port open (no curl extension: HTTP check skipped)' : $detail];
}

/** @return array{0:bool,1:string} */
function preloader_port_free(int $port): array
{
    $errno = 0;
    $errstr = '';
    $server = @stream_socket_server(sprintf('tcp://127.0.0.1:%d', $port), $errno, $errstr);
    if (is_resource($server)) {
        fclose($server);
        return [true, "127.0.0.1:{$port} free"];
    }
    return [false, "127.0.0.1:{$port} busy ({$errstr})"];
}

function preloader_dir_size(string $dir): int
{
    if (!is_dir($dir)) {
        return 0;
    }
    $total = 0;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($items as $item) {
        if ($item->isFile()) {
            $total += $item->getSize();
        }
    }
    return $total;
}

/** Is something already answering HTTP on the local port (our own server from a previous run)? */
function preloader_http_probe(int $port, float $timeout): bool
{
    $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $timeout, 'ignore_errors' => true]]);
    $response = @file_get_contents(sprintf('http://127.0.0.1:%d/', $port), false, $context);
    return $response !== false;
}

// ---------------------------------------------------------------------------------------------
// Steps
// ---------------------------------------------------------------------------------------------

$opt = preloader_options($argv);
$codeRoot = dirname(__DIR__);
$failures = 0;
$warnings = 0;
$online = false;

/** @param array{data_dir:string,port:int,json:bool,timeout:float} $opt */
$emit = static function (string $step, string $status, string $detail, float $started)
    use ($opt, &$failures, &$warnings): void {
    preloader_emit($opt, $step, $status, $detail, (microtime(true) - $started) * 1000);
    if ($status === 'fail') {
        $failures++;
    } elseif ($status === 'warn') {
        $warnings++;
    }
};

// 1. runtime ------------------------------------------------------------------------------------
$started = microtime(true);
$missing = array_values(array_filter(PRELOADER_REQUIRED_EXT, static fn (string $e): bool => !extension_loaded($e)));
$optional = array_values(array_filter(PRELOADER_RECOMMENDED_EXT, static fn (string $e): bool => !extension_loaded($e)));
$phpOk = version_compare(PHP_VERSION, PRELOADER_MIN_PHP, '>=');
$detail = 'PHP ' . PHP_VERSION . ' (' . PHP_OS_FAMILY . ', ' . PHP_INT_SIZE * 8 . ' bit)';
if ($missing !== []) {
    $detail .= ' — missing extensions: ' . implode(', ', $missing);
}
if ($optional !== []) {
    $detail .= ' — optional missing: ' . implode(', ', $optional);
}
$emit('php_runtime', ($phpOk && $missing === []) ? 'ok' : 'fail', $detail, $started);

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
$version = is_file($codeRoot . '/VERSION') ? trim((string) file_get_contents($codeRoot . '/VERSION')) : 'unknown';
$emit(
    'code_files',
    ($missingFiles === [] && $mirrorCount > 0) ? 'ok' : 'fail',
    $missingFiles === []
        ? "version {$version}, {$mirrorCount} SQLite migrations"
        : 'missing: ' . implode(', ', $missingFiles),
    $started
);

// 3. data folder --------------------------------------------------------------------------------
$started = microtime(true);
$dataDir = $opt['data_dir'];
$dirs = [
    $dataDir,
    $dataDir . '/storage',
    $dataDir . '/storage/logs',
    $dataDir . '/storage/cache',
    $dataDir . '/storage/uploads',
];
$dirError = '';
foreach ($dirs as $dir) {
    if (is_dir($dir)) {
        continue;
    }
    if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
        $dirError = "cannot create {$dir}";
        break;
    }
}
$probe = $dataDir . '/storage/.preloader-probe';
if ($dirError === '') {
    if (file_put_contents($probe, 'ok') === false || file_get_contents($probe) !== 'ok') {
        $dirError = "{$dataDir} is not writable";
    }
    if (is_file($probe)) {
        unlink($probe);
    }
}
$freeBytes = (float) (disk_free_space($dataDir) ?: 0);
$dataStatus = 'ok';
$dataDetail = $dataDir . ' (' . (int) round($freeBytes / 1048576) . ' MB free)';
if ($dirError !== '') {
    $dataStatus = 'fail';
    $dataDetail = $dirError;
} elseif ($freeBytes < PRELOADER_MIN_FREE_BYTES) {
    $dataStatus = 'warn';
    $dataDetail .= ' — less than ' . (int) (PRELOADER_MIN_FREE_BYTES / 1048576) . ' MB free';
}
$emit('data_dir', $dataStatus, $dataDetail, $started);

// 4. database -----------------------------------------------------------------------------------
$started = microtime(true);
$dbFile = $dataDir . '/storage/socly.sqlite';
$dbStatus = 'ok';
$dbDetail = 'new database, ' . $mirrorCount . ' migrations will be applied on first start';
if (is_file($dbFile)) {
    try {
        $pdo = new PDO('sqlite:' . $dbFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $check = strtolower((string) $pdo->query('PRAGMA quick_check')->fetchColumn());
        $applied = (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
        $pending = max(0, $mirrorCount - $applied);
        $sizeKb = (int) round(((float) filesize($dbFile)) / 1024);
        $dbDetail = "socly.sqlite {$sizeKb} KB, {$pending} pending migrations";
        if ($check !== 'ok') {
            $dbStatus = 'fail';
            $dbDetail = 'integrity check failed: ' . $check;
        } elseif ($applied > $mirrorCount) {
            $dbStatus = 'warn';
            $dbDetail .= ' — schema newer than this version of the code';
        }
        $pdo = null;
    } catch (\Throwable $e) {
        $dbStatus = 'fail';
        $dbDetail = 'cannot open socly.sqlite: ' . $e->getMessage();
    }
}
$emit('database', $dbStatus, $dbDetail, $started);

// 5. local port ---------------------------------------------------------------------------------
$started = microtime(true);
[$free, $detail] = preloader_port_free($opt['port']);
if ($free) {
    $emit('local_port', 'ok', $detail, $started);
} elseif (preloader_http_probe($opt['port'], $opt['timeout'])) {
    $emit('local_port', 'ok', "already running on 127.0.0.1:{$opt['port']} (reuse)", $started);
} else {
    $emit('local_port', 'fail', $detail, $started);
}

// 6. single instance ----------------------------------------------------------------------------
$started = microtime(true);
$lockFile = $dataDir . '/storage/socly.lock';
$handle = fopen($lockFile, 'c');
if ($handle === false) {
    $emit('instance_lock', 'warn', "cannot open {$lockFile}", $started);
} else {
    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        $owner = trim((string) file_get_contents($lockFile));
        $emit('instance_lock', 'warn', 'data folder in use' . ($owner !== '' ? " (pid {$owner})" : ''), $started);
    } else {
        ftruncate($handle, 0);
        fwrite($handle, (string) getmypid());
        fflush($handle);
        flock($handle, LOCK_UN);
        $emit('instance_lock', 'ok', 'data folder free', $started);
    }
    fclose($handle);
}

// 7. internet -----------------------------------------------------------------------------------
$started = microtime(true);
$onlineDetail = '';
foreach (PRELOADER_NET_HOSTS as $host) {
    [$ok, $detail] = preloader_tcp($host, 443, $opt['timeout']);
    $onlineDetail = $detail;
    if ($ok) {
        $online = true;
        break;
    }
}
if ($online) {
    $emit('internet', 'ok', $onlineDetail, $started);
} else {
    $emit('internet', 'warn', 'offline — ' . $onlineDetail, $started);
}

// 8. socly.it -----------------------------------------------------------------------------------
$started = microtime(true);
if (!$online) {
    $emit('socly_site', 'warn', PRELOADER_SITE_URL . ' — skipped (offline)', $started);
} else {
    [$site, $detail] = preloader_https(PRELOADER_SITE_URL, $opt['timeout']);
    $emit('socly_site', $site ? 'ok' : 'warn', PRELOADER_SITE_URL . ' — ' . $detail, $started);
}

// 9. what stays available -----------------------------------------------------------------------
$started = microtime(true);
$emit(
    'network_features',
    $online ? 'ok' : 'warn',
    $online
        ? 'online: update check, e-mail delivery and online lookups available'
        : 'offline: updates, e-mail delivery and RUNTS lookup disabled, everything else works locally',
    $started
);

// verdict ---------------------------------------------------------------------------------------
preloader_emit(
    $opt,
    'ready',
    $failures === 0 ? 'ok' : 'fail',
    $failures === 0
        ? ($warnings === 0 ? 'all checks passed' : "ready with {$warnings} warning(s)")
        : "{$failures} blocking check(s) failed",
    0.0
);

exit($failures === 0 ? 0 : 1);
