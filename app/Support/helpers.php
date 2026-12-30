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

use Socly\Core\App;
use Socly\Support\PlatformMasterAccess;

require_once __DIR__ . '/error_page.php';
if (is_file(__DIR__ . '/legal_samples.php')) {
    require_once __DIR__ . '/legal_samples.php';
}

if (!function_exists('app')) {
    function app(?string $abstract = null): mixed
    {
        $app = App::getInstance();
        return $abstract === null ? $app : $app->get($abstract);
    }
}

if (!function_exists('__')) {
    function __(string $key, array $replace = []): string
    {
        return app('translator')->get($key, $replace);
    }
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('mb_ucfirst')) {
    /**
     * Upper-case the first character of a multi-byte string, leaving the rest untouched.
     * Used for counterparty names and movement descriptions so free text reads consistently.
     */
    function mb_ucfirst(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($value, 0, 1)) . mb_substr($value, 1);
    }
}

if (!function_exists('view_partial')) {
    /** Render a view partial to string (no layout). */
    function view_partial(string $view, array $data = []): string
    {
        return app(\Socly\Core\View::class)->renderPartial($view, $data);
    }
}

if (!function_exists('field')) {
    /**
     * Render a standard reusable field module.
     *
     * @param array<string, mixed> $props
     */
    function field(string $type, array $props = []): string
    {
        return \Socly\Support\Fields::render($type, $props);
    }
}

if (!function_exists('field_attrs')) {
    /** @param array<string, mixed> $attrs */
    function field_attrs(array $attrs): string
    {
        return \Socly\Support\Fields::attrs($attrs);
    }
}

if (!function_exists('base_url')) {
    function base_url(): string
    {
        $configured = rtrim((string) (app()->config('app.url') ?? ''), '/');

        // Isolated instances: trust APP_URL so links omit /public.
        if (
            defined('SOCLY_INSTANCE_PATH')
            && defined('SOCLY_CODE_PATH')
            && SOCLY_INSTANCE_PATH !== SOCLY_CODE_PATH
            && $configured !== ''
        ) {
            return $configured;
        }

        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host === '') {
            return $configured;
        }

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $https ? 'https' : 'http';

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.' || $dir === '\\') {
            $dir = '';
        }

        // Always prefer the live request host + subdirectory (fixes wrong APP_URL after local tests)
        return $scheme . '://' . $host . $dir;
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        $base = base_url();
        $path = '/' . ltrim($path, '/');
        if ($path === '/') {
            return $base === '' ? '/' : $base . '/';
        }
        return $base . $path;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('/assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return app('csrf')->token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('old_input')) {
    /** @return array<string, mixed> */
    function old_input(): array
    {
        $old = $_SESSION['_old'] ?? [];
        return is_array($old) ? $old : [];
    }
}

if (!function_exists('flash')) {
    function flash(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION['_flash'][$key] ?? $default;
        unset($_SESSION['_flash'][$key]);
        return $value;
    }
}

if (!function_exists('local_url_path')) {
    /**
     * Reduce a redirect target to an in-app path.
     *
     * Forms (and pages still cached in a browser) post the absolute URL of the current page as
     * `redirect`; handing an absolute value to redirect() appended it to the base, so the browser
     * ended up on “https://host/https://host/members?q=…”. An absolute URL keeps only path + query +
     * fragment, the app sub-directory is stripped (url() adds it back) and anything suspicious falls
     * back to $fallback: no open redirect, no doubled base.
     */
    function local_url_path(string $url, string $fallback = '/'): string
    {
        $path = trim($url);
        if (preg_match('~^[a-z][a-z0-9+.\-]*://~i', $path) === 1) {
            $path = (string) preg_replace('~^[a-z][a-z0-9+.\-]*://[^/?\#]*~i', '', $path);
            if ($path === '') {
                $path = '/';
            }
        }
        $basePath = (string) (parse_url(base_url(), PHP_URL_PATH) ?? '');
        $basePath = rtrim(str_replace('\\', '/', $basePath), '/');
        if ($basePath !== '') {
            if ($path === $basePath) {
                $path = '/';
            } elseif (str_starts_with($path, $basePath . '/')) {
                $path = substr($path, strlen($basePath));
            }
        }
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return $fallback;
        }
        if (preg_match('~[\\\\\x00-\x1F\x7F]~', $path) === 1) {
            return $fallback;
        }

        return $path;
    }
}

if (!function_exists('redirect')) {
    /** Redirect to an in-app path (absolute URLs are reduced to their path, see local_url_path()). */
    function redirect(string $path): never
    {
        header('Location: ' . url(local_url_path($path)));
        exit;
    }
}

if (!function_exists('session_idle_seconds')) {
    /**
     * Idle timeout of an authenticated session, in seconds.
     *
     * Configurable with SESSION_IDLE_MINUTES, but never below 15 minutes and never
     * absurdly long: the operator needs time to read a page or answer the phone
     * without being thrown back to the login screen. Heavy jobs are exempt (see
     * SessionIdleMiddleware::holdsHeavyJobLock() and the JS keep-alive).
     */
    function session_idle_seconds(): int
    {
        $minutes = (int) ($_ENV['SESSION_IDLE_MINUTES'] ?? 0);
        if ($minutes < 15) {
            $minutes = 15;
        }
        if ($minutes > 720) {
            $minutes = 720;
        }

        return $minutes * 60;
    }
}

if (!function_exists('setup_eta_reassure_line')) {
    /** Setup ETA reassurance (~15s/step). With $html, duration is highlighted (escaped). */
    function setup_eta_reassure_line(int $steps, bool $html = false): string
    {
        $seconds = max(0, $steps) * 15;
        $wrap = static function (string $duration) use ($html): string {
            $duration = trim($duration);
            if (!$html) {
                return $duration;
            }

            return '<span class="setup-eta-highlight">' . e($duration) . '</span>';
        };

        if ($seconds < 45) {
            return __('setup.greeting_reassure_eta_under', [
                'duration' => $wrap(__('setup.greeting_reassure_eta_duration_under')),
            ]);
        }

        $minutes = (int) max(1, (int) ceil($seconds / 60));
        if ($minutes === 1) {
            return __('setup.greeting_reassure_eta_one', [
                'duration' => $wrap(__('setup.greeting_reassure_eta_duration_one')),
            ]);
        }

        return __('setup.greeting_reassure_eta_many', [
            'duration' => $wrap(__('setup.greeting_reassure_eta_duration_many', [
                'count' => (string) $minutes,
            ])),
        ]);
    }
}

