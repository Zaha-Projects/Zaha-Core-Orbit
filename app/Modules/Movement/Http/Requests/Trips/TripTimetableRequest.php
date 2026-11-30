<?php

namespace App\Modules\Movement\Http\Requests\Trips;

use App\Modules\Movement\Support\MovementTime;
use Illuminate\Validation\Rule;

/**
 * Manual running and dwell minutes plus the anchor (§9.1 steps 3–4, §9.4): depart at a local time, arrive by a local
 * time at a stop, or the latest departure that meets every booking deadline. Local times become UTC via MovementTime.
 */
class TripTimetableRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'running' => ['nullable', 'array'],
            'running.*' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'dwell' => ['nullable', 'array'],
            'dwell.*' => ['nullable', 'integer', 'min:0', 'max:600'],
            'anchor_type' => ['required', Rule::in(['depart_at', 'arrive_by', 'latest'])],
            'anchor_at' => ['nullable', 'required_unless:anchor_type,latest', 'date_format:Y-m-d H:i'],
            'anchor_stop_id' => ['nullable', 'required_if:anchor_type,arrive_by', 'integer'],
        ];
    }

    /** @return array<int, int> stop id → minutes, blanks left out */
    public function running(): array
    {
        return $this->minutes('running');
    }

    /** @return array<int, int> stop id → minutes, blanks left out */
    public function dwell(): array
    {
        return $this->minutes('dwell');
    }

    /** Anchor for TripSchedulingService::setTimetable(), in UTC. */
    public function anchor(): array
    {
        $data = $this->validated();

        return match ($data['anchor_type']) {
            'latest' => ['type' => 'latest'],
            'arrive_by' => ['type' => 'arrive_by', 'at' => MovementTime::toUtc($data['anchor_at']), 'stop_id' => (int) $data['anchor_stop_id']],
            default => ['type' => 'depart_at', 'at' => MovementTime::toUtc($data['anchor_at'])],
        };
    }

    private function minutes(string $field): array
    {
        $values = [];
        foreach ((array) ($this->validated()[$field] ?? []) as $stopId => $minutes) {
            if ($minutes !== null && $minutes !== '') {
                $values[(int) $stopId] = (int) $minutes;
            }
        }

        return $values;
    }
}
