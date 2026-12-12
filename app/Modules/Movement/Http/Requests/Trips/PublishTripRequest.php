<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** scheduled → published (§15.3, Revision 10). Needs trips.publish. No input. */
class PublishTripRequest extends TripFormRequest
{
    protected string $ability = 'publish';
}
