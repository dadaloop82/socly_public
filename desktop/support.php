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
 * Shared helpers of the stand-alone (desktop) scripts.
 *
 * `launch.php`, `preloader.php`, `instance.php` and `update.php` run before the app is known to
 * work, so this file uses plain PHP only: no vendor/, no autoloader, no app bootstrap.
 *
 * Included with `require_once __DIR__ . '/support.php'`; every function is guarded so a second
 * include is harmless.
 */

/**
 * The terminal of the stand-alone edition speaks English only: the window is the same on Windows,
 * Linux and macOS and must show the same sentences everywhere. `desktop/translations.php` carries
 * a single `en` table; `desktop_lang()` stays so `--lang=xx` keeps being accepted (and ignored) by
 * the wrappers and by the scripts written before this rule.
 */
const DESKTOP_LANGS = ['en'];
const DESKTOP_DEFAULT_LANG = 'en';

if (!function_exists('desktop_messages')) {
    /**
     * Localized wording of the desktop scripts (`desktop/translations.php`).
     *
     * @return array<string, array<string, string>>
     */
    function desktop_messages(): array
    {
        static $messages = null;
        if (!is_array($messages)) {
            $loaded = require __DIR__ . '/translations.php';
            $messages = is_array($loaded) ? $loaded : [];
        }
        return $messages;
    }
}

if (!function_exists('desktop_lang')) {
    /**
     * Language of the terminal output: always English (`en`). The `--lang` option of the scripts
     * and the locale environment are accepted and ignored: the launcher window must read the same
     * on every computer, whatever the system language is.
     */
    function desktop_lang(?string $preferred = null): string
    {
        return DESKTOP_DEFAULT_LANG;
    }
}

if (!function_exists('desktop_t')) {
    /**
     * Translated string with `:name` placeholders.
     *
     * @param array<string, string|int|float> $params
     */
    function desktop_t(string $key, array $params = []): string
    {
        $messages = desktop_messages();
        $lang = desktop_lang();
        $text = $messages[$lang][$key] ?? $messages[DESKTOP_DEFAULT_LANG][$key] ?? $key;
        if ($params === []) {
            return $text;
        }
        $replace = [];
        foreach ($params as $name => $value) {
            $replace[':' . $name] = (string) $value;
        }
        return strtr($text, $replace);
    }
}

if (!function_exists('desktop_has')) {
    /** True when the current language (or the source language) knows the key. */
    function desktop_has(string $key): bool
    {
        $messages = desktop_messages();
        return isset($messages[desktop_lang()][$key]) || isset($messages[DESKTOP_DEFAULT_LANG][$key]);
    }
}

if (!function_exists('desktop_banner')) {
    /**
     * Big “SOCLY” banner of the launcher window: the brand art of the project header, the version
     * of the desktop program, the website and the source repository. Plain UTF-8 lines, no colour
     * and no terminal sequences, so the window reads the same on Windows, Linux and macOS.
     *
     * @return list<string>
     */
    function desktop_banner(string $version, string $programVersion = ''): array
    {
        $lines = [
            '',
            '  ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗',
            '  ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝',
            '  ███████╗ ██║   ██║██║      ██║      ╚████╔╝',
            '  ╚════██║ ██║   ██║██║      ██║       ╚██╔╝',
            '  ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║',
            '  ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝',
            '',
            '  ' . desktop_t('title', ['version' => $version]),
        ];
        if ($programVersion !== '' && $programVersion !== $version) {
            $lines[] = '  ' . desktop_t('code_ota', ['version' => $version, 'program' => $programVersion]);
        }
        $lines[] = '  ' . desktop_t('banner_website') . '   ·   ' . desktop_t('banner_repo');
        return $lines;
    }
}

if (!function_exists('desktop_version_of')) {
    /** Version file of a code root (not cached: the code root changes after an update). */
    function desktop_version_of(string $codeRoot): string
    {
        $file = rtrim($codeRoot, '/\\') . '/VERSION';
        if (!is_file($file)) {
            return '0.0.0';
        }
        $version = trim((string) file_get_contents($file));
        return $version !== '' ? $version : '0.0.0';
    }
}

