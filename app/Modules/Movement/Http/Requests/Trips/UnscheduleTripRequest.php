<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** scheduled → draft (§15.3). Needs trips.publish (Revision 6). No input. */
class UnscheduleTripRequest extends TripFormRequest
{
    protected string $ability = 'unschedule';
}
