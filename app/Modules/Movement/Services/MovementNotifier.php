<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Support\MovementPermission;
use App\Modules\Movement\Support\MovementTime;
use App\Services\NotificationService;
use Illuminate\Support\Collection;

/**
 * Recipient resolution for Movement notifications (plan §15.5, Revisions 5 and 7). In-app only, via
 * NotificationService::notifyUsers. Text comes from resources/lang/{ar,en}/movement.php.
 *
 * Trip notifications (5A-2, Revision 7):
 * - links are per recipient: the planner for users who may open it, the request page for request owners, none for drivers;
 * - the acting user is never notified of their own action;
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
     */
    public function managers(): Collection
    {
        return User::permission(MovementPermission::REQUESTS_REVIEW)->get()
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

    // ------------------------------------------------------------------ internals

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
     * Bookers and request owners. In Phase 5 every booking is a request booking booked for the requester, so both are
     * the same people; the request page is their link unless they may open the planner.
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
                $entries[] = [$user, $this->tripLinkFor($user, $trip) ?? ($requestId ? route('movement.requests.show', $requestId) : null)];
            }
        }

        return $entries;
    }

    /** @return list<array{0: User, 1: ?string}> the driver's linked user, if any (no link: drivers have no trip page yet) */
    private function driverEntries(Trip $trip, ?int $driverId): array
    {
        $user = $driverId ? Driver::withTrashed()->find($driverId)?->user : null;

        return $user ? [[$user, $this->tripLinkFor($user, $trip)]] : [];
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

    private function send(Collection $users, string $type, string $event, MovementRequest $request): void
    {
        if ($users->isEmpty()) {
            return;
        }

        $params = ['reference' => $request->reference_no];
        $titleKey = 'movement.notifications.'.$event.'.title';
        $messageKey = 'movement.notifications.'.$event.'.message';

        // Same i18n meta convention as WorkflowNotificationService: the menu renders in the viewer's locale.
        $this->notifications->notifyUsers(
            $users,
            $type,
            __($titleKey, $params),
            __($messageKey, $params),
            route('movement.requests.show', $request),
            [
                'module' => 'movement',
                'request_id' => $request->id,
                'reference_no' => $request->reference_no,
                'event' => $event,
                'i18n' => ['title_key' => $titleKey, 'message_key' => $messageKey, 'replace' => $params, 'translated_replace_keys' => []],
            ]
        );
    }
}