if (!function_exists('code_path')) {
    /** Shared application code root (may differ from instance data root). */
    function code_path(string $path = ''): string
    {
        $base = defined('SOCLY_CODE_PATH') ? (string) SOCLY_CODE_PATH : dirname(__DIR__, 2);
        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('base_path')) {
    /** Instance root: .env, storage, installed.lock (falls back to code root). */
    function base_path(string $path = ''): string
    {
        $base = defined('SOCLY_INSTANCE_PATH') ? (string) SOCLY_INSTANCE_PATH : code_path();
        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
    }
}

if (!function_exists('user_upload_period')) {
    /**
     * Year/month folder for user uploads (reference date or today).
     *
     * @return array{year:string,month:string}
     */
    function user_upload_period(?string $referenceDate = null): array
    {
        $ts = time();
        if ($referenceDate !== null && trim($referenceDate) !== '') {
            $parsed = strtotime(trim($referenceDate));
            if ($parsed !== false) {
                $ts = $parsed;
            }
        }
        return [
            'year' => date('Y', $ts),
            'month' => date('m', $ts),
        ];
    }
}

if (!function_exists('user_upload_paths')) {
    /**
     * Build storage paths under uploads/users/YYYY/MM/{category}/.
     *
     * @return array{dir:string,relative_dir:string,relative:string,absolute:string}
     */
    function user_upload_paths(string $category, ?string $referenceDate = null, string $filename = ''): array
    {
        $category = trim($category, '/');
        $period = user_upload_period($referenceDate);
        $relativeDir = 'users/' . $period['year'] . '/' . $period['month'] . '/' . $category;
        $dir = storage_path('uploads/' . $relativeDir);
        ensure_directory($dir);
        $filename = ltrim($filename, '/');
        $relative = $filename !== '' ? $relativeDir . '/' . $filename : $relativeDir;
        $absolute = $filename !== '' ? $dir . '/' . $filename : $dir;
        return [
            'dir' => $dir,
            'relative_dir' => $relativeDir,
            'relative' => $relative,
            'absolute' => $absolute,
        ];
    }
}

if (!function_exists('user_upload_relative_path')) {
    /** Relative path stored in DB (under storage/uploads/, without uploads/ prefix). */
    function user_upload_relative_path(string $category, ?string $referenceDate, string $filename): string
    {
        return user_upload_paths($category, $referenceDate, $filename)['relative'];
    }
}

if (!function_exists('is_user_upload_relative_path')) {
    function is_user_upload_relative_path(string $relative): bool
    {
        $relative = ltrim($relative, '/');
        if (str_starts_with($relative, 'uploads/')) {
            $relative = substr($relative, strlen('uploads/'));
        }
        if (str_contains($relative, '..') || str_contains($relative, '\\')) {
            return false;
        }
        if (str_starts_with($relative, 'users/')) {
            return (bool) preg_match('#^users/\d{4}/\d{2}/[a-zA-Z0-9._/-]+$#', $relative);
        }
        if (str_starts_with($relative, 'members/') || str_starts_with($relative, 'enrollment/') || str_starts_with($relative, 'branding/')) {
            return (bool) preg_match('#^(members|enrollment|branding)/[a-zA-Z0-9._/-]+$#', $relative);
        }
        if (str_starts_with($relative, 'documents/')) {
            return (bool) preg_match('#^documents/[a-zA-Z0-9._-]+$#', $relative);
        }
        return false;
    }
}

if (!function_exists('locale_flag_url')) {
    function locale_flag_url(string $locale): string
    {
        $code = strtolower(substr(preg_replace('/[^a-z]/i', '', $locale) ?: 'it', 0, 2));
        if (!in_array($code, ['it', 'de', 'en'], true)) {
            $code = 'it';
        }
        // Local SVG assets (no external CDN) — English uses UK flag.
        return asset('flags/' . $code . '.svg');
    }
}

if (!function_exists('dial_flag_url')) {
    function dial_flag_url(string $iso): string
    {
        $code = strtolower(substr(preg_replace('/[^a-z]/i', '', $iso) ?: 'it', 0, 2));

        return 'https://flagcdn.com/w20/' . rawurlencode($code) . '.png';
    }
}

if (!function_exists('phone_dial_codes')) {
    /** @return list<array{iso:string,dial:string,name:string}> */
    function phone_dial_codes(): array
    {
        static $codes = null;
        if ($codes === null) {
            /** @var list<array{iso:string,dial:string,name:string}> $codes */
            $codes = require code_path('app/Support/phone_dial_codes.php');
        }

        return $codes;
    }
}

if (!function_exists('phone_dial_sort_keys')) {
    /** @return list<string> Dial codes longest-first for parsing. */
    function phone_dial_sort_keys(): array
    {
        static $keys = null;
        if ($keys === null) {
            $keys = array_values(array_unique(array_map(
                static fn (array $row): string => (string) $row['dial'],
                phone_dial_codes()
            )));
            usort($keys, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        }

        return $keys;
    }
}

if (!function_exists('parse_stored_phone')) {
    /**
     * @return array{dial:string,national:string}
     */
    function parse_stored_phone(?string $raw, string $defaultDial = '39'): array
    {
        $cleaned = trim((string) $raw);
        if ($cleaned === '') {
            return ['dial' => $defaultDial, 'national' => ''];
        }

        $digits = preg_replace('/\D+/', '', $cleaned) ?? '';
        $dial = $defaultDial;
        $national = $cleaned;

        if (str_starts_with($cleaned, '+')) {
            foreach (phone_dial_sort_keys() as $code) {
                if ($digits !== '' && str_starts_with($digits, $code) && strlen($digits) > strlen($code) + 3) {
                    $dial = $code;
                    $national = substr($digits, strlen($code));
                    break;
                }
            }
        } elseif (str_starts_with($digits, '00')) {
            $rest = substr($digits, 2);
            foreach (phone_dial_sort_keys() as $code) {
                if ($rest !== '' && str_starts_with($rest, $code) && strlen($rest) > strlen($code) + 3) {
                    $dial = $code;
                    $national = substr($rest, strlen($code));
                    break;
                }
            }
        } elseif ($defaultDial === '39' && str_starts_with($digits, '39') && strlen($digits) > 11) {
            $dial = '39';
            $national = substr($digits, 2);
        } else {
            $national = preg_replace('/\D+/', '', $cleaned) ?? '';
        }

        // Always keep national as bare digits (spaces/dashes/parens stripped).
        $national = preg_replace('/\D+/', '', (string) $national) ?? '';

        return ['dial' => $dial, 'national' => $national];
    }
}

if (!function_exists('format_stored_phone')) {
    function format_stored_phone(string $dial, string $national): string
    {
        $dial = preg_replace('/\D+/', '', $dial) ?? '';
        $national = preg_replace('/\D+/', '', $national) ?? '';
        if ($dial === '' || $national === '') {
            return '';
        }

        // Compact E.164 — no spaces — for SMS / automated dialing.
        return '+' . $dial . $national;
    }
}

if (!function_exists('normalize_phone_value')) {
    function normalize_phone_value(?string $raw, string $defaultDial = '39'): string
    {
        $parsed = parse_stored_phone($raw, $defaultDial);
        if ($parsed['national'] === '') {
            return '';
        }

        return format_stored_phone($parsed['dial'], $parsed['national']);
    }
}

if (!function_exists('is_valid_phone_value')) {
    function is_valid_phone_value(?string $raw, string $defaultDial = '39'): bool
    {
        $parsed = parse_stored_phone($raw, $defaultDial);
        if ($parsed['national'] === '') {
            return true;
        }

        $digits = preg_replace('/\D+/', '', $parsed['national']) ?? '';
        if ($digits === '' || strlen($digits) < 4 || strlen($digits) > 14) {
            return false;
        }

        if ($parsed['dial'] === '39') {
            if (str_starts_with($digits, '39') && strlen($digits) > 10) {
                $digits = substr($digits, 2);
            }

            return (bool) preg_match('/^(?:3\d{8,9}|0\d{5,10})$/', $digits);
        }

        return (bool) preg_match('/^\d{4,14}$/', $digits);
    }
}

if (!function_exists('validate_birth_date_bounds')) {
    /**
     * Birth date bounds: not in the future and within the last 100 years.
     *
     * @return string|null Validation message key or null if valid/empty
     */
    function validate_birth_date_bounds(?string $date): ?string
    {
        $date = trim((string) $date);
        if ($date === '') {
            return null;
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return 'validation.date';
        }
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if ($year < 1000 || !checkdate($month, $day, $year)) {
            return 'validation.date';
        }
        try {
            $born = new \DateTimeImmutable($date);
            $today = new \DateTimeImmutable('today');
        } catch (\Exception) {
            return 'validation.date';
        }
        if ($born > $today) {
            return 'validation.birth_date_future';
        }
        $oldest = $today->modify('-100 years');
        if ($born < $oldest) {
            return 'validation.birth_date_too_old';
        }
        return null;
    }
}

if (!function_exists('validate_adult_birth_date')) {
    /**
     * Adult birth date: bounds + at least 18 years old (setup/org officers).
     *
     * @return string|null Validation message key or null if valid/empty
     */
    function validate_adult_birth_date(?string $date): ?string
    {
        $bounds = validate_birth_date_bounds($date);
        if ($bounds !== null) {
            return $bounds;
        }
        $date = trim((string) $date);
        if ($date === '') {
            return null;
        }
        try {
            $born = new \DateTimeImmutable($date);
            $today = new \DateTimeImmutable('today');
        } catch (\Exception) {
            return 'validation.date';
        }
        $minAdult = $today->modify('-18 years');
        if ($born > $minAdult) {
            return 'validation.birth_date_minor';
        }
        return null;
    }
}

if (!function_exists('socly_site_url')) {
    /** Base URL of socly.it for all app ↔ website API calls. */
    function socly_site_url(): string
    {
        $default = 'https://socly.it';
        // Use apex host: www.socly.it 301-redirects and breaks browser CORS for news/API.
        $url = trim((string) ($_ENV['SOCLY_SITE_URL'] ?? ''));
        if ($url === '') {
            return $default;
        }
        // A self-hosted instance must never call its own domain for product news:
        // /api/news.php does not exist there (404). The public site is static and
        // independent from where SOCLY is installed.
        $appHost = parse_url((string) ($_ENV['APP_URL'] ?? ''), PHP_URL_HOST);
        $siteHost = parse_url($url, PHP_URL_HOST);
        if (is_string($appHost) && is_string($siteHost) && $appHost !== ''
            && $siteHost !== '' && strcasecmp($appHost, $siteHost) === 0) {
            return $default;
        }
        return rtrim($url, '/');
    }
}

if (!function_exists('socly_site_api_url')) {
    function socly_site_api_url(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        return socly_site_url() . $path;
    }
}

if (!function_exists('socly_news_api_url')) {
    function socly_news_api_url(): string
    {
        $override = trim((string) ($_ENV['SOCLY_NEWS_API_URL'] ?? ''));
        if ($override !== '') {
            return $override;
        }
        return socly_site_api_url('/api/news.php');
    }
}

if (!function_exists('socly_platform_api_url')) {
    function socly_platform_api_url(): string
    {
        $override = trim((string) ($_ENV['SOCLY_PLATFORM_API_URL'] ?? ''));
        if ($override !== '') {
            return $override;
        }
        return socly_site_api_url('/api/platform.php');
    }
}

if (!function_exists('socly_addons_api_url')) {
    /** Base URL of the add-on licence/manifest API (socly.it by default). */
    function socly_addons_api_url(): string
    {
        $override = trim((string) ($_ENV['SOCLY_ADDONS_API_URL'] ?? ''));
        if ($override !== '') {
            return $override;
        }

        return socly_site_api_url('/api/addons.php');
    }
}

if (!function_exists('resolve_upload_absolute_path')) {
    /** Resolve a stored relative upload path to an absolute filesystem path. */
    function resolve_upload_absolute_path(string $relative): ?string
    {
        $relative = ltrim($relative, '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }
        if (str_starts_with($relative, 'uploads/')) {
            $full = storage_path($relative);
        } elseif (str_starts_with($relative, 'documents/')) {
            $full = storage_path($relative);
        } else {
            $full = storage_path('uploads/' . $relative);
        }
        return is_file($full) ? $full : null;
    }
}

if (!function_exists('is_temporary_instance')) {
    function is_temporary_instance(): bool
    {
        try {
            return (string) app(\Socly\Services\SettingsService::class)->get('app.temporary_instance', '0') === '1';
        } catch (\Throwable) {
            return defined('SOCLY_INSTANCE_PATH')
                && defined('SOCLY_CODE_PATH')
                && SOCLY_INSTANCE_PATH !== SOCLY_CODE_PATH;
        }
    }
}

if (!function_exists('is_demo_preview')) {
    /** Ephemeral login preview session — wiped when the user exits. */
    function is_demo_preview(): bool
    {
        try {
            return (string) app(\Socly\Services\SettingsService::class)->get('app.demo_preview', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }
}

if (!function_exists('is_desktop_edition')) {
    /**
     * Stand-alone (desktop) edition: the installer/launcher owns the instance (SQLite file, per-user
     * data folder, no server). `.env` carries `SOCLY_DESKTOP_CHANNEL=1` and the path the launcher
     * writes the release data to.
     *
     * The desktop edition has a single operator on the machine, so it opens the guided setup as soon
     * as it is started on an installation that is not configured yet: the hosted editions keep the
     * "never auto-enter the wizard" rule, where the login page must always be reachable.
     */
    function is_desktop_edition(): bool
    {
        if (trim((string) ($_ENV['SOCLY_DESKTOP_UPDATE_STATE'] ?? '')) !== '') {
            return true;
        }

        return trim((string) ($_ENV['SOCLY_DESKTOP_CHANNEL'] ?? '')) === '1';
    }
}

if (!function_exists('is_demo_instance')) {
    /**
     * True for every kind of demo/showcase instance: TTL-bound temporary
     * instances and ephemeral login previews seeded from the guest page.
     *
     * A demo is not an installation to complete: it must never open the guided
     * setup and must never expose configuration to its association admin.
     */
    function is_demo_instance(): bool
    {
        return (function_exists('is_temporary_instance') && is_temporary_instance())
            || (function_exists('is_demo_preview') && is_demo_preview());
    }
}

if (!function_exists('ensure_directory')) {
    /** Create a directory if missing; never throws on permission warnings. */
    function ensure_directory(string $path, int $mode = 0775): bool
    {
        if (is_dir($path)) {
            return is_writable($path);
        }
        $ok = @mkdir($path, $mode, true);
        return ($ok || is_dir($path)) && is_writable($path);
    }
}

if (!function_exists('credit_line')) {
    function credit_line(): string
    {
        return str_replace(
            ':heart',
            '<span class="heart" aria-hidden="true">❤</span>',
            e(__('auth.footer_tagline'))
        );
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return app()->config($key, $default);
    }
}

if (!function_exists('auth_user')) {
    function auth_user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }
}

if (!function_exists('is_platform_master')) {
    /**
     * True only for the built-in maintenance account while a maintenance
     * credential is usable (signed .env credential or the hosted build's fixed
     * one). Regular association users can never gain system-admin privileges.
     */
    function is_platform_master(): bool
    {
        $user = auth_user();
        return !empty($user['is_system_admin'])
            && PlatformMasterAccess::isMasterEmail((string) ($user['email'] ?? ''))
            && PlatformMasterAccess::isUsable();
    }
}

if (!function_exists('can')) {
    function can(string $permission): bool
    {
        $user = auth_user();
        if (!$user) {
            return false;
        }
        if (!empty($user['is_system_admin'])) {
            return is_platform_master();
        }
        // Demos: never expose settings/users/plugins to the association admin.
        // A showcase is not an installation to configure — and this must not
        // depend on whether the guided setup happens to look “complete”.
        if (in_array($permission, [
            \Socly\Support\Permission::SETTINGS_MANAGE,
            \Socly\Support\Permission::USERS_MANAGE,
            \Socly\Support\Permission::PLUGINS_MANAGE,
        ], true)) {
            static $demoConfigLocked = null;
            if ($demoConfigLocked === null) {
                $demoConfigLocked = false;
                try {
                    $demoConfigLocked = function_exists('is_demo_instance')
                        && is_demo_instance()
                        && app()->isInstalled();
                } catch (\Throwable) {
                    $demoConfigLocked = false;
                }
            }
            if ($demoConfigLocked) {
                return false;
            }
        }
        $perms = $_SESSION['permissions'] ?? [];
        return in_array($permission, $perms, true);
    }
}

if (!function_exists('can_manage_updates')) {
    /**
     * Any administrator may run the updater: system admins, users with
     * settings.manage and the association president — not only the built-in
     * maintenance account.
     */
    function can_manage_updates(): bool
    {
        $user = auth_user();
        if (!$user) {
            return false;
        }
        if (!empty($user['is_system_admin'])) {
            return is_platform_master();
        }
        // Demos keep the configuration area locked for association admins.
        if (function_exists('is_demo_instance') && is_demo_instance()) {
            return false;
        }
        if (can(\Socly\Support\Permission::SETTINGS_MANAGE)) {
            return true;
        }
        return in_array(strtolower(trim((string) ($user['role'] ?? ''))), ['president', 'admin'], true);
    }
}

if (!function_exists('component_enabled')) {
    function component_enabled(string $key): bool
    {
        try {
            if (!app()->isInstalled()) {
                return true;
            }
            return app(\Socly\Services\ComponentService::class)->isEnabled($key);
        } catch (\Throwable) {
            return true;
        }
    }
}

if (!function_exists('addon_active')) {
    /**
     * True when a paid add-on is installed, enabled and covered by the licence.
     * Core features that belong to an add-on must use this gate (never assume the
     * add-on package is present: the public tree does not ship it).
     */
    function addon_active(string $id): bool
    {
        static $cache = [];
        $id = strtolower(trim($id));
        if ($id === '') {
            return false;
        }
        if (array_key_exists($id, $cache)) {
            return $cache[$id];
        }
        $cache[$id] = false;
        try {
            if (!app()->isInstalled()) {
                return false;
            }
            $db = app(\Socly\Core\Database::class);
            $addon = $db->fetch(
                "SELECT id FROM addons WHERE id = :id AND status = 'active' LIMIT 1",
                ['id' => $id]
            );
            if ($addon === null) {
                return false;
            }
            $state = $db->fetch('SELECT is_enabled FROM plugins WHERE id = :id LIMIT 1', ['id' => $id]);
            if ($state === null || empty($state['is_enabled'])) {
                return false;
            }
            $license = app(\Socly\Core\Addon\LicenseService::class)->statusFor($id);
            $cache[$id] = !empty($license['licensed']);
        } catch (\Throwable) {
            $cache[$id] = false;
        }

        return $cache[$id];
    }
}

if (!function_exists('upload_limit_bytes')) {
    function upload_limit_bytes(): int
    {
        try {
            if (app()->isInstalled()) {
                return app(\Socly\Services\DocumentService::class)->uploadLimitBytes();
            }
        } catch (\Throwable) {
        }
        return 25 * 1024 * 1024;
    }
}

if (!function_exists('upload_max_mb')) {
    function upload_max_mb(): int
    {
        return max(1, (int) ceil(upload_limit_bytes() / (1024 * 1024)));
    }
}

if (!function_exists('upload_post_too_large')) {
    function upload_post_too_large(): bool
    {
        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length < 1) {
            return false;
        }
        return $length > upload_limit_bytes();
    }
}

if (!function_exists('require_component')) {
    function require_component(string $key): void
    {
        if (!component_enabled($key)) {
            redirect('/dashboard');
        }
    }
}

if (!function_exists('app_version')) {
    function app_version(): string
    {
        $configured = (string) config('app.version', '');
        if ($configured !== '') {
            return sanitize_app_version($configured);
        }
        foreach ([code_path('VERSION'), base_path('VERSION')] as $path) {
            if (is_file($path)) {
                return sanitize_app_version((string) file_get_contents($path));
            }
        }
        return '0.0.0';
    }
}

if (!function_exists('sanitize_app_version')) {
    /** Keep only a clean semver; strip accidental git conflict markers. */
    function sanitize_app_version(string $raw): string
    {
        $raw = str_replace("\r", '', $raw);
        if (str_contains($raw, '<<<<<<') || str_contains($raw, '>>>>>>') || str_contains($raw, '======')) {
            if (preg_match_all('/\b(\d+\.\d+\.\d+)\b/', $raw, $matches) && $matches[1] !== []) {
                // Prefer the release series (1.1.x) over CI chore bumps (1.0.x) when both appear.
                $candidates = $matches[1];
                usort($candidates, static function (string $a, string $b): int {
                    $pa = array_map('intval', explode('.', $a));
                    $pb = array_map('intval', explode('.', $b));
                    return $pb <=> $pa;
                });
                return $candidates[0];
            }
        }
        $line = trim(explode("\n", $raw, 2)[0] ?? '');
        if (preg_match('/^\d+\.\d+\.\d+$/', $line) === 1) {
            return $line;
        }
        if (preg_match('/\b(\d+\.\d+\.\d+)\b/', $raw, $m) === 1) {
            return $m[1];
        }
        return '0.0.0';
    }
}

if (!function_exists('app_locale')) {
    function app_locale(): string
    {
        // LocaleMiddleware resolves the request locale (user choice, `?lang=` switch, app
        // default) into the session: dates and number formats must follow the same language
        // the labels are rendered in.
        $session = (string) ($_SESSION['locale'] ?? '');
        if (in_array($session, ['it', 'de', 'en'], true)) {
            return $session;
        }
        return (string) (auth_user()['locale'] ?? config('app.locale', 'it'));
    }
}

if (!function_exists('format_date')) {
    /**
     * Display a stored ISO date (Y-m-d or datetime) in the active locale.
     * Italian/English: dd/mm/yyyy · German: dd.mm.yyyy
     */
    function format_date(null|string $value, ?string $locale = null): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        $datePart = substr($value, 0, 10);
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $datePart);
        if (!$dt instanceof \DateTimeImmutable) {
            try {
                $dt = new \DateTimeImmutable($value);
            } catch (\Throwable) {
                return $value;
            }
        }
        $locale = $locale ?? app_locale();
        return match ($locale) {
            'de' => $dt->format('d.m.Y'),
            default => $dt->format('d/m/Y'),
        };
    }
}

if (!function_exists('document_period_label')) {
    /**
     * Year + optional month range for repository documents (e.g. bank statements).
     *
     * @param array<string,mixed> $doc
     */
    function document_period_label(array $doc, ?string $locale = null): string
    {
        $year = (int) ($doc['reference_year'] ?? 0);
        if ($year < 1900) {
            return '';
        }
        $from = (int) ($doc['reference_month_from'] ?? 0);
        $to = (int) ($doc['reference_month_to'] ?? 0);
        if ($from < 1 || $from > 12) {
            return (string) $year;
        }
        if ($to < 1 || $to > 12) {
            $to = $from;
        }
        $locale = $locale ?? (function_exists('app_locale') ? app_locale() : 'it');
        $monthName = static function (int $month) use ($locale): string {
            $fallback = [
                'it' => ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'],
                'de' => ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'],
                'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            ];
            $list = $fallback[$locale] ?? $fallback['it'];
            if (class_exists(\IntlDateFormatter::class)) {
                $dt = \DateTimeImmutable::createFromFormat('!n', (string) $month);
                if ($dt instanceof \DateTimeImmutable) {
                    $formatter = new \IntlDateFormatter(
                        match ($locale) {
                            'de' => 'de_DE',
                            'en' => 'en_GB',
                            default => 'it_IT',
                        },
                        \IntlDateFormatter::NONE,
                        \IntlDateFormatter::NONE,
                        null,
                        null,
                        'MMM'
                    );
                    $label = $formatter->format($dt);
                    if (is_string($label) && $label !== '') {
                        return rtrim($label, '.');
                    }
                }
            }

            return $list[$month - 1] ?? (string) $month;
        };
        $fromLabel = $monthName($from);
        if ($to === $from) {
            return $fromLabel . ' ' . $year;
        }

        return $fromLabel . '–' . $monthName($to) . ' ' . $year;
    }
}

if (!function_exists('localized')) {
    function localized(mixed $value, ?string $locale = null): string
    {
        $locale = $locale ?? (auth_user()['locale'] ?? config('app.locale', 'it'));
        if (is_array($value)) {
            return (string) ($value[$locale] ?? $value['it'] ?? reset($value) ?: '');
        }
        if (is_string($value) && str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return localized($decoded, $locale);
            }
        }
        return (string) $value;
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(null|string $value, ?string $locale = null): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable) {
            return '';
        }
        $locale = $locale ?? app_locale();
        return $date->format($locale === 'de' ? 'd.m.Y H:i' : 'd/m/Y H:i');
    }
}

