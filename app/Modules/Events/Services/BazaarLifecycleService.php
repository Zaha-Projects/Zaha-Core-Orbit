<?php

namespace App\Modules\Events\Services;

use App\Models\User;
use App\Models\WorkflowActionLog;
use App\Modules\Events\Models\Bazaar;
use App\Modules\Events\Models\BazaarTable;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonitoringMethod;
use App\Modules\Events\Models\MonitoringReport;
use App\Modules\Events\Models\PostExecutionVerification;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/**
 * Bazaar decisions after planning (plan §3.2): branch head approval, followup
 * verification table by table, closure. Every step writes the action log and
 * notifies the next actor.
 */
class BazaarLifecycleService
{
    public const MODULE = 'bazaars';

    public const DETAIL_TABLE = 'bazaar_table';

    public function submitted(Bazaar $bazaar, User $actor): void
    {
        $this->log($bazaar, $actor, 'bazaar_submitted');
        $this->notify($this->branchUsers($bazaar, 'bazaars.approve'), 'bazaar_submitted', __('bazaars.notifications.submitted_title'), __('bazaars.notifications.submitted_message', ['name' => $bazaar->name]), $bazaar);
    }

    public function decide(Bazaar $bazaar, User $actor, string $decision, ?string $note): Bazaar
    {
        return DB::transaction(function () use ($bazaar, $actor, $decision, $note) {
            $locked = Bazaar::query()->lockForUpdate()->findOrFail($bazaar->id);
            $this->assertStatus($locked, [Bazaar::STATUS_SUBMITTED]);
            if (in_array($decision, ['return', 'reject'], true) && blank($note)) {
                throw ValidationException::withMessages(['note' => __('bazaars.errors.decision_note_required')]);
            }
            $status = ['approve' => Bazaar::STATUS_APPROVED, 'return' => Bazaar::STATUS_RETURNED, 'reject' => Bazaar::STATUS_REJECTED][$decision];
            $locked->update(['status' => $status, 'approved_by' => $actor->id, 'approved_at' => $decision === 'approve' ? now() : null, 'approval_note' => $note]);
            $this->log($locked, $actor, 'bazaar_'.$status, $note);
            $this->notify(collect([$locked->relationsOfficer]), 'bazaar_'.$status, __('bazaars.notifications.decision_title.'.$status), __('bazaars.notifications.decision_message', ['name' => $locked->name, 'note' => $note ?: '—']), $locked);

            return $locked;
        });
    }

    public function executionCompleted(Bazaar $bazaar, User $actor): void
    {
        $this->log($bazaar, $actor, 'bazaar_post_execution_submitted');
        $this->notify($this->branchUsers($bazaar, 'bazaars.monitor'), 'bazaar_post_execution_submitted', __('bazaars.notifications.post_execution_title'), __('bazaars.notifications.post_execution_message', ['name' => $bazaar->name]), $bazaar);
    }

    public function discountRequested(Bazaar $bazaar, User $actor, BazaarTable $table): void
    {
        $this->log($bazaar, $actor, 'bazaar_discount_requested', null, ['table_id' => $table->id]);
        $this->notify($this->branchUsers($bazaar, 'bazaars.discount_review'), 'bazaar_discount_requested', __('bazaars.notifications.discount_title'), __('bazaars.notifications.discount_message', ['name' => $bazaar->name, 'table' => $table->table_number]), $bazaar);
    }

