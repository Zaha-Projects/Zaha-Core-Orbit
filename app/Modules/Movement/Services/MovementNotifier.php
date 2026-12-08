<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Policies\TripPolicy;
use App\Modules\Movement\Support\MovementPermission;
use App\Modules\Movement\Support\MovementTime;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Recipient resolution for Movement notifications (plan §15.5, Revisions 5 and 7). In-app only, via
 * NotificationService::notifyUsers. Text comes from resources/lang/{ar,en}/movement.php.
 *
 * Trip notifications (5A-2, Revision 7; 6B, Revisions 10–11):
 * - links are per recipient: bookers and request owners get the public trip page (screen 10, Revision 10 item 10),
 *   managers the planner, drivers the workspace (screen 14) while driver self-service is on, else none (Phase 9B);
 *   request notices keep the request page;
 * - the acting user is never notified of their own action, except the booker's receipt for a join (Revision 11 item 1);
 * - callers send them inside the operation's transaction, so a refused change sends nothing.
 */
class MovementNotifier
{
    public function __construct(private NotificationService $notifications)
    {
    }

    /**
     * Active users who can review requests. Spatie's permission() scope returns role and direct holders
     * but ignores per-user denials (User::hasPermissionTo), so every candidate is re-checked.
     * The scope throws when the permission row does not exist (an install without MovementPermissionSeeder); then
     * nobody holds it, so there is nobody to notify and the operation itself must not fail.
     */
    public function managers(): Collection
    {
        try {
            $candidates = User::permission(MovementPermission::REQUESTS_REVIEW)->get();
        } catch (PermissionDoesNotExist) {
            return collect();
        }

        return $candidates
            ->filter(fn (User $user) => $user->status === 'active' && $user->hasPermissionTo(MovementPermission::REQUESTS_REVIEW))
            ->values();
    }

    public function requestSubmitted(MovementRequest $request, bool $resubmitted): void
    {
        $this->send($this->managers(), 'movement.request.submitted', $resubmitted ? 'resubmitted' : 'submitted', $request);
    }

    public function requestDecided(MovementRequest $request): void
    {
        $this->send($this->requester($request), 'movement.request.decided', $request->status, $request);
    }

    public function requestCancelled(MovementRequest $request, User $actor): void
    {
        // A requester's cancel informs the managers; a manager's cancel informs the requester (§8.4).
        $recipients = $actor->id === $request->requester_id ? $this->managers() : $this->requester($request);
        $this->send($recipients->reject(fn (User $user) => $user->id === $actor->id), 'movement.request.cancelled', 'cancelled', $request);
    }

    /**
     * §8.4, §15.5: a cancelled request released bookings on these trips, so their drivers are told (type
     * movement.request.cancelled; drivers have no link, Revision 7). The request-side recipients are handled by requestCancelled().
     *
     * @param Collection<int, Trip> $trips non-terminal trips whose bookings of the request were cancelled
     */
    public function requestCancelledOnTrips(MovementRequest $request, User $actor, Collection $trips): void
    {
        foreach ($trips as $trip) {
            $this->sendTrip($trip, $actor, 'movement.request.cancelled', 'request_cancelled_trip', $this->driverEntries($trip, $trip->driver_id), ['request' => $request->reference_no]);
        }
    }

    /** §8.5, §15.2: the request's fulfilment regressed and needs re-planning (Revision 7). */
    public function fulfilmentDropped(MovementRequest $request): void
    {
        $this->send($this->managers(), 'movement.request.fulfilment_dropped', 'fulfilment_dropped', $request);
    }

    // ------------------------------------------------------------------ trips (§15.3, §15.5; Revision 7)

    /** draft → scheduled: the assigned driver and the owners of the trip's request bookings. */
    public function tripScheduled(Trip $trip, User $actor): void
    {
        $bookings = $this->activeBookings($trip);
        $this->sendTrip($trip, $actor, 'movement.trip.scheduled', 'trip_scheduled', [
            ...$this->bookingOwners($trip, $bookings),
            ...$this->driverEntries($trip, $trip->driver_id),
        ]);
    }

