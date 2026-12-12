<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Evaluation\Models\PreEvaluation;
use App\Modules\Evaluation\Services\PreEvaluationService;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonthlyActivity;
use Illuminate\Http\Request;

class PreEvaluationController extends Controller
{
    public function __construct(private PreEvaluationService $service)
    {
    }

    public function index(Request $request)
    {
        $branchId = filter_var($request->input('branch_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $tab = $request->input('tab') === 'done' ? 'done' : 'awaiting';

        $evaluatedIds = PreEvaluation::query()->where('subject_type', EventSubjectTypes::MONTHLY_ACTIVITY)->select('subject_id');
        $awaiting = $this->service->eligibleQuery()
            ->with(['branch'])
            ->whereNotIn('id', $evaluatedIds)
            ->when($branchId !== false, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('proposed_date');

        $done = PreEvaluation::query()
            ->where('subject_type', EventSubjectTypes::MONTHLY_ACTIVITY)
            ->with(['monthlyActivity', 'branch', 'evaluator'])
            ->when($branchId !== false, fn ($q) => $q->where('branch_id', $branchId))
            ->latest('submitted_at');

        return view('pages.evaluation.pre.index', [
            'tab' => $tab,
            'awaitingCount' => (clone $awaiting)->count(),
            'doneCount' => (clone $done)->count(),
            'rows' => ($tab === 'done' ? $done : $awaiting)->paginate(20)->withQueryString(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'branchId' => $branchId ?: null,
            'service' => $this->service,
        ]);
    }

    public function create(MonthlyActivity $monthlyActivity)
    {
        if ($existing = $this->service->findFor($monthlyActivity)) {
            return redirect()->route('evaluations.pre.show', $existing);
        }
        abort_unless($this->service->isEligible($monthlyActivity), 422, 'التقييم القبلي متاح للفعاليات المعتمدة قبل تنفيذها فقط.');

        return view('pages.evaluation.pre.create', [
            'activity' => $monthlyActivity->load(['branch', 'eventGoals', 'targetGroups']),
            'needs' => $this->service->needsFor($monthlyActivity),
            'ratingScale' => $this->service->ratingScale(),
        ]);
    }

    public function store(Request $request, MonthlyActivity $monthlyActivity)
    {
        $data = $request->validate(
            $this->service->validationRules($monthlyActivity),
            [],
            $this->service->validationAttributes($monthlyActivity)
        );
        $preEvaluation = $this->service->submit($monthlyActivity, $request->user(), $data);

        return redirect()->route('evaluations.pre.show', $preEvaluation)->with('success', 'تم حفظ التقييم القبلي.');
    }

    public function show(PreEvaluation $preEvaluation)
    {
        return view('pages.evaluation.pre.show', [
            'preEvaluation' => $preEvaluation->load(['answers', 'evaluator', 'branch', 'monthlyActivity']),
            'service' => $this->service,
        ]);
    }
}
