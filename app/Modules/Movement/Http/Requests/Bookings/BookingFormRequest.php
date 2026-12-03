<?php

namespace App\Modules\Movement\Http\Requests\Bookings;

use App\Modules\Movement\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the booking write actions (screen 12). Each subclass names the BookingPolicy ability it needs on the
 * route's booking: cancelOwn (the booker), manage (a manager's cancel) or decide (confirm/reject).
 */
abstract class BookingFormRequest extends FormRequest
{
    protected string $ability = 'cancel';

    public function authorize(): bool
    {
        return $this->user()->can($this->ability, $this->booking());
    }

    public function rules(): array
    {
        return [];
    }

    public function booking(): Booking
    {
        return $this->route('booking');
    }
}
