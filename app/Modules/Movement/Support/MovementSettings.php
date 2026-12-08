<?php

namespace App\Modules\Movement\Support;

use App\Models\Setting;
use App\Models\User;
use App\Modules\Movement\Models\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Movement runtime settings, stored in the application's existing `settings` table (App\Models\Setting), so a manager
 * can change them without a deploy (plan Revision 16 item 1).
 *
 * Driver self-service (D13): one switch for the whole driver workspace (viewing own trips, acknowledging, recording
 * departures, arrivals and no-shows). Off by default: a missing row means off. Changing it needs
 * movement.settings.manage (TripPolicy::manageDriverSelfService, Revision 17) and is audited.
 */
final class MovementSettings
{
    public const DRIVER_SELF_SERVICE = 'movement_driver_self_service';

    private function __construct()
    {
    }

    public static function driverSelfService(): bool
    {
        return Setting::valueOf(self::DRIVER_SELF_SERVICE, '0') === '1';
    }

    /**
     * Switch driver self-service on or off. Authorizes the actor itself (there is no other caller check to rely on),
     * locks the setting row so two managers cannot interleave, and audits a real change only.
     *
     * @return bool whether the value changed
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public static function setDriverSelfService(bool $enabled, User $actor): bool
    {
        Gate::forUser($actor)->authorize('manageDriverSelfService', Trip::class);

        return DB::transaction(function () use ($enabled, $actor) {
            $row = Setting::query()->where('key', self::DRIVER_SELF_SERVICE)->lockForUpdate()->first();
            $old = $row?->value === '1';
            if ($old === $enabled) {
                return false;
            }

            $row ??= new Setting(['key' => self::DRIVER_SELF_SERVICE]);
            $row->value = $enabled ? '1' : '0';
            $row->save();
            MovementAudit::record('settings.driver_self_service_changed', $row, ['driver_self_service' => $old], ['driver_self_service' => $enabled], $actor->id);

            return true;
        });
    }
}