    /** Times or stops of a scheduled trip changed: active bookers and the driver. */
    public function tripRescheduled(Trip $trip, User $actor): void
    {
        $bookings = $this->activeBookings($trip);
        $this->sendTrip($trip, $actor, 'movement.trip.rescheduled', 'trip_rescheduled', [
            ...$this->bookingOwners($trip, $bookings),
            ...$this->driverEntries($trip, $trip->driver_id),
        ]);
    }

    /**
     * A stop's pickup/drop-off flag changed on a scheduled trip (Revision 7 item 6): only the bookers whose active
     * bookings board or alight at that stop; not the driver.
     */
    public function stopFlagsChanged(Trip $trip, int $stopId, User $actor): void
    {
        $bookings = $this->activeBookings($trip)->filter(fn (Booking $b) => (int) $b->pickup_stop_id === $stopId || (int) $b->dropoff_stop_id === $stopId);
        $this->sendTrip($trip, $actor, 'movement.trip.rescheduled', 'trip_rescheduled', $this->bookingOwners($trip, $bookings));
    }

    /**
     * Trip cancelled (§15.3 recipients, Revision 7): the bookers whose bookings were active before the cancellation,
     * the driver, the request owners and the managers.
     *
     * @param Collection<int, Booking> $bookings the bookings that were active before the cancellation
     */
    public function tripCancelled(Trip $trip, User $actor, Collection $bookings): void
    {
        $this->sendTrip($trip, $actor, 'movement.trip.cancelled', 'trip_cancelled', [
            ...$this->managers()->map(fn (User $user) => [$user, $this->tripLinkFor($user, $trip)])->all(),
            ...$this->bookingOwners($trip, $bookings),
            ...$this->driverEntries($trip, $trip->driver_id),
        ], ['reason' => (string) $trip->cancellation_reason]);
    }

    /** Driver assigned, replaced or removed on a draft or scheduled trip (Revision 7): the new and the previous driver. */
    public function driverChanged(Trip $trip, User $actor, ?int $previousDriverId, ?int $newDriverId): void
    {
        if ((int) $previousDriverId === (int) $newDriverId) {
            return;
        }
        if ($newDriverId) {
            $this->sendTrip($trip, $actor, 'movement.trip.driver_changed', 'trip_driver_assigned', $this->driverEntries($trip, $newDriverId));
        }
        if ($previousDriverId) {
            $this->sendTrip($trip, $actor, 'movement.trip.driver_changed', 'trip_driver_removed', $this->driverEntries($trip, $previousDriverId));
        }
    }

    /** scheduled → published (§15.3, §15.5): the owners of the trip's request bookings. */
    public function tripPublished(Trip $trip, User $actor): void
    {
        $bookings = $this->activeBookings($trip)->where('source', Booking::SOURCE_REQUEST);
        $this->sendTrip($trip, $actor, 'movement.trip.published', 'trip_published', $this->bookingOwners($trip, $bookings));
    }

    /**
     * A published trip dropped to draft because its vehicle or driver was removed (Revision 10 item 12): active
     * bookers and request owners. A manual unpublish sends nothing.
     */
    public function tripUnpublished(Trip $trip, User $actor): void
    {
        $this->sendTrip($trip, $actor, 'movement.trip.unpublished', 'trip_unpublished', $this->bookingOwners($trip, $this->activeBookings($trip)));
    }

    /** The vehicle type changed on a scheduled or published trip (§15.3, Revision 10 item 12): active bookers. */
    public function vehicleChanged(Trip $trip, User $actor): void
    {
        $type = $trip->vehicle?->vehicleType?->display_name ?? '—';
        $this->sendTrip($trip, $actor, 'movement.trip.vehicle_changed', 'trip_vehicle_changed', $this->bookers($trip, $this->activeBookings($trip)), ['type' => $type]);
    }

