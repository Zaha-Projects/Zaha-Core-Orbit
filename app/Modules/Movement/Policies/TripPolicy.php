<?php

namespace App\Modules\Movement\Policies;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Support\MovementPermission;
use App\Modules\Movement\Support\MovementSettings;

/**
 * §14.3 planning, assignment, scheduling and cancellation rows (Revision 6). Permission-based only, active users
 * only, no branch isolation (R5); super_admin passes through Gate::before.
 * - trips.plan: draft trips, stops, times, seats, assignment, pairing, allocation, the booking close time and the
 *   allows_join switch (Revision 10);
 * - trips.publish: schedule and unschedule, publish and unpublish (Phase 6A, Revision 10);
 * - trips.cancel: cancel;
 * - trips.merge: the merge screen, preview, merge and revert (Phase 8B, screen 13, §12);
 * - trips.execute: record and correct execution on any trip (Phase 9A, Revision 16);
 * - settings.manage: switch driver self-service (Revision 17);
 * - the trip's own driver: acknowledge and record execution, only while driver self-service is on (D13, drives()).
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
     * Public trip page (screen 10). Published and in-progress trips: every active user (§14.1, Revision 16 item 5).
     * Other trips, completed ones included: users with a booking on it (any status; request bookings are booked for the
     * requester), and users who may open the planner (Revision 11 item 2).
     */
    public function viewPublic(User $user, Trip $trip): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        return in_array($trip->status, Trip::PUBLIC_STATUSES, true)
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

    /** Record execution on any trip, and correct recorded times and no-shows with a reason (§14.1, Revision 16). */
    public function manageExecution(User $user): bool
    {
        return $this->allows($user, MovementPermission::TRIPS_EXECUTE);
    }

    /** Record departures, arrivals and no-shows on this trip: a manager, or its own driver while self-service is on. */
    public function execute(User $user, Trip $trip): bool
    {
        return $this->manageExecution($user) || $this->drives($user, $trip);
    }

    /** Acknowledge the assignment (§14.3): the trip's own driver only, while self-service is on. */
    public function acknowledge(User $user, Trip $trip): bool
    {
        return $this->drives($user, $trip);
    }

    /** Switch driver self-service on or off (D13; movement.settings.manage, Revision 17 item 1). */
    public function manageDriverSelfService(User $user): bool
    {
        return $this->allows($user, MovementPermission::SETTINGS_MANAGE);
    }

    /** Movement reports (§17.2, screen 15; D12: movement_manager, super_admin, executive_manager). */
    public function viewReports(User $user): bool
    {
        return $this->allows($user, MovementPermission::REPORTS_VIEW);
    }

    /**
     * The user is this trip's driver and may act as one (D13, §13.3): driver self-service is on, the user is active and
     * holds movement.driver.workspace, and the trip's driver is an active, not deleted driver record linked to this user.
     * A driver without an account can never pass. Not subject to Gate::before: services call it directly.
     */
    public function drives(User $user, Trip $trip): bool
    {
        $driver = $trip->driver_id ? $this->workspaceDriver($user) : null;

        return $driver !== null && (int) $driver->id === (int) $trip->driver_id;
    }

    /**
     * The driver record behind the user's workspace (screen 14, Phase 9B): driver self-service on, an active user with
     * movement.driver.workspace, linked to an active, not deleted driver. Null otherwise. Not subject to Gate::before.
     */
    public function workspaceDriver(User $user): ?Driver
    {
        if (! MovementSettings::driverSelfService() || ! $this->allows($user, MovementPermission::DRIVER_WORKSPACE)) {
            return null;
        }

        return Driver::query()->where('user_id', $user->id)->where('employment_status', Driver::STATUS_ACTIVE)->first();
    }
}
