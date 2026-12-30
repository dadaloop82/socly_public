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
 * Entry point of the stand-alone (desktop) edition: the wrappers (`socly.sh`, `socly.bat`,
 * `Socly.app`) start this file with the bundled PHP runtime.
 *
 * The launcher that runs is the one of the version the automatic update activated
 * (`<data>/run/active.json` → `<data>/versions/<version>`): an update therefore reaches the
 * launcher itself, not only the application code. Without an update — or when the active tree is
 * incomplete — the launcher shipped next to this file runs. `SOCLY_BUNDLE_ROOT` tells the launcher
 * where the installed program (wrappers, bundled runtime) lives, since `__DIR__` is then the tree
 * in the data folder.
 *
 * Plain PHP, no includes: this file must work even when the installed launcher is broken.
 */

$bundleRoot = dirname(__DIR__);

// Same default data folder as desktop_default_data_dir(); duplicated on purpose (see above).
$dataDir = (string) (getenv('SOCLY_DATA_DIR') ?: '');
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (str_starts_with((string) $arg, '--data-dir=')) {
        $dataDir = rtrim(substr((string) $arg, 11), '/\\');
    }
}
if ($dataDir === '') {
    $home = getenv('HOME') ?: getenv('USERPROFILE') ?: sys_get_temp_dir();
    if (PHP_OS_FAMILY === 'Windows') {
        $legacy = rtrim((string) (getenv('APPDATA') ?: $home), '/\\') . DIRECTORY_SEPARATOR . 'Socly';
        if (is_file($legacy . DIRECTORY_SEPARATOR . '.env') || is_dir($legacy . DIRECTORY_SEPARATOR . 'storage')) {
            $dataDir = $legacy;
        } else {
            $base = getenv('LOCALAPPDATA') ?: getenv('APPDATA') ?: $home;
            $dataDir = rtrim((string) $base, '/\\') . DIRECTORY_SEPARATOR . 'Socly';
        }
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        $dataDir = $home . '/Library/Application Support/Socly';
    } else {
        $xdg = getenv('XDG_DATA_HOME');
        $dataDir = rtrim(is_string($xdg) && $xdg !== '' ? $xdg : $home . '/.local/share', '/') . '/socly';
    }
}

$launcher = $bundleRoot . '/desktop/launch.php';
$activeFile = rtrim($dataDir, '/\\') . '/run/active.json';
if (is_file($activeFile)) {
    $active = json_decode((string) file_get_contents($activeFile), true);
    $root = is_array($active) ? rtrim((string) ($active['code_root'] ?? ''), '/\\') : '';
    if ($root !== '' && $root !== $bundleRoot
        && is_file($root . '/desktop/launch.php')
        && is_file($root . '/desktop/support.php')
        && is_file($root . '/bootstrap/app.php')) {
        $launcher = $root . '/desktop/launch.php';
    }
}

if (!defined('SOCLY_BUNDLE_ROOT')) {
    define('SOCLY_BUNDLE_ROOT', $bundleRoot);
}

require $launcher;
