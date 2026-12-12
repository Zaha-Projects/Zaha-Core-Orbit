<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Exceptions\MovementLockSetChanged;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Policies\TripPolicy;
use App\Modules\Movement\Support\MovementAudit;
use App\Modules\Movement\Support\MovementTime;
use App\Modules\Movement\Support\MovementTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Trip execution (plan §13.6, §15.3–15.4; Phase 9A, Revision 16 items 1–3 and 13).
 *
 * Who acts, re-checked under the trip lock on every call:
 * - a manager (movement.trips.execute, TripPolicy::manageExecution) records on any trip and corrects with a reason;
 * - the trip's own driver (TripPolicy::drives: driver self-service on, movement.driver.workspace, linked active driver
 *   record) acknowledges and records the current time on their own trips only. With self-service off every driver
 *   action is refused.
 *
 * Recording: the departure from the first stop starts the trip (scheduled/published → in_progress); the arrival at the
 * last stop completes it (in_progress → completed) and refreshes the fulfilment of the requests it serves (§8.5). Each
 * new time comes after every time already recorded on the trip; stops may be skipped, but a skipped time is never
 * back-filled. No time is in the future. All times are stored in UTC.
 *
 * Locks (§5.2): the request legs of the trip's bookings, then the trip; a leg set that changed in between rolls back
 * and retries (MovementLockSetChanged), as in TripSchedulingService. Stops and bookings are written only under the trip
 * lock. Execution never moves the planned busy window (Revision 16 item 6). Start and completion notify inside the
 * transaction (§15.3, Phase 9B: MovementNotifier::tripStarted / tripCompleted); the actor is never notified.
 */
class TripExecutionService
{
    public const ARRIVAL = 'arrival';
    public const DEPARTURE = 'departure';

    private const ROLE_MANAGER = 'manager';
    private const ROLE_DRIVER = 'driver';

    public function __construct(private MovementRequestWorkflow $workflow, private TripPolicy $policy, private MovementNotifier $notifier)
    {
    }

    /** The trip's own driver confirms the assignment (§14.3) while it is scheduled or published; repeating is a no-op. */
    public function acknowledge(Trip $trip, User $driver): Trip
    {
        return MovementTransaction::run(function () use ($trip, $driver) {
            [$trip] = $this->lockTrip($trip->id);
            if (! $this->policy->drives($driver, $trip)) {
                throw new AuthorizationException(__('movement.execution.errors.not_your_trip'));
            }
            if (! in_array($trip->status, Trip::STARTABLE_STATUSES, true)) {
                throw new IllegalMovementTransition(__('movement.execution.errors.not_acknowledgeable'));
            }
            if ($trip->driver_acknowledged_at === null) {
                $trip->update(['driver_acknowledged_at' => now()]);
                MovementAudit::record('trip.acknowledged', $trip, ['driver_acknowledged_at' => null], ['driver_acknowledged_at' => $this->utc($trip->driver_acknowledged_at), 'driver_id' => $trip->driver_id], $driver->id);
            }

            return $trip->fresh();
        });
    }

    public function recordDeparture(Trip $trip, TripStop $stop, User $actor, ?\DateTimeInterface $at = null): Trip
    {
        return $this->record($trip, $stop, self::DEPARTURE, $actor, $at);
    }

    public function recordArrival(Trip $trip, TripStop $stop, User $actor, ?\DateTimeInterface $at = null): Trip
    {
        return $this->record($trip, $stop, self::ARRIVAL, $actor, $at);
    }

    /**
     * confirmed → no_show (§13.6, §15.4) on an in-progress or completed trip, once the pickup stop's actual (else
     * planned) departure has passed. The seats stay counted (D21). A request booking's fulfilment is refreshed: §8.5
     * counts confirmed bookings only.
     */
    public function recordNoShow(Booking $booking, User $actor): Booking
    {
        return MovementTransaction::run(function () use ($booking, $actor) {
            [$trip, $booking] = $this->lockBooking($booking);
            $role = $this->role($trip, $actor);
            if (! in_array($trip->status, Trip::EXECUTED_STATUSES, true)) {
                throw new IllegalMovementTransition(__('movement.execution.errors.no_show_trip_status'));
            }
            if ($booking->status !== Booking::STATUS_CONFIRMED) {
                throw new IllegalMovementTransition(__('movement.execution.errors.no_show_not_confirmed'));
            }
            $pickup = TripStop::query()->findOrFail($booking->pickup_stop_id);
            $departed = $pickup->actual_departure_at ?? $pickup->planned_departure_at;
            if ($departed === null || now()->lt($departed)) {
                throw new IllegalMovementTransition(__('movement.execution.errors.no_show_too_early', ['time' => $departed ? MovementTime::toLocal($departed)->format('Y-m-d H:i') : '—']));
            }

            $booking->update(['status' => Booking::STATUS_NO_SHOW]);
            MovementAudit::record('booking.no_show', $booking, ['status' => Booking::STATUS_CONFIRMED], ['status' => Booking::STATUS_NO_SHOW, 'recorded_as' => $role], $actor->id);
            $this->workflow->refreshFulfilmentForLegs([$booking->request_leg_id]);

            return $booking;
        });
    }

