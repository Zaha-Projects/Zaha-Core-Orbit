<?php

namespace App\Modules\Evaluation\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Evaluation\Models\PreEvaluation;
use App\Modules\Evaluation\Models\PreEvaluationAnswer;
use App\Modules\Evaluation\Models\PreEvaluationQuestion;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\ExecutionNeedType;
use App\Modules\Events\Models\MonthlyActivity;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pre-execution evaluation by the evaluation officer.
 *
 * For every execution need available to monthly activities the officer answers
 * "is it needed?"; for every need the branch requested, the detail questions
 * (count / target / type suitable?) are answered too. Each answer is compared
 * with the relations officer's input: "needed?" matches when it equals the
 * branch's choice, a detail question matches when the officer answers "yes".
 * Score = matched answers ÷ questions × 100.
 */
class PreEvaluationService
{
    private const CERTIFICATES_THANKS_NAME = 'الحاجة لشهادات وكتب شكر';

    public function ratingScale(): array
    {
        return (array) config('evaluation.pre_evaluation.rating_scale', []);
    }

    public function eligibleQuery(): Builder
    {
        return MonthlyActivity::query()
            ->whereIn('status', (array) config('evaluation.pre_evaluation.eligible_statuses', ['approved']))
            ->where('is_archived', false);
    }

    public function isEligible(MonthlyActivity $activity): bool
    {
        return in_array((string) $activity->status, (array) config('evaluation.pre_evaluation.eligible_statuses', ['approved']), true)
            && ! $activity->is_archived
            && $this->findFor($activity) === null;
    }

    public function findFor(MonthlyActivity $activity): ?PreEvaluation
    {
        return PreEvaluation::query()
            ->where('subject_type', EventSubjectTypes::MONTHLY_ACTIVITY)
            ->where('subject_id', $activity->id)
            ->first();
    }

    /**
     * The needs shown in the form, each with the branch's choice, the branch's
     * planned details and the detail questions to answer when it was requested.
     *
     * @return array<string, array{code:string,name:string,selected:bool,context:array,questions:array}>
     */
    public function needsFor(MonthlyActivity $activity): array
    {
        $availableCodes = ExecutionNeedType::monthlyAvailableCodes();
        $types = ExecutionNeedType::query()->get(['id', 'code', 'name'])->keyBy('code');
        $questions = PreEvaluationQuestion::query()->active()->ordered()->get()->groupBy('execution_need_code');

        $enabled = $activity->enabledExecutionNeeds();
        $needs = [];
        foreach (array_keys(ExecutionNeedType::MONTHLY_FIELDS) as $code) {
            if (! ExecutionNeedType::monthlyKeyAvailable($code, $availableCodes)) continue;
            $needs[$code] = $this->need($activity, $code, $code === 'certificates_thanks'
                ? self::CERTIFICATES_THANKS_NAME
                : ($types[$code]->name ?? ExecutionNeedType::CANONICAL_DEFINITIONS[$code]['name'] ?? $code), array_key_exists($code, $enabled), $questions->get($code, collect()));
        }

        // Needs added by the admin beyond the built-in monthly form fields.
        $customTypes = ExecutionNeedType::query()->availableFor(EventSubjectTypes::MONTHLY_ACTIVITY)->custom()->orderBy('sort_order')->get();
        if ($customTypes->isNotEmpty()) {
            $requested = $activity->executionNeeds()->where('is_required', true)->pluck('execution_need_type_id')->all();
            foreach ($customTypes as $type) {
                $needs[$type->code] = $this->need($activity, $type->code, $type->name, in_array($type->id, $requested, true), $questions->get($type->code, collect()));
            }
        }

        return $needs;
    }

