<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Models\MovementRequestLeg;
use Illuminate\Validation\Rule;

/** Allocate passengers of an approved request leg to a span of this trip (§9.1 step 6, §11.6). */
class AllocateRequestLegRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'request_leg_id' => ['required', 'integer', Rule::exists('movement_request_legs', 'id')],
            'pickup_stop_id' => ['required', 'integer'],
            'dropoff_stop_id' => ['required', 'integer', 'different:pickup_stop_id'],
            'passenger_count' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function leg(): MovementRequestLeg
    {
        return MovementRequestLeg::query()->findOrFail($this->validated()['request_leg_id']);
    }
}
