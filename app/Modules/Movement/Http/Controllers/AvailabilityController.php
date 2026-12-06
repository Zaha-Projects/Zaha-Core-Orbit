<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Services\MovementAvailabilityService;
use App\Modules\Movement\Support\MovementTime;
use App\Modules\Movement\Support\MovementWindow;
use Illuminate\Http\Request;

/**
 * Availability (plan §5.2, §8.2, §13.4, §16 screens 4–5; Phases 4 and 7). Every figure comes from
 * MovementAvailabilityService; the controller only parses the window and picks what the viewer may see.
 * - summary (JSON): aggregates only (D7). Phase 4's indicative window from `required_arrival_at`, or (Phase 7,
 *   Revision 12 item 11) an explicit local `from`/`until` window.
 * - vehicles (screen 4): counts per type and size class for everyone; the per-vehicle list only with
 *   movement.vehicles.manage (Revision 12 item 7).
 * - drivers (screen 5): counts for everyone; names and the timeline only with movement.drivers.view_details
 *   (or drivers.manage, as DriverPolicy::viewAny).
 */
class AvailabilityController extends Controller
{
    public function __construct(private MovementAvailabilityService $availability)
    {
    }

    public function summary(Request $request)
    {
        $this->authorize('viewOverview', Vehicle::class);

        $data = $request->validate([
            'required_arrival_at' => ['required_without:from', 'nullable', 'date_format:Y-m-d H:i'],
            'from' => ['nullable', 'date_format:Y-m-d H:i'],
            'until' => ['required_with:from', 'nullable', 'date_format:Y-m-d H:i'],
            'passenger_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        if (isset($data['from'])) {
            [$from, $until] = MovementWindow::fromRequest($request);
            $indicative = false;
        } else {
            // Revision 5: window [required_arrival − indicative_window_hours, required_arrival).
            $until = MovementTime::toUtc($data['required_arrival_at']);
            $from = $until->subHours((int) config('movement.requests.indicative_window_hours', 3));
            $indicative = true;
        }

        return response()->json(['indicative' => $indicative] + $this->availability->summary($from, $until, isset($data['passenger_count']) ? (int) $data['passenger_count'] : null));
    }

    /** Screen 4: vehicle availability in a window, optionally by type and minimum capacity. */
    public function vehicles(Request $request)
    {
        $this->authorize('viewOverview', Vehicle::class);
        [$from, $until] = MovementWindow::fromRequest($request);
        $filters = $request->validate([
            'vehicle_type_id' => ['nullable', 'integer'],
            'min_capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $typeId = isset($filters['vehicle_type_id']) ? (int) $filters['vehicle_type_id'] : null;
        $minCapacity = isset($filters['min_capacity']) ? (int) $filters['min_capacity'] : null;

        $types = collect($this->availability->summary($from, $until, $minCapacity)['types'])
            ->when($typeId, fn ($rows) => $rows->where('type_id', $typeId))
            ->values();

        return view('pages.movement.availability.vehicles', [
            'window' => MovementWindow::local($from, $until),
            'filters' => $filters,
            'typeOptions' => VehicleType::query()->orderBy('sort_order')->orderBy('id')->get(),
            'types' => $types,
            'details' => $request->user()->can('viewAny', Vehicle::class) ? $this->availability->vehicleDetails($from, $until, $typeId, $minCapacity) : null,
        ]);
    }

    /** Screen 5: driver availability in a window. */
    public function drivers(Request $request)
    {
        $this->authorize('viewOverview', Vehicle::class);
        [$from, $until] = MovementWindow::fromRequest($request);
        $summary = $this->availability->summary($from, $until)['drivers'];

        return view('pages.movement.availability.drivers', [
            'window' => MovementWindow::local($from, $until),
            'from' => $from,
            'until' => $until,
            'counts' => $summary + ['assigned' => $this->availability->assignedDriverCount($from, $until)],
            'details' => $request->user()->can('viewAny', Driver::class) ? $this->availability->driverDetails($from, $until) : null,
        ]);
    }
}
