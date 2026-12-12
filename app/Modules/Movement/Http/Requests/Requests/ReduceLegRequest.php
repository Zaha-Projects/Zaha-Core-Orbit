<?php

namespace App\Modules\Movement\Http\Requests\Requests;

use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The manager's reduction of an approved leg's passenger count with a reason (§11.6; Revision 10 items 13 and 17:
 * movement.requests.review). BookingService checks the range and the current allocation under the leg lock.
 */
class ReduceLegRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reduceLeg', $this->movementRequest());
    }

    public function rules(): array
    {
        return [
            'passenger_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['passenger_count' => __('movement.requests.passengers'), 'reason' => __('movement.requests.reduce_reason')];
    }

    public function movementRequest(): MovementRequest
    {
        return $this->route('movementRequest');
    }

    public function leg(): MovementRequestLeg
    {
        return $this->route('leg');
    }
}
