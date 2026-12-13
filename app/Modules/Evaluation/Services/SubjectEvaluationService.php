<?php

namespace App\Modules\Evaluation\Services;

use App\Models\ActivityEvaluation;
use App\Models\AuditLog;
use App\Models\EvaluationForm;
use App\Models\User;
use App\Modules\Evaluation\Contracts\EvaluableSubject;
use App\Modules\Events\Models\Bazaar;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\RamadanIftar;
use App\Services\NotificationService;
use App\Support\EvaluationVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Post-execution evaluation of bazaars and Ramadan iftars (plan §3.2–3.3).
 * Monthly activities keep ActivityEvaluationService (verification fields and
 * lifecycle status of the activity); both share EvaluationScoring and
 * PostExecutionEvaluationService.
 */
class SubjectEvaluationService
{
    /** Subject types evaluated through this service. */
    public const TYPES = [EventSubjectTypes::BAZAAR, EventSubjectTypes::RAMADAN_IFTAR];

    public function __construct(
        private EvaluationScoring $scoring,
        private PostExecutionEvaluationService $postExecution,
    ) {
    }

    public static function supports(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /** @return EvaluableSubject&Model */
    public function resolve(string $type, int $id): EvaluableSubject
    {
        abort_unless(self::supports($type), 404);

        return EventSubjectTypes::modelFor($type)::query()->findOrFail($id);
    }

    public function postExecution(string $type): PostExecutionEvaluationService
    {
        return $this->postExecution->forSubject($type);
    }

    public function canSubmit(User $user, EvaluableSubject $subject): bool
    {
        if ($user->hasRole('super_admin')) return true;

        return $user->can('evaluation.submit_branch')
            && ($user->can('evaluation.view_all') || $user->hasAccessToScopedBranch($subject->evaluationBranchId()));
    }

    /**
     * Indicators computed from the execution data, stored with the evaluation.
     *
     * @return array{values: array<string, float|null>, details: list<array{label: string, value: string}>}
     */
    public function computed(EvaluableSubject $subject): array
    {
        if ($subject instanceof Bazaar) {
            $tables = $subject->tables()->get();
            $booked = $tables->where('was_booked', true);
            $planned = max((int) $subject->planned_table_count, $tables->count());
            $due = (float) $booked->sum(fn ($t) => (float) ($t->amount_due ?? $t->planned_rental_amount ?? 0));
            $paid = (float) $booked->sum(fn ($t) => (float) ($t->amount_paid ?? 0));

            return [
                'values' => [
                    'occupancy_percent' => $planned > 0 ? $this->percent($booked->count() / $planned) : null,
                    'collection_percent' => $due > 0 ? $this->percent($paid / $due) : null,
                ],
                'details' => [
                    ['label' => __('evaluation.subjects.computed.occupied_tables'), 'value' => $booked->count().' / '.$planned],
                    ['label' => __('evaluation.subjects.computed.collected'), 'value' => number_format($paid, 2).' / '.number_format($due, 2)],
                ],
            ];
        }

        if ($subject instanceof RamadanIftar) {
            $planned = (int) $subject->planned_meals_count;
            $actual = (int) $subject->actual_meals_count;

            return [
                'values' => ['meals_fulfilment_percent' => $planned > 0 ? $this->percent($actual / $planned) : null],
                'details' => [
                    ['label' => __('evaluation.subjects.computed.meals'), 'value' => $actual.' / '.$planned],
                    ['label' => __('evaluation.subjects.computed.attendance'), 'value' => ($subject->actual_attendance ?? '—').' / '.($subject->expected_attendance ?? '—')],
                ],
            ];
        }

        return ['values' => [], 'details' => []];
    }

    /**
     * @param array $normalized output of PostExecutionEvaluationService::normalize() for the subject type
     */
    public function submit(EvaluableSubject $subject, EvaluationForm $form, User $user, array $answers, ?string $notes, array $normalized): ActivityEvaluation
    {
        return DB::transaction(function () use ($subject, $form, $user, $answers, $notes, $normalized) {
            $type = $subject->evaluationSubjectType();
            /** @var EvaluableSubject&Model $locked */
            $locked = EventSubjectTypes::modelFor($type)::query()->lockForUpdate()->findOrFail($subject->evaluationSubjectId());

            if ($form->subject_type !== $type || ! $form->is_active) {
                throw ValidationException::withMessages(['evaluation_form_id' => __('evaluation.validation.configuration')]);
            }
            if (ActivityEvaluation::query()->forSubjectType($type)->where('subject_id', $locked->evaluationSubjectId())->exists()) {
                throw ValidationException::withMessages(['subject' => __('evaluation.validation.duplicate')]);
            }
            if (! $locked->isReadyForEvaluation()) {
                throw ValidationException::withMessages(['subject' => __('evaluation.subjects.not_ready.'.$type)]);
            }

            $scored = $this->scoring->score($form, $answers);
            $evaluation = ActivityEvaluation::create([
                'subject_type' => $type,
                'subject_id' => $locked->evaluationSubjectId(),
                'evaluation_form_id' => $form->id,
                'branch_id' => $locked->evaluationBranchId(),
                'evaluated_by' => $user->id,
                'weighted_points' => $scored['weighted_points'],
                'weight_total' => $scored['weight_total'],
                'normalized_score' => $scored['normalized_score'],
                'visibility' => EvaluationVisibility::BRANCH_ONLY,
                'notes' => $notes,
                'submitted_at' => now(),
            ] + $this->computed($locked)['values']);
            $this->scoring->storeAnswers($evaluation, $scored);
            $this->postExecution($type)->persist($evaluation, $locked, $normalized, $user);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => $type.'_evaluated',
                'module' => 'evaluation',
                'entity_type' => get_class($locked),
                'entity_id' => $locked->evaluationSubjectId(),
                'old_values' => null,
                'new_values' => ['evaluation_id' => $evaluation->id, 'score' => $evaluation->normalized_score],
            ]);

            app(NotificationService::class)->notifyUsers(
                $this->recipients($locked),
                $type.'_evaluated',
                __('evaluation.subjects.notifications.evaluated_title'),
                __('evaluation.subjects.notifications.evaluated_message', ['subject' => $locked->evaluationTitle(), 'score' => $evaluation->normalized_score]),
                $locked->evaluationSubjectUrl(),
                [$type.'_id' => $locked->evaluationSubjectId(), 'evaluation_id' => $evaluation->id]
            );

            return $evaluation->load('answers');
        });
    }

    /** Relations officer of the subject and the branch supervisors (who close it). */
    private function recipients(EvaluableSubject $subject)
    {
        $branchId = $subject->evaluationBranchId();
        $supervisors = User::role('supervisor')->where('status', 'active')->where(function ($query) use ($branchId) {
            $query->where('branch_id', $branchId)->orWhereHas('assignedBranches', fn ($branch) => $branch->whereKey($branchId));
        })->get();

        return $supervisors->push($subject->relationsOfficer)->filter()->values();
    }

    private function percent(float $ratio): float
    {
        return round(min(1, max(0, $ratio)) * 100, 2);
    }
}
