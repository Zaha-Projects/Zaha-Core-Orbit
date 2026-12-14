<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** New draft trip, blank or from an approved request leg (§9.1 step 1). Needs trips.plan. */
class StoreTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Trip::class);
    }

    public function rules(): array
    {
        return ['request_leg_id' => ['nullable', 'integer', Rule::exists('movement_request_legs', 'id')]];
    }

    public function leg(): ?MovementRequestLeg
    {
        $id = $this->validated()['request_leg_id'] ?? null;

        return $id ? MovementRequestLeg::query()->find($id) : null;
    }
}
