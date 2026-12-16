<?php

namespace App\Modules\Evaluation\Services;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Evaluation\Models\EventReview;
use App\Modules\Evaluation\Models\MonthlySheet;
use App\Modules\Events\Models\MonthlyActivity;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monthly branch evaluation sheet (config evaluation.sheet), the five axes of
 * "شاشة تقييم الفعاليات":
 *
 *  1. Event   = weighted(needs 50, place 15, satisfaction 35) per executed activity; branch month = average.
 *               need = mean(planning rating, after-execution rating), only for requested needs.
 *  2. Plan    = weighted(innovation 25, agenda match 30, scope 20, sync 25).
 *  3. Depts   = mean of the eight files, each the mean of its criteria.
 *  4. Impact  = quarterly impact score (ImpactMeasureService), counted only once its quarter is complete.
 *  5. Users   = mean of the four account roles, each the mean of its tasks (duration, delays).
 *  Overall    = weighted(35, 20, 15, 15, 15).
 *
 * Every average leaves out what has no value, so an empty part is excluded, never zeroed.
 */
class EvaluationSheetService
{
    public const SECTIONS = ['plan', 'departments', 'accounts'];

    private const MONTHS = [1 => 'كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'];

    private const PLAN_FIELDS = ['outcount', 'outtop', 'taken', 'required', 'covered', 'target'];

    public function __construct(
        private BranchScorecardService $scorecard,
        private ImpactMeasureService $impact,
    ) {
    }

    /* ---------------------------------------------------------------- config */

    public function config(string $key, $default = [])
    {
        return config('evaluation.sheet.'.$key, $default);
    }

    /** Options of a rating scale: value => label. */
    public function scale(string $name): array
    {
        return (array) $this->config('scales.'.$name);
    }

    public function needPlanScale(string $code): string
    {
        return $code === 'media' ? 'media_plan' : 'plan';
    }

    public function monthName(int $month): string
    {
        return self::MONTHS[$month] ?? (string) $month;
    }

    public function months(): array
    {
        return self::MONTHS;
    }

    public function years(): array
    {
        return range((int) $this->config('first_year', 2025), (int) now()->year + 1);
    }

    public function periodRules(): array
    {
        $years = $this->years();

        return [
            'year' => ['nullable', 'integer', 'between:'.min($years).','.max($years)],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ];
    }

    /** @return array{year:int,month:int,label:string,from:Carbon,to:Carbon,quarter:int,query:array} */
    public function resolvePeriod(array $input): array
    {
        $year = (int) ($input['year'] ?? now()->year);
        $month = (int) ($input['month'] ?? now()->month);
        $from = Carbon::create($year, $month, 1)->startOfDay();

        return [
            'year' => $year,
            'month' => $month,
            'label' => $this->monthName($month).' '.$year,
            'from' => $from,
            'to' => $from->copy()->endOfMonth(),
            'quarter' => (int) ceil($month / 3),
            'query' => ['year' => $year, 'month' => $month],
        ];
    }

    /* --------------------------------------------------------------- scoring */

    public function num($value): ?float
    {
        return $value === null || $value === '' || ! is_numeric($value) ? null : (float) $value;
    }

    /** Mean of the non-null values, or null when none. */
    public function mean(iterable $values): ?float
    {
        $kept = collect($values)->filter(fn ($value) => $value !== null);

        return $kept->isEmpty() ? null : round((float) $kept->avg(), 2);
    }

    /** Weighted mean of [value, weight] pairs; pairs without a value or weight drop out. */
    public function weighted(array $parts): ?float
    {
        $sum = 0.0;
        $weights = 0.0;
        foreach ($parts as [$value, $weight]) {
            if ($value !== null && $weight > 0) {
                $sum += $value * $weight;
                $weights += $weight;
            }
        }

        return $weights > 0 ? round($sum / $weights, 2) : null;
    }

    private function ratio(?float $part, ?float $whole): ?float
    {
        return $part !== null && $whole !== null && $whole > 0 ? min($part / $whole, 1) * 100 : null;
    }

