<?php

namespace App\Modules\Evaluation\Services;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Evaluation\Models\ImpactMeasure;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quarterly impact measurement per branch (config evaluation.impact).
 *
 * Indicator score = min(achieved ÷ target, 1) × 100, or null while either value is missing.
 * Branch quarter score = average of its scored indicators; indicators without a score are left out.
 */
class ImpactMeasureService
{
    public function indicators(): array
    {
        return (array) config('evaluation.impact.indicators', []);
    }

    public function unit(string $indicatorCode): array
    {
        $unit = $this->indicators()[$indicatorCode]['unit'] ?? 'percent';

        return (array) config('evaluation.impact.units.'.$unit, []) + ['key' => $unit];
    }

    /** Selectable years: from the configured first year to next year. */
    public function years(): array
    {
        return range((int) config('evaluation.impact.first_year', 2025), (int) now()->year + 1);
    }

    public function quarterRules(): array
    {
        $years = $this->years();

        return [
            'year' => ['nullable', 'integer', 'between:'.min($years).','.max($years)],
            'quarter' => ['nullable', 'integer', 'between:1,4'],
        ];
    }

    /**
     * @return array{year:int,quarter:int,label:string,from:Carbon,to:Carbon,state:string,query:array}
     *         state: upcoming | current | complete
     */
    public function resolveQuarter(array $input): array
    {
        $year = (int) ($input['year'] ?? now()->year);
        $quarter = (int) ($input['quarter'] ?? now()->quarter);
        $from = Carbon::create($year, ($quarter - 1) * 3 + 1, 1)->startOfDay();
        $to = $from->copy()->addMonths(2)->endOfMonth();
        $state = now()->lt($from) ? 'upcoming' : (now()->gt($to) ? 'complete' : 'current');

        return [
            'year' => $year,
            'quarter' => $quarter,
            'label' => "الربع {$quarter} — {$year}",
            'from' => $from,
            'to' => $to,
            'state' => $state,
            'query' => ['year' => $year, 'quarter' => $quarter],
        ];
    }

