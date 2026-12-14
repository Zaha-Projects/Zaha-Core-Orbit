<?php

namespace App\Modules\Events\Models;

use App\Modules\Events\Models\EventSupply;
use App\Models\Branch;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Modules\Evaluation\Concerns\HasSubjectEvaluation;
use App\Modules\Evaluation\Contracts\EvaluableSubject;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RamadanIftar extends Model implements EvaluableSubject
{
    use HasFactory, HasSubjectEvaluation, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_CHANGES_REQUESTED = 'changes_requested';
    public const STATUS_APPROVED = 'approved';
    public const WORKFLOW_MODULE = 'ramadan_iftars';
    public const EXECUTION_STATUS_PLANNED = 'planned';
    public const EXECUTION_STATUS_IN_PROGRESS = 'in_progress';
    public const EXECUTION_STATUS_COMPLETED = 'completed';

    public const LOCATION_INSIDE_CENTER = 'inside_center';
    public const LOCATION_OUTSIDE_CENTER = 'outside_center';

    public const HOST_INDIVIDUAL = 'individual';
    public const HOST_ASSOCIATION = 'association';
    public const HOST_CENTER = 'center';
    public const HOST_LOCAL_COMMUNITY = 'local_community';

    public static function hostTypes(): array
    {
        return [self::HOST_INDIVIDUAL, self::HOST_CENTER, self::HOST_ASSOCIATION, self::HOST_LOCAL_COMMUNITY];
    }

    protected $fillable = [
        'branch_id',
        'ramadan_period_id',
        'title',
        'description',
        'relations_officer_id',
        'created_by',
        'planned_date',
        'actual_date',
        'location_type',
        'location_name',
        'address',
        'google_maps_url',
        'host_type',
        'contact_name',
        'contact_phone',
        'community_organization_id',
        'local_community_id',
        'mobilization_method_id',
        'mobilization_method_other',
        'planned_meals_count',
        'actual_meals_count',
        'expected_attendance',
        'actual_attendance',
        'status',
        'execution_status',
        'version_number',
        'parent_version_id',
        'guidance_version_id',
        'guidance_accepted_at',
        'submitted_at',
        'approved_at',
        'closed_at',
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'ramadan_period_id' => 'integer',
        'relations_officer_id' => 'integer',
        'created_by' => 'integer',
        'planned_date' => 'date',
        'actual_date' => 'date',
        'planned_meals_count' => 'integer',
        'actual_meals_count' => 'integer',
        'expected_attendance' => 'integer',
        'actual_attendance' => 'integer',
        'version_number' => 'integer',
        'guidance_version_id' => 'integer',
        'guidance_accepted_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function agendaEvent()
    {
        return $this->belongsTo(AgendaEvent::class);
    }

    public function ramadanPeriod()
    {
        return $this->belongsTo(RamadanPeriod::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function relationsOfficer()
    {
        return $this->belongsTo(User::class, 'relations_officer_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function communityOrganization()
    {
        return $this->belongsTo(CommunityOrganization::class);
    }

    public function localCommunity()
    {
        return $this->belongsTo(LocalCommunity::class);
    }

    public function mobilizationMethod()
    {
        return $this->belongsTo(MobilizationMethod::class);
    }

    public function parentVersion()
    {
        return $this->belongsTo(self::class, 'parent_version_id');
    }

    public function versions()
    {
        return $this->hasMany(self::class, 'parent_version_id');
    }

    public function changeRequests()
    {
        return $this->hasMany(RamadanIftarChangeRequest::class);
    }

    public function isSuperseded(): bool
    {
        return $this->versions()->exists();
    }

    public function latestVersion(): self
    {
        $version = $this;
        while ($child = $version->versions()->orderByDesc('version_number')->first()) {
            $version = $child;
        }

        return $version;
    }

    public function versionHistory()
    {
        $root = $this;
        while ($root->parentVersion) {
            $root = $root->parentVersion;
        }
        $versions = collect([$root]);
        while ($child = $versions->last()->versions()->orderBy('version_number')->first()) {
            $versions->push($child);
        }

        return $versions;
    }

    public function guidanceVersion()
    {
        return $this->belongsTo(EventGuidanceVersion::class, 'guidance_version_id');
    }

    public function hasValidGuidanceAcceptance(): bool
    {
        return $this->guidance_version_id !== null
            && $this->guidance_accepted_at !== null
            && $this->guidanceVersion()->where('code', EventGuidanceVersion::RAMADAN_IFTAR)->exists();
    }

    public function isPlanningEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_CHANGES_REQUESTED], true);
    }

    public function canAccessExecution(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->closed_at === null
            && ! $this->isSuperseded()
            && (in_array($this->execution_status, [self::EXECUTION_STATUS_PLANNED, self::EXECUTION_STATUS_IN_PROGRESS], true)
                || $this->needsPostExecutionCorrection());
    }

    public function needsPostExecutionCorrection(): bool
    {
        return $this->execution_status === self::EXECUTION_STATUS_COMPLETED
            && $this->monitoringReports()->where('status', MonitoringReport::STATUS_RETURNED)->exists()
            && ! $this->monitoringReports()->where('status', MonitoringReport::STATUS_APPROVED)->exists();
    }

    public function canViewExecution(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && in_array($this->execution_status, [self::EXECUTION_STATUS_PLANNED, self::EXECUTION_STATUS_IN_PROGRESS, self::EXECUTION_STATUS_COMPLETED], true)
            && ! ($this->execution_status === self::EXECUTION_STATUS_PLANNED && $this->isSuperseded());
    }

    public function targetGroupSelections()
    {
        return $this->hasMany(SubjectTargetGroup::class, 'subject_id')
            ->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR);
    }

    public function attendees()
    {
        return $this->hasMany(RamadanIftarAttendee::class);
    }

    public function meals()
    {
        return $this->hasMany(RamadanIftarMeal::class);
    }

    public function gifts()
    {
        return $this->hasMany(RamadanIftarGift::class);
    }

    public function programSegments()
    {
        return $this->hasMany(RamadanIftarProgramSegment::class)->orderBy('sort_order');
    }

    public function executionTeams()
    {
        return $this->hasMany(ExecutionTeam::class, 'subject_id')
            ->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR);
    }

    public function volunteerRequirements()
    {
        return $this->hasMany(SubjectVolunteerRequirement::class, 'subject_id')
            ->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR);
    }

    public function supplies()
    {
        return $this->hasMany(EventSupply::class, 'subject_id')
            ->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR);
    }

    public function executionNeeds()
    {
        return $this->hasMany(SubjectExecutionNeed::class, 'subject_id')
            ->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR);
    }

    public function workflowInstance()
    {
        return $this->hasOne(WorkflowInstance::class, 'entity_id')
            ->where('entity_type', self::class)
            ->whereHas('workflow', fn ($query) => $query->where('module', self::WORKFLOW_MODULE)->where('is_active', true));
    }

    public function monitoringReports()
    {
        return $this->hasMany(MonitoringReport::class, 'subject_id')
            ->where('subject_type', EventSubjectTypes::RAMADAN_IFTAR);
    }

    public function approvedMonitoringReportForClosure()
    {
        return $this->monitoringReports()
            ->where('status', MonitoringReport::STATUS_APPROVED)
            ->latest('updated_at')
            ->latest('id')
            ->first();
    }

    public function closureReadiness(): array
    {
        $readiness = [
            'planning_approved' => $this->status === self::STATUS_APPROVED,
            'execution_completed' => $this->execution_status === self::EXECUTION_STATUS_COMPLETED,
            'still_open' => $this->closed_at === null,
            'approved_monitoring' => $this->approvedMonitoringReportForClosure() !== null,
        ];
        // Post-execution evaluation after the approved monitoring (plan §3.3), can be disabled in config.
        if (config('evaluation.subjects.ramadan_iftar.required_for_closure', true)) {
            $readiness['evaluated'] = $this->evaluation()->exists();
        }

        return $readiness;
    }

    public function canBeClosed(): bool
    {
        return ! in_array(false, $this->closureReadiness(), true);
    }

    public function evaluationSubjectType(): string { return EventSubjectTypes::RAMADAN_IFTAR; }
    public function evaluationTitle(): string { return (string) $this->title; }
    public function evaluationDate(): ?CarbonInterface { return $this->actual_date ?? $this->planned_date; }
    public function evaluationSubjectUrl(): string { return route('events.ramadan.iftars.show', $this); }
    public function evaluationAttendanceCount(): ?int { return $this->actual_attendance; }

    /** Monitoring approved, still open and not evaluated yet. */
    public function isReadyForEvaluation(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->execution_status === self::EXECUTION_STATUS_COMPLETED
            && $this->closed_at === null
            && $this->approvedMonitoringReportForClosure() !== null
            && ! $this->evaluation()->exists();
    }

    public function requestedExecutionNeedCodes(): array
    {
        return $this->executionNeeds()->with('executionNeedType:id,code')->get()
            ->map(fn ($need) => $need->executionNeedType?->code)->filter()->unique()->values()->all();
    }

    public function evaluationPlanned(): array
    {
        $groups = $this->targetGroupSelections()->with('targetGroup')->get()
            ->map(fn ($row) => trim(($row->targetGroup?->name ?? '').(filled($row->target_group_custom_text) ? ' ('.$row->target_group_custom_text.')' : '')))
            ->filter()->values()->all();

        return ['location' => (($this->location_type === self::LOCATION_OUTSIDE_CENTER) ? 'خارج المركز' : 'داخل المركز').(filled($this->location_name) ? ' — '.$this->location_name : ''), 'target_group' => $groups === [] ? '—' : implode('، ', $groups)];
    }
}
