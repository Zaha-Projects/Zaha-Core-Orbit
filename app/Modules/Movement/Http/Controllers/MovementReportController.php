<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Http\Requests\Reports\ReportFilterRequest;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Services\MovementReportService;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Movement reports (plan §16 screen 15, §17.2; Phase 9C): the five reports of Revision 16 item 10, with filters
 * (date range ≤ 1 year, vehicle type; vehicle and driver for users who may see them, D7), paging and a streamed CSV
 * export. movement.reports.view (D12). All figures come from MovementReportService.
 */
class MovementReportController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private MovementReportService $reports)
    {
    }

    public function index()
    {
        $this->authorize('viewReports', Trip::class);

        return view('pages.movement.reports.index', ['reports' => MovementReportService::REPORTS]);
    }

    public function show(ReportFilterRequest $request, string $report)
    {
        $filters = $request->filters();
        $data = $this->reports->build($report, $filters, $request->user());
        $rows = new LengthAwarePaginator(
            array_slice($data['rows'], (LengthAwarePaginator::resolveCurrentPage() - 1) * self::PER_PAGE, self::PER_PAGE),
            count($data['rows']), self::PER_PAGE, null, ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('pages.movement.reports.show', [
            'report' => $report,
            'filters' => $filters,
            'columns' => $data['columns'],
            'rows' => $rows,
            'totals' => $data['totals'],
            'types' => VehicleType::query()->orderBy('sort_order')->orderBy('id')->get(),
            'vehicles' => $this->reports->showsVehicles($request->user()) ? Vehicle::withTrashed()->orderBy('fleet_number')->get(['id', 'fleet_number', 'plate_number']) : null,
            'drivers' => $this->reports->showsDrivers($request->user()) ? Driver::withTrashed()->orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    /** Streamed CSV (UTF-8 with BOM, so spreadsheet programs read Arabic), the same rows and totals as the screen. */
    public function export(ReportFilterRequest $request, string $report)
    {
        $filters = $request->filters();
        $data = $this->reports->build($report, $filters, $request->user());
        $name = sprintf('movement-%s-%s-%s.csv', $report, $filters['from'], $filters['to']);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($column) => $column[0], $data['columns']));
            foreach ($data['rows'] as $row) {
                fputcsv($out, $this->line($data['columns'], $row));
            }
            if ($data['totals'] !== null) {
                fputcsv($out, $this->line($data['columns'], $data['totals']));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function line(array $columns, array $row): array
    {
        return array_map(fn (string $key) => MovementReportService::format($row[$key] ?? null, $columns[$key][1], false), array_keys($columns));
    }
}
