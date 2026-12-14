<?php

namespace App\Modules\Movement\Http\Requests\Bookings;

/** pending → rejected with a comment (§15.4). Needs movement.bookings.manage. */
class RejectBookingRequest extends BookingFormRequest
{
    protected string $ability = 'decide';

    public function rules(): array
    {
        return ['comment' => ['required', 'string', 'max:2000']];
    }
}
