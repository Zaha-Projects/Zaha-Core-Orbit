<?php

namespace App\Modules\Evaluation\Services;

use App\Models\ActivityEvaluation;
use App\Models\User;
use App\Modules\Evaluation\Contracts\EvaluableSubject;
use App\Modules\Evaluation\Models\DepartmentScore;
use App\Modules\Evaluation\Models\SatisfactionScore;
use App\Modules\Events\Models\EventSubjectTypes;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Post-execution evaluation entered by the followup officer next to the
 * weighted evaluation form: stakeholder satisfaction, suitable attendance,
 * plan conformity, impact and the internal departments (internal partners)
 * evaluation. The parts used by each subject (monthly activity, bazaar,
 * Ramadan iftar) come from config('evaluation.subjects').
 */
class PostExecutionEvaluationService
{
    public const NOT_APPLICABLE = 'not_applicable';

    public const SECTIONS = ['satisfaction', 'attendance', 'conformity', 'impact', 'departments'];

    private string $subjectType = EventSubjectTypes::MONTHLY_ACTIVITY;

    /** The same service for another subject type (monthly activity by default). */
    public function forSubject(string $subjectType): self
    {
        EventSubjectTypes::modelFor($subjectType);
        $copy = clone $this;
        $copy->subjectType = $subjectType;

        return $copy;
    }

    public function subjectType(): string
    {
        return $this->subjectType;
    }

    /** @return list<string> */
    public function sections(): array
    {
        $sections = config("evaluation.subjects.{$this->subjectType}.sections");

        return array_values(array_intersect(self::SECTIONS, is_array($sections) ? $sections : self::SECTIONS));
    }

    public function has(string $section): bool
    {
        return in_array($section, $this->sections(), true);
    }

    public function stakeholders(): array
    {
        if (! $this->has('satisfaction')) return [];
        $own = config("evaluation.subjects.{$this->subjectType}.stakeholders");

        return is_array($own) ? $own : (array) config('evaluation.satisfaction.stakeholders', []);
    }

    public function collectionMethods(): array
    {
        return (array) config('evaluation.satisfaction.collection_methods', []);
    }

    public function departments(): array
    {
        return $this->has('departments') ? (array) config('evaluation.departments', []) : [];
    }

    public function conformityItems(): array
    {
        return $this->has('conformity') ? (array) config('evaluation.conformity', []) : [];
    }

    public static function label(array $definition): string
    {
        return (string) ($definition[app()->getLocale() === 'ar' ? 'ar' : 'en'] ?? $definition['ar'] ?? '');
    }

    public function validationRules(): array
    {
        $rules = [];
        if ($this->has('satisfaction')) {
            $rules['satisfaction'] = ['required', 'array'];
        }
        if ($this->has('attendance')) {
            $rules['attendance'] = ['required', 'array'];
            $rules['attendance.total'] = ['required', 'integer', 'min:0', 'max:1000000'];
            $rules['attendance.suitable'] = ['required', 'integer', 'min:0', 'max:1000000', 'lte:attendance.total'];
        }
        if ($this->has('departments')) {
            $rules['departments'] = ['required', 'array'];
        }
        if ($this->has('conformity')) {
            $rules['conformity'] = ['required', 'array'];
            $rules['conformity.notes'] = ['nullable', 'string', 'max:1000'];
        }
        if ($this->has('impact')) {
            // Impact is entered manually until its formula is defined.
            $rules['impact'] = ['required', 'array'];
            $rules['impact.percent'] = ['required', 'numeric', 'between:0,100'];
            $rules['impact.notes'] = ['nullable', 'string', 'max:1000'];
        }

        foreach ($this->conformityItems() as $key => $item) {
            $rules["conformity.$key"] = ['required', Rule::in(array_keys((array) $item['options']))];
        }

        foreach ($this->stakeholders() as $key => $definition) {
            $notApplicable = (bool) ($definition['allows_not_applicable'] ?? false);
            $rules["satisfaction.$key"] = ['required', 'array'];
            $rules["satisfaction.$key.not_applicable"] = $notApplicable ? ['nullable', 'boolean'] : ['prohibited'];
            $rules["satisfaction.$key.percent"] = $notApplicable
                ? ["exclude_if:satisfaction.$key.not_applicable,1", 'required', 'numeric', 'between:0,100']
                : ['required', 'numeric', 'between:0,100'];
            $rules["satisfaction.$key.respondents_count"] = ['nullable', 'integer', 'min:0', 'max:1000000'];
            $rules["satisfaction.$key.collection_method"] = ['nullable', Rule::in(array_keys($this->collectionMethods()))];
            $rules["satisfaction.$key.notes"] = ['nullable', 'string', 'max:1000'];
        }

        foreach ($this->departments() as $department) {
            foreach ((array) ($department['items'] ?? []) as $code => $item) {
                $rules["departments.$code"] = ['required', 'array'];
                $rules["departments.$code.option"] = ['required', Rule::in([...array_keys((array) $item['options']), self::NOT_APPLICABLE])];
                $rules["departments.$code.notes"] = ['nullable', 'string', 'max:1000'];
            }
        }

        return $rules;
    }

