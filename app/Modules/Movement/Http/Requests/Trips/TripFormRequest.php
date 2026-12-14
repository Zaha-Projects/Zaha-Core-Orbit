<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the trip write actions (plan §5.2: one Form Request per write action). Each subclass names the TripPolicy
 * ability it needs on the route's trip (§14.3, Revision 6): plan, schedule, unschedule or cancel.
 */
abstract class TripFormRequest extends FormRequest
{
    /** TripPolicy ability checked against the route's trip. */
    protected string $ability = 'plan';

    public function authorize(): bool
    {
        return $this->user()->can($this->ability, $this->trip());
    }

    public function rules(): array
    {
        return [];
    }

    public function trip(): Trip
    {
        return $this->route('trip');
    }

    /** Distance in kilometres from the form, stored in metres. */
    protected function metres(?string $field): ?int
    {
        $value = $field === null ? null : $this->input($field);

        return $value === null || $value === '' ? null : (int) round((float) $value * 1000);
    }
}