    /**
     * One verification row per table: what was planned, what was recorded at execution.
     *
     * @return Collection<int, array{table: BazaarTable, planned: array, actual: array}>
     */
    public function verificationRows(Bazaar $bazaar): Collection
    {
        $bazaar->loadMissing(['tables.organization', 'tables.actualOrganization', 'tables.currentDiscount']);

        return $bazaar->tables->map(fn (BazaarTable $table) => [
            'table' => $table,
            'planned' => [
                'renter' => $table->organization?->name ?: $table->tenant_name,
                'material' => $table->planned_material_description,
                'amount' => $table->planned_rental_amount !== null ? (float) $table->planned_rental_amount : null,
            ],
            'actual' => [
                'booked' => (bool) $table->was_booked,
                'renter' => $table->was_booked ? ($table->actual_renter_matches === false ? ($table->actualOrganization?->name ?: $table->actual_tenant_name) : ($table->organization?->name ?: $table->tenant_name)) : null,
                'renter_matches' => $table->actual_renter_matches,
                'material' => $table->actual_material_description,
                'material_matches' => $table->material_matches,
                'amount_due' => $table->amount_due !== null ? (float) $table->amount_due : null,
                'amount_paid' => $table->amount_paid !== null ? (float) $table->amount_paid : null,
                'payment_status' => $table->payment_status,
            ],
        ])->values();
    }

    /** The monitoring report of the latest verification, if any. */
    public function currentReport(Bazaar $bazaar): ?MonitoringReport
    {
        return MonitoringReport::query()->forSubject(EventSubjectTypes::BAZAAR, $bazaar->id)->with('verifications')->latest('id')->first();
    }

    /**
     * @param array{decision: string, monitoring_method_id: int, verification_note: ?string, tables: array<int, array{match_status: string, note?: ?string}>} $data
     */
    public function verify(Bazaar $bazaar, User $actor, array $data): Bazaar
    {
        return DB::transaction(function () use ($bazaar, $actor, $data) {
            $locked = Bazaar::query()->lockForUpdate()->findOrFail($bazaar->id);
            $this->assertStatus($locked, [Bazaar::STATUS_POST_EXECUTION]);
            if ($locked->tables()->whereHas('currentDiscount', fn ($q) => $q->where('status', 'pending'))->exists()) {
                throw ValidationException::withMessages(['decision' => __('bazaars.errors.pending_discounts')]);
            }
            if (! MonitoringMethod::query()->active()->whereKey($data['monitoring_method_id'])->exists()) {
                throw ValidationException::withMessages(['monitoring_method_id' => __('bazaars.errors.monitoring_method')]);
            }
            $return = $data['decision'] === 'return';
            if ($return && blank($data['verification_note'] ?? null)) {
                throw ValidationException::withMessages(['verification_note' => __('bazaars.errors.return_note_required')]);
            }

            $rows = $this->verificationRows($locked)->keyBy(fn ($row) => $row['table']->id);
            $input = $data['tables'] ?? [];
            foreach ($rows as $tableId => $row) {
                $match = $input[$tableId]['match_status'] ?? null;
                if (! in_array($match, PostExecutionVerification::matchStatuses(), true)) {
                    throw ValidationException::withMessages(["tables.$tableId.match_status" => __('bazaars.errors.match_required', ['table' => $row['table']->table_number])]);
                }
                if ($match === PostExecutionVerification::MISMATCHED && blank($input[$tableId]['note'] ?? null)) {
                    throw ValidationException::withMessages(["tables.$tableId.note" => __('bazaars.errors.mismatch_note_required', ['table' => $row['table']->table_number])]);
                }
            }

            $report = MonitoringReport::query()->forSubject(EventSubjectTypes::BAZAAR, $locked->id)
                ->where('status', MonitoringReport::STATUS_RETURNED)->lockForUpdate()->latest('id')->first()
                ?? new MonitoringReport(['subject_type' => EventSubjectTypes::BAZAAR, 'subject_id' => $locked->id]);
            $report->fill([
                'monitoring_method_id' => (int) $data['monitoring_method_id'],
                'monitor_user_id' => $actor->id,
                'observed_at' => now(),
                'general_notes' => $data['verification_note'] ?? null,
                'submitted_at' => now(),
                'status' => $return ? MonitoringReport::STATUS_RETURNED : MonitoringReport::STATUS_APPROVED,
            ])->save();

            $kept = [];
            foreach ($rows as $tableId => $row) {
                $verification = $report->verifications()->firstOrNew(['detail_type' => self::DETAIL_TABLE, 'detail_id' => $tableId]);
                $verification->fill([
                    'field_key' => self::DETAIL_TABLE.'.'.$tableId,
                    'field_label' => __('bazaars.verification.table_label', ['number' => $row['table']->table_number]),
                    'value_type' => 'json',
                    'planned_value' => $row['planned'],
                    'actual_value' => $row['actual'],
                    'match_status' => $input[$tableId]['match_status'],
                    'note' => filled($input[$tableId]['note'] ?? null) ? trim((string) $input[$tableId]['note']) : null,
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                ])->save();
                $kept[] = $verification->id;
            }
            $report->verifications()->whereNotIn('id', $kept)->delete();

            $locked->update([
                'status' => $return ? Bazaar::STATUS_EXECUTING : Bazaar::STATUS_VERIFIED,
                'verified_by' => $actor->id,
                'verified_at' => $return ? null : now(),
                'verification_note' => $data['verification_note'] ?? null,
            ]);
            $this->log($locked, $actor, $return ? 'bazaar_verification_returned' : 'bazaar_verified', $data['verification_note'] ?? null, ['monitoring_report_id' => $report->id]);
            if ($return) {
                $this->notify(collect([$locked->relationsOfficer]), 'bazaar_verification_returned', __('bazaars.notifications.returned_title'), $data['verification_note'], $locked);
            }

            return $locked;
        });
    }