    public function validationAttributes(): array
    {
        $attributes = [
            'attendance.total' => 'عدد الحضور الكلي',
            'impact.percent' => 'نسبة الأثر',
            'attendance.suitable' => 'عدد الحضور الملائم للفئة المستهدفة',
        ];
        foreach ($this->conformityItems() as $key => $item) {
            $attributes["conformity.$key"] = $item['ar'];
        }
        foreach ($this->stakeholders() as $key => $definition) {
            $attributes["satisfaction.$key.percent"] = 'نسبة '.$definition['ar'];
            $attributes["satisfaction.$key.respondents_count"] = 'عدد المستجيبين ('.$definition['ar'].')';
        }
        foreach ($this->departments() as $department) {
            foreach ((array) ($department['items'] ?? []) as $code => $item) {
                $attributes["departments.$code.option"] = $department['ar'].' — '.$item['ar'];
            }
        }

        return $attributes;
    }

    /**
     * Turns validated input into the rows to store and the computed percentages.
     */
    public function normalize(array $input): array
    {
        $satisfaction = [];
        foreach ($this->stakeholders() as $key => $definition) {
            $row = (array) ($input['satisfaction'][$key] ?? []);
            $applicable = ! (($definition['allows_not_applicable'] ?? false) && filter_var($row['not_applicable'] ?? false, FILTER_VALIDATE_BOOLEAN));
            if ($applicable && ! is_numeric($row['percent'] ?? null)) {
                throw ValidationException::withMessages(["satisfaction.$key.percent" => 'نسبة '.$definition['ar'].' مطلوبة.']);
            }
            $satisfaction[$key] = [
                'is_applicable' => $applicable,
                'percent' => $applicable ? round((float) $row['percent'], 2) : null,
                'respondents_count' => $applicable && filled($row['respondents_count'] ?? null) ? (int) $row['respondents_count'] : null,
                'collection_method' => $applicable ? ($row['collection_method'] ?? null ?: null) : null,
                'notes' => filled($row['notes'] ?? null) ? trim((string) $row['notes']) : null,
            ];
        }

        $total = $this->has('attendance') ? (int) Arr::get($input, 'attendance.total', 0) : null;
        $suitable = $this->has('attendance') ? (int) Arr::get($input, 'attendance.suitable', 0) : null;
        if ($total !== null && $suitable > $total) {
            throw ValidationException::withMessages(['attendance.suitable' => 'عدد الحضور الملائم لا يمكن أن يتجاوز عدد الحضور الكلي.']);
        }

        $departments = [];
        foreach ($this->departments() as $departmentKey => $department) {
            foreach ((array) ($department['items'] ?? []) as $code => $item) {
                $option = (string) Arr::get($input, "departments.$code.option", '');
                if ($option !== self::NOT_APPLICABLE && ! array_key_exists($option, (array) $item['options'])) {
                    throw ValidationException::withMessages(["departments.$code.option" => 'اختر تقييمًا للبند «'.$item['ar'].'».']);
                }
                $applicable = $option !== self::NOT_APPLICABLE;
                $departments[$code] = [
                    'department' => $departmentKey,
                    'option_code' => $option,
                    'is_applicable' => $applicable,
                    'score' => $applicable ? (float) $item['options'][$option]['score'] : null,
                    'notes' => filled(Arr::get($input, "departments.$code.notes")) ? trim((string) Arr::get($input, "departments.$code.notes")) : null,
                ];
            }
        }

        $conformity = [];
        foreach ($this->conformityItems() as $key => $item) {
            $option = (string) Arr::get($input, "conformity.$key", '');
            if (! array_key_exists($option, (array) $item['options'])) {
                throw ValidationException::withMessages(["conformity.$key" => 'اختر قيمة للبند «'.$item['ar'].'».']);
            }
            $conformity["{$key}_conformity"] = $option;
            $conformity["{$key}_conformity_score"] = (float) $item['options'][$option]['score'];
        }
        $conformity['impact_percent'] = $this->has('impact') && is_numeric(Arr::get($input, 'impact.percent')) ? round((float) Arr::get($input, 'impact.percent'), 2) : null;
        $conformity['impact_notes'] = $this->has('impact') && filled(Arr::get($input, 'impact.notes')) ? trim((string) Arr::get($input, 'impact.notes')) : null;
        $conformity['conformity_notes'] = $this->has('conformity') && filled(Arr::get($input, 'conformity.notes')) ? trim((string) Arr::get($input, 'conformity.notes')) : null;

        return [
            'satisfaction' => $satisfaction,
            'departments' => $departments,
            'totals' => $conformity + [
                'satisfaction_percent' => $this->average(array_column(array_filter($satisfaction, fn ($row) => $row['is_applicable']), 'percent')),
                'total_attendance_count' => $total,
                'suitable_attendance_count' => $suitable,
                'suitable_attendance_percent' => $total !== null && $total > 0 ? round($suitable / $total * 100, 2) : null,
                'departments_percent' => $this->departmentsPercent($departments),
            ],
        ];
    }

