<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** draft/scheduled → cancelled with a reason (§15.3). Needs trips.cancel. */
class CancelTripRequest extends TripFormRequest
{
    protected string $ability = 'cancel';

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
