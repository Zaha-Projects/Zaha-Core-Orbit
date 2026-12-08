<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Modules\Movement\Http\Requests\Settings\DriverSelfServiceRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Support\MovementSettings;

/**
 * Movement settings (Phase 9B; D13, Revisions 16–17): the driver self-service switch, stored in the application's
 * settings table, off by default. movement.settings.manage only; every change is audited by MovementSettings, and the
 * page shows the recent changes.
 */
class MovementSettingsController extends Controller
{
    public function edit()
    {
        $this->authorize('manageDriverSelfService', Trip::class);
        $row = Setting::query()->where('key', MovementSettings::DRIVER_SELF_SERVICE)->first();

        return view('pages.movement.settings.edit', [
            'driverSelfService' => MovementSettings::driverSelfService(),
            'history' => $row ? AuditLog::query()->where('module', 'movement')->where('action', 'settings.driver_self_service_changed')
                ->where('entity_type', Setting::class)->where('entity_id', $row->id)->with('user')->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function update(DriverSelfServiceRequest $request)
    {
        MovementSettings::setDriverSelfService($request->boolean('driver_self_service'), $request->user());

        return redirect()->route('movement.settings.edit')->with('success', __('movement.settings.flash.saved'));
    }
}
