<?php

namespace App\Modules\Movement\Policies;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Support\MovementPermission;

/**
 * §14.3 planning, assignment, scheduling and cancellation rows (Revision 6). Permission-based only, active users
 * only, no branch isolation (R5); super_admin passes through Gate::before.
 * - trips.plan: draft trips, stops, times, seats, assignment, pairing, allocation, the booking close time and the
 *   allows_join switch (Revision 10);
 * - trips.publish: schedule and unschedule, publish and unpublish (Phase 6A, Revision 10);
 * - trips.cancel: cancel;
 * - trips.merge: the merge screen, preview, merge and revert (Phase 8B, screen 13, §12).
 * Joining is BookingPolicy / authenticated-only (§14.1). The public trip page is viewPublic() (Revision 11 item 2).
 */
class TripPolicy
{
    use ChecksMovementPermission;

    /** The manager's trip list and planner. */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PLAN)
            || $this->allows($user, MovementPermission::TRIPS_PUBLISH)
            || $this->allows($user, MovementPermission::TRIPS_CANCEL);
    }

    public function view(User $user, Trip $trip): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Public trip page (screen 10). Published trips: every active user (§14.1). Other trips: users with a booking on it
     * (any status; request bookings are booked for the requester), and users who may open the planner (Revision 11 item 2).
     */
    public function viewPublic(User $user, Trip $trip): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        return $trip->status === Trip::STATUS_PUBLISHED
            || $this->viewAny($user)
            || Booking::query()->where('movement_trip_id', $trip->id)->where('booked_by_user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PLAN);
    }

    /** Stops, times, seats, vehicle and driver, pairing and request-leg allocation. */
    public function plan(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PLAN);
    }

    public function schedule(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PUBLISH);
    }

    public function unschedule(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PUBLISH);
    }

    public function publish(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PUBLISH);
    }

    public function unpublish(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_PUBLISH);
    }

    public function cancel(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_CANCEL);
    }

    /** Merge other trips into this one, and revert its merges (§12.3–12.4, §14.3; Phase 8B). */
    public function merge(User $user, Trip $trip): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_MERGE);
    }
}