if (!function_exists('desktop_default_data_dir')) {
    /** Per-user data folder — the same path for every desktop script and installer. */
    function desktop_default_data_dir(): string
    {
        $home = getenv('HOME') ?: getenv('USERPROFILE') ?: sys_get_temp_dir();
        if (PHP_OS_FAMILY === 'Windows') {
            // LOCALAPPDATA, not APPDATA: the database must not travel with the roaming profile.
            // Builds up to 1.16.x wrote to APPDATA\Socly: an existing data folder there wins, so an
            // update never starts from an empty archive.
            $legacy = rtrim((string) (getenv('APPDATA') ?: $home), '/\\') . DIRECTORY_SEPARATOR . 'Socly';
            if (is_file($legacy . DIRECTORY_SEPARATOR . '.env') || is_dir($legacy . DIRECTORY_SEPARATOR . 'storage')) {
                return $legacy;
            }
            $base = getenv('LOCALAPPDATA') ?: getenv('APPDATA') ?: $home;
            return rtrim((string) $base, '/\\') . DIRECTORY_SEPARATOR . 'Socly';
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            return $home . '/Library/Application Support/Socly';
        }
        $xdg = getenv('XDG_DATA_HOME');
        return rtrim(is_string($xdg) && $xdg !== '' ? $xdg : $home . '/.local/share', '/') . '/socly';
    }
}

if (!function_exists('desktop_target')) {
    /**
     * Build target of the running machine: same names as `build.php --target=…` and the release
     * assets (`socly-desktop-<version>-<target>.tar.gz|.zip`).
     */
    function desktop_target(): string
    {
        $os = match (PHP_OS_FAMILY) {
            'Linux' => 'linux',
            'Darwin' => 'macos',
            'Windows' => 'windows',
            default => strtolower(PHP_OS_FAMILY),
        };
        $arch = strtolower((string) php_uname('m'));
        $arch = in_array($arch, ['arm64', 'aarch64'], true) ? 'aarch64' : 'x86_64';
        return $os . '-' . $arch;
    }
}

if (!function_exists('desktop_env_read')) {
    /**
     * Reads a `.env` file of the instance into an ordered map (same syntax the app parses).
     *
     * @return array<string, string>
     */
    function desktop_env_read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $out = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $value = trim($value);
            if (strlen($value) > 1 && $value[0] === '"' && $value[strlen($value) - 1] === '"') {
                $value = str_replace(['\"', '\\\\'], ['"', '\\'], substr($value, 1, -1));
            } elseif (strlen($value) > 1 && $value[0] === "'" && $value[strlen($value) - 1] === "'") {
                $value = substr($value, 1, -1);
            }
            $out[trim($key)] = $value;
        }
        return $out;
    }
}

