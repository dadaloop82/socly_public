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

namespace Socly\Controllers;

use Socly\Core\Addon\AddonCatalogueService;
use Socly\Core\Addon\AddonKeys;
use Socly\Core\Addon\AddonManager;
use Socly\Core\Addon\LicenseService;
use Socly\Core\Http\Request;
use Socly\Core\View;

/**
 * Paid add-ons: signed licences, offline activation codes, package install/update.
 */
final class AddonController extends BaseController
{
    public function __construct(
        View $view,
        private readonly AddonManager $addons,
        private readonly LicenseService $license,
        private readonly AddonCatalogueService $catalogue
    ) {
        parent::__construct($view);
    }

    public function index(Request $request): void
    {
        // Keep licensed packages installed and updated: activation alone never leaves
        // the add-on half-configured (at most one catalogue check per hour).
        $auto = $this->addons->autoInstall($request->ip());
        $installed = $this->addons->installed();
        $requested = [];
        $rawRequest = trim((string) $request->input('request', ''));
        foreach (explode(',', $rawRequest) as $candidate) {
            $candidate = trim($candidate);
            if (preg_match('/^[a-z0-9][a-z0-9_.-]{2,80}$/', $candidate) === 1) {
                $requested[$candidate] = $candidate;
            }
        }
        if ($requested === []) {
            foreach ($installed as $row) {
                $requested[(string) $row['id']] = (string) $row['id'];
            }
        }
        // An online licence carries the signed catalogue: autoInstall() above already
        // refreshed it, so the catalogue rows can be built without another network call.
        $entitlement = $this->license->entitlement();

        $this->render('addons/index', [
            'title' => __('addons.title'),
            'installed' => $installed,
            'auto' => $auto,
            'entitlement' => $entitlement,
            'entitlement_payload' => $entitlement?->payload() ?? [],
            'licenses' => $this->license->licenses(),
            'license_key_present' => $this->license->licenseKey() !== '',
            'revoked' => $this->license->isRevoked(),
            'instance_code' => $this->license->instanceCode(),
            'host' => $this->license->host(),
            'core_version' => app_version(),
            'request_code' => $this->license->requestCode(array_values($requested)),
            'request_ids' => array_values($requested),
            'license_kid' => AddonKeys::kid('license'),
            'package_kid' => AddonKeys::kid('package'),
            'keys_ready' => AddonKeys::publicKey('license') !== '' && AddonKeys::publicKey('package') !== '',
            'incoming_dir' => 'storage/addons/incoming',
            'available' => $this->addons->availableAddons(),
            'updates' => $this->addons->updatesSummary(),
        ]);
    }

