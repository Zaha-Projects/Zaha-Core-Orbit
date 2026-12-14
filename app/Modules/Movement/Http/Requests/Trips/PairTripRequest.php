<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Models\Trip;
use Illuminate\Validation\Rule;

/** Pair outbound and return trips (§13.7). driver_waits_between defaults to the vehicle flag (D22). Needs trips.plan on both. */
class PairTripRequest extends TripFormRequest
{
    public function authorize(): bool
    {
        $other = Trip::query()->find($this->input('paired_trip_id'));

        return parent::authorize() && (! $other || $this->user()->can('plan', $other));
    }

    public function rules(): array
    {
        return [
            'paired_trip_id' => ['required', 'integer', Rule::exists('movement_trips', 'id'), Rule::notIn([$this->trip()->id])],
            'vehicle_waits_between' => ['required', 'boolean'],
            'driver_waits_between' => ['nullable', Rule::in(['', '0', '1'])],
        ];
    }

    public function other(): Trip
    {
        return Trip::query()->findOrFail($this->validated()['paired_trip_id']);
    }

    /** null = same as the vehicle flag (D22). */
    public function driverWaits(): ?bool
    {
        $value = $this->validated()['driver_waits_between'] ?? null;

        return $value === null || $value === '' ? null : $value === '1';
    }
}