    /**
     * A user joined (§15.5, D5): the booker's receipt (an exception to the actor rule, Revision 11 item 1) and one
     * notice per join to the managers, linked to the booking management list.
     */
    public function bookingCreated(Booking $booking, Trip $trip, User $actor): void
    {
        $span = $this->spanParams($booking);
        $this->deliver($trip, 'movement.booking.created', $booking->status === Booking::STATUS_PENDING ? 'booking_pending' : 'booking_confirmed',
            [[$actor, route('movement.published.show', $trip)]], $span);
        $this->sendTrip($trip, $actor, 'movement.booking.created', 'booking_created_manager',
            $this->managers()->map(fn (User $user) => [$user, route('movement.bookings.manage', ['trip' => $trip->reference_no])])->all(), $span);
    }

    /** pending → confirmed / rejected by the manager (§15.4, §15.5): the booker. */
    public function bookingDecided(Booking $booking, Trip $trip, User $actor): void
    {
        $event = $booking->status === Booking::STATUS_CONFIRMED ? 'booking_decided_confirmed' : 'booking_decided_rejected';
        $this->sendTrip($trip, $actor, 'movement.booking.decided', $event, $this->bookers($trip, collect([$booking])),
            $this->spanParams($booking) + ['comment' => (string) $booking->decision_comment]);
    }

    /** A manager cancelled someone's booking (§15.5): the booker. */
    public function bookingCancelledByManager(Booking $booking, Trip $trip, User $actor): void
    {
        $this->sendTrip($trip, $actor, 'movement.booking.cancelled', 'booking_cancelled', $this->bookers($trip, collect([$booking])),
            $this->spanParams($booking) + ['reason' => (string) $booking->cancellation_reason]);
    }

    /** The manager reduced an approved leg's passengers (§11.6, Revision 10 item 12): the requester, linked to the request. */
    public function legReduced(MovementRequest $request, \App\Modules\Movement\Models\MovementRequestLeg $leg, int $from, User $actor): void
    {
        $this->send($this->requester($request)->reject(fn (User $user) => $user->id === $actor->id), 'movement.request.leg_reduced', 'leg_reduced', $request,
            ['from' => $from, 'to' => $leg->passenger_count, 'leg' => 'movement.requests.'.$leg->leg_type], ['leg']);
    }

    // ------------------------------------------------------------------ execution (§15.3; Phase 9B)

    /** scheduled/published → in_progress (§15.3): the managers, linked to the planner. The actor is never notified. */
    public function tripStarted(Trip $trip, User $actor): void
    {
        $this->sendTrip($trip, $actor, 'movement.trip.started', 'trip_started',
            $this->managers()->map(fn (User $user) => [$user, $this->tripLinkFor($user, $trip)])->all());
    }

    /** in_progress → completed (§15.3): the managers and the owners of the trip's request bookings. */
    public function tripCompleted(Trip $trip, User $actor): void
    {
        $bookings = Booking::query()->where('movement_trip_id', $trip->id)->where('source', Booking::SOURCE_REQUEST)
            ->whereIn('status', Booking::COUNTING_STATUSES)->with(['bookedBy', 'requestLeg'])->get();
        $this->sendTrip($trip, $actor, 'movement.trip.completed', 'trip_completed', [
            ...$this->managers()->map(fn (User $user) => [$user, $this->tripLinkFor($user, $trip)])->all(),
            ...$this->bookingOwners($trip, $bookings),
        ]);
    }

    // ------------------------------------------------------------------ merges (§12.3–12.4, §15.5; Phase 8B)

