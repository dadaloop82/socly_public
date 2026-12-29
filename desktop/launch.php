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
 * Launcher of the stand-alone (desktop) edition — one implementation for every OS.
 *
 *   socly.sh (Linux) · socly.command (macOS) · socly.bat (Windows)
 *
 * only wrap this script with the bundled PHP binary. Steps:
 *
 *   1. pre-flight (`desktop/preloader.php`): PHP, extensions, data folder, database, port;
 *      the operator sees a progress list instead of a blank browser page;
 *   2. instance folder + `.env` (`desktop/instance.php`): per-user data dir, SQLite file, APP_KEY;
 *   3. `php -S 127.0.0.1:<port> -t public public/router.php` with SOCLY_INSTANCE_PATH;
 *   4. wait for the first HTTP answer, open the browser, keep the server alive until Ctrl+C.
 *
 * Usage: php desktop/launch.php [--data-dir=<path>] [--port=8080] [--no-browser]
 * Exit codes: 0 = stopped by the operator, 1 = the pre-flight blocked the start.
 */

const LAUNCH_PORT_RANGE = 20;
const LAUNCH_READY_TIMEOUT = 20.0;

/** @return array{data_dir:?string,port:int,browser:bool} */
function launch_options(array $argv): array
{
    $opts = ['data_dir' => getenv('SOCLY_DATA_DIR') ?: null, 'port' => 8080, 'browser' => true];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $opts['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--port=')) {
            $opts['port'] = max(1, min(65535, (int) substr($arg, 7)));
        } elseif ($arg === '--no-browser') {
            $opts['browser'] = false;
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, "Usage: php desktop/launch.php [--data-dir=<path>] [--port=8080] [--no-browser]\n");
            exit(0);
        } else {
            fwrite(STDERR, "Unknown option: {$arg}\n");
            exit(2);
        }
    }
    return $opts;
}

/**
 * Runs a helper script with the bundled PHP and streams its NDJSON lines.
 *
 * @param list<string> $args
 * @return array{code:int,rows:list<array<string,mixed>>}
 */
function launch_stream(string $php, string $script, array $args): array
{
    $ini = dirname($script, 2) . '/runtime/php.ini';
    $command = array_merge([$php], is_file($ini) ? ['-c', $ini] : [], [$script], $args);
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        fwrite(STDERR, "Cannot run {$script}\n");
        return ['code' => 1, 'rows' => []];
    }
    $rows = [];
    while (($line = fgets($pipes[1])) !== false) {
        $line = rtrim($line, "\r\n");
        if ($line === '') {
            continue;
        }
        $row = json_decode($line, true);
        if (is_array($row) && isset($row['step'], $row['status'])) {
            $rows[] = $row;
            $mark = ['ok' => '  OK  ', 'warn' => ' WARN ', 'fail' => ' FAIL '][$row['status']] ?? ' ...  ';
            fwrite(STDOUT, $mark . ' ' . str_pad((string) $row['step'], 12) . ' '
                . (string) ($row['detail'] ?? '') . "\n");
            continue;
        }
        fwrite(STDOUT, '  ' . $line . "\n");
    }
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (is_string($errors) && trim($errors) !== '') {
        fwrite(STDERR, trim($errors) . "\n");
    }
    return ['code' => proc_close($process), 'rows' => $rows];
}

/** First TCP port in the range whose bind succeeds on loopback. */
function launch_free_port(int $start): int
{
    set_error_handler(static fn (): bool => true); // a refused bind is the normal case here
    for ($port = $start; $port < $start + LAUNCH_PORT_RANGE; $port++) {
        $server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
        if (is_resource($server)) {
            fclose($server);
            restore_error_handler();
            return $port;
        }
    }
    restore_error_handler();
    return $start;
}

/** True once the built-in server answers HTTP on the loopback address. */
function launch_http_ready(int $port): bool
{
    $context = stream_context_create(['http' => ['timeout' => 1.5, 'ignore_errors' => true]]);
    set_error_handler(static fn (): bool => true); // connection refused while booting
    $body = file_get_contents('http://127.0.0.1:' . $port . '/login', false, $context);
    restore_error_handler();
    return is_string($body) && $body !== '';
}

/** Opens the default browser; a failure is not fatal (the URL is printed anyway). */
function launch_open_browser(string $url): bool
{
    $command = match (PHP_OS_FAMILY) {
        'Windows' => ['cmd', '/c', 'start', '', $url],
        'Darwin' => ['open', $url],
        default => ['xdg-open', $url],
    };
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        return false;
    }
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    proc_close($process);
    return true;
}

