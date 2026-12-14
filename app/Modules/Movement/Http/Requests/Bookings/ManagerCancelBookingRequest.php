<?php

namespace App\Modules\Movement\Http\Requests\Bookings;

/** A manager cancels anyone's join booking with a reason (§15.4). Needs movement.bookings.manage. */
class ManagerCancelBookingRequest extends BookingFormRequest
{
    protected string $ability = 'manage';

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
