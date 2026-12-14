<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Services\MovementKpiService;
use App\Modules\Movement\Services\MovementReportService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Evaluation dashboard "Movement" tab (release plan §3.4–3.5; Movement plan Revision 22 item 1). Movement is
 * evaluated by derived indicators only (owner decision Q2): this page reads MovementKpiService::summary(), the single
 * read point Movement exposes, and adds no figure of its own. Organisation-wide: no branch filter (D24 (b)).
 * Needs an evaluation dashboard permission and movement.reports.view (route middleware).
 */
class MovementIndicatorsController extends Controller
{
    public function __invoke(Request $request, MovementKpiService $kpis)
    {
        $today = CarbonImmutable::now(MovementTime::timezone());
        $data = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $filters = [
            'from' => $data['date_from'] ?? $today->subDays(29)->format('Y-m-d'),
            'to' => $data['date_to'] ?? $today->format('Y-m-d'),
        ];
        if (CarbonImmutable::createFromFormat('Y-m-d', $filters['from'])->diffInDays(CarbonImmutable::createFromFormat('Y-m-d', $filters['to'])) + 1 > MovementReportService::MAX_DAYS) {
            throw ValidationException::withMessages(['date_to' => __('movement.reports.errors.range_too_long', ['days' => MovementReportService::MAX_DAYS])]);
        }

        return view('pages.evaluation.movement-report', [
            'filters' => $filters,
            'indicators' => $kpis->summary($filters, $request->user()),
            'tolerance' => (int) config('movement.kpi.on_time_tolerance_minutes', 10),
        ]);
    }
}
