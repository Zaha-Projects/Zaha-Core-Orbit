<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** draft → scheduled (§15.3). Needs trips.publish (Revision 6). No input. */
class ScheduleTripRequest extends TripFormRequest
{
    protected string $ability = 'schedule';
}
