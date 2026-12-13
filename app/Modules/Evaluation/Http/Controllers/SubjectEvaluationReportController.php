<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Evaluation\Services\SubjectEvaluationReport;
use Illuminate\Http\Request;

/**
 * Evaluation dashboard tabs of bazaars and Ramadan iftars, with CSV export
 * (plan §3.5). The monthly activities tab stays EvaluationDashboardController.
 */
class SubjectEvaluationReportController extends Controller
{
    public function show(Request $request, string $module, SubjectEvaluationReport $report)
    {
        [$filters, $branchIds] = $this->filters($request);

        return view('pages.evaluation.subject-report', [
            'module' => $module,
            'filters' => $filters,
            'report' => $report->build($module, $filters, $branchIds),
            'branches' => Branch::query()->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request, string $module, SubjectEvaluationReport $report)
    {
        [$filters, $branchIds] = $this->filters($request);
        $rows = $report->exportRows($module, $filters, $branchIds);
        $indicators = SubjectEvaluationReport::INDICATORS[$module];
        $header = array_merge(
            [__('evaluation.reports.columns.title'), __('evaluation.reports.columns.branch'), __('evaluation.reports.columns.date'), __('evaluation.reports.columns.score')],
            array_map(fn ($column) => __('evaluation.reports.indicators.'.$column), $indicators),
            [__('evaluation.reports.columns.evaluator'), __('evaluation.reports.columns.submitted_at')]
        );

        return response()->streamDownload(function () use ($rows, $header, $indicators) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_merge(
                    [$row['title'], $row['branch'], $row['date'], $row['score']],
                    array_map(fn ($column) => $row[$column], $indicators),
                    [$row['evaluator'], $row['submitted_at']]
                ));
            }
            fclose($out);
        }, 'evaluations-'.$module.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: array, 1: list<int>|null} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $user = $request->user();
        $branchIds = $user->hasRole('super_admin') || $user->can('evaluation.view_all') ? null : array_values(array_map('intval', $user->scopedBranchIds()));

        return [['branch_id' => $data['branch_id'] ?? null, 'date_from' => $data['date_from'] ?? null, 'date_to' => $data['date_to'] ?? null], $branchIds];
    }
}
