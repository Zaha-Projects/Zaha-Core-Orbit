<?php

namespace App\Services\Dashboard;

use App\Models\EvaluationForm;
use App\Models\User;
use App\Modules\Evaluation\Support\EventMetrics;
use App\Modules\Events\Models\Bazaar;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonitoringReport;
use App\Modules\Events\Models\RamadanIftar;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Services\MovementKpiService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;

/**
 * Super-admin overview on the main dashboard (release plan §4, "اللوحة"): real figures only, from the shared
 * evaluation stage definitions (EventMetrics, i.e. the KPI module definitions) and MovementKpiService. Nothing here
 * defines "executed", "closed" or "awaiting evaluation" again.
 */
class AdminOverviewService
{
    public function __construct(private EventMetrics $metrics, private MovementKpiService $movement)
    {
    }

    /** @return array{pending: list<array>, modules: list<array>, movement: ?array, alerts: list<string>} */
    public function build(User $user): array
    {
        $since = now()->subDays(30);
        $types = [EventSubjectTypes::MONTHLY_ACTIVITY, EventSubjectTypes::BAZAAR, EventSubjectTypes::RAMADAN_IFTAR];

        $modules = array_map(fn (string $type) => [
            'type' => $type,
            'executed' => $this->metrics->executed($type)->count(),
            'awaiting' => $this->metrics->awaitingEvaluation($type)->count(),
            'evaluated_30d' => $this->metrics->evaluations($type)->where('created_at', '>=', $since)->count(),
            'closed' => $this->metrics->closed($type)->count(),
        ], $types);

        $pending = [
            ['key' => 'bazaars_submitted', 'value' => $this->metrics->live(EventSubjectTypes::BAZAAR)->where('status', Bazaar::STATUS_SUBMITTED)->count(), 'route' => route('events.bazaars.index', ['status' => Bazaar::STATUS_SUBMITTED])],
            ['key' => 'bazaars_followup', 'value' => $this->metrics->live(EventSubjectTypes::BAZAAR)->where('status', Bazaar::STATUS_POST_EXECUTION)->count(), 'route' => route('events.bazaars.index', ['status' => Bazaar::STATUS_POST_EXECUTION])],
            ['key' => 'iftars_submitted', 'value' => $this->metrics->live(EventSubjectTypes::RAMADAN_IFTAR)->where('status', RamadanIftar::STATUS_SUBMITTED)->count(), 'route' => route('events.ramadan.approvals.index')],
            ['key' => 'iftar_monitoring_review', 'value' => MonitoringReport::query()->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR)->where('status', MonitoringReport::STATUS_SUBMITTED)->count(), 'route' => route('events.ramadan.monitoring-reviews.index')],
            ['key' => 'movement_requests', 'value' => MovementRequest::query()->whereIn('status', [MovementRequest::STATUS_SUBMITTED, MovementRequest::STATUS_UNDER_REVIEW])->count(), 'route' => route('movement.requests.review.index')],
        ];

        $movement = null;
        if ($user->can('movement.reports.view')) {
            $today = CarbonImmutable::now(MovementTime::timezone());
            $figures = collect($this->movement->summary(['from' => $today->subDays(29)->format('Y-m-d'), 'to' => $today->format('Y-m-d')], $user))->keyBy('key');
            $movement = collect(['k1', 'k3', 'k4', 'k5', 'k8a', 'k9t'])->map(fn (string $key) => $figures[$key])->values()->all();
        }

        $alerts = [];
        foreach ($types as $type) {
            if (! EvaluationForm::activeFor($type)) {
                $alerts[] = __('app.admin_overview.alerts.no_form', ['type' => __('evaluation.subjects.types.'.$type)]);
            }
        }

        return compact('pending', 'modules', 'movement', 'alerts');
    }
}
