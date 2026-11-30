<?php

namespace App\Modules\Movement\Http\Requests\Trips;

/** Release a request booking, or reduce it by some passengers (§11.6, Revision 6 item 4). Empty = release all. */
class DeallocateBookingRequest extends TripFormRequest
{
    public function rules(): array
    {
        return [
            'passengers' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function passengers(): ?int
    {
        return isset($this->validated()['passengers']) ? (int) $this->validated()['passengers'] : null;
    }

    public function reason(): ?string
    {
        $reason = trim((string) ($this->validated()['reason'] ?? ''));

        return $reason === '' ? null : $reason;
    }
}
