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
 * only wrap this script with the bundled PHP binary (`desktop/boot.php` hands over to the launcher
 * of the version the automatic update activated, so updates reach the launcher itself too).
 *
 * The terminal window *is* the interface: a big SOCLY banner with the desktop program version, the
 * website and the repository, then one plain-English row per check (the same sentences on Windows,
 * Linux and macOS), and a report of any failure sent to socly.it. Steps:
 *
 *   0. single instance: the launcher holds `<data>/run/socly.lock` for its whole life; starting
 *      Socly again while it is open closes the running instance (server, then its launcher) and
 *      repeats **every** step from the top, exactly like a first start — never two windows on the
 *      same data; a server left over by a killed launcher is terminated through the pid in
 *      `launcher.json`;
 *   1. update check (`desktop/update.php`, skipped with `--no-update`): the desktop channel
 *      looks for a newer `desktop-v*` release — application *and* launcher — and prepares it under
 *      `<data>/versions/<version>`; the next start runs it;
 *   2. pre-flight (`desktop/preloader.php`): the bundled engine, the files, data folder, database
 *      and local connection, printed as a progress list instead of a blank browser page;
 *   3. instance folder + `.env` (`desktop/instance.php`): per-user data dir, SQLite file, APP_KEY;
 *   4. add-ons (`desktop/addons.php`, skipped until the app is configured): installs and updates
 *      the packages the licence grants, before the server starts;
 *   5. daily `VACUUM INTO` backup of the SQLite file (7 kept);
 *   6. `php -S 127.0.0.1:<port> -t public public/router.php` on the newest usable version;
 *   7. wait for the first HTTP answer, open the browser, keep the server alive until Ctrl+C;
 *   8. on SIGINT/SIGTERM/SIGHUP (closing the terminal window) the server *and its workers* are
 *      terminated, so no orphan process keeps the port and the database.
 *
 * Usage: php desktop/launch.php [--data-dir=<path>] [--port=8080] [--no-browser] [--no-update]
 *                               [--no-report] [--force] [--url] [--stop] [--text]
 * Exit codes: 0 = stopped by the operator (or `--url`/`--stop`), 1 = the start was blocked.
 */

require_once __DIR__ . '/support.php';

const LAUNCH_PORT_RANGE = 20;
const LAUNCH_READY_TIMEOUT = 25.0;
const LAUNCH_WORKERS = 4;
const LAUNCH_BACKUP_KEEP = 7;
const LAUNCH_BACKUP_INTERVAL = 86400;
const LAUNCH_LOG_MAX_BYTES = 5 * 1024 * 1024;

/** @return array{data_dir:string,port:int,browser:bool,force:bool,update:bool,report:bool,url_only:bool,stop:bool} */
function launch_options(array $argv): array
{
    $opts = [
        'data_dir' => (string) (getenv('SOCLY_DATA_DIR') ?: ''),
        'port' => 8080,
        'browser' => true,
        'force' => false,
        'update' => true,
        'report' => true,
        'url_only' => false,
        'stop' => false,
    ];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $opts['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--port=')) {
            $opts['port'] = max(1, min(65535, (int) substr($arg, 7)));
        } elseif (str_starts_with($arg, '--lang=')) {
            desktop_lang(substr($arg, 7));
        } elseif ($arg === '--no-browser') {
            $opts['browser'] = false;
        } elseif ($arg === '--no-update') {
            $opts['update'] = false;
        } elseif ($arg === '--no-report') {
            $opts['report'] = false;
        } elseif ($arg === '--force') {
            $opts['force'] = true;
        } elseif ($arg === '--url') {
            $opts['url_only'] = true;
        } elseif ($arg === '--stop') {
            $opts['stop'] = true;
        } elseif ($arg === '--text' || $arg === '--json') {
            continue;   // rendering mode is handled by desktop_row_emit()/desktop_row_line()
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, desktop_t('launch_usage') . "\n");
            exit(0);
        } else {
            fwrite(STDERR, "Unknown option: {$arg}\n");
            exit(2);
        }
    }
    return $opts;
}

/**
 * True when a failure may be reported to socly.it: `--no-report`, or `SOCLY_DESKTOP_REPORT=0` in the
 * environment or in the instance `.env`, turn the reports off.
 */
