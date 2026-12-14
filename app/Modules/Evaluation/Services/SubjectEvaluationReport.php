<?php

namespace App\Modules\Evaluation\Services;

use App\Models\ActivityEvaluation;
use App\Models\Branch;
use App\Modules\Evaluation\Support\EventMetrics;
use App\Modules\Events\Models\EventSubjectTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Evaluation report of bazaars and Ramadan iftars (plan §3.5): what was
 * executed, what is waiting for its evaluation, the results and the
 * per-branch averages, for a period and a set of branches.
 */
class SubjectEvaluationReport
{
    /** Indicators reported per subject type (activity_evaluations columns). */
    public const INDICATORS = [
        EventSubjectTypes::BAZAAR => ['satisfaction_percent', 'occupancy_percent', 'collection_percent', 'departments_percent'],
        EventSubjectTypes::RAMADAN_IFTAR => ['satisfaction_percent', 'suitable_attendance_percent', 'meals_fulfilment_percent', 'departments_percent'],
    ];

    /** Subject date used by the period filter. */
    private const DATE_SQL = [
        EventSubjectTypes::BAZAAR => 'bazaars.bazaar_date',
        EventSubjectTypes::RAMADAN_IFTAR => 'COALESCE(ramadan_iftars.actual_date, ramadan_iftars.planned_date)',
    ];

    public function __construct(private EventMetrics $metrics)
    {
    }

    /**
     * @param array{branch_id?: ?int, date_from?: ?string, date_to?: ?string} $filters
     * @param list<int>|null $branchIds null = every branch
     */
    public function build(string $type, array $filters, ?array $branchIds): array
    {
        $scope = fn (Builder $query) => $this->scope($query, $type, $filters, $branchIds);
        $executed = $scope($this->metrics->executed($type));
        $subjectIds = (clone $executed)->pluck((new (EventSubjectTypes::modelFor($type)))->getQualifiedKeyName());
        $evaluations = $this->metrics->evaluations($type)->whereIn('subject_id', $subjectIds);

        $evaluated = (clone $evaluations)->count();
        $awaiting = $scope($this->metrics->awaitingEvaluation($type))->with('branch:id,name')->orderBy((new (EventSubjectTypes::modelFor($type)))->getQualifiedKeyName())->limit(50)->get();
        $awaitingCount = $scope($this->metrics->awaitingEvaluation($type))->count();
        $indicators = self::INDICATORS[$type];

        $averages = ['normalized_score' => $this->avg($evaluations, 'normalized_score')];
        foreach ($indicators as $column) $averages[$column] = $this->avg($evaluations, $column);

        $branchRows = (clone $evaluations)->select('branch_id')
            ->selectRaw('COUNT(*) as evaluations_count')
            ->selectRaw('ROUND(AVG(normalized_score), 2) as average_score')
            ->groupBy('branch_id')->orderByDesc('average_score')->get();
        $branches = Branch::query()->whereIn('id', $branchRows->pluck('branch_id'))->pluck('name', 'id');

        return [
            'type' => $type,
            'indicators' => $indicators,
            'stats' => [
                'executed' => (clone $executed)->count(),
                'closed' => $scope($this->metrics->closed($type))->count(),
                'evaluated' => $evaluated,
                'awaiting' => $awaitingCount,
                'completion_rate' => ($evaluated + $awaitingCount) > 0 ? round($evaluated / ($evaluated + $awaitingCount) * 100, 1) : null,
            ],
            'averages' => $averages,
            'awaiting' => $awaiting,
            'evaluations' => $this->rows($type, (clone $evaluations)->latest('submitted_at')->latest('id')->limit(100)->get()),
            'branches' => $branchRows->map(fn ($row) => ['name' => $branches[$row->branch_id] ?? '#'.$row->branch_id, 'count' => (int) $row->evaluations_count, 'average' => (float) $row->average_score]),
        ];
    }

    /** Every evaluation of the period, for the CSV export. */
    public function exportRows(string $type, array $filters, ?array $branchIds): Collection
    {
        $subjectIds = $this->scope($this->metrics->executed($type), $type, $filters, $branchIds)
            ->pluck((new (EventSubjectTypes::modelFor($type)))->getQualifiedKeyName());

        return $this->rows($type, $this->metrics->evaluations($type)->whereIn('subject_id', $subjectIds)->orderBy('submitted_at')->orderBy('id')->get());
    }

    private function rows(string $type, Collection $evaluations): Collection
    {
        $subjects = EventSubjectTypes::modelFor($type)::query()->with('branch:id,name')->whereIn('id', $evaluations->pluck('subject_id'))->get()->keyBy('id');
        $evaluations->loadMissing('evaluator:id,name');

        return $evaluations->map(function (ActivityEvaluation $evaluation) use ($subjects, $type) {
            $subject = $subjects->get($evaluation->subject_id);
            $row = [
                'evaluation' => $evaluation,
                'subject' => $subject,
                'title' => $subject?->evaluationTitle() ?? '#'.$evaluation->subject_id,
                'branch' => $subject?->branch?->name,
                'date' => optional($subject?->evaluationDate())->format('Y-m-d'),
                'score' => (float) $evaluation->normalized_score,
                'evaluator' => $evaluation->evaluator?->name,
                'submitted_at' => optional($evaluation->submitted_at)->format('Y-m-d H:i'),
            ];
            foreach (self::INDICATORS[$type] as $column) {
                $row[$column] = $evaluation->{$column} !== null ? (float) $evaluation->{$column} : null;
            }

            return $row;
        });
    }

    private function scope(Builder $query, string $type, array $filters, ?array $branchIds): Builder
    {
        $table = $query->getModel()->getTable();

        return $query
            ->when($branchIds !== null, fn ($q) => $q->whereIn($table.'.branch_id', $branchIds ?: [0]))
            ->when($filters['branch_id'] ?? null, fn ($q, $id) => $q->where($table.'.branch_id', $id))
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereRaw(self::DATE_SQL[$type].' >= ?', [$date]))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereRaw(self::DATE_SQL[$type].' <= ?', [$date]));
    }

    private function avg(Builder $evaluations, string $column): ?float
    {
        $value = (clone $evaluations)->whereNotNull($column)->avg($column);

        return $value === null ? null : round((float) $value, 2);
    }
}
