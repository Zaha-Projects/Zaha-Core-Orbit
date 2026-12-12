<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** published → scheduled (§15.3, Revision 10); bookings are kept. Needs trips.publish. No input. */
class UnpublishTripRequest extends TripFormRequest
{
    protected string $ability = 'unpublish';
}