if (!function_exists('assoc_capitalize_name')) {
    /** First letter uppercase (UTF-8), rest unchanged. */
    function assoc_capitalize_name(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        $first = mb_substr($name, 0, 1, 'UTF-8');
        $rest = mb_substr($name, 1, null, 'UTF-8');
        return mb_strtoupper($first, 'UTF-8') . $rest;
    }
}

if (!function_exists('sentence_case')) {
    /** First letter uppercase and the remaining text lowercase (UTF-8). */
    function sentence_case(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        if ($value === '') {
            return '';
        }
        $value = mb_strtolower($value, 'UTF-8');
        return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($value, 1, null, 'UTF-8');
    }
}

if (!function_exists('person_name_case')) {
    /**
     * Person name casing: each distinct word starts uppercase, rest lowercase.
     * Also capitalizes after hyphen or apostrophe (Jean-Pierre, D'Angelo).
     */
    function person_name_case(?string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
        if ($name === '') {
            return '';
        }
        $name = mb_strtolower($name, 'UTF-8');
        $out = preg_replace_callback(
            '/(?:^|[\s\-\'’])\p{L}/u',
            static function (array $m): string {
                return mb_strtoupper($m[0], 'UTF-8');
            },
            $name
        );

        return is_string($out) ? $out : $name;
    }
}

