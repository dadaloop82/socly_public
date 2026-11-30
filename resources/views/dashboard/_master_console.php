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

/**
 * Maintenance console for the platform SuperAdmin (dashboard).
 *
 * Rendered only when DashboardController detected an active maintenance session;
 * every value is printed escaped. The panel is compact: the identity rows stay visible, every
 * operational block (periodic jobs, outbound mail, operators, log tail, environment) is a
 * collapsible <details> whose summary already carries the numbers.
 *
 * @var array{
 *   account:array{id:int,name:string,email:string,session_user_id:int},
 *   current:array{at:string,ip:string}|null,
 *   previous:array{at:string,ip:string}|null,
 *   recent_users:list<array{id:int,name:string,email:string,at:string,ip:string}>,
 *   problems:list<array{at:string,level:string,message:string}>,
 *   jobs:array{last_sweep:int,checked_at:int,jobs:list<array{id:string,label:string,enabled:bool,last_run:int,next_run:int,due:bool}>},
 *   mail:array{configured:bool,ready:bool,total:int,failed:int,today:int,week:int,last_at:string},
 *   environment:array{version:string,edition:string,php:string,timezone:string,database:string}
 * } $console
 */
$account = $console['account'];
$current = $console['current'];
$previous = $console['previous'];
$recentUsers = is_array($console['recent_users'] ?? null) ? $console['recent_users'] : [];
$problems = is_array($console['problems'] ?? null) ? $console['problems'] : [];
$jobs = is_array($console['jobs'] ?? null) ? $console['jobs'] : [];
$jobs += ['last_sweep' => 0, 'checked_at' => 0, 'jobs' => []];
$jobRows = is_array($jobs['jobs'] ?? null) ? $jobs['jobs'] : [];
$dueJobs = 0;
foreach ($jobRows as $jobRow) {
    if (!empty($jobRow['enabled']) && !empty($jobRow['due'])) {
        $dueJobs++;
    }
}
$mail = is_array($console['mail'] ?? null) ? $console['mail'] : [];
$mail += ['configured' => false, 'ready' => false, 'total' => 0, 'failed' => 0, 'today' => 0, 'week' => 0, 'last_at' => ''];
$environment = is_array($console['environment'] ?? null) ? $console['environment'] : [];
$environment += ['version' => '', 'edition' => '', 'php' => '', 'timezone' => '', 'database' => ''];
$levelClass = static fn (string $level): string => match (strtoupper($level)) {
    'ERROR' => 'master-console-log-level--error',
    'WARNING' => 'master-console-log-level--warning',
    default => 'master-console-log-level--anomaly',
};
$stamp = static fn (int $value): string => $value > 0 ? format_datetime(date('Y-m-d H:i:s', $value)) : '—';
?>
<details class="panel master-console" aria-labelledby="master-console-title" open>
    <summary class="master-console-head" title="<?= e(__('master_console.toggle_hint')) ?>">
        <h2 class="master-console-title" id="master-console-title"><?= e(__('master_console.title')) ?></h2>
        <span class="master-console-subtitle"><?= e(__('master_console.subtitle')) ?></span>
    </summary>

    <dl class="master-console-meta">
        <dt><?= e(__('master_console.connected_label')) ?></dt>
        <dd><?= e(__('master_console.connected_value', ['name' => $account['name'], 'email' => $account['email']])) ?></dd>

        <dt><?= e(__('master_console.session_label')) ?></dt>
        <dd>
            <?php if ($current !== null): ?>
                <?= e(__('master_console.session_value', [
                    'at' => format_datetime($current['at']),
                    'ip' => $current['ip'] !== '' ? $current['ip'] : '—',
                ])) ?>
            <?php else: ?>
                <?= e(__('master_console.session_unknown')) ?>
            <?php endif; ?>
        </dd>

        <dt><?= e(__('master_console.last_label')) ?></dt>
        <dd>
            <?php if ($previous !== null): ?>
                <?= e(__('master_console.last_value', [
                    'at' => format_datetime($previous['at']),
                    'ip' => $previous['ip'] !== '' ? $previous['ip'] : '—',
                ])) ?>
            <?php else: ?>
                <?= e(__('master_console.last_never')) ?>
            <?php endif; ?>
        </dd>
    </dl>

    <details class="master-console-section">
        <summary class="master-console-section-head">
            <span class="master-console-section-title"><?= e(__('master_console.section_jobs')) ?></span>
            <span class="master-console-section-meta"><?= e(__('master_console.jobs_count', [
                'count' => (string) count($jobRows),
                'due' => (string) $dueJobs,
            ])) ?></span>
        </summary>
        <p class="master-console-note">
            <?= e((int) ($jobs['last_sweep'] ?? 0) > 0
                ? __('master_console.jobs_last_sweep', ['at' => $stamp((int) $jobs['last_sweep'])])
                : __('master_console.jobs_never_swept')) ?>
            · <?= e(__('master_console.jobs_checked', ['at' => $stamp((int) ($jobs['checked_at'] ?? 0))])) ?>
        </p>
        <?php if ($jobRows === []): ?>
            <p class="master-console-empty"><?= e(__('master_console.jobs_empty')) ?></p>
        <?php else: ?>
            <ul class="master-console-jobs">
                <?php foreach ($jobRows as $jobRow): ?>
                    <li class="master-console-job">
                        <span class="master-console-job-name"><?= e((string) ($jobRow['label'] ?? '')) ?></span>
                        <span class="master-console-job-state <?= !empty($jobRow['enabled']) ? 'is-on' : 'is-off' ?>">
                            <?= e(!empty($jobRow['enabled']) ? __('master_console.job_state_on') : __('master_console.job_state_off')) ?>
                        </span>
                        <span class="master-console-job-time">
                            <?= e(__('master_console.job_last_run')) ?>: <?= e($stamp((int) ($jobRow['last_run'] ?? 0))) ?>
                        </span>
                        <span class="master-console-job-time">
                            <?php if (!empty($jobRow['enabled']) && !empty($jobRow['due'])): ?>
                                <span class="master-console-job-due"><?= e(__('master_console.job_due')) ?></span>
                            <?php else: ?>
                                <?= e(__('master_console.job_next_run')) ?>: <?= e($stamp((int) ($jobRow['next_run'] ?? 0))) ?>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </details>

    <details class="master-console-section">
        <summary class="master-console-section-head">
            <span class="master-console-section-title"><?= e(__('master_console.section_mail')) ?></span>
            <span class="master-console-section-meta"><?= e(__('master_console.mail_badge', [
                'today' => (string) (int) $mail['today'],
                'state' => (string) (!empty($mail['ready'])
                    ? __('master_console.mail_state_on')
                    : (!empty($mail['configured']) ? __('master_console.mail_state_pending') : __('master_console.mail_state_off'))),
            ])) ?></span>
        </summary>
        <ul class="master-console-facts">
            <li><span><?= e(__('master_console.mail_today')) ?></span><strong><?= (int) $mail['today'] ?></strong></li>
            <li><span><?= e(__('master_console.mail_week')) ?></span><strong><?= (int) $mail['week'] ?></strong></li>
            <li><span><?= e(__('master_console.mail_total')) ?></span><strong><?= (int) $mail['total'] ?></strong></li>
            <li><span><?= e(__('master_console.mail_failed')) ?></span><strong><?= (int) $mail['failed'] ?></strong></li>
            <li>
                <span><?= e(__('master_console.mail_last')) ?></span>
                <strong><?= e((string) ($mail['last_at'] ?? '') !== '' ? format_datetime((string) $mail['last_at']) : __('master_console.mail_never')) ?></strong>
            </li>
        </ul>
    </details>

    <details class="master-console-section">
        <summary class="master-console-section-head">
            <span class="master-console-section-title"><?= e(__('master_console.recent_users_title')) ?></span>
            <span class="master-console-section-meta"><?= (int) count($recentUsers) ?></span>
        </summary>
        <?php if ($recentUsers === []): ?>
            <p class="master-console-empty"><?= e(__('master_console.recent_users_empty')) ?></p>
        <?php else: ?>
            <ul class="master-console-users">
                <?php foreach ($recentUsers as $recent): ?>
                    <li class="master-console-user">
                        <span class="master-console-user-time"><?= e(format_datetime($recent['at'])) ?></span>
                        <span class="master-console-user-name"><?= e($recent['name']) ?></span>
                        <span class="master-console-user-email"><?= e($recent['email']) ?></span>
                        <span class="master-console-user-ip"><?= e($recent['ip'] !== '' ? $recent['ip'] : '—') ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </details>

    <details class="master-console-section">
        <summary class="master-console-section-head">
            <span class="master-console-section-title"><?= e(__('master_console.logs_title')) ?></span>
            <span class="master-console-section-meta"><?= (int) count($problems) ?></span>
        </summary>
        <?php if ($problems === []): ?>
            <p class="master-console-empty"><?= e(__('master_console.logs_empty')) ?></p>
        <?php else: ?>
            <ul class="master-console-logs">
                <?php foreach ($problems as $problem): ?>
                    <li class="master-console-log">
                        <span class="master-console-log-time"><?= e(format_datetime($problem['at'])) ?></span>
                        <span class="master-console-log-level <?= e($levelClass($problem['level'])) ?>"><?= e($problem['level']) ?></span>
                        <span class="master-console-log-text"><?= e($problem['message']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (can('audit.view')): ?>
            <p class="master-console-note">
                <a class="master-console-link" href="<?= e(url('/audit')) ?>"><?= e(__('master_console.open_audit')) ?></a>
            </p>
        <?php endif; ?>
    </details>

    <details class="master-console-section">
        <summary class="master-console-section-head">
            <span class="master-console-section-title"><?= e(__('master_console.section_environment')) ?></span>
            <span class="master-console-section-meta"><?= e($environment['version'] !== '' ? 'v' . $environment['version'] : '') ?></span>
        </summary>
        <dl class="master-console-meta master-console-meta--compact">
            <?php if ($environment['version'] !== ''): ?>
                <dt><?= e(__('master_console.env_version')) ?></dt>
                <dd><?= e($environment['version']) ?></dd>
            <?php endif; ?>
            <?php if ($environment['edition'] !== ''): ?>
                <dt><?= e(__('master_console.env_edition')) ?></dt>
                <dd><?= e($environment['edition']) ?></dd>
            <?php endif; ?>
            <?php if ($environment['php'] !== ''): ?>
                <dt><?= e(__('master_console.env_php')) ?></dt>
                <dd><?= e($environment['php']) ?></dd>
            <?php endif; ?>
            <?php if ($environment['database'] !== ''): ?>
                <dt><?= e(__('master_console.env_database')) ?></dt>
                <dd><?= e($environment['database']) ?></dd>
            <?php endif; ?>
            <?php if ($environment['timezone'] !== ''): ?>
                <dt><?= e(__('master_console.env_timezone')) ?></dt>
                <dd><?= e($environment['timezone']) ?></dd>
            <?php endif; ?>
        </dl>
    </details>
</details>