if (!function_exists('desktop_row_json')) {
    /**
     * One NDJSON row: printed by preloader/instance/update, read and rendered by the launcher.
     *
     * The wording never travels as a sentence: `text` is a key of `translations.php` and `params`
     * its placeholders, so the launcher prints the row in the operator's language. `detail` is the
     * raw fact (path, size, message) used when there is nothing to translate.
     *
     * @param array{text?:string, params?:array<string,string|int|float>, detail?:string} $fields
     */
    function desktop_row_json(string $step, string $status, array $fields = [], ?float $ms = null): string
    {
        $row = ['step' => $step, 'status' => $status];
        foreach (['text', 'params', 'detail'] as $key) {
            if (isset($fields[$key]) && $fields[$key] !== '' && $fields[$key] !== []) {
                $row[$key] = $fields[$key];
            }
        }
        if ($ms !== null) {
            $row['ms'] = (int) round($ms);
        }
        return json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

if (!function_exists('desktop_row_emit')) {
    /**
     * Prints a row in machine form (NDJSON on STDOUT) or, with `--text`, as a human line.
     *
     * @param array{text?:string, params?:array<string,string|int|float>, detail?:string} $fields
     */
    function desktop_row_emit(string $step, string $status, array $fields = [], ?float $ms = null): void
    {
        if (desktop_text_mode()) {
            $row = $fields;
            $row['step'] = $step;
            $row['status'] = $status;
            $line = desktop_row_line($row) . "\n";
        } else {
            $line = desktop_row_json($step, $status, $fields, $ms);
        }
        // The launcher may stop reading once it knows enough: a closed pipe is not an error.
        set_error_handler(static fn (int $severity): bool => $severity === E_NOTICE || $severity === E_WARNING);
        fwrite(STDOUT, $line);
        restore_error_handler();
    }
}

if (!function_exists('desktop_text_mode')) {
    /** `--text` on the command line: print for a human instead of NDJSON for the launcher. */
    function desktop_text_mode(): bool
    {
        static $text = null;
        if ($text === null) {
            $text = in_array('--text', $_SERVER['argv'] ?? [], true);
        }
        return $text;
    }
}

if (!function_exists('desktop_row_label')) {
    /** Localized label of a step id (`step_<id>`), or the id itself when unknown. */
    function desktop_row_label(string $step): string
    {
        $key = 'step_' . $step;
        return desktop_has($key) ? desktop_t($key) : $step;
    }
}

if (!function_exists('desktop_row_text')) {
    /** Localized detail of a row (empty when it carries neither `text` nor `detail`). */
    function desktop_row_text(array $row): string
    {
        $text = $row['text'] ?? null;
        if (is_string($text) && $text !== '') {
            $params = is_array($row['params'] ?? null) ? $row['params'] : [];
            return desktop_t($text, $params);
        }
        return (string) ($row['detail'] ?? '');
    }
}

if (!function_exists('desktop_row_line')) {
    /** Human line of a row: `  OK   label   detail`. */
    function desktop_row_line(array $row): string
    {
        $status = (string) ($row['status'] ?? 'info');
        $mark = match ($status) {
            'ok' => '  OK  ',
            'warn' => ' WARN ',
            'fail' => ' FAIL ',
            default => '  ..  ',
        };
        $label = desktop_row_label((string) ($row['step'] ?? ''));
        // Pad by characters, not bytes: the labels are translated and use accents.
        $pad = max(0, 26 - mb_strlen($label, 'UTF-8'));
        return rtrim(sprintf('  %s %s %s', $mark, $label . str_repeat(' ', $pad), desktop_row_text($row)));
    }
}

if (!function_exists('desktop_user_agent')) {
    /** HTTP client name: GitHub expects one and it tells the desktop traffic apart. */
    function desktop_user_agent(): string
    {
        static $agent = null;
        if ($agent === null) {
            $version = desktop_version_of(dirname(__DIR__));
            $agent = 'SoclyDesktop/' . $version . ' (' . PHP_OS_FAMILY . ')';
        }
        return $agent;
    }
}

if (!function_exists('desktop_ca_file')) {
    /**
     * Trust store for the HTTPS calls of the launcher (release check, download, checksum).
     *
     * The bundled PHP runtime on Windows ships no CA bundle, so every call to GitHub would fail
     * with "unable to get local issuer certificate". The build puts a `cacert.pem` next to the
     * runtime binary, the environment/ini can point somewhere else and on Linux/macOS the system
     * store is the last resort.
     */
    function desktop_ca_file(): ?string
    {
        $candidates = [];
        $env = getenv('SSL_CERT_FILE');
        if (is_string($env) && trim($env) !== '') {
            $candidates[] = trim($env);
        }
        foreach (['openssl.cafile', 'curl.cainfo'] as $key) {
            $value = (string) ini_get($key);
            if ($value !== '') {
                $candidates[] = $value;
            }
        }
        // Next to the running PHP binary: `runtime/cacert.pem`. Also valid after an OTA update,
        // where the code lives in the data folder while the runtime stays in the bundle.
        $candidates[] = dirname(PHP_BINARY) . '/cacert.pem';
        foreach ([
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-certificates.crt',
            '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
            '/etc/ssl/ca-bundle.pem',
            '/etc/ssl/cert.pem',
        ] as $system) {
            $candidates[] = $system;
        }
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}

if (!function_exists('desktop_http')) {
    /**
     * Minimal HTTP client of the desktop scripts (curl when bundled, PHP streams otherwise).
     *
     * @return array{status:?int,body:string,error:string}
     */
    function desktop_http(string $url, float $timeout = 10.0, bool $noBody = false): array
    {
        $agent = desktop_user_agent();
        $ca = desktop_ca_file();
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['status' => null, 'body' => '', 'error' => 'curl_init failed'];
            }
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT_MS => (int) round(min($timeout, 8.0) * 1000),
                CURLOPT_TIMEOUT_MS => (int) round($timeout * 1000),
                CURLOPT_USERAGENT => $agent,
                CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'Accept-Language: ' . desktop_lang()],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];
            if ($noBody) {
                $options[CURLOPT_NOBODY] = true;
            }
            if ($ca !== null) {
                $options[CURLOPT_CAINFO] = $ca;
            }
            curl_setopt_array($ch, $options);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = (string) curl_error($ch);
            curl_close($ch);
            return [
                'status' => $status > 0 ? $status : null,
                'body' => is_string($body) ? $body : '',
                'error' => $error,
            ];
        }
        $context = stream_context_create(['http' => [
            'method' => $noBody ? 'HEAD' : 'GET',
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 1,
            'max_redirects' => 5,
            'header' => 'User-Agent: ' . $agent . "\r\nAccept: application/vnd.github+json\r\n",
        ]] + ($ca !== null ? ['ssl' => ['cafile' => $ca, 'verify_peer' => true, 'verify_peer_name' => true]] : []));
        set_error_handler(static fn (): bool => true);
        $body = file_get_contents($url, false, $context);
        restore_error_handler();
        $status = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $match) === 1) {
                $status = (int) $match[1];
            }
        }
        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
            'error' => $body === false ? ($status === null ? 'no response' : '') : '',
        ];
    }
}