function launch_report_enabled(bool $option, string $dataDir): bool
{
    if (!$option) {
        return false;
    }
    $flag = getenv('SOCLY_DESKTOP_REPORT');
    if (!is_string($flag) || trim($flag) === '') {
        $env = desktop_env_read(rtrim($dataDir, '/\\') . '/.env');
        $flag = (string) ($env['SOCLY_DESKTOP_REPORT'] ?? '');
    }
    return !in_array(strtolower(trim((string) $flag)), ['0', 'false', 'off', 'no'], true);
}

/**
 * What the operator should do with a failed check (`hint_<step>`), generic advice otherwise.
 */
function launch_hint(string $step): string
{
    $key = 'hint_' . $step;
    return desktop_t(desktop_has($key) ? $key : 'hint_default');
}

/**
 * Prints the advice of every failed row of the last section, once per step.
 *
 * @param list<array<string,mixed>> $rows
 */
function launch_hints(array $rows): void
{
    $seen = [];
    foreach ($rows as $row) {
        if ((string) ($row['status'] ?? '') !== 'fail') {
            continue;
        }
        $step = (string) ($row['step'] ?? '');
        if ($step === '' || isset($seen[$step])) {
            continue;
        }
        $seen[$step] = true;
        fwrite(STDOUT, '         -> ' . launch_hint($step) . "\n");
    }
}

/**
 * Sends the report of a failed start to the socly.it relay (the same endpoint the application uses
 * for its crash reports) and prints the outcome: the Socly administrator receives the checks, the
 * versions and the error text as a ticket. Offline the operator is told the report did not leave
 * the computer — the start is blocked either way.
 *
 * @param list<array<string,mixed>> $rows   rows printed by the steps before the failure
 * @param array<string,string> $facts       extra facts (code root, versions, log file, …)
 */
function launch_report(string $summary, array $rows, array $facts = []): void
{
    launch_say('report', 'run', 'report_sending');

    $lines = ['## Stand-alone edition: start failed', '', $summary, ''];
    $context = [];
    foreach ($facts as $key => $value) {
        if ($value === '') {
            continue;
        }
        $context[$key] = $value;
    }
    foreach (['version' => 'Application version', 'program' => 'Program version', 'target' => 'Platform',
        'php' => 'Bundled PHP', 'data_dir' => 'Data folder', 'code_dir' => 'Code folder', 'log' => 'Log file',
    ] as $key => $label) {
        if (isset($context[$key])) {
            $lines[] = '- **' . $label . ':** ' . $context[$key];
        }
    }
    $lines[] = '';
    $lines[] = '## Checks';
    $lines[] = '```';
    $failedSteps = [];
    if ($rows === []) {
        $lines[] = '(no check rows)';
    }
    foreach ($rows as $row) {
        $lines[] = desktop_row_line($row);
        // `desktop_row_line()` already prints `detail` when the row carries no translated text.
        $detail = (string) ($row['detail'] ?? '');
        if ($detail !== '' && isset($row['text'])) {
            $lines[] = '        ' . $detail;
        }
        if ((string) ($row['status'] ?? '') === 'fail') {
            $failedSteps[] = (string) ($row['step'] ?? '');
        }
    }
    $lines[] = '```';
    if (isset($context['log_tail']) && $context['log_tail'] !== '') {
        $lines[] = '';
        $lines[] = '## Server log (last lines)';
        $lines[] = '```';
        $lines[] = $context['log_tail'];
        $lines[] = '```';
    }
    $body = implode("\n", $lines);
    $dedup = hash('sha256', $summary . '|' . implode(',', $failedSteps) . '|' . ($context['version'] ?? ''));

    $result = desktop_report_error('[desktop] ' . $summary, $body, $context, $dedup);
    if ($result['ok']) {
        $result['url'] !== ''
            ? launch_say('report', 'ok', 'report_sent_url', ['url' => $result['url']])
            : launch_say('report', 'ok', 'report_sent');
        return;
    }
    launch_say('report', 'warn', 'report_failed');
}

/** One row of the launcher itself: the terminal is the UI, so it is always the human form. */
function launch_say(string $step, string $status, string $text, array $params = []): void
{
    fwrite(STDOUT, desktop_row_line([
        'step' => $step,
        'status' => $status,
        'text' => $text,
        'params' => $params,
    ]) . "\n");
}

/** Section heading of the launcher output. */
function launch_title(string $key): void
{
    fwrite(STDOUT, "\n" . desktop_t($key) . "\n");
}