    public function validationRules(MonthlyActivity $activity): array
    {
        $ratings = array_keys($this->ratingScale());
        $rules = [
            'needed' => ['required', 'array'],
            'detail' => ['nullable', 'array'],
            'need_notes' => ['nullable', 'array'],
            'need_notes.*' => ['nullable', 'string', 'max:1000'],
            'target_group_fit' => ['required', Rule::in($ratings)],
            'goals_fit' => ['required', Rule::in($ratings)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];

        foreach ($this->needsFor($activity) as $code => $need) {
            $rules["needed.$code"] = ['required', 'boolean'];
            if (! $need['selected']) continue;
            foreach ($need['questions'] as $question) {
                $rules["detail.{$question['id']}"] = ['required', 'boolean'];
            }
        }

        return $rules;
    }

    public function validationAttributes(MonthlyActivity $activity): array
    {
        $attributes = ['target_group_fit' => 'ملاءمة الفئة المستهدفة للمحتوى', 'goals_fit' => 'ملاءمة الفعالية لأهداف المركز'];
        foreach ($this->needsFor($activity) as $code => $need) {
            $attributes["needed.$code"] = 'هل الفعالية بحاجة إلى «'.$need['name'].'»';
            foreach ($need['questions'] as $question) {
                $attributes["detail.{$question['id']}"] = $need['name'].' — '.$question['name'];
            }
        }

        return $attributes;
    }

    public function submit(MonthlyActivity $activity, User $user, array $data): PreEvaluation
    {
        return DB::transaction(function () use ($activity, $user, $data) {
            MonthlyActivity::query()->whereKey($activity->id)->lockForUpdate()->first();
            if (! $this->isEligible($activity->fresh())) {
                throw ValidationException::withMessages(['activity' => $this->findFor($activity)
                    ? 'تم إجراء التقييم القبلي لهذه الفعالية مسبقًا.'
                    : 'التقييم القبلي متاح للفعاليات المعتمدة قبل تنفيذها فقط.']);
            }

            $answers = [];
            foreach ($this->needsFor($activity) as $code => $need) {
                $evaluator = filter_var(Arr::get($data, "needed.$code"), FILTER_VALIDATE_BOOLEAN);
                $note = Arr::get($data, "need_notes.$code");
                $answers[] = [
                    'execution_need_code' => $code,
                    'kind' => PreEvaluationAnswer::KIND_NEEDED,
                    'pre_evaluation_question_id' => null,
                    'question_text' => 'هل الفعالية بحاجة إلى «'.$need['name'].'»؟',
                    'evaluator_answer' => $evaluator,
                    'planner_answer' => $need['selected'],
                    'is_match' => $evaluator === $need['selected'],
                    'note' => filled($note) ? trim((string) $note) : null,
                ];
                if (! $need['selected']) continue;
                foreach ($need['questions'] as $question) {
                    $value = filter_var(Arr::get($data, "detail.{$question['id']}"), FILTER_VALIDATE_BOOLEAN);
                    $answers[] = [
                        'execution_need_code' => $code,
                        'kind' => PreEvaluationAnswer::KIND_DETAIL,
                        'pre_evaluation_question_id' => $question['id'],
                        'question_text' => $question['name'],
                        'evaluator_answer' => $value,
                        // The branch implicitly considers what it entered suitable.
                        'planner_answer' => true,
                        'is_match' => $value,
                        'note' => null,
                    ];
                }
            }

            $matched = count(array_filter($answers, fn ($a) => $a['is_match']));
            $scale = $this->ratingScale();
            $preEvaluation = PreEvaluation::create([
                'subject_type' => EventSubjectTypes::MONTHLY_ACTIVITY,
                'subject_id' => $activity->id,
                'branch_id' => $activity->branch_id,
                'evaluated_by' => $user->id,
                'questions_count' => count($answers),
                'matched_count' => $matched,
                'match_percent' => $answers === [] ? null : round($matched / count($answers) * 100, 2),
                'target_group_fit' => (int) $scale[$data['target_group_fit']]['score'],
                'goals_fit' => (int) $scale[$data['goals_fit']]['score'],
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'submitted_at' => now(),
            ]);
            $preEvaluation->answers()->createMany($answers);

            AuditLog::create([
                'user_id' => $user->id, 'action' => 'activity_pre_evaluated', 'module' => 'evaluation',
                'entity_type' => MonthlyActivity::class, 'entity_id' => $activity->id,
                'old_values' => null, 'new_values' => $preEvaluation->only(['match_percent', 'target_group_fit', 'goals_fit']),
            ]);

            return $preEvaluation->load('answers');
        });
    }

    /**
     * Notifies evaluation officers that an approved activity awaits pre-evaluation.
     */
    public function notifyEvaluationOfficers(MonthlyActivity $activity): void
    {
        $officers = User::role('evaluation_officer')->get()->filter(fn (User $user) => $user->can('evaluation.pre.submit'));
        if ($officers->isEmpty()) return;

        app(NotificationService::class)->notifyUsers(
            $officers,
            'activity_pre_evaluation_required',
            'فعالية بانتظار التقييم القبلي',
            'اعتُمدت الفعالية «'.$activity->title.'» وهي بانتظار التقييم القبلي قبل التنفيذ.',
            route('evaluations.pre.create', $activity),
            ['activity_id' => $activity->id]
        );
    }

    public function ratingLabel(?int $score): ?string
    {
        if ($score === null) return null;
        foreach ($this->ratingScale() as $rating) {
            if ((int) $rating['score'] === $score) return PostExecutionEvaluationService::label($rating);
        }

        return $score.'%';
    }

    private function need(MonthlyActivity $activity, string $code, string $name, bool $selected, $questions): array
    {
        $context = [];
        foreach ($questions as $question) {
            foreach ((array) $question->context_fields as $path => $label) {
                $value = data_get($activity, $path);
                if ($path === 'execution_needs_payload.media_coverage.types' && is_array($value)) {
                    $value = \App\Modules\Events\Services\EventGoalSelectionService::mediaCoverageTypeLabels($value);
                }
                if (is_array($value)) $value = implode('، ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $value));
                if (is_bool($value)) $value = $value ? 'نعم' : 'لا';
                if (filled($value)) $context[$label] = (string) $value;
            }
        }

        return [
            'code' => $code,
            'name' => $name,
            'selected' => $selected,
            'context' => $context,
            'questions' => $questions->map(fn (PreEvaluationQuestion $q) => ['id' => $q->id, 'name' => $q->name])->values()->all(),
        ];
    }
}
