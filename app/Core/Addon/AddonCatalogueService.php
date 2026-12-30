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

namespace Socly\Core\Addon;

use Socly\Services\SettingsService;
use Socly\Support\Signature;

/**
 * Signed public catalogue of the add-ons on sale, published by socly.it
 * (`GET /api/addons.php?action=catalogue`).
 *
 * The sidebar lists an entry for every add-on this installation does not own yet and the
 * entry opens the offer page. Labels, icons, images, texts and purchase links come **only**
 * from this payload: when the catalogue cannot be fetched or its Ed25519 signature does not
 * verify against the licence key the app trusts, no “to buy” entry is shown at all.
 */
final class AddonCatalogueService
{
    private const SET_CATALOGUE = 'addons.catalogue';
    private const SET_CATALOGUE_AT = 'addons.catalogue_fetched_at';
    private const SET_CATALOGUE_TRY = 'addons.catalogue_tried_at';
    /** Refresh window: one network round-trip per hour at most. */
    private const FRESH_SECONDS = 3600;
    /** After a failed round-trip (socly.it down, signature rejected) wait this long to retry. */
    private const RETRY_SECONDS = 900;
    /** Same throttle for the offer page, which revalidates on every visit (shorter: texts change). */
    private const OFFER_RETRY_SECONDS = 300;
    /** A verified copy older than this is not trusted anymore (hide the entries). */
    private const STALE_SECONDS = 604800;

    /** @var array<string,mixed>|null */
    private ?array $memo = null;
    private bool $resolved = false;

    public function __construct(private readonly SettingsService $settings)
    {
    }

    /**
     * Verified catalogue (`v`, `generated_at`, `addons` keyed by add-on id). A previously
     * verified copy stays usable for a week while socly.it is unreachable; after that the
     * entries are hidden instead of being served stale. The sidebar list revalidates at most
     * once an hour; the offer page calls refresh() instead (see below).
     *
     * @return array<string,mixed>|null
     */
    public function catalogue(): ?array
    {
        return $this->resolve(self::FRESH_SECONDS, self::RETRY_SECONDS);
    }

    /**
     * Revalidate against socly.it and return the catalogue, ignoring the hourly window: the
     * offer page must show the texts the site admin published now, not a copy from an hour
     * ago. A failing site is still throttled (OFFER_RETRY_SECONDS), so an offline
     * installation never waits for a timeout on every page view.
     *
     * @return array<string,mixed>|null
     */
    public function refresh(): ?array
    {
        $this->resolved = false;
        $this->memo = null;

        return $this->resolve(0, self::OFFER_RETRY_SECONDS);
    }

    /**
     * Verified catalogue with two windows: inside `$freshSeconds` the stored copy is returned
     * without touching the network; after a failed round-trip the next attempt waits
     * `$retrySeconds`. A successful round-trip (fresh `SET_CATALOGUE_AT`) is never throttled.
     *
     * @return array<string,mixed>|null
     */
    private function resolve(int $freshSeconds, int $retrySeconds): ?array
    {
        if ($this->resolved) {
            return $this->memo;
        }
        $this->resolved = true;
        $cached = $this->cachedCatalogue();
        $fetchedAt = (int) $this->settings->get(self::SET_CATALOGUE_AT, 0);
        $age = $cached !== null ? time() - $fetchedAt : PHP_INT_MAX;
        if ($cached !== null && $age < $freshSeconds) {
            return $this->memo = $cached;
        }
        // Same throttle as the add-on update check: only a failing site (last attempt left no
        // verified copy) waits `$retrySeconds` before being called again, so an unreachable
        // socly.it never adds its timeout to every page render.
        $triedAt = (int) $this->settings->get(self::SET_CATALOGUE_TRY, 0);
        $lastAttemptFailed = $triedAt > $fetchedAt;
        if (!$lastAttemptFailed || (time() - $triedAt) >= $retrySeconds) {
            $this->settings->set(self::SET_CATALOGUE_TRY, (string) time());
            $fresh = $this->fetchCatalogue();
            if ($fresh !== null) {
                return $this->memo = $fresh;
            }
        }

        return $this->memo = ($cached !== null && $age < self::STALE_SECONDS) ? $cached : null;
    }

    /**
     * Catalogue entry of one add-on (`name`, `menu`, `offer`), or null when the catalogue is
     * unavailable or the id is not published.
     *
     * @return array<string,mixed>|null
     */
    public function entry(string $addonId): ?array
    {
        $addons = $this->addons();
        $entry = $addons[$addonId] ?? null;

        return is_array($entry) ? $entry : null;
    }