    /** Score of one requested need: mean(planning, after execution). Volunteers use their own sub-form. */
    public function needScore(string $code, array $need): ?float
    {
        if (empty($need['req'])) {
            return null;
        }
        if ($code === 'vol') {
            $planning = $this->mean([$this->num($need['plan'] ?? null), $this->num($need['src'] ?? null)]);
            $supplied = $this->ratio($this->num($need['given'] ?? null), $this->num($need['need'] ?? null));
            $execution = $this->mean([$supplied, $this->num($need['fit'] ?? null)]);
        } else {
            $planning = $this->num($need['plan'] ?? null);
            $execution = $this->num($need['exec'] ?? null);
        }

        return $this->mean([$planning, $execution]);
    }

    /**
     * Scores of one event review (null review = not reviewed).
     *
     * @return array{rows: array<string, ?float>, needs: ?float, place: ?float, sat: ?float, event: ?float, requested: int}
     */
    public function eventScores(?EventReview $review): array
    {
        $needs = (array) ($review?->needs ?? []);
        $rows = [];
        foreach (array_keys($this->config('needs')) as $code) {
            $rows[$code] = $this->needScore($code, (array) ($needs[$code] ?? []));
        }
        $satisfaction = (array) ($review?->satisfaction ?? []);
        $parts = [
            'needs' => $this->mean($rows),
            'place' => $review?->place === null ? null : (float) $review->place,
            'sat' => $this->mean(array_map(fn ($code) => $this->num($satisfaction[$code] ?? null), array_keys($this->config('satisfaction')))),
        ];
        $weights = $this->config('weights.event');

        return ['rows' => $rows] + $parts + [
            'event' => $this->weighted(array_map(fn ($key) => [$parts[$key], $weights[$key] ?? 0], array_keys($parts))),
            'requested' => count(array_filter($needs, fn ($need) => ! empty($need['req']))),
        ];
    }

    /** Working days between two dates (weekend days skipped), regardless of order. */
    public function workingDays(CarbonInterface $first, CarbonInterface $second): int
    {
        [$from, $to] = $first->lessThan($second) ? [$first, $second] : [$second, $first];
        $to = $to->copy()->startOfDay();
        $weekend = (array) $this->config('weekend', [5, 6]);
        $days = 0;
        for ($day = $from->copy()->startOfDay()->addDay(); $day->lte($to); $day->addDay()) {
            if (! in_array($day->dayOfWeek, $weekend, true)) {
                $days++;
            }
        }

        return $days;
    }

    public function syncBand(int $days): float
    {
        foreach ((array) $this->config('sync_bands') as $limit => $score) {
            if ($days <= $limit) {
                return (float) $score;
            }
        }

        return 0.0;
    }

    /** @return array{inno: ?float, match: ?float, scope: ?float, sync: ?float, plan: ?float} */
    public function planScores(array $plan, array $syncRows): array
    {
        $count = $this->num($plan['outcount'] ?? null);
        $top = $this->num($plan['outtop'] ?? null);
        $parts = [
            'inno' => $count === null ? null : ($count > 0 ? ($top === null ? null : max(0, min($top, 100))) : 0.0),
            'match' => $this->ratio($this->num($plan['taken'] ?? null), $this->num($plan['required'] ?? null)),
            'scope' => $this->ratio($this->num($plan['covered'] ?? null), $this->num($plan['target'] ?? null)),
            'sync' => $this->mean(array_column($syncRows, 'score')),
        ];
        $parts = array_map(fn ($value) => $value === null ? null : round($value, 2), $parts);
        $weights = $this->config('weights.plan');

        return $parts + ['plan' => $this->weighted(array_map(fn ($key) => [$parts[$key], $weights[$key] ?? 0], array_keys($parts)))];
    }

    /** @return array{files: array<string, ?float>, dept: ?float} */
    public function departmentScores(array $departments): array
    {
        $files = [];
        foreach ($this->config('departments') as $code => $file) {
            $files[$code] = $this->mean(array_map(fn ($value) => $this->num($value), (array) ($departments[$code] ?? [])));
        }

        return ['files' => $files, 'dept' => $this->mean($files)];
    }

