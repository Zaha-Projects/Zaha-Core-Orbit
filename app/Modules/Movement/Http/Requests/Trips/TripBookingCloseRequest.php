<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;

/**
 * The booking close time (D4, Revision 10 item 4): a manual local time, or `automatic=1` to return to departure − the
 * configured minutes. Needs trips.plan. The service refuses a time after the planned departure.
 */
class TripBookingCloseRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'automatic' => ['nullable', 'boolean'],
            'booking_closes_at' => ['nullable', 'required_unless:automatic,1', 'date_format:Y-m-d H:i'],
        ];
    }

    /** null = automatic; otherwise the manual time in UTC (§9.5). */
    public function closesAt(): ?CarbonImmutable
    {
        return $this->boolean('automatic') ? null : MovementTime::toUtc($this->validated()['booking_closes_at']);
    }
}
