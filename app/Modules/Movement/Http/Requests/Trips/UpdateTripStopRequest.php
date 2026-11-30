<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Edit a stop's snapshot fields, pickup/drop-off flags and the section ending at it (§9.1 steps 2–3). */
class UpdateTripStopRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'maps_url' => ['nullable', 'url', 'max:2048'],
            'allows_pickup' => ['required', 'boolean'],
            'allows_drop_off' => ['required', 'boolean'],
            'running_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:5000'],
        ];
    }

    /** Input for TripSchedulingService::updateStop(). */
    public function stopData(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'maps_url' => $data['maps_url'] ?? null,
            'allows_pickup' => $this->boolean('allows_pickup'),
            'allows_drop_off' => $this->boolean('allows_drop_off'),
            'running_minutes' => $data['running_minutes'] ?? null,
            'distance_m' => $this->metres('distance_km'),
        ];
    }
}
