<?php

namespace App\Modules\Movement\Http\Requests\Bookings;

use App\Modules\Movement\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Join a published trip (screen 11; §10.2, §11.4, §11.7, D20). Any active user (BookingPolicy::create). The stops must
 * belong to the route's trip; BookingService re-checks order, flags, seats and joinability under the trip lock.
 */
class JoinTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [\App\Modules\Movement\Models\Booking::class, $this->trip()]);
    }

    public function rules(): array
    {
        $stopOfTrip = Rule::exists('movement_trip_stops', 'id')->where('movement_trip_id', $this->trip()->id);

        return [
            'pickup_stop_id' => ['required', 'integer', $stopOfTrip],
            'dropoff_stop_id' => ['required', 'integer', 'different:pickup_stop_id', $stopOfTrip],
            'passenger_count' => ['required', 'integer', 'min:1', 'max:'.(int) config('movement.booking.max_passengers_per_join')],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'context_label' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'client_token' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return [
            'pickup_stop_id' => __('movement.bookings.pickup'),
            'dropoff_stop_id' => __('movement.bookings.dropoff'),
            'passenger_count' => __('movement.bookings.passengers'),
            'contact_phone' => __('movement.bookings.contact_phone'),
            'context_label' => __('movement.bookings.context_label'),
            'notes' => __('movement.bookings.notes'),
        ];
    }

    public function trip(): Trip
    {
        return $this->route('trip');
    }

    /** @return array<string, mixed> the BookingService::join() payload */
    public function payload(): array
    {
        return collect($this->validated())->except('client_token')->all();
    }
}
