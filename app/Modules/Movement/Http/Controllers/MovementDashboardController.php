<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Services\MovementAvailabilityService;
use App\Modules\Movement\Support\MovementTime;
use App\Modules\Movement\Support\MovementWindow;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Overview (plan §16 screen 1; Phase 7, Revision 12). Every active user picks a window (default now → +24 h) and sees
 * aggregates only (D7): per vehicle type total / free / unavailable and the capacity distribution, and the driver
 * counts total / free / assigned. It absorbs the Revision 4 fleet overview (item 5) and is movement.home's target.
 *
 * Manager panels, each behind its own permission (Revision 12 item 7):
 * - today's trips and upcoming conflicts: movement.trips.plan;
 * - pending requests: movement.requests.review;
 * - licences expired or expiring within 30 days: movement.drivers.manage or movement.drivers.view_details.
 * All availability figures come from MovementAvailabilityService.
 */
class MovementDashboardController extends Controller
{
    /** Conflicts panel: scheduled or published trips departing in the next days. */
    private const CONFLICT_HORIZON_DAYS = 7;

    public function __construct(private MovementAvailabilityService $availability)
    {
    }

    public function overview(Request $request)
    {
        $this->authorize('viewOverview', Vehicle::class);
        $user = $request->user();
        [$from, $until] = MovementWindow::fromRequest($request);

        $summary = $this->availability->summary($from, $until);
        $capacities = $this->availability->capacityDistribution();
        $types = collect($summary['types'])->map(fn (array $row) => $row + ['capacities' => $capacities[$row['type_id']] ?? []]);
        $planner = $user->can('create', Trip::class);

        return view('pages.movement.overview.index', [
            'window' => MovementWindow::local($from, $until),
            'types' => $types,
            'drivers' => $summary['drivers'] + [
                'total' => Driver::query()->count(),
                'assigned' => $this->availability->assignedDriverCount($from, $until),
            ],
            'todayTrips' => $planner ? $this->todayTrips() : null,
            'conflicts' => $planner ? $this->upcomingConflicts() : null,
            'pendingRequests' => $user->can('review', MovementRequest::class) ? $this->pendingRequests() : null,
            'licences' => $user->can('viewAny', Driver::class) ? $this->licenceFlags() : null,
        ]);
    }

    // ------------------------------------------------------------------ manager panels

    /** Trips overlapping the local day, any status except merged (planners see every status, Revision 12 item 3). */
    private function todayTrips(): Collection
    {
        [$start, $end] = MovementTime::localDayBoundsUtc(now());

        return Trip::query()
            ->where('status', '!=', Trip::STATUS_MERGED)
            ->whereNotNull('planned_departure_at')
            ->where('planned_departure_at', '<', $end)
            ->where('planned_arrival_at', '>', $start)
            ->with(['stops', 'vehicle.vehicleType', 'driver'])
            ->orderBy('planned_departure_at')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, array{trip: Trip, conflicts: list<array>}> running trips past their planned arrival
     *   (Revision 16 item 6: they keep their planned window), then scheduled/published trips with a conflict (§13.6)
     */
    private function upcomingConflicts(): Collection
    {
        $late = Trip::query()->where('status', Trip::STATUS_IN_PROGRESS)->where('planned_arrival_at', '<', now())
            ->orderBy('planned_arrival_at')->limit(50)->get()
            ->map(fn (Trip $trip) => ['trip' => $trip, 'conflicts' => [[
                'type' => 'running_late',
                'message' => __('movement.overview.running_late', ['arrival' => MovementTime::toLocal($trip->planned_arrival_at)->format('Y-m-d H:i')]),
            ]]]);

        return $late->concat($this->validatedConflicts())->values();
    }

    private function validatedConflicts(): Collection
    {
        return Trip::query()
            ->whereIn('status', Trip::VALIDATED_STATUSES)
            ->where('planned_departure_at', '>=', now())
            ->where('planned_departure_at', '<', now()->addDays(self::CONFLICT_HORIZON_DAYS))
            ->orderBy('planned_departure_at')
            ->limit(50)
            ->get()
            ->map(fn (Trip $trip) => ['trip' => $trip, 'conflicts' => $this->availability->conflictsFor($trip)])
            ->filter(fn (array $row) => $row['conflicts'] !== [])
            ->values();
    }

    /** @return array{count: int, items: Collection} submitted and under-review requests, nearest deadline first */
    private function pendingRequests(): array
    {
        $query = MovementRequest::query()->whereIn('status', [MovementRequest::STATUS_SUBMITTED, MovementRequest::STATUS_UNDER_REVIEW]);
        $deadline = MovementRequestLeg::query()->selectRaw('MIN(required_arrival_at)')->whereColumn('movement_request_legs.movement_request_id', 'movement_requests.id');

        return [
            'count' => (clone $query)->count(),
            'items' => $query->with(['requester', 'legs'])->orderBy($deadline)->orderBy('id')->limit(10)->get(),
        ];
    }

    /** Active drivers whose licence is expired or expires within 30 days (D8). */
    private function licenceFlags(): Collection
    {
        return Driver::query()->where('employment_status', Driver::STATUS_ACTIVE)->whereNotNull('licence_expires_on')
            ->orderBy('licence_expires_on')->get()
            ->filter(fn (Driver $driver) => in_array($driver->licenceState(), ['expired', 'expiring'], true))
            ->values();
    }
}
