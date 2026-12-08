<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Mark a booking of the route's trip as a no-show from the manager's panel (§13.6; Phase 9B). Needs movement.trips.execute. */
class ExecutionBookingRequest extends TripFormRequest
{
    protected string $ability = 'manageExecution';
}