    /**
     * Sidebar entries for the add-ons that must be bought: published in the catalogue but not
     * already owned by this installation (booted plugins and licensed add-ons pass their id in
     * `$ownedIds`). Entries without a usable menu label are skipped.
     *
     * @param list<string> $ownedIds
     * @return list<array{id:string,path:string,labels:array{it:string,de:string,en:string},icon:string,permission:string,group:string,sort:int}>
     */
    public function lockedEntries(array $ownedIds): array
    {
        $owned = [];
        foreach ($ownedIds as $id) {
            $owned[strtolower((string) $id)] = true;
        }
        $out = [];
        foreach ($this->addons() as $id => $entry) {
            $addonId = (string) $id;
            if ($addonId === '' || isset($owned[strtolower($addonId)]) || !is_array($entry)) {
                continue;
            }
            $menu = is_array($entry['menu'] ?? null) ? $entry['menu'] : [];
            $labels = $this->localizedLabels($menu['label'] ?? []);
            if ($labels === null) {
                continue;
            }
            $out[] = [
                'id' => $addonId,
                'path' => '/addons/offer/' . rawurlencode($addonId),
                'labels' => $labels,
                'icon' => trim((string) ($menu['icon'] ?? '')) ?: 'plugin',
                'permission' => trim((string) ($menu['permission'] ?? '')),
                'group' => trim((string) ($menu['group'] ?? '')),
                'sort' => (int) ($menu['sort'] ?? 0),
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['sort'], $a['id']] <=> [$b['sort'], $b['id']]);

        return $out;
    }

    /** @return array<string,mixed> add-on id => entry */
    private function addons(): array
    {
        $catalogue = $this->catalogue();
        $addons = $catalogue['addons'] ?? null;

        return is_array($addons) ? $addons : [];
    }

    /**
     * Locale map of a menu label; `it` is the source, so a catalogue with only that key still
     * labels every language.
     *
     * @return array{it:string,de:string,en:string}|null
     */
    private function localizedLabels(mixed $raw): ?array
    {
        $labels = ['it' => '', 'de' => '', 'en' => ''];
        if (is_string($raw)) {
            $labels['it'] = trim($raw);
        } elseif (is_array($raw)) {
            foreach (array_keys($labels) as $locale) {
                $labels[$locale] = trim((string) ($raw[$locale] ?? ''));
            }
            if ($labels['it'] === '') {
                foreach ($raw as $value) {
                    if (is_string($value) && trim($value) !== '') {
                        $labels['it'] = trim($value);
                        break;
                    }
                }
            }
        }
        if ($labels['it'] === '') {
            return null;
        }
        foreach (['de', 'en'] as $locale) {
            if ($labels[$locale] === '') {
                $labels[$locale] = $labels['it'];
            }
        }

        return $labels;
    }

    /** @return array<string,mixed>|null */
    private function cachedCatalogue(): ?array
    {
        $raw = trim((string) $this->settings->get(self::SET_CATALOGUE, ''));
        if ($raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !is_array($decoded['addons'] ?? null)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Download and verify the catalogue. Any failure (offline, HTTP error, tampered or
     * unsigned payload) returns null: the caller decides whether an old verified copy is
     * still good enough.
     *
     * @return array<string,mixed>|null
     */
    private function fetchCatalogue(): ?array
    {
        $url = $this->apiUrl();
        if ($url === '') {
            return null;
        }
        // Cache-buster: socly.it answers `Cache-Control: public, max-age=600`, a proxy in front
        // of it would hand back a ten-minute-old catalogue on every retry of `refresh()`.
        $target = $url . (str_contains($url, '?') ? '&' : '?') . 'action=catalogue&_=' . time();
        $body = $this->get($target);
        if ($body === null) {
            return null;
        }
        $decoded = json_decode($body, true);
        if (
            !is_array($decoded)
            || empty($decoded['ok'])
            || !is_string($decoded['catalogue'] ?? null)
            || !is_string($decoded['signature'] ?? null)
        ) {
            return null;
        }
        $raw = (string) $decoded['catalogue'];
        $publicKey = AddonKeys::publicKey('license');
        if ($publicKey === '' || !Signature::available()) {
            // A catalogue that cannot be verified leaves the sidebar without its "buy" entries:
            // write why in the log instead of hiding the failure (no key in the build, or no
            // Ed25519 support — ext/sodium and paragonie/sodium_compat both missing).
            app('logger')->warning('addons.catalogue_unverifiable', [
                'public_key' => $publicKey !== '',
                'ed25519' => Signature::available(),
            ]);
            return null;
        }
        if (!Signature::verify(AddonKeys::b64uDecode((string) $decoded['signature']), $raw, $publicKey)) {
            return null;
        }
        $catalogue = json_decode($raw, true);
        if (!is_array($catalogue) || !is_array($catalogue['addons'] ?? null)) {
            return null;
        }
        $this->settings->set(self::SET_CATALOGUE, $raw);
        $this->settings->set(self::SET_CATALOGUE_AT, (string) time());

        return $catalogue;
    }

    /** Plain GET with a short timeout (same transport rules as the licence calls). */
    private function get(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Cache-Control: no-cache'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_USERAGENT => 'SoclyAddons/1.0',
            ]);
            $result = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            curl_close($ch);
            if (!is_string($result) || $errno !== 0 || $status >= 400) {
                return null;
            }

            return $result;
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/json\r\nCache-Control: no-cache\r\n",
                'timeout' => 8,
            ],
        ]);
        $result = @file_get_contents($url, false, $context);
        if (!is_string($result)) {
            return null;
        }
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $matches) === 1 && (int) $matches[1] >= 400) {
                return null;
            }
        }

        return $result;
    }

    private function apiUrl(): string
    {
        $override = trim((string) ($_ENV['SOCLY_ADDONS_API_URL'] ?? ''));
        if ($override !== '') {
            return $override;
        }

        return function_exists('socly_site_api_url') ? socly_site_api_url('/api/addons.php') : '';
    }
}
