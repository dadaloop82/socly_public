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
 * OTA update of the stand-alone (desktop) edition.
 *
 * The desktop install has no git checkout and no in-app installer: new code arrives as a release
 * asset of the public repository (`desktop-v<version>` tag, `socly-desktop-<version>-<target>`
 * archive). This script
 *
 *   1. resolves the newest `desktop-v*` release (GitHub API, no credentials: public repo; the
 *      pages are merged because the list is ordered by tag name, not by version),
 *   2. compares it with the running `VERSION`,
 *   3. resolves the SHA-256 of the archive for this machine's target and downloads it: the
 *      release `SHA256SUMS` asset (signed by `SHA256SUMS.sig` when `desktop/ota_key.php` carries
 *      the public key of the channel), the `digest` field GitHub reports for the upload otherwise,
 *   4. unpacks it under `<data>/versions/<version>` and activates it in `<data>/run/active.json`:
 *      the launcher starts the app from that folder from the next start on,
 *   5. caches the release data in `<data>/update/release.json`, where the in-app banner reads it.
 *
 * A version that does not pass the launcher pre-flight is rolled back by `launch.php`, so the
 * previous tree stays usable. The bundled PHP runtime is never replaced: the `runtime/` folder of
 * the archive is dropped, only the code is installed.
 *
 * Usage: php desktop/update.php [--check] [--no-install] [--force] [--data-dir=<path>]
 *                               [--lang=it|de|en] [--text]
 * Exit codes: 0 = updated / already up to date / skipped, 1 = the update could not be prepared.
 */

require_once __DIR__ . '/support.php';

/** Public repository holding the desktop releases (assets are downloadable without an account). */
const UPDATE_REPO = 'dadaloop82/socly_public';
const UPDATE_PAGE_SIZE = 100;
/** Pages read at most when a page comes back full (GitHub caps `per_page` at 100). */
const UPDATE_MAX_PAGES = 3;
/** Code trees kept under `<data>/versions`: the active one and the rollback target. */
const UPDATE_KEEP_VERSIONS = 2;
const UPDATE_DISK_FACTOR = 3;
const UPDATE_NOTES_MAX = 4000;

/** @return array{data_dir:string,install:bool,force:bool} */
function update_options(array $argv): array
{
    $opts = [
        'data_dir' => (string) (getenv('SOCLY_DATA_DIR') ?: ''),
        'install' => true,
        'force' => false,
    ];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--data-dir=')) {
            $opts['data_dir'] = rtrim(substr($arg, 11), '/\\');
        } elseif (str_starts_with($arg, '--lang=')) {
            desktop_lang(substr($arg, 7));
        } elseif ($arg === '--no-install') {
            $opts['install'] = false;
        } elseif ($arg === '--force') {
            $opts['force'] = true;
        } elseif ($arg === '--check') {
            $opts['install'] = false;   // resolve the release only: no download, no activation
        } elseif ($arg === '--text' || $arg === '--json') {
            continue;   // rendering mode is handled by desktop_row_emit()
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, desktop_t('upd_usage') . "\n");
            exit(0);
        } else {
            fwrite(STDERR, "Unknown option: {$arg}\n");
            exit(2);
        }
    }
    return $opts;
}

/** GitHub API endpoint listing the releases (overridable for mirrors and local tests). */
function update_releases_url(): string
{
    $override = getenv('SOCLY_DESKTOP_RELEASES_URL');
    if (is_string($override) && trim($override) !== '') {
        return trim($override);
    }
    return 'https://api.github.com/repos/' . update_repo_slug() . '/releases?per_page=' . UPDATE_PAGE_SIZE;
}

/** Repository slug used in the cached state (same default as the listing endpoint). */
function update_repo_slug(): string
{
    $repo = getenv('SOCLY_DESKTOP_REPO');
    return is_string($repo) && trim($repo) !== '' ? trim($repo) : UPDATE_REPO;
}

/**
 * Newest published `desktop-v*` release that ships an archive for this machine.
 *
 * The app releases of the same repository carry different tags, so the desktop channel picks its
 * own. A release that did not build this platform is skipped instead of blocking the channel: a
 * release published without the Linux archive must not make the next Linux version unreachable
 * (`upd_no_asset`). Only when no release carries an asset for the target at all the newest
 * release is returned, so the banner can still report it and the download step explains why it
 * cannot install it.
 *
 * @param list<array<string,mixed>> $releases
 * @return array<string,mixed>|null
 */