    /** @return array{tasks: array<string, array<string, ?float>>, roles: array<string, ?float>, users: ?float} */
    public function accountScores(array $accounts): array
    {
        $tasks = [];
        $roles = [];
        foreach ($this->config('accounts') as $role => $definition) {
            foreach (array_keys($definition['tasks']) as $task) {
                $values = (array) ($accounts[$role]['tasks'][$task] ?? []);
                $tasks[$role][$task] = $this->mean([$this->num($values['dur'] ?? null), $this->num($values['late'] ?? null)]);
            }
            $roles[$role] = $this->mean($tasks[$role]);
        }

        return ['tasks' => $tasks, 'roles' => $roles, 'users' => $this->mean($roles)];
    }

    /**
     * Impact of the month's quarter; only counted in the overall score once the quarter is complete.
     *
     * @return array{score: ?float, counted: bool, quarter: array}
     */
    public function impactFor(Branch $branch, array $period): array
    {
        $quarter = $this->impact->resolveQuarter(['year' => $period['year'], 'quarter' => $period['quarter']]);
        $score = $this->impact->forBranch($branch, $quarter['year'], $quarter['quarter'])['score'];

        return ['score' => $score, 'counted' => $quarter['state'] === 'complete', 'quarter' => $quarter];
    }

    /** Overall score of the five axes (impact only when counted). */
    public function overall(array $axes): ?float
    {
        $weights = $this->config('weights.final');

        return $this->weighted(array_map(fn ($key) => [$axes[$key] ?? null, $weights[$key] ?? 0], array_keys($weights)));
    }

    /* ------------------------------------------------------------------ data */

    /** Executed activities of the period (same selection as the branch scorecard), grouped by branch id. */
    private function activitiesByBranch(array $period): Collection
    {
        $activities = $this->scorecard->executedActivities($period['from'], $period['to']);
        $reviews = EventReview::query()->whereIn('monthly_activity_id', $activities->pluck('id'))->with('updatedBy:id,name')->get()->keyBy('monthly_activity_id');
        $activities->each(fn (MonthlyActivity $activity) => $activity->setRelation('sheetReview', $reviews->get($activity->id)));

        return $activities->sortBy(fn ($activity) => (string) ($activity->actual_date ?? $activity->proposed_date))->groupBy('branch_id');
    }

    /** Activities executed in the month that are tied to an agenda event, with their working-day gap. */
    public function syncRows(Collection $activities): array
    {
        $rows = [];
        foreach ($activities as $activity) {
            $agendaDate = $activity->agendaEvent?->event_date;
            $executed = $activity->actual_date ?? $activity->proposed_date;
            if (! $agendaDate || ! $executed) {
                continue;
            }
            $days = $this->workingDays(Carbon::parse($agendaDate), Carbon::parse($executed));
            $rows[] = [
                'title' => $activity->title,
                'agenda_date' => Carbon::parse($agendaDate),
                'executed_date' => Carbon::parse($executed),
                'days' => $days,
                'score' => $this->syncBand($days),
            ];
        }

        return $rows;
    }

    /** Values the system can already count for the plan form, offered as suggestions. */
    private function planHints(Collection $activities): array
    {
        $outside = $activities->filter(fn ($activity) => ! $activity->agenda_event_id);
        $top = $outside->map(fn ($activity) => $this->eventScores($activity->sheetReview)['event'])->filter(fn ($score) => $score !== null)->max();

        return [
            'outcount' => $outside->count(),
            'outtop' => $top === null ? null : round($top, 2),
            'taken' => $activities->count() - $outside->count(),
        ];
    }

    /** Everything one branch's sheet shows for one month. */
    public function branchSheet(Branch $branch, array $period): array
    {
        $activities = $this->activitiesByBranch($period)->get($branch->id, collect())->values();
        $sheet = MonthlySheet::query()->where(['branch_id' => $branch->id, 'year' => $period['year'], 'month' => $period['month']])->with('updatedBy:id,name')->first();

        return $this->compose($branch, $period, $activities, $sheet) + [
            'activities' => $activities,
            'sheet' => $sheet,
            'hints' => $this->planHints($activities),
        ];
    }

