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

use Socly\Controllers\AddonController;
use Socly\Controllers\AuditController;
use Socly\Controllers\AuthController;
use Socly\Controllers\BrandingController;
use Socly\Controllers\BudgetController;
use Socly\Controllers\BudgetForecastController;
use Socly\Controllers\RendicontoController;
use Socly\Controllers\DashboardController;
use Socly\Controllers\DeadlinesController;
use Socly\Controllers\DocumentsController;
use Socly\Controllers\FilesController;
use Socly\Controllers\InstallController;
use Socly\Controllers\MemberController;
use Socly\Controllers\MemberImportController;
use Socly\Controllers\OrgController;
use Socly\Controllers\ApiController;
use Socly\Controllers\PluginController;
use Socly\Controllers\PresenceController;
use Socly\Controllers\PauseGameController;
use Socly\Controllers\FreshnessController;
use Socly\Controllers\SessionController;
use Socly\Controllers\SettingsController;
use Socly\Controllers\SetupController;
use Socly\Controllers\StatisticsController;
use Socly\Controllers\TreasuryController;
use Socly\Controllers\TreasuryCsvController;
use Socly\Controllers\UpdateController;
use Socly\Controllers\UserController;
use Socly\Controllers\WidgetController;
use Socly\Core\Http\Router;
use Socly\Controllers\I18nController;

/** @var Router $router */
$router = $router ?? null;

$router->get('/', function () {
    if (!app()->isInstalled()) {
        redirect('/install');
    }
    try {
        $setup = app(\Socly\Services\SetupService::class);
        if (!$setup->isComplete()) {
            // First-run (no association Admin yet): login with “Continue setup”.
            if ($setup->allowsAnonymousSetup()) {
                // Stand-alone (desktop) edition: one operator on the machine, the wizard opens
                // directly instead of a login page with a “resume setup” button.
                redirect(is_desktop_edition() ? '/setup' : '/login');
            }
            // Config started / Admin exists but still incomplete → finish the wizard.
            if (auth_user() && $setup->isAdmin()) {
                redirect('/setup');
            }
            // Guest: login first; AuthController then sends admins to /setup.
            redirect('/login');
        }
    } catch (\Throwable) {
    }
    if (!auth_user()) {
        redirect('/login');
    }
    redirect('/dashboard');
}, null, ['mw.locale', 'mw.install']);

$router->get('/install', [InstallController::class, 'index'], null, ['mw.locale', 'mw.install']);
$router->post('/install', [InstallController::class, 'save'], null, ['mw.locale', 'mw.install', 'mw.csrf']);

// Legacy paths seen in old bookmarks and in pages cached by a previous layout: answer with a
// redirect instead of a 404 (and an “http.not_found” anomaly) on every load.
$router->get('/admin', static function (): void {
    redirect(auth_user() ? '/dashboard' : '/login');
}, null, ['mw.locale', 'mw.install']);
$router->get('/admin/', static function (): void {
    redirect(auth_user() ? '/dashboard' : '/login');
}, null, ['mw.locale', 'mw.install']);
$router->get('/assets/app.css', static function (): void {
    redirect('/assets/css/app.css');
}, null, ['mw.locale', 'mw.install']);
$router->get('/assets/app.js', static function (): void {
    redirect('/assets/js/app.js');
}, null, ['mw.locale', 'mw.install']);

