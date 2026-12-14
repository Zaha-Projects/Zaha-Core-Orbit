<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Evaluation\Services\BranchScorecardService;
use Illuminate\Http\Request;

class BranchScorecardController extends Controller
{
    public function __construct(private BranchScorecardService $service)
    {
    }

    public function index(Request $request)
    {
        $period = $this->service->resolvePeriod($request->validate($this->service->periodRules()));
        $result = $this->service->compute($period['from'], $period['to']);

        return view('pages.evaluation.scorecard.index', [
            'period' => $period,
            'rows' => $result['branches'],
            'indicators' => $this->service->indicators(),
            'periods' => BranchScorecardService::PERIODS,
        ]);
    }

    public function show(Request $request, Branch $branch)
    {
        $period = $this->service->resolvePeriod($request->validate($this->service->periodRules()));
        $result = $this->service->compute($period['from'], $period['to']);
        $row = collect($result['branches'])->firstWhere('branch_id', $branch->id);
        abort_unless($row, 404);

        return view('pages.evaluation.scorecard.show', [
            'period' => $period,
            'row' => $row,
            'indicators' => $this->service->indicators(),
            'activities' => $this->service->executedActivities($period['from'], $period['to'])->where('branch_id', $branch->id)->values(),
        ]);
    }
}
