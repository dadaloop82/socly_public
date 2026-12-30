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

/**
 * “Previsioni”: the documented expectations of an estimate line and their confirmed match with the
 * cash movements that settle them. The module never touches the cash book by itself: every link is
 * a click of the operator, and it can be undone.
 */
final class BudgetForecastController extends BaseController
{
    public function __construct(
        View $view,
        private readonly BudgetForecastService $forecasts
    ) {
        parent::__construct($view);
    }

    public function store(Request $request, string $id): void
    {
        if (!$this->guardManage()) {
            return;
        }
        $budgetId = (int) $id;
        $posted = $request->all();
        $posted['forecast_id'] = 0;
        $result = $this->forecasts->save(
            $budgetId,
            $posted,
            $request->ip(),
            $this->userId(),
            $request->file('forecast_document')
        );
        $this->finish($result, 'budget.forecast_saved', $budgetId);
    }

    public function update(Request $request, string $id, string $forecastId): void
    {
        if (!$this->guardManage()) {
            return;
        }
        $budgetId = (int) $id;
        $posted = $request->all();
        $posted['forecast_id'] = (int) $forecastId;
        $result = $this->forecasts->save(
            $budgetId,
            $posted,
            $request->ip(),
            $this->userId(),
            $request->file('forecast_document')
        );
        $this->finish($result, 'budget.forecast_saved', $budgetId);
    }

    public function destroy(Request $request, string $id, string $forecastId): void
    {
        if (!$this->guardManage()) {
            return;
        }
        $budgetId = (int) $id;
        $result = $this->forecasts->delete((int) $forecastId, $request->ip());
        $this->finish($result, 'budget.forecast_deleted', $budgetId);
    }

    public function status(Request $request, string $id, string $forecastId): void
    {
        if (!$this->guardManage()) {
            return;
        }
        $budgetId = (int) $id;
        $result = $this->forecasts->setStatus(
            (int) $forecastId,
            (string) $request->input('status', ''),
            $request->ip()
        );
        $this->finish($result, 'budget.forecast_status_updated', $budgetId);
    }

    /** Confirm a suggested (or hand-picked) match: the operator is the only one who links. */
    public function link(Request $request, string $forecastId): void
    {
        if (!$this->guardManage()) {
            return;
        }
        $result = $this->forecasts->link(
            (int) $forecastId,
            (int) $request->input('movement_id', 0),
            $request->ip(),
            (int) ($this->userId() ?? 0),
            (float) $request->input('score', 0),
            (string) $request->input('reason', '')
        );
        if (empty($result['ok'])) {
            $this->flash('errors', ['forecast' => $this->errorMessage((string) ($result['error'] ?? ''), $result)]);
            redirect($this->backTarget($request, '/budgets'));
        }
        $this->flash('success', __('budget.forecast_linked'));
        redirect($this->backTarget($request, '/budgets'));
    }

    public function unlink(Request $request, string $linkId): void
    {
        if (!$this->guardManage()) {
            return;
        }
        $result = $this->forecasts->unlink((int) $linkId, $request->ip());
        if (empty($result['ok'])) {
            $this->flash('errors', ['forecast' => $this->errorMessage((string) ($result['error'] ?? ''), $result)]);
            redirect($this->backTarget($request, '/budgets'));
        }
        $this->flash('success', __('budget.forecast_unlinked'));
        redirect($this->backTarget($request, '/budgets'));
    }

    /** @param array<string,mixed> $result */
    private function finish(array $result, string $successKey, int $budgetId): void
    {
        if (empty($result['ok'])) {
            $this->flash('errors', ['forecast' => $this->errorMessage((string) ($result['error'] ?? ''), $result)]);
        } else {
            $this->flash('success', __($successKey));
        }
        redirect('/budgets/' . $budgetId . '#budget-previsioni');
    }

    private function guardManage(): bool
    {
        require_component('treasury');
        if (!can('treasury.manage')) {
            http_response_code(403);
            $this->render('errors/403');
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $extra */
    private function errorMessage(string $error, array $extra = []): string
    {
        return match ($error) {
            'movement_linked' => (string) __('budget.forecast_error_movement_linked', [
                'title' => (string) ($extra['forecast_title'] ?? ''),
            ]),
            'movement_unapproved' => (string) __('budget.forecast_error_movement_unapproved'),
            'movement_f24' => (string) __('budget.forecast_error_movement_f24'),
            'direction' => (string) __('budget.forecast_error_direction'),
            'not_found', 'forecast_not_found', 'movement_not_found' => (string) __('errors.404'),
            default => (string) __('budget.forecast_error_generic'),
        };
    }

    /** Only a local relative path can be posted back: never an open redirect. */
    private function backTarget(Request $request, string $fallback): string
    {
        $target = trim((string) $request->input('redirect', ''));
        if ($target === '' || $target[0] !== '/' || str_starts_with($target, '//')) {
            return $fallback;
        }
        if (preg_match('#^/[A-Za-z0-9_\-/?=&%.\#]*$#', $target) !== 1) {
            return $fallback;
        }

        return $target;
    }

    private function userId(): ?int
    {
        $id = (int) (auth_user()['id'] ?? 0);

        return $id > 0 ? $id : null;
    }
}