    /**
     * Offer page of an add-on that is not owned yet. Title, image, texts, price and purchase
     * links come only from the signed catalogue published by socly.it, and the catalogue is
     * revalidated on every visit: what the site admin published is what the visitor reads.
     * Without a verified catalogue the page does not invent anything: it simply points to
     * socly.it for details and purchase.
     */
    public function offer(Request $request, string $id): void
    {
        if (in_array($id, $this->license->licensedAddonIds(), true)) {
            // Licensed: nothing to buy here, the add-on lives in Settings → Add-ons.
            redirect('/settings/addons');
        }
        $this->catalogue->refresh();
        $entry = $this->catalogue->entry($id);
        if ($entry === null) {
            // No verified catalogue (offline, refused signature) or add-on not published yet:
            // the visitor gets a plain page pointing at socly.it instead of a 404.
            $this->render('addons/offer_unavailable', [
                'title' => __('addon_offer.unavailable_title'),
                'site_url' => socly_site_url() . '/#addons',
            ]);

            return;
        }
        $menu = is_array($entry['menu'] ?? null) ? $entry['menu'] : [];
        $permission = trim((string) ($menu['permission'] ?? ''));
        if ($permission !== '' && !can($permission)) {
            $this->render('errors/403');

            return;
        }
        $locale = app('translator')->getLocale();
        $offer = is_array($entry['offer'] ?? null) ? $entry['offer'] : [];
        $buttons = [];
        foreach (is_array($offer['buttons'] ?? null) ? $offer['buttons'] : [] as $button) {
            if (!is_array($button)) {
                continue;
            }
            $url = trim((string) ($button['url'] ?? ''));
            if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
                continue;
            }
            $buttons[] = [
                'url' => $url,
                'label' => localized($button['label'] ?? '', $locale),
            ];
        }
        $image = trim((string) ($offer['image'] ?? ''));
        $this->render('addons/offer', [
            'title' => localized($menu['label'] ?? '', $locale) ?: (string) ($entry['name'] ?? $id),
            'addon_id' => $id,
            'addon_name' => (string) ($entry['name'] ?? $id),
            'version' => (string) ($entry['version'] ?? ''),
            'min_core' => (string) ($entry['min_core'] ?? ''),
            'offer' => [
                'image' => preg_match('#^https?://#i', $image) === 1 ? $image : '',
                'price' => trim((string) ($offer['price'] ?? '')),
                'title' => localized($offer['title'] ?? '', $locale),
                'premise' => localized($offer['premise'] ?? '', $locale),
                'body' => localized($offer['body'] ?? '', $locale),
                'footer' => localized($offer['footer'] ?? '', $locale),
            ],
            'buttons' => $buttons,
            'site_url' => socly_site_url() . '/#addons',
        ]);
    }

    public function activate(Request $request): void
    {
        $key = trim((string) $request->input('license_key', ''));
        $result = $this->license->activateOnline($key, $request->ip());
        if (empty($result['ok'])) {
            $this->flash('errors', ['addons' => (string) ($result['error'] ?? __('addons.error_online'))]);
            redirect('/settings/addons');
        }
        // Paid = ready: download and enable the licensed packages straight away.
        $auto = $this->addons->autoInstall($request->ip(), true);
        $message = __('addons.activated', ['addons' => implode(', ', $result['addons'] ?? [])]);
        if (!empty($auto['installed'])) {
            $message .= ' · ' . __('addons.auto_installed', ['list' => $this->describeInstalled($auto['installed'])]);
        } elseif (!empty($auto['pending'])) {
            $message .= ' · ' . $this->describePending($auto['pending']);
        }
        $this->flash('success', $message);
        if (!empty($auto['errors'])) {
            $this->flash('errors', ['addons' => implode(' · ', array_map('strval', $auto['errors']))]);
        }
        redirect('/settings/addons');
    }

    /** Manual “Installa ora”: force the catalogue check and the package installs. */
    public function autoInstallAction(Request $request): void
    {
        $result = $this->addons->autoInstall($request->ip(), true, true);
        [$level, $message] = $this->autoInstallOutcome($result);
        $this->answerAddonTool($request, $level, $message);
    }

    public function import(Request $request): void
    {
        $code = trim((string) $request->input('code', ''));
        $result = $this->license->import($code, $request->ip());
        if (empty($result['ok'])) {
            $this->flash('errors', ['addons' => (string) ($result['error'] ?? __('addons.error_code_invalid'))]);
        } else {
            $this->flash('success', __('addons.imported', ['addons' => implode(', ', $result['addons'] ?? [])]));
        }
        redirect('/settings/addons');
    }

    /** Remove one stored licence: only the add-ons it covers stop booting. */
    public function removeLicense(Request $request, string $licenseId): void
    {
        $result = $this->license->removeLicense($licenseId, $request->ip());
        $this->flashResult($result, __('addons.license_removed', ['id' => $licenseId]));
        redirect('/settings/addons');
    }

    public function install(Request $request): void
    {
        $file = $request->file('package');
        if (!is_array($file)) {
            $this->flash('errors', ['addons' => __('addons.error_no_file')]);
            redirect('/settings/addons');
        }
        $this->flashInstall($this->addons->installUpload($file, $request->ip()));
        redirect('/settings/addons');
    }

    /** Install a package already present in storage/addons/incoming (no upload). */
    public function installIncoming(Request $request): void
    {
        $result = $this->addons->installFromIncoming((string) $request->input('file', ''), $request->ip());
        $this->flashInstall($result);
        redirect('/settings/addons');
    }

    /** Install/update a licensed add-on from the signed catalogue. */
    public function installLicensed(Request $request): void
    {
        $result = $this->addons->installFromLicence(
            (string) $request->input('addon_id', ''),
            (string) $request->input('version', ''),
            $request->ip()
        );
        $this->flashInstall($result);
        redirect('/settings/addons');
    }

    public function check(Request $request): void
    {
        $result = $this->addons->checkUpdates($request->ip());
        [$level, $message] = $this->checkOutcome($result);
        $this->answerAddonTool($request, $level, $message);
    }

    /**
     * AJAX call from the Add-ons page: answer JSON with the freshly rendered panels, so
     * the page updates in place instead of reloading with the message at the top. Without
     * JavaScript the same form posts normally and falls back to a flash + redirect.
     */
    private function answerAddonTool(Request $request, string $level, string $message): void
    {
        if ($this->wantsJson($request)) {
            $this->jsonResponse([
                'ok' => $level !== 'error',
                'level' => $level,
                'message' => $message,
                'updates' => $this->addons->updatesSummary(),
                'html' => $this->dynamicPanelsHtml(),
            ]);

            return;
        }
        if ($level === 'error') {
            $this->flash('errors', ['addons' => $message]);
        } else {
            $this->flash('success', $message);
        }
        redirect('/settings/addons');
    }

    private function wantsJson(Request $request): bool
    {
        $requested = strtolower(trim((string) $request->header('X-Requested-With', '')));
        $accept = strtolower((string) $request->header('Accept', ''));

        return $requested === 'xmlhttprequest' || str_contains($accept, 'application/json');
    }

    /** @param array<string,mixed> $result @return array{0:string,1:string} */
    private function checkOutcome(array $result): array
    {
        if (empty($result['ok'])) {
            return ['error', (string) ($result['error'] ?? __('addons.error_online'))];
        }
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        if ($errors !== []) {
            return ['error', implode(' · ', array_map('strval', $errors))];
        }
        $updated = is_array($result['updated'] ?? null) ? $result['updated'] : [];
        if ($updated === []) {
            return ['ok', (string) __('addons.updates_none')];
        }
        $parts = [];
        foreach ($updated as $row) {
            $parts[] = (string) ($row['id'] ?? '') . ' ' . (string) ($row['from'] ?? '') . ' → ' . (string) ($row['to'] ?? '');
        }

        return ['ok', (string) __('addons.updated', ['list' => implode(', ', $parts)])];
    }

    /** @param array<string,mixed> $result @return array{0:string,1:string} */
    private function autoInstallOutcome(array $result): array
    {
        $parts = [];
        $level = 'ok';
        if (!empty($result['installed'])) {
            $parts[] = (string) __('addons.auto_installed', ['list' => $this->describeInstalled($result['installed'])]);
        }
        if (!empty($result['pending'])) {
            $parts[] = $this->describePending($result['pending']);
        }
        if (!empty($result['errors'])) {
            $level = 'error';
            $parts[] = implode(' · ', array_map('strval', $result['errors']));
        }
        if ($parts === []) {
            $parts[] = (string) (($result['reason'] ?? '') === 'offline'
                ? __('addons.error_offline_only')
                : __('addons.auto_none'));
        }

        return [$level, implode(' ', $parts)];
    }

    private function dynamicPanelsHtml(): string
    {
        return (string) view_partial('addons/dynamic', [
            'available' => $this->addons->availableAddons(),
            'updates' => $this->addons->updatesSummary(),
            'installed' => $this->addons->installed(),
            'core_version' => app_version(),
            'license_key_present' => $this->license->licenseKey() !== '',
            'licensedAddons' => $this->license->licensedAddonIds(),
        ]);
    }

    public function enable(Request $request, string $id): void
    {
        $result = $this->addons->enable($id, $request->ip());
        $this->flashResult($result, __('addons.enabled', ['addon' => $id]));
        redirect('/settings/addons');
    }

    public function disable(Request $request, string $id): void
    {
        $result = $this->addons->disable($id, $request->ip());
        $this->flashResult($result, __('addons.disabled', ['addon' => $id]));
        redirect('/settings/addons');
    }

    public function remove(Request $request, string $id): void
    {
        $result = $this->addons->remove($id, $request->ip());
        $this->flashResult($result, __('addons.removed', ['addon' => $id]));
        redirect('/settings/addons');
    }

    /** @param list<array{id:string,from:string,to:string}> $rows */
    private function describeInstalled(array $rows): string
    {
        $parts = [];
        foreach ($rows as $row) {
            $parts[] = $row['id'] . ' ' . $row['to'];
        }

        return implode(', ', $parts);
    }

    /** @param list<array{id:string,min_core:string}> $rows */
    private function describePending(array $rows): string
    {
        $parts = [];
        foreach ($rows as $row) {
            $parts[] = $row['id'] . ' (core ≥ ' . $row['min_core'] . ')';
        }

        return __('addons.auto_pending', ['list' => implode(', ', $parts)]);
    }

    /** @param array{ok:bool,error?:string,id?:string,version?:string,replaced?:bool} $result */
    private function flashInstall(array $result): void
    {
        if (empty($result['ok'])) {
            $this->flash('errors', ['addons' => (string) ($result['error'] ?? __('addons.error_package_invalid'))]);
            return;
        }
        $this->flash('success', __('addons.installed', [
            'addon' => (string) ($result['id'] ?? ''),
            'version' => (string) ($result['version'] ?? ''),
        ]));
    }

    /** @param array{ok:bool,error?:string} $result */
    private function flashResult(array $result, string $success): void
    {
        if (empty($result['ok'])) {
            $this->flash('errors', ['addons' => (string) ($result['error'] ?? __('addons.error_generic'))]);
            return;
        }
        $this->flash('success', $success);
    }
}