    /** All branches for one month, best overall score first, branches without any data last. */
    public function overview(array $period): array
    {
        $activities = $this->activitiesByBranch($period);
        $sheets = MonthlySheet::query()->where(['year' => $period['year'], 'month' => $period['month']])->get()->keyBy('branch_id');

        $rows = Branch::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Branch $branch) => ['branch' => $branch] + $this->compose($branch, $period, $activities->get($branch->id, collect()), $sheets->get($branch->id)))
            ->sortBy(fn (array $row) => $row['overall'] === null ? PHP_INT_MAX : -$row['overall'])
            ->values()
            ->all();

        $axes = array_keys($this->config('weights.final'));

        return [
            'rows' => $rows,
            'averages' => array_combine($axes, array_map(fn ($axis) => $this->mean(array_map(fn ($row) => $row['axes'][$axis], $rows)), $axes)),
            'overall' => $this->mean(array_column($rows, 'overall')),
            'with_data' => count(array_filter($rows, fn ($row) => $row['overall'] !== null)),
        ];
    }

    private function compose(Branch $branch, array $period, Collection $activities, ?MonthlySheet $sheet): array
    {
        $events = $activities->mapWithKeys(fn ($activity) => [$activity->id => $this->eventScores($activity->sheetReview)])->all();
        $syncRows = $this->syncRows($activities);
        $plan = $this->planScores((array) ($sheet?->plan ?? []), $syncRows);
        $departments = $this->departmentScores((array) ($sheet?->departments ?? []));
        $accounts = $this->accountScores((array) ($sheet?->accounts ?? []));
        $impact = $this->impactFor($branch, $period);
        $reviewed = array_filter($events, fn ($scores) => $scores['event'] !== null);

        $axes = [
            'event' => $this->mean(array_column($reviewed, 'event')),
            'plan' => $plan['plan'],
            'dept' => $departments['dept'],
            'impact' => $impact['counted'] ? $impact['score'] : null,
            'users' => $accounts['users'],
        ];

        return [
            'events' => $events,
            'reviewed' => count($reviewed),
            'sync_rows' => $syncRows,
            'plan_scores' => $plan,
            'department_scores' => $departments,
            'account_scores' => $accounts,
            'impact' => $impact,
            'axes' => $axes,
            'overall' => $this->overall($axes),
        ];
    }

    /** Points needing an administrative decision, plus warnings about this branch's data. */
    public function flags(array $data): array
    {
        $flags = (array) $this->config('decisions');
        if (! $data['impact']['counted'] && $data['impact']['score'] !== null) {
            $flags[] = ['درجة الأثر لم تدخل الدرجة الكلية لهذا الشهر.', $data['impact']['quarter']['label'].' لم يكتمل بعد.'];
        }
        $thin = array_filter($data['events'], fn ($scores) => $scores['event'] !== null && $scores['requested'] < 3);
        if ($thin) {
            $flags[] = ['فعاليات بعدد احتياجات قليل.', count($thin).' من الفعاليات المقيّمة طُلب فيها أقل من ثلاثة احتياجات، فدرجة احتياجاتها حساسة لكل تقييم.'];
        }

        return $flags;
    }

    /* ------------------------------------------------------------ validation */

    private function in(string $scale): string
    {
        return 'in:'.implode(',', array_keys($this->scale($scale)));
    }

    public function reviewRules(): array
    {
        $rules = [
            'place' => ['nullable', $this->in('place')],
            'place_reason' => ['nullable', 'string', 'max:500'],
        ];
        foreach (array_keys($this->config('needs')) as $code) {
            $key = "needs.$code";
            $rules["$key.req"] = ['nullable', 'boolean'];
            $rules["$key.plan"] = ['nullable', $this->in($this->needPlanScale($code))];
            $rules["$key.exec"] = ['nullable', $this->in('exec')];
        }
        $rules['needs.vol.src'] = ['nullable', $this->in('source')];
        $rules['needs.vol.need'] = ['nullable', 'integer', 'min:0', 'max:9999'];
        $rules['needs.vol.given'] = ['nullable', 'integer', 'min:0', 'max:9999'];
        $rules['needs.vol.fit'] = ['nullable', $this->in('fit')];
        $rules['needs.media.chan'] = ['nullable', 'in:'.implode(',', array_keys($this->config('channels')))];
        foreach (array_keys($this->config('satisfaction')) as $code) {
            $rules["satisfaction.$code"] = ['nullable', $this->in('level')];
        }

        return $rules;
    }

    public function sectionRules(string $section): array
    {
        $rules = [];
        if ($section === 'plan') {
            foreach (self::PLAN_FIELDS as $field) {
                $rules["plan.$field"] = $field === 'outtop' ? ['nullable', 'numeric', 'min:0', 'max:100'] : ['nullable', 'integer', 'min:0', 'max:999'];
            }
        } elseif ($section === 'departments') {
            foreach ($this->config('departments') as $code => $file) {
                foreach (array_keys($file['criteria']) as $index) {
                    $rules["departments.$code.$index"] = ['nullable', $this->in('level')];
                }
            }
        } else {
            foreach ($this->config('accounts') as $role => $definition) {
                $rules["accounts.$role.name"] = ['nullable', 'string', 'max:120'];
                foreach ($definition['tasks'] as $task => $taskDefinition) {
                    $rules["accounts.$role.tasks.$task.dur"] = ['nullable', $this->in($taskDefinition['scale'])];
                    $rules["accounts.$role.tasks.$task.late"] = ['nullable', $this->in('late')];
                }
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'in' => 'القيمة المختارة في :attribute غير صحيحة.',
            'integer' => 'يجب أن يكون :attribute عدداً صحيحاً بلا كسور.',
            'numeric' => 'يجب أن يكون :attribute رقماً.',
            'boolean' => 'قيمة :attribute غير صحيحة.',
            'min' => 'لا يمكن أن يكون :attribute أقل من :min.',
            'max' => 'لا يمكن أن يتجاوز :attribute :max.',
            'place_reason.max' => 'يجب ألا يتجاوز :attribute :max حرف.',
            'accounts.*.name.max' => 'يجب ألا يتجاوز :attribute :max حرف.',
            'string' => 'يجب أن يكون :attribute نصاً.',
        ];
    }

    public function attributes(): array
    {
        $attributes = ['place' => 'مناسبة المكان', 'place_reason' => 'سبب عدم المناسبة'];
        foreach ($this->config('needs') as $code => $need) {
            $attributes["needs.$code.plan"] = $need['ar'].' — عند التخطيط';
            $attributes["needs.$code.exec"] = $need['ar'].' — بعد التنفيذ';
        }
        $attributes += [
            'needs.vol.src' => 'مصدر تزويد المتطوعين', 'needs.vol.need' => 'العدد المطلوب من المتطوعين',
            'needs.vol.given' => 'العدد المزوَّد من المتطوعين', 'needs.vol.fit' => 'ملاءمة المتطوعين',
            'needs.media.chan' => 'الوسيلة الإعلامية',
        ];
        foreach ($this->config('satisfaction') as $code => $label) {
            $attributes["satisfaction.$code"] = $label;
        }
        $planLabels = ['outcount' => 'عدد الفعاليات خارج الأجندة', 'outtop' => 'أعلى تقييم نالته إحداها', 'taken' => 'المأخوذ من الأجندة', 'required' => 'الحد الإلزامي', 'covered' => 'فئات المستفيدين المغطاة', 'target' => 'الفئات المستهدفة'];
        foreach ($planLabels as $field => $label) {
            $attributes["plan.$field"] = $label;
        }
        foreach ($this->config('departments') as $code => $file) {
            foreach ($file['criteria'] as $index => $criterion) {
                $attributes["departments.$code.$index"] = $file['file'].' — '.$criterion;
            }
        }
        foreach ($this->config('accounts') as $role => $definition) {
            $attributes["accounts.$role.name"] = 'اسم '.$definition['ar'];
            foreach ($definition['tasks'] as $task => $taskDefinition) {
                $attributes["accounts.$role.tasks.$task.dur"] = $definition['ar'].' — '.$taskDefinition['label'];
                $attributes["accounts.$role.tasks.$task.late"] = $definition['ar'].' — التأخر';
            }
        }

        return $attributes;
    }

    /* ---------------------------------------------------------------- saving */

    /** Keeps only the known keys of validated input, with empty values as null. */
    private function clean(array $input, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $input[$key] ?? null;
            $out[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        return $out;
    }

    public function saveReview(MonthlyActivity $activity, array $data, User $user): EventReview
    {
        $needs = [];
        foreach (array_keys($this->config('needs')) as $code) {
            $need = $this->clean((array) ($data['needs'][$code] ?? []), ['plan', 'exec', 'src', 'need', 'given', 'fit', 'chan']);
            $needs[$code] = ['req' => ! empty($data['needs'][$code]['req'])] + array_filter($need, fn ($value) => $value !== null);
        }
        $values = [
            'needs' => $needs,
            'place' => ($data['place'] ?? '') === '' ? null : (int) $data['place'],
            'place_reason' => $this->clean($data, ['place_reason'])['place_reason'],
            'satisfaction' => array_filter($this->clean((array) ($data['satisfaction'] ?? []), array_keys($this->config('satisfaction'))), fn ($value) => $value !== null),
        ];

        return DB::transaction(function () use ($activity, $values, $user) {
            $review = EventReview::query()->where('monthly_activity_id', $activity->id)->lockForUpdate()->first();
            if ($review) {
                $review->fill($values + ['updated_by' => $user->id]);
                if ($review->isDirty()) {
                    $review->save();
                }

                return $review;
            }

            return EventReview::query()->create($values + ['monthly_activity_id' => $activity->id, 'entered_by' => $user->id, 'updated_by' => $user->id]);
        });
    }

    public function saveSection(Branch $branch, array $period, string $section, array $data, User $user): MonthlySheet
    {
        $value = match ($section) {
            'plan' => $this->clean((array) ($data['plan'] ?? []), self::PLAN_FIELDS),
            'departments' => collect($this->config('departments'))->map(fn ($file, $code) => array_map(
                fn ($index) => $this->clean((array) ($data['departments'][$code] ?? []), [$index])[$index],
                array_keys($file['criteria'])
            ))->all(),
            'accounts' => collect($this->config('accounts'))->map(fn ($definition, $role) => [
                'name' => $this->clean((array) ($data['accounts'][$role] ?? []), ['name'])['name'],
                'tasks' => collect($definition['tasks'])->map(fn ($task, $code) => $this->clean((array) ($data['accounts'][$role]['tasks'][$code] ?? []), ['dur', 'late']))->all(),
            ])->all(),
        };

        return DB::transaction(function () use ($branch, $period, $section, $value, $user) {
            $key = ['branch_id' => $branch->id, 'year' => $period['year'], 'month' => $period['month']];
            $sheet = MonthlySheet::query()->where($key)->lockForUpdate()->first();
            if ($sheet) {
                $sheet->fill([$section => $value, 'updated_by' => $user->id]);
                if ($sheet->isDirty()) {
                    $sheet->save();
                }

                return $sheet;
            }

            return MonthlySheet::query()->create($key + [$section => $value, 'entered_by' => $user->id, 'updated_by' => $user->id]);
        });
    }

    /* ------------------------------------------------------------ formatting */

    public function formatScore(?float $score): string
    {
        return $this->impact->formatScore($score);
    }

    public function tone(?float $score): string
    {
        return $this->impact->tone($score);
    }

    /** Whether a stored rating equals an option value ("0" must match 0, empty must not). */
    public function selected($stored, $option): bool
    {
        return $stored !== null && $stored !== '' && (string) $stored === (string) $option;
    }
}
