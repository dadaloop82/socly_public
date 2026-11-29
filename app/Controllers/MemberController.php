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

use Socly\Core\Http\Request;
use Socly\Core\View;
use Socly\Services\ComponentService;
use Socly\Services\EnrollmentFormService;
use Socly\Services\EnrollmentService;
use Socly\Services\MailService;
use Socly\Services\VersionService;
use Socly\Services\MemberActionService;
use Socly\Services\MemberRegistryService;
use Socly\Services\MemberService;
use Socly\Services\PaymentService;
use Socly\Services\SettingsService;

final class MemberController extends BaseController
{
    /** Endless member list: five rows per batch, so the feed grows while scrolling. */
    private const MEMBERS_PER_PAGE = 5;

    public function __construct(
        View $view,
        private readonly MemberService $members,
        private readonly PaymentService $payments,
        private readonly SettingsService $settings,
        private readonly EnrollmentService $enrollment,
        private readonly ComponentService $components,
        private readonly EnrollmentFormService $enrollmentForms,
        private readonly MemberRegistryService $registry,
        private readonly MemberActionService $memberActions,
        private readonly MailService $mail,
        private readonly VersionService $versions
    ) {
        parent::__construct($view);
    }

    private function guardMembers(): void
    {
        require_component('members');
    }

    /** @return array{privacy:string,statute:string} */
    private function legalDocuments(): array
    {
        $decode = static function (mixed $raw): array {
            if (is_array($raw)) {
                return $raw;
            }
            $decoded = json_decode((string) $raw, true);
            return is_array($decoded) ? $decoded : ['it' => (string) $raw];
        };

        return [
            'privacy' => localized($decode($this->settings->get('legal.privacy', ''))),
            'statute' => localized($decode($this->settings->get('legal.statute', ''))),
        ];
    }

    public function index(Request $request): void
    {
        $this->guardMembers();
        $filters = $this->listFilters($request);
        $page = max(1, (int) $request->input('page', 1));
        $result = $this->members->search($filters, $page, self::MEMBERS_PER_PAGE);
        $this->render('members/index', [
            'title' => __('members.title'),
            'result' => $result,
            'filters' => $filters,
            'page' => $page,
            'types' => $this->members->types(),
            'hasAnyMembers' => $this->members->totalCount() > 0,
            'autofixCount' => ((int) ($result['issues_count'] ?? 0)) > 0 ? $this->members->autoFixableCount() : 0,
            'gdprEnabled' => $this->members->isGdprEnabled(),
            'summary' => $this->memberActions->listSummaryMetrics(),
            'mailReady' => $this->mail->isReady(),
        ]);
    }

    /**
     * Filters of the members list (search, status, type, payments, anomalies, new this year).
     *
     * Shared by the list and by “select all filtered”, so a bulk action works on exactly the rows
     * the operator was looking at — including the ones the endless feed has not painted yet.
     *
     * @return array<string,mixed>
     */
    private function listFilters(Request $request): array
    {
        return [
            'q' => (string) $request->input('q', ''),
            'status' => (string) $request->input('status', ''),
            'member_type_id' => $request->input('member_type_id', ''),
            'payment' => (string) $request->input('payment', ''),
            'sort' => (string) $request->input('sort', ''),
            'dir' => (string) $request->input('dir', ''),
            'issues' => $this->normalizeIssuesFilter((string) $request->input('issues', '')),
            // “New members this year”: the dashboard KPI links here.
            'joined' => (string) $request->input('joined', ''),
        ];
    }

    public function create(Request $request): void
    {
        $this->guardMembers();
        // Keep drafted input only when redisplaying after a failed store.
        if (empty($_SESSION['_flash']['errors'])) {
            $this->clearOld();
        }

        $this->render('members/form', [
            'title' => __('members.create'),
            'member' => null,
            'fields' => $this->members->fieldDefinitions(true),
            'formSteps' => $this->members->formSteps(),
            'types' => $this->members->types(true),
            'periods' => $this->members->periods(),
            'nextNumber' => $this->members->nextMemberNumber(),
            'payments' => [],
            'legal' => $this->legalDocuments(),
            'enrollmentMethod' => $this->enrollment->method(),
            'hasEnrollmentArtifact' => false,
            'treasuryEnabled' => $this->components->isEnabled('treasury'),
            'guardianCandidates' => $this->members->guardianPickerOptions(null),
        ]);
    }