    /**
     * $source was merged into $target (type movement.trip.merged). Sent inside the merge transaction.
     * - owners of the moved bookings (bookers and request owners): the new trip, its departure and vehicle type
     *   (never the plate, D7), linked to the target's public page;
     * - owners of the target's own bookings, only when the merge changed the target's times;
     * - the drivers of the target and of the source (linked to screen 14 while self-service is on), and the managers.
     * The actor is never notified (sendTrip).
     *
     * @param Collection<int, Booking> $moved the source's bookings, now on the target
     * @param Collection<int, Booking> $targetOwn the target's active bookings from before the merge
     */
    public function tripMerged(Trip $target, Trip $source, Collection $moved, Collection $targetOwn, bool $targetRetimed, ?int $sourceDriverId, User $actor, string $reason): void
    {
        $target->loadMissing('vehicle.vehicleType');
        $params = ['source' => (string) $source->reference_no, 'type' => $target->vehicle?->vehicleType?->display_name ?? '—'];
        $this->sendTrip($target, $actor, 'movement.trip.merged', 'trip_merged', $this->bookingOwners($target, $moved), $params);
        if ($targetRetimed) {
            $this->sendTrip($target, $actor, 'movement.trip.merged', 'trip_merged_target', $this->bookingOwners($target, $targetOwn), $params);
        }
        $this->sendTrip($target, $actor, 'movement.trip.merged', 'trip_merged_staff', [
            ...$this->managers()->map(fn (User $user) => [$user, $this->tripLinkFor($user, $target)])->all(),
            ...$this->driverEntries($target, $target->driver_id),
            ...$this->driverEntries($target, $sourceDriverId),
        ], $params + ['reason' => $reason]);
    }

    /**
     * The merge of $source into $target was reverted (type movement.trip.merge_reverted, Revision 14 item 6): the owners
     * of the bookings moved back ("being re-planned", linked to the source's public page), the drivers of the target
     * and the source's former driver, and the managers. The actor is never notified.
     *
     * @param Collection<int, Booking> $movedBack bookings now back on the source
     */
    public function tripMergeReverted(Trip $target, Trip $source, Collection $movedBack, ?int $sourceDriverId, User $actor, string $reason): void
    {
        $this->sendTrip($source, $actor, 'movement.trip.merge_reverted', 'trip_merge_reverted', $this->bookingOwners($source, $movedBack), ['target' => (string) $target->reference_no]);
        $this->sendTrip($target, $actor, 'movement.trip.merge_reverted', 'trip_merge_reverted_staff', [
            ...$this->managers()->map(fn (User $user) => [$user, $this->tripLinkFor($user, $target)])->all(),
            ...$this->driverEntries($target, $target->driver_id),
            ...$this->driverEntries($target, $sourceDriverId),
        ], ['source' => (string) $source->reference_no, 'reason' => $reason]);
    }

    // ------------------------------------------------------------------ internals

    /** @return list<array{0: User, 1: ?string}> the bookers of $bookings, linked to the public trip page */
    private function bookers(Trip $trip, Collection $bookings): array
    {
        return $bookings->map(fn (Booking $b) => $b->loadMissing('bookedBy')->bookedBy)->filter()
            ->map(fn (User $user) => [$user, route('movement.published.show', $trip)])->values()->all();
    }

    /** @return array{passengers: int, pickup: string, dropoff: string} */
    private function spanParams(Booking $booking): array
    {
        $booking->loadMissing(['pickupStop', 'dropoffStop']);

        return ['passengers' => (int) $booking->passenger_count, 'pickup' => (string) $booking->pickupStop?->name, 'dropoff' => (string) $booking->dropoffStop?->name];
    }

    private function requester(MovementRequest $request): Collection
    {
        return collect([$request->requester])->filter();
    }

    /** @return Collection<int, Booking> */
    private function activeBookings(Trip $trip): Collection
    {
        return Booking::query()->where('movement_trip_id', $trip->id)->whereIn('status', Booking::ACTIVE_STATUSES)->with(['bookedBy', 'requestLeg'])->get();
    }

    /**
     * Bookers and request owners (for request bookings the booker is the requester). Their link is the public trip
     * page (Revision 10 item 10), which they may open even when the trip is not published (Revision 11 item 2).
     *
     * @return list<array{0: User, 1: ?string}>
     */
    private function bookingOwners(Trip $trip, Collection $bookings): array
    {
        $entries = [];
        foreach ($bookings as $booking) {
            $booking->loadMissing(['bookedBy', 'requestLeg']);
            $requestId = $booking->requestLeg?->movement_request_id;
            $owners = array_filter([$booking->bookedBy, $requestId ? MovementRequest::query()->find($requestId)?->requester : null]);
            foreach ($owners as $user) {
                $entries[] = [$user, route('movement.published.show', $trip)];
            }
        }

        return $entries;
    }

