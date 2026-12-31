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

use Socly\Core\Database;
use Socly\Core\Plugin\PluginManager;
use Socly\Core\Validator;
use Socly\Support\MemberFieldTypes;
use Socly\Support\PlausibleDate;

final class MemberService
{
    public const STEP_TESSERA = 'tessera';
    public const STEP_ACKNOWLEDGEMENTS = 'acknowledgements';
    public const STEP_PAYMENT = 'payment';

    /**
     * Identity data required by an official registry (Members Register). They are flagged even when
     * the field is optional in the member form, so the list warning matches the registry export.
     *
     * @var list<string>
     */
    private const REGISTRY_IDENTITY_KEYS = ['fiscal_code', 'birth_date'];

    /** @return list<string> */
    public static function systemFormStepKeys(): array
    {
        return [self::STEP_TESSERA, self::STEP_ACKNOWLEDGEMENTS, self::STEP_PAYMENT];
    }

    /** @return list<string> */
    public static function memberStatuses(): array
    {
        return ['pending', 'active', 'suspended', 'expired', 'cancelled'];
    }

    /**
     * GDPR / privacy consent indicators for list and profile views.
     * Only consents whose field definition is still enabled produce a badge: a disabled feature
     * (e.g. the photo/video release switched off in Settings) must not keep showing a “missing”
     * badge just because old values are still stored for that member.
     *
     * @param array<string,mixed> $member
     * @param list<array<string,mixed>>|null $defs Enabled field definitions (optional preload)
     * @return list<array{key:string,ok:bool,label:string}>
     */
    public function gdprBadges(array $member, ?array $defs = null): array
    {
        if (!$this->isGdprEnabled()) {
            return [];
        }
        $fields = is_array($member['fields'] ?? null) ? $member['fields'] : [];
        $enabled = [];
        foreach ($defs ?? $this->fieldDefinitions(true) as $def) {
            $key = (string) ($def['key'] ?? '');
            if ($key !== '') {
                $enabled[$key] = $def;
            }
        }
        $badges = [];
        $isChecked = static function (mixed $raw): bool {
            return $raw === true || $raw === 1 || $raw === '1' || $raw === 'on' || $raw === 'yes';
        };

        if (isset($enabled['privacy_ack'])) {
            $privacyOk = $isChecked($fields['privacy_ack'] ?? null);
            $badges[] = [
                'key' => 'privacy',
                'ok' => $privacyOk,
                'label' => $privacyOk ? __('members.gdpr_privacy_ok') : __('members.gdpr_privacy_missing'),
            ];
        }

        $imageKey = null;
        foreach (['image_consent', 'photo_consent', 'image_ack', 'photo_ack', 'images_consent'] as $candidate) {
            if (isset($enabled[$candidate])) {
                $imageKey = $candidate;
                break;
            }
        }
        if ($imageKey === null) {
            foreach ($enabled as $key => $def) {
                if ($key === 'photo' || $key === 'privacy_ack') {
                    continue;
                }
                if ((string) ($def['field_type'] ?? '') === 'checkbox' && preg_match('/image|photo|immagin/i', $key)) {
                    $imageKey = $key;
                    break;
                }
            }
        }
        if ($imageKey !== null) {
            $imageOk = $isChecked($fields[$imageKey] ?? null);
            $badges[] = [
                'key' => 'images',
                'ok' => $imageOk,
                'label' => $imageOk ? __('members.gdpr_images_ok') : __('members.gdpr_images_missing'),
            ];
        }

        $commsKey = null;
        foreach (['newsletter_consent', 'comms_consent', 'marketing_consent', 'newsletter_ack'] as $candidate) {
            if (isset($enabled[$candidate])) {
                $commsKey = $candidate;
                break;
            }
        }
        if ($commsKey === null) {
            foreach ($enabled as $key => $def) {
                $key = (string) ($def['key'] ?? '');
                if ($key !== '' && (string) ($def['field_type'] ?? '') === 'checkbox'
                    && preg_match('/newsletter|comms|marketing|comunicaz/i', $key)
                ) {
                    $commsKey = $key;
                    break;
                }
            }
        }
        if ($commsKey !== null) {
            $commsOk = $isChecked($fields[$commsKey] ?? null);
            $badges[] = [
                'key' => 'comms',
                'ok' => $commsOk,
                'label' => $commsOk ? __('members.gdpr_comms_ok') : __('members.gdpr_comms_missing'),
            ];
        }

        return $badges;
    }

    /**
     * Enable/disable enrollment checkboxes for photo liberatoria and newsletter consents.
     */
    public function syncOptionalGdprConsents(bool $requireImage, bool $requireComms): void
    {
        $defs = [
            'image_consent' => [
                'enabled' => $requireImage,
                'sort_order' => 220,
                'label' => [
                    'it' => 'Liberatoria per la pubblicazione di foto e video',
                    'de' => 'Einwilligung zur Veröffentlichung von Fotos und Videos',
                    'en' => 'Consent to publish photos and videos',
                ],
            ],
            'newsletter_consent' => [
                'enabled' => $requireComms,
                'sort_order' => 230,
                'label' => [
                    'it' => 'Consenso a newsletter e comunicazioni su eventi (email/WhatsApp)',
                    'de' => 'Einwilligung zu Newsletter und Veranstaltungsinfos (E-Mail/WhatsApp)',
                    'en' => 'Consent to newsletter and event communications (email/WhatsApp)',
                ],
            ],
        ];

        foreach ($defs as $key => $meta) {
            $enabled = !empty($meta['enabled']);
            $exists = $this->db->fetch(
                'SELECT id FROM member_field_definitions WHERE `key` = :k',
                ['k' => $key]
            );
            if ($exists) {
                // Enabled = show the consent checkbox; leave unchecked allowed (true optional consent).
                $this->db->update('member_field_definitions', [
                    'is_enabled' => $enabled ? 1 : 0,
                    'is_required' => 0,
                    'validation_rule' => '',
                    'field_type' => 'checkbox',
                    'form_step' => self::STEP_ACKNOWLEDGEMENTS,
                ], 'id = :id', ['id' => (int) $exists['id']]);
                continue;
            }
            if (!$enabled) {
                continue;
            }
            $this->db->insert('member_field_definitions', [
                'key' => $key,
                'field_type' => 'checkbox',
                'label_json' => json_encode($meta['label'], JSON_UNESCAPED_UNICODE),
                'is_required' => 0,
                'validation_rule' => '',
                'is_enabled' => 1,
                'sort_order' => (int) $meta['sort_order'],
                'form_step' => self::STEP_ACKNOWLEDGEMENTS,
            ]);
        }
    }