/**
 * Runs a helper script (`preloader.php`, `instance.php`, `update.php`, `addons.php`) with the
 * bundled PHP and prints its rows. The rows are also returned so the launcher can take the facts
 * it needs from them (data folder, version, installed update).
 *
 * @param list<string> $args
 * @param array<string,string>|null $env  full environment for the child (default: inherited)
 * @return array{code:int,rows:list<array<string,mixed>>}
 */
function launch_run(string $php, string $script, array $args, ?string $ini = null, ?array $env = null): array
{
    $command = array_merge(
        [$php],
        $ini !== null && is_file($ini) ? ['-c', $ini] : [],
        [$script],
        $args
    );
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname($script, 2), $env);
    if (!is_resource($process)) {
        launch_say('launch', 'fail', 'launch_server_failed', [
            'url' => $script,
            'log' => sys_get_temp_dir(),
        ]);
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
            fwrite(STDOUT, desktop_row_line($row) . "\n");
            continue;
        }
        fwrite(STDOUT, '      ' . $line . "\n");
    }
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (is_string($errors) && trim($errors) !== '') {
        fwrite(STDERR, trim($errors) . "\n");
    }
    return ['code' => proc_close($process), 'rows' => $rows];
}

/** Value of `detail` on the first row matching step and status. */
function launch_row_detail(array $rows, string $step, string $status = 'ok'): string
{
    foreach ($rows as $row) {
        if (($row['step'] ?? '') === $step && ($row['status'] ?? '') === $status) {
            return (string) ($row['detail'] ?? ($row['params']['path'] ?? ''));
        }
    }
    return '';
}

/** First loopback port in the range the launcher can bind for the built-in web server. */
function launch_free_port(int $start): int
{
    for ($port = $start; $port < $start + LAUNCH_PORT_RANGE; $port++) {
        if ($port <= 65535 && desktop_port_free($port)) {
            return $port;
        }
    }
    return $start;
}

/** True once Socly itself answers on the loopback port (`X-Socly-Installer: 1`). */
function launch_http_ready(int $port): bool
{
    return desktop_socly_on_port($port, 1.5);
}

/** Last lines of the server log: they say why the built-in server did not answer. */
function launch_log_tail(string $log, int $lines = 20): string
{
    if (!is_file($log)) {
        return '';
    }
    $raw = file($log, FILE_IGNORE_NEW_LINES) ?: [];
    $tail = array_slice($raw, -$lines);
    return trim(implode("\n", array_map('strval', $tail)));
}

/** Rotates the server log when it grows past the cap (desktop runs never rotate it). */
function launch_log_rotate(string $log): void
{
    if (!is_file($log) || (int) filesize($log) < LAUNCH_LOG_MAX_BYTES) {
        return;
    }
    rename($log, $log . '.1');
}

/**
 * Keeps the newest LAUNCH_BACKUP_KEEP database copies: a broken SQLite file is the one failure
 * the operator cannot repair by re-running the installer.
 *
 * @param list<string> $files
 */
function launch_backup_prune(array $files): void
{
    rsort($files);
    foreach (array_slice($files, LAUNCH_BACKUP_KEEP) as $old) {
        if (is_file($old)) {
            unlink($old);
        }
    }
}

/**
 * Daily `VACUUM INTO` copy of the SQLite database: one file per day, older ones dropped.
 * Returns the row status (`ok`, `skip`, `fail`) and the file name.
 *
 * @return array{status:string,file:string,error:string}
 */
function launch_backup(string $dataDir): array
{
    $db = $dataDir . '/storage/socly.sqlite';
    if (!is_file($db) || filesize($db) === 0) {
        return ['status' => 'none', 'file' => '', 'error' => ''];
    }
    $dir = $dataDir . '/storage/backups';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['status' => 'fail', 'file' => '', 'error' => $dir];
    }
    $existing = glob($dir . '/socly-*.sqlite') ?: [];
    rsort($existing);
    if ($existing !== [] && (time() - (int) filemtime($existing[0])) < LAUNCH_BACKUP_INTERVAL) {
        launch_backup_prune($existing);
        return ['status' => 'skip', 'file' => basename($existing[0]), 'error' => ''];
    }
    $target = $dir . '/socly-' . gmdate('Ymd-His') . '.sqlite';
    try {
        $pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        // An empty file (the wizard has not run yet) has nothing worth keeping.
        $tables = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn();
        if ($tables === 0) {
            $pdo = null;
            return ['status' => 'none', 'file' => '', 'error' => ''];
        }
        // VACUUM INTO writes a consistent copy while the database stays readable.
        $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
        $pdo = null;
    } catch (\Throwable $e) {
        if (is_file($target)) {
            unlink($target);
        }
        return ['status' => 'fail', 'file' => '', 'error' => $e->getMessage()];
    }
    launch_backup_prune(glob($dir . '/socly-*.sqlite') ?: []);
    return ['status' => 'ok', 'file' => basename($target), 'error' => ''];
}

