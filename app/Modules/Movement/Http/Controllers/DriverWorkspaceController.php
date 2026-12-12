<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Driver\DriverRecordRequest;
use App\Modules\Movement\Http\Requests\Driver\DriverTripRequest;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Policies\TripPolicy;
use App\Modules\Movement\Services\TripExecutionService;
use App\Support\GoogleMaps;
use Illuminate\Http\Request;

/**
 * Driver workspace (plan §16 screen 14; Phase 9B; D13 and D9, Revisions 16–17). Only while driver self-service is on,
 * for an active user with movement.driver.workspace linked to an active driver record (TripPolicy::workspaceDriver /
 * drives, called directly so Gate::before never opens it while the setting is off). Otherwise every route refuses (403).
 * - index: the driver's own upcoming and running trips;
 * - show: one own trip: stops with planned and recorded times, "Open in Google Maps", and per stop each booking's
 *   booker name and passenger count (no passenger names, no contact notes);
 * - acknowledge, record (the current time only) and no-show: TripExecutionService, re-checked under the trip lock.
 */
class DriverWorkspaceController extends Controller
{
    public function __construct(private TripExecutionService $execution, private TripPolicy $policy)
    {
    }

    public function index(Request $request)
    {
        $driver = $this->policy->workspaceDriver($request->user());
        abort_unless($driver !== null, 403);

        $trips = Trip::query()
            ->where('driver_id', $driver->id)
            ->whereIn('status', [...Trip::STARTABLE_STATUSES, Trip::STATUS_IN_PROGRESS])
            ->with(['stops', 'vehicle.vehicleType'])
            ->orderBy('planned_departure_at')
            ->limit(50)
            ->get();

        return view('pages.movement.driver.index', ['driver' => $driver, 'trips' => $trips]);
    }

    public function show(Request $request, Trip $trip)
    {
        abort_unless($this->policy->drives($request->user(), $trip), 403);
        $trip->load(['stops', 'vehicle.vehicleType']);
        $place = fn (TripStop $s) => $s->latitude !== null && $s->longitude !== null
            ? (float) $s->latitude.','.(float) $s->longitude
            : GoogleMaps::locationQuery($s->maps_url, $s->name, $s->address);

        return view('pages.movement.driver.show', [
            'trip' => $trip,
            'sheet' => $this->execution->stopSheet($trip, $request->user()),
            'routeUrl' => GoogleMaps::directionsUrl($trip->stops->map($place)->all()),
            'stopUrls' => $trip->stops->mapWithKeys(fn (TripStop $s) => [$s->id => GoogleMaps::navigationUrl(null, $place($s))])->all(),
        ]);
    }

    public function acknowledge(DriverTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->execution->acknowledge($trip, $request->user()), 'movement.execution.flash.acknowledged');
    }

    public function record(DriverRecordRequest $request, Trip $trip)
    {
        $data = $request->validated();
        $stop = TripStop::query()->where('movement_trip_id', $trip->id)->findOrFail((int) $data['stop_id']);

        return $this->run($trip, fn () => $data['event'] === TripExecutionService::DEPARTURE
            ? $this->execution->recordDeparture($trip, $stop, $request->user())
            : $this->execution->recordArrival($trip, $stop, $request->user()), 'movement.execution.flash.recorded');
    }

    public function noShow(DriverTripRequest $request, Trip $trip, Booking $booking)
    {
        abort_unless((int) $booking->movement_trip_id === (int) $trip->id, 404);

        return $this->run($trip, fn () => $this->execution->recordNoShow($booking, $request->user()), 'movement.execution.flash.no_show');
    }

    private function run(Trip $trip, callable $operation, string $flash)
    {
        try {
            $operation();
        } catch (IllegalMovementTransition $e) {
            return redirect()->route('movement.driver.trips.show', $trip)->withErrors(['execution' => $e->getMessage()]);
        }

        return redirect()->route('movement.driver.trips.show', $trip)->with('success', __($flash));
    }
}
