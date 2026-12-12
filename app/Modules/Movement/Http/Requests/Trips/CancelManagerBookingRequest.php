<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Cancel a manager-created booking with a reason (Revision 16 item 13, Revision 17 item 4; Phase 9B). Needs movement.bookings.manage. */
class CancelManagerBookingRequest extends TripFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', \App\Modules\Movement\Models\Booking::class);
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['reason' => __('movement.execution.reason')];
    }
}
