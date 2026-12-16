<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Evaluation\Services\ImpactMeasureService;
use Illuminate\Http\Request;

/**
 * Quarterly impact measurement (evaluation screen, tab 4).
 * View: evaluation.impact.manage or evaluation.scorecard.view (all branches). Entry: evaluation.impact.manage (routes).
 */
class ImpactMeasureController extends Controller
{
    public function __construct(private ImpactMeasureService $service)
    {
    }

    public function index(Request $request)
    {
        $quarter = $this->service->resolveQuarter($request->validate($this->service->quarterRules()));

        return view('pages.evaluation.impact.index', [
            'impact' => $this->service,
            'quarter' => $quarter,
            'indicators' => $this->service->indicators(),
            'years' => $this->service->years(),
            'matrix' => $this->service->matrix($quarter['year'], $quarter['quarter']),
        ]);
    }

    public function edit(Request $request, Branch $branch)
    {
        $quarter = $this->service->resolveQuarter($request->validate($this->service->quarterRules()));

        return view('pages.evaluation.impact.edit', [
            'impact' => $this->service,
            'branch' => $branch,
            'quarter' => $quarter,
            'indicators' => $this->service->indicators(),
            'years' => $this->service->years(),
            'summary' => $this->service->forBranch($branch, $quarter['year'], $quarter['quarter']),
        ]);
    }

    public function update(Request $request, Branch $branch)
    {
        $period = $request->validate(array_map(
            fn (array $rules) => array_merge(['required'], array_diff($rules, ['nullable'])),
            $this->service->quarterRules()
        ));
        $data = $request->validate($this->service->entryRules(), $this->service->entryMessages(), $this->service->entryAttributes());

        $this->service->save($branch, (int) $period['year'], (int) $period['quarter'], $data['measures'] ?? [], $request->user());

        return redirect()
            ->route('evaluations.impact.index', ['year' => $period['year'], 'quarter' => $period['quarter']])
            ->with('success', "تم حفظ قياس الأثر لـ {$branch->name} — الربع {$period['quarter']} من {$period['year']}.");
    }
}