/**
 * Code folder to run: the version prepared by the OTA update (`<data>/run/active.json`) when it
 * is complete, the bundled one otherwise.
 */
function launch_code_root(string $bundleRoot, string $dataDir): string
{
    $active = desktop_json_read($dataDir . '/run/active.json');
    $root = rtrim((string) ($active['code_root'] ?? ''), '/\\');
    if ($root === '' || $root === $bundleRoot) {
        return $bundleRoot;
    }
    foreach (['public/router.php', 'bootstrap/app.php', 'desktop/preloader.php'] as $needed) {
        if (!is_file($root . '/' . $needed)) {
            return $bundleRoot;
        }
    }
    return $root;
}

/** Helper script of the running code folder, with the bundled one as fallback. */
function launch_script(string $codeRoot, string $bundleRoot, string $name): string
{
    $candidate = $codeRoot . '/desktop/' . $name;
    return is_file($candidate) ? $candidate : $bundleRoot . '/desktop/' . $name;
}

/**
 * True when the launcher may install an update by itself: `.env` `SOCLY_DESKTOP_AUTO_UPDATE`
 * (default `true`). With `false` the launcher still resolves the release (`update.php
 * --no-install`) so the in-app banner can show it, but nothing is downloaded or activated.
 */
function launch_auto_update(string $dataDir): bool
{
    $env = desktop_env_read(rtrim($dataDir, '/\\') . '/.env');
    $value = strtolower(trim((string) ($env['SOCLY_DESKTOP_AUTO_UPDATE'] ?? 'true')));
    return !in_array($value, ['0', 'false', 'off', 'no'], true);
}

/** Marker written by `--stop`: the launcher sees it when its server disappears and ends cleanly. */
function launch_stop_marker(string $dataDir): string
{
    return rtrim($dataDir, '/\\') . '/run/stop.request';
}

/** True (once) when `--stop` asked this launcher to end: the marker is consumed. */
function launch_stop_requested(string $dataDir): bool
{
    $marker = launch_stop_marker($dataDir);
    if (!is_file($marker)) {
        return false;
    }
    unlink($marker);
    return true;
}

/**
 * Code folder to fall back to when the active one does not pass the pre-flight: the tree recorded
 * as `previous` in `run/active.json` (an OTA update that does not start), then the bundle itself.
 * `active.json` is rewritten so the next start does not retry the broken version.
 */
function launch_rollback(string $dataDir, string $failedRoot, string $bundleRoot): ?string
{
    $activePath = $dataDir . '/run/active.json';
    $active = desktop_json_read($activePath);
    $previous = is_array($active['previous'] ?? null) ? $active['previous'] : [];
    $candidates = [rtrim((string) ($previous['code_root'] ?? ''), '/\\'), $bundleRoot];
    foreach ($candidates as $candidate) {
        if ($candidate === '' || $candidate === $failedRoot || !is_file($candidate . '/desktop/preloader.php')) {
            continue;
        }
        if ($candidate === $bundleRoot) {
            if (is_file($activePath)) {
                unlink($activePath);
            }
        } else {
            desktop_json_write($activePath, [
                'version' => desktop_version_of($candidate),
                'code_root' => $candidate,
                'previous' => [],
                'rolled_back_at' => gmdate('c'),
            ]);
        }
        return $candidate;
    }
    return null;
}

/**
 * Stops the instance recorded in the data folder: the web server first, so its launcher notices
 * and ends by itself with exit code 0 (a clean end, not a failure), then the launcher if it did
 * not. The stop marker tells that launcher to close quietly. `--stop` uses it, and so does a
 * second start: it closes the running instance before repeating every check from the top.
 * Returns false when nothing was running, so the caller can tell the two apart.
 */
