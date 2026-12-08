<?php

namespace App\Modules\Movement\Http\Requests\Settings;

use App\Modules\Movement\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;

/** Switch driver self-service (D13; movement.settings.manage, Revision 17 item 1). MovementSettings re-checks and audits. */
class DriverSelfServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageDriverSelfService', Trip::class);
    }

    public function rules(): array
    {
        return ['driver_self_service' => ['required', 'boolean']];
    }
}
