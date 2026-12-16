<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Evaluation\Models\EventReview;
use App\Modules\Evaluation\Services\EvaluationSheetService;
use App\Modules\Events\Models\MonthlyActivity;
use Illuminate\Http\Request;

/** Monthly branch evaluation sheet: all-branches summary, one branch's six tabs, and the event review form. */
class EvaluationSheetController extends Controller
{
    public const TABS = ['events', 'plan', 'departments', 'impact', 'accounts', 'summary'];

    public function __construct(private EvaluationSheetService $service)
    {
    }

    public function index(Request $request)
    {
        $period = $this->service->resolvePeriod($request->validate($this->service->periodRules()));

        return view('pages.evaluation.sheet.index', [
            'sheet' => $this->service,
            'period' => $period,
            'years' => $this->service->years(),
            'overview' => $this->service->overview($period),
        ]);
    }

    public function show(Request $request, Branch $branch)
    {
        $input = $request->validate($this->service->periodRules() + ['tab' => ['nullable', 'in:'.implode(',', self::TABS)]]);
        $period = $this->service->resolvePeriod($input);
        $data = $this->service->branchSheet($branch, $period);

        return view('pages.evaluation.sheet.show', [
            'sheet' => $this->service,
            'branch' => $branch,
            'period' => $period,
            'years' => $this->service->years(),
            'tab' => $input['tab'] ?? 'events',
            'data' => $data,
            'flags' => $this->service->flags($data),
            'canManage' => $request->user()->can('evaluation.sheet.manage'),
        ]);
    }

    public function update(Request $request, Branch $branch, string $section)
    {
        $period = $this->service->resolvePeriod($request->validate(array_map(
            fn (array $rules) => array_merge(['required'], array_diff($rules, ['nullable'])),
            $this->service->periodRules()
        )));
        $data = $request->validate($this->service->sectionRules($section), $this->service->messages(), $this->service->attributes());

        $this->service->saveSection($branch, $period, $section, $data, $request->user());

        $labels = ['plan' => 'الخطة الشهرية', 'departments' => 'تقييم الأقسام المساندة', 'accounts' => 'كفاءة أصحاب الحسابات'];

        return redirect()
            ->route('evaluations.sheet.show', ['branch' => $branch] + $period['query'] + ['tab' => $section])
            ->with('success', "تم حفظ {$labels[$section]} لـ {$branch->name} — {$period['label']}.");
    }

    public function review(Request $request, MonthlyActivity $monthlyActivity)
    {
        $monthlyActivity->loadMissing(['branch:id,name', 'agendaEvent:id,event_date']);
        $review = EventReview::query()->where('monthly_activity_id', $monthlyActivity->id)->with('updatedBy:id,name')->first();

        return view('pages.evaluation.sheet.event', [
            'sheet' => $this->service,
            'activity' => $monthlyActivity,
            'review' => $review,
            'scores' => $this->service->eventScores($review),
            'period' => $this->periodOf($monthlyActivity),
            'canManage' => $request->user()->can('evaluation.sheet.manage'),
            // Read-only reference: satisfaction already recorded in the post-execution evaluation, if any.
            'recordedSatisfaction' => $monthlyActivity->activityEvaluation()->value('satisfaction_percent'),
        ]);
    }

    public function saveReview(Request $request, MonthlyActivity $monthlyActivity)
    {
        $data = $request->validate($this->service->reviewRules(), $this->service->messages(), $this->service->attributes());
        $this->service->saveReview($monthlyActivity, $data, $request->user());
        $period = $this->periodOf($monthlyActivity);

        return redirect()
            ->route('evaluations.sheet.show', ['branch' => $monthlyActivity->branch_id] + $period['query'] + ['tab' => 'events'])
            ->with('success', "تم حفظ تقييم «{$monthlyActivity->title}».");
    }

    private function periodOf(MonthlyActivity $activity): array
    {
        $date = $activity->actual_date ?? $activity->proposed_date ?? now();

        return $this->service->resolvePeriod(['year' => $date->year, 'month' => $date->month]);
    }
}
