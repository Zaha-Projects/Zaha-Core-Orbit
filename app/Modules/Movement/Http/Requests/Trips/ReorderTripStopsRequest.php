<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** New stop order: every stop id of the trip once (§9.1 step 2). */
class ReorderTripStopsRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'order' => ['required', 'array', 'min:2'],
            'order.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function order(): array
    {
        return array_map('intval', array_values($this->validated()['order']));
    }
}