$router->get('/login', [AuthController::class, 'showLogin'], null, ['mw.locale', 'mw.install', 'mw.guest']);
$router->post('/login', [AuthController::class, 'login'], null, ['mw.locale', 'mw.install', 'mw.guest', 'mw.csrf']);
$router->post('/login/greeting', [AuthController::class, 'loginGreeting'], null, ['mw.locale', 'mw.install', 'mw.guest', 'mw.csrf']);
$privateRoutes = code_path('bootstrap/routes_private.php');
if (is_file($privateRoutes)) {
    require $privateRoutes;
}
$router->post('/logout', [AuthController::class, 'logout'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/session/ping', [SessionController::class, 'ping'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/resource-busy/status', [SessionController::class, 'resourceBusyStatus'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/presence/state', [PresenceController::class, 'state'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/pause-game/score', [PauseGameController::class, 'state'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/pause-game/score', [PauseGameController::class, 'save'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/freshness', [FreshnessController::class, 'state'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/password/forgot', [AuthController::class, 'showForgot'], null, ['mw.locale', 'mw.install', 'mw.guest']);
$router->post('/password/forgot', [AuthController::class, 'sendForgot'], null, ['mw.locale', 'mw.install', 'mw.guest', 'mw.csrf']);
$router->get('/password/reset', [AuthController::class, 'showReset'], null, ['mw.locale', 'mw.install', 'mw.guest']);
$router->post('/password/reset', [AuthController::class, 'reset'], null, ['mw.locale', 'mw.install', 'mw.guest', 'mw.csrf']);

$router->get('/setup', [SetupController::class, 'index'], null, ['mw.locale', 'mw.install', 'mw.setup_open']);
$router->post('/setup/greet', [SetupController::class, 'greet'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/thanks', [SetupController::class, 'thanks'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/discard', [SetupController::class, 'discard'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/exit', [SetupController::class, 'exitSetup'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/scrape', [SetupController::class, 'scrape'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/runts-lookup', [SetupController::class, 'lookupRunts'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->get('/setup/runts-legal-prefill-status', [SetupController::class, 'runtsLegalPrefillStatus'], null, ['mw.locale', 'mw.install', 'mw.setup_open']);
$router->get('/setup/runts-document/{id}', [SetupController::class, 'viewRuntsDocument'], null, ['mw.locale', 'mw.install', 'mw.setup_open']);
$router->post('/setup/mail/discover', [SetupController::class, 'discoverMail'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/mail/test', [SetupController::class, 'testMail'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/fields/autosave', [SetupController::class, 'autosaveFields'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/logo', [SetupController::class, 'uploadLogo'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup/legal-pdf', [SetupController::class, 'extractLegalPdf'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);
$router->post('/setup', [SetupController::class, 'save'], null, ['mw.locale', 'mw.install', 'mw.setup_open', 'mw.csrf']);

$router->post('/api/widgets/layout', [WidgetController::class, 'save'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->post('/updates/install', [UpdateController::class, 'install'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/api/updates/check', [UpdateController::class, 'check'], null, ['mw.locale', 'mw.install']);
$router->get('/api/updates/progress', [UpdateController::class, 'progress'], null, ['mw.locale', 'mw.install', 'mw.auth']);

$router->get('/dashboard', [DashboardController::class, 'index'], 'dashboard.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/statistics', [StatisticsController::class, 'index'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);

$router->get('/api/geo/cities', [ApiController::class, 'cities'], null, ['mw.locale', 'mw.install', 'mw.setup_or_auth']);
$router->get('/api/geo/addresses', [ApiController::class, 'addresses'], null, ['mw.locale', 'mw.install', 'mw.setup_or_auth']);
$router->get('/api/geo/cap', [ApiController::class, 'cap'], null, ['mw.locale', 'mw.install', 'mw.setup_or_auth']);
$router->get('/api/geo/provinces', [ApiController::class, 'provinces'], null, ['mw.locale', 'mw.install', 'mw.setup_or_auth']);
$router->post('/api/fiscal-code', [ApiController::class, 'fiscalCode'], null, ['mw.locale', 'mw.install', 'mw.setup_or_auth', 'mw.csrf']);
$router->post('/api/translate', [ApiController::class, 'translate'], null, ['mw.locale', 'mw.install', 'mw.setup_or_auth', 'mw.csrf']);
$router->post('/api/report-problem', [ApiController::class, 'reportProblem'], null, ['mw.locale', 'mw.install', 'mw.csrf']);
$router->get('/i18n/messages', [I18nController::class, 'messages'], null, ['mw.locale', 'mw.install']);
$router->get('/branding/logo', [BrandingController::class, 'logo'], null, ['mw.locale', 'mw.install']);
$router->get('/branding/favicon', [BrandingController::class, 'favicon'], null, ['mw.locale', 'mw.install']);
// The conventional icon path, requested by crawlers and old clients even with <link rel="icon">.
$router->get('/favicon.ico', [BrandingController::class, 'favicon'], null, []);
$router->post('/settings/logo', [BrandingController::class, 'upload'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/members', [MemberController::class, 'index'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/export', [MemberController::class, 'export'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/export/registry', [MemberController::class, 'exportRegistry'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
// Import CSV: Registered before /members/{id} (the parameter would catch "import").
$router->get('/members/import', [MemberImportController::class, 'index'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/import/upload', [MemberImportController::class, 'upload'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/members/import/map', [MemberImportController::class, 'map'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/import/map', [MemberImportController::class, 'saveMap'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/members/import/preview', [MemberImportController::class, 'preview'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/import/references', [MemberImportController::class, 'references'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/import/commit', [MemberImportController::class, 'commit'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/members/import/report', [MemberImportController::class, 'report'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/import/errors', [MemberImportController::class, 'errorsCsv'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/import/header', [MemberImportController::class, 'header'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/import/cancel', [MemberImportController::class, 'cancel'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/members/create', [MemberController::class, 'create'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/bulk', [MemberController::class, 'bulk'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/autofix-all', [MemberController::class, 'autoFixAll'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members', [MemberController::class, 'store'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/enrollment/otp', [MemberController::class, 'sendEnrollmentOtp'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/members/{id}', [MemberController::class, 'show'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/{id}/photo', [MemberController::class, 'photo'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/{id}/enrollment', [MemberController::class, 'enrollmentArtifact'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/members/{id}/enrollment-form', [MemberController::class, 'enrollmentForm'], 'members.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/{id}/enrollment-scan', [MemberController::class, 'uploadEnrollmentScan'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/members/{id}/edit', [MemberController::class, 'edit'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/members/{id}', [MemberController::class, 'update'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/delete', [MemberController::class, 'destroy'], 'members.delete', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/payments', [MemberController::class, 'storePayment'], 'payments.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/payments/{paymentId}/treasury', [MemberController::class, 'registerPaymentMovement'], 'payments.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/payments/{paymentId}/treasury/delete', [MemberController::class, 'deletePaymentMovement'], 'payments.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/payments/{paymentId}/revoke', [MemberController::class, 'revokePayment'], 'payments.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/payments/{paymentId}/acknowledge', [MemberController::class, 'acknowledgePaymentCashbook'], 'payments.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/payments/{paymentId}/acknowledge/undo', [MemberController::class, 'revertPaymentCashbook'], 'payments.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/remind-payment', [MemberController::class, 'remindPayment'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/members/{id}/autofix', [MemberController::class, 'autoFix'], 'members.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/treasury', [TreasuryController::class, 'index'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/create', [TreasuryController::class, 'create'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/suppliers', [TreasuryController::class, 'suppliers'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
// “F24 e ritenute”: withholdings to pay and F24 already paid, opened by the button in the cash book.
$router->get('/treasury/f24', [TreasuryController::class, 'f24'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/treasury/f24/link', [TreasuryController::class, 'linkF24'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/f24/unlink', [TreasuryController::class, 'unlinkF24'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/suppliers/merge', [TreasuryController::class, 'mergeSuppliers'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// Link the counterparties that are members to their profile (name in any order).
$router->post('/treasury/suppliers/link-members', [TreasuryController::class, 'linkSupplierMembers'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// Movements of one counterparty in the “Gestione controparti” dialog (bare layout, read-only).
$router->get('/treasury/supplier-movements', [TreasuryController::class, 'supplierMovements'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
// Ledger drill-down behind any figure (`movements_url()`): same list inside the same dialog.
$router->get('/treasury/movements', [TreasuryController::class, 'ledgerMovements'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/loans', [TreasuryController::class, 'loans'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/deposits', [TreasuryController::class, 'deposits'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
// “Registra restituzione / rimborso”: search among the settlements already in the cash book, to
// associate an existing movement to an open loan instead of recording a second one (JSON).
$router->get('/treasury/loans/settlements', [TreasuryController::class, 'loanSettlements'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
// “Collega a prestito”: a settlement closes the chosen open loan (static paths, so they are not
// captured by POST /treasury/{id}).
$router->post('/treasury/loans/link', [TreasuryController::class, 'linkLoan'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/loans/unlink', [TreasuryController::class, 'unlinkLoan'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/treasury/accounts/balances', [TreasuryController::class, 'accountBalances'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/budget-items', [TreasuryController::class, 'budgetItemsForDate'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
// Bank-statement excerpts linked to a movement: readable with treasury.view, whatever the role's
// access to the document archive.
$router->get('/treasury/excerpt/{id}', [TreasuryController::class, 'statementExcerpt'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/treasury/bulk', [TreasuryController::class, 'bulk'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// “Verifica movimenti doppi”: keep one row of a duplicate group, delete the others.
$router->post('/treasury/duplicates/resolve', [TreasuryController::class, 'resolveDuplicates'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/{id}/approve', [TreasuryController::class, 'approve'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/health/dismiss', [TreasuryController::class, 'dismissHealthAlert'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/recurring/{id}/toggle', [TreasuryController::class, 'toggleRecurring'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/recurring/{id}/delete', [TreasuryController::class, 'deleteRecurring'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury', [TreasuryController::class, 'store'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// Static POST routes must precede POST /treasury/{id}: otherwise “similar” / “pattern” are
// captured as movement IDs and the AJAX panels never reach their controller.
$router->post('/treasury/similar', [TreasuryController::class, 'similar'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/similar/apply', [TreasuryController::class, 'applySimilar'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/similar/apply-form', [TreasuryController::class, 'applySimilarForm'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/pattern', [TreasuryController::class, 'pattern'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/pattern/ack', [TreasuryController::class, 'acknowledgePattern'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/treasury/{id}/attachment', [TreasuryController::class, 'attachment'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/{id}/edit', [TreasuryController::class, 'edit'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/{id}/copy', [TreasuryController::class, 'copy'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/treasury/{id}/delete', [TreasuryController::class, 'delete'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/{id}', [TreasuryController::class, 'update'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/budgets', [BudgetController::class, 'index'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/budgets', [BudgetController::class, 'store'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/budgets/annual/{year}/pdf', [BudgetController::class, 'annualPdf'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/budgets/{id}', [BudgetController::class, 'show'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/budgets/{id}', [BudgetController::class, 'save'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/approve', [BudgetController::class, 'approve'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/categories/rename', [BudgetController::class, 'renameCategory'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/treasury/export', [TreasuryCsvController::class, 'export'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/import', [TreasuryCsvController::class, 'index'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/import/template', [TreasuryCsvController::class, 'template'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/import/map', [TreasuryCsvController::class, 'map'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/treasury/import/header', [TreasuryCsvController::class, 'header'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/treasury/import/preview', [TreasuryCsvController::class, 'preview'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/import/normalize', [TreasuryCsvController::class, 'normalize'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/import/check', [TreasuryCsvController::class, 'check'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/treasury/import/normalize', [TreasuryCsvController::class, 'saveNormalize'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/treasury/import/report', [TreasuryCsvController::class, 'report'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/treasury/import/errors', [TreasuryCsvController::class, 'errorsCsv'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/treasury/import/upload', [TreasuryCsvController::class, 'upload'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/import/map', [TreasuryCsvController::class, 'saveMap'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/import/rows', [TreasuryCsvController::class, 'saveRows'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/import/commit', [TreasuryCsvController::class, 'commit'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/treasury/import/cancel', [TreasuryCsvController::class, 'cancel'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/reopen', [BudgetController::class, 'reopen'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/delete', [BudgetController::class, 'destroy'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/decree', [BudgetController::class, 'saveDecree'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/decree/{decreeId}/delete', [BudgetController::class, 'deleteDecree'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/budgets/{id}/compare', [BudgetController::class, 'compare'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/budgets/{id}/rendiconto', [BudgetController::class, 'rendiconto'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/budgets/withholding-f24/link', [BudgetController::class, 'linkWithholdingF24'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// “Previsioni” of an estimate: documented hypotheses and their confirmed match with cash movements.
$router->post('/budgets/{id}/forecasts', [BudgetForecastController::class, 'store'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/forecasts/{forecastId}', [BudgetForecastController::class, 'update'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/forecasts/{forecastId}/delete', [BudgetForecastController::class, 'destroy'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/{id}/forecasts/{forecastId}/status', [BudgetForecastController::class, 'status'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/forecasts/{forecastId}/link', [BudgetForecastController::class, 'link'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/forecasts/links/{linkId}/delete', [BudgetForecastController::class, 'unlink'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/budgets/withholding-f24/unlink', [BudgetController::class, 'unlinkWithholdingF24'], 'treasury.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

// Final balance sheet - RUNTS Model D (cash statement).
$router->get('/rendiconto', [RendicontoController::class, 'index'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/rendiconto/{year}', [RendicontoController::class, 'show'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/rendiconto/{year}/xlsx', [RendicontoController::class, 'xlsx'], 'treasury.view', ['mw.locale', 'mw.install', 'mw.auth']);

$router->get('/deadlines', [DeadlinesController::class, 'index'], 'deadlines.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/deadlines/create', [DeadlinesController::class, 'create'], 'deadlines.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/deadlines', [DeadlinesController::class, 'store'], 'deadlines.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/deadlines/{id}/edit', [DeadlinesController::class, 'edit'], 'deadlines.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/deadlines/{id}', [DeadlinesController::class, 'update'], 'deadlines.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/deadlines/{id}/done', [DeadlinesController::class, 'done'], 'deadlines.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/deadlines/{id}/renew', [DeadlinesController::class, 'renew'], 'deadlines.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/documents', [DocumentsController::class, 'index'], 'documents.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/documents/minutes/create', [DocumentsController::class, 'minutesCreate'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/documents/minutes', [DocumentsController::class, 'minutesStore'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/documents/create', [DocumentsController::class, 'create'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth']);
// Repository picker: JSON list of the files already uploaded in a section (declared before {id}).
$router->get('/documents/picker', [DocumentsController::class, 'picker'], 'documents.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/documents/reindex', [DocumentsController::class, 'reindex'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/documents/repair-excerpts', [DocumentsController::class, 'repairExcerptsStart'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/documents/repair-excerpts/tick', [DocumentsController::class, 'repairExcerptsTick'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/documents/repair-excerpts/status', [DocumentsController::class, 'repairExcerptsStatus'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/documents', [DocumentsController::class, 'store'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/documents/upload', [DocumentsController::class, 'upload'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/documents/{id}', [DocumentsController::class, 'show'], 'documents.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/documents/{id}/edit', [DocumentsController::class, 'edit'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/documents/{id}', [DocumentsController::class, 'update'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/documents/{id}/delete', [DocumentsController::class, 'destroy'], 'documents.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/documents/{id}/file', [DocumentsController::class, 'download'], 'documents.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/documents/{id}/download', [DocumentsController::class, 'forceDownload'], 'documents.view', ['mw.locale', 'mw.install', 'mw.auth']);

// Signed repository URL: add-on pages (internal forum, board voting) have their own login and
// still open the central file without an operator session.
$router->get('/files/{id}', [FilesController::class, 'show'], null, ['mw.locale', 'mw.install']);

$router->get('/org', [OrgController::class, 'index'], 'org.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/org/history', [OrgController::class, 'history'], 'org.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/org/export.csv', [OrgController::class, 'exportCsv'], 'org.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/org/export.pdf', [OrgController::class, 'exportPdf'], 'org.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/org/export.chart', [OrgController::class, 'exportChart'], 'org.view', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/org/organs', [OrgController::class, 'storeOrgan'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/org/organs/{key}/delete', [OrgController::class, 'destroyOrgan'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/org/people/create', [OrgController::class, 'create'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/org/people', [OrgController::class, 'store'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/org/people/{id}/edit', [OrgController::class, 'edit'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/api/org/members/{id}/profile', [OrgController::class, 'memberProfile'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/org/people/{id}', [OrgController::class, 'update'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/org/people/{id}/delete', [OrgController::class, 'destroy'], null, ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

// Activity log: who did what and when (read-only).
$router->get('/audit', [AuditController::class, 'index'], 'audit.view', ['mw.locale', 'mw.install', 'mw.auth']);

// Paid add-ons: licence, offline codes, signed packages and updates.
$router->get('/settings/addons', [AddonController::class, 'index'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth']);
// Offer page of an add-on that is not owned yet (permission declared by the signed catalogue).
$router->get('/addons/offer/{id}', [AddonController::class, 'offer'], null, ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/settings/addons/activate', [AddonController::class, 'activate'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/import', [AddonController::class, 'import'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/install', [AddonController::class, 'install'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/install-incoming', [AddonController::class, 'installIncoming'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/install-licensed', [AddonController::class, 'installLicensed'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/check', [AddonController::class, 'check'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/auto-install', [AddonController::class, 'autoInstallAction'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/{id}/enable', [AddonController::class, 'enable'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/{id}/disable', [AddonController::class, 'disable'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/{id}/remove', [AddonController::class, 'remove'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/addons/licenses/{id}/remove', [AddonController::class, 'removeLicense'], 'addons.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/settings', [SettingsController::class, 'index'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/settings/general', [SettingsController::class, 'saveGeneral'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/people', [SettingsController::class, 'savePeople'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/org', [SettingsController::class, 'saveOrg'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/officers', [SettingsController::class, 'savePeople'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/legal', [SettingsController::class, 'saveLegal'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/types', [SettingsController::class, 'saveType'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/types/recalculate', [SettingsController::class, 'recalculateTypeBalances'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/periods', [SettingsController::class, 'savePeriod'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/fields', [SettingsController::class, 'saveFields'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/fields/autosave', [SettingsController::class, 'autosaveFields'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/enrollment', [SettingsController::class, 'saveEnrollment'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/platform', [SettingsController::class, 'savePlatform'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// Periodic operations (“cron” in Settings): enable/disable one job and run it now.
$router->post('/settings/maintenance/{job}/toggle', [SettingsController::class, 'toggleMaintenanceJob'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/maintenance/{job}/run', [SettingsController::class, 'runMaintenanceJob'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
// System cron entry of the instance (`bin/maintenance.php run-due`), added on demand.
$router->post('/settings/maintenance/cron', [SettingsController::class, 'installMaintenanceCron'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/mail', [SettingsController::class, 'saveMail'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/email-templates', [SettingsController::class, 'saveEmailTemplate'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/workflow', [SettingsController::class, 'saveWorkflow'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/components', [SettingsController::class, 'saveComponents'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/treasury-accounts', [SettingsController::class, 'saveTreasuryAccount'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/treasury-accounts/delete', [SettingsController::class, 'deleteTreasuryAccount'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/settings/reset-user-data', [SettingsController::class, 'resetUserData'], 'settings.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/users', [UserController::class, 'index'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/users/create', [UserController::class, 'create'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->get('/users/member-profile', [UserController::class, 'memberProfile'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/users', [UserController::class, 'store'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->get('/users/{id}/edit', [UserController::class, 'edit'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/users/{id}', [UserController::class, 'update'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/users/{id}/delete', [UserController::class, 'destroy'], 'users.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);

$router->get('/plugins', [PluginController::class, 'index'], 'plugins.manage', ['mw.locale', 'mw.install', 'mw.auth']);
$router->post('/plugins/{id}/enable', [PluginController::class, 'enable'], 'plugins.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/plugins/{id}/disable', [PluginController::class, 'disable'], 'plugins.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
$router->post('/plugins/{id}/settings', [PluginController::class, 'saveSettings'], 'plugins.manage', ['mw.locale', 'mw.install', 'mw.auth', 'mw.csrf']);
