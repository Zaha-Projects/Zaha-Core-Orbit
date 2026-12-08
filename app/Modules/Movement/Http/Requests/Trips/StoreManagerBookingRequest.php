<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Models\Booking;
use Illuminate\Validation\Rule;

/**
 * A manager-created booking from the panel (Revisions 16–17; Phase 9B): on behalf of an active user, or a walk-in with
 * the manager as booker and a required contact note (shown to managers only). Needs movement.bookings.manage
 * (BookingPolicy::createForOthers). Seats, stops and the trip state are checked by BookingService under the trip lock.
 */
class StoreManagerBookingRequest extends TripFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createForOthers', [Booking::class, $this->trip()]);
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['on_behalf', 'walk_in'])],
            'booked_by_user_id' => ['nullable', 'required_if:mode,on_behalf', 'integer', Rule::exists('users', 'id')->where('status', 'active')],
            'pickup_stop_id' => ['required', 'integer'],
            'dropoff_stop_id' => ['required', 'integer'],
            'passenger_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'notes' => ['nullable', 'required_if:mode,walk_in', 'string', 'max:2000'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'client_token' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return [
            'booked_by_user_id' => __('movement.execution.booker'),
            'passenger_count' => __('movement.bookings.passengers'),
            'notes' => __('movement.execution.contact_note'),
            'contact_phone' => __('movement.bookings.contact_phone'),
        ];
    }

    /** @return array<string, mixed> the BookingService::createForOthers() data */
    public function bookingData(): array
    {
        $data = $this->validated();
        $walkIn = $data['mode'] === 'walk_in';

        return [
            'walk_in' => $walkIn,
            'booked_by_user_id' => $walkIn ? null : (int) $data['booked_by_user_id'],
            'pickup_stop_id' => (int) $data['pickup_stop_id'],
            'dropoff_stop_id' => (int) $data['dropoff_stop_id'],
            'passenger_count' => (int) $data['passenger_count'],
            'notes' => $data['notes'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
        ];
    }
}