$opts = launch_options($argv);
$codeRoot = dirname(__DIR__);
$php = PHP_BINARY;

fwrite(STDOUT, "SOCLY — stand-alone edition\n");
fwrite(STDOUT, "code:   {$codeRoot}\n");

$port = launch_free_port($opts['port']);
$helperArgs = ['--json', '--port=' . $port];
if ((string) ($opts['data_dir'] ?? '') !== '') {
    $helperArgs[] = '--data-dir=' . $opts['data_dir'];
}

// 1. pre-flight ----------------------------------------------------------------------------------
fwrite(STDOUT, "\nPre-flight checks\n");
$preflight = launch_stream($php, $codeRoot . '/desktop/preloader.php', $helperArgs);
if ($preflight['code'] !== 0) {
    fwrite(STDERR, "\nPre-flight failed: the app was not started. Fix the FAIL rows above.\n");
    exit(1);
}

// 2. instance folder + .env ----------------------------------------------------------------------
fwrite(STDOUT, "\nInstance\n");
$instance = launch_stream($php, $codeRoot . '/desktop/instance.php', $helperArgs);
if ($instance['code'] !== 0) {
    fwrite(STDERR, "\nInstance folder not ready: the app was not started.\n");
    exit(1);
}
$dataDir = '';
foreach ($instance['rows'] as $row) {
    if (($row['step'] ?? '') === 'folders' && ($row['status'] ?? '') === 'ok') {
        $dataDir = (string) ($row['detail'] ?? '');
    }
}
if ($dataDir === '') {
    fwrite(STDERR, "Cannot resolve the instance folder.\n");
    exit(1);
}

// 3. built-in web server -------------------------------------------------------------------------
$serverEnv = [];
foreach (['PATH', 'HOME', 'USERPROFILE', 'APPDATA', 'XDG_DATA_HOME', 'TMPDIR', 'TEMP', 'TMP',
    'SystemRoot', 'COMSPEC', 'LANG', 'LC_ALL'] as $key) {
    $value = getenv($key);
    if (is_string($value) && $value !== '') {
        $serverEnv[$key] = $value;
    }
}
$serverEnv['SOCLY_INSTANCE_PATH'] = $dataDir;
$serverEnv['DB_DRIVER'] = 'sqlite';
$serverEnv['DB_SQLITE_PATH'] = $dataDir . '/storage/socly.sqlite';
$serverEnv['APP_URL'] = 'http://127.0.0.1:' . $port;
$iniArgs = is_file($codeRoot . '/runtime/php.ini') ? ['-c', $codeRoot . '/runtime/php.ini'] : [];
$command = array_merge([$php], $iniArgs, [
    '-d', 'upload_max_filesize=64M',
    '-d', 'post_max_size=64M',
    '-d', 'memory_limit=512M',
    '-S', '127.0.0.1:' . $port,
    '-t', $codeRoot . '/public',
    $codeRoot . '/public/router.php',
]);
$log = $dataDir . '/storage/logs/server.log';
$pipes = [];
set_error_handler(static fn (): bool => true);
$server = proc_open(
    $command,
    [
        0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
        1 => ['file', $log, 'a'],
        2 => ['file', $log, 'a'],
    ],
    $pipes,
    $codeRoot,
    $serverEnv
);
restore_error_handler();
if (!is_resource($server)) {
    fwrite(STDERR, "Cannot start the built-in web server.\n");
    exit(1);
}

// 4. wait for the first HTTP answer ---------------------------------------------------------------
$deadline = microtime(true) + LAUNCH_READY_TIMEOUT;
$ready = false;
while (microtime(true) < $deadline) {
    $status = proc_get_status($server);
    if (!$status['running']) {
        break;
    }
    if (launch_http_ready($port)) {
        $ready = true;
        break;
    }
    usleep(300000);
}
if (!$ready) {
    proc_terminate($server);
    fwrite(STDERR, "The web server did not answer on http://127.0.0.1:{$port} — see {$log}\n");
    exit(1);
}
$url = 'http://127.0.0.1:' . $port . '/';
fwrite(STDOUT, "\nSOCLY is running\n  URL:  {$url}\n  data: {$dataDir}\n  Stop: Ctrl+C (or close this window)\n\n");
if ($opts['browser']) {
    launch_open_browser($url);
}

// 5. keep the server alive until the operator stops it --------------------------------------------
while (true) {
    $status = proc_get_status($server);
    if (!$status['running']) {
        fwrite(STDERR, "The web server stopped unexpectedly — see {$log}\n");
        exit(1);
    }
    sleep(1);
}