    /** Manager correction: no_show → confirmed, with a reason, audited (Revision 16 item 1). */
    public function revokeNoShow(Booking $booking, User $manager, ?string $reason): Booking
    {
        $reason = $this->reason($reason);

        return MovementTransaction::run(function () use ($booking, $manager, $reason) {
            [$trip, $booking] = $this->lockBooking($booking);
            $this->assertManager($manager);
            if ($booking->status !== Booking::STATUS_NO_SHOW) {
                throw new IllegalMovementTransition(__('movement.execution.errors.not_no_show'));
            }

            $booking->update(['status' => Booking::STATUS_CONFIRMED]);
            MovementAudit::record('booking.no_show_corrected', $booking, ['status' => Booking::STATUS_NO_SHOW], ['status' => Booking::STATUS_CONFIRMED, 'comment' => $reason], $manager->id);
            $this->workflow->refreshFulfilmentForLegs([$booking->request_leg_id]);

            return $booking;
        });
    }

    /**
     * Manager correction of a recorded arrival or departure, with a reason, audited (Revision 16 item 1). The time must
     * stay between the recorded times before and after it and not be in the future; the trip's actual departure or
     * arrival follows its first or last stop. A missing time cannot be added this way, and a start or a completion
     * cannot be undone.
     */
    public function correctTime(Trip $trip, TripStop $stop, string $event, \DateTimeInterface $at, User $manager, ?string $reason): Trip
    {
        $reason = $this->reason($reason);
        $at = MovementTime::toUtc($at);

        return MovementTransaction::run(function () use ($trip, $stop, $event, $at, $manager, $reason) {
            [$trip] = $this->lockTrip($trip->id);
            $this->assertManager($manager);
            $stops = $this->stops($trip);
            $stop = $stops->firstWhere('id', $stop->id) ?? throw new IllegalMovementTransition(__('movement.execution.errors.stop_not_on_trip'));
            $field = $this->field($event);
            if ($stop->{$field} === null) {
                throw new IllegalMovementTransition(__('movement.execution.errors.not_recorded'));
            }
            if ($at->gt(now())) {
                throw new IllegalMovementTransition(__('movement.execution.errors.future'));
            }

            $ordinal = $this->ordinal($stops, $stop, $event);
            foreach ($this->recordedEvents($stops) as [$other, $time]) {
                if (($other < $ordinal && $at->lt($time)) || ($other > $ordinal && $at->gt($time))) {
                    throw new IllegalMovementTransition(__('movement.execution.errors.correction_order'));
                }
            }

            $old = $this->utc($stop->{$field});
            $stop->update([$field => $at]);
            $tripChanges = [];
            if ($event === self::DEPARTURE && $stop->id === $stops->first()->id) {
                $tripChanges['actual_departure_at'] = $at;
            }
            if ($event === self::ARRIVAL && $stop->id === $stops->last()->id) {
                $tripChanges['actual_arrival_at'] = $at;
            }
            if ($tripChanges !== []) {
                $trip->update($tripChanges);
            }
            MovementAudit::record('trip.stop_time_corrected', $trip, ['stop_id' => $stop->id, $field => $old], ['stop_id' => $stop->id, $field => $this->utc($at), 'comment' => $reason], $manager->id);

            return $trip->fresh();
        });
    }

