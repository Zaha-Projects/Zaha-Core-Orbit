<?php

namespace App\Modules\Movement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A scheduled vehicle run (plan §7.8, §15.3). Datetimes are UTC. Trips are never deleted (§7.12):
 * they end as `cancelled`, `completed` or `merged`.
 *
 * Manual transitions: draft → scheduled, scheduled → draft, draft/scheduled → cancelled (Phase 5, Revision 6);
 * scheduled → published, published → scheduled, published → cancelled (Phase 6). A published trip also drops to
 * draft when its vehicle or driver is removed; that is a side effect of assignment, not a manual transition (§15.3).
 * Merging (Phase 8A, §12.3–12.4): scheduled/published → merged, and merged → draft when the merge is reverted.
 * Execution (Phase 9A, Revision 16): scheduled/published → in_progress when the first departure is recorded, and
 * in_progress → completed when the arrival at the last stop is recorded (TripExecutionService only).
 */
class Trip extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_MERGED = 'merged';

    /** How the timetable was set (§9.4, Revision 15); null (timed before the column existed) counts as depart_at. */
    public const ANCHOR_DEPART_AT = 'depart_at';
    public const ANCHOR_ARRIVE_BY = 'arrive_by';
    public const ANCHOR_LATEST = 'latest';

    /** Manual transitions of Phases 5–6 (Revisions 6 and 10), merging (Phase 8A) and execution (Phase 9A). */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_SCHEDULED, self::STATUS_CANCELLED],
        self::STATUS_SCHEDULED => [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_CANCELLED, self::STATUS_MERGED, self::STATUS_IN_PROGRESS],
        self::STATUS_PUBLISHED => [self::STATUS_SCHEDULED, self::STATUS_CANCELLED, self::STATUS_MERGED, self::STATUS_IN_PROGRESS],
        self::STATUS_IN_PROGRESS => [self::STATUS_COMPLETED],
        self::STATUS_MERGED => [self::STATUS_DRAFT],
    ];

    /** Trips a driver may acknowledge, and that the first recorded departure starts (§15.3). */
    public const STARTABLE_STATUSES = [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED];

    /** Trips whose no-shows may be recorded or corrected (§13.6, Revision 16 item 13). */
    public const EXECUTED_STATUSES = [self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

    /** Shown on the schedule and the public trip page to every active user (§14.1, Revision 16 item 5). */
    public const PUBLIC_STATUSES = [self::STATUS_PUBLISHED, self::STATUS_IN_PROGRESS];

    /** Trips that can be merged, as target or source (§12.3). */
    public const MERGEABLE_STATUSES = [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED];

    /** Trips planning may still change (§15.3, Revision 10 item 16). */
    public const EDITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_SCHEDULED, self::STATUS_PUBLISHED];

    /** Trips whose resources are reserved and every edit must leave valid (§13.5, §15.3). */
    public const VALIDATED_STATUSES = [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED];

    /** Trips whose blocked window makes the vehicle and driver busy (§13.1). */
    public const BLOCKING_STATUSES = [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED, self::STATUS_IN_PROGRESS];

    /** Not yet started and not ended: planning may still change them (§13.6, Revision 6). */
    public const NON_TERMINAL_STATUSES = [self::STATUS_DRAFT, self::STATUS_SCHEDULED, self::STATUS_PUBLISHED];

    /** A request leg may be allocated only to these trips (§11.6). */
    public const ALLOCATABLE_STATUSES = self::NON_TERMINAL_STATUSES;

    /** Trips whose confirmed request bookings count as allocated, "A" in §8.5 and §11.6. */
    public const ALLOCATED_STATUSES = [self::STATUS_DRAFT, self::STATUS_SCHEDULED, self::STATUS_PUBLISHED, self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

    /** Trips whose confirmed request bookings count as scheduled, "S" in §8.5. */
    public const SCHEDULED_STATUSES = [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED, self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

    /** Bookings on these trips are never counted (§11.1). */
    public const ENDED_WITHOUT_SERVICE = [self::STATUS_CANCELLED, self::STATUS_MERGED];

    protected $table = 'movement_trips';

    protected $fillable = [
        'reference_no', 'status', 'vehicle_id', 'driver_id', 'seat_capacity', 'planned_departure_at', 'planned_arrival_at', 'timetable_anchor', 'timetable_anchor_stop_id',
        'pre_trip_buffer_minutes', 'post_trip_buffer_minutes', 'blocked_from', 'blocked_until', 'paired_trip_id',
        'vehicle_waits_between', 'driver_waits_between', 'allows_join', 'booking_closes_at', 'booking_closes_manually', 'estimated_distance_m',
        'estimated_duration_s', 'route_source', 'merged_into_trip_id', 'published_at', 'published_by', 'cancelled_at',
        'cancelled_by', 'cancellation_reason', 'actual_departure_at', 'actual_arrival_at', 'driver_acknowledged_at', 'created_by',
    ];

    protected $casts = [
        'seat_capacity' => 'integer',
        'pre_trip_buffer_minutes' => 'integer',
        'post_trip_buffer_minutes' => 'integer',
        'planned_departure_at' => 'datetime',
        'planned_arrival_at' => 'datetime',
        'blocked_from' => 'datetime',
        'blocked_until' => 'datetime',
        'vehicle_waits_between' => 'boolean',
        'driver_waits_between' => 'boolean',
        'allows_join' => 'boolean',
        'booking_closes_at' => 'datetime',
        'booking_closes_manually' => 'boolean',
        'published_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'actual_departure_at' => 'datetime',
        'actual_arrival_at' => 'datetime',
        'driver_acknowledged_at' => 'datetime',
    ];

    public function vehicle() { return $this->belongsTo(Vehicle::class)->withTrashed(); }
    public function driver() { return $this->belongsTo(Driver::class)->withTrashed(); }
    public function stops() { return $this->hasMany(TripStop::class, 'movement_trip_id')->orderBy('sequence'); }
    public function bookings() { return $this->hasMany(Booking::class, 'movement_trip_id'); }
    public function countingBookings() { return $this->hasMany(Booking::class, 'movement_trip_id')->whereIn('status', Booking::COUNTING_STATUSES); }
    public function pairedTrip() { return $this->belongsTo(self::class, 'paired_trip_id'); }
    public function mergedInto() { return $this->belongsTo(self::class, 'merged_into_trip_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function canceller() { return $this->belongsTo(User::class, 'cancelled_by'); }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isNonTerminal(): bool
    {
        return in_array($this->status, self::NON_TERMINAL_STATUSES, true);
    }

    /**
     * Public joining is open (§10.2, Revision 10): the trip is published, joining is allowed on it and in the module,
     * and the booking close time is still ahead.
     */
    public function isJoinable(?\DateTimeInterface $now = null): bool
    {
        $now ??= now();

        return $this->status === self::STATUS_PUBLISHED
            && $this->allows_join
            && (bool) config('movement.booking.joining_enabled')
            && $this->booking_closes_at !== null
            && $this->booking_closes_at->getTimestamp() > $now->getTimestamp();
    }

    public function hasWindow(): bool
    {
        return $this->blocked_from !== null && $this->blocked_until !== null;
    }
}
