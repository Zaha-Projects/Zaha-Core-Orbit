<?php

namespace App\Services\AdminReports;

use App\Modules\Events\Models\AgendaApproval;
use App\Modules\Events\Support\EventAggregateIdentity;
use App\Modules\Events\Support\EventRequestModelIdentity;
use App\Modules\Events\Models\AgendaEvent;
use App\Models\ActivityEvaluation;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\DonationCash;
use App\Models\MaintenanceRequest;
use App\Modules\Events\Models\MonthlyActivity;
use App\Modules\Events\Models\MonthlyPlanDeleteRequest;
use App\Modules\Events\Models\MonthlyPlanEditRequest;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Modules\Movement\Models\Trip as MovementTrip;
use App\Modules\Movement\Models\Vehicle as MovementVehicle;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class AdminReportsService
{
    public function build(int $year, int $month): array
    {
        return [
            'overview' => $this->overview(),
            'operations' => $this->operations(),
            'financials' => $this->financials(),
            'statuses' => $this->statuses(),
            'execution_needs' => $this->executionNeeds(),
            'relations' => $this->cachedRelationsReport($year, $month),
        ];
    }

    public function cacheKey(int $year, int $month): string
    {
        return sprintf('%s.%d.%02d', $this->cachePrefix(), $year, $month);
    }

    public function forgetRelationsCache(int $year, int $month): void
    {
        Cache::forget($this->cacheKey($year, $month));
    }

    public function cacheConfig(): array
    {
        return [
            'enabled' => $this->cacheEnabled(),
            'ttl_minutes' => $this->cacheTtlMinutes(),
            'prefix' => $this->cachePrefix(),
            'enabled_key' => config('admin_reports.cache.enabled_key'),
            'ttl_key' => config('admin_reports.cache.ttl_key'),
            'prefix_key' => config('admin_reports.cache.prefix_key'),
        ];
    }

    protected function cachedRelationsReport(int $year, int $month): array
    {
        if (! $this->cacheEnabled()) {
            return $this->relationsReport($year, $month, null);
        }

        $cacheKey = $this->cacheKey($year, $month);

        return Cache::remember($cacheKey, now()->addMinutes($this->cacheTtlMinutes()), fn () => $this->relationsReport($year, $month, $cacheKey));
    }

    protected function relationsReport(int $year, int $month, ?string $cacheKey): array
    {
        $branchActivityRows = MonthlyActivity::query()
            ->leftJoin('workflow_instances', function ($join): void {
                $join->on('workflow_instances.entity_id', '=', 'monthly_activities.id')
                    ->whereIn('workflow_instances.entity_type', EventAggregateIdentity::acceptedTypes(MonthlyActivity::class));
            })
            ->leftJoin('workflow_steps', 'workflow_steps.id', '=', 'workflow_instances.current_step_id')
            ->select('monthly_activities.branch_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN {$this->monthlyActivityExecutedSql()} THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN workflow_instances.status IN ('pending','in_progress') THEN 1 ELSE 0 END) as pending_approval")
            ->selectRaw("SUM(CASE WHEN workflow_instances.status = 'changes_requested' THEN 1 ELSE 0 END) as pending_changes")
            ->selectRaw("SUM(CASE WHEN workflow_instances.status IN ('pending','in_progress') AND workflow_steps.step_key = 'monthly_branch_coordinator_review' THEN 1 ELSE 0 END) as pending_branch_coordinator")
            ->whereYear('monthly_activities.activity_date', $year)
            ->whereMonth('monthly_activities.activity_date', $month)
            ->groupBy('monthly_activities.branch_id')
            ->get()
            ->keyBy('branch_id');

        $pendingDeleteRequests = MonthlyPlanDeleteRequest::query()
            ->select('branch_id')
            ->selectRaw('COUNT(*) as total')
            ->where('status', 'pending')
            ->whereYear('requested_at', $year)
            ->whereMonth('requested_at', $month)
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $pendingEditRequests = MonthlyPlanEditRequest::query()
            ->select('branch_id')
            ->selectRaw('COUNT(*) as total')
            ->where('status', 'pending')
            ->whereYear('requested_at', $year)
            ->whereMonth('requested_at', $month)
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $monthlyByBranch = Branch::query()->orderBy('name')->get(['id', 'name'])
            ->map(function (Branch $branch) use ($branchActivityRows, $pendingDeleteRequests, $pendingEditRequests): array {
                $row = $branchActivityRows->get($branch->id);

                return [
                    'branch' => $branch->name,
                    'total' => (int) ($row->total ?? 0),
                    'completed' => (int) ($row->completed ?? 0),
                    'pending_approval' => (int) ($row->pending_approval ?? 0),
                    'pending_changes' => (int) ($row->pending_changes ?? 0),
                    'pending_delete' => (int) ($pendingDeleteRequests[$branch->id] ?? 0),
                    'pending_edit' => (int) ($pendingEditRequests[$branch->id] ?? 0),
                    'pending_branch_coordinator' => (int) ($row->pending_branch_coordinator ?? 0),
                ];
            });

        $agendaStatus = AgendaEvent::query()
            ->selectRaw('status, COUNT(*) as total')
            ->whereYear('event_date', $year)
            ->whereMonth('event_date', $month)
            ->groupBy('status')
            ->orderByDesc('total')
            ->get();

        $approvalWorkflows = WorkflowInstance::query()
            ->whereIn('entity_type', array_merge(
                EventAggregateIdentity::acceptedTypes(MonthlyActivity::class),
                EventAggregateIdentity::acceptedTypes(AgendaEvent::class),
                EventRequestModelIdentity::acceptedTypes(MonthlyPlanEditRequest::class),
                EventRequestModelIdentity::acceptedTypes(MonthlyPlanDeleteRequest::class),
                EventRequestModelIdentity::acceptedTypes(EventRequestModelIdentity::AGENDA_EDIT_CANONICAL),
                EventRequestModelIdentity::acceptedTypes(EventRequestModelIdentity::AGENDA_DELETE_CANONICAL),
            ))
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->whereYear('started_at', $year)
            ->whereMonth('started_at', $month)
            ->get(['workflow_id', 'entity_type', 'entity_id', 'started_at', 'completed_at']);

        $duplicateWorkflow = $approvalWorkflows
            ->groupBy(fn (WorkflowInstance $instance): string => implode(':', [
                EventAggregateIdentity::legacyFor($instance->entity_type)
                    ?? EventRequestModelIdentity::legacyFor($instance->entity_type)
                    ?? $instance->entity_type,
                $instance->workflow_id,
                $instance->entity_id,
            ]))
            ->first(fn ($instances): bool => $instances->count() > 1);

        if ($duplicateWorkflow) {
            throw new \LogicException('Conflicting legacy and canonical workflows cannot be reported safely.');
        }

        $approvalSpeed = $approvalWorkflows
            ->groupBy(fn (WorkflowInstance $instance): string => EventAggregateIdentity::legacyFor($instance->entity_type)
                ?? EventRequestModelIdentity::legacyFor($instance->entity_type)
                ?? $instance->entity_type)
            ->map(function ($rows, string $entityType): array {
                $minutes = $rows->map(fn ($row) => $row->started_at->diffInMinutes($row->completed_at))->values();

                return [
                    'module' => class_basename($entityType),
                    'total' => $minutes->count(),
                    'avg_hours' => round($minutes->avg() / 60, 2),
                    'min_hours' => round($minutes->min() / 60, 2),
                    'max_hours' => round($minutes->max() / 60, 2),
                ];
            })
            ->values();

        return [
            'period' => Carbon::create($year, $month, 1)->format('Y-m'),
            'cache_key' => $cacheKey ?? $this->cacheKey($year, $month),
            'cache_enabled' => $this->cacheEnabled(),
            'cache_ttl_minutes' => $this->cacheTtlMinutes(),
            'monthly_by_branch' => $monthlyByBranch,
            'agenda_status' => $agendaStatus,
            'approval_speed' => $approvalSpeed,
        ];
    }

    protected function overview(): array
    {
        return [
            'branches' => Branch::count(),
            'users' => User::count(),
            'vehicles' => MovementVehicle::count(), // Movement fleet since 5B (plan Revision 6 item 7); key unchanged
            'trips' => MovementTrip::count(), // Movement trips (plan §17.1, Phase 9C)
        ];
    }

    /**
     * "Executed" in the admin reports (release plan 10.30): any execution evidence counts, including post-execution data
     * entered before the status moved. This is broader than the KPI "executed" stage; unifying the two changes the admin
     * figures and awaits the owner's decision.
     */
    protected function monthlyActivityExecutedSql(): string
    {
        return "monthly_activities.actual_date IS NOT NULL
            OR monthly_activities.actual_attendance IS NOT NULL
            OR monthly_activities.post_execution_payload IS NOT NULL
            OR monthly_activities.status IN ('executed','completed','closed','post_execution_submitted')
            OR monthly_activities.lifecycle_status IN ('Executed','Evaluated','Closed')
            OR (
                monthly_activities.execution_status = 'executed'
                AND (
                    monthly_activities.actual_date IS NOT NULL
                    OR monthly_activities.actual_attendance IS NOT NULL
                    OR monthly_activities.post_execution_payload IS NOT NULL
                    OR monthly_activities.status IN ('executed','completed','closed','post_execution_submitted')
                    OR monthly_activities.lifecycle_status IN ('Executed','Evaluated','Closed')
                )
            )";
    }

    protected function operations(): array
    {
        return [
            'agenda_events' => AgendaEvent::count(),
            'monthly_activities' => MonthlyActivity::count(),
            'bookings' => Booking::count(),
            'maintenance_requests' => MaintenanceRequest::count(),
        ];
    }

    protected function financials(): array
    {
        return [
            'payments' => Payment::count(),
            'payments_total' => Payment::sum('amount'),
            'donations' => DonationCash::count(),
            'donations_total' => DonationCash::sum('amount'),
        ];
    }

    protected function statuses(): array
    {
        return [
            'maintenance' => MaintenanceRequest::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->orderByDesc('total')->get(),
            'agenda_approvals' => AgendaApproval::query()->selectRaw('decision, COUNT(*) as total')->groupBy('decision')->orderByDesc('total')->get(),
            'bookings' => Booking::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->orderByDesc('total')->get(),
        ];
    }

    protected function executionNeeds(): array
    {
        $activitiesWithNeedsFollowup = MonthlyActivity::query()->whereNotNull('execution_needs_followup')->get(['id', 'execution_needs_followup']);

        $securedCount = 0;
        $notSecuredCount = 0;
        foreach ($activitiesWithNeedsFollowup as $activity) {
            foreach ((array) $activity->execution_needs_followup as $row) {
                if (($row['status'] ?? null) === 'secured') {
                    $securedCount++;
                } elseif (($row['status'] ?? null) === 'not_secured') {
                    $notSecuredCount++;
                }
            }
        }

        return [
            'with_payload' => MonthlyActivity::query()->whereNotNull('execution_needs_payload')->count(),
            'with_followup' => $activitiesWithNeedsFollowup->count(),
            'secured_count' => $securedCount,
            'not_secured_count' => $notSecuredCount,
            // Internal departments evaluation (post-execution evaluation), 0–100.
            'avg_departments_percent' => ($avg = ActivityEvaluation::query()->forSubjectType(\App\Modules\Events\Models\EventSubjectTypes::MONTHLY_ACTIVITY)->whereNotNull('departments_percent')->avg('departments_percent')) !== null ? round((float) $avg, 2) : null,
        ];
    }

    protected function cacheEnabled(): bool
    {
        return filter_var(Setting::valueOf(config('admin_reports.cache.enabled_key'), config('admin_reports.cache.default_enabled') ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
    }

    protected function cacheTtlMinutes(): int
    {
        return max(1, (int) Setting::valueOf(config('admin_reports.cache.ttl_key'), (string) config('admin_reports.cache.default_ttl_minutes')));
    }

    protected function cachePrefix(): string
    {
        return trim((string) Setting::valueOf(config('admin_reports.cache.prefix_key'), config('admin_reports.cache.default_prefix'))) ?: config('admin_reports.cache.default_prefix');
    }
}