if (!function_exists('desktop_http_status')) {
    /** HTTP status of a GET (or HEAD), null when nothing answers. */
    function desktop_http_status(string $url, float $timeout = 1.5, bool $noBody = false): ?int
    {
        return desktop_http($url, $timeout, $noBody)['status'];
    }
}

if (!function_exists('desktop_http_post_json')) {
    /**
     * POSTs a JSON payload (the platform relay of socly.it answers JSON). Same trust store and
     * client name as `desktop_http()`, so it behaves the same on Windows and on Linux.
     *
     * @param array<string,mixed> $payload
     * @return array{status:?int,body:string,error:string}
     */
    function desktop_http_post_json(string $url, array $payload, float $timeout = 10.0): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return ['status' => null, 'body' => '', 'error' => 'encode_failed'];
        }
        $ca = desktop_ca_file();
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['status' => null, 'body' => '', 'error' => 'curl_init failed'];
            }
            $options = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT_MS => (int) round(min($timeout, 8.0) * 1000),
                CURLOPT_TIMEOUT_MS => (int) round($timeout * 1000),
                CURLOPT_USERAGENT => desktop_user_agent(),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];
            if ($ca !== null) {
                $options[CURLOPT_CAINFO] = $ca;
            }
            curl_setopt_array($ch, $options);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = (string) curl_error($ch);
            curl_close($ch);
            return [
                'status' => $status > 0 ? $status : null,
                'body' => is_string($body) ? $body : '',
                'error' => $error,
            ];
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/json' . "\r\n" . 'Accept: application/json' . "\r\n"
                    . 'User-Agent: ' . desktop_user_agent() . "\r\n",
                'content' => $json,
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 1,
                'max_redirects' => 3,
            ],
        ] + ($ca !== null ? ['ssl' => ['cafile' => $ca, 'verify_peer' => true, 'verify_peer_name' => true]] : []));
        set_error_handler(static fn (): bool => true);
        $body = file_get_contents($url, false, $context);
        restore_error_handler();
        $status = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $match) === 1) {
                $status = (int) $match[1];
            }
        }
        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
            'error' => $body === false ? ($status === null ? 'no response' : '') : '',
        ];
    }
}

if (!function_exists('desktop_report_error')) {
    /**
     * Sends a report of a launcher failure to the socly.it platform relay — the same endpoint the
     * application uses for its crash reports: the Socly administrator receives it as a ticket and
     * the operator gets the address back. Never throws: offline (or a disabled relay) returns
     * `ok=false` and the launcher simply says the report did not leave the computer.
     *
     * @param array<string,mixed> $context
     * @return array{ok:bool,url:string,error:string}
     */
    function desktop_report_error(string $title, string $body, array $context = [], string $dedup = ''): array
    {
        $override = trim((string) (getenv('SOCLY_DESKTOP_REPORT_URL') ?: ''));
        $url = $override !== '' ? $override : 'https://socly.it/api/platform.php';
        $payload = [
            'action' => 'report_problem',
            // No instance token yet: the relay explicitly accepts reports from an installation that
            // has not been configured (the first start is exactly when things can go wrong).
            'token' => '',
            'kind' => 'auto-crash',
            'title' => mb_substr($title, 0, 200),
            'body' => mb_substr($body, 0, 60000),
            'description' => mb_substr(trim(preg_replace('/\s+/', ' ', $body) ?? $body), 0, 500),
            'context' => $context,
        ];
        if ($dedup !== '') {
            $payload['dedup'] = $dedup;
        }
        $response = desktop_http_post_json($url, $payload, 12.0);
        $decoded = $response['body'] !== '' ? json_decode($response['body'], true) : null;
        $status = $response['status'];
        if ($status !== null && $status >= 200 && $status < 300 && is_array($decoded) && !empty($decoded['ok'])) {
            return ['ok' => true, 'url' => (string) ($decoded['issue_url'] ?? ''), 'error' => ''];
        }
        $error = is_array($decoded) ? (string) ($decoded['error'] ?? '') : '';
        if ($error === '') {
            $error = $response['error'] !== '' ? $response['error'] : 'HTTP ' . (string) ($status ?? '-');
        }
        return ['ok' => false, 'url' => '', 'error' => $error];
    }
}

