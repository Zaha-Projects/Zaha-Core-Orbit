<?php

namespace App\Modules\Movement\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A local time window [from, until) for the availability screens (plan §9.5, §16 screens 1, 4, 5; Revision 12).
 * Input is local `Y-m-d H:i` (Asia/Amman); the result is UTC. Defaults to now → +24 h (Revision 12 item 10).
 * At most 31 days, so the queries stay bounded (Phase 7 risk).
 */
final class MovementWindow
{
    public const MAX_DAYS = 31;

    private function __construct()
    {
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC [from, until) */
    public static function fromRequest(Request $request, int $defaultHours = 24): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d H:i'],
            'until' => ['nullable', 'date_format:Y-m-d H:i'],
        ]);

        $from = isset($data['from']) ? MovementTime::toUtc($data['from']) : CarbonImmutable::now('UTC')->startOfMinute();
        $until = isset($data['until']) ? MovementTime::toUtc($data['until']) : $from->addHours($defaultHours);

        if (! $until->gt($from)) {
            throw ValidationException::withMessages(['until' => __('movement.availability.errors.window_order')]);
        }
        if ($from->addDays(self::MAX_DAYS)->lt($until)) {
            throw ValidationException::withMessages(['until' => __('movement.availability.errors.window_length', ['days' => self::MAX_DAYS])]);
        }

        return [$from, $until];
    }

    /** The window as local `Y-m-d H:i` strings, for the form fields. */
    public static function local(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return [MovementTime::toLocal($from)->format('Y-m-d H:i'), MovementTime::toLocal($until)->format('Y-m-d H:i')];
    }
}