function launch_stop_instance(string $dataDir): bool
{
    $running = desktop_state_read($dataDir);
    $pids = [];
    foreach ([$running['server_pid'], $running['pid']] as $candidate) {
        if ($candidate > 0 && $candidate !== getmypid() && desktop_pid_alive($candidate)) {
            $pids[] = $candidate;
        }
    }
    if ($pids === []) {
        desktop_state_clear($dataDir);
        return false;
    }
    // The marker asks the launcher to end by itself: when its server disappears it prints
    // `stopped` and exits 0 — the terminal window and `socly.bat` then close without an error,
    // which is what makes `socly.bat --stop` and the uninstaller stop a running app cleanly.
    $marker = launch_stop_marker($dataDir);
    if (is_dir(dirname($marker)) || mkdir(dirname($marker), 0775, true) || is_dir(dirname($marker))) {
        file_put_contents($marker, (string) getmypid());
    } else {
        $marker = '';
    }
    // Only the web server goes first: the launcher stays alive on purpose and sees it die.
    $server = $running['server_pid'];
    if ($server > 0 && $server !== getmypid() && desktop_pid_alive($server)) {
        desktop_kill_tree($server);
    }
    $deadline = microtime(true) + 4.0;
    while (microtime(true) < $deadline) {
        $alive = false;
        foreach ($pids as $pid) {
            if (desktop_pid_alive($pid)) {
                $alive = true;
                break;
            }
        }
        if (!$alive) {
            break;
        }
        usleep(250000);
    }
    // A launcher that did not notice (older build, or recorded without its server): take it down.
    foreach ($pids as $pid) {
        if (desktop_pid_alive($pid)) {
            desktop_kill_tree($pid);
        }
    }
    if ($marker !== '' && is_file($marker)) {
        unlink($marker);
    }
    desktop_state_clear($dataDir);
    return true;
}


// ---------------------------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------------------------

$opts = launch_options($argv);
// `desktop/boot.php` sets SOCLY_BUNDLE_ROOT: the program (wrappers + bundled runtime) stays where
// it was installed while the code of an OTA update lives in the data folder.
$bundleRoot = defined('SOCLY_BUNDLE_ROOT') ? (string) SOCLY_BUNDLE_ROOT : dirname(__DIR__);
$php = PHP_BINARY;
$ini = $bundleRoot . '/runtime/php.ini';
$lang = desktop_lang();

$dataDir = $opts['data_dir'] !== '' ? $opts['data_dir'] : desktop_default_data_dir();
if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
    launch_say('folders', 'fail', 'launch_no_data_dir', ['detail' => $dataDir]);
    launch_hints([['step' => 'folders', 'status' => 'fail']]);
    exit(1);
}

// `--url`: the address of the instance already running, for wrappers and scripts.
if ($opts['url_only']) {
    $running = desktop_state_read($dataDir);
    if ($running['url'] !== '' && $running['pid'] > 0 && desktop_pid_alive($running['pid'])) {
        fwrite(STDOUT, $running['url'] . "\n");
        exit(0);
    }
    launch_say('launch', 'warn', 'launch_no_url');
    exit(1);
}

// `--stop`: stops the instance recorded in the data folder (uninstallers, scripts). It never takes
// the lock — the launcher of the running instance holds it — and never touches the user data.
// Idempotent: exit 0 both when the instance was stopped and when nothing was running, so a wrapper
// (`socly.bat --stop`, the NSIS uninstaller) never reads "already stopped" as a failure.
if ($opts['stop']) {
    launch_stop_instance($dataDir)
        ? launch_say('launch', 'ok', 'launch_stopped')
        : launch_say('launch', 'warn', 'launch_no_url');
    exit(0);
}

$codeRoot = launch_code_root($bundleRoot, $dataDir);

$codeVersion = desktop_version_of($codeRoot);
$bundleVersion = desktop_version_of($bundleRoot);
// The big SOCLY banner (version of the desktop program, website, repository): plain lines, no
// terminal sequences, the same on every OS.
foreach (desktop_banner($codeVersion, $bundleVersion) as $line) {
    fwrite(STDOUT, $line . "\n");
}
$reportFacts = [
    'version' => $codeVersion,
    'program' => $bundleVersion,
    'target' => desktop_target(),
    'php' => PHP_VERSION,
    'data_dir' => $dataDir,
    'code_dir' => $codeRoot,
    'log' => $dataDir . '/storage/logs/server.log',
];
$reportStart = $opts['report'] && launch_report_enabled(true, $dataDir);