    public function close(Bazaar $bazaar, User $actor): Bazaar
    {
        return DB::transaction(function () use ($bazaar, $actor) {
            $locked = Bazaar::query()->lockForUpdate()->findOrFail($bazaar->id);
            $this->assertStatus($locked, [Bazaar::STATUS_VERIFIED]);
            if (config('evaluation.subjects.bazaar.required_for_closure', true) && ! $locked->evaluation()->exists()) {
                throw ValidationException::withMessages(['closure' => __('bazaars.errors.evaluation_required')]);
            }
            $locked->update(['status' => Bazaar::STATUS_COMPLETED, 'closed_at' => now(), 'closed_by' => $actor->id]);
            $this->log($locked, $actor, 'bazaar_closed');
            $this->notify(collect([$locked->relationsOfficer]), 'bazaar_closed', __('bazaars.notifications.closed_title'), __('bazaars.notifications.closed_message', ['name' => $locked->name]), $locked);

            return $locked;
        });
    }

    /** Active users of the bazaar branch holding the permission (directly or through a role). */
    public function branchUsers(Bazaar $bazaar, string $permission): Collection
    {
        $branchId = (int) $bazaar->branch_id;
        if (! Permission::query()->where('name', $permission)->where('guard_name', 'web')->exists()) {
            return collect();
        }

        return User::permission($permission)->where('status', 'active')->where(function ($query) use ($branchId) {
            $query->where('branch_id', $branchId)->orWhereHas('assignedBranches', fn ($branch) => $branch->whereKey($branchId));
        })->get();
    }

    private function assertStatus(Bazaar $bazaar, array $statuses): void
    {
        if (! in_array($bazaar->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => __('bazaars.errors.invalid_status', ['status' => __('bazaars.statuses.'.$bazaar->status)])]);
        }
    }

    private function log(Bazaar $bazaar, User $actor, string $action, ?string $notes = null, array $meta = []): void
    {
        WorkflowActionLog::query()->create([
            'module' => self::MODULE, 'entity_type' => Bazaar::class, 'entity_id' => $bazaar->id,
            'action_type' => $action, 'status' => $bazaar->status, 'performed_by' => $actor->id,
            'notes' => $notes, 'meta' => $meta ?: null, 'performed_at' => now(),
        ]);
    }

    private function notify(Collection $users, string $type, string $title, ?string $message, Bazaar $bazaar): void
    {
        $users = $users->filter()->values();
        if ($users->isEmpty()) return;
        app(NotificationService::class)->notifyUsers($users, $type, $title, $message, route('events.bazaars.show', $bazaar), ['bazaar_id' => $bazaar->id]);
    }
}
