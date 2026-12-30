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
use Socly\Services\BudgetForecastService;
use Socly\Services\BudgetService;
use Socly\Services\CurrencyService;
use Socly\Services\RuntsReportService;
use Socly\Services\SettingsService;
use Socly\Services\TreasuryService;
use Socly\Services\VersionService;
use Socly\Services\WidgetLayoutService;

/**
 * Budget estimate for the financial year + comparison with the final cash balance.
 */
final class BudgetController extends BaseController
{
    public function __construct(
        View $view,
        private readonly BudgetService $budgets,
        private readonly BudgetForecastService $forecasts,
        private readonly TreasuryService $treasury,
        private readonly CurrencyService $currency,
        private readonly SettingsService $settings,
        private readonly RuntsReportService $runts,
        private readonly VersionService $versions,
        private readonly WidgetLayoutService $widgetLayouts
    ) {
        parent::__construct($view);
    }

    public function index(Request $request): void
    {
        require_component('treasury');
        $currentYear = (int) date('Y');
        $availableReportYears = $this->budgets->availableReportYears();
        // The annual balance opens on the latest exercise that has a forecast: a year with only
        // cash-book movements would show planned figures at zero.
        $budgetYear = $this->budgets->latestBudgetYear();
        $fallbackYear = $budgetYear > 0 && in_array($budgetYear, $availableReportYears, true)
            ? $budgetYear
            : (int) ($availableReportYears[0] ?? $currentYear);
        $requestedYear = (int) $request->input('year', 0);
        $year = $requestedYear > 0 ? $requestedYear : $fallbackYear;
        if ($availableReportYears !== [] && !in_array($year, $availableReportYears, true)) {
            $year = $fallbackYear;
        }
        if ($year < 2000) {
            $year = $fallbackYear;
        }
        $requestedTab = strtolower(trim((string) $request->input('tab', '')));
        if ($requestedTab === 'statistiche') {
            $requestedTab = 'bilancio';
        }
        $budgets = $this->budgets->listDocuments();
        // “Decreti” tab: every public-grant decree of every year, each linked (when chosen) to the
        // estimate line it refers to, plus the lines the association can pick from.
        $decreeBudgetIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $budgets);
        $budgetDecrees = $this->budgets->decreesForBudgets($decreeBudgetIds);
        $decreeSummaries = [];
        foreach ($decreeBudgetIds as $decreeBudgetId) {
            $decreeSummaries[$decreeBudgetId] = BudgetService::decreeSummary($budgetDecrees[$decreeBudgetId] ?? []);
        }
        $decreeItemOptions = $this->budgets->decreeItemOptions($decreeBudgetIds);
        // One budget per social year, and one open draft at a time: until the existing draft is
        // completed (approved) or deleted, the page does not propose creating another one.
        $drafts = array_values(array_filter(
            $budgets,
            static fn (array $row): bool => (string) ($row['status'] ?? '') !== BudgetService::STATUS_APPROVED
        ));
        $years = $this->budgets->creatableYears();
        $defaultYear = in_array($currentYear + 1, $years, true) ? $currentYear + 1 : ($years[0] ?? $currentYear + 1);
        $rendicontoYears = [];
        $modelDYears = $this->runts->years();
        foreach ($modelDYears as $runtsYear) {
            $income = $this->runts->totalIncome($runtsYear);
            $rendicontoYears[] = [
                'year' => $runtsYear,
                'income' => $income,
                'can_generate' => $income < RuntsReportService::CASH_LIMIT,
            ];
        }
        $requestedModelDYear = (int) $request->input('model_d_year', 0);
        $modelDYear = $requestedModelDYear;
        if (!in_array($modelDYear, $modelDYears, true)) {
            $modelDYear = in_array($currentYear, $modelDYears, true)
                ? $currentYear
                : (int) ($modelDYears[0] ?? $currentYear);
        }
        $defaultTab = 'preventivo';
        if ($requestedTab === 'bilancio') {
            $defaultTab = 'bilancio';
        } elseif ($requestedTab === 'decreti') {
            $defaultTab = 'decreti';
        } elseif ($requestedModelDYear > 0) {
            $defaultTab = 'model_d';
        }
        $this->render('budgets/index', [
            'title' => __('budget.title'),
            'budgets' => $budgets,
            'budget_decrees' => $budgetDecrees,
            'decree_summaries' => $decreeSummaries,
            'decree_item_options' => $decreeItemOptions,
            'drafts' => $drafts,
            'years' => $years,
            'default_year' => $defaultYear,
            'annual_report' => $this->budgets->annualReport($year, $this->runts),
            'rendiconto_years' => $rendicontoYears,
            'runts_limit' => RuntsReportService::CASH_LIMIT,
            'model_d_year' => $modelDYear,
            'model_d_years' => $modelDYears,
            'model_d_report' => $modelDYears === [] ? null : $this->runts->report($modelDYear),
            'default_tab' => $defaultTab,
            'currency' => $this->currency,
            'annual_chart_layout' => $this->widgetLayouts->forUser((int) ($this->userId() ?? 0), 'budgets.annual'),
        ]);
    }

    public function store(Request $request): void
    {
        require_component('treasury');
        $year = (int) $request->input('fiscal_year', date('Y'));
        $template = (string) $request->input('template', 'empty');
        $coefficient = BudgetService::parseAmount((string) $request->input('coefficient', '0'));
        $title = trim((string) $request->input('title', ''));
        $csvFile = $request->file('csv_file');
        $importCsv = $template === 'csv_import';
        if ($importCsv) {
            $template = 'empty';
        }
        $result = $this->budgets->create($year, $template, $coefficient, $title, $request->ip(), $this->userId());
        if (empty($result['ok'])) {
            $this->flash('errors', [
                'fiscal_year' => ($result['error'] ?? '') === 'exists'
                    ? __('budget.error_exists', ['year' => (string) $year])
                    : __('validation.in'),
            ]);
            redirect('/budgets');
        }
        $budgetId = (int) $result['id'];
        if ($importCsv) {
            $importError = $this->importCsvInto($budgetId, $csvFile);
            if ($importError !== '') {
                $this->budgets->delete($budgetId, $request->ip());
                $this->flash('errors', ['csv_file' => $importError]);
                redirect('/budgets');
            }
        }
        $this->flash('success', __('budget.created'));
        redirect('/budgets/' . $budgetId);
    }

    /**
     * Import the uploaded CSV; returns an error message ('' = success).
     *
     * @param array<string,mixed>|null $file
     */
    private function importCsvInto(int $budgetId, ?array $file): string
    {
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return (string) __('budget.csv_upload_missing');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size > 2 * 1024 * 1024) {
            return (string) __('budget.csv_too_large');
        }
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($extension, ['csv', 'txt'], true)) {
            return (string) __('budget.csv_error');
        }
        $path = (string) ($file['tmp_name'] ?? '');
        $result = $this->budgets->importCsv($budgetId, $path);
        if (empty($result['ok'])) {
            return (string) __('budget.csv_error');
        }
        $this->flash('success', __('budget.csv_imported', ['count' => (string) ($result['imported'] ?? 0)]));
        return '';
    }

    public function show(Request $request, string $id): void
    {
        require_component('treasury');
        $budget = $this->budgets->find((int) $id);
        if ($budget === null) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $conflictVersion = (int) $request->input('v', 0);
        $conflictActive = (string) $request->input('conflict', '') !== '' && $conflictVersion > 0;
        $conflict = null;
        if ($conflictActive) {
            $editor = $this->versions->lastEditor('budget', (int) $budget['id']);
            $conflict = [
                'user' => $editor['name'],
                'at' => $editor['at'],
                'current' => $conflictVersion,
                'reload_url' => url('/budgets/' . (int) $budget['id']),
            ];
        }
        $forecastData = $this->forecasts->forBudget((int) $budget['id']);
        $this->render('budgets/show', [
            'title' => __('budget.title_year', ['year' => (string) $budget['fiscal_year']]),
            'budget' => $budget,
            'budget_version' => $conflictActive ? $conflictVersion : (int) ($budget['row_version'] ?? 0),
            'budget_conflict' => $conflict,
            'categories' => $this->treasury->categoryOptions(),
            // Same taxonomy as movements (Income / Expenses / Financial / Custom).
            'category_groups' => $this->treasury->categorySelectGroups(false),
            'currency' => $this->currency,
            'canManage' => can('treasury.manage'),
            // “Previsioni”: hypotheses of the estimate lines and their confirmed match with the
            // cash movements that settle them (suggestions are never applied automatically).
            'forecasts' => $forecastData,
            'forecast_suggestions' => $this->forecasts->suggestionsForForecasts($forecastData['rows']),
            'forecast_item_options' => $this->forecasts->itemOptions((int) $budget['id']),
        ]);
    }

    /**
     * “Decreti ente pubblico”: admitted expense, grant awarded and the volunteer quota. A year can
     * hold several decrees (one per funding body or project), each optionally linked to the
     * estimate line it refers to; the decree arrives after the estimate is approved, so it saves
     * on any budget status.
     */
    public function saveDecree(Request $request, string $id): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $budget = $this->budgets->find((int) $id);
        if ($budget === null) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $result = $this->budgets->saveDecree((int) $id, $request->all(), $request->ip());
        if (!empty($result['ok'])) {
            $this->flash('success', __('budget.decree_saved'));
        } else {
            $message = (string) ($result['error'] ?? '');
            $this->flash('errors', ['decree' => $message !== '' ? $message : (string) __('budget.decree_error_amount')]);
        }
        redirect('/budgets?tab=decreti&year=' . (int) ($budget['fiscal_year'] ?? 0) . '#budget-decreti');
    }

    /**
     * Delete one public-grant decree of the budget: the estimate line stays untouched.
     */
    public function deleteDecree(Request $request, string $id, string $decreeId): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $budget = $this->budgets->find((int) $id);
        if ($budget === null) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $result = $this->budgets->deleteDecree((int) $id, (int) $decreeId, $request->ip());
        if (!empty($result['ok'])) {
            $this->flash('success', __('budget.decree_deleted'));
        } else {
            $this->flash('errors', ['decree' => (string) __('budget.decree_error_item')]);
        }
        redirect('/budgets?tab=decreti&year=' . (int) ($budget['fiscal_year'] ?? 0) . '#budget-decreti');
    }

    public function save(Request $request, string $id): void
    {
        require_component('treasury');
        $posted = $request->all();
        $result = $this->budgets->saveGrid(
            (int) $id,
            $posted,
            $request->ip(),
            (int) ($posted['row_version'] ?? 0),
            !empty($posted['force'])
        );
        $wantsJson = strtolower((string) $request->header('X-Requested-With')) === 'xmlhttprequest'
            || str_contains(strtolower((string) $request->header('Accept')), 'application/json');
        if (empty($result['ok'])) {
            if (!empty($result['conflict'])) {
                $payload = [
                    'ok' => false,
                    'conflict' => true,
                    'version' => (int) ($result['current_version'] ?? 0),
                    'editor' => $result['editor'] ?? ['name' => '', 'at' => ''],
                    'message' => (string) __('concurrency.conflict_flash', [
                        'user' => (string) ($result['editor']['name'] ?? ''),
                        'at' => (string) ($result['editor']['at'] ?? ''),
                    ]),
                    'messages' => [
                        'stale_title' => (string) __('concurrency.stale_title'),
                        'reload' => (string) __('concurrency.reload'),
                    ],
                ];
                if ($wantsJson) {
                    $this->jsonResponse($payload, 409);
                    return;
                }
                $this->flash('errors', ['budget' => $payload['message']]);
                redirect('/budgets/' . (int) $id . '?conflict=1&v=' . (int) ($result['current_version'] ?? 0));
            }
            $message = trim((string) ($result['message'] ?? ''));
            $message = $message !== '' ? $message : (string) __('budget.save_failed');
            if ($wantsJson) {
                $this->jsonResponse(['ok' => false, 'message' => $message], 422);
                return;
            }
            $this->flash('errors', ['budget' => $message]);
        } elseif ($wantsJson) {
            // Autosave: the page needs the new row/section ids, otherwise the next save would
            // re-insert the freshly created lines.
            $this->jsonResponse([
                'ok' => true,
                'message' => (string) __('budget.saved'),
                'sections' => $result['sections'] ?? [],
                'items' => $result['items'] ?? [],
                'row_version' => (int) ($result['row_version'] ?? 0),
            ]);
            return;
        } else {
            $this->flash('success', __('budget.saved'));
        }
        redirect('/budgets/' . (int) $id);
    }

    public function approve(Request $request, string $id): void
    {
        require_component('treasury');
        $this->budgets->approve((int) $id, $request->ip(), $this->userId());
        $this->flash('success', __('budget.approved'));
        redirect('/budgets/' . (int) $id);
    }

    public function reopen(Request $request, string $id): void
    {
        require_component('treasury');
        // Reopening an approved estimate must be justified: the reason stays on the document.
        $result = $this->budgets->reopen((int) $id, $request->ip(), (string) $request->input('reason', ''));
        if (empty($result['ok'])) {
            $this->flash('errors', ['budget' => __('budget.reopen_reason_required')]);
            redirect('/budgets/' . (int) $id . '#budget-reopen');
        }
        $this->flash('success', __('budget.reopened'));
        redirect('/budgets/' . (int) $id);
    }

    public function destroy(Request $request, string $id): void
    {
        require_component('treasury');
        $result = $this->budgets->delete((int) $id, $request->ip());
        if (empty($result['ok'])) {
            $this->flash('errors', ['budget' => __('errors.404')]);
            redirect('/budgets');
        }
        $this->flash('success', __('budget.deleted'));
        redirect('/budgets');
    }

    /**
     * Rename a shared category (pencil in budget grid). Response JSON: {ok, label} or {ok:false,
     * error}.
     */
    public function renameCategory(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            $this->jsonResponse(['ok' => false, 'error' => __('errors.403')], 403);
            return;
        }
        $result = $this->treasury->renameCategory(
            (string) $request->input('slug', ''),
            (string) $request->input('label', '')
        );
        if (empty($result['ok'])) {
            $this->jsonResponse(['ok' => false, 'error' => (string) ($result['error'] ?? __('validation.required'))], 422);
            return;
        }
        $this->jsonResponse(['ok' => true, 'label' => (string) ($result['label'] ?? '')]);
    }

    public function compare(Request $request, string $id): void
    {
        require_component('treasury');
        $comparison = $this->budgets->comparison((int) $id);
        if ($comparison === []) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $this->render('budgets/compare', [
            'title' => __('budget.compare_title', ['year' => (string) $comparison['budget']['fiscal_year']]),
            'comparison' => $comparison,
            'category_labels' => $this->treasury->categoryMap(),
            'currency' => $this->currency,
            // Volunteer quota: counted on the admitted expense unless the user asks to leave it out.
            'include_volunteer_quota' => (string) $request->input('quota', '') !== '0',
        ]);
    }

    public function rendiconto(Request $request, string $id): void
    {
        require_component('treasury');
        $comparison = $this->budgets->comparison((int) $id);
        if ($comparison === []) {
            http_response_code(404);
            $this->render('errors/404');
            return;
        }
        $branding = app()->branding();
        $legalCode = strtoupper(trim((string) ($branding['legal_name'] ?? '')));
        $legalLabel = '';
        if ($legalCode !== '') {
            $forms = \Socly\Setup\AssociationLegalForms::all();
            if (isset($forms[$legalCode])) {
                $legalLabel = (string) __($forms[$legalCode]);
            }
        }
        $fiscalYear = (int) ($comparison['budget']['fiscal_year'] ?? 0);
        $this->render('budgets/rendiconto', [
            'comparison' => $comparison,
            'evidence' => $this->budgets->evidence((int) $id),
            'withholding' => $fiscalYear > 0 ? $this->treasury->withholdingOverview($fiscalYear) : [],
            'currency' => $this->currency,
            'assocName' => assoc_capitalize_name((string) ($branding['name'] ?? 'SOCLY')),
            'assocLegalCode' => $legalCode,
            'assocLegalLabel' => $legalLabel,
            'assocFiscalCode' => trim((string) $this->settings->get('association.fiscal_code', '')),
            'assocCity' => trim((string) $this->settings->get('association.city', '')),
            'brandPrimary' => (string) ($branding['primary'] ?? ''),
            'brandAccent' => (string) ($branding['accent'] ?? ''),
            'generatedAt' => date('d/m/Y H:i'),
        ], null);
    }

    /**
     * “Collega F24”: the chosen outgoing movement becomes the F24 payment of the withholding (cash
     * book: yes; budget: no, the gross already carries the tax). Used by the annual balance tab.
     */
    public function linkWithholdingF24(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $result = $this->treasury->linkWithholdingF24(
            (int) $request->input('withholding_id', 0),
            (int) $request->input('f24_id', 0),
            $request->ip()
        );
        if (!empty($result['ok'])) {
            $this->flash('success', __('treasury.withholding_f24_linked'));
        } else {
            $this->flash('errors', ['withholding_f24' => (string) ($result['error'] ?? __('treasury.withholding_f24_invalid'))]);
        }
        redirect($this->annualReportReturnPath($request));
    }

    /** Removes the F24 link: the movement goes back to being an ordinary cost. */
    public function unlinkWithholdingF24(Request $request): void
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return;
        }
        $result = $this->treasury->unlinkWithholdingF24((int) $request->input('f24_id', 0), $request->ip());
        if (!empty($result['ok'])) {
            $this->flash('success', __('treasury.withholding_f24_unlinked'));
        } else {
            $this->flash('errors', ['withholding_f24' => (string) ($result['error'] ?? __('treasury.withholding_f24_invalid'))]);
        }
        redirect($this->annualReportReturnPath($request));
    }

    /** Back to the “Bilancio” tab of the requested exercise. */
    private function annualReportReturnPath(Request $request): string
    {
        $year = (int) $request->input('year', 0);
        return '/budgets?tab=bilancio' . ($year > 0 ? '&year=' . $year : '');
    }

    public function annualPdf(Request $request, string $year): void
    {
        require_component('treasury');
        $branding = app()->branding();
        $legalCode = strtoupper(trim((string) ($branding['legal_name'] ?? '')));
        $legalLabel = '';
        if ($legalCode !== '') {
            $forms = \Socly\Setup\AssociationLegalForms::all();
            if (isset($forms[$legalCode])) {
                $legalLabel = (string) __($forms[$legalCode]);
            }
        }
        $annualReport = $this->budgets->annualReport((int) $year, $this->runts);
        $this->render('budgets/annual_pdf', [
            'annual_report' => $annualReport,
            'year' => (int) ($annualReport['year'] ?? $year),
            'currency' => $this->currency,
            'assocName' => assoc_capitalize_name((string) ($branding['name'] ?? 'SOCLY')),
            'assocLegalCode' => $legalCode,
            'assocLegalLabel' => $legalLabel,
            'assocFiscalCode' => trim((string) $this->settings->get('association.fiscal_code', '')),
            'assocCity' => trim((string) $this->settings->get('association.city', '')),
            'brandPrimary' => (string) ($branding['primary'] ?? ''),
            'brandAccent' => (string) ($branding['accent'] ?? ''),
            'generatedAt' => date('d/m/Y H:i'),
        ], null);
    }

    private function userId(): ?int
    {
        $id = (int) (auth_user()['id'] ?? 0);
        return $id > 0 ? $id : null;
    }
}