function update_release_pick(array $releases, string $target): ?array
{
    $best = null;
    $bestVersion = '';
    $newest = null;
    $newestVersion = '';
    foreach ($releases as $release) {
        if (!is_array($release) || !empty($release['draft'])) {
            continue;
        }
        $tag = (string) ($release['tag_name'] ?? '');
        if (!str_starts_with($tag, 'desktop-v')) {
            continue;
        }
        $version = substr($tag, strlen('desktop-v'));
        if (preg_match('/^[0-9]+(\.[0-9]+){1,3}([.-][0-9A-Za-z]+)*$/', $version) !== 1) {
            continue;
        }
        if ($newest === null || version_compare($version, $newestVersion, '>')) {
            $newest = $release;
            $newestVersion = $version;
        }
        if (update_asset_pick($release, $version, $target) === null) {
            continue;
        }
        if ($best === null || version_compare($version, $bestVersion, '>')) {
            $best = $release;
            $bestVersion = $version;
        }
    }
    return $best ?? $newest;
}

/**
 * Release asset of this machine (`socly-desktop-<version>-<target>.tar.gz|.zip`).
 *
 * @param array<string,mixed> $release
 * @return array{name:string,url:string,size:int,digest:string}|null
 */
function update_asset_pick(array $release, string $version, string $target): ?array
{
    $assets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
    $expected = 'socly-desktop-' . $version . '-' . $target;
    $suffix = str_starts_with($target, 'windows') ? '.zip' : '.tar.gz';
    foreach ($assets as $asset) {
        if (!is_array($asset) || (string) ($asset['name'] ?? '') !== $expected . $suffix) {
            continue;
        }
        return [
            'name' => (string) $asset['name'],
            'url' => (string) ($asset['browser_download_url'] ?? ''),
            'size' => (int) ($asset['size'] ?? 0),
            'digest' => (string) ($asset['digest'] ?? ''),
        ];
    }
    return null;
}

/**
 * Remaining pages of the releases endpoint (page 1 is already loaded).
 *
 * The endpoint lists the releases by tag name, not by version — `desktop-v1.17.9` comes before
 * `desktop-v1.17.31` and a new series (`desktop-v1.18.1`) sorts below every `1.17.x`. A full page
 * therefore does not mean the whole channel has been seen: the following pages are merged until
 * one comes back short, an error is ignored (what has been read is still usable).
 *
 * @param list<array<string,mixed>> $first
 * @return list<array<string,mixed>>
 */
function update_releases_more(array $first, string $url): array
{
    $all = $first;
    $separator = str_contains($url, '?') ? '&' : '?';
    for ($page = 2; $page <= UPDATE_MAX_PAGES; $page++) {
        $response = desktop_http($url . $separator . 'page=' . $page, 15.0);
        if ($response['status'] !== 200) {
            break;
        }
        $batch = json_decode($response['body'], true);
        if (!is_array($batch)) {
            break;
        }
        foreach ($batch as $release) {
            if (is_array($release)) {
                $all[] = $release;
            }
        }
        if (count($batch) < UPDATE_PAGE_SIZE) {
            break;
        }
    }
    return $all;
}

/**
 * Public key of the OTA channel (`desktop/ota_key.php`). Empty when the deployment does not
 * enforce signatures: the download is then checked against the release checksum only.
 */
function update_public_key(): string
{
    $file = __DIR__ . '/ota_key.php';
    if (!is_file($file)) {
        return '';
    }
    $data = include $file;
    if (!is_array($data)) {
        return '';
    }
    $key = trim((string) ($data['public'] ?? ''));
    return $key === '' ? '' : $key . "\n";
}

/**
 * True when the checksum list is authentic: `SHA256SUMS.sig` of the same release (base64 of the
 * OpenSSL SHA-256 signature made with the private key of the channel) verifies against the public
 * key shipped with the launcher. An empty key disables the check and returns true.
 *
 * @param array<string,mixed> $release
 */
