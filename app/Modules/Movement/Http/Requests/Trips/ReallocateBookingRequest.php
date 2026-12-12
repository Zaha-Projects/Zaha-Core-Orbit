<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Models\Trip;
use Illuminate\Validation\Rule;

/** Move passengers of a request booking to a span of another trip (§11.6 re-allocation). Needs trips.plan on both trips. */
class ReallocateBookingRequest extends TripFormRequest
{
    public function authorize(): bool
    {
        $target = Trip::query()->find($this->input('to_trip_id'));

        return parent::authorize() && (! $target || $this->user()->can('plan', $target));
    }

    public function rules(): array
    {
        return [
            'to_trip_id' => ['required', 'integer', Rule::exists('movement_trips', 'id'), Rule::notIn([$this->trip()->id])],
            'pickup_stop_id' => ['required', 'integer'],
            'dropoff_stop_id' => ['required', 'integer', 'different:pickup_stop_id'],
            'passenger_count' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function target(): Trip
    {
        return Trip::query()->findOrFail($this->validated()['to_trip_id']);
    }
}
