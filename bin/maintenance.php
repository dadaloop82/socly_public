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
 * Run the periodic operations registered in Settings → Operazioni periodiche.
 *
 * Usage:
 *   php bin/maintenance.php              # run the jobs that are due (respects the switches)
 *   php bin/maintenance.php run-due      # same, for a system cron
 *   php bin/maintenance.php run <id>     # force one job now (ids come from `list`)
 *   php bin/maintenance.php list         # registry, state and next run
 *   php bin/maintenance.php cron         # system cron entry: state and line
 *   php bin/maintenance.php cron --install  # add the entry to this user's crontab
 *
 * Cron (hourly):
 *   20 * * * * php /path/to/socly/bin/maintenance.php run-due >> /path/to/socly/storage/logs/maintenance.log 2>&1
 *
 * The instance installs that entry by itself in the crontab of the user running PHP
 * (CronService: at the end of the installation, then a daily self-check from the scheduler or
 * the button in Settings → Operazioni periodiche).
 *
 * Authenticated requests already run the same registry (at most every 5 minutes, then only the
 * jobs whose frequency is over), so the entry matters on installations that stay idle: it is
 * what gives the OCR of the scanned documents a clock of its own.
 *
 * Exit codes: 0 = ok, 1 = one job failed or the command is unknown.
 */

$codePath = getenv('SOCLY_CODE_PATH') ?: dirname(__DIR__);
if (!defined('SOCLY_CODE_PATH')) {
    define('SOCLY_CODE_PATH', rtrim((string) $codePath, '/'));
}
if (!defined('SOCLY_INSTANCE_PATH')) {
    define('SOCLY_INSTANCE_PATH', SOCLY_CODE_PATH);
}

require SOCLY_CODE_PATH . '/vendor/autoload.php';
$app = require SOCLY_CODE_PATH . '/bootstrap/app.php';

$args = array_slice($argv ?? [], 1);
$command = (string) ($args[0] ?? 'run-due');

/** @var \Socly\Services\MaintenanceService $maintenance */
$maintenance = $app->get(\Socly\Services\MaintenanceService::class);

@set_time_limit(0);

if ($command === 'list') {
    foreach ($maintenance->jobsForUi() as $job) {
        printf(
            "%-34s %-9s %-14s last=%-16s next=%s\n",
            $job['id'],
            $job['enabled'] ? 'enabled' : 'disabled',
            $job['frequency'],
            $job['last_run'] > 0 ? date('Y-m-d H:i', $job['last_run']) : 'never',
            $job['next_run'] > 0 ? date('Y-m-d H:i', $job['next_run']) : '-'
        );
    }
    exit(0);
}

if ($command === 'run') {
    $job = (string) ($args[1] ?? '');
    $result = $maintenance->run($job, 'cli');
    if (!$result['ok']) {
        fwrite(STDERR, 'Job sconosciuto o fallito: ' . $job . PHP_EOL);
        exit(1);
    }
    echo $job . ': ' . $result['count'] . PHP_EOL;
    exit(0);
}

if ($command === 'cron') {
    /** @var \Socly\Services\CronService $cron */
    $cron = $app->get(\Socly\Services\CronService::class);
    if (in_array('--install', $args, true)) {
        $result = $cron->ensure();
        if ($result['line'] !== '') {
            echo $result['line'] . PHP_EOL;
        }
        if (!$result['ok']) {
            fwrite(STDERR, 'Cron non installato: ' . $result['reason'] . PHP_EOL);
            exit(1);
        }
        echo $result['changed'] ? 'Cron installato.' . PHP_EOL : 'Cron già presente.' . PHP_EOL;
        exit(0);
    }
    $status = $cron->status();
    if ($status['installed']) {
        echo 'installato' . PHP_EOL;
    } elseif ($status['available']) {
        echo 'non installato' . PHP_EOL;
    } else {
        echo 'non gestibile da qui: ' . $status['reason'] . PHP_EOL;
    }
    if ($status['line'] !== '') {
        echo $status['line'] . PHP_EOL;
    }
    exit(0);
}

if ($command !== 'run-due') {
    fwrite(STDERR, 'Comando sconosciuto: ' . $command . PHP_EOL);
    exit(1);
}

$done = 0;
$failed = 0;
foreach (array_keys($maintenance->jobs()) as $job) {
    if (!$maintenance->isEnabled($job) || !$maintenance->isDue($job)) {
        continue;
    }
    $result = $maintenance->run($job, 'cli');
    if ($result['ok']) {
        echo $job . ': ' . $result['count'] . PHP_EOL;
        $done++;
        continue;
    }
    fwrite(STDERR, $job . ': FAILED' . PHP_EOL);
    $failed++;
}
if ($done === 0 && $failed === 0) {
    echo 'Nessuna operazione periodica in scadenza.' . PHP_EOL;
}
exit($failed > 0 ? 1 : 0);
