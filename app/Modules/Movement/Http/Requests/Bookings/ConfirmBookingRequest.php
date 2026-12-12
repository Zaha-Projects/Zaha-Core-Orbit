<?php

namespace App\Modules\Movement\Http\Requests\Bookings;

/** pending → confirmed (manager_approval mode, §15.4). Needs movement.bookings.manage. No input. */
class ConfirmBookingRequest extends BookingFormRequest
{
    protected string $ability = 'decide';
}
