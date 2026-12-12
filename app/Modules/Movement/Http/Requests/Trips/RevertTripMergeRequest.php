<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Revert one merge into the route's trip, with a reason (§12.4; Phase 8B). Needs trips.merge. */
class RevertTripMergeRequest extends TripFormRequest
{
    protected string $ability = 'merge';

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