// 0. single instance ----------------------------------------------------------------------------
// Starting Socly while another instance is open on this data folder never leaves two windows on
// the same data: the running instance is closed (its server, then its launcher) and this start
// repeats every step from the top — update check, pre-flight, data folder, add-ons, backup,
// server — exactly like a first start.
$lockFile = $dataDir . '/run/socly.lock';
$lock = desktop_lock_try($lockFile);
if ($lock === false) {
    $running = desktop_state_read($dataDir);
    if ($running['url'] !== '' && $running['pid'] > 0 && desktop_pid_alive($running['pid'])) {
        launch_say('cleanup', 'ok', 'launch_restart', ['url' => $running['url']]);
        launch_stop_instance($dataDir);
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $lock = desktop_lock_try($lockFile);
            if ($lock !== false) {
                break;
            }
            usleep(250000);
        }
    }
    // The launcher is gone but its server survived (terminal closed, crash, kill -9): the child
    // inherited the lock handle, so it still holds the lock and the port. It goes first.
    if ($lock === false) {
        $orphans = [];
        foreach ([$running['server_pid'], $running['pid']] as $candidate) {
            if ($candidate > 0 && $candidate !== getmypid() && desktop_pid_alive($candidate)) {
                $orphans[] = $candidate;
            }
        }
        if ($orphans !== []) {
            launch_say('cleanup', 'warn', 'launch_orphan', ['pid' => $orphans[0]]);
            foreach ($orphans as $orphan) {
                desktop_kill_tree($orphan);
            }
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $lock = desktop_lock_try($lockFile);
                if ($lock !== false) {
                    break;
                }
                usleep(250000);
            }
        }
    }
    if ($lock === false) {
        // A data folder that cannot be written fails here too (the lock file cannot be created):
        // say which of the two it is, the advice is different.
        if (!is_writable($dataDir) || (is_dir(dirname($lockFile)) && !is_writable(dirname($lockFile)))) {
            launch_say('folders', 'fail', 'data_not_writable');
            launch_hints([['step' => 'data_dir', 'status' => 'fail']]);
            $rows = [['step' => 'data_dir', 'status' => 'fail', 'detail' => $dataDir . ' (not writable)']];
        } else {
            launch_say('launch', 'fail', 'launch_locked');
            $rows = [['step' => 'launch', 'status' => 'fail', 'detail' => $lockFile]];
        }
        if ($reportStart) {
            launch_report('the data folder is not usable', $rows, $reportFacts);
        }
        exit(1);
    }
}

// A server left over by a launcher that died while the lock file was free (crash between the
// lock and the state write): same clean-up, so the port is free for this start.
$previous = desktop_state_read($dataDir);
$stale = $previous['server_pid'] > 0 ? $previous['server_pid'] : $previous['pid'];
if ($stale > 0 && $stale !== getmypid() && desktop_pid_alive($stale)) {
    desktop_kill_tree($stale);
    launch_say('cleanup', 'warn', 'launch_orphan', ['pid' => $stale]);
}
desktop_state_clear($dataDir);
// A marker left by an interrupted `--stop` must not end this start.
launch_stop_requested($dataDir);

$codeRoot = launch_code_root($bundleRoot, $dataDir);

// 1. update check -------------------------------------------------------------------------------
launch_title('sec_update');
$updateScript = launch_script($codeRoot, $bundleRoot, 'update.php');
if ($opts['update'] && is_file($updateScript)) {
    $updateArgs = ['--data-dir=' . $dataDir, '--lang=' . $lang];
    if (!launch_auto_update($dataDir)) {
        // `.env` SOCLY_DESKTOP_AUTO_UPDATE=false: resolve the release for the banner only.
        $updateArgs[] = '--no-install';
    }
    $update = launch_run($php, $updateScript, $updateArgs, $ini);
    if ($update['code'] !== 0) {
        launch_say('update_check', 'warn', 'upd_failed');
    }
    $codeRoot = launch_code_root($bundleRoot, $dataDir);
    $reportFacts['code_dir'] = $codeRoot;
    $reportFacts['version'] = desktop_version_of($codeRoot);
} else {
    launch_say('update_check', 'warn', 'upd_disabled');
}