if (!function_exists('desktop_socly_on_port')) {
    /**
     * True when the process listening on the loopback port is Socly itself: `public/router.php`
     * stamps every response with `X-Socly-Installer: 1`.
     */
    function desktop_socly_on_port(int $port, float $timeout = 1.5): bool
    {
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => 'User-Agent: ' . desktop_user_agent() . "\r\n",
        ]]);
        set_error_handler(static fn (): bool => true);
        file_get_contents('http://127.0.0.1:' . $port . '/', false, $context);
        restore_error_handler();
        foreach ($http_response_header ?? [] as $line) {
            if (stripos((string) $line, 'X-Socly-Installer:') !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('desktop_http_download')) {
    /** Streams a URL to a file (`$dest`), following redirects; false on any failure. */
    function desktop_http_download(string $url, string $dest, float $timeout = 600.0): bool
    {
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0775, true) && !is_dir(dirname($dest))) {
            return false;
        }
        $ca = desktop_ca_file();
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'follow_location' => 1,
            'max_redirects' => 5,
            'header' => 'User-Agent: ' . desktop_user_agent() . "\r\n",
        ]] + ($ca !== null ? ['ssl' => ['cafile' => $ca, 'verify_peer' => true, 'verify_peer_name' => true]] : []));
        set_error_handler(static fn (): bool => true);
        $source = fopen($url, 'rb', false, $context);
        $target = $source === false ? false : fopen($dest, 'wb');
        if ($source === false || $target === false) {
            restore_error_handler();
            if (is_resource($source)) {
                fclose($source);
            }
            return false;
        }
        $copied = stream_copy_to_stream($source, $target);
        fclose($source);
        fclose($target);
        restore_error_handler();
        return is_int($copied) && $copied > 0 && is_file($dest) && filesize($dest) === $copied;
    }
}

if (!function_exists('desktop_port_listening')) {
    /**
     * True when something accepts a TCP connection on the loopback port.
     * A connect probe behaves the same on every OS, unlike a bind probe (Windows lets a bind
     * succeed on a port in TIME_WAIT, and no firewall prompt is raised).
     */
    function desktop_port_listening(int $port, float $timeout = 0.4): bool
    {
        set_error_handler(static fn (): bool => true);
        $socket = stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, $timeout);
        restore_error_handler();
        if (is_resource($socket)) {
            fclose($socket);
            return true;
        }
        return false;
    }
}

if (!function_exists('desktop_port_free')) {
    /** True when the launcher can bind the port for the built-in web server. */
    function desktop_port_free(int $port): bool
    {
        if (desktop_port_listening($port)) {
            return false;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            return true;
        }
        set_error_handler(static fn (): bool => true);
        $server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
        restore_error_handler();
        if (is_resource($server)) {
            fclose($server);
            return true;
        }
        return false;
    }
}

if (!function_exists('desktop_mkdir')) {
    /**
     * `mkdir -p` without the warning: a data folder the operator cannot write is a check to report,
     * not a PHP notice on the terminal.
     */
    function desktop_mkdir(string $dir, int $mode = 0775): bool
    {
        if (is_dir($dir)) {
            return true;
        }
        set_error_handler(static fn (): bool => true);
        $ok = mkdir($dir, $mode, true);
        restore_error_handler();
        return $ok || is_dir($dir);
    }
}

if (!function_exists('desktop_lock_try')) {
    /**
     * Single-instance lock: the handle must stay open for the whole life of the launcher
     * (closing it releases the lock and a second start would spawn another server).
     *
     * @return resource|false
     */
    function desktop_lock_try(string $lockFile)
    {
        if (!desktop_mkdir(dirname($lockFile))) {
            return false;
        }
        set_error_handler(static fn (): bool => true);
        $handle = fopen($lockFile, 'c');
        restore_error_handler();
        if ($handle === false) {
            return false;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return false;
        }
        ftruncate($handle, 0);
        fwrite($handle, (string) getmypid());
        fflush($handle);
        return $handle;
    }
}

if (!function_exists('desktop_lock_pid')) {
    /** Process id recorded in the lock file (0 when unreadable). */
    function desktop_lock_pid(string $lockFile): int
    {
        if (!is_file($lockFile)) {
            return 0;
        }
        $raw = trim((string) file_get_contents($lockFile));
        return ctype_digit($raw) ? (int) $raw : 0;
    }
}

if (!function_exists('desktop_pid_alive')) {
    /** Is the process still there? (also used to clean up a server left over by a killed launcher) */
    function desktop_pid_alive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            if (!function_exists('exec')) {
                return false;
            }
            $out = [];
            exec('tasklist /FI "PID eq ' . $pid . '" /NH', $out);
            foreach ($out as $line) {
                if (preg_match('/\s' . $pid . '\s/', (string) $line) === 1) {
                    return true;
                }
            }
            return false;
        }
        if (function_exists('posix_kill')) {
            return posix_kill($pid, 0);
        }
        return is_dir('/proc/' . $pid);
    }
}