function update_signature_ok(array $release, string $sums, string $publicKey, string $dataDir): bool
{
    if ($publicKey === '') {
        return true;
    }
    $assets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
    $url = '';
    foreach ($assets as $candidate) {
        if (is_array($candidate) && (string) ($candidate['name'] ?? '') === 'SHA256SUMS.sig') {
            $url = (string) ($candidate['browser_download_url'] ?? '');
            break;
        }
    }
    if ($url === '') {
        return false;
    }
    $response = desktop_http($url, 15.0);
    if ($response['status'] !== 200 || trim($response['body']) === '') {
        return false;
    }
    // Kept for diagnosis, next to the checksum list it belongs to.
    if (!is_dir($dataDir . '/update') && !mkdir($dataDir . '/update', 0775, true) && !is_dir($dataDir . '/update')) {
        return false;
    }
    file_put_contents($dataDir . '/update/SHA256SUMS.sig', $response['body']);
    $raw = base64_decode((string) preg_replace('/\s+/', '', $response['body']), true);
    if (!is_string($raw) || $raw === '') {
        return false;
    }
    $key = openssl_pkey_get_public($publicKey);
    if ($key === false) {
        return false;
    }
    return openssl_verify($sums, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
}

/**
 * SHA-256 of an asset: the `SHA256SUMS` asset of the same release when published, the `digest`
 * field GitHub reports for the upload otherwise. Empty when the release cannot be verified, with
 * `$error` naming the reason. When the launcher carries an OTA public key the checksum list is
 * mandatory and has to be signed: the `digest` comes from the same release, so it proves nothing
 * about who published the file.
 *
 * @param array<string,mixed> $release
 * @param array{name:string,url:string,size:int,digest:string} $asset
 */
function update_checksum(array $release, array $asset, string $dataDir, string &$error = ''): string
{
    $error = '';
    $publicKey = update_public_key();
    $assets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
    $body = null;
    foreach ($assets as $candidate) {
        if (!is_array($candidate) || (string) ($candidate['name'] ?? '') !== 'SHA256SUMS') {
            continue;
        }
        $url = (string) ($candidate['browser_download_url'] ?? '');
        if ($url === '') {
            break;
        }
        $response = desktop_http($url, 15.0);
        if ($response['status'] !== 200 || $response['body'] === '') {
            break;
        }
        $body = $response['body'];
        break;
    }
    if ($body !== null) {
        // Kept for diagnosis: the exact list the checksum came from.
        if (!is_dir($dataDir . '/update') && !mkdir($dataDir . '/update', 0775, true) && !is_dir($dataDir . '/update')) {
            $error = 'SHA256SUMS';
            return '';
        }
        file_put_contents($dataDir . '/update/SHA256SUMS', $body);
        if (!update_signature_ok($release, $body, $publicKey, $dataDir)) {
            $error = 'SHA256SUMS.sig';
            return '';
        }
        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^([0-9a-fA-F]{64})\s+\*?(.+)$/', trim((string) $line), $match) === 1
                && basename(trim($match[2])) === $asset['name']) {
                return strtolower($match[1]);
            }
        }
        if ($publicKey !== '') {
            $error = 'SHA256SUMS';
            return '';
        }
    } elseif ($publicKey !== '') {
        $error = 'SHA256SUMS.sig';
        return '';
    }
    if (preg_match('/^sha256:([0-9a-fA-F]{64})$/', $asset['digest'], $match) === 1) {
        return strtolower($match[1]);
    }
    return '';
}

/**
 * Release data cached for the in-app banner (`<data>/update/release.json`, the file the instance
 * `.env` points at with `SOCLY_DESKTOP_UPDATE_STATE`). Keys follow the hosted manifest where they
 * overlap (`version`, `notes_url`, `released_at`, `changelog`), plus the desktop facts.
 *
 * @param array<string,mixed> $release
 * @param array<string,mixed>|null $asset
 * @return array<string,mixed>
 */
function update_state(string $repo, string $current, string $version, array $release, ?array $asset, bool $autoInstall = true): array
{
    $body = trim((string) ($release['body'] ?? ''));
    $changelog = [];
    foreach (preg_split('/\R/', $body) ?: [] as $line) {
        $line = trim(ltrim((string) $line, "-*# \t"));
        if ($line === '' || str_starts_with((string) $line, '|') || stripos((string) $line, 'Stand-alone edition') === 0) {
            continue;
        }
        $changelog[] = $line;
    }
    return [
        'channel' => 'desktop',
        'checked_at' => time(),
        'repo' => $repo,
        'current' => $current,
        'version' => $version,
        'update_available' => version_compare($version, $current, '>'),
        'installed' => false,
        // False when the operator switched the automatic update off (`.env`
        // SOCLY_DESKTOP_AUTO_UPDATE=false): the app shows the release without promising it.
        'auto_install' => $autoInstall,
        'tag' => (string) ($release['tag_name'] ?? ''),
        'published_at' => (string) ($release['published_at'] ?? ''),
        'released_at' => (string) ($release['published_at'] ?? ''),
        'notes_url' => (string) ($release['html_url'] ?? ''),
        'download_url' => $asset !== null ? $asset['url'] : '',
        'repository_url' => 'https://github.com/' . $repo,
        'notes' => mb_substr($body, 0, UPDATE_NOTES_MAX),
        'changelog' => array_slice($changelog, 0, 40),
        'asset' => $asset === null ? [] : [
            'name' => $asset['name'],
            'target' => desktop_target(),
            'size' => $asset['size'],
            'sha256' => $asset['sha256'] ?? '',
        ],
    ];
}


