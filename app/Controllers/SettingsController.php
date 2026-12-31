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

use Socly\Core\Database;
use Socly\Core\Http\Request;
use Socly\Core\Plugin\PluginManager;
use Socly\Core\Validator;
use Socly\Core\View;
use Socly\Components\ComponentRegistry;
use Socly\Services\AssociationPeopleService;
use Socly\Services\AuditService;
use Socly\Services\BrandingService;
use Socly\Services\ComponentService;
use Socly\Services\DocumentService;
use Socly\Services\DeadlineService;
use Socly\Services\EmailTemplateService;
use Socly\Services\InstallerService;
use Socly\Services\MailService;
use Socly\Services\MaintenanceService;
use Socly\Services\MemberService;
use Socly\Services\PlatformService;
use Socly\Services\SettingsService;
use Socly\Services\SetupService;
use Socly\Services\TreasuryService;
use Socly\Services\UserService;
use Socly\Services\WorkflowService;

final class SettingsController extends BaseController
{
    public function __construct(
        View $view,
        private readonly SettingsService $settings,
        private readonly MemberService $members,
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly AuditService $audit,
        private readonly PluginManager $plugins,
        private readonly AssociationPeopleService $people,
        private readonly BrandingService $branding,
        private readonly MailService $mail,
        private readonly SetupService $setup,
        private readonly ComponentService $components,
        private readonly DocumentService $documents,
        private readonly DeadlineService $deadlines,
        private readonly PlatformService $platform,
        private readonly UserService $users,
        private readonly EmailTemplateService $emailTemplates,
        private readonly WorkflowService $workflow,
        private readonly TreasuryService $treasury,
        private readonly MaintenanceService $maintenance
    ) {
        parent::__construct($view);
    }

