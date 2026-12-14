<?php

namespace App\Modules\Movement\Policies;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Support\MovementPermission;

/**
 * §14.3 join and booking rows (Revision 3; Phase 6A). Joining, and viewing or cancelling one's own bookings, need
 * only an active account (R8, §14.1); the trip's state (published, joining open, booking close) is checked by
 * BookingService under the trip lock. Managing anyone's bookings needs movement.bookings.manage. Active users only,
 * no branch isolation (R5); super_admin passes through Gate::before.
 */
class BookingPolicy
{
    use ChecksMovementPermission;

    /** Join a trip: any active user (the service decides whether the trip is joinable). */
    public function create(User $user, Trip $trip): bool
    {
        return $user->status === 'active';
    }

    /** "My bookings". */
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    /** Every booking, for the manager's booking management (screen 12). */
    public function manage(User $user): bool
    {
        return $this->allows($user, MovementPermission::BOOKINGS_MANAGE);
    }

    public function view(User $user, Booking $booking): bool
    {
        return ($user->status === 'active' && $this->owns($user, $booking)) || $this->manage($user);
    }

    /** Own booking (before booking closes, enforced by the service) or any booking as manager (with a reason). */
    public function cancel(User $user, Booking $booking): bool
    {
        return ($user->status === 'active' && $this->owns($user, $booking)) || $this->manage($user);
    }

    /** The booker's own cancel route (throttled, before booking closes; §11.7, §15.4). Managers use cancel() with a reason. */
    public function cancelOwn(User $user, Booking $booking): bool
    {
        return $user->status === 'active' && $this->owns($user, $booking);
    }

    /** A manager-created booking: on behalf of a user, or a walk-in with the manager as booker (§7.10, Revision 16 item 7). */
    public function createForOthers(User $user, Trip $trip): bool
    {
        return $this->manage($user);
    }

    /** Confirm or reject a pending booking (manager_approval mode, D5). */
    public function decide(User $user, Booking $booking): bool
    {
        return $this->manage($user);
    }

    private function owns(User $user, Booking $booking): bool
    {
        return (int) $booking->booked_by_user_id === (int) $user->id;
    }
}
