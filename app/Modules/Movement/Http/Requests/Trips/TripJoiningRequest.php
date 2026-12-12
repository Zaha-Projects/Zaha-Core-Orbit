<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** The per-trip joining switch `allows_join` (Revision 10 item 5). Needs trips.plan. */
class TripJoiningRequest extends TripFormRequest
{
    public function rules(): array
    {
        return ['allows_join' => ['required', 'boolean']];
    }
}