if (!function_exists('desktop_child_pids')) {
    /**
     * Direct children of a process: the built-in web server forks one worker per
     * `PHP_CLI_SERVER_WORKERS` and the workers hold the listening socket as well.
     *
     * @return list<int>
     */
    function desktop_child_pids(int $pid): array
    {
        $children = [];
        if (PHP_OS_FAMILY === 'Windows' || $pid <= 0) {
            return $children;
        }
        if (PHP_OS_FAMILY === 'Linux' && is_dir('/proc')) {
            foreach (glob('/proc/[0-9]*/stat') ?: [] as $stat) {
                $raw = file_get_contents($stat);
                if (!is_string($raw)) {
                    continue;
                }
                // `<pid> (<comm>) <state> <ppid> …` — comm may contain spaces and brackets.
                $close = strrpos($raw, ')');
                if ($close === false) {
                    continue;
                }
                $fields = explode(' ', trim(substr($raw, $close + 1)));
                if ((int) ($fields[1] ?? 0) === $pid) {
                    $children[] = (int) basename(dirname($stat));
                }
            }
            return $children;
        }
        if (function_exists('exec')) {
            $out = [];
            exec('pgrep -P ' . $pid . ' 2>/dev/null', $out);
            foreach ($out as $line) {
                if (ctype_digit(trim((string) $line))) {
                    $children[] = (int) trim((string) $line);
                }
            }
        }
        return $children;
    }
}

if (!function_exists('desktop_kill_tree')) {
    /** Terminates a process together with its children (the web server and its workers). */
    function desktop_kill_tree(int $pid): void
    {
        if ($pid <= 0) {
            return;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            if (function_exists('exec')) {
                // /T: children too, /F: no confirmation prompt.
                exec('taskkill /F /T /PID ' . $pid . ' 2>NUL');
            }
            return;
        }
        $sigterm = defined('SIGTERM') ? SIGTERM : 15;
        $sigkill = defined('SIGKILL') ? SIGKILL : 9;
        $children = desktop_child_pids($pid);
        if (function_exists('posix_kill')) {
            foreach ($children as $child) {
                posix_kill($child, $sigterm);
            }
            posix_kill($pid, $sigterm);
            $deadline = microtime(true) + 3.0;
            while (microtime(true) < $deadline && desktop_pid_alive($pid)) {
                usleep(100000);
            }
            foreach ($children as $child) {
                if (desktop_pid_alive($child)) {
                    posix_kill($child, $sigkill);
                }
            }
            if (desktop_pid_alive($pid)) {
                posix_kill($pid, $sigkill);
            }
            return;
        }
        if (function_exists('exec')) {
            exec('kill -TERM ' . implode(' ', array_merge([$pid], $children)) . ' 2>/dev/null');
        }
    }
}

if (!function_exists('desktop_json_read')) {
    /**
     * Reads a JSON object file; an empty array when the file is missing or broken.
     *
     * @return array<string, mixed>
     */
    function desktop_json_read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('desktop_json_write')) {
    /** Writes a JSON file atomically (temp file + rename), pretty printed. */
    function desktop_json_write(string $path, array $data): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            return false;
        }
        $temp = $path . '.' . getmypid() . '.tmp';
        if (file_put_contents($temp, $json . "\n") === false) {
            return false;
        }
        if (!rename($temp, $path)) {
            unlink($temp);
            return false;
        }
        return true;
    }
}

if (!function_exists('desktop_state_path')) {
    /** Launcher state file: pid, port and URL of the running server. */
    function desktop_state_path(string $dataDir): string
    {
        return rtrim($dataDir, '/\\') . DIRECTORY_SEPARATOR . 'run' . DIRECTORY_SEPARATOR . 'launcher.json';
    }
}

if (!function_exists('desktop_state_read')) {
    /**
     * @return array{pid:int,server_pid:int,port:int,url:string,version:string,code_root:string}
     */
    function desktop_state_read(string $dataDir): array
    {
        $state = desktop_json_read(desktop_state_path($dataDir));
        return [
            'pid' => (int) ($state['pid'] ?? 0),
            'server_pid' => (int) ($state['server_pid'] ?? 0),
            'port' => (int) ($state['port'] ?? 0),
            'url' => (string) ($state['url'] ?? ''),
            'version' => (string) ($state['version'] ?? ''),
            'code_root' => (string) ($state['code_root'] ?? ''),
        ];
    }
}

if (!function_exists('desktop_state_write')) {
    /** @param array<string, mixed> $state */
    function desktop_state_write(string $dataDir, array $state): bool
    {
        return desktop_json_write(desktop_state_path($dataDir), $state);
    }
}