// 2. pre-flight ---------------------------------------------------------------------------------
launch_title('sec_checks');
$port = launch_free_port($opts['port']);
$helperArgs = ['--port=' . $port, '--data-dir=' . $dataDir, '--lang=' . $lang];
$preflight = launch_run(
    $php,
    launch_script($codeRoot, $bundleRoot, 'preloader.php'),
    array_merge($helperArgs, ['--lock-held']),
    $ini
);
if ($preflight['code'] !== 0) {
    // An OTA version that does not even pass the pre-flight is rolled back before anything else:
    // the operator keeps a working install instead of a blocked one.
    $fallback = launch_rollback($dataDir, $codeRoot, $bundleRoot);
    if ($fallback !== null) {
        launch_say('update_install', 'warn', 'upd_rollback', [
            'version' => desktop_version_of($codeRoot),
            'fallback' => desktop_version_of($fallback),
        ]);
        $codeRoot = $fallback;
        $preflight = launch_run(
            $php,
            launch_script($codeRoot, $bundleRoot, 'preloader.php'),
            array_merge($helperArgs, ['--lock-held']),
            $ini
        );
    }
}
if ($preflight['code'] !== 0) {
    launch_say('ready', 'fail', 'launch_preflight_failed');
    launch_hints($preflight['rows']);
    if ($reportStart) {
        launch_report('one or more startup checks failed', $preflight['rows'], $reportFacts);
    }
    exit(1);
}

// 3. instance folder + .env ----------------------------------------------------------------------
launch_title('sec_instance');
$instance = launch_run($php, launch_script($codeRoot, $bundleRoot, 'instance.php'), $helperArgs, $ini);
if ($instance['code'] !== 0) {
    launch_say('env', 'fail', 'launch_instance_failed');
    launch_hints($instance['rows']);
    if ($reportStart) {
        launch_report('the data folder could not be prepared', $instance['rows'], $reportFacts);
    }
    exit(1);
}
$resolved = launch_row_detail($instance['rows'], 'folders', 'ok');
if ($resolved !== '') {
    $dataDir = rtrim($resolved, '/\\');
    $reportFacts['data_dir'] = $dataDir;
    $reportFacts['log'] = $dataDir . '/storage/logs/server.log';
}

// 4. add-ons ------------------------------------------------------------------------------------
// Only once the app is configured: the helper boots the application to ask the licence which
// packages are granted, so it is skipped on a first start and when add-ons are not installed.
$addonsScript = launch_script($codeRoot, $bundleRoot, 'addons.php');
if (is_file($addonsScript) && is_file($dataDir . '/storage/installed.lock')) {
    launch_title('sec_addons');
    launch_run(
        $php,
        $addonsScript,
        ['--data-dir=' . $dataDir],
        $ini,
        desktop_child_env([
            'SOCLY_CODE_PATH' => $codeRoot,
            'SOCLY_INSTANCE_PATH' => $dataDir,
            'DB_DRIVER' => 'sqlite',
            'DB_SQLITE_PATH' => $dataDir . '/storage/socly.sqlite',
        ])
    );
}

// 5. daily database backup ----------------------------------------------------------------------
$backup = launch_backup($dataDir);
if ($backup['status'] === 'ok') {
    launch_say('backup', 'ok', 'launch_backup_done', ['file' => $backup['file']]);
} elseif ($backup['status'] === 'skip') {
    launch_say('backup', 'ok', 'launch_backup_skipped', ['file' => $backup['file']]);
} elseif ($backup['status'] === 'fail') {
    launch_say('backup', 'warn', 'launch_backup_failed');
}


// 6. built-in web server ------------------------------------------------------------------------
launch_title('sec_run');
$url = 'http://127.0.0.1:' . $port . '/';
$log = $dataDir . '/storage/logs/server.log';
launch_log_rotate($log);
$serverEnv = desktop_child_env([
    'SOCLY_CODE_PATH' => $codeRoot,
    'SOCLY_INSTANCE_PATH' => $dataDir,
    'DB_DRIVER' => 'sqlite',
    'DB_SQLITE_PATH' => $dataDir . '/storage/socly.sqlite',
    'APP_URL' => 'http://127.0.0.1:' . $port,
    // More than one worker, otherwise the browser stalls on a single slow request and the
    // server cannot answer while it is booting the app.
    'PHP_CLI_SERVER_WORKERS' => (string) LAUNCH_WORKERS,
]);
$ca = $bundleRoot . '/runtime/cacert.pem';
$command = array_merge(
    [$php],
    is_file($ini) ? ['-c', $ini] : [],
    // Trust store of the app itself (HTTPS from a plugin, …): Windows has no system one.
    is_file($ca) ? ['-d', 'curl.cainfo=' . $ca, '-d', 'openssl.cafile=' . $ca] : [],
    [
        '-d', 'upload_max_filesize=64M',
        '-d', 'post_max_size=64M',
        '-d', 'memory_limit=512M',
        '-S', '127.0.0.1:' . $port,
        '-t', $codeRoot . '/public',
        $codeRoot . '/public/router.php',
    ]
);
$nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$serverProcess = null;
$serverPid = 0;
$stopping = false;
$shutdown = static function () use (&$serverProcess, &$serverPid, &$stopping, $dataDir, &$lock): void {
    if ($stopping) {
        return;
    }
    $stopping = true;
    if ($serverPid > 0) {
        desktop_kill_tree($serverPid);   // the server and its PHP_CLI_SERVER_WORKERS children
    }
    if (is_resource($serverProcess)) {
        proc_close($serverProcess);
    }
    desktop_state_clear($dataDir);
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
};
register_shutdown_function($shutdown);

