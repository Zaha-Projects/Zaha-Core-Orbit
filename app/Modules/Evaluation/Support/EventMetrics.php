<?php

namespace App\Modules\Evaluation\Support;

use App\Models\ActivityEvaluation;
use App\Modules\Events\Models\Bazaar;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonitoringReport;
use App\Modules\Events\Models\RamadanIftar;
use App\Services\Kpi\KpiRegistry;
use Illuminate\Database\Eloquent\Builder;

/**
 * One definition of "live", "executed" and "closed" per event subject for
 * the evaluation screens (plan §3.1). The definitions are the KPI layer's
 * module definitions (app/Services/Kpi/Modules), so evaluation reports and
 * KPI dashboards count the same records: archived records, deleted records
 * and superseded versions are excluded.
 */
class EventMetrics
{
    /** Evaluation subject type => KPI module key. */
    public const KPI_MODULES = [
        EventSubjectTypes::MONTHLY_ACTIVITY => 'monthly',
        EventSubjectTypes::BAZAAR => 'bazaar',
        EventSubjectTypes::RAMADAN_IFTAR => 'ramadan',
    ];

    public function __construct(private KpiRegistry $registry)
    {
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys(self::KPI_MODULES);
    }

    /** Live records of the subject: not deleted, not archived, latest version only. */
    public function live(string $type): Builder
    {
        $model = EventSubjectTypes::modelFor($type);
        $table = (new $model())->getTable();

        return $model::query()->whereRaw($this->definition($type)->liveSql($table));
    }

    public function executed(string $type): Builder
    {
        return $this->stage($type, 'executed');
    }

    public function closed(string $type): Builder
    {
        return $this->stage($type, 'closed');
    }

    /** Executed and verified, not evaluated yet (same rule as EvaluableSubject::isReadyForEvaluation). */
    public function awaitingEvaluation(string $type): Builder
    {
        $query = $this->live($type);

        return match ($type) {
            EventSubjectTypes::MONTHLY_ACTIVITY => $query->awaitingEvaluation()
                ->whereHas('postExecutionVerifications')
                ->whereDoesntHave('postExecutionVerifications', fn ($q) => $q->where('status', 'pending')),
            EventSubjectTypes::BAZAAR => $query->where('status', Bazaar::STATUS_VERIFIED)->doesntHave('evaluation'),
            EventSubjectTypes::RAMADAN_IFTAR => $query->where('status', RamadanIftar::STATUS_APPROVED)
                ->where('execution_status', RamadanIftar::EXECUTION_STATUS_COMPLETED)
                ->whereNull('closed_at')
                ->whereHas('monitoringReports', fn ($q) => $q->where('status', MonitoringReport::STATUS_APPROVED))
                ->doesntHave('evaluation'),
        };
    }

    public function evaluations(string $type): Builder
    {
        EventSubjectTypes::modelFor($type);

        return ActivityEvaluation::query()->forSubjectType($type);
    }

    private function stage(string $type, string $stage): Builder
    {
        $model = EventSubjectTypes::modelFor($type);
        $table = (new $model())->getTable();

        return $this->live($type)->whereRaw($this->definition($type)->stageSql($stage, $table));
    }

    private function definition(string $type)
    {
        $key = self::KPI_MODULES[$type] ?? null;
        abort_if($key === null, 404);

        return $this->registry->moduleDefinition($key);
    }
}
