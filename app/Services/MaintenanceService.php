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
 * Periodic operations (“cron” in Settings): one registry of jobs, each with its own frequency,
 * enable switch and last-run timestamp.
 *
 * Nothing here needs an operating-system cron: a throttled check on ordinary authenticated
 * requests (AuthMiddleware) runs the jobs that are due, exactly like the recurring cash-book
 * entries already did. The same jobs can be forced from Settings → Operazioni periodiche or from
 * `bin/maintenance.php`, whose hourly entry is installed on the server by CronService (a daily
 * self-check here makes sure it is there, so the scans do not depend on a page load).
 */
final class MaintenanceService
{
    /** Quick check marker: on a normal page load the scheduler only costs a stat(). */
    private const RUN_MARKER = 'cache/maintenance_run.txt';

    /** Minimum seconds between two automatic checks. */
    public const CHECK_SECONDS = 300;

    private const ENABLED_KEY = 'maintenance.job.%s.enabled';
    private const LAST_RUN_KEY = 'maintenance.job.%s.last_run';
    /** Last time a whole sweep ran (even when no job was due): the console shows it. */
    private const LAST_SWEEP_KEY = 'maintenance.last_sweep';
    /** Cron entry of the instance: last probe and outcome (self-check, at most once a day). */
    private const CRON_CHECK_KEY = 'maintenance.cron.checked_at';
    private const CRON_STATE_KEY = 'maintenance.cron.state';
    private const CRON_CHECK_SECONDS = 86400;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AuditService $audit,
        private readonly RecurringService $recurring,
        private readonly TreasuryService $treasury,
        private readonly DocumentTextService $documentTexts,
        private readonly CronService $cron
    ) {
    }

    /**
     * Registry of the periodic operations.
     *
     * `interval` is in seconds; the handler receives ($ip, $userId) and returns how many elements
     * it processed (shown in the flash message). Add an entry here and the job appears by itself in
     * Settings → Operazioni periodiche.
     *
     * @return array<string, array{label:string, lede:string, interval:int, handler:callable}>
     */
    public function jobs(): array
    {
        return [
            'treasury.recurring' => [
                'label' => 'maintenance.job_recurring',
                'lede' => 'maintenance.job_recurring_lede',
                'interval' => 3600,
                'handler' => function (string $ip, ?int $userId): int {
                    if (!component_enabled('treasury')) {
                        return 0;
                    }
                    return $this->recurring->runDue($ip, $userId);
                },
            ],
            'treasury.link_counterparties' => [
                'label' => 'maintenance.job_link_counterparties',
                'lede' => 'maintenance.job_link_counterparties_lede',
                'interval' => 86400,
                'handler' => function (string $ip, ?int $userId): int {
                    if (!component_enabled('treasury')) {
                        return 0;
                    }
                    return $this->treasury->linkCounterpartiesToMembers($ip)['movements'];
                },
            ],
            'documents.text_index' => [
                'label' => 'maintenance.job_document_text',
                'lede' => 'maintenance.job_document_text_lede',
                // Every 15 minutes: a newly uploaded PDF enters the archive search within the
                // quarter hour. OCR is slow, so a check triggered by a page load only reads the
                // PDFs with a text layer and leaves the scans to the CLI cron or “run now”.
                'interval' => 900,
                'handler' => function (string $ip, ?int $userId): int {
                    if (!component_enabled('documents')) {
                        return 0;
                    }
                    $allowOcr = PHP_SAPI === 'cli' || $userId !== null;

                    return $this->documentTexts->processPending(
                        $allowOcr ? 3 : 2,
                        $allowOcr ? 90 : 15,
                        $allowOcr
                    );
                },
            ],
        ];
    }

    /**
     * Jobs ready for the settings table (labels translated, state resolved).
     *
     * @return list<array{id:string,label:string,lede:string,interval:int,frequency:string,enabled:bool,last_run:int,next_run:int}>
     */
    public function jobsForUi(): array
    {
        $out = [];
        foreach ($this->jobs() as $id => $job) {
            $out[] = [
                'id' => $id,
                'label' => (string) __($job['label']),
                'lede' => (string) __($job['lede']),
                'interval' => (int) $job['interval'],
                'frequency' => $this->frequencyLabel((int) $job['interval']),
                'enabled' => $this->isEnabled($id),
                'last_run' => $this->lastRun($id),
                'next_run' => $this->nextRun($id),
            ];
        }

        return $out;
    }

    public function has(string $job): bool
    {
        return isset($this->jobs()[$job]);
    }

    /** Translated label of a job, '' when the id is unknown. */
    public function jobLabel(string $job): string
    {
        $jobs = $this->jobs();

        return isset($jobs[$job]) ? (string) __($jobs[$job]['label']) : '';
    }

    public function isEnabled(string $job): bool
    {
        if (!$this->has($job)) {
            return false;
        }

        return (string) $this->settings->get(sprintf(self::ENABLED_KEY, $job), '1') !== '0';
    }

    public function setEnabled(string $job, bool $enabled, string $ip = 'system'): bool
    {
        if (!$this->has($job)) {
            return false;
        }
        $this->settings->set(sprintf(self::ENABLED_KEY, $job), $enabled ? '1' : '0');
        $this->audit->log('maintenance.job_toggled', 'maintenance', $job, null, [
            'job' => $job,
            'enabled' => $enabled,
        ], $ip);

        return true;
    }

    /** Unix timestamp of the last successful run, 0 when it never ran. */
    public function lastRun(string $job): int
    {
        if (!$this->has($job)) {
            return 0;
        }

        return max(0, (int) $this->settings->get(sprintf(self::LAST_RUN_KEY, $job), 0));
    }

    /** Unix timestamp when the job becomes due again, 0 when it never ran. */
    public function nextRun(string $job): int
    {
        if (!$this->has($job)) {
            return 0;
        }
        $last = $this->lastRun($job);

        return $last > 0 ? $last + (int) $this->jobs()[$job]['interval'] : 0;
    }

    public function isDue(string $job, ?int $now = null): bool
    {
        if (!$this->has($job)) {
            return false;
        }
        $last = $this->lastRun($job);
        if ($last < 1) {
            return true;
        }

        return ($now ?? time()) - $last >= (int) $this->jobs()[$job]['interval'];
    }

    /**
     * Run one job now (Settings button or CLI). The last-run timestamp is stored only on success,
     * so a failed job is retried at the next check.
     *
     * @return array{ok:bool,count:int}
     */
    public function run(string $job, string $ip = 'system', ?int $userId = null): array
    {
        $jobs = $this->jobs();
        if (!isset($jobs[$job])) {
            return ['ok' => false, 'count' => 0];
        }
        $handler = function () use ($jobs, $job, $ip, $userId): array {
            try {
                $count = (int) ($jobs[$job]['handler'])($ip, $userId);
            } catch (\Throwable $e) {
                try {
                    app('logger')->error('maintenance.job_failed', [
                        'job' => $job,
                        'message' => $e->getMessage(),
                    ]);
                } catch (\Throwable) {
                    // The logger itself must not break the scheduler.
                }
                // A failed run is exactly what the activity log has to show.
                $this->audit->log('maintenance.job_failed', 'cron', $job, null, [
                    'job' => $job,
                    'message' => mb_substr($e->getMessage(), 0, 500),
                ], $ip);

                return ['ok' => false, 'count' => 0];
            }
            $this->settings->set(sprintf(self::LAST_RUN_KEY, $job), time());
            // The hourly recurring check would otherwise write an audit line every hour with “0 done”.
            if ($count > 0 || $userId !== null) {
                $this->audit->log('maintenance.job_run', 'cron', $job, null, [
                    'job' => $job,
                    'count' => $count,
                    'user_id' => $userId,
                ], $ip);
            }

            return ['ok' => true, 'count' => $count];
        };

        // A run without an operator (CLI cron, throttled automatic check) is attributed to the job:
        // every audit row it produces says “Cron: <job>”, never the anonymous “Sistema”.
        return $userId === null
            ? AuditService::runAsCron($job, $handler)
            : $handler();
    }

    /**
     * Run every enabled job that is due. Used by the CLI/cron: no global throttle, only the
     * per-job frequency.
     *
     * @return array<string,int> job id => processed elements
     */
    public function runDue(string $ip = 'cron', ?int $userId = null): array
    {
        // Timestamp of the last whole sweep: the console distinguishes “no job was due” from
        // “the scheduler never ran”.
        $this->settings->set(self::LAST_SWEEP_KEY, time());
        // Every instance owns its cron entry: the self-check runs on the sweep (at most once a
        // day) and is a no-op when the entry is already in the crontab.
        $this->ensureCron(false, $ip);
        $done = [];
        foreach (array_keys($this->jobs()) as $job) {
            if (!$this->isEnabled($job) || !$this->isDue($job)) {
                continue;
            }
            $result = $this->run($job, $ip, $userId);
            if ($result['ok']) {
                $done[$job] = $result['count'];
            }
        }

        return $done;
    }

    /**
     * Install the system cron entry of this instance when it is missing. The crontab is probed at
     * most once a day: on a hosting where cron cannot be used the failed attempt must not cost a
     * process spawn on every sweep.
     *
     * @return array{ok:bool, installed:bool, changed:bool, line:string, reason:string}
     */
    public function ensureCron(bool $force = false, string $ip = 'system'): array
    {
        $checkedAt = (int) $this->settings->get(self::CRON_CHECK_KEY, 0);
        $state = (string) $this->settings->get(self::CRON_STATE_KEY, '');
        if (!$force && $checkedAt > 0 && (time() - $checkedAt) < self::CRON_CHECK_SECONDS) {
            return [
                'ok' => $state === 'installed',
                'installed' => $state === 'installed',
                'changed' => false,
                'line' => $this->cron->commandLine(),
                'reason' => $state === 'installed' ? '' : $state,
            ];
        }
        $result = $this->cron->ensure();
        $this->settings->set(self::CRON_CHECK_KEY, time());
        $this->settings->set(self::CRON_STATE_KEY, $result['installed']
            ? 'installed'
            : ($result['reason'] !== '' ? $result['reason'] : 'failed'));
        if ($result['changed']) {
            $audit = function () use ($result, $ip): void {
                $this->audit->log('maintenance.cron_installed', 'cron', 'maintenance.cron', null, [
                    'line' => $result['line'],
                ], $ip);
            };
            // Without an operator (page-load sweep) the row is attributed to the operation itself.
            $force ? $audit() : AuditService::runAsCron('maintenance.cron', $audit);
        }

        return $result;
    }

    /**
     * State of the cron entry for the settings panel: what the last check saw, no probe (the
     * panel must not spawn a process to draw a page).
     *
     * @return array{installed:bool, checked_at:int, state:string, line:string}
     */
    public function cronSnapshot(): array
    {
        $state = (string) $this->settings->get(self::CRON_STATE_KEY, '');

        return [
            'installed' => $state === 'installed',
            'checked_at' => max(0, (int) $this->settings->get(self::CRON_CHECK_KEY, 0)),
            'state' => $state,
            'line' => $this->cron->commandLine(),
        ];
    }

    /**
     * Compact state of the scheduler for the maintenance console: last sweep, last automatic check
     * and one row per job (enabled, last/next run, whether it is due).
     *
     * @return array{
     *   last_sweep:int,
     *   checked_at:int,
     *   jobs:list<array{id:string,label:string,enabled:bool,last_run:int,next_run:int,due:bool}>
     * }
     */
    public function consoleSnapshot(): array
    {
        $jobs = [];
        foreach ($this->jobs() as $id => $job) {
            $jobs[] = [
                'id' => $id,
                'label' => (string) __($job['label']),
                'enabled' => $this->isEnabled($id),
                'last_run' => $this->lastRun($id),
                'next_run' => $this->nextRun($id),
                'due' => $this->isDue($id),
            ];
        }

        return [
            'last_sweep' => max(0, (int) $this->settings->get(self::LAST_SWEEP_KEY, 0)),
            'checked_at' => self::lastCheckAt(),
            'jobs' => $jobs,
        ];
    }

    /** Timestamp of the last throttled automatic check (0 = it never ran). */
    public static function lastCheckAt(): int
    {
        $marker = storage_path(self::RUN_MARKER);

        return is_file($marker) ? (int) filemtime($marker) : 0;
    }

    /**
     * Automatic check on authenticated requests: at most once every CHECK_SECONDS, then only the
     * jobs whose interval is over. The marker file keeps the ordinary page load cheap.
     *
     * @return array<string,int>
     */
    public function runDueThrottled(string $ip = 'system', ?int $userId = null): array
    {
        if (!self::checkIsDue(self::CHECK_SECONDS)) {
            return [];
        }
        $marker = storage_path(self::RUN_MARKER);
        $dir = dirname($marker);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        // Touch before running: two requests must not start the same job together.
        @touch($marker);

        return $this->runDue($ip, $userId);
    }

    public static function checkIsDue(int $seconds = self::CHECK_SECONDS): bool
    {
        $marker = storage_path(self::RUN_MARKER);
        $last = is_file($marker) ? (int) filemtime($marker) : 0;

        return $last < 1 || (time() - $last) >= max(60, $seconds);
    }

    /** Frequency as a translated label (“Ogni ora”, “Ogni giorno”, …). */
    public function frequencyLabel(int $seconds): string
    {
        $seconds = max(60, $seconds);
        if ($seconds % 86400 === 0) {
            $days = (int) ($seconds / 86400);

            return (string) ($days === 1
                ? __('maintenance.frequency_day')
                : __('maintenance.frequency_days', ['count' => (string) $days]));
        }
        if ($seconds % 3600 === 0) {
            $hours = (int) ($seconds / 3600);

            return (string) ($hours === 1
                ? __('maintenance.frequency_hour')
                : __('maintenance.frequency_hours', ['count' => (string) $hours]));
        }
        $minutes = max(1, (int) round($seconds / 60));

        return (string) ($minutes === 1
            ? __('maintenance.frequency_minute')
            : __('maintenance.frequency_minutes', ['count' => (string) $minutes]));
    }
}
