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

namespace Socly\Services;

/**
 * System cron entry of this instance: hourly `bin/maintenance.php run-due`, the same periodic
 * operations the app already runs on page loads. The entry gives the slow work a clock of its
 * own — the OCR of the scanned documents above all — so it does not wait for somebody to open a
 * page, and it keeps running when nobody does.
 *
 * The entry belongs to the instance, not to the server: it is recognised by the path of this
 * installation inside the crontab of the user running PHP, so two instances on the same machine
 * each keep their own line. It is added by the installer (InstallerService::finalize) and, for
 * instances installed before this feature, by the daily self-check of the scheduler
 * (MaintenanceService::ensureCron) or from Settings → Operazioni periodiche.
 *
 * Nothing here throws and nothing is required: when the hosting does not allow it (Windows,
 * desktop edition, exec disabled, crontab not available) the app keeps working on page loads and
 * the settings panel shows the exact line to paste by hand.
 */
final class CronService
{
    /** Hourly at minute 20: the schedule documented in bin/maintenance.php. */
    public const SCHEDULE = '20 * * * *';

    /** Trailing comment of our own line: whoever reads the crontab sees who wrote it. */
    public const MARKER = '# socly-maintenance';

    /** Why the entry could not be managed by Socly (empty = it can). */
    public const REASON_WINDOWS = 'windows';
    public const REASON_DESKTOP = 'desktop';
    public const REASON_DISABLED = 'exec_disabled';
    public const REASON_NO_PHP = 'php_missing';
    public const REASON_NO_CRONTAB = 'crontab_unavailable';
    public const REASON_WRITE_FAILED = 'write_failed';

    /**
     * The crontab line of this instance. Empty when the PHP CLI binary cannot be located: without
     * it there is nothing to schedule.
     */
    public function commandLine(): string
    {
        $php = $this->phpBinary();
        if ($php === '') {
            return '';
        }
        $env = '';
        if ($this->basePath() !== $this->codePath()) {
            // Split install (code and instance data in two folders): the CLI needs both roots.
            $env = 'SOCLY_CODE_PATH=' . escapeshellarg($this->codePath())
                . ' SOCLY_INSTANCE_PATH=' . escapeshellarg($this->basePath()) . ' ';
        }

        return self::SCHEDULE . ' ' . $env
            . escapeshellarg($php) . ' ' . escapeshellarg($this->script())
            . ' run-due >> ' . escapeshellarg(storage_path('logs/maintenance.log'))
            . ' 2>&1 ' . self::MARKER;
    }

    /**
     * Probe the crontab of the user running PHP.
     *
     * @return array{available:bool, installed:bool, line:string, reason:string}
     */
    public function status(): array
    {
        $line = $this->commandLine();
        $reason = $this->unavailableReason($line);
        if ($reason !== '') {
            return ['available' => false, 'installed' => false, 'line' => $line, 'reason' => $reason];
        }
        $crontab = $this->read();
        if (!$crontab['ok']) {
            return ['available' => false, 'installed' => false, 'line' => $line, 'reason' => $crontab['reason']];
        }

        return [
            'available' => true,
            'installed' => $this->containsEntry($crontab['content']),
            'line' => $line,
            'reason' => '',
        ];
    }