if (!function_exists('assoc_name_contains_legal')) {
    /**
     * True when the association name already embeds the legal-form code (or APS long form),
     * so we must not append / demand it again.
     */
    function assoc_name_contains_legal(string $name, string $legal): bool
    {
        $name = trim($name);
        $legal = strtoupper(trim($legal));
        if ($name === '' || $legal === '') {
            return false;
        }
        $upper = mb_strtoupper($name, 'UTF-8');
        $quoted = preg_quote($legal, '/');
        // Token match: avoid “APS APS” and false hits inside longer words.
        if (preg_match('/(?:^|[\s\-–—,.;:\/(])' . $quoted . '(?:$|[\s\-–—,.;:\/)])/u', $upper) === 1) {
            return true;
        }
        foreach (\Socly\Setup\AssociationLegalForms::embeddedPhrases($legal) as $phrase) {
            $phrase = trim($phrase);
            if ($phrase === '') {
                continue;
            }
            // Short aliases (e.g. VBO): token match like the code itself.
            if (mb_strlen($phrase, 'UTF-8') <= 6) {
                $quotedAlias = preg_quote(mb_strtoupper($phrase, 'UTF-8'), '/');
                if (preg_match('/(?:^|[\s\-–—,.;:\/(])' . $quotedAlias . '(?:$|[\s\-–—,.;:\/)])/u', $upper) === 1) {
                    return true;
                }
                continue;
            }
            if (mb_stripos($name, $phrase, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('assoc_display_name')) {
    /**
     * Plain-text association name + legal suffix (skipped if already in the name).
     */
    function assoc_display_name(?string $name = null, ?string $legal = null): string
    {
        $branding = app()->branding();
        $name = assoc_capitalize_name((string) ($name ?? $branding['name'] ?? ''));
        $legal = strtoupper(trim((string) ($legal ?? $branding['legal_name'] ?? '')));
        if ($name === '' || strcasecmp($name, 'SOCLY') === 0) {
            return '';
        }
        if ($legal !== '' && !assoc_name_contains_legal($name, $legal)) {
            return trim($name . ' ' . $legal);
        }
        return $name;
    }
}

if (!function_exists('assoc_lockup_html')) {
    /**
     * Association display: name (normal) + legal name (smaller, faded).
     * Skips the legal suffix when it is already present in the name.
     */
    function assoc_lockup_html(array $opts = []): string
    {
        $branding = app()->branding();
        $name = assoc_capitalize_name((string) ($opts['name'] ?? $branding['name'] ?? ''));
        $nameDe = assoc_capitalize_name((string) ($opts['name_de'] ?? $branding['name_de'] ?? ''));
        $legal = strtoupper(trim((string) ($opts['legal_name'] ?? $branding['legal_name'] ?? '')));
        if ($name === '' || strcasecmp($name, 'SOCLY') === 0) {
            return '';
        }
        $display = $name;
        if ($nameDe !== '' && strcasecmp($nameDe, $name) !== 0) {
            $display = $name . ' / ' . $nameDe;
        }
        $mod = trim((string) ($opts['class'] ?? ''));
        $class = 'assoc-lockup' . ($mod !== '' ? ' ' . $mod : '');
        $html = '<span class="' . e($class) . '">';
        $html .= '<span class="assoc-name" title="' . e($display) . '">' . e($display) . '</span>';
        if ($legal !== '' && !assoc_name_contains_legal($name, $legal) && !assoc_name_contains_legal($nameDe, $legal)) {
            $html .= '<span class="assoc-legal">' . e(\Socly\Setup\AssociationLegalForms::displayCode($legal)) . '</span>';
        }
        $html .= '</span>';
        return $html;
    }
}

if (!function_exists('socly_word_html')) {
    /** Standalone SOCLY wordmark as styled text (for footers / inline with other copy). */
    function socly_word_html(string $class = ''): string
    {
        $cls = 'socly-word' . ($class !== '' ? ' ' . $class : '');
        return '<span class="' . e($cls) . '">SOCLY</span>';
    }
}

if (!function_exists('with_socly_word')) {
    /**
     * Escape text and style every “SOCLY” / “Socly” like the product wordmark (color/weight/size).
     */
    function with_socly_word(string $text): string
    {
        $escaped = e($text);
        $out = preg_replace('/Socly/i', socly_word_html(), $escaped);
        return is_string($out) ? $out : $escaped;
    }
}

if (!function_exists('with_auth_asterisk')) {
    /**
     * Mark free-plan asterisks as muted (for login brand copy / license footnote). Expects
     * already-escaped HTML (e.g. from with_socly_word / e()).
     */
    function with_auth_asterisk(string $html): string
    {
        return str_replace('*', '<span class="auth-asterisk" aria-hidden="true">*</span>', $html);
    }
}

if (!function_exists('socly_mark_url')) {
    /** Full Socly lockup (icon + wordmark) from assets. */
    function socly_mark_url(string $tone = 'dark'): string
    {
        $file = $tone === 'light' ? 'socly-mark-light.png' : 'socly-mark.png';
        $path = base_path('public/assets/img/' . $file);
        $v = is_file($path) ? (string) filemtime($path) : (string) time();
        return asset('img/' . $file) . '?v=' . rawurlencode($v);
    }
}

if (!function_exists('assoc_logo_url')) {
    function assoc_logo_url(): ?string
    {
        if (!app()->isInstalled()) {
            return null;
        }
        try {
            $path = trim((string) app(\Socly\Services\SettingsService::class)->get('branding.logo', ''));
            if ($path === '' || str_contains($path, '..')) {
                return null;
            }
            $absolute = storage_path('uploads/' . ltrim($path, '/'));
            if (!is_file($absolute)) {
                return null;
            }
            return url('/branding/logo') . '?v=' . rawurlencode((string) filemtime($absolute));
        } catch (\Throwable) {
            return null;
        }
    }
}

if (!function_exists('assoc_logo_img')) {
    function assoc_logo_img(string $class = 'assoc-logo', string $alt = ''): string
    {
        $url = assoc_logo_url();
        if ($alt === '') {
            $branding = app()->branding();
            $alt = trim((string) ($branding['name'] ?? 'SOCLY'));
        }
        // The element always remains in the DOM (hidden if there is no logo): so uploading from the settings
        // page also immediately updates the sidebar, without having to reload.
        $attrs = ' class="' . e($class) . '" data-assoc-logo alt="' . e($alt) . '" decoding="async"';
        if ($url !== null) {
            $attrs .= ' src="' . e($url) . '"';
        } else {
            $attrs .= ' hidden';
        }
        return '<img' . $attrs . '>';
    }
}

if (!function_exists('brand_normalize_hex')) {
    function brand_normalize_hex(?string $hex, string $fallback = '#000000'): string
    {
        $raw = strtoupper(trim((string) $hex));
        if (preg_match('/^#[0-9A-F]{6}$/', $raw) === 1) {
            return $raw;
        }
        if (preg_match('/^#[0-9A-F]{3}$/', $raw) === 1) {
            return '#' . $raw[1] . $raw[1] . $raw[2] . $raw[2] . $raw[3] . $raw[3];
        }
        $fallback = strtoupper(trim($fallback));
        return preg_match('/^#[0-9A-F]{6}$/', $fallback) === 1 ? $fallback : '#000000';
    }
}

if (!function_exists('brand_hex_to_rgb')) {
    /** @return array{0:int,1:int,2:int} */
    function brand_hex_to_rgb(string $hex): array
    {
        $hex = brand_normalize_hex($hex);
        return [
            hexdec(substr($hex, 1, 2)),
            hexdec(substr($hex, 3, 2)),
            hexdec(substr($hex, 5, 2)),
        ];
    }
}

if (!function_exists('brand_rgb_to_hex')) {
    function brand_rgb_to_hex(int $r, int $g, int $b): string
    {
        return sprintf(
            '#%02X%02X%02X',
            max(0, min(255, $r)),
            max(0, min(255, $g)),
            max(0, min(255, $b))
        );
    }
}

if (!function_exists('brand_mix_hex')) {
    /** Mix $from toward $to by $amount (0..1). */
    function brand_mix_hex(string $from, string $to, float $amount): string
    {
        $amount = max(0.0, min(1.0, $amount));
        [$r1, $g1, $b1] = brand_hex_to_rgb($from);
        [$r2, $g2, $b2] = brand_hex_to_rgb($to);
        return brand_rgb_to_hex(
            (int) round($r1 + ($r2 - $r1) * $amount),
            (int) round($g1 + ($g2 - $g1) * $amount),
            (int) round($b1 + ($b2 - $b1) * $amount)
        );
    }
}

if (!function_exists('brand_relative_luminance')) {
    function brand_relative_luminance(string $hex): float
    {
        $channel = static function (int $value): float {
            $c = $value / 255.0;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = brand_hex_to_rgb($hex);
        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }
}

if (!function_exists('brand_contrast_ratio')) {
    function brand_contrast_ratio(string $a, string $b): float
    {
        $l1 = brand_relative_luminance($a);
        $l2 = brand_relative_luminance($b);
        $hi = max($l1, $l2);
        $lo = min($l1, $l2);
        return ($hi + 0.05) / ($lo + 0.05);
    }
}

if (!function_exists('brand_readable_hex')) {
    /**
     * Adjust $fg toward black/white until it meets WCAG contrast against $bg.
     */
    function brand_readable_hex(string $fg, string $bg = '#FFFFFF', float $minRatio = 4.5): string
    {
        $fg = brand_normalize_hex($fg);
        $bg = brand_normalize_hex($bg, '#FFFFFF');
        if (brand_contrast_ratio($fg, $bg) >= $minRatio) {
            return $fg;
        }
        $toward = brand_relative_luminance($bg) > 0.45 ? '#000000' : '#FFFFFF';
        $best = $fg;
        $bestRatio = brand_contrast_ratio($fg, $bg);
        for ($i = 1; $i <= 48; $i++) {
            $candidate = brand_mix_hex($fg, $toward, $i / 48);
            $ratio = brand_contrast_ratio($candidate, $bg);
            if ($ratio > $bestRatio) {
                $best = $candidate;
                $bestRatio = $ratio;
            }
            if ($ratio >= $minRatio) {
                return $candidate;
            }
        }
        return $best;
    }
}

if (!function_exists('brand_on_color')) {
    /** White or near-black text that best contrasts against $bg (WCAG). */
    function brand_on_color(string $bg): string
    {
        $bg = brand_normalize_hex($bg, '#0D6E66');
        $white = '#FFFFFF';
        $dark = '#121212';
        return brand_contrast_ratio($white, $bg) >= brand_contrast_ratio($dark, $bg) ? $white : $dark;
    }
}

if (!function_exists('brand_derived_css_vars')) {
    /**
     * Readable brand text colors for light and dark surfaces.
     *
     * @return array<string,string>
     */
    function brand_derived_css_vars(?string $primary = null, ?string $accent = null): array
    {
        $primary = brand_normalize_hex($primary ?? '#0D6E66', '#0D6E66');
        $accent = brand_normalize_hex($accent ?? '#B84A1B', '#B84A1B');
        $paper = '#FFFFFF';
        $deep = brand_mix_hex($primary, '#000000', 0.72);
        $accentInk = brand_readable_hex($accent, $paper, 4.5);
        $primaryInk = brand_readable_hex($primary, $paper, 4.5);
        // Dark panels (auth brand column, sidebar) start from --brand-primary,
        // the lightest shade of the gradient: checking the contrast there — not
        // only on the deepest mix — keeps the association name readable (AA).
        $accentOnDark = brand_readable_hex($accent, $primary, 4.5);
        $accentMuted = brand_readable_hex(brand_mix_hex($accentInk, $paper, 0.28), $paper, 3.0);

        return [
            '--brand-primary-ink' => $primaryInk,
            '--brand-accent-ink' => $accentInk,
            '--brand-accent-muted' => $accentMuted,
            '--brand-accent-on-dark' => $accentOnDark,
            '--brand-on-primary' => brand_on_color($primary),
            '--brand-on-primary-deep' => brand_on_color($deep),
            '--brand-on-accent' => brand_on_color($accent),
            // Keep form borders readable even when primary is a light tint.
            '--line' => 'color-mix(in srgb, ' . $primaryInk . ' 22%, #c5cdca)',
        ];
    }
}

if (!function_exists('brand_root_style_decls')) {
    /** Inline :root declarations for primary/accent + readable ink variants. */
    function brand_root_style_decls(?string $primary = null, ?string $accent = null): string
    {
        $primary = brand_normalize_hex($primary ?? '#0D6E66', '#0D6E66');
        $accent = brand_normalize_hex($accent ?? '#B84A1B', '#B84A1B');
        $lines = [
            '--brand-primary: ' . $primary,
            '--brand-accent: ' . $accent,
            '--brand-primary-deep: color-mix(in srgb, var(--brand-primary) 72%, black)',
        ];
        foreach (brand_derived_css_vars($primary, $accent) as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        return implode(";\n      ", $lines) . ';';
    }
}

if (!function_exists('socly_icon_url')) {
    /** Socly icon-only mark from assets. */
    function socly_icon_url(): string
    {
        $path = base_path('public/assets/img/socly-icon.png');
        $v = is_file($path) ? (string) filemtime($path) : (string) time();
        return asset('img/socly-icon.png') . '?v=' . rawurlencode($v);
    }
}

if (!function_exists('socly_mark_img')) {
    /** Render the full Socly logo image (replaces icon + “Socly” text). */
    function socly_mark_img(string $class = 'socly-mark', string $alt = 'SOCLY', string $tone = 'dark'): string
    {
        return '<img class="' . e($class) . '" src="' . e(socly_mark_url($tone)) . '" alt="' . e($alt) . '" decoding="async">';
    }
}

if (!function_exists('socly_icon_img')) {
    /** Render the Socly icon image (favicon / compact only). */
    function socly_icon_img(string $class = 'socly-icon', string $alt = 'SOCLY'): string
    {
        return '<img class="' . e($class) . '" src="' . e(socly_icon_url()) . '" alt="' . e($alt) . '" decoding="async">';
    }
}

if (!function_exists('row_action_icon_svg')) {
    /** Inline SVG for list-row icon actions (16×16 stroke). */
    function row_action_icon_svg(string $key): string
    {
        static $icons = [
            'view' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
            'collect' => '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/><path d="M8 14h2"/><path d="M14 14h4"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-7"/>',
            'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
            'external' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
            'check' => '<path d="M20 6 9 17l-5-5"/>',
            'renew' => '<path d="M3 12a9 9 0 0 1 15-6.7"/><path d="M21 3v6h-6"/><path d="M21 12a9 9 0 0 1-15 6.7"/><path d="M3 21v-6h6"/>',
            'user' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 19c1.8-3.2 4-4.5 7-4.5s5.2 1.3 7 4.5"/>',
            'delete' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M10 11v6M14 11v6"/>',
            'toggle' => '<rect x="1" y="5" width="22" height="14" rx="7"/><circle cx="16" cy="12" r="3"/>',
            // Same switch with the knob on the left: an inactive/paused row must look switched off.
            'toggle_off' => '<rect x="1" y="5" width="22" height="14" rx="7"/><circle cx="8" cy="12" r="3"/>',
            'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 19h16"/>',
            'sheet' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M3 14h18"/><path d="M9 9v11"/>',
            'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m5 18 5-5 3 3 2-2 4 4"/>',
            'copy' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        ];
        $path = $icons[$key] ?? $icons['view'];
        return '<svg class="row-action-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
    }
}

if (!function_exists('page_action_link')) {
    /**
     * Page-header text action: a ghost button that says what it does (“Esporta PDF”,
     * “Scarica il modello”, …). A bare glyph in the header is unreadable: the label is the control.
     *
     * @param array{
     *   label?:string,
     *   href?:string,
     *   target?:string,
     *   rel?:string,
     *   confirm?:string,
     *   attrs?:array<string,scalar|null|bool>
     * } $opts
     */
    function page_action_link(array $opts): string
    {
        $href = trim((string) ($opts['href'] ?? ''));
        $label = trim((string) ($opts['label'] ?? ''));
        if ($href === '' || $label === '') {
            return '';
        }
        $attributes = '';
        if (!empty($opts['target'])) {
            $attributes .= ' target="' . e((string) $opts['target']) . '"';
        }
        if (!empty($opts['rel'])) {
            $attributes .= ' rel="' . e((string) $opts['rel']) . '"';
        }
        if (!empty($opts['confirm'])) {
            $attributes .= ' data-confirm="' . e((string) $opts['confirm']) . '"';
        }
        foreach (($opts['attrs'] ?? []) as $name => $value) {
            $name = (string) $name;
            if ($name === '' || $value === null || $value === false) {
                continue;
            }
            if ($value === true) {
                $attributes .= ' ' . e($name);
                continue;
            }
            $attributes .= ' ' . e($name) . '="' . e((string) $value) . '"';
        }
        return '<a class="btn btn-ghost btn-sm" href="' . e($href) . '"' . $attributes . '>' . e($label) . '</a>';
    }
}

if (!function_exists('page_action_icon')) {
    /**
     * Page-header icon action: bare glyph (sized like the label, 80% opacity) with a tooltip,
     * like the member-list import/export controls.
     *
     * @param array{
     *   icon?:string,
     *   label?:string,
     *   href?:string,
     *   target?:string,
     *   rel?:string,
     *   confirm?:string,
     *   attrs?:array<string,scalar|null|bool>
     * } $opts
     */
    function page_action_icon(array $opts): string
    {
        $href = trim((string) ($opts['href'] ?? ''));
        if ($href === '') {
            return '';
        }
        $label = trim((string) ($opts['label'] ?? ''));
        $attributes = '';
        if (!empty($opts['target'])) {
            $attributes .= ' target="' . e((string) $opts['target']) . '"';
        }
        if (!empty($opts['rel'])) {
            $attributes .= ' rel="' . e((string) $opts['rel']) . '"';
        }
        if (!empty($opts['confirm'])) {
            $attributes .= ' data-confirm="' . e((string) $opts['confirm']) . '"';
        }
        foreach (($opts['attrs'] ?? []) as $name => $value) {
            $name = (string) $name;
            if ($name === '' || $value === null || $value === false) {
                continue;
            }
            if ($value === true) {
                $attributes .= ' ' . e($name);
                continue;
            }
            $attributes .= ' ' . e($name) . '="' . e((string) $value) . '"';
        }
        $tooltip = $label !== '' ? ' title="' . e($label) . '" aria-label="' . e($label) . '"' : '';
        return '<a class="btn-action-icon" href="' . e($href) . '"' . $attributes . $tooltip . '>'
            . row_action_icon_svg((string) ($opts['icon'] ?? 'download'))
            . '</a>';
    }
}

if (!function_exists('row_icon_action')) {
    /**
     * Single list-row icon action (link, button, form submit, or empty slot for alignment).
     *
     * @param array{
     *   icon?:string,
     *   label?:string,
     *   href?:string,
     *   type?:string,
     *   show?:bool,
     *   primary?:bool,
     *   danger?:bool,
     *   target?:string,
     *   rel?:string,
     *   form_action?:string,
     *   form_method?:string,
     *   hidden?:array<string,scalar|null>,
     *   attrs?:array<string,scalar|null|bool>
     * } $opts
     */
    function row_icon_action(array $opts): string
    {
        $show = !array_key_exists('show', $opts) || !empty($opts['show']);
        if (!$show) {
            return '<span class="row-action-slot" aria-hidden="true"></span>';
        }

        $icon = (string) ($opts['icon'] ?? 'view');
        $label = (string) ($opts['label'] ?? '');
        $href = isset($opts['href']) ? (string) $opts['href'] : '';
        $formAction = isset($opts['form_action']) ? (string) $opts['form_action'] : '';
        $classes = ['btn-icon', 'row-action'];
        if (!empty($opts['primary'])) {
            $classes[] = 'is-primary';
        }
        if (!empty($opts['danger'])) {
            $classes[] = 'is-danger';
        }
        $classAttr = implode(' ', $classes);
        $title = $label !== '' ? ' title="' . e($label) . '"' : '';
        $aria = $label !== '' ? ' aria-label="' . e($label) . '"' : '';
        $extra = '';
        foreach (($opts['attrs'] ?? []) as $name => $value) {
            $name = (string) $name;
            if ($name === '' || $value === null || $value === false) {
                continue;
            }
            if ($value === true) {
                $extra .= ' ' . e($name);
                continue;
            }
            $extra .= ' ' . e($name) . '="' . e((string) $value) . '"';
        }
        $svg = row_action_icon_svg($icon);

        if ($formAction !== '') {
            $method = strtolower((string) ($opts['form_method'] ?? 'post'));
            $formExtra = '';
            foreach (($opts['form_attrs'] ?? []) as $name => $value) {
                $name = (string) $name;
                if ($name === '' || $value === null || $value === false) {
                    continue;
                }
                if ($value === true) {
                    $formExtra .= ' ' . e($name);
                    continue;
                }
                $formExtra .= ' ' . e($name) . '="' . e((string) $value) . '"';
            }
            $html = '<form method="' . e($method) . '" action="' . e($formAction) . '" class="row-action-form"' . $formExtra . '>';
            if ($method === 'post' && function_exists('csrf_field')) {
                $html .= csrf_field();
            }
            foreach (($opts['hidden'] ?? []) as $name => $value) {
                if ($value === null) {
                    continue;
                }
                $html .= '<input type="hidden" name="' . e((string) $name) . '" value="' . e((string) $value) . '">';
            }
            $html .= '<button type="submit" class="' . e($classAttr) . '"' . $title . $aria . $extra . '>' . $svg . '</button>';
            $html .= '</form>';
            return $html;
        }

        if ($href !== '') {
            $target = isset($opts['target']) ? ' target="' . e((string) $opts['target']) . '"' : '';
            $rel = isset($opts['rel']) ? ' rel="' . e((string) $opts['rel']) . '"' : ($target !== '' ? ' rel="noopener"' : '');
            return '<a class="' . e($classAttr) . '" href="' . e($href) . '"' . $target . $rel . $title . $aria . $extra . '>' . $svg . '</a>';
        }

        $type = (string) ($opts['type'] ?? 'button');
        return '<button type="' . e($type) . '" class="' . e($classAttr) . '"' . $title . $aria . $extra . '>' . $svg . '</button>';
    }
}

if (!function_exists('document_summary_display')) {
    /**
     * Readable summary: hides the technical markers of the RUNTS import ("Marker: …", "Original
     * file: …") which remain in the saved value.
     */
    function document_summary_display(?string $summary): string
    {
        $summary = trim((string) $summary);
        if ($summary === '') {
            return '';
        }
        $lines = preg_split('/\r\n|\r|\n/', $summary) ?: [];
        $hasTechnical = false;
        $hasFile = false;
        $keep = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, 'Marcatore:')) {
                $hasTechnical = true;
                continue;
            }
            if (str_starts_with($line, 'File originale:')) {
                $hasTechnical = true;
                $hasFile = true;
                continue;
            }
            $keep[] = $line;
        }
        if (!$hasTechnical) {
            return $summary;
        }
        $text = rtrim(trim(implode(' ', $keep)), ". \t");
        // Vecchie importazioni: normalizza la dicitura prolissa.
        if (str_starts_with($text, 'Importato automaticamente dal portale RUNTS')) {
            $text = (string) __('documents.imported_from_runts');
        }
        if ($hasFile) {
            $text = $text !== ''
                ? $text . ' · ' . __('documents.original_file_attached')
                : (string) __('documents.original_file_attached');
        }
        return $text;
    }
}

if (!function_exists('row_actions')) {
    /**
     * Fixed-slot row action group so icons stay vertically aligned across list rows.
     *
     * @param list<array<string,mixed>> $items
     * @param array{class?:string} $opts
     */
    function row_actions(array $items, array $opts = []): string
    {
        $class = trim('row-actions ' . (string) ($opts['class'] ?? ''));
        $html = '<div class="' . e($class) . '" role="group">';
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $html .= row_icon_action($item);
        }
        $html .= '</div>';
        return $html;
    }
}


if (!function_exists('version_field')) {
    /**
     * Hidden input with row version: saving is rejected (with warning) if in the meantime another
     * operator has modified the same record.
     *
     * @param array<string,mixed>|null $row
     */
    function version_field(?array $row): string
    {
        return '<input type="hidden" name="row_version" value="' . (int) ($row['row_version'] ?? 0) . '">';
    }
}

if (!function_exists('record_trail')) {
    /**
     * “Created by … on …” / “Modified by … on …” of a record (audit log, row timestamps as fallback).
     * Cached per request: the same panel can be rendered more than once.
     *
     * @return array{created:array{name:string,at:string}|null,updated:array{name:string,at:string}|null}
     */
    function record_trail(string $entity, int $id): array
    {
        static $cache = [];
        $key = $entity . ':' . $id;
        if (!isset($cache[$key])) {
            try {
                $cache[$key] = app(\Socly\Services\VersionService::class)->trail($entity, $id);
            } catch (\Throwable) {
                $cache[$key] = ['created' => null, 'updated' => null];
            }
        }

        return $cache[$key];
    }
}

if (!function_exists('version_attrs')) {
    /**
     * Attributes on the <form> that enable freshness control and “is editing” presence.
     *
     * @param array<string,mixed>|null $row
     */
    function version_attrs(string $entity, ?array $row): string
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1) {
            return '';
        }
        return ' data-freshness-entity="' . e($entity) . '"'
            . ' data-freshness-id="' . $id . '"'
            . ' data-freshness-version="' . (int) ($row['row_version'] ?? 0) . '"'
            . ' data-freshness-url="' . e(url('/freshness')) . '"';
    }
}

