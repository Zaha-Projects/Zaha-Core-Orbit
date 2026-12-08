<?php

namespace App\Modules\Events\Services;

use App\Modules\Events\Models\EventGoal;
use App\Modules\Events\Models\ExecutionNeedType;
use App\Modules\Events\Models\MonthlyActivity;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Event goals ("الهدف من إقامة الفعالية") for monthly activities.
 *
 * Owns the request contract (event_goal_ids[], event_goal_other,
 * event_goal_amount, is_national_occasion, media_coverage_types[],
 * media_coverage_other), the goal → mandatory execution need link, and the
 * persistence of the selections.
 */
class EventGoalSelectionService
{
    public function validationRules(): array
    {
        return [
            'event_goal_ids' => ['required', 'array', 'min:1'],
            'event_goal_ids.*' => ['integer', 'distinct', 'exists:event_goals,id'],
            'event_goal_other' => ['nullable', 'string', 'max:255'],
            'event_goal_amount' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'is_national_occasion' => ['nullable', 'boolean'],
            'media_coverage_types' => ['nullable', 'array'],
            'media_coverage_types.*' => ['string', 'distinct', Rule::in(array_keys(self::mediaCoverageTypes()))],
            'media_coverage_other' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function mediaCoverageTypes(): array
    {
        return (array) config('execution_needs.media_coverage_types', []);
    }

    public static function mediaCoverageTypeLabels(array $codes): array
    {
        $types = self::mediaCoverageTypes();

        return collect($codes)
            ->map(fn ($code) => $types[$code]['label'] ?? null)
            ->filter()
            ->values()
            ->all();
    }

    /** Goals the form may offer: active monthly goals plus any already selected on this activity. */
    public function goalsForMonthlyForm(?MonthlyActivity $activity = null): Collection
    {
        $historicIds = $activity?->exists ? $activity->eventGoals()->pluck('event_goals.id') : collect();

        return EventGoal::query()
            ->where(function ($query) use ($historicIds) {
                $query->where(fn ($available) => $available->active()->forMonthlyActivities())
                    ->orWhereIn('id', $historicIds);
            })
            ->ordered()
            ->get();
    }

    /**
     * Validate the goal selection against the catalogue and the rest of the
     * submitted plan, and normalise the goal fields in $data.
     *
     * @throws ValidationException
     */
    public function normalizeMonthlySelection(array &$data, ?MonthlyActivity $activity = null, array $customExecutionNeeds = []): void
    {
        $selectedIds = collect($data['event_goal_ids'] ?? [])->filter(fn ($id) => filled($id))->map(fn ($id) => (int) $id)->unique()->values();
        $allowed = $this->goalsForMonthlyForm($activity)->whereIn('id', $selectedIds->all());
        $errors = [];

        if ($allowed->count() !== $selectedIds->count()) {
            $errors['event_goal_ids'] = 'تتضمن أهداف الفعالية قيمة غير متاحة للخطط الشهرية.';
        }

        $hasOther = $allowed->contains(fn (EventGoal $goal) => $goal->is_other);
        $needsAmount = $allowed->contains(fn (EventGoal $goal) => $goal->requires_amount);

        if ($hasOther && blank($data['event_goal_other'] ?? null)) {
            $errors['event_goal_other'] = 'يرجى توضيح الهدف عند اختيار «أخرى».';
        }
        if ($needsAmount && blank($data['event_goal_amount'] ?? null)) {
            $errors['event_goal_amount'] = 'يرجى إدخال مقدار الإيراد المتوقع.';
        }

        $availableNeedCodes = ExecutionNeedType::monthlyAvailableCodes();
        foreach ($allowed as $goal) {
            $needCode = (string) $goal->required_execution_need_code;
            if ($needCode === '' || ! ExecutionNeedType::monthlyKeyAvailable($needCode, $availableNeedCodes)) {
                continue;
            }
            if (! $this->monthlyNeedSelected($needCode, $data, $customExecutionNeeds)) {
                $field = $this->monthlyNeedField($needCode) ?? 'event_goal_ids';
                $needName = ExecutionNeedType::query()->where('code', $needCode)->value('name') ?? $needCode;
                $errors[$field] = "احتياج «{$needName}» إلزامي عند اختيار هدف «{$goal->name}».";
            }
        }

        $mediaTypes = collect($data['media_coverage_types'] ?? [])->filter()->values();
        if (! empty($data['needs_media_coverage'])) {
            if ($mediaTypes->isEmpty()) {
                $errors['media_coverage_types'] = 'يرجى تحديد نوع التغطية الإعلامية.';
            }
            $otherTypeCodes = collect(self::mediaCoverageTypes())->filter(fn ($type) => ! empty($type['is_other']))->keys();
            if ($mediaTypes->intersect($otherTypeCodes)->isNotEmpty() && blank($data['media_coverage_other'] ?? null)) {
                $errors['media_coverage_other'] = 'يرجى توضيح نوع التغطية الإعلامية الأخرى.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $data['event_goal_ids'] = $selectedIds->all();
        $data['event_goal_other'] = $hasOther ? trim((string) $data['event_goal_other']) : null;
        $data['event_goal_amount'] = $needsAmount ? round((float) $data['event_goal_amount'], 2) : null;
        $data['is_national_occasion'] = (bool) ($data['is_national_occasion'] ?? false);
    }

    /** Media coverage section stored in execution_needs_payload.media_coverage. */
    public function mediaCoveragePayload(array $data): array
    {
        $enabled = (bool) ($data['needs_media_coverage'] ?? false);
        $types = $enabled ? collect($data['media_coverage_types'] ?? [])->filter()->unique()->values()->all() : [];
        $otherCodes = collect(self::mediaCoverageTypes())->filter(fn ($type) => ! empty($type['is_other']))->keys()->all();
        $hasOther = array_intersect($types, $otherCodes) !== [];

        return [
            'need_code' => 'media_coverage',
            'future_cycle_id' => null,
            'types' => $types,
            'other' => $hasOther ? trim((string) ($data['media_coverage_other'] ?? '')) : null,
        ];
    }

    public function syncMonthly(MonthlyActivity $activity, array $data): void
    {
        $goals = EventGoal::query()->whereKey($data['event_goal_ids'] ?? [])->get();

        $activity->eventGoals()->sync($goals->mapWithKeys(fn (EventGoal $goal) => [
            $goal->id => [
                'custom_text' => $goal->is_other ? ($data['event_goal_other'] ?? null) : null,
                'amount' => $goal->requires_amount ? ($data['event_goal_amount'] ?? null) : null,
            ],
        ])->all());
    }

    /** Old-input shape used to prefill the planning form. */
    public function prefill(MonthlyActivity $activity): array
    {
        $goals = $activity->eventGoals()->get();

        return [
            'event_goal_ids' => $goals->pluck('id')->all(),
            'event_goal_other' => optional($goals->first(fn ($goal) => $goal->is_other))->pivot?->custom_text,
            'event_goal_amount' => optional($goals->first(fn ($goal) => $goal->requires_amount))->pivot?->amount,
            'is_national_occasion' => (int) $activity->is_national_occasion,
            'media_coverage_types' => (array) data_get($activity->execution_needs_payload, 'media_coverage.types', []),
            'media_coverage_other' => data_get($activity->execution_needs_payload, 'media_coverage.other'),
        ];
    }

    private function monthlyNeedField(string $needCode): ?string
    {
        if (in_array($needCode, ['certificates', 'thanks_letters'], true)) {
            return ExecutionNeedType::MONTHLY_FIELDS['certificates_thanks'];
        }

        return ExecutionNeedType::MONTHLY_FIELDS[$needCode] ?? null;
    }

    private function monthlyNeedSelected(string $needCode, array $data, array $customExecutionNeeds): bool
    {
        $field = $this->monthlyNeedField($needCode);
        if ($field !== null) {
            return ! empty($data[$field]);
        }

        // Administrator-defined (custom) needs are chosen in custom_execution_needs.
        $typeId = ExecutionNeedType::query()->where('code', $needCode)->value('id');

        return collect($customExecutionNeeds)->contains(
            fn ($row) => (int) ($row['execution_need_type_id'] ?? 0) === (int) $typeId && (bool) ($row['is_required'] ?? false)
        );
    }
}