    /** Validation rules for the entry form of one branch and quarter. */
    public function entryRules(): array
    {
        $rules = [];
        foreach (array_keys($this->indicators()) as $code) {
            $unit = $this->unit($code);
            $number = $unit['key'] === 'count' ? 'integer' : 'numeric';
            $rules["measures.$code.achieved"] = ['nullable', $number, 'min:0', 'max:'.$unit['max']];
            $rules["measures.$code.target"] = ['nullable', $number, 'gt:0', 'max:'.$unit['max']];
            $rules["measures.$code.notes"] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    /**
     * Arabic messages for the entry rules. lang/ar/validation.php has no numeric
     * max/min/gt/integer lines, so without these the screen would show English.
     */
    public function entryMessages(): array
    {
        return [
            'integer' => 'يجب أن يكون :attribute عدداً صحيحاً بلا كسور.',
            'numeric' => 'يجب أن يكون :attribute رقماً.',
            'min' => 'لا يمكن أن يكون :attribute أقل من :min.',
            'gt' => 'يجب أن يكون :attribute أكبر من صفر.',
            'max' => 'لا يمكن أن يتجاوز :attribute :max.',
            'measures.*.notes.max' => 'يجب ألا تتجاوز :attribute :max حرف.',
            'string' => 'يجب أن تكون :attribute نصاً.',
        ];
    }

    /** Arabic attribute names so validation messages name the indicator, not the field key. */
    public function entryAttributes(): array
    {
        $attributes = [];
        foreach ($this->indicators() as $code => $indicator) {
            $attributes["measures.$code.achieved"] = 'المتحقق — '.$indicator['ar'];
            $attributes["measures.$code.target"] = 'المستهدف — '.$indicator['ar'];
            $attributes["measures.$code.notes"] = 'ملاحظات — '.$indicator['ar'];
        }

        return $attributes;
    }

    public function score($achieved, $target): ?float
    {
        if ($achieved === null || $target === null || (float) $target <= 0) {
            return null;
        }

        return round(min((float) $achieved / (float) $target, 1) * 100, 2);
    }

    /** Average of the non-null scores, or null when none is scored. */
    public function average(iterable $scores): ?float
    {
        $values = collect($scores)->filter(fn ($score) => $score !== null);

        return $values->isEmpty() ? null : round((float) $values->avg(), 2);
    }

    /**
     * One branch's indicators for a quarter.
     *
     * @return array{measures: array<string, array>, score: ?float, filled: int, has_data: bool}
     */
    public function branchSummary(Collection $records): array
    {
        $records = $records->keyBy('indicator_code');
        $measures = [];
        foreach (array_keys($this->indicators()) as $code) {
            $record = $records->get($code);
            $measures[$code] = [
                'achieved' => $record?->achieved_value,
                'target' => $record?->target_value,
                'notes' => $record?->notes,
                'score' => $this->score($record?->achieved_value, $record?->target_value),
                'updated_at' => $record?->updated_at,
                'updated_by' => $record?->updatedBy?->name,
            ];
        }

        return [
            'measures' => $measures,
            'score' => $this->average(array_column($measures, 'score')),
            'filled' => count(array_filter($measures, fn (array $measure) => $measure['score'] !== null)),
            'has_data' => $records->isNotEmpty(),
        ];
    }

    /**
     * Every branch for one quarter, plus the per-indicator and overall averages.
     *
     * @return array{rows: array<int, array>, indicator_averages: array<string, ?float>, overall: ?float, branches_with_data: int}
     */
    public function matrix(int $year, int $quarter): array
    {
        $records = ImpactMeasure::query()->forQuarter($year, $quarter)->with('updatedBy:id,name')->get()->groupBy('branch_id');

        $rows = [];
        foreach (Branch::query()->orderBy('name')->get(['id', 'name']) as $branch) {
            $rows[] = ['branch_id' => $branch->id, 'branch' => $branch->name] + $this->branchSummary($records->get($branch->id, collect()));
        }

        $indicatorAverages = [];
        foreach (array_keys($this->indicators()) as $code) {
            $indicatorAverages[$code] = $this->average(array_map(fn (array $row) => $row['measures'][$code]['score'], $rows));
        }

        return [
            'rows' => $rows,
            'indicator_averages' => $indicatorAverages,
            'overall' => $this->average(array_column($rows, 'score')),
            'branches_with_data' => count(array_filter($rows, fn (array $row) => $row['score'] !== null)),
        ];
    }

    public function forBranch(Branch $branch, int $year, int $quarter): array
    {
        return $this->branchSummary(
            ImpactMeasure::query()->forQuarter($year, $quarter)->where('branch_id', $branch->id)->with('updatedBy:id,name')->get()
        );
    }

    /**
     * Saves the entered indicators of one branch and quarter in one transaction.
     * An indicator left completely empty (no achieved, target or notes) removes its stored row.
     *
     * @param array<string, array{achieved?:mixed,target?:mixed,notes?:mixed}> $measures validated input
     */
    public function save(Branch $branch, int $year, int $quarter, array $measures, User $user): void
    {
        DB::transaction(function () use ($branch, $year, $quarter, $measures, $user) {
            foreach (array_keys($this->indicators()) as $code) {
                $input = $measures[$code] ?? [];
                $values = [
                    'achieved_value' => $this->blankToNull($input['achieved'] ?? null),
                    'target_value' => $this->blankToNull($input['target'] ?? null),
                    'notes' => $this->blankToNull(isset($input['notes']) ? trim((string) $input['notes']) : null),
                ];
                $key = ['branch_id' => $branch->id, 'year' => $year, 'quarter' => $quarter, 'indicator_code' => $code];
                $record = ImpactMeasure::query()->where($key)->lockForUpdate()->first();

                if (array_filter($values, fn ($value) => $value !== null) === []) {
                    if ($record) {
                        $record->delete();
                    }
                    continue;
                }

                if ($record) {
                    $record->fill($values + ['updated_by' => $user->id]);
                    if ($record->isDirty()) {
                        $record->save();
                    }
                    continue;
                }

                ImpactMeasure::query()->create($key + $values + ['entered_by' => $user->id, 'updated_by' => $user->id]);
            }
        });
    }

    /** Display value: "85.5 ٪" for percent indicators, "1,840 فرد" for counts, "—" when empty. */
    public function formatValue($value, string $indicatorCode): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $unit = $this->unit($indicatorCode);
        $number = $unit['key'] === 'count'
            ? number_format((float) $value)
            : rtrim(rtrim(number_format((float) $value, 2), '0'), '.');

        return $number.' '.($unit['ar'] ?? '');
    }

    /** Input value without trailing zeros or separators ("85.00" => "85"), empty when null. */
    public function inputValue($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    public function formatScore(?float $score): string
    {
        return $score === null ? '—' : rtrim(rtrim(number_format($score, 1), '0'), '.').'%';
    }

    /** Colour band of a score, shared by every badge and bar of the screen. */
    public function tone(?float $score): string
    {
        if ($score === null) {
            return 'none';
        }

        return $score >= 85 ? 'good' : ($score >= 60 ? 'warn' : 'bad');
    }

    private function blankToNull($value)
    {
        return $value === null || $value === '' ? null : $value;
    }
}