if (!function_exists('desktop_state_clear')) {
    function desktop_state_clear(string $dataDir): void
    {
        $path = desktop_state_path($dataDir);
        if (is_file($path)) {
            unlink($path);
        }
    }
}

if (!function_exists('desktop_rm_tree')) {
    /** Removes a directory with its content (best effort, ignores what it cannot delete). */
    function desktop_rm_tree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        foreach (is_array($items) ? $items : [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                desktop_rm_tree($path);
                continue;
            }
            unlink($path);
        }
        rmdir($dir);
    }
}

if (!function_exists('desktop_dir_size')) {
    /** Size of a directory tree in bytes (preflight shows it in the data_dir row). */
    function desktop_dir_size(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $size = 0;
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $item) {
                if ($item->isFile() && !$item->isLink()) {
                    $size += $item->getSize();
                }
            }
        } catch (\Throwable) {
            // An unreadable sub-folder must not stop the preflight: report what we could count.
        }
        return $size;
    }
}

if (!function_exists('desktop_human_size')) {
    /** Byte size in the unit the reader expects (`1,2 GB` with the locale separator left to the text). */
    function desktop_human_size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }
        return $unit === 0 ? (string) $bytes . ' ' . $units[$unit] : number_format($value, 1, '.', '') . ' ' . $units[$unit];
    }
}

if (!function_exists('desktop_sha256')) {
    /** Hex sha256 of a file, empty string when unreadable. */
    function desktop_sha256(string $file): string
    {
        if (!is_file($file)) {
            return '';
        }
        $hash = hash_file('sha256', $file);
        return is_string($hash) ? strtolower($hash) : '';
    }
}

if (!function_exists('desktop_spawn')) {
    /**
     * Runs a shell command with no window and no inherited output. True when the command ended
     * with exit code 0; a command still running after 5 s counts as successful (some
     * `xdg-open` wrappers hand the browser over and stay in the foreground).
     */
    function desktop_spawn(string $command): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $spec = [
            0 => ['file', $null, 'r'],
            1 => ['file', $null, 'w'],
            2 => ['file', $null, 'w'],
        ];
        $process = proc_open($command, $spec, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            return false;
        }
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($process);
            if ($status['running'] === false) {
                $exit = (int) $status['exitcode'];
                proc_close($process);
                return $exit === 0;
            }
            usleep(100000);
        }
        // Still running: the browser (or its launcher) took over. Do not wait for it, and do not
        // call proc_close() either, which would block until the browser is closed.
        return true;
    }
}

if (!function_exists('desktop_open_browser')) {
    /**
     * Hands the URL to the default browser. False when the OS refuses the request: the launcher
     * then prints the address instead of pretending a window opened.
     */
    function desktop_open_browser(string $url): bool
    {
        // Only local URLs are ever opened: never let a command string carry anything else.
        if (preg_match('#^https?://(127\.0\.0\.1|localhost)(:\d+)?/#', $url) !== 1) {
            return false;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            // `start` is a cmd builtin and its first quoted argument is the window title.
            if (desktop_spawn('cmd /c start "" "' . $url . '"')) {
                return true;
            }
            return desktop_spawn('rundll32 url.dll,FileProtocolHandler "' . $url . '"');
        }
        $candidates = [];
        $browser = getenv('BROWSER');
        if (is_string($browser) && trim($browser) !== '') {
            $candidates[] = trim($browser) . ' ' . escapeshellarg($url);
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            $candidates[] = 'open ' . escapeshellarg($url);
        } else {
            // No `sensible-browser` here on purpose: on a headless box it prints an error and
            // still exits 0, which would make the launcher believe a window opened.
            $candidates[] = 'xdg-open ' . escapeshellarg($url);
            $candidates[] = 'gio open ' . escapeshellarg($url);
        }
        foreach ($candidates as $command) {
            if (desktop_spawn($command)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('desktop_child_env')) {
    /**
     * Environment for a child PHP process: what we inherited plus the given variables.
     *
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    function desktop_child_env(array $extra = []): array
    {
        $inherited = getenv();
        $env = is_array($inherited) ? $inherited : [];
        foreach ($env as $key => $value) {
            $env[$key] = (string) $value;
        }
        foreach ($extra as $key => $value) {
            $env[$key] = (string) $value;
        }
        return $env;
    }
}


if (!function_exists('desktop_zip_extract')) {
    /**
     * Extracts a zip archive into $dest, dropping the first $strip path components of every entry
     * (the archives ship everything inside a single top-level folder) and refusing entries that
     * would land outside the destination (`..`, absolute paths, drive letters).
     */
    function desktop_zip_extract(string $archive, string $dest, int $strip = 1): bool
    {
        if (!is_file($archive)) {
            return false;
        }
        $dest = rtrim($dest, '/\\');
        if (!is_dir($dest) && !mkdir($dest, 0775, true) && !is_dir($dest)) {
            return false;
        }
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($archive) !== true) {
                return false;
            }
            $ok = true;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $relative = desktop_zip_relative($name, $strip);
                if ($relative === null) {
                    continue;
                }
                $target = $dest . '/' . $relative;
                if (str_ends_with($name, '/')) {
                    if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
                        $ok = false;
                        break;
                    }
                    continue;
                }
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
                    $ok = false;
                    break;
                }
                $stream = $zip->getStream($name);
                if (!is_resource($stream)) {
                    $ok = false;
                    break;
                }
                $out = fopen($target, 'wb');
                if (!is_resource($out)) {
                    fclose($stream);
                    $ok = false;
                    break;
                }
                $copied = stream_copy_to_stream($stream, $out);
                fclose($stream);
                fclose($out);
                if ($copied === false) {
                    $ok = false;
                    break;
                }
            }
            $zip->close();
            return $ok;
        }
        if (class_exists(PharData::class)) {
            try {
                $phar = new PharData($archive);
                $phar->extractTo($dest, null, true);
                return true;
            } catch (\Throwable) {
                return false;
            }
        }
        return false;
    }
}