    /**
     * What a driver or a manager sees per stop (§16 screen 14 and the manager panel; D9 for Phase 9, Revision 16 item 3):
     * the boarding and alighting bookings with the booker's name and passenger count, never passenger names. The contact
     * note is included for managers only. Only counting bookings (confirmed, no_show) are listed.
     *
     * @return list<array{stop: TripStop, boarding: list<array>, alighting: list<array>}>
     *
     * @throws AuthorizationException a driver while self-service is off, or anyone else
     */
    public function stopSheet(Trip $trip, User $viewer): array
    {
        $role = $this->role($trip, $viewer);
        $bookings = Booking::query()->where('movement_trip_id', $trip->id)->counting()->with('bookedBy:id,name')->orderBy('id')->get();
        $line = fn (Booking $b) => [
            'booking_id' => $b->id,
            'booker' => $b->bookedBy?->name,
            'passengers' => $b->passenger_count,
            'status' => $b->status,
        ] + ($role === self::ROLE_MANAGER ? ['source' => $b->source, 'notes' => $b->notes, 'contact_phone' => $b->contact_phone] : []);

        return $this->stops($trip)->map(fn (TripStop $stop) => [
            'stop' => $stop,
            'boarding' => $bookings->where('pickup_stop_id', $stop->id)->map($line)->values()->all(),
            'alighting' => $bookings->where('dropoff_stop_id', $stop->id)->map($line)->values()->all(),
        ])->values()->all();
    }

    // ------------------------------------------------------------------ internals

    private function record(Trip $trip, TripStop $stop, string $event, User $actor, ?\DateTimeInterface $at): Trip
    {
        $field = $this->field($event);

        return MovementTransaction::run(function () use ($trip, $stop, $event, $field, $actor, $at) {
            [$trip, $legs] = $this->lockTrip($trip->id);
            $role = $this->role($trip, $actor);
            if ($role === self::ROLE_DRIVER && $at !== null) {
                throw new IllegalMovementTransition(__('movement.execution.errors.driver_records_now'));
            }
            $now = CarbonImmutable::now('UTC');
            $at = $at === null ? $now : MovementTime::toUtc($at);
            if ($at->gt($now)) {
                throw new IllegalMovementTransition(__('movement.execution.errors.future'));
            }

            $stops = $this->stops($trip);
            $stop = $stops->firstWhere('id', $stop->id) ?? throw new IllegalMovementTransition(__('movement.execution.errors.stop_not_on_trip'));
            $isFirst = $stop->id === $stops->first()->id;
            $isLast = $stop->id === $stops->last()->id;
            if ($event === self::ARRIVAL && $isFirst) {
                throw new IllegalMovementTransition(__('movement.execution.errors.no_arrival_at_first'));
            }
            if ($event === self::DEPARTURE && $isLast) {
                throw new IllegalMovementTransition(__('movement.execution.errors.no_departure_at_last'));
            }
            if ($stop->{$field} !== null) {
                throw new IllegalMovementTransition(__('movement.execution.errors.already_recorded'));
            }

            $starts = $event === self::DEPARTURE && $isFirst;
            $completes = $event === self::ARRIVAL && $isLast;
            if ($starts) {
                $this->guardTransition($trip, Trip::STATUS_IN_PROGRESS);
            } elseif ($trip->status !== Trip::STATUS_IN_PROGRESS) {
                throw new IllegalMovementTransition(__(in_array($trip->status, Trip::STARTABLE_STATUSES, true) ? 'movement.execution.errors.first_departure_first' : 'movement.execution.errors.not_in_progress'));
            }

            $ordinal = $this->ordinal($stops, $stop, $event);
            foreach ($this->recordedEvents($stops) as [$other, $time]) {
                if ($other > $ordinal) {
                    throw new IllegalMovementTransition(__('movement.execution.errors.out_of_order'));
                }
                if ($at->lt($time)) {
                    throw new IllegalMovementTransition(__('movement.execution.errors.before_previous', ['time' => MovementTime::toLocal($time)->format('Y-m-d H:i')]));
                }
            }

            $stop->update([$field => $at]);
            MovementAudit::record('trip.stop_'.$event.'_recorded', $trip, null, ['stop_id' => $stop->id, $field => $this->utc($at), 'recorded_as' => $role], $actor->id);
            if ($starts) {
                $from = $trip->status;
                $trip->update(['status' => Trip::STATUS_IN_PROGRESS, 'actual_departure_at' => $at]);
                MovementAudit::record('trip.started', $trip, ['status' => $from], ['status' => Trip::STATUS_IN_PROGRESS, 'actual_departure_at' => $this->utc($at)], $actor->id);
            }
            if ($completes) {
                $trip->update(['status' => Trip::STATUS_COMPLETED, 'actual_arrival_at' => $at]);
                MovementAudit::record('trip.completed', $trip, ['status' => Trip::STATUS_IN_PROGRESS], ['status' => Trip::STATUS_COMPLETED, 'actual_arrival_at' => $this->utc($at)], $actor->id);
            }
            if ($starts || $completes) {
                $this->workflow->refreshFulfilmentForLegs($legs->keys()); // §8.5: completed once every serving trip is
            }
            if ($starts) {
                $this->notifier->tripStarted($trip, $actor);
            }
            if ($completes) {
                $this->notifier->tripCompleted($trip, $actor);
            }

            return $trip->fresh();
        });
    }