    /** @return list<array{0: User, 1: ?string}> the driver's linked user, if any, linked to the planner or the driver workspace */
    private function driverEntries(Trip $trip, ?int $driverId): array
    {
        $user = $driverId ? Driver::withTrashed()->find($driverId)?->user : null;

        if (! $user) {
            return [];
        }
        $url = $this->tripLinkFor($user, $trip);
        // Screen 14 only while driver self-service is on and this user drives the trip (Revision 16 item 1).
        if ($url === null && app(TripPolicy::class)->drives($user, $trip)) {
            $url = route('movement.driver.trips.show', $trip);
        }

        return [[$user, $url]];
    }

    private function tripLinkFor(User $user, Trip $trip): ?string
    {
        return $user->can('view', $trip) ? route('movement.trips.show', $trip) : null;
    }

    /**
     * @param list<array{0: User, 1: ?string}> $entries recipients with their link; the first entry per user wins
     */
    private function sendTrip(Trip $trip, User $actor, string $type, string $event, array $entries, array $extra = []): void
    {
        $recipients = [];
        foreach ($entries as [$user, $url]) {
            if ($user->id === $actor->id) {
                continue;
            }
            // Prefer a link over none when the same user appears twice (e.g. a manager who is also a booker).
            if (! isset($recipients[$user->id]) || ($recipients[$user->id][1] === null && $url !== null)) {
                $recipients[$user->id] = [$user, $url];
            }
        }
        $this->deliver($trip, $type, $event, array_values($recipients), $extra);
    }

    /**
     * Write the notices without the actor filter (sendTrip() applies it; the booker's receipt bypasses it).
     *
     * @param list<array{0: User, 1: ?string}> $recipients
     */
    private function deliver(Trip $trip, string $type, string $event, array $recipients, array $extra = []): void
    {
        if ($recipients === []) {
            return;
        }

        $departure = $trip->planned_departure_at ? MovementTime::toLocal($trip->planned_departure_at)->format('Y-m-d H:i') : '—';
        $params = ['reference' => $trip->reference_no, 'departure' => $departure] + $extra;
        $titleKey = 'movement.notifications.'.$event.'.title';
        $messageKey = 'movement.notifications.'.$event.'.message';

        foreach (collect($recipients)->groupBy(fn (array $entry) => (string) $entry[1]) as $url => $group) {
            $this->notifications->notifyUsers(
                $group->map(fn (array $entry) => $entry[0])->values(),
                $type,
                __($titleKey, $params),
                __($messageKey, $params),
                $url === '' ? null : $url,
                [
                    'module' => 'movement',
                    'trip_id' => $trip->id,
                    'reference_no' => $trip->reference_no,
                    'event' => $event,
                    'i18n' => ['title_key' => $titleKey, 'message_key' => $messageKey, 'replace' => $params, 'translated_replace_keys' => []],
                ]
            );
        }
    }

    /** @param list<string> $translated keys of $extra whose values are lang keys, rendered in each viewer's locale */
    private function send(Collection $users, string $type, string $event, MovementRequest $request, array $extra = [], array $translated = []): void
    {
        if ($users->isEmpty()) {
            return;
        }

        $params = ['reference' => $request->reference_no] + $extra;
        $rendered = $params;
        foreach ($translated as $key) {
            $rendered[$key] = __($params[$key]);
        }
        $titleKey = 'movement.notifications.'.$event.'.title';
        $messageKey = 'movement.notifications.'.$event.'.message';

        // Same i18n meta convention as WorkflowNotificationService: the menu renders in the viewer's locale.
        $this->notifications->notifyUsers(
            $users,
            $type,
            __($titleKey, $rendered),
            __($messageKey, $rendered),
            route('movement.requests.show', $request),
            [
                'module' => 'movement',
                'request_id' => $request->id,
                'reference_no' => $request->reference_no,
                'event' => $event,
                'i18n' => ['title_key' => $titleKey, 'message_key' => $messageKey, 'replace' => $params, 'translated_replace_keys' => $translated],
            ]
        );
    }
}