if (!function_exists('desktop_zip_relative')) {
    /** Path of a zip entry below the stripped prefix, or null when it must be skipped. */
    function desktop_zip_relative(string $entry, int $strip): ?string
    {
        $entry = str_replace('\\', '/', $entry);
        if ($entry === '' || str_starts_with($entry, '/') || preg_match('#^[A-Za-z]:#', $entry) === 1) {
            return null;
        }
        $parts = array_values(array_filter(explode('/', $entry), static fn (string $p): bool => $p !== '' && $p !== '.'));
        if ($strip > 0) {
            $parts = array_slice($parts, $strip);
        }
        if ($parts === [] || in_array('..', $parts, true)) {
            return null;
        }
        return implode('/', $parts);
    }
}

if (!function_exists('desktop_archive_extract')) {
    /**
     * Extracts a release asset (`.zip` on Windows, `.tar.gz` on Linux) into `$dest`, dropping the
     * single top-level folder the archives ship everything in.
     */
    function desktop_archive_extract(string $archive, string $dest, int $strip = 1): bool
    {
        if (!is_file($archive)) {
            return false;
        }
        if (str_ends_with(strtolower($archive), '.zip')) {
            return desktop_zip_extract($archive, $dest, $strip);
        }
        return desktop_tar_extract($archive, $dest, $strip);
    }
}

if (!function_exists('desktop_tar_extract')) {
    /**
     * Extracts a tar (`.tar`, `.tar.gz`, `.tgz`, `.tar.bz2`) archive into `$dest`, skipping the
     * first `$strip` path components of every entry.
     *
     * PharData reads compressed tar archives but cannot strip a prefix while extracting, so the
     * archive is unpacked in a temporary folder and the tree moved entry by entry.
     */
    function desktop_tar_extract(string $archive, string $dest, int $strip = 1): bool
    {
        if (!class_exists(\PharData::class)) {
            return false;
        }
        $dest = rtrim($dest, '/\\');
        if (!is_dir($dest) && !mkdir($dest, 0775, true) && !is_dir($dest)) {
            return false;
        }
        $tmp = rtrim(sys_get_temp_dir(), '/\\') . '/socly-tar-' . getmypid() . '-' . bin2hex(random_bytes(4));
        if (!mkdir($tmp, 0700, true) && !is_dir($tmp)) {
            return false;
        }
        try {
            (new \PharData($archive))->extractTo($tmp, null, true);
        } catch (\Throwable) {
            desktop_rm_tree($tmp);
            return false;
        }
        $ok = true;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tmp, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            /** @var \SplFileInfo $entry */
            $source = $entry->getPathname();
            $relative = desktop_zip_relative(substr($source, strlen($tmp) + 1), $strip);
            if ($relative === null) {
                continue;
            }
            $target = $dest . '/' . $relative;
            if ($entry->isDir()) {
                if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
                    $ok = false;
                    break;
                }
                continue;
            }
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
                $ok = false;
                break;
            }
            if (!copy($source, $target)) {
                $ok = false;
                break;
            }
            // tar keeps the executable bit of the bundled runtime and launchers.
            if (($entry->getPerms() & 0111) !== 0) {
                @chmod($target, 0755);
            }
        }
        desktop_rm_tree($tmp);
        return $ok;
    }
}