/**
 * A version folder is usable when it carries the files the launcher starts from and the expected
 * `VERSION` (an interrupted extraction must not be activated).
 */
function update_version_dir_ok(string $dir, string $version): bool
{
    if (!is_dir($dir)) {
        return false;
    }
    foreach (['public/router.php', 'bootstrap/app.php', 'desktop/preloader.php', 'desktop/launch.php', 'VERSION'] as $needed) {
        if (!is_file($dir . '/' . $needed)) {
            return false;
        }
    }
    return desktop_version_of($dir) === $version;
}

/**
 * Drops the oldest installed versions, never the active one nor the one the launcher would fall
 * back to: a failed pre-flight must always find a working tree. The total stays bounded by
 * UPDATE_KEEP_VERSIONS (each tree is a full copy of the code, ~30 MB).
 *
 * @param list<string> $keep
 */
function update_versions_prune(string $dataDir, array $keep): void
{
    $entries = glob($dataDir . '/versions/*', GLOB_ONLYDIR) ?: [];
    usort($entries, static fn (string $a, string $b): int => (int) filemtime($b) <=> (int) filemtime($a));
    $protected = array_map(static fn (string $p): string => rtrim($p, '/\\'), $keep);
    $kept = [];
    foreach ($entries as $entry) {
        $normalized = rtrim($entry, '/\\');
        if (in_array($normalized, $protected, true)) {
            $kept[] = $normalized;
        }
    }
    foreach ($entries as $entry) {
        $normalized = rtrim($entry, '/\\');
        if (in_array($normalized, $kept, true)) {
            continue;
        }
        if (count($kept) < UPDATE_KEEP_VERSIONS) {
            $kept[] = $normalized;
            continue;
        }
        desktop_rm_tree($normalized);
    }
}

/**
 * Downloads folder of the updater: only the archive just verified is worth keeping (a reinstall
 * of the same version is served from it), everything else is garbage from older releases.
 */
function update_downloads_prune(string $dataDir, string $keepName = ''): void
{
    $dir = rtrim($dataDir, '/\\') . '/update/downloads';
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (!is_file($file)) {
            continue;
        }
        if ($keepName !== '' && basename($file) === $keepName) {
            continue;
        }
        unlink($file);
    }
    $tmp = rtrim($dataDir, '/\\') . '/update/tmp';
    if (is_dir($tmp)) {
        desktop_rm_tree($tmp);
    }
}

/**
 * Writes `<data>/run/active.json`: the code folder the launcher starts the app from and, for the
 * rollback, the one that was active before.
 */
function update_active_write(string $dataDir, string $codeRoot, string $version, string $previousRoot, string $previousVersion): bool
{
    $previous = [];
    if ($previousRoot !== '' && $previousRoot !== $codeRoot) {
        $previous = ['code_root' => $previousRoot, 'version' => $previousVersion];
    }
    return desktop_json_write($dataDir . '/run/active.json', [
        'version' => $version,
        'code_root' => $codeRoot,
        'previous' => $previous,
        'installed_at' => gmdate('c'),
    ]);
}


// ---------------------------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------------------------

$opts = update_options($argv);
$dataDir = $opts['data_dir'] !== '' ? $opts['data_dir'] : desktop_default_data_dir();
if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
    desktop_row_emit('update_check', 'fail', ['text' => 'upd_failed', 'params' => ['error' => $dataDir]]);
    exit(1);
}
$root = dirname(__DIR__);
$current = desktop_version_of($root);
$target = desktop_target();
$repo = update_repo_slug();
$statePath = $dataDir . '/update/release.json';
$started = microtime(true);