    /**
     * Lock the request legs of the trip's bookings, then the trip (§5.2).
     *
     * @return array{0: Trip, 1: Collection<int, \App\Modules\Movement\Models\MovementRequestLeg>}
     */
    private function lockTrip(int $tripId): array
    {
        $legIds = fn () => Booking::query()->where('movement_trip_id', $tripId)->whereNotNull('request_leg_id')->pluck('request_leg_id')->unique()->all();

        $legs = MovementTransaction::lockLegs($legIds());
        $trip = MovementTransaction::lockTrips([$tripId])->first() ?? throw new IllegalMovementTransition(__('movement.trips.errors.not_found'));
        if (array_diff($legIds(), $legs->keys()->all()) !== []) {
            throw new MovementLockSetChanged();
        }

        return [$trip, $legs];
    }

    /** @return array{0: Trip, 1: Booking} the trip locked first, then the booking re-read under that lock */
    private function lockBooking(Booking $booking): array
    {
        $tripId = Booking::query()->whereKey($booking->id)->value('movement_trip_id') ?? throw new IllegalMovementTransition(__('movement.trips.errors.not_found'));
        [$trip] = $this->lockTrip((int) $tripId);
        $booking = Booking::query()->findOrFail($booking->id);
        if ((int) $booking->movement_trip_id !== (int) $trip->id) {
            throw new MovementLockSetChanged(); // moved by a merge or revert in between
        }

        return [$trip, $booking];
    }

    /** Manager first (any trip); otherwise the trip's own driver while self-service is on. */
    private function role(Trip $trip, User $actor): string
    {
        if (Gate::forUser($actor)->allows('manageExecution', Trip::class)) {
            return self::ROLE_MANAGER;
        }
        if ($this->policy->drives($actor, $trip)) {
            return self::ROLE_DRIVER;
        }

        throw new AuthorizationException(__('movement.execution.errors.not_allowed'));
    }

    private function assertManager(User $actor): void
    {
        if (! Gate::forUser($actor)->allows('manageExecution', Trip::class)) {
            throw new AuthorizationException(__('movement.execution.errors.manager_only'));
        }
    }

    private function guardTransition(Trip $trip, string $to): void
    {
        if (! $trip->canTransitionTo($to)) {
            throw new IllegalMovementTransition(__(in_array($trip->status, Trip::EXECUTED_STATUSES, true) ? 'movement.execution.errors.already_recorded' : 'movement.execution.errors.not_startable'));
        }
    }

    /** @return Collection<int, TripStop> in sequence order */
    private function stops(Trip $trip): Collection
    {
        return TripStop::query()->where('movement_trip_id', $trip->id)->orderBy('sequence')->get()->values();
    }

    /** Position of an event in the trip: departure of stop i (0-based) = 2i, arrival = 2i − 1. */
    private function ordinal(Collection $stops, TripStop $stop, string $event): int
    {
        $index = $stops->search(fn (TripStop $s) => $s->id === $stop->id);

        return $event === self::DEPARTURE ? 2 * $index : 2 * $index - 1;
    }

    /** @return list<array{0: int, 1: CarbonImmutable}> every recorded time with its position */
    private function recordedEvents(Collection $stops): array
    {
        $events = [];
        foreach ($stops->values() as $i => $stop) {
            if ($stop->actual_arrival_at !== null) {
                $events[] = [2 * $i - 1, CarbonImmutable::instance($stop->actual_arrival_at)];
            }
            if ($stop->actual_departure_at !== null) {
                $events[] = [2 * $i, CarbonImmutable::instance($stop->actual_departure_at)];
            }
        }

        return $events;
    }

    private function field(string $event): string
    {
        return match ($event) {
            self::ARRIVAL => 'actual_arrival_at',
            self::DEPARTURE => 'actual_departure_at',
            default => throw new \InvalidArgumentException("Unknown execution event {$event}."),
        };
    }

    private function reason(?string $reason): string
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new IllegalMovementTransition(__('movement.execution.errors.reason_required'));
        }

        return $reason;
    }

    private function utc(?\DateTimeInterface $value): ?string
    {
        return $value ? CarbonImmutable::instance($value)->utc()->format('Y-m-d H:i:s') : null;
    }
}