    /**
     * Add the entry when it is missing. The rest of the crontab is written back untouched: only
     * one line is appended (or nothing at all, when the entry is already there).
     *
     * @return array{ok:bool, installed:bool, changed:bool, line:string, reason:string}
     */
    public function ensure(): array
    {
        $status = $this->status();
        if (!$status['available']) {
            return [
                'ok' => false,
                'installed' => false,
                'changed' => false,
                'line' => $status['line'],
                'reason' => $status['reason'],
            ];
        }
        if ($status['installed']) {
            return ['ok' => true, 'installed' => true, 'changed' => false, 'line' => $status['line'], 'reason' => ''];
        }
        $crontab = $this->read();
        if (!$crontab['ok']) {
            return [
                'ok' => false,
                'installed' => false,
                'changed' => false,
                'line' => $status['line'],
                'reason' => $crontab['reason'],
            ];
        }
        $current = rtrim($crontab['content'], "\r\n");
        $content = ($current === '' ? '' : $current . "\n") . $status['line'] . "\n";
        $write = $this->run(['crontab', '-'], $content);
        if ($write['code'] !== 0) {
            $this->log('warning', 'cron.install_failed', [
                'code' => $write['code'],
                'error' => mb_substr(trim($write['err']), 0, 300),
            ]);

            return [
                'ok' => false,
                'installed' => false,
                'changed' => false,
                'line' => $status['line'],
                'reason' => self::REASON_WRITE_FAILED,
            ];
        }
        $this->log('info', 'cron.installed', ['line' => $status['line']]);

        return ['ok' => true, 'installed' => true, 'changed' => true, 'line' => $status['line'], 'reason' => ''];
    }

    /** Path of the CLI entry point this entry runs: it identifies the instance in the crontab. */
    private function script(): string
    {
        return $this->codePath() . '/bin/maintenance.php';
    }

    private function basePath(): string
    {
        return rtrim((string) base_path(), '/');
    }

    private function codePath(): string
    {
        return rtrim((string) code_path(), '/');
    }

    /** True when an active (not commented out) line already runs this installation. */
    private function containsEntry(string $content): bool
    {
        $script = $this->script();
        foreach (preg_split('/\R/', $content) ?: [] as $row) {
            $row = trim($row);
            if ($row === '' || str_starts_with($row, '#') || !str_contains($row, $script)) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Read the current crontab.
     *
     * @return array{ok:bool, content:string, reason:string}
     */
    private function read(): array
    {
        $result = $this->run(['crontab', '-l']);
        if ($result['code'] === 0) {
            return ['ok' => true, 'content' => $result['out'], 'reason' => ''];
        }
        // “no crontab for <user>” is not an error: the user simply has no entries yet.
        if (stripos($result['err'], 'no crontab') !== false) {
            return ['ok' => true, 'content' => '', 'reason' => ''];
        }

        return ['ok' => false, 'content' => '', 'reason' => self::REASON_NO_CRONTAB];
    }

    /** Reason why the entry cannot be managed here, '' when it can. */
    private function unavailableReason(string $line): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return self::REASON_WINDOWS;
        }
        if (function_exists('is_desktop_edition') && is_desktop_edition()) {
            return self::REASON_DESKTOP;
        }
        if (!$this->canRunProcesses()) {
            return self::REASON_DISABLED;
        }
        if ($line === '') {
            return self::REASON_NO_PHP;
        }

        return '';
    }

    private function canRunProcesses(): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return !in_array('proc_open', $disabled, true);
    }

    /** PHP CLI binary to write in the crontab, '' when none of the candidates exists. */
    private function phpBinary(): string
    {
        $candidates = [];
        if (PHP_SAPI === 'cli' && PHP_BINARY !== '') {
            $candidates[] = PHP_BINARY;
        }
        $candidates[] = rtrim((string) PHP_BINDIR, '/\\') . DIRECTORY_SEPARATOR . 'php';
        $candidates[] = '/usr/bin/php';
        $candidates[] = '/usr/local/bin/php';
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * Run a command without a shell (nothing that ends up in the crontab is ever interpolated).
     *
     * @param list<string> $command
     * @return array{code:int, out:string, err:string}
     */
    private function run(array $command, ?string $stdin = null): array
    {
        $pipes = [];
        $process = @proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            return ['code' => -1, 'out' => '', 'err' => 'spawn_failed'];
        }
        if ($stdin !== null) {
            fwrite($pipes[0], $stdin);
        }
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['code' => proc_close($process), 'out' => $out, 'err' => $err];
    }

    /** @param array<string,mixed> $context */
    private function log(string $level, string $event, array $context = []): void
    {
        try {
            $logger = app('logger');
            if ($level === 'warning') {
                $logger->warning($event, $context);

                return;
            }
            $logger->info($event, $context);
        } catch (\Throwable) {
            // Logging must never break the installation or the scheduler.
        }
    }
}

