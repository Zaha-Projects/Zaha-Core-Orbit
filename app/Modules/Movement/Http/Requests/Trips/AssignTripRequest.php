<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use Illuminate\Validation\Rule;

/** Vehicle and driver assignment (§9.1 step 5, §13.5). Empty removes the resource; availability is re-checked under lock. */
class AssignTripRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'vehicle_id' => ['nullable', 'integer', Rule::exists('movement_vehicles', 'id')->whereNull('deleted_at')],
            'driver_id' => ['nullable', 'integer', Rule::exists('movement_drivers', 'id')->whereNull('deleted_at')],
            'seat_capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function vehicleId(): ?int
    {
        return isset($this->validated()['vehicle_id']) ? (int) $this->validated()['vehicle_id'] : null;
    }

    public function driverId(): ?int
    {
        return isset($this->validated()['driver_id']) ? (int) $this->validated()['driver_id'] : null;
    }

    public function seatCapacity(): ?int
    {
        return isset($this->validated()['seat_capacity']) ? (int) $this->validated()['seat_capacity'] : null;
    }
}