    public function store(Request $request): void
    {
        $this->guardMembers();
        $data = $request->all();
        $fieldData = $data['fields'] ?? [];
        unset($fieldData['photo']);
        $this->rememberOld($data);
        $scan = $request->file('enrollment_scan');
        $requireScan = $this->enrollment->method() !== 'print_scan';
        $check = $this->enrollment->validateCreatePayload($data, $scan, $requireScan);
        if (!$check['ok']) {
            $this->flash('errors', $check['errors'] ?? []);
            redirect('/members/create');
        }
        $result = $this->members->create($data, $fieldData, $request->ip(), $request->nestedFile('fields', 'photo'));
        if (!$result['ok']) {
            $this->flash('errors', $result['errors']);
            redirect('/members/create');
        }
        $this->enrollment->storeArtifact((int) $result['id'], $data, $scan, $request->ip());
        $this->clearOld();
        if ($this->enrollment->method() === 'print_scan' && !$this->enrollment->hasArtifact((int) $result['id'])) {
            $this->flash('success', __('members.enrollment_created_print'));
        } elseif ($this->enrollment->method() === 'none') {
            $this->flash('success', __('members.enrollment_created_optional'));
        } else {
            $this->flash('success', __('members.created'));
        }
        redirect('/members/' . $result['id']);
    }

    public function sendEnrollmentOtp(Request $request): void
    {
        $this->guardMembers();
        $email = (string) $request->input('email', '');
        $result = $this->enrollment->sendOtp($email, $request->ip());
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($result['ok'] ? 200 : 422);
        echo json_encode($result);
    }

    public function show(Request $request, string $id): void
    {
        $this->guardMembers();
        $member = $this->members->find((int) $id);
        if (!$member) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $this->render('members/show', [
            'title' => __('members.scheda'),
            'member' => $member,
            'fieldDefs' => $this->members->fieldDefinitions(true),
            'payments' => $this->payments->forMember((int) $id),
            'card' => $this->members->membershipCard((int) $id),
            'enrollmentMethod' => $this->enrollment->method(),
            'enrollmentArtifact' => $this->enrollment->latestArtifact((int) $id),
            'needsGuardian' => $this->members->memberNeedsGuardian($member),
            'autoFixPlan' => $this->members->autoFixPlan($member),
            'adjacentMembers' => $this->members->adjacentMembers((int) $id),
        ]);
    }

