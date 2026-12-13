<?php

namespace App\Modules\Evaluation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\EvaluationForm;
use App\Modules\Evaluation\Services\SubjectEvaluationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Evaluation form of a bazaar or a Ramadan iftar after its execution is
 * verified (plan §3.2–3.3). The evaluation page itself is evaluations.show.
 */
class SubjectEvaluationController extends Controller
{
    public function create(Request $request, string $subjectType, int $subjectId, SubjectEvaluationService $service)
    {
        $subject = $service->resolve($subjectType, $subjectId);
        abort_unless($service->canSubmit($request->user(), $subject), 403);
        if ($subject->evaluation) {
            return redirect()->route('evaluations.show', $subject->evaluation);
        }
        if (! $subject->isReadyForEvaluation()) {
            return redirect($subject->evaluationSubjectUrl())->with('error', __('evaluation.subjects.not_ready.'.$subjectType));
        }
        $form = EvaluationForm::activeFor($subjectType);
        if (! $form || $form->questions->isEmpty()) {
            return redirect($subject->evaluationSubjectUrl())->with('error', __('evaluation.subjects.no_form'));
        }
        $postExecution = $service->postExecution($subjectType);

        return view('pages.evaluation.create', [
            'subject' => $subject->load('branch'),
            'subjectLabel' => __('evaluation.subjects.types.'.$subjectType),
            'form' => $form,
            'storeUrl' => route('evaluations.subjects.store', [$subjectType, $subjectId]),
            'backUrl' => $subject->evaluationSubjectUrl(),
            'postExecution' => $postExecution,
            'postExecutionDefaults' => $postExecution->defaults($subject),
            'computedIndicators' => $service->computed($subject)['details'],
        ]);
    }

    public function store(Request $request, string $subjectType, int $subjectId, SubjectEvaluationService $service)
    {
        $subject = $service->resolve($subjectType, $subjectId);
        abort_unless($service->canSubmit($request->user(), $subject), 403);
        $postExecution = $service->postExecution($subjectType);
        $validated = Validator::make($request->all(), [
            'evaluation_form_id' => ['required', 'integer', 'exists:evaluation_forms,id'],
            'answers' => ['required', 'array'],
            'answers.*.score' => ['nullable', 'numeric', 'between:0,100'],
            'answers.*.note' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ] + $postExecution->validationRules(), [], $postExecution->validationAttributes())->validate();

        $form = EvaluationForm::query()->findOrFail((int) $validated['evaluation_form_id']);
        $evaluation = $service->submit($subject, $form, $request->user(), $validated['answers'], $validated['notes'] ?? null, $postExecution->normalize($validated));

        return redirect()->route('evaluations.show', $evaluation)->with('success', __('evaluation.subjects.submitted'));
    }
}
