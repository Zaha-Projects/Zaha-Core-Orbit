<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Support\MovementAudit;
use App\Modules\Movement\Support\MovementTransaction;
use Illuminate\Database\QueryException;

/**
 * Public joining and booking management (plan §10.2, §11.4–11.7, §15.4; Phase 6A, Revision 10).
 *
 * Safety under concurrency:
 * - every booking write locks its trip row first (§11.5), inside MovementTransaction (READ COMMITTED, one retry on
 *   deadlock), and re-validates everything under that lock;
 * - the leg reduction locks the request leg (§5.2 order: legs before trips); every allocation locks the leg first,
 *   so the two serialise;
 * - section capacity goes through SeatCapacityService; pending bookings never count (§11.1);
 * - "one active join per user per trip" is checked under the trip lock, with the unique active_join_key column as the
 *   database backstop; a repeated client_token returns the existing booking (§11.7).
 *
 * Join bookings, and manager-created bookings (by a manager), are cancelled here; request bookings are released through
 * TripSchedulingService::deallocate() (they change fulfilment) or by cancelling the request. Manager-created bookings
 * (on behalf of a user, or walk-ins) are createForOthers() (Phase 9A, Revision 16 items 7 and 13).
 * Authorization is done by the caller (BookingPolicy, MovementRequestPolicy). Notifications (6B, §15.5, Revisions
 * 10–11) are written inside the same transaction, so a refused operation sends nothing.
 */
class BookingService
{
    public function __construct(
        private SeatCapacityService $seats,
        private MovementRequestWorkflow $workflow,
        private MovementNotifier $notifier,
    ) {
    }

    /**
     * Join a published trip (§10.2). $data: pickup_stop_id, dropoff_stop_id, passenger_count, and optional
     * contact_phone, notes, context_type, context_id, context_label. auto_confirm inserts it as confirmed once the
     * capacity check passes; manager_approval inserts it as pending (D5).
     */
    public function join(Trip $trip, User $user, array $data, ?string $clientToken = null): Booking
    {
        if ($clientToken && ($existing = $this->byToken($user, $clientToken))) {
            return $existing; // a repeated submission (§11.7)
        }

        try {
            return MovementTransaction::run(function () use ($trip, $user, $data, $clientToken) {
                $trip = $this->lockTrip($trip->id);
                if ($clientToken && ($existing = $this->byToken($user, $clientToken))) {
                    return $existing; // the twin request committed while we waited for the lock
                }

                $this->assertJoinable($trip);
                $pax = (int) ($data['passenger_count'] ?? 0);
                $max = (int) config('movement.booking.max_passengers_per_join');
                if ($pax < 1 || $pax > $max) {
                    throw new IllegalMovementTransition(__('movement.bookings.errors.pax_range', ['max' => $max]));
                }
                if ($this->activeJoinExists($trip, $user)) {
                    throw new IllegalMovementTransition(__('movement.bookings.errors.already_joined'));
                }
                [$pickup, $dropoff] = $this->assertSpan($trip, (int) ($data['pickup_stop_id'] ?? 0), (int) ($data['dropoff_stop_id'] ?? 0));
                $this->assertSeats($trip, $pickup, $dropoff, $pax);

                $pending = config('movement.booking.mode') === 'manager_approval';
                $booking = Booking::create([
                    'movement_trip_id' => $trip->id,
                    'source' => Booking::SOURCE_JOIN,
                    'booked_by_user_id' => $user->id,
                    'branch_id' => $user->branch_id, // metadata only (R5)
                    'context_type' => $data['context_type'] ?? null,
                    'context_id' => $data['context_id'] ?? null,
                    'context_label' => $data['context_label'] ?? null,
                    'pickup_stop_id' => $pickup->id,
                    'dropoff_stop_id' => $dropoff->id,
                    'passenger_count' => $pax,
                    'contact_phone' => $data['contact_phone'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'status' => $pending ? Booking::STATUS_PENDING : Booking::STATUS_CONFIRMED,
                    'client_token' => $clientToken,
                ]);
                MovementAudit::record('booking.joined', $booking, null, $booking->only(['movement_trip_id', 'pickup_stop_id', 'dropoff_stop_id', 'passenger_count', 'status']), $user->id);
                $this->notifier->bookingCreated($booking, $trip, $user);

                return $booking;
            });
        } catch (QueryException $e) {
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }
            // The database backstops (§11.7): a twin submission with the same token, or a second active join.
            if ($clientToken && ($existing = $this->byToken($user, $clientToken))) {
                return $existing;
            }
            throw new IllegalMovementTransition(__('movement.bookings.errors.already_joined'));
        }
    }

