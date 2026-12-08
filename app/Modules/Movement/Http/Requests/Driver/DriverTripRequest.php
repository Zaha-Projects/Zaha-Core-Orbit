<?php

namespace App\Modules\Movement\Http\Requests\Driver;

use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Policies\TripPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Driver workspace writes (screen 14, Phase 9B; D13, Revision 16): only the route trip's own driver while driver
 * self-service is on. Calls TripPolicy::drives() directly, so Gate::before (super_admin) never opens a driver action
 * while the setting is off. TripExecutionService re-checks it under the trip lock.
 */
class DriverTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(TripPolicy::class)->drives($this->user(), $this->trip());
    }

    public function rules(): array
    {
        return [];
    }

    public function trip(): Trip
    {
        return $this->route('trip');
    }
}