if (!function_exists('treasury_account_label')) {
    /**
     * Readable name of a financial account (wallet) from its slug: a custom wallet carries its own
     * label, a built-in one uses the translation, anything else (legacy or imported slug) is
     * humanised — the raw slug (`carta_di_credito`) must never reach the UI.
     *
     * @param array<string,string> $labels optional slug → label map for the current screen
     */
    function treasury_account_label(string $key, array $labels = []): string
    {
        $key = \Socly\Services\TreasuryService::normalizeAccount($key);
        if ($key === '') {
            return '';
        }
        $label = trim((string) ($labels[$key] ?? ''));
        if ($label !== '') {
            return $label;
        }
        try {
            $label = trim((string) app(\Socly\Services\TreasuryService::class)->accountLabel($key));
            if ($label !== '') {
                return $label;
            }
        } catch (\Throwable) {
            // Fall through to the translated/humanised label below.
        }
        $translated = (string) __('treasury.account_' . $key);

        return $translated !== 'treasury.account_' . $key
            ? $translated
            : sentence_case(str_replace('_', ' ', $key));
    }
}

if (!function_exists('treasury_category_label')) {
    /**
     * Readable name of a first-note category from its key: built-in and custom categories keep their
     * own label, unknown imported slugs are humanised — the raw slug must never reach the UI.
     */
    function treasury_category_label(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        try {
            return trim((string) app(\Socly\Services\TreasuryService::class)->categoryLabel($key));
        } catch (\Throwable) {
            return sentence_case(str_replace('_', ' ', $key));
        }
    }
}