    /** @param array<string,mixed>|null $member */
    public function memberNeedsGuardian(?array $member, ?array $type = null, ?array $fields = null): bool
    {
        if ($type !== null) {
            $typeLabel = strtolower(localized($type['name_json'] ?? ''));
        } else {
            $typeLabel = strtolower(localized($member['type_name_json'] ?? ''));
        }
        if (str_contains($typeLabel, 'junior') || str_contains($typeLabel, 'minoren')) {
            return true;
        }
        $fields ??= is_array($member['fields'] ?? null) ? $member['fields'] : [];
        $dob = trim((string) ($fields['birth_date'] ?? ''));
        if ($dob === '') {
            return false;
        }
        try {
            $birth = new \DateTimeImmutable($dob);
            return $birth->diff(new \DateTimeImmutable('today'))->y < 18;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<array<string,mixed>> */
    public function guardianPickerOptions(?int $excludeMemberId = null): array
    {
        $sql = "SELECT m.id, m.member_number, m.status FROM members m WHERE m.status IN ('active','pending')";
        $params = [];
        if ($excludeMemberId !== null && $excludeMemberId > 0) {
            $sql .= ' AND m.id <> :id';
            $params['id'] = $excludeMemberId;
        }
        $sql .= ' ORDER BY m.member_number ASC LIMIT 500';
        $rows = $this->db->fetchAll($sql, $params);
        foreach ($rows as &$row) {
            $row['fields'] = $this->fieldValues((int) $row['id']);
            $row['display_name'] = $this->memberDisplayName($row);
        }
        unset($row);
        return $rows;
    }

    /** @param array<string,mixed> $member */
    private function memberDisplayName(array $member): string
    {
        $fields = is_array($member['fields'] ?? null)
            ? $member['fields']
            : $this->fieldValues((int) ($member['id'] ?? 0));
        $name = trim((string) ($fields['first_name'] ?? '') . ' ' . (string) ($fields['last_name'] ?? ''));
        $number = (string) ($member['member_number'] ?? '');
        return $name !== '' ? trim($name . ($number !== '' ? ' #' . $number : '')) : ($number !== '' ? '#' . $number : '—');
    }

    /** @param array<string,mixed> $member */
    private function attachGuardian(array &$member): void
    {
        $guardianId = (int) ($member['guardian_member_id'] ?? 0);
        if ($guardianId <= 0) {
            $member['guardian'] = null;
            return;
        }
        $guardian = $this->db->fetch(
            'SELECT id, member_number, status FROM members WHERE id = :id',
            ['id' => $guardianId]
        );
        if (!$guardian) {
            $member['guardian'] = null;
            return;
        }
        $guardian['fields'] = $this->fieldValues($guardianId);
        $guardian['display_name'] = $this->memberDisplayName($guardian);
        $member['guardian'] = $guardian;
    }

    /**
     * @param array<string,mixed> $data
     * @return array{id:?int,errors?:array<string,string>}
     */
    private function resolveGuardianMemberId(array $data, ?int $memberId): array
    {
        $raw = trim((string) ($data['guardian_member_id'] ?? ''));
        if ($raw !== '') {
            $guardianId = (int) $raw;
            if ($guardianId > 0 && ($memberId === null || $guardianId !== $memberId)) {
                $exists = $this->db->fetch('SELECT id FROM members WHERE id = :id', ['id' => $guardianId]);
                if ($exists) {
                    return ['id' => $guardianId];
                }
            }
        }

        $quick = is_array($data['guardian_quick'] ?? null) ? $data['guardian_quick'] : [];
        $first = trim((string) ($quick['first_name'] ?? ''));
        $last = trim((string) ($quick['last_name'] ?? ''));
        if ($first === '' && $last === '') {
            return ['id' => null];
        }
        if ($first === '' || $last === '') {
            return ['id' => null, 'errors' => ['guardian_member_id' => __('members.guardian_quick_incomplete')]];
        }

        $created = $this->createQuickGuardian($quick);
        if (!$created['ok']) {
            return ['id' => null, 'errors' => $created['errors'] ?? ['guardian_member_id' => __('members.guardian_quick_incomplete')]];
        }

        return ['id' => (int) $created['id']];
    }

    /**
     * Minimal parent/guardian member created from the card step "on the fly" fields.
     *
     * @param array<string,mixed> $quick
     * @return array{ok:bool,id?:int,errors?:array<string,string>}
     */
    private function createQuickGuardian(array $quick): array
    {
        $first = trim((string) ($quick['first_name'] ?? ''));
        $last = trim((string) ($quick['last_name'] ?? ''));
        if ($first === '' || $last === '') {
            return ['ok' => false, 'errors' => ['guardian_member_id' => __('members.guardian_quick_incomplete')]];
        }

        $type = $this->db->fetch('SELECT id, price FROM member_types ORDER BY sort_order ASC, id ASC LIMIT 1');
        $period = $this->currentPeriod() ?? $this->db->fetch('SELECT id FROM membership_periods ORDER BY starts_on DESC, id DESC LIMIT 1');
        if (!$type || !$period) {
            return ['ok' => false, 'errors' => ['guardian_member_id' => __('members.guardian_quick_no_type')]];
        }

        $price = (float) ($type['price'] ?? 0);
        $id = $this->db->insert('members', [
            'member_number' => $this->nextMemberNumber(),
            'member_type_id' => (int) $type['id'],
            'guardian_member_id' => null,
            'membership_period_id' => (int) $period['id'],
            'status' => 'active',
            'admitted_at' => date('Y-m-d'),
            'notes' => __('members.guardian_quick_notes'),
            'balance_due' => $price,
        ]);

        $fieldData = [
            'first_name' => $first,
            'last_name' => $last,
        ];
        $phone = trim((string) ($quick['phone'] ?? ''));
        $email = trim((string) ($quick['email'] ?? ''));
        if ($phone !== '') {
            $fieldData['phone'] = $phone;
        }
        if ($email !== '') {
            $fieldData['email'] = $email;
        }
        $this->saveFieldValues($id, $fieldData);

        return ['ok' => true, 'id' => $id];
    }

    private function syncAdmittedAt(int $memberId, string $beforeStatus, string $afterStatus, ?string $existingAdmitted): void
    {
        if ($afterStatus !== 'active') {
            return;
        }
        if ($existingAdmitted !== null && trim((string) $existingAdmitted) !== '') {
            return;
        }
        $this->db->update('members', [
            'admitted_at' => date('Y-m-d'),
        ], 'id = :id', ['id' => $memberId]);
    }

    public function __construct(
        private readonly Database $db,
        private readonly AuditService $audit,
        private readonly Validator $validator,
        private readonly PluginManager $plugins,
        private readonly TreasuryService $treasury,
        private readonly VersionService $versions,
        private readonly FileRepositoryService $files
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function fieldDefinitions(bool $enabledOnly = true): array
    {
        $this->ensureDefaultFormSteps();
        $this->repairEmptyCustomFormSteps();
        $this->normalizeProfileFieldPlacement();
        $sql = 'SELECT * FROM member_field_definitions';
        if ($enabledOnly) {
            $sql .= ' WHERE is_enabled = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return $this->db->fetchAll($sql);
    }

    /**
     * Configurable field wizard steps (titles are multilingual JSON).
     *
     * @return list<array{id?:int,key:string,title_json:string|array,sort_order:int}>
     */
    public function formSteps(): array
    {
        $this->ensureDefaultFormSteps();
        return $this->db->fetchAll(
            'SELECT * FROM member_form_steps ORDER BY sort_order ASC, id ASC'
        );
    }

    public function ensureDefaultFormSteps(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        try {
            $exists = $this->db->fetch('SELECT id FROM member_form_steps LIMIT 1');
        } catch (\Throwable) {
            return;
        }
        if ($exists) {
            $done = true;
            return;
        }
        $this->db->insert('member_form_steps', [
            'key' => 'profile',
            'title_json' => json_encode([
                'it' => 'Anagrafica',
                'de' => 'Stammdaten',
                'en' => 'Profile',
            ], JSON_UNESCAPED_UNICODE),
            'sort_order' => 10,
        ]);
        try {
            $this->db->query(
                "UPDATE member_field_definitions
                 SET form_step = CASE
                    WHEN field_type = 'checkbox' OR `key` IN ('privacy_ack','statute_ack') THEN 'acknowledgements'
                    ELSE 'profile'
                 END
                 WHERE form_step = '' OR form_step IS NULL OR form_step = 'profile'"
            );
        } catch (\Throwable) {
            // Column may not exist yet during early boot.
        }
        $done = true;
    }

    /**
     * Replace all field-form steps. Keys must be unique and non-empty.
     *
     * @param list<array{key:string,title_json:array<string,string>|string,sort_order?:int}> $steps
     */
    public function replaceFormSteps(array $steps): void
    {
        $normalized = [];
        $sort = 10;
        foreach ($steps as $step) {
            $key = trim((string) ($step['key'] ?? ''));
            if ($key === '' || isset($normalized[$key])) {
                continue;
            }
            if (in_array($key, self::systemFormStepKeys(), true)) {
                continue;
            }
            $titles = $step['title_json'] ?? [];
            if (is_string($titles)) {
                $decoded = json_decode($titles, true);
                $titles = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($titles)) {
                $titles = [];
            }
            $it = trim((string) ($titles['it'] ?? $titles['en'] ?? $titles['de'] ?? $key));
            if ($it === '') {
                $it = $key;
            }
            $normalized[$key] = [
                'key' => $key,
                'title_json' => json_encode([
                    'it' => $it,
                    'de' => trim((string) ($titles['de'] ?? $it)) ?: $it,
                    'en' => trim((string) ($titles['en'] ?? $it)) ?: $it,
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => (int) ($step['sort_order'] ?? $sort),
            ];
            $sort += 10;
        }
        if ($normalized === []) {
            $normalized['profile'] = [
                'key' => 'profile',
                'title_json' => json_encode([
                    'it' => 'Anagrafica',
                    'de' => 'Stammdaten',
                    'en' => 'Profile',
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 10,
            ];
        }

        $this->db->query('DELETE FROM member_form_steps');
        foreach ($normalized as $row) {
            $this->db->insert('member_form_steps', $row);
        }
    }

    /**
     * Persist form steps + field order/step assignment from setup/settings POST.
     *
     * @param array<string, mixed> $input
     * @return list<string> Valid form step keys after save
     */
    public function saveFormStepsFromInput(array $input): array
    {
        $keys = $input['form_steps'] ?? [];
        if (!is_array($keys)) {
            $keys = [];
        }
        $titleIt = is_array($input['form_step_title_it'] ?? null) ? $input['form_step_title_it'] : [];
        $titleDe = is_array($input['form_step_title_de'] ?? null) ? $input['form_step_title_de'] : [];
        $titleEn = is_array($input['form_step_title_en'] ?? null) ? $input['form_step_title_en'] : [];
        $system = array_fill_keys(self::systemFormStepKeys(), true);

        $steps = [];
        $sort = 10;
        foreach ($keys as $rawKey) {
            $key = trim((string) $rawKey);
            if ($key === '' || isset($system[$key])) {
                continue;
            }
            $key = preg_replace('/[^a-z0-9_\-]/i', '', $key) ?? '';
            $key = strtolower($key);
            if ($key === '' || isset($system[$key]) || isset($steps[$key])) {
                continue;
            }
            $steps[$key] = [
                'key' => $key,
                'title_json' => [
                    'it' => trim((string) ($titleIt[$rawKey] ?? $titleIt[$key] ?? '')),
                    'de' => trim((string) ($titleDe[$rawKey] ?? $titleDe[$key] ?? '')),
                    'en' => trim((string) ($titleEn[$rawKey] ?? $titleEn[$key] ?? '')),
                ],
                'sort_order' => $sort,
            ];
            $sort += 10;
        }
        $this->replaceFormSteps(array_values($steps));
        // replaceFormSteps() always keeps at least "profile" when input is empty —
        // the return list must include that custom key, otherwise resolveFieldFormStep
        // falls through to the first system step (card) and empties step 1.
        $customKeys = array_keys($steps);
        if ($customKeys === []) {
            $customKeys = ['profile'];
        }
        return array_values(array_unique([...$customKeys, ...self::systemFormStepKeys()]));
    }

    /**
     * Resolve target form_step for a field from POST map.
     *
     * @param array<string, string> $fieldSteps
     * @param list<string> $validSteps
     */
    public function resolveFieldFormStep(string $key, string $fieldType, array $fieldSteps, array $validSteps, ?string $fallback = null): string
    {
        if (in_array($key, ['privacy_ack', 'statute_ack'], true)) {
            return self::STEP_ACKNOWLEDGEMENTS;
        }
        $system = array_fill_keys(self::systemFormStepKeys(), true);
        $firstCustom = 'profile';
        foreach ($validSteps as $candidate) {
            $candidate = (string) $candidate;
            if ($candidate !== '' && !isset($system[$candidate])) {
                $firstCustom = $candidate;
                break;
            }
        }
        $requested = trim((string) ($fieldSteps[$key] ?? ''));
        if ($requested !== '' && in_array($requested, $validSteps, true)) {
            return $requested;
        }
        if ($fallback !== null && $fallback !== '' && in_array($fallback, $validSteps, true) && !isset($system[$fallback])) {
            return $fallback;
        }
        return $firstCustom;
    }

    /**
     * If every custom wizard step has zero fields, move non-legal fields off system
     * steps (usually a bad autosave that parked everything on card).
     */
    public function repairEmptyCustomFormSteps(): void
    {
        try {
            $steps = $this->db->fetchAll('SELECT `key` FROM member_form_steps ORDER BY sort_order ASC, id ASC');
        } catch (\Throwable) {
            return;
        }
        $system = array_fill_keys(self::systemFormStepKeys(), true);
        $customKeys = [];
        foreach ($steps as $step) {
            $key = (string) ($step['key'] ?? '');
            if ($key !== '' && !isset($system[$key])) {
                $customKeys[] = $key;
            }
        }
        if ($customKeys === []) {
            $customKeys = ['profile'];
            try {
                $this->ensureDefaultFormSteps();
            } catch (\Throwable) {
                return;
            }
        }
        $placeholders = implode(',', array_fill(0, count($customKeys), '?'));
        try {
            $onCustom = $this->db->fetch(
                "SELECT COUNT(*) c FROM member_field_definitions
                 WHERE is_enabled = 1 AND form_step IN ($placeholders)",
                $customKeys
            );
        } catch (\Throwable) {
            return;
        }
        if ((int) ($onCustom['c'] ?? 0) > 0) {
            return;
        }
        $target = $customKeys[0];
        $systemKeys = self::systemFormStepKeys();
        $sysPlaceholders = implode(',', array_fill(0, count($systemKeys), '?'));
        try {
            $this->db->query(
                "UPDATE member_field_definitions
                 SET form_step = ?
                 WHERE form_step IN ($sysPlaceholders)
                   AND `key` NOT IN ('privacy_ack', 'statute_ack')",
                [$target, ...$systemKeys]
            );
        } catch (\Throwable) {
            // ignore
        }
    }

    /** Keep core personal data fields on a custom wizard step, not card/payment system steps. */
    public function normalizeProfileFieldPlacement(): void
    {
        $profileKeys = [
            'photo', 'first_name', 'last_name', 'gender', 'preferred_language',
            'birth_place', 'birth_date', 'fiscal_code',
            'city', 'address', 'house_number', 'postal_code',
            'email', 'phone',
        ];
        try {
            $steps = $this->db->fetchAll('SELECT `key` FROM member_form_steps ORDER BY sort_order ASC, id ASC');
        } catch (\Throwable) {
            return;
        }
        $system = array_fill_keys(self::systemFormStepKeys(), true);
        $target = 'profile';
        foreach ($steps as $step) {
            $key = (string) ($step['key'] ?? '');
            if ($key !== '' && !isset($system[$key])) {
                $target = $key;
                break;
            }
        }
        $sysKeys = self::systemFormStepKeys();
        $sysPlaceholders = implode(',', array_fill(0, count($sysKeys), '?'));
        $keyPlaceholders = implode(',', array_fill(0, count($profileKeys), '?'));
        try {
            $this->db->query(
                "UPDATE member_field_definitions
                 SET form_step = ?
                 WHERE is_enabled = 1
                   AND form_step IN ($sysPlaceholders)
                   AND `key` IN ($keyPlaceholders)",
                [$target, ...$sysKeys, ...$profileKeys]
            );
        } catch (\Throwable) {
            // ignore
        }
    }

    /**
     * Keep core profile fields in standard Italian registry order in lists/exports.
     */
    public function normalizeProfileFieldSortOrder(): void
    {
        $orderMap = MemberFieldTypes::profileFormSortOrderMap();
        foreach ($orderMap as $key => $sort) {
            try {
                $this->db->query(
                    'UPDATE member_field_definitions SET sort_order = :sort WHERE `key` = :key',
                    ['sort' => $sort, 'key' => $key]
                );
            } catch (\Throwable) {
                // ignore
            }
        }
    }

    public function totalCount(): int
    {
        try {
            return (int) ($this->db->fetch('SELECT COUNT(*) AS c FROM members')['c'] ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    public function isSystemLockedFieldKey(string $key): bool
    {
        return in_array($key, ['privacy_ack', 'statute_ack'], true);
    }

    /**
     * @param list<array<string,mixed>> $formSteps
     * @return list<array{key:string,title_json:string|array,sort_order:int,is_system:bool}>
     */
    public function editorFormSteps(array $formSteps = []): array
    {
        $custom = [];
        foreach ($formSteps as $step) {
            $key = (string) ($step['key'] ?? '');
            if ($key === '' || in_array($key, self::systemFormStepKeys(), true)) {
                continue;
            }
            $custom[] = [
                'key' => $key,
                'title_json' => $step['title_json'] ?? [],
                'sort_order' => (int) ($step['sort_order'] ?? 10),
                'is_system' => false,
            ];
        }
        if ($custom === []) {
            $custom[] = [
                'key' => 'profile',
                'title_json' => [
                    'it' => 'Anagrafica',
                    'de' => 'Stammdaten',
                    'en' => 'Profile',
                ],
                'sort_order' => 10,
                'is_system' => false,
            ];
        }

        return [
            ...$custom,
            [
                'key' => self::STEP_TESSERA,
                'title_json' => [
                    'it' => __('members.wizard_step2_title'),
                    'de' => __('members.wizard_step2_title'),
                    'en' => __('members.wizard_step2_title'),
                ],
                'sort_order' => 900,
                'is_system' => true,
            ],
            [
                'key' => self::STEP_ACKNOWLEDGEMENTS,
                'title_json' => [
                    'it' => __('members.wizard_step3_title'),
                    'de' => __('members.wizard_step3_title'),
                    'en' => __('members.wizard_step3_title'),
                ],
                'sort_order' => 910,
                'is_system' => true,
            ],
            [
                'key' => self::STEP_PAYMENT,
                'title_json' => [
                    'it' => __('members.wizard_step4_title'),
                    'de' => __('members.wizard_step4_title'),
                    'en' => __('members.wizard_step4_title'),
                ],
                'sort_order' => 920,
                'is_system' => true,
            ],
        ];
    }

    /**
     * @return array<string, list<array{key:string,label:string}>>
     */
    public function systemStepPlaceholders(): array
    {
        return [
            self::STEP_TESSERA => [
                ['key' => '_sys_member_number', 'label' => __('members.member_number')],
                ['key' => '_sys_status', 'label' => __('members.status')],
                ['key' => '_sys_type', 'label' => __('members.type')],
                ['key' => '_sys_period', 'label' => __('members.period')],
                ['key' => '_sys_payment', 'label' => __('members.payment')],
                ['key' => '_sys_payment_method', 'label' => __('members.payment_method')],
                ['key' => '_sys_notes', 'label' => __('members.notes')],
            ],
            self::STEP_PAYMENT => [],
            self::STEP_ACKNOWLEDGEMENTS => [],
        ];
    }

    /**
     * Persist fields layout (steps, order, enable/required/type) from setup/settings POST.
     *
     * @param array<string, mixed> $input
     * @return array{ok:bool,errors?:array<string,string>}
     */
    public function persistFieldsConfig(array $input, bool $createNew = true): array
    {
        $enabled = $input['fields'] ?? [];
        $required = $input['required'] ?? [];
        $types = $input['field_types'] ?? [];
        $fieldSteps = $input['field_step'] ?? [];
        if (!is_array($enabled)) {
            $enabled = [];
        }
        if (!is_array($required)) {
            $required = [];
        }
        if (!is_array($types)) {
            $types = [];
        }
        if (!is_array($fieldSteps)) {
            $fieldSteps = [];
        }
        $enabled = array_map('strval', $enabled);
        $required = array_map('strval', $required);
        /** @var array<string, string> $fieldSteps */
        $fieldSteps = array_map('strval', $fieldSteps);
        $validSteps = $this->saveFormStepsFromInput($input);
        $sortByKey = $this->fieldSortMap($input['field_order'] ?? null);

        foreach ($this->fieldDefinitions(false) as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $listedInForm = isset($sortByKey[$key]) || isset($fieldSteps[$key]) || isset($types[$key]);
            $core = MemberFieldTypes::isCoreArchiveField($key);
            // Setup wizard hides privacy-consent rows; don't wipe their GDPR toggles on Continua.
            if (!$listedInForm && !$core) {
                continue;
            }
            $locked = MemberFieldTypes::lockedTypeForKey($key);
            $typeRaw = (string) ($types[$key] ?? $field['field_type'] ?? MemberFieldTypes::TEXT);
            $type = $locked ?? MemberFieldTypes::resolve($typeRaw, $key);
            $isEnabled = $core || in_array($key, $enabled, true);
            $isRequired = $isEnabled && ($core || in_array($key, $required, true));
            $payload = [
                'field_type' => $type,
                'validation_rule' => MemberFieldTypes::validationRule($type, $isRequired),
                'is_enabled' => $isEnabled ? 1 : 0,
                'is_required' => $isRequired ? 1 : 0,
                'form_step' => $this->resolveFieldFormStep(
                    $key,
                    $type,
                    $fieldSteps,
                    $validSteps,
                    (string) ($field['form_step'] ?? 'profile')
                ),
            ];
            if (isset($sortByKey[$key])) {
                $payload['sort_order'] = $sortByKey[$key];
            }
            $this->db->update('member_field_definitions', $payload, 'id = :id', ['id' => (int) $field['id']]);
            if ($type !== (string) ($field['field_type'] ?? '')) {
                $this->convertFieldValues((int) $field['id'], (string) ($field['field_type'] ?? ''), $type);
            }
        }

        if (!$createNew) {
            return ['ok' => true];
        }

        $newLabel = trim((string) ($input['new_label'] ?? ''));
        $newKeyRaw = trim((string) ($input['new_key'] ?? ''));
        if ($newLabel === '' && $newKeyRaw === '') {
            return ['ok' => true];
        }

        $newTypeRaw = trim((string) ($input['new_type'] ?? MemberFieldTypes::TEXT));
        $newType = MemberFieldTypes::isValid($newTypeRaw) ? $newTypeRaw : MemberFieldTypes::TEXT;
        $newKey = $newKeyRaw !== ''
            ? MemberFieldTypes::slugifyKey($newKeyRaw)
            : MemberFieldTypes::slugifyKey($newLabel !== '' ? $newLabel : 'campo');
        $locked = MemberFieldTypes::lockedTypeForKey($newKey);
        if ($locked !== null) {
            $newType = $locked;
        }
        if ($newLabel === '') {
            $newLabel = $newKey;
        }
        if ($this->db->fetch('SELECT id FROM member_field_definitions WHERE `key` = :k', ['k' => $newKey])) {
            return ['ok' => false, 'errors' => ['new_key' => __('setup.fields_key_exists')]];
        }

        $newEnabled = array_key_exists('new_enabled', $input) ? !empty($input['new_enabled']) : true;
        $newRequired = $newEnabled && !empty($input['new_required']);
        $maxSort = (int) ($this->db->fetch('SELECT COALESCE(MAX(sort_order), 0) AS m FROM member_field_definitions')['m'] ?? 0);
        $newStep = $validSteps[0] ?? 'profile';
        $requestedStep = trim((string) ($input['new_step'] ?? ''));
        if ($this->isSystemLockedFieldKey($newKey)) {
            $newStep = self::STEP_ACKNOWLEDGEMENTS;
        } elseif ($requestedStep !== '' && in_array($requestedStep, $validSteps, true)) {
            $newStep = $requestedStep;
        }

        $this->db->insert('member_field_definitions', [
            'key' => $newKey,
            'field_type' => $newType,
            'label_json' => json_encode([
                'it' => $newLabel,
                'de' => $newLabel,
                'en' => $newLabel,
            ], JSON_UNESCAPED_UNICODE),
            'is_required' => $newRequired ? 1 : 0,
            'validation_rule' => MemberFieldTypes::validationRule($newType, $newRequired),
            'is_enabled' => $newEnabled ? 1 : 0,
            'sort_order' => $maxSort + 10,
            'form_step' => $newStep,
        ]);

        return ['ok' => true];
    }

    /**
     * Convert the stored values of a field when its type changes (text → checkbox and
     * back, text → date), so every member record — and the tablet sign-up that reads the
     * same definitions — keeps a value the new type understands.
     */
    private function convertFieldValues(int $definitionId, string $from, string $to): void
    {
        try {
            $from = MemberFieldTypes::resolve($from);
            $to = MemberFieldTypes::resolve($to);
            if ($from === $to) {
                return;
            }
            $rows = $this->db->fetchAll(
                'SELECT id, value FROM member_field_values WHERE field_definition_id = :d',
                ['d' => $definitionId]
            );
            if ($rows === []) {
                return;
            }
            $truthy = ['1', 'on', 'yes', 'true', 'si', 'sì', 'ja', 'x', 'ok'];
            foreach ($rows as $row) {
                $raw = trim((string) ($row['value'] ?? ''));
                $new = $raw;
                if ($to === MemberFieldTypes::CHECKBOX) {
                    $new = in_array(mb_strtolower($raw), $truthy, true) ? '1' : '';
                } elseif ($from === MemberFieldTypes::CHECKBOX) {
                    // "1" stays "1": any text-like type can hold it, an unchecked box stays empty.
                    $new = $raw;
                } elseif ($to === MemberFieldTypes::DATE && $raw !== '') {
                    $parsed = null;
                    foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d'] as $format) {
                        $date = \DateTime::createFromFormat('!' . $format, $raw);
                        if ($date instanceof \DateTime && $date->format($format) === $raw) {
                            $parsed = $date->format('Y-m-d');
                            break;
                        }
                    }
                    if ($parsed !== null) {
                        $new = $parsed;
                    }
                }
                if ($new === $raw) {
                    continue;
                }
                $this->db->update('member_field_values', ['value' => $new], 'id = :id', ['id' => (int) $row['id']]);
            }
        } catch (\Throwable $e) {
            try {
                app('logger')->warning('member.field_type_conversion_failed', [
                    'definition' => $definitionId,
                    'from' => $from,
                    'to' => $to,
                    'error' => $e->getMessage(),
                ]);
            } catch (\Throwable) {
            }
        }
    }

    /**
     * @param mixed $order
     * @return array<string, int>
     */
    private function fieldSortMap(mixed $order): array
    {
        if (!is_array($order)) {
            return [];
        }
        $map = [];
        $sort = 10;
        foreach ($order as $key) {
            $key = trim((string) $key);
            if ($key === '' || isset($map[$key])) {
                continue;
            }
            $map[$key] = $sort;
            $sort += 10;
        }
        return $map;
    }

    /** @return list<array<string,mixed>> */
    public function types(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM member_types';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return $this->db->fetchAll($sql);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok:bool,errors?:array<string,string>}
     */
    public function persistTypesConfig(array $input): array
    {
        $existing = $input['types'] ?? [];
        if (!is_array($existing)) {
            $existing = [];
        }

        foreach ($existing as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) $id;
            if ($id <= 0 || !$this->db->fetch('SELECT id FROM member_types WHERE id = :id', ['id' => $id])) {
                continue;
            }
            $nameIt = trim((string) ($row['name_it'] ?? ''));
            $nameDe = trim((string) ($row['name_de'] ?? ''));
            $nameEn = trim((string) ($row['name_en'] ?? ''));
            $priceRaw = trim((string) ($row['price'] ?? ''));
            if ($nameIt === '') {
                return ['ok' => false, 'errors' => ['types' => __('validation.required')]];
            }
            if ($priceRaw === '' || !is_numeric($priceRaw) || (float) $priceRaw < 0) {
                return ['ok' => false, 'errors' => ['price' => __('validation.required')]];
            }
            $names = [
                'it' => $nameIt,
                'de' => $nameDe !== '' ? $nameDe : $nameIt,
                'en' => $nameEn !== '' ? $nameEn : $nameIt,
            ];
            $currentType = $this->db->fetch('SELECT price FROM member_types WHERE id = :id', ['id' => $id]);
            $oldPrice = (float) ($currentType['price'] ?? 0);
            $newPrice = (float) $priceRaw;
            $allTypes = $this->types(false);
            $isActive = !empty($row['is_active']) ? 1 : 0;
            if (count($allTypes) === 1) {
                $isActive = 1;
            }
            $this->db->update('member_types', [
                'name_json' => json_encode($names, JSON_UNESCAPED_UNICODE),
                'price' => $newPrice,
                'is_active' => $isActive,
            ], 'id = :id', ['id' => $id]);
            if (abs($newPrice - $oldPrice) >= 0.005) {
                // Keep open balances aligned with the new fee, preserving what was already paid
                // and any extra debt recorded on the member.
                $delta = $newPrice - $oldPrice;
                $stmt = $this->db->query(
                    "UPDATE members SET balance_due = GREATEST(0, balance_due + :delta)
                     WHERE member_type_id = :id AND balance_due > 0 AND status <> 'cancelled'",
                    ['delta' => $delta, 'id' => $id]
                );
                $this->audit->log('member_type.price_changed', 'member_type', (string) $id, [
                    'price' => $oldPrice,
                ], [
                    'price' => $newPrice,
                    'delta' => $delta,
                    'members_updated' => $stmt->rowCount(),
                ]);
            }
        }

        $newTypes = $input['new_types'] ?? null;
        if (!is_array($newTypes)) {
            // Backward compatible single-row payload (name_it / price).
            $newTypes = [[
                'name_it' => (string) ($input['name_it'] ?? ''),
                'name_de' => (string) ($input['name_de'] ?? ''),
                'name_en' => (string) ($input['name_en'] ?? ''),
                'price' => (string) ($input['price'] ?? ''),
                'is_active' => $input['is_active'] ?? '1',
            ]];
        }

        foreach ($newTypes as $row) {
            if (!is_array($row)) {
                continue;
            }
            $nameIt = trim((string) ($row['name_it'] ?? ''));
            $nameDe = trim((string) ($row['name_de'] ?? ''));
            $nameEn = trim((string) ($row['name_en'] ?? ''));
            $priceRaw = trim((string) ($row['price'] ?? ''));
            if ($nameIt === '') {
                continue;
            }
            if ($priceRaw === '' || !is_numeric($priceRaw) || (float) $priceRaw < 0) {
                return ['ok' => false, 'errors' => ['price' => __('validation.required')]];
            }
            $names = [
                'it' => $nameIt,
                'de' => $nameDe !== '' ? $nameDe : $nameIt,
                'en' => $nameEn !== '' ? $nameEn : $nameIt,
            ];
            $this->db->insert('member_types', [
                'name_json' => json_encode($names, JSON_UNESCAPED_UNICODE),
                'price' => (float) $priceRaw,
                'is_active' => !empty($row['is_active']) ? 1 : 1,
                'sort_order' => count($this->types(false)),
            ]);
        }

        if (count($this->types(false)) === 0) {
            return ['ok' => false, 'errors' => ['types' => __('setup.validation_need_type')]];
        }

        $allTypes = $this->types(false);
        if (count($allTypes) === 1 && empty($allTypes[0]['is_active'])) {
            $this->db->update('member_types', ['is_active' => 1], 'id = :id', ['id' => (int) $allTypes[0]['id']]);
        }

        return ['ok' => true];
    }

    /**
     * Align open balances with the current type price and recorded payments.
     * Repairs balances left behind by a fee change made before the automatic delta update.
     *
     * @return array{updated:int}
     */
    public function recalculateBalances(string $ip): array
    {
        $rows = $this->db->fetchAll(
            "SELECT m.id, m.balance_due, mt.price,
                    COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.member_id = m.id AND p.revoked_at IS NULL), 0) AS paid_total
             FROM members m
             INNER JOIN member_types mt ON mt.id = m.member_type_id
             WHERE m.balance_due > 0 AND m.status <> 'cancelled'"
        );
        $updated = 0;
        foreach ($rows as $row) {
            $expected = max(0, (float) ($row['price'] ?? 0) - (float) ($row['paid_total'] ?? 0));
            if (abs($expected - (float) ($row['balance_due'] ?? 0)) < 0.005) {
                continue;
            }
            $this->db->update(
                'members',
                ['balance_due' => $expected],
                'id = :id',
                ['id' => (int) ($row['id'] ?? 0)]
            );
            $updated++;
        }
        if ($updated > 0) {
            $this->audit->log('member.balances_recalculated', 'members', null, null, ['updated' => $updated], $ip);
        }
        return ['updated' => $updated];
    }

    /** @return list<array<string,mixed>> */
    public function periods(): array
    {
        return $this->db->fetchAll('SELECT * FROM membership_periods ORDER BY starts_on DESC');
    }

    public function currentPeriod(): ?array
    {
        $this->ensureMembershipPeriodRollover();

        return $this->db->fetch('SELECT * FROM membership_periods WHERE is_current = 1 LIMIT 1');
    }

    /** When the current period has ended, open the next window automatically (same duration, +1 year). */
    public function ensureMembershipPeriodRollover(): void
    {
        $current = $this->db->fetch('SELECT * FROM membership_periods WHERE is_current = 1 LIMIT 1');
        if (!$current) {
            return;
        }
        $ends = (string) ($current['ends_on'] ?? '');
        if ($ends === '' || $ends >= date('Y-m-d')) {
            return;
        }
        $starts = (string) ($current['starts_on'] ?? '');
        $next = $this->nextPeriodWindow($starts, $ends);
        if ($next === null) {
            return;
        }
        [$nextStarts, $nextEnds] = $next;

        // Avoid duplicate windows if rollover already ran.
        $exists = $this->db->fetch(
            'SELECT id FROM membership_periods WHERE starts_on = :s AND ends_on = :e LIMIT 1',
            ['s' => $nextStarts, 'e' => $nextEnds]
        );
        if ($exists) {
            $this->db->query('UPDATE membership_periods SET is_current = 0');
            $this->db->update('membership_periods', ['is_current' => 1], 'id = :id', ['id' => (int) $exists['id']]);
            return;
        }

        $this->db->query('UPDATE membership_periods SET is_current = 0');
        $this->db->insert('membership_periods', [
            'label' => $this->autoPeriodLabel($nextStarts, $nextEnds),
            'starts_on' => $nextStarts,
            'ends_on' => $nextEnds,
            'is_current' => 1,
        ]);
    }

    /**
     * Next associative year window: +1 calendar year on both ends
     * (solar years and sports/school years that cross Dec 31).
     *
     * @return array{0:string,1:string}|null
     */
    public function nextPeriodWindow(string $starts, string $ends): ?array
    {
        if (!$this->isValidPeriodDate($starts) || !$this->isValidPeriodDate($ends) || $ends < $starts) {
            return null;
        }
        try {
            $startDt = new \DateTimeImmutable($starts);
            $endDt = new \DateTimeImmutable($ends);
            $nextStarts = $startDt->modify('+1 year')->format('Y-m-d');
            $nextEnds = $endDt->modify('+1 year')->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
        if (!$this->isValidPeriodDate($nextStarts) || !$this->isValidPeriodDate($nextEnds) || $nextEnds < $nextStarts) {
            return null;
        }

        return [$nextStarts, $nextEnds];
    }

    public function hasPeriodForYear(int $year): bool
    {
        foreach ($this->periods() as $period) {
            $label = (string) ($period['label'] ?? '');
            $starts = (string) ($period['starts_on'] ?? '');
            if (str_starts_with($starts, (string) $year) || $label === (string) $year) {
                return true;
            }
            $ends = (string) ($period['ends_on'] ?? '');
            $pivot = sprintf('%d-01-01', $year);
            if ($starts !== '' && $ends !== '' && $starts <= $pivot && $ends >= $pivot) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok:bool,errors?:array<string,string>}
     */
    public function persistPeriodsConfig(array $input): array
    {
        $existing = $input['periods'] ?? [];
        if (!is_array($existing)) {
            $existing = [];
        }

        $currentId = 0;
        foreach ($existing as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) $id;
            if ($id <= 0 || !$this->db->fetch('SELECT id FROM membership_periods WHERE id = :id', ['id' => $id])) {
                continue;
            }
            $starts = trim((string) ($row['starts_on'] ?? ''));
            $ends = trim((string) ($row['ends_on'] ?? ''));
            if ($starts === '' || !$this->isValidPeriodDate($starts) || !$this->isValidPeriodDate($ends) || $ends < $starts) {
                return ['ok' => false, 'errors' => ['periods' => __('validation.period_end_before_start')]];
            }
            if (!empty($row['is_current'])) {
                $currentId = $id;
            }
            $this->db->update('membership_periods', [
                'label' => $this->autoPeriodLabel($starts, $ends),
                'starts_on' => $starts,
                'ends_on' => $ends,
                'is_current' => 0,
            ], 'id = :id', ['id' => $id]);
        }

        $starts = trim((string) ($input['starts_on'] ?? ''));
        $ends = trim((string) ($input['ends_on'] ?? ''));

        if ($starts !== '' || $ends !== '') {
            if ($starts === '' || $ends === '') {
                return ['ok' => false, 'errors' => ['periods' => __('validation.required')]];
            }
            if (!$this->isValidPeriodDate($starts) || !$this->isValidPeriodDate($ends)) {
                return ['ok' => false, 'errors' => ['starts_on' => __('validation.date')]];
            }
            if ($ends < $starts) {
                return ['ok' => false, 'errors' => ['ends_on' => __('validation.period_end_before_start')]];
            }
            $newId = $this->db->insert('membership_periods', [
                'label' => $this->autoPeriodLabel($starts, $ends),
                'starts_on' => $starts,
                'ends_on' => $ends,
                'is_current' => 0,
            ]);
            if (!empty($input['is_current']) || count($this->periods()) === 1) {
                $currentId = (int) $newId;
            }
        }

        if (count($this->periods()) === 0) {
            return ['ok' => false, 'errors' => ['periods' => __('setup.validation_need_period')]];
        }

        $this->db->query('UPDATE membership_periods SET is_current = 0');
        if ($currentId > 0) {
            $this->db->update('membership_periods', ['is_current' => 1], 'id = :id', ['id' => $currentId]);
        } else {
            $latest = $this->db->fetch('SELECT id FROM membership_periods ORDER BY starts_on DESC, id DESC LIMIT 1');
            if ($latest) {
                $this->db->update('membership_periods', ['is_current' => 1], 'id = :id', ['id' => (int) $latest['id']]);
            }
        }

        return ['ok' => true];
    }

    public function autoPeriodLabel(string $starts, string $ends): string
    {
        $ts1 = strtotime($starts);
        $ts2 = strtotime($ends);
        if ($ts1 === false || $ts2 === false) {
            return trim($starts);
        }
        $y1 = date('Y', $ts1);
        $y2 = date('Y', $ts2);

        return $y1 === $y2 ? $y1 : $y1 . '/' . $y2;
    }

    private function isValidPeriodDate(string $date): bool
    {
        // A real calendar date with a plausible year: “2026-13-01” and “0026-01-01” are typos.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) && PlausibleDate::isPlausible($date);
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{items:list<array>,total:int}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['q'])) {
            // Distinct placeholders: with ATTR_EMULATE_PREPARES=false PDO does not allow the same placeholder
            // to be reused in the same query.
            $where[] = '(m.member_number LIKE :q1 OR m.notes LIKE :q2 OR EXISTS (
                SELECT 1 FROM member_field_values v WHERE v.member_id = m.id AND v.value LIKE :q3
            ))';
            $like = '%' . $filters['q'] . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        if (!empty($filters['status'])) {
            $where[] = 'm.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['member_type_id'])) {
            $where[] = 'm.member_type_id = :type';
            $params['type'] = $filters['member_type_id'];
        }
        if (!empty($filters['payment'])) {
            if ($filters['payment'] === 'paid') {
                $where[] = 'm.balance_due <= 0';
            } elseif ($filters['payment'] === 'partial') {
                $where[] = 'm.balance_due > 0 AND m.balance_due < mt.price';
            } elseif ($filters['payment'] === 'due') {
                $where[] = 'm.balance_due > 0';
            }
        }
        // “New members this year”: same rule as the dashboard KPI (admission date, else creation).
        if (($filters['joined'] ?? '') === 'year') {
            $where[] = 'YEAR(COALESCE(m.admitted_at, m.created_at)) = YEAR(CURDATE())';
        }
        // Anomalies: same rule as the red triangle. The list filter accepts `any` (all kinds),
        // `data` (mandatory data only) and `payment` (payments not aligned with the cash book).
        $issuesFilter = (string) ($filters['issues'] ?? '');
        $issueCounts = $this->anomalyCounts();
        if ($issuesFilter === 'data') {
            $dataCondition = $this->missingDataCondition('m');
            $where[] = $dataCondition[0];
            $params += $dataCondition[1];
        } elseif ($issuesFilter === 'payment') {
            $where[] = $this->paymentAnomalyCondition('m');
        } elseif ($issuesFilter === 'any') {
            $anomalyCondition = $this->anomalyCondition('m');
            $where[] = $anomalyCondition[0];
            $params += $anomalyCondition[1];
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) $this->db->fetch(
            "SELECT COUNT(*) AS c FROM members m INNER JOIN member_types mt ON mt.id = m.member_type_id WHERE {$whereSql}",
            $params
        )['c'];
        // Sorting by column (whitelist): asc/desc on each list header.
        $sortKey = (string) ($filters['sort'] ?? 'member_number');
        $dir = strtolower((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
        $orderSql = match ($sortKey) {
            'name' => "(SELECT v.value FROM member_field_values v
                            INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = 'last_name'
                            WHERE v.member_id = m.id LIMIT 1) {$dir},
                       (SELECT v.value FROM member_field_values v
                            INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = 'first_name'
                            WHERE v.member_id = m.id LIMIT 1) {$dir}",
            'type' => "mt.name_json {$dir}",
            'status' => "m.status {$dir}",
            'payment', 'balance_due' => "m.balance_due {$dir}",
            'expires' => "mp.ends_on {$dir}",
            default => "CAST(m.member_number AS UNSIGNED) {$dir}",
        };
        $offset = max(0, ($page - 1) * $perPage);
        $items = $this->db->fetchAll(
            "SELECT m.*, mt.name_json AS type_name_json, mt.price AS type_price,
                    mp.label AS period_label, mp.ends_on AS period_ends_on,
                    (SELECT p.amount FROM payments p WHERE p.member_id = m.id AND p.revoked_at IS NULL
                     ORDER BY p.created_at DESC, p.id DESC LIMIT 1) AS last_payment_amount,
                    (SELECT p.created_at FROM payments p WHERE p.member_id = m.id AND p.revoked_at IS NULL
                     ORDER BY p.created_at DESC, p.id DESC LIMIT 1) AS last_payment_at,
                    (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.member_id = m.id AND p.revoked_at IS NULL) AS paid_total
             FROM members m
             INNER JOIN member_types mt ON mt.id = m.member_type_id
             INNER JOIN membership_periods mp ON mp.id = m.membership_period_id
             WHERE {$whereSql}
             ORDER BY {$orderSql}, m.id ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        foreach ($items as &$item) {
            $item['payment_status'] = $this->paymentStatus($item);
            $item['fields'] = $this->fieldValues((int) $item['id']);
        }
        unset($item);
        $this->attachComplianceIssues($items);
        $gdprDefs = $items === [] ? [] : $this->fieldDefinitions(true);
        foreach ($items as &$item) {
            $item['gdpr_badges'] = $this->gdprBadges($item, $gdprDefs);
        }
        unset($item);
        return [
            'items' => $items,
            'total' => $total,
            'per_page' => $perPage,
            'page' => $page,
            'issues_count' => $issueCounts['any'],
            'data_issues_count' => $issueCounts['data'],
            'payment_issues_count' => $issueCounts['payment'],
        ];
    }

    public function find(int $id): ?array
    {
        $member = $this->db->fetch(
            'SELECT m.*, mt.name_json AS type_name_json, mt.price AS type_price,
                    mp.label AS period_label, mp.ends_on AS period_ends_on
             FROM members m
             INNER JOIN member_types mt ON mt.id = m.member_type_id
             INNER JOIN membership_periods mp ON mp.id = m.membership_period_id
             WHERE m.id = :id',
            ['id' => $id]
        );
        if (!$member) {
            return null;
        }
        $member['payment_status'] = $this->paymentStatus($member);
        $member['fields'] = $this->fieldValues($id);
        // Keep a direct photo fallback as well: old installations can have the path in
        // member_field_values while a temporary field-definition cache omits the key.
        $photoRow = $this->db->fetch(
            'SELECT v.value FROM member_field_values v
             INNER JOIN member_field_definitions d ON d.id = v.field_definition_id
             WHERE v.member_id = :id AND d.`key` = \'photo\' LIMIT 1',
            ['id' => $id]
        );
        $member['photo_path'] = trim((string) ($photoRow['value'] ?? ''));
        $list = [$member];
        $this->attachComplianceIssues($list);
        $member = $list[0];
        $member['gdpr_badges'] = $this->gdprBadges($member, $this->fieldDefinitions(true));
        $this->attachGuardian($member);
        return $member;
    }

    /**
     * Missing required fields / enrollment attestation for existing members
     * after rules changed (e.g. signature required, new mandatory fields).
     *
     * @param array<string,mixed> $member Must include id + fields
     * @param array<string,mixed>|null $ctx Preloaded defs/enrollment map
     * @return list<array{code:string,label:string,field?:string}>
     */
    public function complianceIssues(array $member, ?array $ctx = null): array
    {
        $issues = [];
        $fields = is_array($member['fields'] ?? null) ? $member['fields'] : [];
        $defs = $ctx['defs'] ?? $this->fieldDefinitions(true);
        $gdprEnabled = $ctx['gdpr'] ?? $this->isGdprEnabled();
        $enrollment = $ctx['enrollment'] ?? null;
        if (!is_array($enrollment)) {
            try {
                $enrollment = app(EnrollmentService::class);
            } catch (\Throwable) {
                $enrollment = null;
            }
        }
        $method = is_object($enrollment) ? $enrollment->method() : 'none';
        $hasArtifact = $ctx['has_artifact'] ?? null;
        if ($hasArtifact === null && is_object($enrollment) && isset($member['id'])) {
            $hasArtifact = $enrollment->hasArtifact((int) $member['id']);
        }

        foreach ($defs as $def) {
            $key = (string) ($def['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $type = MemberFieldTypes::resolve((string) ($def['field_type'] ?? 'text'), $key);
            if ($type === MemberFieldTypes::PHOTO) {
                continue;
            }
            if ($key === 'privacy_ack' && !$gdprEnabled) {
                continue;
            }
            // Required fields plus the registry identity data (CF, birth date) even when optional.
            if ((int) ($def['is_required'] ?? 0) !== 1 && !in_array($key, self::REGISTRY_IDENTITY_KEYS, true)) {
                continue;
            }
            $raw = $fields[$key] ?? null;
            $label = localized($def['label_json'] ?? $key) ?: $key;
            $missing = false;
            if ($type === MemberFieldTypes::CHECKBOX) {
                $missing = !($raw === true || $raw === 1 || $raw === '1' || $raw === 'on' || $raw === 'yes');
            } else {
                $missing = $raw === null || (is_string($raw) && trim($raw) === '');
            }
            if ($missing) {
                $issues[] = [
                    'code' => 'missing_field',
                    'field' => $key,
                    'label' => __('members.anomaly_missing_field', ['field' => $label]),
                ];
            }
        }

        if ($method !== 'none' && !$hasArtifact) {
            $issues[] = [
                'code' => 'missing_enrollment',
                'field' => 'enrollment',
                'label' => match ($method) {
                    'tablet_sign' => __('members.anomaly_missing_signature'),
                    'print_scan' => __('members.anomaly_missing_scan'),
                    'otp_email' => __('members.anomaly_missing_otp'),
                    default => __('members.anomaly_missing_enrollment'),
                },
            ];
        }

        if ($this->memberNeedsGuardian($member) && empty($member['guardian_member_id'])) {
            $issues[] = [
                'code' => 'missing_guardian',
                'field' => 'guardian',
                'label' => __('members.anomaly_missing_guardian'),
            ];
        }

        foreach ((array) ($ctx['payment_issues'] ?? []) as $paymentIssue) {
            $label = trim((string) $paymentIssue);
            if ($label !== '') {
                $issues[] = [
                    'code' => 'payment_anomaly',
                    'field' => 'payments',
                    'label' => $label,
                ];
            }
        }

        return $issues;
    }

    /**
     * @param list<array<string,mixed>> $members
     */
    public function attachComplianceIssues(array &$members): void
    {
        if ($members === []) {
            return;
        }
        $defs = $this->fieldDefinitions(true);
        $gdpr = $this->isGdprEnabled();
        $enrollment = null;
        try {
            $enrollment = app(EnrollmentService::class);
        } catch (\Throwable) {
            $enrollment = null;
        }
        $ids = array_map(static fn (array $m): int => (int) ($m['id'] ?? 0), $members);
        $artifactMap = is_object($enrollment) ? $enrollment->artifactPresenceMap($ids) : [];
        $paymentIssues = count($ids) <= 500 ? $this->paymentIssueMap($ids) : [];
        foreach ($members as &$member) {
            $mid = (int) ($member['id'] ?? 0);
            $member['compliance_issues'] = $this->complianceIssues($member, [
                'defs' => $defs,
                'gdpr' => $gdpr,
                'enrollment' => $enrollment,
                'has_artifact' => $artifactMap[$mid] ?? false,
                'payment_issues' => $paymentIssues[$mid] ?? [],
            ]);
        }
        unset($member);
    }

    /**
     * Cash-book anomalies per member, in one query for the whole visible page.
     * The member list uses the same warning icon/tooltip as the other compliance issues.
     *
     * @param list<int> $ids
     * @return array<int,list<string>>
     */
    private function paymentIssueMap(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            "SELECT p.member_id,
                    SUM(CASE WHEN tm.id IS NULL THEN 1 ELSE 0 END) AS missing,
                    SUM(CASE WHEN tm.id IS NOT NULL AND ABS(tm.amount - p.amount) > 0.005 THEN 1 ELSE 0 END) AS mismatch,
                    SUM(CASE WHEN tm.id IS NOT NULL AND tm.approved_at IS NULL AND tm.account <> 'cash' THEN 1 ELSE 0 END) AS pending
             FROM payments p
             LEFT JOIN treasury_movements tm ON tm.payment_id = p.id AND tm.superseded_at IS NULL
             WHERE p.member_id IN ({$placeholders})
               AND p.revoked_at IS NULL
               AND p.cashbook_ack_at IS NULL
               AND p.type IN ('membership', 'debt')
             GROUP BY p.member_id",
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $memberId = (int) ($row['member_id'] ?? 0);
            $labels = [];
            if ((int) ($row['missing'] ?? 0) > 0) {
                $labels[] = (string) __('members.anomaly_payment_missing');
            }
            if ((int) ($row['mismatch'] ?? 0) > 0) {
                $labels[] = (string) __('members.anomaly_payment_mismatch');
            }
            if ((int) ($row['pending'] ?? 0) > 0) {
                $labels[] = (string) __('members.anomaly_payment_pending');
            }
            if ($labels !== []) {
                $out[$memberId] = $labels;
            }
        }

        return $out;
    }

    /**
     * Actions the system can apply on its own, only when the source data is complete.
     *
     * @param array<string,mixed> $member
     * @return list<array{key:string,label:string}>
     */
    public function autoFixPlan(array $member): array
    {
        $fields = is_array($member['fields'] ?? null) ? $member['fields'] : [];
        $plan = [];
        if (trim((string) ($fields['fiscal_code'] ?? '')) === '' && $this->canComputeFiscalCode($fields)) {
            $plan[] = [
                'key' => 'fiscal_code',
                'label' => (string) __('setup.field_person_fiscal_code'),
            ];
        }
        return $plan;
    }

    /** @param array<string,mixed> $fields */
    private function canComputeFiscalCode(array $fields): bool
    {
        return trim((string) ($fields['first_name'] ?? '')) !== ''
            && trim((string) ($fields['last_name'] ?? '')) !== ''
            && trim((string) ($fields['birth_date'] ?? '')) !== ''
            && trim((string) ($fields['birth_place'] ?? '')) !== ''
            && in_array(strtoupper(trim((string) ($fields['gender'] ?? ''))), ['M', 'F'], true);
    }

    /**
     * Apply autoFixPlan(). Values are never guessed: the fiscal code is written only when the
     * association already stored name, surname, birth date/place and gender.
     *
     * @return array{ok:bool,fixed:list<string>,errors:list<string>}
     */
    public function autoFixProfile(int $memberId, string $ip, ?array $member = null): array
    {
        $member ??= $this->find($memberId);
        if ($member === null) {
            return ['ok' => false, 'fixed' => [], 'errors' => [(string) __('members.autofix_unavailable')]];
        }
        $fields = is_array($member['fields'] ?? null) ? $member['fields'] : [];
        $fixed = [];
        $errors = [];
        foreach ($this->autoFixPlan($member) as $item) {
            if ($item['key'] !== 'fiscal_code') {
                continue;
            }
            $result = app(GeoService::class)->computeFiscalCode(
                trim((string) ($fields['first_name'] ?? '')),
                trim((string) ($fields['last_name'] ?? '')),
                trim((string) ($fields['birth_date'] ?? '')),
                strtoupper(trim((string) ($fields['gender'] ?? ''))),
                trim((string) ($fields['birth_place'] ?? ''))
            );
            if (!empty($result['ok']) && isset($result['fiscal_code'])
                && $this->setFieldValue($memberId, 'fiscal_code', (string) $result['fiscal_code'])) {
                $fixed[] = $item['label'];
                continue;
            }
            $errors[] = (string) ($result['error'] ?? __('members.autofix_unavailable'));
        }
        if ($fixed !== []) {
            $this->audit->log('member.autofix', 'member', (string) $memberId, null, ['fixed' => $fixed], $ip);
        }
        return ['ok' => $fixed !== [], 'fixed' => $fixed, 'errors' => $errors];
    }

    /**
     * Mirror the identity data edited on an org-chart person onto the linked member, so
     * the person and the member never disagree. Only the keys the person form shows are
     * touched; every other member value stays as it is. Empty values clear the member
     * value (the form is the source of truth while it is being saved).
     *
     * @param array<string,string> $fields member field key => new value
     * @return array{ok:bool,changed:list<string>,errors:array<string,string>}
     */
    public function syncProfileFromOrgPerson(int $memberId, array $fields): array
    {
        if ($memberId < 1 || $fields === []) {
            return ['ok' => true, 'changed' => [], 'errors' => []];
        }
        $allowed = [
            'first_name', 'last_name', 'fiscal_code', 'gender', 'birth_date', 'birth_place',
            'email', 'phone', 'city', 'postal_code', 'address', 'house_number',
        ];
        $clean = [];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $value = trim((string) $fields[$key]);
            if ($key === 'gender' || $key === 'fiscal_code') {
                $value = strtoupper($value);
            }
            $clean[$key] = $value;
        }
        // Same duplicate guard as the member form: syncing must not create a second
        // member with the same fiscal code (or the same name + birth date).
        $duplicates = $this->duplicateIdentityErrors($clean, $memberId);
        if ($duplicates !== []) {
            return ['ok' => false, 'changed' => [], 'errors' => $duplicates];
        }
        $current = $this->fieldValues($memberId);
        $changed = [];
        foreach ($clean as $key => $value) {
            $old = trim((string) ($current[$key] ?? ''));
            if ($key === 'gender' || $key === 'fiscal_code') {
                $old = strtoupper($old);
            }
            if ($old === $value) {
                continue;
            }
            if ($this->setFieldValue($memberId, $key, $value)) {
                $changed[] = $key;
            }
        }
        if ($changed !== []) {
            $this->audit->log('member.profile_synced_from_org', 'member', (string) $memberId, null, [
                'fields' => $changed,
            ]);
        }
        return ['ok' => true, 'changed' => $changed, 'errors' => []];
    }

    /** Write one profile field value (creates the row when missing). */
    public function setFieldValue(int $memberId, string $key, string $value): bool
    {
        $definition = $this->db->fetch(
            'SELECT id FROM member_field_definitions WHERE `key` = :key LIMIT 1',
            ['key' => $key]
        );
        if ($definition === null) {
            return false;
        }
        $fieldId = (int) $definition['id'];
        $existing = $this->db->fetch(
            'SELECT id FROM member_field_values WHERE member_id = :member AND field_definition_id = :field',
            ['member' => $memberId, 'field' => $fieldId]
        );
        if ($existing !== null) {
            $this->db->update('member_field_values', ['value' => $value], 'id = :id', ['id' => (int) $existing['id']]);
            return true;
        }
        $this->db->insert('member_field_values', [
            'member_id' => $memberId,
            'field_definition_id' => $fieldId,
            'value' => $value,
        ]);
        return true;
    }

    /**
     * Members that can really be fixed automatically right now. The check runs the same
     * derivation used by the fix, so the banner never promises a correction that would fail.
     */
    public function autoFixableCount(int $limit = 200): int
    {
        $candidates = $this->missingFiscalCandidates($limit);
        if ($candidates === []) {
            return 0;
        }
        $geo = app(GeoService::class);
        $count = 0;
        foreach ($candidates as $memberId) {
            $fields = $this->fieldValues($memberId);
            if (!$this->canComputeFiscalCode($fields)) {
                continue;
            }
            $result = $geo->computeFiscalCode(
                trim((string) ($fields['first_name'] ?? '')),
                trim((string) ($fields['last_name'] ?? '')),
                trim((string) ($fields['birth_date'] ?? '')),
                strtoupper(trim((string) ($fields['gender'] ?? ''))),
                trim((string) ($fields['birth_place'] ?? ''))
            );
            if (!empty($result['ok'])) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Candidate ids: fiscal code missing but every source datum already stored.
     *
     * @return list<int>
     */
    private function missingFiscalCandidates(int $limit): array
    {
        $limit = max(1, min(1000, $limit));
        $rows = $this->db->fetchAll(
            "SELECT m.id FROM members m WHERE " . $this->missingFiscalCondition()
            . " ORDER BY m.id ASC LIMIT {$limit}"
        );
        return array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows);
    }

    /** SQL condition for "fiscal code missing but all source data present". */
    private function missingFiscalCondition(): string
    {
        $present = static function (string $key, string $table, bool $gender = false): string {
            $valueTest = $gender
                ? "UPPER(TRIM({$table}.`value`)) IN ('M','F')"
                : "TRIM(COALESCE({$table}.`value`, '')) <> ''";
            return "EXISTS (SELECT 1 FROM member_field_values {$table}"
                . " INNER JOIN member_field_definitions d{$table} ON d{$table}.id = {$table}.field_definition_id"
                . " WHERE {$table}.member_id = m.id AND d{$table}.`key` = '{$key}' AND {$valueTest})";
        };
        $missingFiscal = "NOT EXISTS (SELECT 1 FROM member_field_values vcf"
            . " INNER JOIN member_field_definitions dcf ON dcf.id = vcf.field_definition_id"
            . " WHERE vcf.member_id = m.id AND dcf.`key` = 'fiscal_code'"
            . " AND TRIM(COALESCE(vcf.`value`, '')) <> '')";
        return implode(' AND ', [
            $missingFiscal,
            $present('first_name', 'vfn'),
            $present('last_name', 'vln'),
            $present('birth_date', 'vbd'),
            $present('birth_place', 'vbp'),
            $present('gender', 'vgn', true),
        ]);
    }

    /**
     * Run the automatic fix on every member flagged with missing mandatory data.
     * Values are derived only from stored data — nothing is invented.
     *
     * @return array{scanned:int,fixed:int,skipped:int,failed:int}
     */
    public function autoFixAllMissing(string $ip, int $limit = 500): array
    {
        [$condition, $params] = $this->missingDataCondition('m');
        if ($condition === '1=0') {
            return ['scanned' => 0, 'fixed' => 0, 'skipped' => 0, 'failed' => 0];
        }
        $limit = max(1, min(2000, $limit));
        $rows = $this->db->fetchAll(
            "SELECT m.id FROM members m INNER JOIN member_types mt ON mt.id = m.member_type_id"
            . " WHERE {$condition} ORDER BY m.id ASC LIMIT {$limit}",
            $params
        );
        $fixed = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($rows as $row) {
            $memberId = (int) ($row['id'] ?? 0);
            if ($memberId < 1) {
                continue;
            }
            $fields = $this->fieldValues($memberId);
            if ($this->autoFixPlan(['id' => $memberId, 'fields' => $fields]) === []) {
                $skipped++;
                continue;
            }
            $result = $this->autoFixProfile($memberId, $ip, ['id' => $memberId, 'fields' => $fields]);
            if (!empty($result['ok'])) {
                $fixed++;
            } else {
                $failed++;
            }
        }
        if ($fixed > 0) {
            $this->audit->log('member.autofix_bulk', 'system', null, null, [
                'scanned' => count($rows),
                'fixed' => $fixed,
                'skipped' => $skipped,
                'failed' => $failed,
            ], $ip);
        }
        return ['scanned' => count($rows), 'fixed' => $fixed, 'skipped' => $skipped, 'failed' => $failed];
    }

    /**
     * SQL fragment for members missing mandatory data (registry identity + required fields),
     * mirroring complianceIssues() so the list banner and the red triangle agree.
     *
     * @param string $alias Member table alias used by the outer query.
     * @param string $paramPrefix Keeps named placeholders unique when the same fragment is
     *                            reused in one statement (e.g. the anomaly counters).
     * @return array{0:string,1:array<string,mixed>}
     */
    private function missingDataCondition(string $alias, string $paramPrefix = 'miss'): array
    {
        $parts = [];
        $params = [];
        $gdpr = $this->isGdprEnabled();
        $index = 0;
        foreach ($this->fieldDefinitions(true) as $def) {
            $key = (string) ($def['key'] ?? '');
            $fieldId = (int) ($def['id'] ?? 0);
            if ($key === '' || $fieldId < 1) {
                continue;
            }
            $type = MemberFieldTypes::resolve((string) ($def['field_type'] ?? 'text'), $key);
            if ($type === MemberFieldTypes::PHOTO) {
                continue;
            }
            if ($key === 'privacy_ack' && !$gdpr) {
                continue;
            }
            if ((int) ($def['is_required'] ?? 0) !== 1 && !in_array($key, self::REGISTRY_IDENTITY_KEYS, true)) {
                continue;
            }
            $param = $paramPrefix . $index;
            $table = 'mfv_' . $param;
            $params[$param] = $fieldId;
            $present = $type === MemberFieldTypes::CHECKBOX
                ? "{$table}.`value` IN ('1','on','yes')"
                : "{$table}.`value` IS NOT NULL AND TRIM({$table}.`value`) <> ''";
            $parts[] = "NOT EXISTS (SELECT 1 FROM member_field_values {$table}"
                . " WHERE {$table}.member_id = {$alias}.id"
                . " AND {$table}.field_definition_id = :{$param} AND {$present})";
            $index++;
        }
        if ($parts === []) {
            return ['1=0', []];
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * Payments recorded for the member but not aligned with the first cash book:
     * no linked movement, a different amount, or a movement still waiting for approval.
     * Payments marked as “already collected” (cashbook_ack_at) are regular and excluded.
     * Same rule as paymentIssueMap().
     */
    private function paymentAnomalyCondition(string $alias): string
    {
        return "EXISTS (SELECT 1 FROM payments p
                 LEFT JOIN treasury_movements tm ON tm.payment_id = p.id AND tm.superseded_at IS NULL
                 WHERE p.member_id = {$alias}.id
                   AND p.revoked_at IS NULL
                   AND p.cashbook_ack_at IS NULL
                   AND p.type IN ('membership', 'debt')
                   AND (tm.id IS NULL OR ABS(tm.amount - p.amount) > 0.005
                        OR (tm.approved_at IS NULL AND tm.account <> 'cash')))";
    }

    /**
     * Minor members (junior/minor member type or under 18) without a linked parent/guardian.
     * Mirrors memberNeedsGuardian() in SQL; the outer query must join `member_types mt`.
     *
     * The fragment is a self-contained parenthesised expression: the outer `(`, the one around
     * the minor test and the one of `EXISTS (…)` all close at the end, so nothing else needs to
     * wrap it (a stray parenthesis is a syntax error in every driver).
     */
    private function guardianAnomalyCondition(string $alias): string
    {
        // Computed in PHP so the fragment stays driver-neutral (MySQL DATE_SUB … INTERVAL).
        $adultBefore = date('Y-m-d', strtotime('-18 years'));
        return "(({$alias}.guardian_member_id IS NULL OR {$alias}.guardian_member_id = 0)
                 AND (LOWER(mt.name_json) LIKE '%junior%'
                      OR LOWER(mt.name_json) LIKE '%minoren%'
                      OR EXISTS (SELECT 1 FROM member_field_values gv
                                 INNER JOIN member_field_definitions gd
                                         ON gd.id = gv.field_definition_id AND gd.`key` = 'birth_date'
                                 WHERE gv.member_id = {$alias}.id
                                   AND gv.`value` > '{$adultBefore}')))";
    }

    /**
     * “Any anomaly” rule shared by the members list filter and the banner counter:
     * missing mandatory data, missing enrollment attestation, unlinked guardian for
     * minors and payments not aligned with the first cash book.
     *
     * @param string $alias Member table alias (the outer query must join `member_types mt`).
     * @param string $paramPrefix Placeholder prefix forwarded to missingDataCondition().
     * @return array{0:string,1:array<string,mixed>}
     */
    private function anomalyCondition(string $alias, string $paramPrefix = 'miss'): array
    {
        [$dataCondition, $params] = $this->missingDataCondition($alias, $paramPrefix);
        $parts = $dataCondition === '1=0' ? [] : [$dataCondition];

        $enrollment = null;
        try {
            $enrollment = app(EnrollmentService::class);
        } catch (\Throwable) {
            $enrollment = null;
        }
        if ((is_object($enrollment) ? $enrollment->method() : 'none') !== 'none') {
            $parts[] = "NOT EXISTS (SELECT 1 FROM member_enrollment_artifacts ea WHERE ea.member_id = {$alias}.id)";
        }

        $parts[] = $this->guardianAnomalyCondition($alias);
        $parts[] = $this->paymentAnomalyCondition($alias);

        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * Counter for the anomaly banner/filter, in one aggregate query.
     *
     * @return array{any:int,data:int,payment:int}
     */
    private function anomalyCounts(): array
    {
        $data = $this->missingDataCondition('m', 'cntData');
        $any = $this->anomalyCondition('m', 'cntAny');
        $payment = $this->paymentAnomalyCondition('m');
        $row = $this->db->fetch(
            "SELECT SUM(CASE WHEN {$data[0]} THEN 1 ELSE 0 END) AS data_count,
                    SUM(CASE WHEN {$payment} THEN 1 ELSE 0 END) AS payment_count,
                    SUM(CASE WHEN {$any[0]} THEN 1 ELSE 0 END) AS any_count
             FROM members m INNER JOIN member_types mt ON mt.id = m.member_type_id",
            $data[1] + $any[1]
        );
        return [
            'any' => (int) ($row['any_count'] ?? 0),
            'data' => (int) ($row['data_count'] ?? 0),
            'payment' => (int) ($row['payment_count'] ?? 0),
        ];
    }

    /** @return array<string,string|null> */
    public function fieldValues(int $memberId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT d.`key`, v.value
             FROM member_field_definitions d
             LEFT JOIN member_field_values v ON v.field_definition_id = d.id AND v.member_id = :id',
            ['id' => $memberId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row['key']] = $row['value'];
        }
        return $out;
    }

    public function paymentStatus(array $member): string
    {
        $due = (float) $member['balance_due'];
        $price = (float) ($member['type_price'] ?? 0);
        if ($due <= 0) {
            return 'paid';
        }
        if ($price > 0 && $due < $price) {
            return 'partial';
        }
        return 'due';
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $fieldData
     * @return array{ok:bool,errors?:array,id?:int}
     */
    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $fieldData
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int}|null $photoFile
     * @return array{ok:bool,errors?:array,id?:int}
     */
    public function create(array $data, array $fieldData, string $ip, ?array $photoFile = null): array
    {
        $type = $this->db->fetch('SELECT * FROM member_types WHERE id = :id', ['id' => $data['member_type_id'] ?? 0]);
        if (!$type) {
            return ['ok' => false, 'errors' => ['member_type_id' => __('validation.required')]];
        }
        $fieldData = $this->normalizePersonNameFields($fieldData);
        $fieldErrors = $this->validateFields($fieldData);
        if ($photoFile && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoError = $this->validatePhotoUpload($photoFile);
            if ($photoError) {
                $fieldErrors['photo'] = $photoError;
            }
        }
        $fieldErrors = array_merge($fieldErrors, $this->geoAddressFieldErrors($fieldData, $data));
        if ($fieldErrors) {
            return ['ok' => false, 'errors' => $fieldErrors];
        }
        $dupErrors = $this->duplicateIdentityErrors($fieldData);
        if ($dupErrors) {
            return ['ok' => false, 'errors' => $dupErrors];
        }
        if (!$this->validator->validate($data, [
            'member_number' => 'required|string|max:50',
            'member_type_id' => 'required|integer',
            'membership_period_id' => 'required|integer',
            'status' => 'required|in:' . implode(',', self::memberStatuses()),
            'payment_status' => 'required|in:paid,partial,unpaid',
        ])) {
            return ['ok' => false, 'errors' => $this->validator->firstErrors()];
        }
        if ($this->db->fetch('SELECT id FROM members WHERE member_number = :n', ['n' => $data['member_number']])) {
            return ['ok' => false, 'errors' => ['member_number' => __('validation.unique')]];
        }

        $price = (float) $type['price'];
        $paidAmount = 0.0;
        if ($data['payment_status'] === 'paid') {
            $paidAmount = $price;
            $balance = 0.0;
        } elseif ($data['payment_status'] === 'partial') {
            $paidAmount = (float) ($data['partial_amount'] ?? 0);
            $balance = max(0, $price - $paidAmount);
        } else {
            $balance = $price;
        }

        $this->db->beginTransaction();
        try {
            $id = $this->db->insert('members', [
                'member_number' => $data['member_number'],
                'member_type_id' => (int) $data['member_type_id'],
                'guardian_member_id' => null,
                'membership_period_id' => (int) $data['membership_period_id'],
                'status' => $data['status'],
                'admitted_at' => ($data['status'] ?? '') === 'active' ? date('Y-m-d') : null,
                'notes' => $data['notes'] ?? null,
                'balance_due' => $balance,
            ]);
            $guardianResolved = $this->resolveGuardianMemberId($data, $id);
            if (!empty($guardianResolved['errors'])) {
                $this->db->rollBack();
                return ['ok' => false, 'errors' => $guardianResolved['errors']];
            }
            if ($guardianResolved['id'] !== null) {
                $this->db->update(
                    'members',
                    ['guardian_member_id' => $guardianResolved['id']],
                    'id = :id',
                    ['id' => $id]
                );
            }
            if ($photoFile && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $stored = $this->storeMemberPhoto($id, $photoFile);
                if ($stored['ok']) {
                    $fieldData['photo'] = $stored['path'];
                } else {
                    $this->db->rollBack();
                    return ['ok' => false, 'errors' => ['photo' => $stored['error']]];
                }
            }
            $this->saveFieldValues($id, $fieldData);
            $paymentId = null;
            if ($paidAmount > 0) {
                $paymentId = $this->db->insert('payments', [
                    'member_id' => $id,
                    'amount' => $paidAmount,
                    'method' => $data['payment_method'] ?? 'cash',
                    'type' => 'membership',
                    'note' => $data['payment_note'] ?? null,
                    'created_by' => auth_user()['id'] ?? null,
                ]);
                $skipTreasury = !empty($data['treasury_skip']);
                $manualTreasury = !empty($data['treasury_register']);
                if ($manualTreasury) {
                    $this->treasury->registerMembershipIncome(
                        (int) $paymentId,
                        (int) $id,
                        [
                            'amount' => $paidAmount,
                            'movement_date' => trim((string) ($data['treasury_movement_date'] ?? date('Y-m-d'))),
                            'payment_method' => (string) ($data['payment_method'] ?? 'cash'),
                            'description' => trim((string) ($data['treasury_description'] ?? '')),
                            'category' => 'membership_fee',
                        ],
                        auth_user()['id'] ?? null
                    );
                } elseif (!$skipTreasury) {
                    $this->treasury->autoRegisterFromPayment(
                        (int) $paymentId,
                        (int) $id,
                        $paidAmount,
                        (string) ($data['payment_method'] ?? 'cash'),
                        date('Y-m-d'),
                        auth_user()['id'] ?? null
                    );
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        $member = $this->find($id);
        $this->audit->log('member.created', 'member', (string) $id, null, $member, $ip);
        $this->linkCounterparties($id, $ip);
        $this->plugins->fire('member.created', $member);
        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $fieldData
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int}|null $photoFile
     * @return array{ok:bool,errors?:array}
     */
    public function update(int $id, array $data, array $fieldData, string $ip, ?array $photoFile = null, ?int $expectedVersion = null, bool $force = false): array
    {
        $before = $this->find($id);
        if (!$before) {
            return ['ok' => false, 'errors' => ['id' => __('validation.required')]];
        }
        // Competition: if another operator has saved after opening the tab, nothing is overwritten; the
        // controller reopens the form with the warning and the data entered.
        $expected = (int) ($expectedVersion ?? 0);
        if (!$force && $expected > 0) {
            $current = $this->versions->current('member', $id);
            if ($current !== null && $current !== $expected) {
                return [
                    'ok' => false,
                    'conflict' => true,
                    'current_version' => $current,
                    'editor' => $this->versions->lastEditor('member', $id),
                    'errors' => [],
                ];
            }
        }
        $fieldData = $this->normalizePersonNameFields($fieldData);
        $fieldErrors = $this->validateFields($fieldData);
        if ($photoFile && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoError = $this->validatePhotoUpload($photoFile);
            if ($photoError) {
                $fieldErrors['photo'] = $photoError;
            }
        }
        $fieldErrors = array_merge($fieldErrors, $this->geoAddressFieldErrors($fieldData, $data));
        if ($fieldErrors) {
            return ['ok' => false, 'errors' => $fieldErrors];
        }
        $dupErrors = $this->duplicateIdentityErrors($fieldData, $id);
        if ($dupErrors) {
            return ['ok' => false, 'errors' => $dupErrors];
        }
        if (!$this->validator->validate($data, [
            'member_number' => 'required|string|max:50',
            'member_type_id' => 'required|integer',
            'membership_period_id' => 'required|integer',
            'status' => 'required|in:' . implode(',', self::memberStatuses()),
        ])) {
            return ['ok' => false, 'errors' => $this->validator->firstErrors()];
        }
        $dup = $this->db->fetch(
            'SELECT id FROM members WHERE member_number = :n AND id <> :id',
            ['n' => $data['member_number'], 'id' => $id]
        );
        if ($dup) {
            return ['ok' => false, 'errors' => ['member_number' => __('validation.unique')]];
        }

        if (!empty($data['remove_photo'])) {
            $this->deleteMemberPhoto($id, (string) ($before['fields']['photo'] ?? ''));
            $fieldData['photo'] = null;
        } elseif ($photoFile && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $stored = $this->storeMemberPhoto($id, $photoFile, (string) ($before['fields']['photo'] ?? ''));
            if (!$stored['ok']) {
                return ['ok' => false, 'errors' => ['photo' => $stored['error']]];
            }
            $fieldData['photo'] = $stored['path'];
        } else {
            unset($fieldData['photo']);
        }

        $guardianResolved = $this->resolveGuardianMemberId($data, $id);
        if (!empty($guardianResolved['errors'])) {
            return ['ok' => false, 'errors' => $guardianResolved['errors']];
        }
        $newTypeId = (int) $data['member_type_id'];
        $updateData = [
            'member_number' => $data['member_number'],
            'member_type_id' => $newTypeId,
            'guardian_member_id' => $guardianResolved['id'],
            'membership_period_id' => (int) $data['membership_period_id'],
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
        if ($newTypeId !== (int) ($before['member_type_id'] ?? 0)) {
            $newType = $this->db->fetch('SELECT price FROM member_types WHERE id = :id', ['id' => $newTypeId]);
            if ($newType) {
                // Move the open balance by the price difference, so a type change updates the fee
                // due without touching the amount already paid.
                $delta = (float) $newType['price'] - (float) ($before['type_price'] ?? 0);
                $updateData['balance_due'] = max(0, (float) ($before['balance_due'] ?? 0) + $delta);
            }
        }
        $stored = $this->db->updateVersioned('members', $updateData, 'id', $id, $force ? 0 : $expected);
        if (!$stored) {
            // Loss of race between check and write (or record disappeared in the meantime).
            return [
                'ok' => false,
                'conflict' => true,
                'current_version' => $this->versions->current('member', $id) ?? 0,
                'editor' => $this->versions->lastEditor('member', $id),
                'errors' => [],
            ];
        }
        $this->syncAdmittedAt($id, (string) ($before['status'] ?? ''), (string) $data['status'], $before['admitted_at'] ?? null);
        $this->saveFieldValues($id, $fieldData);
        $after = $this->find($id);
        $this->audit->log('member.updated', 'member', (string) $id, $before, $after, $ip);
        $this->linkCounterparties($id, $ip);
        $this->plugins->fire('member.updated', $before, $after);
        return ['ok' => true];
    }

    /**
     * A member whose name is already a free-text counterparty: the existing movements switch from
     * the generic supplier to the member card at once. Best effort — a failure here must never
     * break the member save (the periodic maintenance job retries it).
     */
    private function linkCounterparties(int $memberId, string $ip): void
    {
        try {
            if (function_exists('component_enabled') && !component_enabled('treasury')) {
                return;
            }
            $this->treasury->linkCounterpartiesForMember($memberId, $ip);
        } catch (\Throwable) {
            // Convenience only: the member is saved anyway.
        }
    }

    public function delete(int $id, string $ip): bool
    {
        $before = $this->find($id);
        if (!$before) {
            return false;
        }
        // Free-text movements linked to the member keep the name in the counterparty column:
        // the FK then sets member_id to NULL, but the register must not show “no counterparty”.
        $fields = is_array($before['fields'] ?? null) ? $before['fields'] : [];
        $label = trim((string) ($fields['last_name'] ?? '') . ' ' . (string) ($fields['first_name'] ?? ''));
        if ($label === '') {
            $label = trim((string) ($before['member_number'] ?? ''));
        }
        if ($label !== '') {
            $this->db->query(
                'UPDATE treasury_movements SET beneficiary = :name
                 WHERE member_id = :id AND (beneficiary IS NULL OR TRIM(beneficiary) = \'\')',
                ['name' => mb_substr(mb_ucfirst($label), 0, 190), 'id' => $id]
            );
        }
        $this->deleteMemberPhoto($id, (string) ($before['fields']['photo'] ?? ''));
        $this->db->query('DELETE FROM members WHERE id = :id', ['id' => $id]);
        $this->audit->log('member.deleted', 'member', (string) $id, $before, null, $ip);
        $this->plugins->fire('member.deleted', $id);
        return true;
    }

    /**
     * Title-case first_name / last_name (each word, hyphens, apostrophes).
     *
     * @param array<string,mixed> $fieldData
     * @return array<string,mixed>
     */
    private function normalizePersonNameFields(array $fieldData): array
    {
        foreach (['first_name', 'last_name'] as $key) {
            if (!array_key_exists($key, $fieldData) || !is_string($fieldData[$key])) {
                continue;
            }
            $fieldData[$key] = person_name_case($fieldData[$key]);
        }

        return $fieldData;
    }

    /** @return array<string,string> */
    private function validateFields(array $fieldData): array
    {
        $errors = [];
        $gdprEnabled = $this->isGdprEnabled();
        foreach ($this->fieldDefinitions(true) as $def) {
            $key = (string) ($def['key'] ?? '');
            $type = \Socly\Support\MemberFieldTypes::resolve(
                (string) ($def['field_type'] ?? 'text'),
                $key
            );
            if ($type === \Socly\Support\MemberFieldTypes::PHOTO) {
                continue;
            }
            // Privacy acknowledgement is collected only when GDPR features are on.
            if ($key === 'privacy_ack' && !$gdprEnabled) {
                continue;
            }

            $value = $fieldData[$key] ?? null;
            $required = (int) ($def['is_required'] ?? 0) === 1;

            if ($type === \Socly\Support\MemberFieldTypes::CHECKBOX) {
                $checked = $value === true || $value === 1 || $value === '1' || $value === 'on' || $value === 'yes';
                $value = $checked ? '1' : null;
                if (!$required) {
                    continue;
                }
                $rule = 'accepted';
            } else {
                if (is_string($value)) {
                    $value = trim($value);
                    if ($value === '') {
                        $value = null;
                    }
                }
                $rule = \Socly\Support\MemberFieldTypes::validationRule($type, $required, $key);
            }

            if (!$this->validator->validate([$key => $value], [$key => $rule])) {
                $label = localized($def['label_json'] ?? $key);
                if ($label === '') {
                    $label = $key;
                }
                $errors[$key] = $label . ': ' . $this->validator->firstErrors()[$key];
            }
        }
        return $errors;
    }

    /**
     * Reject incoherent Italian city / postcode / province on member forms.
     *
     * @param array<string,mixed> $fieldData
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    private function geoAddressFieldErrors(array $fieldData, array $data = []): array
    {
        $foreign = trim((string) ($data['address_foreign'] ?? $fieldData['address_foreign'] ?? '')) === '1';
        if ($foreign) {
            return [];
        }
        $city = trim((string) ($fieldData['city'] ?? ''));
        if ($city === '') {
            return [];
        }
        $postal = trim((string) ($fieldData['postal_code'] ?? ''));
        $province = trim((string) ($fieldData['province'] ?? ''));
        $check = app(GeoService::class)->validateItalianAddressTriplet($city, $postal, $province);
        if (!empty($check['ok'])) {
            return [];
        }
        if (($check['error'] ?? '') === 'cap_mismatch') {
            return [
                'postal_code' => __('members.geo_cap_city_mismatch', [
                    'city' => $city,
                    'cap' => $postal,
                ]),
            ];
        }
        return [
            'province' => __('members.geo_province_city_mismatch', [
                'city' => $city,
                'province' => $province,
                'expected' => (string) ($check['expected_province'] ?? ''),
            ]),
        ];
    }

    public function isGdprEnabled(): bool
    {
        try {
            return (string) app(SettingsService::class)->get('gdpr.enabled', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Prevent duplicate identity (legacy: name+surname+dob). Soft-check on enabled identity fields.
     * @return array<string,string>
     */
    private function duplicateIdentityErrors(array $fieldData, ?int $ignoreMemberId = null): array
    {
        $first = trim((string) ($fieldData['first_name'] ?? ''));
        $last = trim((string) ($fieldData['last_name'] ?? ''));
        $dob = trim((string) ($fieldData['birth_date'] ?? ''));
        $cf = strtoupper(trim((string) ($fieldData['fiscal_code'] ?? '')));

        if ($cf !== '') {
            $sql = 'SELECT m.id FROM members m
                    INNER JOIN member_field_values v ON v.member_id = m.id
                    INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = \'fiscal_code\'
                    WHERE UPPER(TRIM(v.value)) = :cf';
            $params = ['cf' => $cf];
            if ($ignoreMemberId) {
                $sql .= ' AND m.id <> :id';
                $params['id'] = $ignoreMemberId;
            }
            if ($this->db->fetch($sql . ' LIMIT 1', $params)) {
                return ['fiscal_code' => __('validation.unique')];
            }
        }

        if ($first === '' || $last === '' || $dob === '') {
            return [];
        }

        $sql = 'SELECT m.id
                FROM members m
                INNER JOIN member_field_values vf ON vf.member_id = m.id
                INNER JOIN member_field_definitions df ON df.id = vf.field_definition_id AND df.`key` = \'first_name\'
                INNER JOIN member_field_values vl ON vl.member_id = m.id
                INNER JOIN member_field_definitions dl ON dl.id = vl.field_definition_id AND dl.`key` = \'last_name\'
                INNER JOIN member_field_values vd ON vd.member_id = m.id
                INNER JOIN member_field_definitions dd ON dd.id = vd.field_definition_id AND dd.`key` = \'birth_date\'
                WHERE LOWER(TRIM(vf.value)) = LOWER(:fn)
                  AND LOWER(TRIM(vl.value)) = LOWER(:ln)
                  AND vd.value = :dob';
        $params = ['fn' => $first, 'ln' => $last, 'dob' => $dob];
        if ($ignoreMemberId) {
            $sql .= ' AND m.id <> :id';
            $params['id'] = $ignoreMemberId;
        }
        if ($this->db->fetch($sql . ' LIMIT 1', $params)) {
            return ['first_name' => __('validation.duplicate_member')];
        }
        return [];
    }

    private function saveFieldValues(int $memberId, array $fieldData): void
    {
        foreach ($this->fieldDefinitions(false) as $def) {
            if ($def['field_type'] === 'checkbox') {
                $raw = $fieldData[$def['key']] ?? null;
                $value = ($raw === true || $raw === 1 || $raw === '1' || $raw === 'on' || $raw === 'yes') ? '1' : '0';
            } elseif (!array_key_exists($def['key'], $fieldData)) {
                continue;
            } else {
                $value = $fieldData[$def['key']];
                if (is_string($value)) {
                    $value = trim($value);
                    if ($value === '') {
                        $value = null;
                    }
                }
            }

            $existing = $this->db->fetch(
                'SELECT id FROM member_field_values WHERE member_id = :m AND field_definition_id = :f',
                ['m' => $memberId, 'f' => $def['id']]
            );
            if ($existing) {
                $this->db->update('member_field_values', ['value' => $value], 'id = :id', ['id' => $existing['id']]);
            } else {
                $this->db->insert('member_field_values', [
                    'member_id' => $memberId,
                    'field_definition_id' => $def['id'],
                    'value' => $value,
                ]);
            }
        }

        // Keep the statistics map complete without a CLI command: new or changed places are
        // geocoded right after the response has been flushed.
        GeoService::deferWarm([
            (string) ($fieldData['city'] ?? ''),
            (string) ($fieldData['birth_place'] ?? ''),
        ]);
    }

    /** @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file */
    private function validatePhotoUpload(array $file): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return __('validation.photo');
        }
        if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
            return __('validation.photo');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']) ?: '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return __('validation.photo');
        }
        return null;
    }

    /**
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file
     * @return array{ok:bool,path?:string,error?:string}
     */
    private function storeMemberPhoto(int $memberId, array $file, string $previous = ''): array
    {
        $error = $this->validatePhotoUpload($file);
        if ($error) {
            return ['ok' => false, 'error' => $error];
        }
        $actor = auth_user();
        $stored = $this->files->storeUpload($file, [
            'section' => 'members',
            'ref' => 'member:' . $memberId,
            'category' => 'other',
            'title' => __('members.profile_block_photo') . ' #' . $memberId,
            'actor_type' => 'operator',
            'actor_id' => is_array($actor) ? (int) ($actor['id'] ?? 0) : null,
            'actor_name' => is_array($actor) ? (string) ($actor['name'] ?? '') : '',
        ], '');
        if (empty($stored['ok'])) {
            return ['ok' => false, 'error' => (string) ($stored['error'] ?? __('validation.photo'))];
        }
        $relative = (string) $stored['path'];

        if ($previous !== '' && $previous !== $relative) {
            $this->deleteMemberPhoto($memberId, $previous);
        }

        return ['ok' => true, 'path' => $relative];
    }

    /**
     * The bytes stay in the central repository (another record may use them): only the link to
     * this member is released.
     */
    private function deleteMemberPhoto(int $memberId, string $relative): void
    {
        if ($relative === '' || str_contains($relative, '..')) {
            return;
        }
        $this->files->unlinkByPath(ltrim($relative, '/'), 'members', 'member:' . $memberId);
    }

    public function memberPhotoAbsolutePath(string $relative): ?string
    {
        return resolve_upload_absolute_path(ltrim($relative, '/'));
    }

    public function nextMemberNumber(): string
    {
        $row = $this->db->fetch('SELECT member_number FROM members ORDER BY id DESC LIMIT 1');
        if (!$row) {
            return '1';
        }
        if (preg_match('/(\d+)$/', $row['member_number'], $m)) {
            return (string) ((int) $m[1] + 1);
        }
        return $row['member_number'] . '-1';
    }

    public function dashboardStats(): array
    {
        return [
            'members_total' => (int) ($this->db->fetch('SELECT COUNT(*) c FROM members')['c'] ?? 0),
            'members_active' => (int) ($this->db->fetch("SELECT COUNT(*) c FROM members WHERE status = 'active'")['c'] ?? 0),
            'members_expired' => (int) ($this->db->fetch("SELECT COUNT(*) c FROM members WHERE status = 'expired'")['c'] ?? 0),
            'members_suspended' => (int) ($this->db->fetch("SELECT COUNT(*) c FROM members WHERE status = 'suspended'")['c'] ?? 0),
            'overdue_count' => (int) ($this->db->fetch('SELECT COUNT(*) c FROM members WHERE balance_due > 0')['c'] ?? 0),
            'members_settled' => (int) ($this->db->fetch('SELECT COUNT(*) c FROM members WHERE balance_due <= 0')['c'] ?? 0),
            'new_members_year' => (int) ($this->db->fetch(
                'SELECT COUNT(*) c FROM members WHERE YEAR(COALESCE(admitted_at, created_at)) = YEAR(CURDATE())'
            )['c'] ?? 0),
            'collected_year' => (float) ($this->db->fetch(
                'SELECT COALESCE(SUM(amount), 0) c FROM payments WHERE revoked_at IS NULL AND YEAR(created_at) = YEAR(CURDATE())'
            )['c'] ?? 0),
            'collected_month' => (float) ($this->db->fetch(
                'SELECT COALESCE(SUM(amount), 0) c FROM payments
                 WHERE revoked_at IS NULL AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())'
            )['c'] ?? 0),
            'charts' => $this->dashboardCharts(),
        ];
    }

    /**
     * Dashboard charts of the members tab: all the time series are bounded to the current exercise
     * (January → current month), the slices describe the archive as it is today.
     *
     * @return array{
     *   collections: array{labels: list<string>, values: list<float>},
     *   new_members: array{labels: list<string>, values: list<int>},
     *   by_type: array{labels: list<string>, values: list<int>},
     *   payment_standing: array{labels: list<string>, values: list<int>}
     * }
     */
    public function dashboardCharts(): array
    {
        $locale = auth_user()['locale'] ?? config('app.locale', 'it');
        $months = $this->currentYearMonthKeys();
        $yearFrom = sprintf('%04d-01-01', (int) date('Y'));
        $yearTo = sprintf('%04d-01-01', (int) date('Y') + 1);

        $paymentRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
             FROM payments
             WHERE revoked_at IS NULL
               AND created_at >= :year_from AND created_at < :year_to
             GROUP BY ym",
            ['year_from' => $yearFrom, 'year_to' => $yearTo]
        );
        $paymentsByMonth = [];
        foreach ($paymentRows as $row) {
            $paymentsByMonth[$row['ym']] = (float) $row['total'];
        }

        // Collections split by payment method (cash = cash, bank = bank, other): the bar chart stacks them so
        // each month shows how much came into each account.
        $methodRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, method, COALESCE(SUM(amount), 0) AS total
             FROM payments
             WHERE revoked_at IS NULL
               AND created_at >= :year_from AND created_at < :year_to
             GROUP BY ym, method",
            ['year_from' => $yearFrom, 'year_to' => $yearTo]
        );
        $methodByMonth = [];
        foreach ($methodRows as $row) {
            $method = (string) ($row['method'] ?? 'other');
            if (!in_array($method, ['cash', 'bank', 'other'], true)) {
                $method = 'other';
            }
            $methodByMonth[$method][(string) $row['ym']] = (float) $row['total'];
        }

        // First-note income still awaiting approval: shown in the chart only (grey segment),
        // never added to balances or totals.
        $pendingRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(movement_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
             FROM treasury_movements
             WHERE direction = 'income' AND approved_at IS NULL AND superseded_at IS NULL
               AND movement_date >= :year_from AND movement_date < :year_to
             GROUP BY ym",
            ['year_from' => $yearFrom, 'year_to' => $yearTo]
        );
        $pendingByMonth = [];
        foreach ($pendingRows as $row) {
            $pendingByMonth[(string) $row['ym']] = (float) $row['total'];
        }

        // Registration date (admitted_at) is the real join date: grouping imported members by
        // created_at would pile every historic member into the import month.
        $memberRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(COALESCE(admitted_at, created_at), '%Y-%m') AS ym, COUNT(*) AS total
             FROM members
             WHERE COALESCE(admitted_at, created_at) >= :year_from
               AND COALESCE(admitted_at, created_at) < :year_to
             GROUP BY ym",
            ['year_from' => $yearFrom, 'year_to' => $yearTo]
        );
        $membersByMonth = [];
        foreach ($memberRows as $row) {
            $membersByMonth[$row['ym']] = (int) $row['total'];
        }

        $collectionLabels = [];
        $collectionValues = [];
        $newMemberValues = [];
        foreach ($months as $ym) {
            $collectionLabels[] = $this->formatMonthLabel($ym, $locale);
            $collectionValues[] = round($paymentsByMonth[$ym] ?? 0.0, 2);
            $newMemberValues[] = $membersByMonth[$ym] ?? 0;
        }

        $typeRows = $this->db->fetchAll(
            'SELECT mt.name_json, COUNT(m.id) AS total
             FROM member_types mt
             LEFT JOIN members m ON m.member_type_id = mt.id
             GROUP BY mt.id, mt.name_json
             HAVING total > 0
             ORDER BY total DESC, mt.id ASC'
        );
        $typeLabels = [];
        $typeValues = [];
        foreach ($typeRows as $row) {
            $typeLabels[] = localized($row['name_json'], $locale);
            $typeValues[] = (int) $row['total'];
        }

        $settled = (int) ($this->db->fetch('SELECT COUNT(*) c FROM members WHERE balance_due <= 0')['c'] ?? 0);
        $overdue = (int) ($this->db->fetch('SELECT COUNT(*) c FROM members WHERE balance_due > 0')['c'] ?? 0);

        // Membership-card split: active, expired, revoked/disabled.
        $cardStats = $this->db->fetch(
            'SELECT SUM(CASE WHEN is_active = 1 AND (expires_on IS NULL OR expires_on >= CURDATE()) THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN is_active = 1 AND expires_on IS NOT NULL AND expires_on < CURDATE() THEN 1 ELSE 0 END) AS expired,
                    SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive
             FROM membership_cards'
        ) ?? [];

        return [
            'collections' => [
                'labels' => $collectionLabels,
                'values' => $collectionValues,
            ],
            'collections_by_method' => [
                'labels' => [
                    'cash' => __('payments.cash'),
                    'bank' => __('payments.bank'),
                    'other' => __('payments.other'),
                ],
                'series' => [
                    'cash' => array_map(
                        static fn (string $ym): float => round((float) ($methodByMonth['cash'][$ym] ?? 0), 2),
                        $months
                    ),
                    'bank' => array_map(
                        static fn (string $ym): float => round((float) ($methodByMonth['bank'][$ym] ?? 0), 2),
                        $months
                    ),
                    'other' => array_map(
                        static fn (string $ym): float => round((float) ($methodByMonth['other'][$ym] ?? 0), 2),
                        $months
                    ),
                ],
            ],
            'new_members' => [
                'labels' => $collectionLabels,
                'values' => $newMemberValues,
            ],
            'collections_pending' => [
                'labels' => $collectionLabels,
                'values' => array_map(
                    static fn (string $ym): float => round((float) ($pendingByMonth[$ym] ?? 0), 2),
                    $months
                ),
            ],
            'by_type' => [
                'labels' => $typeLabels,
                'values' => $typeValues,
            ],
            'payment_standing' => [
                'labels' => [
                    __('dashboard.chart_settled'),
                    __('dashboard.chart_overdue'),
                ],
                'values' => [$settled, $overdue],
            ],
            'cards_distribution' => [
                'labels' => [
                    __('statistics.card_active'),
                    __('statistics.card_expired'),
                    __('statistics.card_inactive'),
                ],
                'values' => [
                    (int) ($cardStats['active'] ?? 0),
                    (int) ($cardStats['expired'] ?? 0),
                    (int) ($cardStats['inactive'] ?? 0),
                ],
            ],
        ];
    }

    /**
     * Months of the current exercise, January → current month: the dashboard never mixes two years.
     *
     * @return list<string>
     */
    private function currentYearMonthKeys(): array
    {
        $keys = [];
        $year = (int) date('Y');
        $lastMonth = max(1, min(12, (int) date('n')));
        for ($month = 1; $month <= $lastMonth; $month++) {
            $keys[] = sprintf('%04d-%02d', $year, $month);
        }

        return $keys;
    }

    private function formatMonthLabel(string $ym, string $locale): string
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $ym . '-01');
        if (!$date) {
            return $ym;
        }
        $map = [
            'it' => 'it_IT',
            'de' => 'de_DE',
            'en' => 'en_GB',
        ];
        $intlLocale = $map[$locale] ?? 'it_IT';
        if (class_exists(\IntlDateFormatter::class)) {
            $formatter = new \IntlDateFormatter(
                $intlLocale,
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                null,
                null,
                'MMM'
            );
            $label = $formatter->format($date);
            if (is_string($label) && $label !== '') {
                return $label;
            }
        }
        return $date->format('M');
    }

    /** @return list<array{id:int,first_name:string,last_name:string,member_number:string}> */
    public function listForSelect(): array
    {
        return $this->db->fetchAll(
            "SELECT m.id, m.member_number,
                    COALESCE((
                        SELECT v.value FROM member_field_values v
                        INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = 'last_name'
                        WHERE v.member_id = m.id LIMIT 1
                    ), '') AS last_name,
                    COALESCE((
                        SELECT v.value FROM member_field_values v
                        INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = 'first_name'
                        WHERE v.member_id = m.id LIMIT 1
                    ), '') AS first_name
             FROM members m
             ORDER BY last_name ASC, first_name ASC, m.id ASC
             LIMIT 500"
        );
    }

    /** Previous/next member in the default list order (member number, then id). */
    public function adjacentMembers(int $id): array
    {
        $current = $this->db->fetch('SELECT id, member_number FROM members WHERE id = :id', ['id' => $id]);
        if ($current === null) {
            return ['prev' => null, 'next' => null];
        }
        $number = (string) ($current['member_number'] ?? '');
        $row = $this->db->fetch(
            'SELECT
                (SELECT m2.id FROM members m2
                 WHERE (CAST(m2.member_number AS UNSIGNED), m2.id) < (CAST(:num_prev AS UNSIGNED), :id_prev)
                 ORDER BY CAST(m2.member_number AS UNSIGNED) DESC, m2.id DESC LIMIT 1) AS prev_id,
                (SELECT m3.id FROM members m3
                 WHERE (CAST(m3.member_number AS UNSIGNED), m3.id) > (CAST(:num_next AS UNSIGNED), :id_next)
                 ORDER BY CAST(m3.member_number AS UNSIGNED) ASC, m3.id ASC LIMIT 1) AS next_id',
            [
                'num_prev' => $number,
                'id_prev' => $id,
                'num_next' => $number,
                'id_next' => $id,
            ]
        );
        return [
            'prev' => isset($row['prev_id']) ? (int) $row['prev_id'] : null,
            'next' => isset($row['next_id']) ? (int) $row['next_id'] : null,
        ];
    }

    /**
     * Members for org-chart assignment: everyone, active members first, with the position they
     * already hold (e.g. “President”) and a status suffix so a suspended member is visible
     * instead of silently missing from the list. Outstanding fees are a treasury matter and never
     * filter or flag the list here.
     *
     * @return list<array{id:int,member_number:string,first_name:string,last_name:string,display_name:string,current_roles:list<string>,eligible:bool}>
     */
    public function listForOrgSelect(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT m.id, m.member_number, m.status,
                    COALESCE((
                        SELECT v.value FROM member_field_values v
                        INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = 'last_name'
                        WHERE v.member_id = m.id LIMIT 1
                    ), '') AS last_name,
                    COALESCE((
                        SELECT v.value FROM member_field_values v
                        INNER JOIN member_field_definitions d ON d.id = v.field_definition_id AND d.`key` = 'first_name'
                        WHERE v.member_id = m.id LIMIT 1
                    ), '') AS first_name
             FROM members m
             ORDER BY (m.status = 'active') DESC, last_name ASC, first_name ASC, m.id ASC
             LIMIT 2000"
        );
        $rolesByMember = $this->orgRolesByMember();
        foreach ($rows as &$row) {
            $name = trim((string) (($row['last_name'] ?? '') . ' ' . ($row['first_name'] ?? '')));
            $num = trim((string) ($row['member_number'] ?? ''));
            $base = $name !== ''
                ? $name
                : ($num !== '' ? $num : '#' . (string) ($row['id'] ?? ''));
            $roles = $rolesByMember[(int) ($row['id'] ?? 0)] ?? [];
            $position = $roles !== [] ? implode(', ', $roles) : '';
            $isActive = (string) ($row['status'] ?? '') === 'active';
            // “Mario Rossi — President (legal representative) — inactive”: the role label can
            // already contain parentheses, so the em dash keeps the option readable.
            $parts = [$base];
            if ($position !== '') {
                $parts[] = $position;
            }
            if (!$isActive) {
                $parts[] = (string) __('org.option_inactive');
            }
            $row['display_name'] = implode(' — ', $parts);
            $row['current_roles'] = $roles;
            $row['eligible'] = $isActive;
        }
        unset($row);
        return $rows;
    }

    /**
     * Active positions held by each member in the org chart, ordered by role hierarchy so the
     * picker can show “President” before “Board member”.
     *
     * @return array<int,list<string>>
     */
    private function orgRolesByMember(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT p.member_id, r.label_key, r.custom_label
             FROM association_people p
             INNER JOIN association_roles r ON r.`key` = p.role_key
             WHERE p.is_active = 1 AND p.member_id IS NOT NULL AND p.member_id > 0
             ORDER BY r.hierarchy_level ASC, r.sort_order ASC, p.id ASC"
        );
        $out = [];
        foreach ($rows as $row) {
            $memberId = (int) ($row['member_id'] ?? 0);
            if ($memberId < 1) {
                continue;
            }
            $custom = trim((string) ($row['custom_label'] ?? ''));
            $labelKey = trim((string) ($row['label_key'] ?? ''));
            $label = $custom !== '' ? $custom : ($labelKey !== '' ? (string) __($labelKey) : '');
            if ($label === '' || in_array($label, $out[$memberId] ?? [], true)) {
                continue;
            }
            $out[$memberId][] = $label;
        }
        return $out;
    }

    /**
     * Active members grouped by membership type. The caller decides how many rows to load;
     * the org chart shows the first six and expands the rest on demand.
     *
     * @return list<array{id:int,name:string,count:int,members:list<array{id:int,name:string,number:string}>,more:int}>
     */
    public function membersByType(int $limitPerType = 6): array
    {
        $limitPerType = max(1, $limitPerType);
        $counts = [];
        foreach ($this->db->fetchAll(
            "SELECT member_type_id, COUNT(*) AS c FROM members WHERE status = 'active' GROUP BY member_type_id"
        ) as $row) {
            $counts[(int) ($row['member_type_id'] ?? 0)] = (int) ($row['c'] ?? 0);
        }
        $out = [];
        foreach ($this->types(true) as $type) {
            $typeId = (int) ($type['id'] ?? 0);
            $count = $counts[$typeId] ?? 0;
            if ($typeId < 1 || $count < 1) {
                continue;
            }
            $rows = $this->db->fetchAll(
                "SELECT m.id, m.member_number,
                        COALESCE(MAX(CASE WHEN d.`key` = 'first_name' THEN v.value END), '') AS first_name,
                        COALESCE(MAX(CASE WHEN d.`key` = 'last_name' THEN v.value END), '') AS last_name
                 FROM members m
                 LEFT JOIN member_field_values v ON v.member_id = m.id
                 LEFT JOIN member_field_definitions d ON d.id = v.field_definition_id
                 WHERE m.status = 'active' AND m.member_type_id = :tid
                 GROUP BY m.id, m.member_number
                 ORDER BY last_name ASC, first_name ASC, m.id ASC
                 LIMIT {$limitPerType}",
                ['tid' => $typeId]
            );
            $members = [];
            foreach ($rows as $row) {
                $first = trim((string) ($row['first_name'] ?? ''));
                $last = trim((string) ($row['last_name'] ?? ''));
                $name = trim($last . ' ' . $first);
                $number = trim((string) ($row['member_number'] ?? ''));
                $members[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'name' => $name !== '' ? $name : ($number !== '' ? $number : '—'),
                    'number' => $number,
                ];
            }
            $out[] = [
                'id' => $typeId,
                'name' => localized($type['name_json'] ?? null),
                'count' => $count,
                'members' => $members,
                'more' => max(0, $count - count($members)),
            ];
        }
        return $out;
    }

    /**
     * Member's membership card (number, issue, expiry, QR).
     *
     * @return array<string,mixed>|null
     */
    public function membershipCard(int $memberId): ?array
    {
        if ($memberId < 1) {
            return null;
        }
        try {
            $row = $this->db->fetch(
                'SELECT * FROM membership_cards WHERE member_id = :m ORDER BY is_active DESC, id DESC LIMIT 1',
                ['m' => $memberId]
            );
        } catch (\Throwable) {
            return null;
        }
        return $row === null ? null : $row;
    }

    /**
     * Org-chart eligibility: only the membership status matters. An open balance is a treasury
     * matter and must never block appointing someone to an association body.
     *
     * @return array{ok:bool,message?:string}
     */
    public function orgEligibility(int $memberId): array
    {
        if ($memberId < 1) {
            return ['ok' => false, 'message' => __('org.member_required')];
        }
        $member = $this->db->fetch(
            'SELECT id, status FROM members WHERE id = :id LIMIT 1',
            ['id' => $memberId]
        );
        if (!$member) {
            return ['ok' => false, 'message' => __('org.member_not_found')];
        }
        if ((string) ($member['status'] ?? '') !== 'active') {
            return ['ok' => false, 'message' => __('org.member_not_active')];
        }
        return ['ok' => true];
    }

    /**
     * Identity/residence snapshot from member record for org-chart forms.
     *
     * @return array<string, mixed>|null
     */
    public function orgPersonProfile(int $memberId): ?array
    {
        $member = $this->db->fetch(
            'SELECT m.id, m.status, m.balance_due FROM members m WHERE m.id = :id LIMIT 1',
            ['id' => $memberId]
        );
        if (!$member || (string) ($member['status'] ?? '') !== 'active') {
            return null;
        }
        $fields = $this->fieldValues($memberId);
        $pick = static fn (string $key): string => trim((string) ($fields[$key] ?? ''));
        $gender = strtoupper($pick('gender'));
        if ($gender !== 'M' && $gender !== 'F') {
            $gender = '';
        }
        return [
            'member_id' => $memberId,
            'first_name' => $pick('first_name'),
            'last_name' => $pick('last_name'),
            'fiscal_code' => strtoupper(preg_replace('/\s+/', '', $pick('fiscal_code')) ?? ''),
            'birth_date' => $pick('birth_date'),
            'gender' => $gender,
            'birth_place' => $pick('birth_place'),
            'email' => $pick('email'),
            'phone' => $pick('phone'),
            'city' => $pick('city'),
            'postal_code' => $pick('postal_code'),
            'address' => $pick('address'),
            'house_number' => $pick('house_number'),
        ];
    }
}