// 1. which version is published ------------------------------------------------------------------
desktop_row_emit('update_check', 'run', ['text' => 'upd_checking']);
$response = desktop_http(update_releases_url(), 15.0);
if ($response['status'] !== 200) {
    $error = $response['error'] !== '' ? $response['error'] : 'HTTP ' . (string) ($response['status'] ?? '-');
    desktop_row_emit('update_check', 'fail', ['text' => 'upd_failed', 'params' => ['error' => $error]], $started);
    exit(1);
}
$releases = json_decode($response['body'], true);
if (!is_array($releases)) {
    desktop_row_emit('update_check', 'fail', ['text' => 'upd_manifest_bad', 'params' => ['error' => 'JSON']], $started);
    exit(1);
}
if (count($releases) >= UPDATE_PAGE_SIZE) {
    // The list is not ordered by version: a full page means the newest release may be on a
    // following page.
    $releases = update_releases_more($releases, update_releases_url());
}
$release = update_release_pick($releases, $target);
if ($release === null) {
    desktop_row_emit('update_check', 'fail', ['text' => 'upd_manifest_bad', 'params' => ['error' => 'desktop-v*']], $started);
    exit(1);
}
$version = substr((string) $release['tag_name'], strlen('desktop-v'));
$asset = update_asset_pick($release, $version, $target);
$state = update_state($repo, $current, $version, $release, $asset, $opts['install']);
$available = $state['update_available'] === true;

if (!$available && !$opts['force']) {
    desktop_row_emit('update_check', 'ok', [
        'text' => 'upd_uptodate',
        'params' => ['version' => $current],
    ], $started);
    desktop_json_write($statePath, $state);
    exit(0);
}
desktop_row_emit('update_check', 'ok', $available
    ? ['text' => 'upd_available', 'params' => ['version' => $version, 'current' => $current]]
    : ['text' => 'upd_reinstall', 'params' => ['version' => $version]], $started);
// The banner reads this file: it has to know about the release even if the download fails.
desktop_json_write($statePath, $state);
if (!$opts['install']) {
    if ($available) {
        // `--no-install` (or `SOCLY_DESKTOP_AUTO_UPDATE=false`): the release is only announced,
        // the operator installs it from the releases page.
        desktop_row_emit('update_check', 'warn', [
            'text' => 'upd_manual_only',
            'params' => ['version' => $version],
        ]);
    }
    exit(0);
}

// 2. download -----------------------------------------------------------------------------------
if ($asset === null) {
    desktop_row_emit('update_download', 'warn', ['text' => 'upd_no_asset', 'params' => ['target' => $target]]);
    exit(0);
}
$checksumError = '';
$checksum = update_checksum($release, $asset, $dataDir, $checksumError);
$asset['sha256'] = $checksum;
if ($checksum === '') {
    if ($checksumError === 'SHA256SUMS.sig') {
        // The checksum list is not signed by the OTA key shipped with this launcher: nothing is
        // downloaded, the release is not authentic.
        desktop_row_emit('update_verify', 'fail', ['text' => 'upd_sign_bad']);
        exit(1);
    }
    desktop_row_emit('update_verify', 'warn', [
        'text' => 'upd_manifest_bad',
        'params' => ['error' => $checksumError !== '' ? $checksumError : 'SHA256SUMS'],
    ]);
    exit(1);
}
$free = (int) disk_free_space($dataDir);
$need = (int) ceil(max($asset['size'], 1) * UPDATE_DISK_FACTOR);
if ($free > 0 && $free < $need) {
    desktop_row_emit('update_download', 'warn', [
        'text' => 'upd_no_space',
        'params' => [
            'need' => (int) ceil($need / 1048576),
            'free' => (int) floor($free / 1048576),
        ],
    ]);
    exit(1);
}
$archive = $dataDir . '/update/downloads/' . basename($asset['name']);
if (is_file($archive) && desktop_sha256($archive) === $checksum) {
    desktop_row_emit('update_download', 'ok', [
        'text' => 'upd_cached',
        'params' => ['name' => basename($archive)],
    ]);
} else {
    desktop_row_emit('update_download', 'run', [
        'text' => 'upd_downloading',
        'params' => ['name' => basename($archive), 'size' => number_format(max($asset['size'], 1) / 1048576, 1)],
    ]);
    $partial = $archive . '.part';
    if (is_file($partial)) {
        unlink($partial);
    }
    $tick = microtime(true);
    if ($asset['url'] === '' || !desktop_http_download($asset['url'], $partial, 900.0)) {
        if (is_file($partial)) {
            unlink($partial);
        }
        desktop_row_emit('update_download', 'fail', [
            'text' => 'upd_download_failed',
            'params' => ['error' => basename($asset['name'])],
        ]);
        exit(1);
    }
    if (is_file($archive)) {
        unlink($archive);
    }
    if (!rename($partial, $archive)) {
        desktop_row_emit('update_download', 'fail', [
            'text' => 'upd_download_failed',
            'params' => ['error' => basename($archive)],
        ]);
        exit(1);
    }
    desktop_row_emit('update_download', 'ok', [
        'text' => 'upd_downloaded',
        'params' => [
            'name' => basename($archive),
            'size' => number_format(filesize($archive) / 1048576, 1),
            'sec' => (int) max(1, round(microtime(true) - $tick)),
        ],
    ]);
}