    public function persist(ActivityEvaluation $evaluation, EvaluableSubject $evaluated, array $normalized, User $user): void
    {
        $subject = ['subject_type' => $evaluated->evaluationSubjectType(), 'subject_id' => $evaluated->evaluationSubjectId()];

        foreach ($normalized['satisfaction'] as $stakeholder => $row) {
            SatisfactionScore::query()->updateOrCreate(
                $subject + ['stakeholder_type' => $stakeholder],
                $row + ['activity_evaluation_id' => $evaluation->id, 'entered_by' => $user->id]
            );
        }

        foreach ($normalized['departments'] as $code => $row) {
            DepartmentScore::query()->updateOrCreate(
                $subject + ['item_code' => $code],
                $row + ['activity_evaluation_id' => $evaluation->id, 'entered_by' => $user->id]
            );
        }

        $evaluation->forceFill($normalized['totals'])->save();
    }

    /**
     * Default form values: total attendance recorded at execution and
     * "not applicable" for department items whose execution need was not requested.
     */
    public function defaults(EvaluableSubject $subject): array
    {
        $requestedNeeds = $subject->requestedExecutionNeedCodes();
        $departments = [];
        foreach ($this->departments() as $department) {
            foreach ((array) ($department['items'] ?? []) as $code => $item) {
                $need = $item['need'] ?? null;
                $departments[$code] = ['option' => $need && ! in_array($need, $requestedNeeds, true) ? self::NOT_APPLICABLE : null];
            }
        }

        $satisfaction = [];
        $legacy = SatisfactionScore::query()
            ->where('subject_type', $subject->evaluationSubjectType())
            ->where('subject_id', $subject->evaluationSubjectId())
            ->get()
            ->keyBy('stakeholder_type');
        foreach ($this->stakeholders() as $key => $definition) {
            $satisfaction[$key] = ['percent' => $legacy[$key]->percent ?? null];
        }

        $total = $subject->evaluationAttendanceCount();

        return [
            'satisfaction' => $satisfaction,
            'attendance' => ['total' => $total, 'suitable' => null],
            'departments' => $departments,
        ];
    }

