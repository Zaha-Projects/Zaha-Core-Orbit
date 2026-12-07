<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/**
 * Confirm a merge into the route's trip (screen 13, §12.3; Phase 8B). Needs trips.merge. The version comes from the
 * preview the manager saw; TripMergeService refuses when a trip changed since (re-preview). Section minutes are the
 * running minutes of the new sections the preview listed (Revision 14 item 10).
 */
class MergeTripRequest extends TripFormRequest
{
    protected string $ability = 'merge';

    public function rules(): array
    {
        return [
            'sources' => ['required', 'array', 'min:1', 'max:10'],
            'sources.*' => ['integer', 'distinct'],
            'minutes' => ['nullable', 'array'],
            'minutes.*' => ['nullable', 'integer', 'min:1', 'max:600'],
            'version' => ['required', 'string', 'size:64'],
            'reason' => ['required', 'string', 'max:2000'],
            'acknowledge_pairing' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<int> */
    public function sources(): array
    {
        return array_map('intval', $this->validated()['sources']);
    }

    /** @return array<string, int> */
    public function minutes(): array
    {
        return array_map('intval', array_filter($this->validated()['minutes'] ?? [], fn ($v) => $v !== null && $v !== ''));
    }
}
