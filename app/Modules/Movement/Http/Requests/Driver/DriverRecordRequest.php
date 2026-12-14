<?php

namespace App\Modules\Movement\Http\Requests\Driver;

use App\Modules\Movement\Services\TripExecutionService;
use Illuminate\Validation\Rule;

/** The driver records a stop's departure or arrival at the current time (Revision 16 item 13; screen 14). */
class DriverRecordRequest extends DriverTripRequest
{
    public function rules(): array
    {
        return [
            'stop_id' => ['required', 'integer'],
            'event' => ['required', Rule::in([TripExecutionService::ARRIVAL, TripExecutionService::DEPARTURE])],
        ];
    }
}