if (!function_exists('ledger_query_string')) {
    /**
     * Normalised query string of a ledger drill-down: empty values dropped, `approval=approved`
     * added when missing, so the list always matches the figures shown (they are computed on
     * approved movements only).
     *
     * @param array<string,string|int|list<string>> $filters
     */
    function ledger_query_string(array $filters = []): string
    {
        $params = [];
        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                $list = [];
                foreach ($value as $piece) {
                    $piece = trim((string) $piece);
                    if ($piece !== '') {
                        $list[] = $piece;
                    }
                }
                if ($list !== []) {
                    $params[(string) $key] = $list;
                }
                continue;
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $params[(string) $key] = $value;
        }
        if (!isset($params['approval'])) {
            $params['approval'] = 'approved';
        }

        return http_build_query($params);
    }
}

if (!function_exists('ledger_url')) {
    /**
     * First-note URL filtered on one dimension (cost centre, type, Model D line, year, …).
     *
     * The drill-down rows of budgets, reports and statistics open the ledger with exactly the
     * movements that compose that figure; the default `approval=approved` makes the list match the
     * numbers shown (they are always computed on approved movements only).
     *
     * @param array<string,string|int|list<string>> $filters
     */
    function ledger_url(array $filters = []): string
    {
        $query = ledger_query_string($filters);

        return url('/treasury' . ($query === '' ? '' : '?' . $query));
    }
}