    /**
     * What the plan said, shown next to the conformity questions.
     */
    public function planned(EvaluableSubject $subject): array
    {
        return $subject->evaluationPlanned();
    }

    /**
     * Read model for the evaluation page.
     */
    public function summary(ActivityEvaluation $evaluation): array
    {
        if (($evaluation->subject_type ?: EventSubjectTypes::MONTHLY_ACTIVITY) !== $this->subjectType) {
            return $this->forSubject($evaluation->subject_type ?: EventSubjectTypes::MONTHLY_ACTIVITY)->summary($evaluation);
        }
        $satisfactionRows = SatisfactionScore::query()->where('activity_evaluation_id', $evaluation->id)->get()->keyBy('stakeholder_type');
        $departmentRows = DepartmentScore::query()->where('activity_evaluation_id', $evaluation->id)->get()->keyBy('item_code');

        $satisfaction = [];
        foreach ($this->stakeholders() as $key => $definition) {
            if ($row = $satisfactionRows->get($key)) {
                $satisfaction[] = [
                    'label' => self::label($definition),
                    'is_applicable' => $row->is_applicable,
                    'percent' => $row->percent,
                    'respondents_count' => $row->respondents_count,
                    'collection_method' => $row->collection_method ? self::label($this->collectionMethods()[$row->collection_method] ?? []) : null,
                    'notes' => $row->notes,
                ];
            }
        }

        $departments = [];
        foreach ($this->departments() as $departmentKey => $department) {
            $items = [];
            foreach ((array) ($department['items'] ?? []) as $code => $item) {
                if (! $row = $departmentRows->get($code)) continue;
                $items[] = [
                    'label' => self::label($item),
                    'is_applicable' => $row->is_applicable,
                    'option' => $row->is_applicable ? self::label($item['options'][$row->option_code] ?? ['ar' => $row->option_code, 'en' => $row->option_code]) : null,
                    'score' => $row->score,
                    'notes' => $row->notes,
                ];
            }
            if ($items === []) continue;
            $departments[] = [
                'label' => self::label($department),
                'percent' => $this->average(array_column(array_filter($items, fn ($i) => $i['is_applicable']), 'score')),
                'items' => $items,
            ];
        }

        $conformity = [];
        foreach ($this->conformityItems() as $key => $item) {
            $option = $evaluation->{"{$key}_conformity"};
            if ($option === null) continue;
            $conformity[] = [
                'label' => self::label($item),
                'option' => self::label($item['options'][$option] ?? ['ar' => $option, 'en' => $option]),
                'score' => $evaluation->{"{$key}_conformity_score"},
            ];
        }

        return [
            'sections' => $this->sections(),
            'has_data' => $satisfaction !== [] || $departments !== [] || $conformity !== [] || $evaluation->total_attendance_count !== null || $evaluation->impact_percent !== null
                || $evaluation->occupancy_percent !== null || $evaluation->collection_percent !== null || $evaluation->meals_fulfilment_percent !== null,
            'conformity' => $conformity,
            'conformity_notes' => $evaluation->conformity_notes,
            'satisfaction' => $satisfaction,
            'departments' => $departments,
        ];
    }

    private function departmentsPercent(array $rows): ?float
    {
        $perDepartment = [];
        foreach ($rows as $row) {
            if ($row['is_applicable']) $perDepartment[$row['department']][] = $row['score'];
        }

        return $this->average(array_map(fn ($scores) => array_sum($scores) / count($scores), $perDepartment));
    }

    private function average(array $values): ?float
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null));

        return $values === [] ? null : round(array_sum(array_map('floatval', $values)) / count($values), 2);
    }
}
