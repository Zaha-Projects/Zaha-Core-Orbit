<?php

namespace App\Modules\Evaluation\Services;

use App\Models\Branch;
use App\Modules\Evaluation\Models\PreEvaluation;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonthlyActivity;
use App\Modules\Events\Models\TargetGroup;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Weighted branch scorecard over a period (monthly, quarterly, half-year,
 * annual or custom). Every indicator is a 0–100 score; indicators without data
 * are excluded and the remaining weights are rescaled.
 */
class BranchScorecardService
{
    public const PERIODS = ['monthly' => 'شهري', 'quarterly' => 'ربعي', 'semiannual' => 'نصفي', 'annual' => 'سنوي', 'custom' => 'فترة مخصصة'];

    private const EXECUTED_STATUSES = ['post_execution_submitted', 'closed', 'evaluated'];

    public function config(string $key, $default = null)
    {
        return config('evaluation.scorecard.'.$key, $default);
    }

    public function indicators(): array
    {
        return (array) $this->config('indicators', []);
    }

    public function periodRules(): array
    {
        return [
            'period' => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'quarter' => ['nullable', 'integer', 'between:1,4'],
            'half' => ['nullable', 'integer', 'between:1,2'],
            'from' => ['nullable', 'required_if:period,custom', 'date'],
            'to' => ['nullable', 'required_if:period,custom', 'date', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array{type:string,from:Carbon,to:Carbon,label:string,input:array}
     */
    public function resolvePeriod(array $input): array
    {
        $type = $input['period'] ?? 'monthly';
        $year = (int) ($input['year'] ?? now()->year);
        switch ($type) {
            case 'quarterly':
                $quarter = (int) ($input['quarter'] ?? now()->quarter);
                $from = Carbon::create($year, ($quarter - 1) * 3 + 1, 1)->startOfDay();
                $to = $from->copy()->addMonths(2)->endOfMonth();
                $label = "الربع {$quarter} — {$year}";
                break;
            case 'semiannual':
                $half = (int) ($input['half'] ?? (now()->month <= 6 ? 1 : 2));
                $from = Carbon::create($year, $half === 1 ? 1 : 7, 1)->startOfDay();
                $to = $from->copy()->addMonths(5)->endOfMonth();
                $label = ($half === 1 ? 'النصف الأول' : 'النصف الثاني')." — {$year}";
                break;
            case 'annual':
                $from = Carbon::create($year, 1, 1)->startOfDay();
                $to = $from->copy()->endOfYear();
                $label = "سنة {$year}";
                break;
            case 'custom':
                if (empty($input['from']) || empty($input['to'])) {
                    throw ValidationException::withMessages(['from' => 'حدد بداية ونهاية الفترة المخصصة.']);
                }
                $from = Carbon::parse($input['from'])->startOfDay();
                $to = Carbon::parse($input['to'])->endOfDay();
                $label = $from->format('Y-m-d').' إلى '.$to->format('Y-m-d');
                break;
            default:
                $type = 'monthly';
                $month = (int) ($input['month'] ?? now()->month);
                $from = Carbon::create($year, $month, 1)->startOfDay();
                $to = $from->copy()->endOfMonth();
                $label = $from->format('m/Y');
        }

        return ['type' => $type, 'from' => $from, 'to' => $to, 'label' => $label, 'input' => $input + ['period' => $type, 'year' => $year]];
    }

    /**
     * @return array{branches: array<int, array>, max_events:int}
     */
    public function compute(CarbonInterface $from, CarbonInterface $to): array
    {
        $activities = $this->executedActivities($from, $to);
        $preEvaluations = PreEvaluation::query()
            ->where('subject_type', EventSubjectTypes::MONTHLY_ACTIVITY)
            ->whereIn('subject_id', $activities->pluck('id'))
            ->get()
            ->keyBy('subject_id');
        $activeGroups = TargetGroup::query()->active()->forMonthlyActivities()->count();

        $byBranch = $activities->groupBy('branch_id');
        $maxEvents = (int) ($byBranch->map->count()->max() ?? 0);

        $rows = [];
        foreach (Branch::query()->orderBy('name')->get(['id', 'name']) as $branch) {
            $items = $byBranch->get($branch->id, collect());
            $indicators = $this->indicatorsFor($items, $preEvaluations, $maxEvents, $activeGroups);
            $rows[] = [
                'branch_id' => $branch->id,
                'branch' => $branch->name,
                'activities_count' => $items->count(),
                'indicators' => $indicators,
                'score' => $items->isEmpty() ? null : $this->weighted($indicators),
                'rank' => null,
            ];
        }

        usort($rows, fn ($a, $b) => [$b['score'] === null ? -1 : 1, $b['score'] ?? 0] <=> [$a['score'] === null ? -1 : 1, $a['score'] ?? 0]);
        $rank = 0;
        $previous = null;
        foreach ($rows as $i => &$row) {
            if ($row['score'] === null) continue;
            if ($row['score'] !== $previous) $rank = $i + 1;
            $row['rank'] = $rank;
            $previous = $row['score'];
        }
        unset($row);

        return ['branches' => $rows, 'max_events' => $maxEvents];
    }

    public function executedActivities(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return MonthlyActivity::query()
            ->where('is_archived', false)
            ->where('status', '!=', 'archived')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('monthly_activities as newer')
                    ->whereNull('newer.deleted_at')
                    ->where(fn ($q) => $q->whereColumn('newer.previous_version_id', 'monthly_activities.id')->orWhereColumn('newer.parent_version_id', 'monthly_activities.id'));
            })
            ->where(fn ($q) => $q->where('execution_status', 'executed')->orWhereIn('status', self::EXECUTED_STATUSES))
            ->whereRaw('COALESCE(actual_date, proposed_date) BETWEEN ? AND ?', [$from->toDateString(), $to->toDateString()])
            ->with(['agendaEvent:id,event_date', 'activityEvaluation', 'targetGroups:id', 'supplies'])
            ->get();
    }

    private function indicatorsFor(Collection $activities, Collection $preEvaluations, int $maxEvents, int $activeGroups): array
    {
        $none = fn (string $note) => ['score' => null, 'note' => $note, 'parts' => []];
        if ($activities->isEmpty()) {
            return collect($this->indicators())->map(fn () => $none('لا توجد فعاليات منفذة في الفترة'))->all();
        }

        return [
            'events_count' => ['score' => $maxEvents > 0 ? round($activities->count() / $maxEvents * 100, 2) : null, 'note' => $activities->count().' من '.$maxEvents.' (أعلى فرع)', 'parts' => []],
            'plan_efficiency' => $this->planEfficiency($activities, $preEvaluations),
            'plan_conformity' => $this->planConformity($activities),
            'community_inclusion' => $this->communityInclusion($activities, $activeGroups),
            'beneficiaries' => $this->beneficiaries($activities),
            'satisfaction' => $this->satisfaction($activities),
            'impact' => $this->impact($activities),
            'high_rated_outside_agenda' => $this->highRated($activities),
            'self_sufficiency' => $this->selfSufficiency($activities),
        ];
    }

    private function planEfficiency(Collection $activities, Collection $preEvaluations): array
    {
        $agenda = [];
        $targetFit = [];
        $goalsFit = [];
        $occupancy = [];
        $match = [];
        $occupancyConfig = (array) $this->config('occupancy', []);

        foreach ($activities as $activity) {
            $date = $activity->actual_date ?? $activity->proposed_date;
            if ($activity->agendaEvent?->event_date && $date) {
                $agenda[] = $this->agendaSyncScore(abs(Carbon::parse($date)->startOfDay()->diffInDays(Carbon::parse($activity->agendaEvent->event_date)->startOfDay(), false)));
            }
            $pre = $preEvaluations->get($activity->id);
            $fit = array_values(array_filter([$pre?->target_group_fit, $activity->activityEvaluation?->suitable_attendance_percent], fn ($v) => $v !== null));
            if ($fit !== []) $targetFit[] = array_sum(array_map('floatval', $fit)) / count($fit);
            if ($pre?->goals_fit !== null) $goalsFit[] = (float) $pre->goals_fit;
            if ($pre?->match_percent !== null) $match[] = (float) $pre->match_percent;
            $occupancy[] = (float) ($activity->location_type === 'inside_center' ? ($occupancyConfig['inside_center'] ?? 100) : ($occupancyConfig['outside_center'] ?? 50));
        }

        $averageOccupancy = $this->avg($occupancy);
        $parts = [
            'agenda_sync' => ['score' => $this->avg($agenda), 'count' => count($agenda)],
            'target_group_fit' => ['score' => $this->avg($targetFit), 'count' => count($targetFit)],
            'goals_fit' => ['score' => $this->avg($goalsFit), 'count' => count($goalsFit)],
            'occupancy' => ['score' => $averageOccupancy === null ? null : $this->occupancyTier($averageOccupancy), 'count' => count($occupancy), 'raw' => $averageOccupancy],
            'pre_evaluation' => ['score' => $this->avg($match), 'count' => count($match)],
        ];
        $weights = (array) $this->config('plan_efficiency_parts', []);

        return ['score' => $this->weightedParts($parts, $weights), 'note' => null, 'parts' => $this->labelParts($parts, $weights)];
    }

    private function planConformity(Collection $activities): array
    {
        $items = (array) $this->config('plan_conformity_items', []);
        $perItem = array_fill_keys(array_keys($items), []);
        $scores = [];

        foreach ($activities as $activity) {
            $values = [
                'location' => $this->number($activity->activityEvaluation?->location_conformity_score),
                'time' => $activity->actual_date && $activity->proposed_date
                    ? (Carbon::parse($activity->actual_date)->isSameDay(Carbon::parse($activity->proposed_date)) ? 100.0 : 0.0) : null,
                'target_group' => $this->number($activity->activityEvaluation?->target_group_conformity_score),
                'attendance' => $this->ratio($activity->actual_attendance, $activity->expected_attendance_from ?? $activity->expected_attendance),
                'needs' => $activity->activityEvaluation?->departments_percent !== null ? (float) $activity->activityEvaluation->departments_percent : null,
                'team' => $this->teamRatio((array) data_get($activity->post_execution_payload, 'teams', [])),
            ];
            foreach ($values as $key => $value) {
                if ($value !== null && isset($perItem[$key])) $perItem[$key][] = $value;
            }
            $score = $this->weightedParts(collect($values)->map(fn ($v) => ['score' => $v])->all(), $items);
            if ($score !== null) $scores[] = $score;
        }

        $parts = collect($perItem)->map(fn ($values) => ['score' => $this->avg($values), 'count' => count($values)])->all();

        return ['score' => $this->avg($scores), 'note' => 'البنود غير المسجلة في التقييم تُستبعد ويُعاد توزيع أوزانها', 'parts' => $this->labelParts($parts, $items)];
    }

    private function communityInclusion(Collection $activities, int $activeGroups): array
    {
        $covered = $activities->flatMap(fn ($a) => $a->targetGroups->pluck('id'))->unique()->count();

        return ['score' => $activeGroups > 0 ? round(min(100, $covered / $activeGroups * 100), 2) : null, 'note' => "{$covered} من {$activeGroups} فئة", 'parts' => []];
    }

    private function beneficiaries(Collection $activities): array
    {
        $actual = 0;
        $planned = 0;
        foreach ($activities as $activity) {
            $plan = $activity->expected_attendance_from ?? $activity->expected_attendance;
            if ($activity->actual_attendance === null || ! $plan) continue;
            $actual += (int) $activity->actual_attendance;
            $planned += (int) $plan;
        }

        return ['score' => $planned > 0 ? round(min(100, $actual / $planned * 100), 2) : null, 'note' => "{$actual} فعلي من {$planned} مخطط", 'parts' => []];
    }

    private function satisfaction(Collection $activities): array
    {
        $values = $activities->map(fn ($a) => $a->activityEvaluation?->satisfaction_percent)->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->all();

        return ['score' => $this->avg($values), 'note' => count($values).' فعالية مقيّمة', 'parts' => []];
    }

    /**
     * Impact is entered manually per activity (post-execution evaluation)
     * until its formula is defined; the branch value is the average.
     */
    private function impact(Collection $activities): array
    {
        $values = $activities->map(fn ($a) => $a->activityEvaluation?->impact_percent)->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->all();

        return ['score' => $this->avg($values), 'note' => count($values).' فعالية — إدخال يدوي مؤقت', 'parts' => []];
    }

    private function highRated(Collection $activities): array
    {
        $threshold = (float) $this->config('high_rated_threshold', 80);
        $outside = $activities->filter(fn ($a) => ! $a->is_in_agenda && ! $a->agenda_event_id && $a->activityEvaluation);
        $high = $outside->filter(fn ($a) => (float) $a->activityEvaluation->normalized_score * 10 >= $threshold)->count();

        return ['score' => $outside->isEmpty() ? null : round($high / $outside->count() * 100, 2), 'note' => "{$high} من {$outside->count()} فعالية مقيّمة خارج الأجندة", 'parts' => []];
    }

    private function selfSufficiency(Collection $activities): array
    {
        $enabled = 0;
        $secured = 0;
        foreach ($activities as $activity) {
            $availability = (array) data_get($activity->execution_needs_payload, 'availability', []);
            foreach (array_keys($activity->enabledExecutionNeeds()) as $code) {
                $enabled++;
                $key = $code === 'certificates_thanks' ? 'certificates' : $code;
                if (($availability[$key] ?? null) === 'available') $secured++;
            }
        }

        return ['score' => $enabled > 0 ? round($secured / $enabled * 100, 2) : null, 'note' => "{$secured} من {$enabled} احتياجًا مؤمّنًا من المركز", 'parts' => []];
    }

    public function agendaSyncScore(int $days): float
    {
        foreach ((array) $this->config('agenda_sync_tiers', []) as $limit => $score) {
            if ($days <= (int) $limit) return (float) $score;
        }

        return (float) $this->config('agenda_sync_beyond', 0);
    }

    public function occupancyTier(float $average): float
    {
        $tiers = (array) $this->config('occupancy.tiers', []);
        krsort($tiers);
        foreach ($tiers as $threshold => $score) {
            if ($average >= (float) $threshold) return (float) $score;
        }

        return 0.0;
    }

    private function weighted(array $indicators): ?float
    {
        $weights = collect($this->indicators())->map(fn ($i) => ['weight' => $i['weight']])->all();

        return $this->weightedParts($indicators, $weights);
    }

    private function weightedParts(array $parts, array $weights): ?float
    {
        $sum = 0.0;
        $total = 0.0;
        foreach ($weights as $key => $definition) {
            $score = $parts[$key]['score'] ?? null;
            if ($score === null) continue;
            $sum += (float) $score * (float) $definition['weight'];
            $total += (float) $definition['weight'];
        }

        return $total > 0 ? round($sum / $total, 2) : null;
    }

    private function labelParts(array $parts, array $weights): array
    {
        $labelled = [];
        foreach ($weights as $key => $definition) {
            $labelled[$key] = ($parts[$key] ?? ['score' => null, 'count' => 0]) + ['label' => $definition['ar'], 'weight' => $definition['weight']];
        }

        return $labelled;
    }

    private function teamRatio(array $teams): ?float
    {
        $planned = 0;
        $actual = 0;
        foreach ($teams as $team) {
            if (! is_array($team) || ! is_numeric($team['planned_members_count'] ?? null)) continue;
            $planned += (int) $team['planned_members_count'];
            $actual += (int) ($team['actual_attendance_count'] ?? 0);
        }

        return $planned > 0 ? round(min(100, $actual / $planned * 100), 2) : null;
    }

    private function ratio($actual, $planned): ?float
    {
        if ($actual === null || ! $planned) return null;

        return round(min(100, (float) $actual / (float) $planned * 100), 2);
    }

    private function number($value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    private function avg(array $values): ?float
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null));

        return $values === [] ? null : round(array_sum($values) / count($values), 2);
    }
}