    /** Fill the missing fields the system can derive (e.g. fiscal code from complete data). */
    public function autoFix(Request $request, string $id): void
    {
        $this->guardMembers();
        if (!can('members.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $member = $this->members->find((int) $id);
        if (!$member) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $result = $this->members->autoFixProfile((int) $id, $request->ip());
        if (!empty($result['ok'])) {
            $this->flash('success', __('members.autofix_success', [
                'fields' => implode(', ', array_map(static fn ($v): string => (string) $v, $result['fixed'])),
            ]));
        } else {
            $errors = $result['errors'] !== [] ? $result['errors'] : [__('members.autofix_unavailable')];
            $this->flash('errors', array_values(array_map(static fn ($v): string => (string) $v, $errors)));
        }
        redirect('/members/' . (int) $id);
    }

    /** Run the automatic fix on every member with missing mandatory data (no invented values). */
    public function autoFixAll(Request $request): void
    {
        $this->guardMembers();
        if (!can('members.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $result = $this->members->autoFixAllMissing($request->ip());
        $fixed = (int) ($result['fixed'] ?? 0);
        $unfixable = (int) ($result['skipped'] ?? 0) + (int) ($result['failed'] ?? 0);
        if ($fixed > 0) {
            $this->flash('success', __('members.autofix_all_success', [
                'fixed' => (string) $fixed,
                'scanned' => (string) (int) ($result['scanned'] ?? 0),
                'skipped' => (string) $unfixable,
            ]));
        } else {
            $this->flash('errors', [__('members.autofix_all_none')]);
        }
        redirect('/members?issues=1');
    }

    public function edit(Request $request, string $id): void
    {
        $this->guardMembers();
        $member = $this->members->find((int) $id);
        if (!$member) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        // Don't reuse create/other form drafts when opening an edit screen.
        if (empty($_SESSION['_flash']['errors'])) {
            $this->clearOld();
        }
        $conflictVersion = (int) $request->input('v', 0);
        $conflictActive = (string) $request->input('conflict', '') !== '' && $conflictVersion > 0;
        $conflict = null;
        if ($conflictActive) {
            $editor = $this->versions->lastEditor('member', (int) $id);
            $conflict = [
                'user' => $editor['name'],
                'at' => $editor['at'],
                'current' => $conflictVersion,
                'reload_url' => url('/members/' . (int) $id . '/edit'),
            ];
        }
        $this->render('members/form', [
            'title' => __('members.edit'),
            'member' => $member,
            'memberVersion' => $conflictActive ? $conflictVersion : (int) ($member['row_version'] ?? 0),
            'memberConflict' => $conflict,
            'fields' => $this->members->fieldDefinitions(true),
            'formSteps' => $this->members->formSteps(),
            'types' => $this->members->types(),
            'periods' => $this->members->periods(),
            'nextNumber' => $member['member_number'],
            'payments' => $this->payments->forMember((int) $id),
            'legal' => $this->legalDocuments(),
            'enrollmentMethod' => $this->enrollment->method(),
            'hasEnrollmentArtifact' => $this->enrollment->hasArtifact((int) $id),
            'treasuryEnabled' => $this->components->isEnabled('treasury'),
            'guardianCandidates' => $this->members->guardianPickerOptions((int) $id),
            'card' => $this->members->membershipCard((int) $id),
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $this->guardMembers();
        $data = $request->all();
        $fieldData = $data['fields'] ?? [];
        unset($fieldData['photo']);
        $this->rememberOld($data);
        $memberId = (int) $id;
        $needsEnrollment = $this->enrollment->enrollmentRequired()
            && !$this->enrollment->hasArtifact($memberId);
        $scan = $request->file('enrollment_scan');
        if ($needsEnrollment) {
            $check = $this->enrollment->validateCreatePayload($data, $scan);
            if (!$check['ok']) {
                $this->flash('errors', $check['errors'] ?? []);
                redirect('/members/' . $id . '/edit');
            }
        }
        $result = $this->members->update(
            $memberId,
            $data,
            $fieldData,
            $request->ip(),
            $request->nestedFile('fields', 'photo'),
            (int) ($data['row_version'] ?? 0),
            !empty($data['force'])
        );
        if (!$result['ok']) {
            if (!empty($result['conflict'])) {
                // Concurrency: no writing, the form reopens with the data entered and the warning.
                $this->flash('errors', ['concurrency' => __('concurrency.conflict_flash', [
                    'user' => (string) ($result['editor']['name'] ?? ''),
                    'at' => (string) ($result['editor']['at'] ?? ''),
                ])]);
                redirect('/members/' . $id . '/edit?conflict=1&v=' . (int) ($result['current_version'] ?? 0));
            }
            $this->flash('errors', $result['errors']);
            redirect('/members/' . $id . '/edit');
        }
        if ($needsEnrollment) {
            $this->enrollment->storeArtifact($memberId, $data, $scan, $request->ip());
        }
        $this->clearOld();
        $this->flash('success', __('members.updated'));
        redirect('/members/' . $id);
    }

    public function photo(Request $request, string $id): void
    {
        $this->guardMembers();
        $member = $this->members->find((int) $id);
        if (!$member) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $relative = (string) ($member['fields']['photo'] ?? $member['photo_path'] ?? '');
        $absolute = $this->members->memberPhotoAbsolutePath($relative);
        if (!$absolute) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $mime = mime_content_type($absolute) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($absolute));
        header('Cache-Control: private, max-age=3600');
        readfile($absolute);
    }

    public function enrollmentArtifact(Request $request, string $id): void
    {
        $this->guardMembers();
        $artifact = $this->enrollment->latestArtifact((int) $id);
        if (!$artifact) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $absolute = $this->enrollment->absoluteArtifactPath(
            isset($artifact['storage_path']) ? (string) $artifact['storage_path'] : null
        );
        if (!$absolute) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $mime = mime_content_type($absolute) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($absolute));
        header('Cache-Control: private, max-age=3600');
        readfile($absolute);
    }

    public function enrollmentForm(Request $request, string $id): void
    {
        $this->guardMembers();
        $context = $this->enrollmentForms->build((int) $id);
        if (!$context) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        echo $this->view->render('members/enrollment_form_print', $context, null);
    }

    public function uploadEnrollmentScan(Request $request, string $id): void
    {
        $this->guardMembers();
        if (!can('members.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $memberId = (int) $id;
        if ($this->members->find($memberId) === null) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $result = $this->enrollment->storeLateScan($memberId, $request->file('enrollment_scan'), $request->ip());
        if (!empty($result['ok'])) {
            $this->flash('success', __('members.enrollment_upload_ok'));
        } else {
            $this->flash('errors', ['enrollment_scan' => (string) ($result['error'] ?? __('members.enrollment_upload_fail'))]);
        }
        redirect('/members/' . $memberId);
    }

    public function destroy(Request $request, string $id): void
    {
        $this->guardMembers();
        $this->members->delete((int) $id, $request->ip());
        $this->flash('success', __('members.deleted'));
        redirect('/members');
    }

    public function storePayment(Request $request, string $id): void
    {
        $this->guardMembers();
        $result = $this->payments->record((int) $id, $request->all(), $request->ip());
        $redirect = local_url_path(trim((string) $request->input('redirect', '')), '/members/' . $id);
        if (!$result['ok']) {
            $this->flash('errors', $result['errors']);
        } else {
            $this->flash('success', __('payments.recorded'));
        }
        if (str_starts_with($redirect, '/members')) {
            redirect($redirect);
        }
        redirect('/members/' . $id);
    }

    public function registerPaymentMovement(Request $request, string $id, string $paymentId): void
    {
        $this->guardMembers();
        $result = $this->payments->registerTreasuryForPayment((int) $id, (int) $paymentId, $request->ip());
        if ($result['ok']) {
            $this->flash('success', $result['message']);
        } else {
            $this->flash('errors', ['payment' => $result['message']]);
        }
        redirect('/members/' . (int) $id . '#payments');
    }

    public function deletePaymentMovement(Request $request, string $id, string $paymentId): void
    {
        $this->guardMembers();
        $result = $this->payments->deleteTreasuryForPayment((int) $id, (int) $paymentId, $request->ip());
        if ($result['ok']) {
            $this->flash('success', $result['message']);
        } else {
            $this->flash('errors', ['payment' => $result['message']]);
        }
        redirect('/members/' . (int) $id . '#payments');
    }

    public function revokePayment(Request $request, string $id, string $paymentId): void
    {
        $this->guardMembers();
        $result = $this->payments->revoke((int) $id, (int) $paymentId, $request->ip());
        if ($result['ok']) {
            $this->flash('success', $result['message']);
        } else {
            $this->flash('errors', ['payment' => $result['message']]);
        }
        redirect('/members/' . (int) $id . '#payments');
    }

    /** “Già incassato”: money already in the bank statement, no cash-book movement needed. */
    public function acknowledgePaymentCashbook(Request $request, string $id, string $paymentId): void
    {
        $this->guardMembers();
        $result = $this->payments->acknowledgeCashbook((int) $id, (int) $paymentId, $request->ip());
        if ($result['ok']) {
            $this->flash('success', $result['message']);
        } else {
            $this->flash('errors', ['payment' => $result['message']]);
        }
        redirect('/members/' . (int) $id . '#payments');
    }

    /** Undo “Già incassato”: the payment returns to the cash-book anomaly. */
    public function revertPaymentCashbook(Request $request, string $id, string $paymentId): void
    {
        $this->guardMembers();
        $result = $this->payments->revertCashbookAcknowledgement((int) $id, (int) $paymentId, $request->ip());
        if ($result['ok']) {
            $this->flash('success', $result['message']);
        } else {
            $this->flash('errors', ['payment' => $result['message']]);
        }
        redirect('/members/' . (int) $id . '#payments');
    }

    public function remindPayment(Request $request, string $id): void
    {
        $this->guardMembers();
        $redirect = trim((string) $request->input('redirect', '/members'));
        $result = $this->memberActions->sendPaymentReminder((int) $id, $request->ip());
        if (!$result['ok']) {
            $this->flash('errors', ['reminder' => (string) ($result['error'] ?? __('mail.send_failed'))]);
        } else {
            $this->flash('success', __('members.remind_sent'));
        }
        redirect($redirect !== '' ? $redirect : '/members');
    }

    public function bulk(Request $request): void
    {
        $this->guardMembers();
        $action = (string) $request->input('action', '');
        $ids = $request->input('member_ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        // “Select all” on a list that is still loading: the browser only knows the rows it has
        // already painted, so the server resolves every member matching the current filters via
        // the very same search the list uses.
        if ((string) $request->input('select_all', '') === '1') {
            // An explicit “all filtered” action can touch far more members than one page (e-mails,
            // renewals, deletions): give the loop the time to finish instead of stopping half-way.
            @set_time_limit(300);
            $search = $this->members->search($this->listFilters($request), 1, 100000);
            $ids = array_map(
                static fn (array $member): int => (int) ($member['id'] ?? 0),
                is_array($search['items'] ?? null) ? $search['items'] : []
            );
        }
        $redirect = trim((string) $request->input('redirect', '/members'));
        $result = $this->memberActions->bulk($action, $ids, $request->all(), $request->ip());
        if (!$result['ok']) {
            $this->flash('errors', $result['errors'] ?? ['bulk' => __('validation.required')]);
        } else {
            $processed = (int) ($result['processed'] ?? 0);
            $skipped = (int) ($result['skipped'] ?? 0);
            $this->flash('success', __('members.bulk_done', ['processed' => (string) $processed, 'skipped' => (string) $skipped]));
        }
        redirect($redirect !== '' ? $redirect : '/members');
    }

    public function export(Request $request): void
    {
        $this->guardMembers();
        $filters = [
            'q' => (string) $request->input('q', ''),
            'status' => (string) $request->input('status', ''),
            'member_type_id' => $request->input('member_type_id', ''),
            'payment' => (string) $request->input('payment', ''),
            'sort' => (string) $request->input('sort', ''),
            'dir' => (string) $request->input('dir', ''),
        ];
        $result = $this->members->search($filters, 1, 100000);
        $defs = $this->members->fieldDefinitions(true);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="members-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        $headers = ['member_number', 'status', 'type', 'period', 'balance_due', 'payment_status', 'notes'];
        foreach ($defs as $def) {
            $headers[] = $def['key'];
        }
        fputcsv($out, $headers);
        foreach ($result['items'] as $item) {
            $row = [
                $item['member_number'],
                $item['status'],
                localized($item['type_name_json']),
                $item['period_label'],
                $item['balance_due'],
                $item['payment_status'],
                $item['notes'],
            ];
            foreach ($defs as $def) {
                $row[] = $item['fields'][$def['key']] ?? '';
            }
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    public function exportRegistry(Request $request): void
    {
        $this->guardMembers();
        // One SVG QR per member: allow the page to finish on large registries.
        @set_time_limit(120);
        $filters = [
            'q' => (string) $request->input('q', ''),
            'status' => (string) $request->input('status', ''),
            'member_type_id' => $request->input('member_type_id', ''),
            'payment' => (string) $request->input('payment', ''),
        ];
        $context = $this->registry->build($filters);
        if (!$context) {
            $this->flash('errors', ['registry' => __('members.registry_empty')]);
            redirect('/members');
        }
        echo $this->view->render('members/registry_print', $context, null);
    }

    /**
     * Whitelist for the member-list anomaly filter.
     * Legacy links (`issues=1`) keep working and mean “any anomaly”.
     */
    private function normalizeIssuesFilter(string $value): string
    {
        if ($value === '1') {
            return 'any';
        }

        return in_array($value, ['any', 'data', 'payment'], true) ? $value : '';
    }
}