if (!function_exists('movements_url')) {
    /**
     * Same drill-down as `ledger_url()`, but on the dialog endpoint: the bare list of those
     * movements opens inside the movements dialog (see `partials/movements_dialog`) instead of
     * leaving the page. Triggers keep `ledger_url()` as the no-JS fallback.
     *
     * @param array<string,string|int|list<string>> $filters
     */
    function movements_url(array $filters = []): string
    {
        $query = ledger_query_string($filters);

        return url('/treasury/movements' . ($query === '' ? '' : '?' . $query));
    }
}

if (!function_exists('compose_legal_address')) {
    /**
     * Legal-seat line: “Via Roma 12, 39100 Bolzano”.
     *
     * The province is appended only when it adds information: in a province capital the province
     * name equals the city (Bolzano/Bolzano, Trento/Trento, Roma/Roma), and printing it twice made
     * the prefilled minutes place read “39100 Bolzano Bolzano”.
     */
    function compose_legal_address(
        string $address,
        string $houseNumber,
        string $postalCode,
        string $city,
        string $province
    ): string {
        $clean = static fn (string $value): string => trim((string) preg_replace('/\s+/u', ' ', $value));
        $street = $clean($address . ' ' . $houseNumber);
        $locality = $clean($postalCode . ' ' . $city);
        $parts = array_values(array_filter(
            [$street, $locality],
            static fn (string $part): bool => $part !== ''
        ));
        $out = implode(', ', $parts);
        $province = $clean($province);
        $normalize = static fn (string $value): string => mb_strtolower($clean($value));
        $cityKey = $normalize($city);
        $provinceKey = $normalize($province);
        $provinceAddsInfo = $provinceKey !== ''
            && $provinceKey !== $cityKey
            && ($cityKey === '' || !str_contains($cityKey, $provinceKey));
        if ($provinceAddsInfo) {
            $out = $out !== '' ? $out . ' ' . $province : $province;
        }

        return $out;
    }
}