    /**
     * A manager-created booking (§7.10 source 'manager', §14.1; Revision 16 items 7 and 13), always confirmed:
     * - on behalf of a user: $data['booked_by_user_id'], an active user, becomes the booker;
     * - a walk-in: $data['walk_in'] true, the manager is the booker and $data['notes'] (the contact note) is required.
     * Also pickup_stop_id, dropoff_stop_id, passenger_count, optional notes and contact_phone. The contact note is shown
     * to managers only. Allowed on draft, scheduled or published trips with seats set, and on an in-progress trip from a
     * stop the trip has not yet departed or passed (Revision 17 item 4), under the trip lock with the section seat
     * check (§11.4); execution writes stop times under the same lock. Joining switches and the booking close time do
     * not apply. The caller authorizes
     * (BookingPolicy::createForOthers). decided_by/decided_at record the manager who created it.
     */
    public function createForOthers(Trip $trip, User $manager, array $data, ?string $clientToken = null): Booking
    {
        if ($clientToken && ($existing = $this->byManagerToken($manager, $clientToken))) {
            return $existing; // a repeated submission (§11.7)
        }

        $walkIn = (bool) ($data['walk_in'] ?? false);
        $notes = trim((string) ($data['notes'] ?? ''));
        if ($walkIn && $notes === '') {
            throw new IllegalMovementTransition(__('movement.bookings.errors.walk_in_note_required'));
        }
        $booker = $walkIn ? $manager : User::query()->find((int) ($data['booked_by_user_id'] ?? 0));
        if (! $booker || $booker->status !== 'active') {
            throw new IllegalMovementTransition(__('movement.bookings.errors.booker_inactive'));
        }
        $pax = (int) ($data['passenger_count'] ?? 0);
        if ($pax < 1) {
            throw new IllegalMovementTransition(__('movement.bookings.errors.pax_min'));
        }

        try {
            return MovementTransaction::run(function () use ($trip, $manager, $data, $clientToken, $walkIn, $notes, $booker, $pax) {
                $trip = $this->lockTrip($trip->id);
                if ($clientToken && ($existing = $this->byManagerToken($manager, $clientToken))) {
                    return $existing;
                }
                $running = $trip->status === Trip::STATUS_IN_PROGRESS;
                if ((! $running && ! in_array($trip->status, Trip::ALLOCATABLE_STATUSES, true)) || $trip->seat_capacity === null) {
                    throw new IllegalMovementTransition(__('movement.bookings.errors.not_manager_bookable'));
                }
                [$pickup, $dropoff] = $this->assertSpan($trip, (int) ($data['pickup_stop_id'] ?? 0), (int) ($data['dropoff_stop_id'] ?? 0));
                if ($running && $this->passed($trip, $pickup)) {
                    throw new IllegalMovementTransition(__('movement.bookings.errors.pickup_departed'));
                }
                $this->assertSeats($trip, $pickup, $dropoff, $pax);

                $booking = Booking::create([
                    'movement_trip_id' => $trip->id,
                    'source' => Booking::SOURCE_MANAGER,
                    'booked_by_user_id' => $booker->id,
                    'branch_id' => $booker->branch_id, // metadata only (R5)
                    'pickup_stop_id' => $pickup->id,
                    'dropoff_stop_id' => $dropoff->id,
                    'passenger_count' => $pax,
                    'contact_phone' => $data['contact_phone'] ?? null,
                    'notes' => $notes === '' ? null : $notes,
                    'status' => Booking::STATUS_CONFIRMED,
                    'client_token' => $clientToken,
                    'decided_by' => $manager->id,
                    'decided_at' => now(),
                ]);
                // The contact note stays out of the audit row: it is shown to managers only (Revision 16 item 7).
                MovementAudit::record('booking.created_by_manager', $booking, null, $booking->only(['movement_trip_id', 'booked_by_user_id', 'pickup_stop_id', 'dropoff_stop_id', 'passenger_count', 'status']) + ['walk_in' => $walkIn], $manager->id);

                return $booking;
            });
        } catch (QueryException $e) {
            if ($clientToken && $this->isUniqueViolation($e) && ($existing = $this->byManagerToken($manager, $clientToken))) {
                return $existing;
            }
            throw $e;
        }
    }

