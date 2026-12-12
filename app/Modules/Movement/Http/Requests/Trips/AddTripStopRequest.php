<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use Illuminate\Validation\Rule;

/** Add a stop: a saved location or a custom place (name, optional address and Maps link), §9.1 step 2. */
class AddTripStopRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'location_id' => ['nullable', 'integer', Rule::exists('movement_locations', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'name' => ['required_without:location_id', 'nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'maps_url' => ['nullable', 'url', 'max:2048'],
            'allows_pickup' => ['required', 'boolean'],
            'allows_drop_off' => ['required', 'boolean'],
            'position' => ['nullable', 'integer', 'min:1'],
            'running_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'next_running_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ];
    }

    /** Input for TripSchedulingService::addStop(). */
    public function stopData(): array
    {
        $data = $this->validated();

        return [
            'location_id' => $data['location_id'] ?? null,
            'name' => $data['name'] ?? null,
            'address' => $data['address'] ?? null,
            'maps_url' => $data['maps_url'] ?? null,
            'allows_pickup' => $this->boolean('allows_pickup'),
            'allows_drop_off' => $this->boolean('allows_drop_off'),
            'running_minutes' => $data['running_minutes'] ?? null,
            'distance_m' => $this->metres('distance_km'),
            'next_running_minutes' => $data['next_running_minutes'] ?? null,
        ];
    }

    public function position(): ?int
    {
        return isset($this->validated()['position']) ? (int) $this->validated()['position'] : null;
    }
}
