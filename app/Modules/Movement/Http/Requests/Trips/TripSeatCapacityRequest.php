<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Seats offered (§13.5, Revision 6 item 11); the service checks the vehicle capacity and the section loads. */
class TripSeatCapacityRequest extends TripFormRequest
{
    public function rules(): array
    {
        return ['seat_capacity' => ['required', 'integer', 'min:1', 'max:1000']];
    }
}
