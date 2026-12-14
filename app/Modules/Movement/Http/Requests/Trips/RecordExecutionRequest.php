<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * Record a stop's departure or arrival from the manager's panel (Phase 9B). Needs movement.trips.execute. An empty
 * time means now; otherwise a local time (§9.5), which the service refuses in the future.
 */
class RecordExecutionRequest extends TripFormRequest
{
    protected string $ability = 'manageExecution';

    public function rules(): array
    {
        return [
            'stop_id' => ['required', 'integer'],
            'event' => ['required', Rule::in([TripExecutionService::ARRIVAL, TripExecutionService::DEPARTURE])],
            'at' => ['nullable', 'date_format:Y-m-d H:i'],
        ];
    }

    public function attributes(): array
    {
        return ['at' => __('movement.execution.time')];
    }

    public function stopId(): int
    {
        return (int) $this->validated()['stop_id'];
    }

    public function event(): string
    {
        return $this->validated()['event'];
    }

    public function at(): ?CarbonImmutable
    {
        $at = $this->validated()['at'] ?? null;

        return $at ? MovementTime::toUtc($at) : null;
    }
}
