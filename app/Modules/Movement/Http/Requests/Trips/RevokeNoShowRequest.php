<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Turn a no-show back into confirmed, with a reason (Revision 16 item 1; Phase 9B). Needs movement.trips.execute. */
class RevokeNoShowRequest extends TripFormRequest
{
    protected string $ability = 'manageExecution';

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['reason' => __('movement.execution.reason')];
    }
}