// Every exit path from here on goes through the shutdown function: Ctrl+C, closing the terminal
// window (SIGHUP) and `kill` all have to take the server and its workers with them.
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $signals = [];
    foreach (['SIGINT', 'SIGTERM', 'SIGHUP'] as $name) {
        if (defined($name)) {
            $signals[] = (int) constant($name);
        }
    }
    foreach ($signals as $signal) {
        pcntl_signal($signal, static function () use ($shutdown): void {
            launch_say('launch', 'warn', 'launch_stopping');
            $shutdown();
            launch_say('launch', 'ok', 'launch_stopped');
            exit(0);
        });
    }
}

$pipes = [];
set_error_handler(static fn (): bool => true);
$serverProcess = proc_open(
    $command,
    [
        0 => ['file', $nullDevice, 'r'],
        1 => ['file', $log, 'a'],
        2 => ['file', $log, 'a'],
    ],
    $pipes,
    $codeRoot,
    $serverEnv
);
restore_error_handler();
if (!is_resource($serverProcess)) {
    launch_say('launch', 'fail', 'launch_server_failed');
    if ($reportStart) {
        launch_report('the built-in web server could not be started', [], $reportFacts);
    }
    $shutdown();
    exit(1);
}
$serverStatus = proc_get_status($serverProcess);
$serverPid = (int) ($serverStatus['pid'] ?? 0);

// 7. wait for the first HTTP answer ---------------------------------------------------------------
$deadline = microtime(true) + LAUNCH_READY_TIMEOUT;
$ready = false;
while (microtime(true) < $deadline) {
    $status = proc_get_status($serverProcess);
    if (!$status['running']) {
        break;
    }
    if (launch_http_ready($port)) {
        $ready = true;
        break;
    }
    usleep(250000);
}
if (!$ready) {
    $shutdown();
    if (launch_stop_requested($dataDir)) {
        // Stopped by `--stop` while the server was still coming up.
        launch_say('launch', 'ok', 'launch_stopped');
        exit(0);
    }
    launch_say('launch', 'fail', 'launch_server_failed');
    if ($reportStart) {
        launch_report('the built-in web server did not answer', [], $reportFacts + [
            'log_tail' => launch_log_tail($log),
        ]);
    }
    exit(1);
}

// 8. tell the next start where the instance is, then open the browser -----------------------------
desktop_state_write($dataDir, [
    'pid' => getmypid(),
    'server_pid' => $serverPid,
    'port' => $port,
    'url' => $url,
    'version' => desktop_version_of($codeRoot),
    'code_root' => $codeRoot,
    'data_dir' => $dataDir,
    'started_at' => gmdate('c'),
]);

if ($opts['browser']) {
    desktop_open_browser($url)
        ? launch_say('launch', 'ok', 'launch_opening')
        : launch_say('launch', 'warn', 'launch_browser_failed', ['url' => $url]);
}
launch_say('launch', 'ok', 'launch_running', ['url' => $url]);
fwrite(STDOUT, '       ' . desktop_t('launch_keepalive') . "\n");

// 9. keep the server alive until the operator (or the OS) stops us --------------------------------
while (true) {
    $status = proc_get_status($serverProcess);
    if (!$status['running']) {
        break;
    }
    usleep(250000);
}
$shutdown();
if (launch_stop_requested($dataDir)) {
    // `--stop` took the server down: a clean end, not a failure (the window stays closed).
    launch_say('launch', 'ok', 'launch_stopped');
    exit(0);
}
launch_say('launch', 'fail', 'launch_server_failed');
if ($reportStart) {
    launch_report('the built-in web server stopped unexpectedly', [], $reportFacts + [
        'log_tail' => launch_log_tail($log),
    ]);
}
exit(1);