    public function index(Request $request): void
    {
        $this->members->ensureMembershipPeriodRollover();
        $this->emailTemplates->ensureDefaults();
        $people = $this->people->all();
        if ($people === []) {
            $people = [[
                'role_key' => AssociationPeopleService::ROLE_PRESIDENT,
                'first_name' => '',
                'last_name' => '',
                'fiscal_code' => '',
                'city' => '',
                'postal_code' => '',
                'address' => '',
                'house_number' => '',
                'appointed_at' => '',
                'mandate_ends_at' => '',
            ]];
        }
        $this->render('settings/index', [
            'title' => __('settings.title'),
            'settings' => [
                'association.name' => $this->settings->get('association.name'),
                'association.name_de' => $this->settings->get('association.name_de'),
                'association.legal_name' => $this->settings->get('association.legal_name'),
                'association.fiscal_code' => $this->settings->get('association.fiscal_code'),
                'association.vat_number' => $this->settings->get('association.vat_number'),
                'association.city' => $this->settings->get('association.city'),
                'association.postal_code' => $this->settings->get('association.postal_code'),
                'association.province' => $this->settings->get('association.province'),
                'association.address' => $this->settings->get('association.address'),
                'association.house_number' => $this->settings->get('association.house_number'),
                'association.pec' => $this->settings->get('association.pec'),
                'association.email' => $this->settings->get('association.email'),
                'association.phone' => $this->settings->get('association.phone'),
                'association.runts' => $this->settings->get('association.runts'),
                'branding.primary' => $this->settings->get('branding.primary', '#0D6E66'),
                'branding.accent' => $this->settings->get('branding.accent', '#B84A1B'),
                'app.locale' => $this->settings->get('app.locale', 'it'),
                'gdpr.enabled' => $this->settings->get('gdpr.enabled', '0'),
                'gdpr.require_image_consent' => $this->settings->get('gdpr.require_image_consent', '0'),
                'gdpr.require_comms_consent' => $this->settings->get('gdpr.require_comms_consent', '0'),
                'legal.privacy' => $this->legalTexts('legal.privacy'),
                'legal.statute' => $this->legalTexts('legal.statute'),
                'legal.terms_accepted_at' => (string) $this->settings->get('legal.terms_accepted_at', ''),
                'membership.enrollment_validation' => $this->settings->get('membership.enrollment_validation', 'none'),
                'platform.news_opt_in' => $this->settings->get('platform.news_opt_in', '1'),
                'platform.usage_stats_opt_in' => $this->settings->get('platform.usage_stats_opt_in', '1'),
                'platform.contacts_opt_in' => $this->settings->get('platform.contacts_opt_in', '1'),
                'platform.showcase_consent' => $this->settings->get('platform.showcase_consent', '1'),
            ],
            'roles' => $this->people->roles(),
            'people' => $people,
            'types' => $this->members->types(),
            'periods' => $this->members->periods(),
            'fields' => $this->members->fieldDefinitions(false),
            'formSteps' => $this->members->formSteps(),
            'defaultFields' => InstallerService::defaultFields(),
            'mailConfig' => $this->mail->config(),
            'mailDiscovery' => $this->mail->discoveryCooldown(),
            'mailSuggestion' => $this->mail->discoveryPrefill(),
            'mailReady' => $this->mail->isReady(),
            'presidentFirstPlaceholder' => trim((string) (($this->people->getPresident() ?? [])['first_name'] ?? '')),
            'presidentLastPlaceholder' => trim((string) (($this->people->getPresident() ?? [])['last_name'] ?? '')),
            'showNameDe' => $this->setup->showGermanNameField(),
            'components' => ComponentRegistry::all(),
            'enabledComponents' => array_fill_keys($this->components->enabledKeys(), true),
            // Organigramma: whether the association has a control body (auditors/sindaci).
            // The setting lives only in Settings → Organigramma, not on the org chart page.
            'orgHasControlBody' => (string) $this->settings->get('org.has_control_body', '1') !== '0',
            'orgConvocationNoticeDays' => (int) $this->settings->get('org.convocation_notice_days', '5'),
            'componentConfigs' => [
                'treasury' => $this->components->config('treasury', ['auto_from_payments' => true]),
                'org_roles' => $this->components->config('org_roles', []),
                'deadlines' => $this->components->config('deadlines', ['warn_days' => 30]),
                'documents' => array_merge(
                    $this->components->config('documents', ['default_category' => 'minutes']),
                    ['category_options' => $this->documents->categoryOptions()]
                ),
            ],
            'plugin_catalog' => $this->pluginCatalogForSettings(),
            'treasuryAccounts' => $this->treasury->accountOptions(),
            'treasuryAccountUsage' => $this->treasury->accountUsage(),
            'treasuryAccountBalances' => $this->treasury->accountBalances(),
            // “Genera ritagli mancanti” lives with the financial accounts (see the add-on summary).
            'excerpt_repair' => statement_excerpt_gap(),
            'treasuryOpeningBalances' => $this->treasury->openingBalances(),
            // Periodic operations (“cron”): registry, last run and enable switch per job.
            'maintenanceJobs' => $this->maintenance->jobsForUi(),
            'maintenanceCron' => $this->maintenance->cronSnapshot(),
            'panelUsers' => $this->users->panelUsers(),
            'memberOptions' => $this->users->memberOptions(),
            'emailTemplates' => $this->emailTemplates->all(),
            'workflowRules' => $this->workflow->all(),
            'workflowEventGroups' => $this->workflow->eventGroups(),
            'workflowEvents' => $this->workflow->events(),
            'editingTemplate' => $this->resolveEditingTemplate($request),
            'editingWorkflow' => $this->resolveEditingWorkflow($request),
            'emailSampleJson' => json_encode($this->emailTemplates->sampleVarsByLang(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        ]);
    }

    /** @return list<array<string,mixed>> */
    private function pluginCatalogForSettings(): array
    {
        if (!can('plugins.manage')) {
            return [];
        }
        try {
            $admin = app(\Socly\Services\PluginAdminService::class);
            $catalog = $admin->catalog();
            foreach ($catalog as &$item) {
                $values = [];
                foreach (($item['settings'] ?? []) as $key => $def) {
                    $values[$key] = $this->settings->get((string) $key, '');
                }
                $item['values'] = $values;
            }
            unset($item);
            return $catalog;
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array{it:string,de:string,en:string} */
    private function legalTexts(string $key): array
    {
        $raw = $this->settings->get($key, '');
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            $decoded = ['it' => (string) $raw, 'de' => '', 'en' => ''];
        }
        return [
            'it' => (string) ($decoded['it'] ?? ''),
            'de' => (string) ($decoded['de'] ?? ''),
            'en' => (string) ($decoded['en'] ?? ''),
        ];
    }

    public function saveLegal(Request $request): void
    {
        $data = $request->all();
        $privacy = [
            'it' => trim((string) ($data['privacy_it'] ?? '')),
            'de' => trim((string) ($data['privacy_de'] ?? '')),
            'en' => trim((string) ($data['privacy_en'] ?? '')),
        ];
        $statute = [
            'it' => trim((string) ($data['statute_it'] ?? '')),
            'de' => trim((string) ($data['statute_de'] ?? '')),
            'en' => trim((string) ($data['statute_en'] ?? '')),
        ];
        $this->settings->set('legal.privacy', $privacy);
        $this->settings->set('legal.statute', $statute);
        $gdprOn = !empty($data['gdpr_enabled']);
        $requireImage = $gdprOn && !empty($data['require_image_consent']);
        $requireComms = $gdprOn && !empty($data['require_comms_consent']);
        $this->settings->set('gdpr.enabled', $gdprOn ? '1' : '0');
        $this->settings->set('gdpr.require_image_consent', $requireImage ? '1' : '0');
        $this->settings->set('gdpr.require_comms_consent', $requireComms ? '1' : '0');
        $this->members->syncOptionalGdprConsents($requireImage, $requireComms);
        $privacyText = localized($privacy);
        $statuteText = localized($statute);
        if (mb_strlen(trim($privacyText), 'UTF-8') >= 50) {
            $this->settings->set('setup.deferred.legal.privacy', '0');
        }
        if (mb_strlen(trim($statuteText), 'UTF-8') >= 50) {
            $this->settings->set('setup.deferred.legal.statute', '0');
        }
        \Socly\Support\EnvWriter::setUserValues([
            'GDPR_ENABLED' => $gdprOn ? '1' : '0',
        ]);
        $this->audit->log('settings.saved', 'settings', 'legal', null, [
            'privacy_len' => array_map('mb_strlen', $privacy),
            'statute_len' => array_map('mb_strlen', $statute),
            'gdpr' => $gdprOn,
            'gdpr_image' => $requireImage,
            'gdpr_comms' => $requireComms,
        ], $request->ip());
        $this->plugins->fire('settings.saved', [
            'legal.privacy',
            'legal.statute',
            'gdpr.enabled',
            'gdpr.require_image_consent',
            'gdpr.require_comms_consent',
        ]);
        $this->settingsFinish($request, 'legal');
    }

    public function saveGeneral(Request $request): void
    {
        $data = $request->all();
        // Only the association name is mandatory: whatever the user deferred in
        // the wizard (seat, contacts, tax ids…) must be allowed to stay empty and
        // must not block an unrelated edit (logo, colours, a single field).
        // Formats are still validated whenever a value is typed.
        if (!$this->validator->validate($data, [
            'association_name' => 'required|string|max:120',
            'association_name_de' => 'string|max:120',
            'association_legal_name' => 'string|max:6|in:' . implode(',', \Socly\Setup\AssociationLegalForms::codes()),
            'association_fiscal_code' => 'string|max:16',
            'association_city' => 'string|max:120',
            'association_postal_code' => 'string|max:12',
            'association_province' => 'string|max:64',
            'association_address' => 'string|max:255',
            'association_house_number' => 'string|max:20',
            'association_pec' => 'email|max:190',
            'association_email' => 'email|max:190',
            'association_runts' => 'string|max:6',
            'primary' => 'required|color',
            'accent' => 'required|color',
            'locale' => 'required|in:it,de,en',
        ])) {
            $this->settingsFail($request, $this->validator->firstErrors(), 'general');
        }
        $legal = strtoupper(trim((string) $data['association_legal_name']));
        $name = assoc_capitalize_name((string) $data['association_name']);
        $nameDeRaw = trim((string) ($data['association_name_de'] ?? ''));
        $nameDe = $nameDeRaw !== '' ? assoc_capitalize_name($nameDeRaw) : '';
        $fiscal = strtoupper(preg_replace('/\s+/', '', (string) $data['association_fiscal_code']) ?? '');
        $vat = strtoupper(preg_replace('/\s+/', '', (string) ($data['association_vat'] ?? '')) ?? '');
        if (str_starts_with($vat, 'IT')) {
            $vat = substr($vat, 2);
        }
        if ($fiscal !== '' && !$this->validator->isValidEntityFiscalCode($fiscal)) {
            $this->settingsFail($request, ['association_fiscal_code' => __('validation.fiscal_code')], 'general');
        }
        if ($vat !== '' && !$this->validator->isValidVatNumber($vat) && !($vat === $fiscal && $this->validator->isValidEntityFiscalCode($fiscal))) {
            $this->settingsFail($request, ['association_vat' => __('setup.validation_vat')], 'general');
        }
        $pec = strtolower(trim((string) ($data['association_pec'] ?? '')));
        if ($pec !== '' && !$this->validator->isValidPecAddress($pec)) {
            $this->settingsFail($request, ['association_pec' => __('setup.contacts_pec_invalid')], 'general');
        }
        $before = [
            'association.name' => $this->settings->get('association.name'),
            'association.name_de' => $this->settings->get('association.name_de'),
            'association.legal_name' => $this->settings->get('association.legal_name'),
            'branding.primary' => $this->settings->get('branding.primary'),
        ];
        $this->settings->set('association.name', $name);
        $this->settings->set('association.name_de', $nameDe);
        $this->settings->set('association.legal_name', $legal);
        $this->settings->set('association.fiscal_code', $fiscal);
        $this->settings->set('association.vat_number', $vat);
        $this->settings->set('association.city', $data['association_city']);
        $this->settings->set('association.postal_code', $data['association_postal_code']);
        $province = \Socly\Support\ItalianProvinces::expandName((string) ($data['association_province'] ?? ''));
        $foreign = trim((string) ($data['address_foreign'] ?? '')) === '1';
        // A seat deferred in the wizard is empty: skipping the check avoids both a
        // misleading mismatch error and a rewritten address_full.
        $seatComplete = trim((string) ($data['association_city'] ?? '')) !== ''
            && trim((string) ($data['association_postal_code'] ?? '')) !== ''
            && $province !== '';
        if (!$foreign && $seatComplete) {
            $geoCheck = app(\Socly\Services\GeoService::class)->validateItalianAddressTriplet(
                (string) $data['association_city'],
                (string) $data['association_postal_code'],
                $province
            );
            if (empty($geoCheck['ok'])) {
                $field = (string) ($geoCheck['field'] ?? 'association_province');
                $map = [
                    'province' => 'association_province',
                    'postal_code' => 'association_postal_code',
                    'city' => 'association_city',
                ];
                $errKey = $map[$field] ?? 'association_province';
                $msg = ($geoCheck['error'] ?? '') === 'cap_mismatch'
                    ? __('members.geo_cap_city_mismatch', [
                        'city' => (string) $data['association_city'],
                        'cap' => (string) $data['association_postal_code'],
                    ])
                    : __('members.geo_province_city_mismatch', [
                        'city' => (string) $data['association_city'],
                        'province' => $province,
                        'expected' => (string) ($geoCheck['expected_province'] ?? ''),
                    ]);
                $this->settingsFail($request, [$errKey => $msg], 'general');
            }
            if (!empty($geoCheck['expected_province'])) {
                $province = (string) $geoCheck['expected_province'];
            }
        }
        $this->settings->set('association.province', $province);
        $this->settings->set('association.address', $data['association_address']);
        $this->settings->set('association.house_number', $data['association_house_number']);
        if ($seatComplete) {
            $this->settings->set('association.address_full', compose_legal_address(
                (string) $data['association_address'],
                (string) $data['association_house_number'],
                (string) $data['association_postal_code'],
                (string) $data['association_city'],
                $province
            ));
        }
        $this->settings->set('association.pec', $data['association_pec']);
        $this->settings->set('association.email', $data['association_email']);
        $phone = normalize_phone_value($data['association_phone'] ?? '');
        if ($phone !== '' && !is_valid_phone_value($phone)) {
            $this->settingsFail($request, ['association_phone' => __('validation.phone')], 'general');
        }
        $this->settings->set('association.phone', $phone);
        $this->settings->set('association.runts', $data['association_runts']);
        [$primary, $accent] = $this->branding->ensureDistinctColors(
            (string) $data['primary'],
            (string) $data['accent']
        );
        $this->settings->set('branding.primary', $primary);
        $this->settings->set('branding.accent', $accent);
        $this->settings->set('app.locale', $data['locale']);
        if (in_array((string) $data['locale'], ['it', 'de', 'en'], true)) {
            $_SESSION['locale'] = (string) $data['locale'];
        }
        if (!empty($data['remove_logo'])) {
            $relative = $this->branding->logoRelativePath();
            if ($relative !== '') {
                $absolute = storage_path('uploads/' . $relative);
                if (is_file($absolute)) {
                    @unlink($absolute);
                }
                $this->settings->set('branding.logo', '');
                $this->settings->set('branding.logo_source', '');
            }
        } else {
            $logoFile = $request->file('logo');
            if ($logoFile !== null) {
                $stored = $this->branding->storeLogoUpload($logoFile, true);
                if (!$stored['ok']) {
                    $this->settingsFail($request, ['logo' => (string) ($stored['error'] ?? __('validation.photo'))], 'general');
                }
                // Manual choice: the website scraper must never replace it.
                $this->settings->set('branding.logo_source', 'user');
                $this->settings->set('branding.logo_configured', '1');
            }
        }
        \Socly\Support\EnvWriter::setUserValues([
            'ASSOCIATION_NAME' => $name,
            'ASSOCIATION_NAME_DE' => $nameDe,
            'ASSOCIATION_LEGAL_NAME' => $legal,
            'ASSOCIATION_FISCAL_CODE' => $fiscal,
            'ASSOCIATION_VAT' => $vat,
            'ASSOCIATION_CITY' => $data['association_city'],
            'ASSOCIATION_POSTAL_CODE' => $data['association_postal_code'],
            'ASSOCIATION_PROVINCE' => $province,
            'ASSOCIATION_ADDRESS' => $data['association_address'],
            'ASSOCIATION_HOUSE_NUMBER' => $data['association_house_number'],
            'ASSOCIATION_PEC' => $data['association_pec'],
            'ASSOCIATION_EMAIL' => $data['association_email'],
            'ASSOCIATION_PHONE' => $phone,
            'ASSOCIATION_RUNTS' => $data['association_runts'],
            'BRANDING_PRIMARY' => $data['primary'],
            'BRANDING_ACCENT' => $data['accent'],
            'APP_LOCALE' => $data['locale'],
        ]);
        $this->audit->log('settings.saved', 'settings', 'general', $before, $data, $request->ip());
        $this->plugins->fire('settings.saved', array_keys($data));
        try {
            // Association details changed: sync on the next heartbeat without blocking the save.
            $this->settings->set('platform.installation_needs_sync', '1');
            $this->platform->maybeSyncInstallation();
        } catch (\Throwable) {
        }
        $this->settingsFinish($request, 'general');
    }

    public function savePeople(Request $request): void
    {
        $data = $request->all();
        $allowed = $this->people->roleKeys();
        $rows = [];
        foreach ((array) ($data['people'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $role = trim((string) ($row['role_key'] ?? ''));
            $first = trim((string) ($row['first_name'] ?? ''));
            $last = trim((string) ($row['last_name'] ?? ''));
            $cf = strtoupper(preg_replace('/\s+/', '', (string) ($row['fiscal_code'] ?? '')) ?? '');
            if ($first === '' && $last === '' && $cf === '') {
                continue;
            }
            if ($role === '' || !in_array($role, $allowed, true)) {
                $this->flash('errors', ['people' => __('validation.in')]);
                redirect('/settings#people');
            }
            if ($first === '' || $last === '' || $cf === '') {
                $this->flash('errors', ['people' => __('validation.required')]);
                redirect('/settings#people');
            }
            $rows[] = [
                'role_key' => $role,
                'first_name' => $first,
                'last_name' => $last,
                'fiscal_code' => $cf,
                'city' => trim((string) ($row['city'] ?? '')),
                'postal_code' => trim((string) ($row['postal_code'] ?? '')),
                'address' => trim((string) ($row['address'] ?? '')),
                'house_number' => trim((string) ($row['house_number'] ?? '')),
                'appointed_at' => trim((string) ($row['appointed_at'] ?? '')),
                'mandate_ends_at' => trim((string) ($row['mandate_ends_at'] ?? '')),
            ];
        }

        $hasPresident = false;
        $hasBoard = false;
        foreach ($rows as $row) {
            if ($row['role_key'] === AssociationPeopleService::ROLE_PRESIDENT) {
                $hasPresident = true;
                foreach (['city', 'postal_code', 'address', 'house_number', 'appointed_at', 'mandate_ends_at'] as $req) {
                    if ($row[$req] === '') {
                        $this->flash('errors', ['president' => __('validation.required')]);
                        redirect('/settings#people');
                    }
                }
            }
            if (in_array($row['role_key'], [
                AssociationPeopleService::ROLE_BOARD,
                AssociationPeopleService::ROLE_VICE_PRESIDENT,
                AssociationPeopleService::ROLE_SECRETARY,
                AssociationPeopleService::ROLE_TREASURER,
            ], true)) {
                $hasBoard = true;
            }
        }
        if (!$hasPresident) {
            $this->flash('errors', ['president' => __('settings.people_need_president')]);
            redirect('/settings#people');
        }
        if (!$hasBoard) {
            $this->flash('errors', ['board' => __('setup.validation_people_min', ['min' => '1'])]);
            redirect('/settings#people');
        }

        try {
            $this->people->replaceAll($rows);
        } catch (\Throwable $e) {
            $this->flash('errors', ['people' => __('settings.people_unique_role')]);
            redirect('/settings#people');
        }

        $this->settings->set('association.board_configured', '1');
        $this->settings->set('association.auditors_configured', '1');
        // Mandate dates changed here must show up in the Scadenzario right away.
        $this->deadlines->syncSystemDeadlines();
        $this->flash('success', __('settings.saved'));
        redirect('/settings#people');
    }

    /** @deprecated */
    public function saveOfficers(Request $request): void
    {
        $this->savePeople($request);
    }

    public function saveType(Request $request): void
    {
        $result = $this->members->persistTypesConfig($request->all());
        if (empty($result['ok'])) {
            $this->settingsFail($request, $result['errors'] ?? ['types' => __('validation.required')], 'types');
        }
        $this->settings->set('membership.types_configured', '1');
        $this->audit->log('settings.saved', 'settings', 'types', null, null, $request->ip());
        $this->settingsFinish($request, 'types');
    }

    public function recalculateTypeBalances(Request $request): void
    {
        $result = $this->members->recalculateBalances($request->ip());
        $this->flash('success', __('settings.recalculate_balances_done', [
            'count' => (string) (int) ($result['updated'] ?? 0),
        ]));
        redirect('/settings#types');
    }

    public function savePeriod(Request $request): void
    {
        $result = $this->members->persistPeriodsConfig($request->all());
        if (empty($result['ok'])) {
            $this->settingsFail($request, $result['errors'] ?? ['periods' => __('validation.required')], 'periods');
        }
        $this->settings->set('membership.periods_configured', '1');
        $this->deadlines->syncSystemDeadlines();
        $this->audit->log('settings.saved', 'settings', 'periods', null, null, $request->ip());
        $this->settingsFinish($request, 'periods');
    }

    public function saveFields(Request $request): void
    {
        $result = $this->members->persistFieldsConfig($request->all(), true);
        if (empty($result['ok'])) {
            $this->flash('errors', $result['errors'] ?? ['fields' => __('validation.required')]);
            redirect('/settings#fields');
        }
        $this->settings->set('membership.fields_configured', '1');
        $this->flash('success', __('settings.saved'));
        redirect('/settings#fields');
    }

    public function autosaveFields(Request $request): void
    {
        $result = $this->members->persistFieldsConfig($request->all(), false);
        if (!empty($result['ok'])) {
            $this->settings->set('membership.fields_configured', '1');
        }
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(!empty($result['ok']) ? 200 : 422);
        echo json_encode([
            'ok' => !empty($result['ok']),
            'message' => !empty($result['ok']) ? __('setup.fields_autosaved') : __('setup.fields_autosave_failed'),
            'errors' => $result['errors'] ?? null,
        ], JSON_UNESCAPED_UNICODE);
    }

    public function saveEnrollment(Request $request): void
    {
        $method = (string) $request->input('enrollment_validation', 'none');
        $allowed = ['none', 'print_scan', 'tablet_sign', 'otp_email'];
        if (!in_array($method, $allowed, true)) {
            $this->settingsFail($request, ['enrollment_validation' => __('validation.in')], 'enrollment');
        }
        if ($method === 'otp_email' && !$this->mail->isReady()) {
            $this->settingsFail($request, ['enrollment_validation' => __('mail.required_for_otp')], 'enrollment');
        }
        if ($method === \Socly\Services\EnrollmentService::METHOD_TABLET
            && !addon_active(\Socly\Services\EnrollmentService::ADDON_TABLET)) {
            $this->settingsFail(
                $request,
                ['enrollment_validation' => __('settings.enrollment_tablet_addon_required')],
                'enrollment'
            );
        }
        $this->settings->set('membership.enrollment_validation', $method);
        $this->audit->log('settings.saved', 'settings', 'enrollment', null, ['method' => $method], $request->ip());
        $this->settingsFinish($request, 'enrollment');
    }

    /**
     * Organigramma: the association declares whether it has a control body (auditors /
     * sindaci). This is configuration, asked once and editable only here — not on the
     * org chart page, which must stay a pure view of the current officers.
     */
    public function saveOrg(Request $request): void
    {
        $hasControlBody = (string) $request->input('has_control_body', '0') === '1';
        $before = (string) $this->settings->get('org.has_control_body', '1');
        $this->settings->set('org.has_control_body', $hasControlBody ? '1' : '0');
        // Statutory notice: minimum days between the convocation and the sitting (0 = no check).
        $noticeDays = max(0, min(90, (int) $request->input('convocation_notice_days', 5)));
        $beforeNotice = (string) $this->settings->get('org.convocation_notice_days', '5');
        $this->settings->set('org.convocation_notice_days', (string) $noticeDays);
        $this->audit->log(
            'org.control_body_updated',
            'settings',
            'org.has_control_body',
            ['has_control_body' => $before, 'convocation_notice_days' => $beforeNotice],
            ['has_control_body' => $hasControlBody ? '1' : '0', 'convocation_notice_days' => (string) $noticeDays],
            $request->ip()
        );
        $this->plugins->fire('settings.saved', ['org.has_control_body', 'org.convocation_notice_days']);
        $this->settingsFinish($request, 'org');
    }

    public function savePlatform(Request $request): void
    {
        $data = $request->all();
        $isDemo = $this->platform->isTemporaryInstance();
        $news = !$isDemo && !empty($data['news_opt_in']);
        $stats = !$isDemo && !empty($data['usage_stats_opt_in']);
        $contacts = !$isDemo && !empty($data['contact_sync_opt_in']);
        if ($news || $stats || $contacts) {
            $confirmError = app(\Socly\Services\SetupService::class)->validatePresidentNameConfirmation($data);
            if ($confirmError !== null) {
                $this->settingsFail($request, $confirmError, 'platform');
            }
            $this->settings->set('platform.consents_confirmed_at', date('c'));
            $this->settings->set('platform.consents_confirmed_name', trim(
                (string) ($data['confirm_first_name'] ?? '') . ' ' . (string) ($data['confirm_last_name'] ?? '')
            ));
        }
        $this->settings->set('platform.news_opt_in', $news ? '1' : '0');
        $this->settings->set('platform.usage_stats_opt_in', $stats ? '1' : '0');
        if (!$isDemo) {
            $this->settings->set('platform.contacts_opt_in', $contacts ? '1' : '0');
        }
        $this->settings->set('platform.consents_configured', '1');
        try {
            if ($stats) {
                $this->platform->maybeSendTelemetry();
            }
            if (!$isDemo) {
                // Push the updated card immediately (or revoke it if consent was turned off).
                $this->platform->maybeSyncInstallation(true);
            }
        } catch (\Throwable) {
        }
        $this->audit->log('settings.saved', 'settings', 'platform', null, [
            'news' => $news,
            'stats' => $stats,
            'contacts' => $contacts,
        ], $request->ip());
        $this->settingsFinish($request, 'platform');
    }

    /**
     * Periodic operations: enable/disable one job of the scheduler.
     */
    public function toggleMaintenanceJob(Request $request, string $job): void
    {
        $enabled = (string) $request->input('enabled', '0') === '1';
        if (!$this->maintenance->setEnabled($job, $enabled, $request->ip())) {
            $this->flash('errors', ['maintenance' => __('errors.404')]);
        } else {
            $this->flash('success', __('maintenance.saved'));
        }
        redirect('/settings#maintenance');
    }

    /**
     * Periodic operations: run one job now, through the same registry the automatic check uses.
     */
    public function runMaintenanceJob(Request $request, string $job): void
    {
        $label = $this->maintenance->jobLabel($job);
        $name = $label !== '' ? $label : $job;
        $result = $this->maintenance->run($job, $request->ip(), auth_user()['id'] ?? null);
        if (!$result['ok']) {
            $this->flash('errors', ['maintenance' => __('maintenance.run_failed', ['job' => $name])]);
        } else {
            $this->flash('success', __('maintenance.run_done', [
                'job' => $name,
                'count' => (string) (int) $result['count'],
            ]));
        }
        redirect('/settings#maintenance');
    }

    /**
     * Periodic operations: install the system cron entry of this instance when it is missing
     * (same entry the installer adds and the scheduler self-checks once a day).
     */
    public function installMaintenanceCron(Request $request): void
    {
        $result = $this->maintenance->ensureCron(true, $request->ip());
        if (!$result['ok']) {
            $this->flash('errors', ['maintenance' => __('maintenance.cron_install_failed')]);
        } else {
            $this->flash('success', $result['changed']
                ? __('maintenance.cron_install_done')
                : __('maintenance.cron_install_present'));
        }
        redirect('/settings#maintenance');
    }

    public function saveMail(Request $request): void
    {
        $data = $request->all();
        $action = (string) ($data['action'] ?? 'save_test');

        if (!empty($data['outbound_disabled'])) {
            $this->mail->disableOutbound();
            unset($_SESSION['_flash']['smtp_needs_manual']);
            $this->flash('success', __('settings.saved'));
            $this->audit->log('settings.saved', 'settings', 'mail', null, ['outbound_disabled' => true], $request->ip());
            redirect('/settings#mail');
        }

        $result = $this->mail->saveSimple($data, $action === 'save_test');
        if (!$result['ok']) {
            if (!empty($result['needs_manual'])) {
                $_SESSION['_flash']['smtp_needs_manual'] = true;
            }
            $this->flash('errors', $result['errors'] ?? ['mail' => __('mail.test_failed')]);
            redirect('/settings#mail');
        }
        unset($_SESSION['_flash']['smtp_needs_manual']);
        if ($action === 'save_test') {
            $this->flash('success', __('mail.test_ok'));
        } else {
            $this->flash('success', __('settings.saved'));
            if (!$this->mail->isReady()) {
                $this->flash('errors', ['test' => __('mail.test_needed')]);
            }
        }
        $this->audit->log('settings.saved', 'settings', 'mail', null, [
            'host' => (string) ($data['host'] ?? ''),
            'tested' => $action === 'save_test',
        ], $request->ip());
        redirect('/settings#mail');
    }

    public function saveComponents(Request $request): void
    {
        $data = $request->all();
        $raw = $data['components'] ?? [];
        if (!is_array($raw)) {
            $raw = [];
        }
        $keys = [];
        foreach ($raw as $key) {
            $key = trim((string) $key);
            if ($key !== '') {
                $keys[] = $key;
            }
        }
        if ($keys === []) {
            $this->flash('errors', ['components' => __('setup.components_required')]);
            redirect('/settings#components');
        }
        $this->components->setEnabled($keys);
        $this->components->markConfigured();

        if ($this->components->isEnabled('treasury')) {
            // Merge: keep the rest of the treasury config (custom categories…).
            $existing = $this->components->config('treasury', []);
            $existing['auto_from_payments'] = !empty($data['treasury_auto_from_payments']);
            $this->components->saveConfig('treasury', $existing);
        }
        if ($this->components->isEnabled('deadlines')) {
            $existing = $this->components->config('deadlines', ['warn_days' => 30, 'default_category' => 'general']);
            $warnDays = max(1, min(90, (int) ($data['deadlines_warn_days'] ?? 30)));
            $existing['warn_days'] = $warnDays;
            $this->components->saveConfig('deadlines', $existing);
        }
        if ($this->components->isEnabled('documents')) {
            $existing = $this->components->config('documents', ['default_category' => 'minutes']);
            $category = trim((string) ($data['documents_default_category'] ?? 'minutes'));
            $existing['default_category'] = $category !== '' ? $category : 'minutes';
            $this->components->saveConfig('documents', $existing);
        }

        $this->audit->log('settings.saved', 'settings', 'components', null, ['enabled' => $keys], $request->ip());
        $this->flash('success', __('settings.saved'));
        redirect('/settings#components');
    }

    public function saveEmailTemplate(Request $request): void
    {
        $data = $request->all();
        $action = (string) ($data['action'] ?? 'save');
        if ($action === 'delete') {
            $id = (int) ($data['id'] ?? 0);
            $result = $this->emailTemplates->delete($id);
            if (!$result['ok']) {
                $this->flash('errors', ['template' => $result['error'] ?? __('email_templates.save_failed')]);
            } else {
                $this->flash('success', __('email_templates.deleted'));
            }
            redirect('/settings#email-templates');
        }
        if ($action === 'send_test') {
            $this->rememberOld($data);
            $to = trim((string) ($data['test_email'] ?? ''));
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $this->flash('errors', ['test_email' => __('email_templates.test_email_invalid')]);
                redirect('/settings?edit_template=' . (int) ($data['id'] ?? 0) . '#email-templates');
            }
            if (!$this->mail->isReady()) {
                $this->flash('errors', ['mail' => __('mail.not_configured')]);
                redirect('/settings#email-templates');
            }
            $lang = $this->emailTemplates->normalizeLang((string) ($data['test_lang'] ?? 'it'));
            $rendered = $this->emailTemplates->renderTemplate($data, $lang, $this->emailTemplates->sampleVars($lang));
            $subject = '[TEST] ' . ltrim($rendered['subject']);
            $html = ($rendered['body_format'] ?? 'text') === 'html';
            $body = $rendered['body'];
            $plain = $html ? strip_tags(preg_replace('/<\s*br\s*\/?>/i', "\n", $body) ?? $body) : $body;
            $sent = $this->mail->send($to, $subject, $plain, $html ? $body : null);
            if (!$sent['ok']) {
                $this->flash('errors', ['mail' => $sent['error'] ?? __('mail.send_failed')]);
            } else {
                $this->flash('success', __('email_templates.test_sent', ['email' => $to]));
            }
            redirect('/settings?edit_template=' . (int) ($data['id'] ?? 0) . '#email-templates');
        }
        $this->rememberOld($data);
        $result = $this->emailTemplates->save($data);
        if (!$result['ok']) {
            $this->flash('errors', $result['errors'] ?? ['template' => __('email_templates.save_failed')]);
            redirect('/settings?edit_template=' . (int) ($data['id'] ?? 0) . '#email-templates');
        }
        $this->clearOld();
        $this->audit->log('settings.saved', 'settings', 'email_template', null, [
            'id' => $result['id'] ?? null,
            'slug' => (string) ($data['slug'] ?? ''),
        ], $request->ip());
        $this->flash('success', __('email_templates.saved'));
        redirect('/settings?edit_template=' . (int) ($result['id'] ?? 0) . '#email-templates');
    }

    public function saveWorkflow(Request $request): void
    {
        $data = $request->all();
        $action = (string) ($data['action'] ?? 'save');
        if ($action === 'delete') {
            $id = (int) ($data['id'] ?? 0);
            $result = $this->workflow->delete($id);
            if (!$result['ok']) {
                $this->flash('errors', ['workflow' => $result['error'] ?? __('workflow.save_failed')]);
            } else {
                $this->flash('success', __('workflow.deleted'));
            }
            redirect('/settings#workflow');
        }
        if ($action === 'toggle') {
            $this->workflow->toggle((int) ($data['id'] ?? 0));
            $this->flash('success', __('workflow.toggled'));
            redirect('/settings#workflow');
        }
        $this->rememberOld($data);
        $result = $this->workflow->save($data);
        if (!$result['ok']) {
            $this->flash('errors', $result['errors'] ?? ['workflow' => __('workflow.save_failed')]);
            redirect('/settings?edit_workflow=' . (int) ($data['id'] ?? 0) . '#workflow');
        }
        $this->clearOld();
        $this->audit->log('settings.saved', 'settings', 'workflow', null, [
            'id' => $result['id'] ?? null,
            'event' => (string) ($data['event_key'] ?? ''),
        ], $request->ip());
        $this->flash('success', __('workflow.saved'));
        redirect('/settings?edit_workflow=' . (int) ($result['id'] ?? 0) . '#workflow');
    }

    private function resolveEditingTemplate(Request $request): ?array
    {
        $id = (int) $request->input('edit_template', 0);
        if ($id <= 0) {
            return null;
        }
        return $this->emailTemplates->find($id);
    }

    private function resolveEditingWorkflow(Request $request): ?array
    {
        $id = (int) $request->input('edit_workflow', 0);
        if ($id <= 0) {
            return null;
        }
        return $this->workflow->find($id);
    }

    public function resetUserData(Request $request): void
    {
        $user = auth_user();
        if (!is_platform_master()) {
            http_response_code(403);
            $this->flash('errors', ['reset' => __('settings.reset_forbidden')]);
            redirect('/settings');
        }

        $confirm1 = (string) $request->input('confirm_reset_1', '');
        $confirm2 = (string) $request->input('confirm_reset_2', '');
        if ($confirm1 !== '1' || $confirm2 !== '1') {
            $this->flash('errors', ['reset' => __('settings.reset_confirm_required')]);
            redirect('/settings#danger-zone');
        }

        try {
            $this->audit->log('settings.reset_user_data', 'settings', 'reset', null, [
                'by' => (string) ($user['email'] ?? ''),
                'includes_files' => true,
            ], $request->ip());
        } catch (\Throwable) {
        }

        $this->setup->resetAssociationConfiguration();
        $this->flash('success', __('settings.reset_done'));
        redirect('/setup?intro=1');
    }

    private function settingsWantsJson(Request $request): bool
    {
        return strtolower((string) $request->header('X-Requested-With')) === 'xmlhttprequest';
    }

    /**
     * Wallet management (add, rename, activate/deactivate, delete when unused).
     * Settings never touches the ledger: it only configures the wallets.
     */
    public function saveTreasuryAccount(Request $request): void
    {
        $data = $request->all();

        // Single saving of the entire “Financial Accounts” section: the form sends parallel lists
        // (account_id[] / account_label[] / account_active[]) instead of one form per line.
        $bulkIds = $data['account_id'] ?? null;
        if (is_array($bulkIds) && $bulkIds !== []) {
            $labels = is_array($data['account_label'] ?? null) ? array_values($data['account_label']) : [];
            $activeMap = is_array($data['account_active'] ?? null) ? $data['account_active'] : [];
            $openingMap = is_array($data['account_opening'] ?? null) ? $data['account_opening'] : [];
            $accountSlugs = [];
            foreach ($this->treasury->accountOptions() as $option) {
                $accountSlugs[(int) ($option['id'] ?? 0)] = (string) ($option['key'] ?? '');
            }
            $errors = [];
            foreach (array_values($bulkIds) as $index => $rawId) {
                $accountId = (int) $rawId;
                if ($accountId < 1) {
                    continue;
                }
                $label = (string) ($labels[$index] ?? '');
                $active = !empty($activeMap[$accountId]);
                $result = $this->treasury->updateAccount($accountId, $label, $active, $request->ip(), auth_user()['id'] ?? null);
                if (empty($result['ok'])) {
                    $errors = array_merge($errors, $result['errors'] ?? ['account' => __('validation.required')]);
                }
                // Opening balance: an empty field means 0 (no opening movement for that wallet).
                if (isset($accountSlugs[$accountId]) && array_key_exists($accountId, $openingMap)) {
                    $opening = $this->parseOpeningBalance($openingMap[$accountId]);
                    if ($opening === null) {
                        $errors['account_opening'] = __('setup.accounts_opening_invalid');
                        continue;
                    }
                    $openingResult = $this->treasury->setAccountOpeningBalance(
                        $accountSlugs[$accountId],
                        $opening,
                        $request->ip(),
                        auth_user()['id'] ?? null
                    );
                    if (empty($openingResult['ok'])) {
                        $errors = array_merge($errors, $openingResult['errors'] ?? ['account_opening' => __('setup.accounts_opening_invalid')]);
                    }
                }
            }
            if ($errors !== []) {
                $this->settingsFail($request, $errors, 'treasury-accounts');
            }
            $this->audit->log('settings.saved', 'settings', 'treasury_accounts', null, null, $request->ip());
            $this->settingsFinish($request, 'treasury-accounts');
        }

        $id = (int) ($data['id'] ?? 0);
        $label = (string) ($data['label'] ?? '');
        // The active flag is a plain checkbox: unchecked = deactivated.
        $active = !empty($data['is_active']);

        if ($id > 0) {
            $result = $this->treasury->updateAccount($id, $label, $active, $request->ip(), auth_user()['id'] ?? null);
            $slug = (string) ($result['slug'] ?? '');
            if ($slug === '') {
                foreach ($this->treasury->accountOptions() as $option) {
                    if ((int) ($option['id'] ?? 0) === $id) {
                        $slug = (string) ($option['key'] ?? '');
                        break;
                    }
                }
            }
        } else {
            $result = $this->treasury->createAccount($label, $active, $request->ip(), auth_user()['id'] ?? null);
            $slug = (string) ($result['slug'] ?? '');
        }
        if (empty($result['ok'])) {
            $this->settingsFail($request, $result['errors'] ?? ['account' => __('validation.required')], 'treasury-accounts');
        }
        // A new wallet can start with its own opening balance right away.
        if ($slug !== '' && array_key_exists('opening_balance', $data)) {
            $opening = $this->parseOpeningBalance($data['opening_balance']);
            if ($opening === null) {
                $this->settingsFail($request, ['opening_balance' => __('setup.accounts_opening_invalid')], 'treasury-accounts');
            }
            $openingResult = $this->treasury->setAccountOpeningBalance($slug, $opening, $request->ip(), auth_user()['id'] ?? null);
            if (empty($openingResult['ok'])) {
                $this->settingsFail(
                    $request,
                    $openingResult['errors'] ?? ['opening_balance' => __('setup.accounts_opening_invalid')],
                    'treasury-accounts'
                );
            }
        }
        $this->audit->log('settings.saved', 'settings', 'treasury_accounts', null, null, $request->ip());
        $this->settingsFinish($request, 'treasury-accounts');
    }

    /** Opening balance from the form: empty = 0, accepts “1.234,56” and “1234.56”. */
    private function parseOpeningBalance(mixed $raw): ?float
    {
        if ($raw !== null && !is_scalar($raw)) {
            return null;
        }
        $value = trim((string) ($raw ?? ''));
        if ($value === '') {
            return 0.0;
        }
        $value = str_replace([' ', '€'], '', $value);
        if (str_contains($value, ',')) {
            // Italian notation: “1.234,56” — the dot is a thousands separator.
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        }
        if (!is_numeric($value)) {
            return null;
        }
        $amount = (float) $value;

        return is_finite($amount) && $amount >= 0 ? round($amount, 2) : null;
    }

    public function deleteTreasuryAccount(Request $request): void
    {
        $id = (int) (((array) $request->all())['id'] ?? 0);
        $result = $this->treasury->deleteAccount($id, $request->ip(), auth_user()['id'] ?? null);
        if (empty($result['ok'])) {
            $this->settingsFail($request, $result['errors'] ?? ['account' => __('errors.404')], 'treasury-accounts');
        }
        $this->audit->log('settings.saved', 'settings', 'treasury_accounts', null, null, $request->ip());
        $this->settingsFinish($request, 'treasury-accounts');
    }

    private function settingsFinish(Request $request, string $anchor = ''): never
    {
        if ($this->settingsWantsJson($request)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'message' => __('settings.autosaved')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $this->flash('success', __('settings.saved'));
        redirect('/settings' . ($anchor !== '' ? '#' . $anchor : ''));
    }

    /** @param array<string,string> $errors */
    private function settingsFail(Request $request, array $errors, string $anchor = ''): never
    {
        if ($this->settingsWantsJson($request)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'message' => __('settings.autosave_failed'),
                'errors' => $errors,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $this->flash('errors', $errors);
        redirect('/settings' . ($anchor !== '' ? '#' . $anchor : ''));
    }
}