if (!function_exists('association_address_full')) {
    /**
     * Canonical legal-seat line from the individual settings, with a fallback to the legacy
     * `association.address_full` value. Reading through this helper also heals addresses stored by
     * older versions as “39100 Bolzano Bolzano” without rewriting the settings row.
     */
    function association_address_full(): string
    {
        try {
            /** @var \Socly\Services\SettingsService $settings */
            $settings = app(\Socly\Services\SettingsService::class);
            $address = trim((string) $settings->get('association.address', ''));
            $city = trim((string) $settings->get('association.city', ''));
            if ($address !== '' && $city !== '') {
                return compose_legal_address(
                    $address,
                    (string) $settings->get('association.house_number', ''),
                    (string) $settings->get('association.postal_code', ''),
                    $city,
                    (string) $settings->get('association.province', '')
                );
            }
            $full = trim((string) $settings->get('association.address_full', ''));
            if ($full !== '' && $city !== '') {
                $full = (string) preg_replace(
                    '/\b' . preg_quote($city, '/') . '\s+' . preg_quote($city, '/') . '\b/iu',
                    $city,
                    $full
                );
            }

            return $full;
        } catch (\Throwable) {
            return '';
        }
    }
}


if (!function_exists('statement_excerpt_gap')) {
    /**
     * Movements that have an archived bank statement but no “ritaglio”, used by the
     * “Genera ritagli mancanti” action in Configuration → Financial accounts.
     *
     * The bank-statement add-on is optional (the public tree does not ship it), hence the
     * `available` flag: without it the action must not be offered at all.
     *
     * @return array{available:bool,missing:int,statements:int}
     */
    function statement_excerpt_gap(): array
    {
        $empty = ['available' => false, 'missing' => 0, 'statements' => 0];
        if (!class_exists(\Socly\Addons\BankStatementImport\StatementImportService::class)) {
            return $empty;
        }
        try {
            $service = app(\Socly\Addons\BankStatementImport\StatementImportService::class);
            $summary = $service->missingExcerptsSummary();
        } catch (\Throwable) {
            return $empty;
        }
        if (!is_array($summary)) {
            return $empty;
        }

        return [
            'available' => !empty($summary['available']),
            'missing' => (int) ($summary['missing'] ?? 0),
            'statements' => (int) ($summary['statements'] ?? 0),
        ];
    }
}

if (!function_exists('nav_icon_svg')) {
    /**
     * Inline stroke icon for the sidebar navigation (24×24, currentColor).
     *
     * Used by the collapsible rail: when the menu is reduced to icons the label is only
     * visually hidden, so `title` on the link and the text node keep the accessible name.
     *
     * @param string $key component icon (`users`, `org`, `wallet`, `calendar`, `file`), or a
     *                    navigation key (`home`, `chart`, `stats`, `logout`, `chevron-left`, …)
     */
    function nav_icon_svg(string $key, string $class = 'nav-icon'): string
    {
        static $paths = [
            'home' => '<path d="M3 10.75 12 3l9 7.75"/><path d="M5.75 9.5V20a1 1 0 0 0 1 1h10.5a1 1 0 0 0 1-1V9.5"/><path d="M10 21v-6h4v6"/>',
            'users' => '<path d="M16 20v-1.5a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4V20"/><circle cx="9" cy="7" r="3.2"/><path d="M17 4.2a3.2 3.2 0 0 1 0 6.2"/><path d="M22 20v-1.5a4 4 0 0 0-3-3.87"/>',
            'org' => '<rect x="9" y="3" width="6" height="4.5" rx="1"/><rect x="3" y="16.5" width="6" height="4.5" rx="1"/><rect x="15" y="16.5" width="6" height="4.5" rx="1"/><path d="M12 7.5V12"/><path d="M6 16.5V14a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v2.5"/>',
            'wallet' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 14.5h2"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/>',
            'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
            'chart' => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
            'stats' => '<path d="M3 3v18h18"/><path d="m7 15 4-5 3 3 4-6"/>',
            'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>',
            'chevron-left' => '<path d="m14 6-6 6 6 6"/>',
            'chevron-right' => '<path d="m10 6 6 6-6 6"/>',
            // Add-on menu entries: each package declares its own key in `registerMenu()`.
            'plugin' => '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
            'cart' => '<circle cx="9.5" cy="20" r="1.4"/><circle cx="17.5" cy="20" r="1.4"/><path d="M2.5 3.5h2.2l2.6 10.8h11.4"/><path d="M6.4 6.8h14.4l-1.7 6.1H7.9"/>',
            'bank' => '<path d="M3 9.5 12 4l9 5.5"/><path d="M5.5 9.5v8.5"/><path d="M10 9.5v8.5"/><path d="M14 9.5v8.5"/><path d="M18.5 9.5v8.5"/><path d="M3 20.5h18"/>',
            'receipt' => '<path d="M6 3h12v18l-2.4-1.6L13.2 21 12 19.6 10.8 21 8.4 19.4 6 21z"/><path d="M9.2 8.4h5.6"/><path d="M9.2 12.2h3.8"/>',
            'ballot' => '<rect x="3" y="3.5" width="18" height="17" rx="2"/><path d="m8 11.8 2.7 2.7 5.3-5.6"/>',
            'chat' => '<path d="M20.5 11.5a8 8 0 0 1-8.5 8 9 9 0 0 1-3-.5L4 20.5l1.4-4A8 8 0 1 1 20.5 11.5Z"/><path d="M9 10.5h6"/><path d="M9 14h3.5"/>',
            'signature' => '<rect x="6" y="2.5" width="12" height="19" rx="2"/><path d="M9.4 14.8c1-2.6 2.1-2.6 2.8 0 .5 2 1.6 2 2.6-.8"/><path d="M12 19h.01"/>',
        ];
        $body = $paths[$key] ?? '<circle cx="12" cy="12" r="3"/>';

        return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            . ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"'
            . ' aria-hidden="true" focusable="false">' . $body . '</svg>';
    }
}

