<?php

namespace App\Modules\Movement\Http\Requests\Bookings;

/** The booker cancels their own join booking before booking closes (§15.4). Only the booker; managers use ManagerCancelBookingRequest. */
class CancelOwnBookingRequest extends BookingFormRequest
{
    protected string $ability = 'cancelOwn';

    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:2000']];
    }
}
