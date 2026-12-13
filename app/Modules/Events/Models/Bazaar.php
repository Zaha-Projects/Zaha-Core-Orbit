<?php

namespace App\Modules\Events\Models;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Evaluation\Concerns\HasSubjectEvaluation;
use App\Modules\Evaluation\Contracts\EvaluableSubject;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Bazaar extends Model implements EvaluableSubject
{
    use HasSubjectEvaluation;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXECUTING = 'executing';
    public const STATUS_POST_EXECUTION = 'post_execution';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_COMPLETED = 'completed';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_SUBMITTED, self::STATUS_APPROVED, self::STATUS_RETURNED, self::STATUS_REJECTED, self::STATUS_EXECUTING, self::STATUS_POST_EXECUTION, self::STATUS_VERIFIED, self::STATUS_COMPLETED];

    protected $fillable = ['branch_id', 'relations_officer_id', 'name', 'bazaar_date', 'starts_at', 'ends_at', 'location_type', 'location_name', 'location_details', 'map_url', 'invitation_type', 'private_audience', 'day_count', 'planned_table_count', 'actual_occupied_table_count', 'status', 'approved_by', 'submitted_at', 'approved_at', 'approval_note', 'execution_started_at', 'post_execution_submitted_at', 'verified_by', 'verified_at', 'verification_note', 'closed_at', 'closed_by'];
    protected $casts = ['day_count' => 'integer', 'bazaar_date' => 'date', 'planned_table_count' => 'integer', 'actual_occupied_table_count' => 'integer', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'execution_started_at' => 'datetime', 'post_execution_submitted_at' => 'datetime', 'verified_at' => 'datetime', 'closed_at' => 'datetime'];

    public function branch() { return $this->belongsTo(Branch::class); }
    public function relationsOfficer() { return $this->belongsTo(User::class, 'relations_officer_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function verifier() { return $this->belongsTo(User::class, 'verified_by'); }
    public function tables() { return $this->hasMany(BazaarTable::class)->orderBy('table_number'); }
    public function targetGroupSelections() { return $this->hasMany(SubjectTargetGroup::class, 'subject_id')->where('subject_type', EventSubjectTypes::BAZAAR); }
    public function executionTeams() { return $this->hasMany(ExecutionTeam::class, 'subject_id')->where('subject_type', EventSubjectTypes::BAZAAR); }
    public function executionNeeds() { return $this->hasMany(SubjectExecutionNeed::class, 'subject_id')->where('subject_type', EventSubjectTypes::BAZAAR); }
    public function isPlanningEditable(): bool { return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_RETURNED], true); }

    public function evaluationSubjectType(): string { return EventSubjectTypes::BAZAAR; }
    public function evaluationTitle(): string { return (string) $this->name; }
    public function evaluationDate(): ?CarbonInterface { return $this->bazaar_date; }
    public function evaluationSubjectUrl(): string { return route('events.bazaars.show', $this); }
    public function evaluationAttendanceCount(): ?int { return null; }

    /** Verified by the followup officer and not evaluated yet. */
    public function isReadyForEvaluation(): bool
    {
        return $this->status === self::STATUS_VERIFIED && ! $this->evaluation()->exists();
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

        return ['location' => (($this->location_type === 'outside') ? 'خارج المركز' : 'داخل المركز').(filled($this->location_name) ? ' — '.$this->location_name : ''), 'target_group' => $groups === [] ? '—' : implode('، ', $groups)];
    }
}