    /** pending → confirmed (manager_approval mode, §15.4): capacity is re-checked under the trip lock; on failure it stays pending. */
    public function confirm(Booking $booking, User $manager): Booking
    {
        return MovementTransaction::run(function () use ($booking, $manager) {
            [$booking, $trip] = $this->lockBooking($booking);
            if ($booking->status !== Booking::STATUS_PENDING) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.not_pending'));
            }
            if ($trip->status !== Trip::STATUS_PUBLISHED) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.trip_not_published'));
            }
            [$pickup, $dropoff] = $this->assertSpan($trip, (int) $booking->pickup_stop_id, (int) $booking->dropoff_stop_id);
            $this->assertSeats($trip, $pickup, $dropoff, (int) $booking->passenger_count);

            $booking->update(['status' => Booking::STATUS_CONFIRMED, 'decided_by' => $manager->id, 'decided_at' => now()]);
            MovementAudit::record('booking.confirmed', $booking, ['status' => Booking::STATUS_PENDING], ['status' => Booking::STATUS_CONFIRMED], $manager->id);
            $this->notifier->bookingDecided($booking, $trip, $manager);

            return $booking;
        });
    }

    /** pending → rejected with a comment (§15.4). */
    public function reject(Booking $booking, User $manager, ?string $comment): Booking
    {
        $comment = trim((string) $comment);
        if ($comment === '') {
            throw new IllegalMovementTransition(__('movement.bookings.errors.comment_required'));
        }

        return MovementTransaction::run(function () use ($booking, $manager, $comment) {
            [$booking, $trip] = $this->lockBooking($booking);
            if ($booking->status !== Booking::STATUS_PENDING) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.not_pending'));
            }

            $booking->update(['status' => Booking::STATUS_REJECTED, 'decided_by' => $manager->id, 'decided_at' => now(), 'decision_comment' => $comment]);
            MovementAudit::record('booking.rejected', $booking, ['status' => Booking::STATUS_PENDING], ['status' => Booking::STATUS_REJECTED, 'comment' => $comment], $manager->id);
            $this->notifier->bookingDecided($booking, $trip, $manager);

            return $booking;
        });
    }

    /**
     * Cancel a pending or confirmed join booking (§15.4), or, as manager only, a manager-created booking (Revision 16). The booker may cancel only before booking closes; a manager
     * ($asManager, checked by the caller through BookingPolicy) may cancel any time before the trip ends, with a reason.
     * Works while joining is disabled (Revision 10 item 6).
     */
    public function cancel(Booking $booking, User $actor, bool $asManager, ?string $reason = null): Booking
    {
        $reason = trim((string) $reason);
        if ($asManager && $reason === '') {
            throw new IllegalMovementTransition(__('movement.bookings.errors.reason_required'));
        }

        return MovementTransaction::run(function () use ($booking, $actor, $asManager, $reason) {
            [$booking, $trip] = $this->lockBooking($booking);
            if ($booking->source !== Booking::SOURCE_JOIN && ! ($asManager && $booking->source === Booking::SOURCE_MANAGER)) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.not_join_booking'));
            }
            if (! in_array($booking->status, Booking::ACTIVE_STATUSES, true)) {
                throw new IllegalMovementTransition(__('movement.trips.errors.booking_not_active'));
            }
            // Revision 17: a manager may still cancel a manager-created booking on a running trip before its pickup.
            $runningManagerBooking = $asManager && $booking->source === Booking::SOURCE_MANAGER && $trip->status === Trip::STATUS_IN_PROGRESS
                && ! $this->passed($trip, TripStop::query()->findOrFail($booking->pickup_stop_id));
            if (! in_array($trip->status, Trip::NON_TERMINAL_STATUSES, true) && ! $runningManagerBooking) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.trip_ended'));
            }
            if (! $asManager && ($trip->booking_closes_at === null || now()->gte($trip->booking_closes_at))) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.closed'));
            }

            $old = $booking->status;
            $booking->update(['status' => Booking::STATUS_CANCELLED, 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason === '' ? null : $reason]);
            MovementAudit::record('booking.cancelled', $booking, ['status' => $old], ['status' => Booking::STATUS_CANCELLED, 'comment' => $reason === '' ? null : $reason], $actor->id);
            if ($asManager) {
                $this->notifier->bookingCancelledByManager($booking, $trip, $actor); // §15.5; nothing when the manager is the booker
            }

            return $booking;
        });
    }

    /**
     * The manager's reduction of an approved leg's passenger count with a reason (§11.6, Revisions 9–10). Locks the
     * leg, so it serialises with every allocation of that leg; refused below the leg's current allocation.
     */
    public function reduceLeg(MovementRequestLeg $leg, User $manager, int $passengers, ?string $reason): MovementRequestLeg
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new IllegalMovementTransition(__('movement.bookings.errors.reason_required'));
        }

        return MovementTransaction::run(function () use ($leg, $manager, $passengers, $reason) {
            $leg = MovementTransaction::lockLegs([$leg->id])->first() ?? throw new IllegalMovementTransition(__('movement.trips.errors.not_found'));
            $request = MovementRequest::query()->find($leg->movement_request_id);
            if (! $request || $request->status !== MovementRequest::STATUS_APPROVED) {
                throw new IllegalMovementTransition(__('movement.trips.errors.request_not_approved'));
            }
            if ($passengers < 1 || $passengers >= $leg->passenger_count) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.reduce_range', ['current' => $leg->passenger_count]));
            }

            $allocated = (int) Booking::query()
                ->where('request_leg_id', $leg->id)
                ->whereIn('status', Booking::COUNTING_STATUSES)
                ->whereHas('trip', fn ($q) => $q->whereIn('status', Trip::ALLOCATED_STATUSES))
                ->sum('passenger_count');
            if ($passengers < $allocated) {
                throw new IllegalMovementTransition(__('movement.bookings.errors.reduce_below_allocation', ['allocated' => $allocated]));
            }

            $old = $leg->passenger_count;
            $leg->update(['passenger_count' => $passengers]);
            MovementAudit::record('request.leg_reduced', $request, ['leg_id' => $leg->id, 'passenger_count' => $old], ['leg_id' => $leg->id, 'passenger_count' => $passengers, 'comment' => $reason], $manager->id);
            $this->workflow->refreshFulfilment($request);
            $this->notifier->legReduced($request, $leg, $old, $manager);

            return $leg;
        });
    }

    // ------------------------------------------------------------------ read side (screens 10–12, §11.2)

    /** @return array<int, int> section → load from the trip's counting bookings (§11.1); [] without two stops */
    public function loads(Trip $trip): array
    {
        $stops = $trip->relationLoaded('stops') ? $trip->stops : $trip->stops()->get();

        return $stops->count() < 2 ? [] : $this->seats->loads($stops->count(), $this->countingSpans($trip, $stops->pluck('sequence', 'id')));
    }

    /** @return array<int, array<int, int>> free seats [pickup sequence][drop-off sequence]; [] without seats or stops */
    public function matrix(Trip $trip): array
    {
        $stops = $trip->relationLoaded('stops') ? $trip->stops : $trip->stops()->get();
        if ($stops->count() < 2 || $trip->seat_capacity === null) {
            return [];
        }

        return $this->seats->matrix((int) $trip->seat_capacity, $stops->count(), $this->countingSpans($trip, $stops->pluck('sequence', 'id')));
    }

    /** Most free seats on any bookable span (pickup and drop-off flags respected); 0 when the trip is full. */
    public function bestFreeSeats(Trip $trip): int
    {
        $matrix = $this->matrix($trip);
        $stops = ($trip->relationLoaded('stops') ? $trip->stops : $trip->stops()->get())->keyBy('sequence');
        $best = 0;
        foreach ($matrix as $p => $row) {
            foreach ($row as $d => $free) {
                if ($stops[$p]->allows_pickup && $stops[$d]->allows_drop_off) {
                    $best = max($best, $free);
                }
            }
        }

        return $best;
    }

    /**
     * Why $user cannot join $trip right now (screen 11 refusals: joining disabled, not open, closed, already joined,
     * full), or null. Advisory for the pages; join() re-checks everything under the trip lock.
     */
    public function joinRefusal(Trip $trip, User $user): ?string
    {
        if (! config('movement.booking.joining_enabled')) {
            return __('movement.trips.errors.joining_disabled');
        }
        if ($trip->status !== Trip::STATUS_PUBLISHED || ! $trip->allows_join) {
            return __('movement.bookings.errors.not_joinable');
        }
        if (! $trip->isJoinable()) {
            return __('movement.bookings.errors.join_closed');
        }
        if ($this->activeJoinExists($trip, $user)) {
            return __('movement.bookings.errors.already_joined');
        }
        if ($this->bestFreeSeats($trip) < 1) {
            return __('movement.bookings.errors.full');
        }

        return null;
    }

    // ------------------------------------------------------------------ internals

    /** @return \Illuminate\Support\Collection<int, array{pickup: int, dropoff: int, pax: int}> */
    private function countingSpans(Trip $trip, $sequence)
    {
        // Lists may eager-load the counting bookings of many trips at once (one query per page).
        $bookings = $trip->relationLoaded('countingBookings') ? $trip->countingBookings : Booking::query()->where('movement_trip_id', $trip->id)->counting()->get();

        return $bookings
            ->map(fn (Booking $b) => ['pickup' => $sequence[$b->pickup_stop_id], 'dropoff' => $sequence[$b->dropoff_stop_id], 'pax' => $b->passenger_count]);
    }

    private function lockTrip(int $tripId): Trip
    {
        return MovementTransaction::lockTrips([$tripId])->first() ?? throw new IllegalMovementTransition(__('movement.trips.errors.not_found'));
    }

    /** @return array{0: Booking, 1: Trip} the booking re-read after its trip is locked */
    private function lockBooking(Booking $booking): array
    {
        $tripId = Booking::query()->whereKey($booking->id)->value('movement_trip_id') ?? throw new IllegalMovementTransition(__('movement.trips.errors.not_found'));
        $trip = $this->lockTrip((int) $tripId);

        return [Booking::query()->findOrFail($booking->id), $trip];
    }

    private function assertJoinable(Trip $trip): void
    {
        if (! config('movement.booking.joining_enabled')) {
            throw new IllegalMovementTransition(__('movement.trips.errors.joining_disabled'));
        }
        if (! $trip->isJoinable()) {
            // Screen 11 refusals: "closed" when only the booking close time stands in the way (Revision 10 item 4).
            $closedOnly = $trip->status === Trip::STATUS_PUBLISHED && $trip->allows_join;
            throw new IllegalMovementTransition(__($closedOnly ? 'movement.bookings.errors.join_closed' : 'movement.bookings.errors.not_joinable'));
        }
    }

    private function activeJoinExists(Trip $trip, User $user): bool
    {
        return Booking::query()->where('movement_trip_id', $trip->id)->where('booked_by_user_id', $user->id)
            ->where('source', Booking::SOURCE_JOIN)->whereIn('status', Booking::ACTIVE_STATUSES)->exists();
    }

    /** @return array{0: TripStop, 1: TripStop} */
    private function assertSpan(Trip $trip, int $pickupId, int $dropoffId): array
    {
        $pickup = TripStop::query()->where('movement_trip_id', $trip->id)->find($pickupId);
        $dropoff = TripStop::query()->where('movement_trip_id', $trip->id)->find($dropoffId);
        if (! $pickup || ! $dropoff || $pickup->sequence >= $dropoff->sequence || ! $pickup->allows_pickup || ! $dropoff->allows_drop_off) {
            throw new IllegalMovementTransition(__('movement.trips.errors.span_invalid'));
        }

        return [$pickup, $dropoff];
    }

    /** §11.4: load[k] + pax ≤ seat_capacity on every section of the span; counting bookings only (§11.1). */
    private function assertSeats(Trip $trip, TripStop $pickup, TripStop $dropoff, int $pax): void
    {
        $stops = $trip->stops()->get();
        $spans = $this->countingSpans($trip, $stops->pluck('sequence', 'id'));
        $available = $this->seats->available((int) $trip->seat_capacity, $this->seats->loads($stops->count(), $spans), $pickup->sequence, $dropoff->sequence);
        if ($available < $pax) {
            throw new IllegalMovementTransition(__('movement.trips.errors.no_seats', ['available' => max(0, $available)]));
        }
    }

    /** The trip has departed the stop, or recorded a time at a later stop (a skipped stop counts as passed). */
    private function passed(Trip $trip, TripStop $stop): bool
    {
        return TripStop::query()->where('movement_trip_id', $trip->id)
            ->where(fn ($q) => $q->where(fn ($at) => $at->where('id', $stop->id)->whereNotNull('actual_departure_at'))
                ->orWhere(fn ($later) => $later->where('sequence', '>', $stop->sequence)
                    ->where(fn ($t) => $t->whereNotNull('actual_arrival_at')->orWhereNotNull('actual_departure_at'))))
            ->exists();
    }

    private function byManagerToken(User $manager, string $token): ?Booking
    {
        return Booking::query()->where('client_token', $token)->where('source', Booking::SOURCE_MANAGER)->where('decided_by', $manager->id)->first();
    }

    private function byToken(User $user, string $token): ?Booking
    {
        return Booking::query()->where('client_token', $token)->where('booked_by_user_id', $user->id)->first();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'UNIQUE constraint');
    }
}