// 3. verify -------------------------------------------------------------------------------------
$actual = desktop_sha256($archive);
if (strtolower($actual) !== $checksum) {
    unlink($archive);   // a damaged download must not be reused
    desktop_row_emit('update_verify', 'fail', [
        'text' => 'upd_verify_failed',
        'params' => ['expected' => $checksum, 'actual' => $actual],
    ]);
    exit(1);
}
desktop_row_emit('update_verify', 'ok', ['text' => 'upd_verified']);

// 4. install ------------------------------------------------------------------------------------
$versions = $dataDir . '/versions';
$dest = $versions . '/' . $version;
$active = desktop_json_read($dataDir . '/run/active.json');
$activeRoot = rtrim((string) ($active['code_root'] ?? ''), '/\\');
$knownPrevious = is_array($active['previous'] ?? null) ? $active['previous'] : [];
if ($activeRoot === $dest) {
    // Re-installing the version already active: the rollback target stays the older one.
    $previousRoot = rtrim((string) ($knownPrevious['code_root'] ?? ''), '/\\');
    $previousVersion = (string) ($knownPrevious['version'] ?? '');
} else {
    $previousRoot = $activeRoot !== '' ? $activeRoot : $root;   // $root: the tree this runs from
    $previousVersion = desktop_version_of($previousRoot);
}

if (!update_version_dir_ok($dest, $version)) {
    desktop_rm_tree($dest);   // leftover of an interrupted run
    $staging = $dataDir . '/update/tmp/' . $version;
    desktop_rm_tree($staging);
    if (!desktop_archive_extract($archive, $staging, 1)) {
        desktop_rm_tree($staging);
        desktop_row_emit('update_install', 'warn', [
            'text' => 'upd_install_failed',
            'params' => ['error' => basename($archive)],
        ]);
        exit(1);
    }
    // The bundled PHP runtime stays the launcher's: a version carries the code only.
    desktop_rm_tree($staging . '/runtime');
    if (!update_version_dir_ok($staging, $version)) {
        desktop_rm_tree($staging);
        desktop_row_emit('update_install', 'warn', [
            'text' => 'upd_install_failed',
            'params' => ['error' => 'VERSION ' . $version],
        ]);
        exit(1);
    }
    if (!is_dir($versions) && !mkdir($versions, 0775, true) && !is_dir($versions)) {
        desktop_rm_tree($staging);
        desktop_row_emit('update_install', 'warn', [
            'text' => 'upd_install_failed',
            'params' => ['error' => $versions],
        ]);
        exit(1);
    }
    if (is_dir($dest)) {
        desktop_rm_tree($dest);
    }
    if (!rename($staging, $dest)) {
        desktop_rm_tree($staging);
        desktop_row_emit('update_install', 'warn', [
            'text' => 'upd_install_failed',
            'params' => ['error' => $dest],
        ]);
        exit(1);
    }
}

if (!update_active_write($dataDir, $dest, $version, $previousRoot, $previousVersion)) {
    desktop_row_emit('update_install', 'warn', [
        'text' => 'upd_install_failed',
        'params' => ['error' => 'active.json'],
    ]);
    exit(1);
}
update_versions_prune($dataDir, [$dest, $previousRoot]);
update_downloads_prune($dataDir, basename($archive));

$state['update_available'] = false;
$state['installed'] = true;
$state['installed_at'] = gmdate('c');
$state['active_version'] = $version;
$state['code_root'] = $dest;
desktop_json_write($statePath, $state);
desktop_row_emit('update_install', 'ok', ['text' => 'upd_installed', 'params' => ['version' => $version]]);
exit(0);

