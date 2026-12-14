<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** Correct a recorded time with a reason (Revision 16 item 1; Phase 9B). Needs movement.trips.execute. */
class CorrectExecutionRequest extends TripFormRequest
{
    protected string $ability = 'manageExecution';

    public function rules(): array
    {
        return [
            'stop_id' => ['required', 'integer'],
            'event' => ['required', Rule::in([TripExecutionService::ARRIVAL, TripExecutionService::DEPARTURE])],
            'at' => ['required', 'date_format:Y-m-d H:i'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['at' => __('movement.execution.time'), 'reason' => __('movement.execution.reason')];
    }

    public function stopId(): int
    {
        return (int) $this->validated()['stop_id'];
    }

    public function event(): string
    {
        return $this->validated()['event'];
    }

    public function at(): CarbonImmutable
    {
        return MovementTime::toUtc($this->validated()['at']);
    }
}
