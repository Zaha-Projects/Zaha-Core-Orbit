<?php

namespace App\Modules\Movement\Http\Controllers\Trips;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Trips\AddTripStopRequest;
use App\Modules\Movement\Http\Requests\Trips\AllocateRequestLegRequest;
use App\Modules\Movement\Http\Requests\Trips\AssignTripRequest;
use App\Modules\Movement\Http\Requests\Trips\DeallocateBookingRequest;
use App\Modules\Movement\Http\Requests\Trips\PairTripRequest;
use App\Modules\Movement\Http\Requests\Trips\ReallocateBookingRequest;
use App\Modules\Movement\Http\Requests\Trips\RemoveTripStopRequest;
use App\Modules\Movement\Http\Requests\Trips\ReorderTripStopsRequest;
use App\Modules\Movement\Http\Requests\Trips\StoreTripRequest;
use App\Modules\Movement\Http\Requests\Trips\TripBookingCloseRequest;
use App\Modules\Movement\Http\Requests\Trips\TripJoiningRequest;
use App\Modules\Movement\Http\Requests\Trips\TripSeatCapacityRequest;
use App\Modules\Movement\Http\Requests\Trips\TripTimetableRequest;
use App\Modules\Movement\Http\Requests\Trips\UnpairTripRequest;
use App\Modules\Movement\Http\Requests\Trips\UpdateTripStopRequest;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Services\MovementAvailabilityService;
use App\Modules\Movement\Services\SeatCapacityService;
use App\Modules\Movement\Services\TripExecutionService;
use App\Models\User;
use App\Modules\Movement\Services\TripSchedulingService;
use App\Support\GoogleMaps;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Route planner (plan §16 screen 8, §9.1): the trip list, draft trips, stops, manual times, anchor, seats, vehicle and
 * driver assignment, pairing and request-leg allocation (deallocate, re-allocate). Every write needs trips.plan through
 * TripPolicy (Revision 6) and is one TripSchedulingService call. Keyless Maps only (D10, Revision 6).
 */
class TripPlanningController extends Controller
{
    /** Statuses offered by the trip list's filter (Revisions 6 and 10; in progress and completed: Phase 9B). */
    public const LISTED_STATUSES = [Trip::STATUS_DRAFT, Trip::STATUS_SCHEDULED, Trip::STATUS_PUBLISHED, Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED];

    public function __construct(
        private TripSchedulingService $trips,
        private MovementAvailabilityService $availability,
        private SeatCapacityService $seats,
        private TripExecutionService $execution,
    ) {
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Trip::class);
        $status = $request->validate(['status' => ['nullable', Rule::in(self::LISTED_STATUSES)]])['status'] ?? null;

        $trips = Trip::query()
            ->with(['vehicle', 'driver', 'stops'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('pages.movement.trips.index', ['trips' => $trips, 'status' => $status]);
    }

    public function store(StoreTripRequest $request)
    {
        try {
            $trip = $this->trips->createDraft($request->user(), $request->leg());
        } catch (IllegalMovementTransition $e) {
            return back()->withErrors(['trip' => $e->getMessage()]);
        }

        return redirect()->route('movement.trips.show', $trip)->with('success', __('movement.trips.flash.created'));
    }

    public function show(Request $request, Trip $trip)
    {
        $this->authorize('view', $trip);

        return view('pages.movement.trips.show', $this->plannerData($trip) + $this->executionData($request, $trip));
    }

    /**
     * The execution panel (Phase 9B): the manager's per-stop sheet (movement.trips.execute) and, for on-behalf bookings
     * (movement.bookings.manage), active users matching ?booker_search (the driver-linking pattern, §13.3).
     */
    private function executionData(Request $request, Trip $trip): array
    {
        $user = $request->user();
        $search = trim((string) $request->query('booker_search', ''));
        $candidates = collect();
        if ($search !== '' && mb_strlen($search) <= 100 && $user->can('createForOthers', [Booking::class, $trip])) {
            $needle = '%'.addcslashes($search, '\\%_').'%';
            $candidates = User::query()->where('status', 'active')
                ->where(fn ($q) => $q->where('name', 'like', $needle)->orWhere('email', 'like', $needle))
                ->orderBy('name')->limit(20)->get(['id', 'name', 'email']);
        }

        return [
            'execution' => $user->can('manageExecution', Trip::class) ? $this->execution->stopSheet($trip, $user) : null,
            'bookerSearch' => $search,
            'bookerCandidates' => $candidates,
        ];
    }

    public function storeStop(AddTripStopRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->addStop($trip, $request->user(), $request->stopData(), $request->position()));
    }

    public function updateStop(UpdateTripStopRequest $request, Trip $trip, TripStop $stop)
    {
        $this->ensureStopOf($trip, $stop);

        return $this->run($trip, fn () => $this->trips->updateStop($trip, $stop, $request->user(), $request->stopData()));
    }

    public function destroyStop(RemoveTripStopRequest $request, Trip $trip, TripStop $stop)
    {
        $this->ensureStopOf($trip, $stop);

        return $this->run($trip, fn () => $this->trips->removeStop($trip, $stop, $request->user()));
    }

    public function reorderStops(ReorderTripStopsRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->reorderStops($trip, $request->user(), $request->order()));
    }

    public function timetable(TripTimetableRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->setTimetable($trip, $request->user(), $request->running(), $request->dwell(), $request->anchor()));
    }

    public function seats(TripSeatCapacityRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->setSeatCapacity($trip, $request->user(), (int) $request->validated()['seat_capacity']));
    }

    public function assign(AssignTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->assign($trip, $request->user(), $request->vehicleId(), $request->driverId(), $request->seatCapacity()));
    }

    /** The booking close time: manual, or back to automatic (D4, Revision 10 item 4). */
    public function bookingClose(TripBookingCloseRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->setBookingClose($trip, $request->user(), $request->closesAt()));
    }

    /** The per-trip joining switch (Revision 10 item 5). */
    public function joining(TripJoiningRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->setAllowsJoin($trip, $request->user(), $request->boolean('allows_join')));
    }

    public function pair(PairTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->pair($trip, $request->other(), $request->user(), $request->boolean('vehicle_waits_between'), $request->driverWaits()));
    }

    public function unpair(UnpairTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->unpair($trip, $request->user()));
    }

    public function allocate(AllocateRequestLegRequest $request, Trip $trip)
    {
        $data = $request->validated();

        return $this->run($trip, fn () => $this->trips->allocateRequestLeg(
            $request->leg(), $trip, $this->stopById($data['pickup_stop_id']), $this->stopById($data['dropoff_stop_id']), (int) $data['passenger_count'], $request->user()
        ));
    }

    public function deallocate(DeallocateBookingRequest $request, Trip $trip, Booking $booking)
    {
        $this->ensureBookingOf($trip, $booking);

        return $this->run($trip, fn () => $this->trips->deallocate($booking, $request->user(), $request->passengers(), $request->reason()));
    }

    public function reallocate(ReallocateBookingRequest $request, Trip $trip, Booking $booking)
    {
        $this->ensureBookingOf($trip, $booking);
        $data = $request->validated();

        return $this->run($trip, fn () => $this->trips->reallocate(
            $booking, $request->target(), $this->stopById($data['pickup_stop_id']), $this->stopById($data['dropoff_stop_id']), (int) $data['passenger_count'], $request->user()
        ));
    }

    // ------------------------------------------------------------------ internals

    private function run(Trip $trip, callable $operation)
    {
        try {
            $operation();
        } catch (IllegalMovementTransition $e) {
            return redirect()->route('movement.trips.show', $trip)->withErrors(['trip' => $e->getMessage()])->withInput();
        }

        return redirect()->route('movement.trips.show', $trip)->with('success', __('movement.flash.saved'));
    }

    private function ensureStopOf(Trip $trip, TripStop $stop): void
    {
        abort_unless((int) $stop->movement_trip_id === (int) $trip->id, 404);
    }

    private function ensureBookingOf(Trip $trip, Booking $booking): void
    {
        abort_unless((int) $booking->movement_trip_id === (int) $trip->id, 404);
    }

    /** The service checks that the stop belongs to the trip; an unknown id becomes a span error, not a 404. */
    private function stopById(int $id): TripStop
    {
        return TripStop::query()->find($id) ?? (new TripStop())->forceFill(['id' => 0, 'sequence' => 0]);
    }

    private function plannerData(Trip $trip): array
    {
        $trip->load(['stops', 'vehicle.vehicleType', 'driver', 'pairedTrip', 'creator', 'canceller']);
        $stops = $trip->stops;
        $sequence = $stops->pluck('sequence', 'id');
        $active = $trip->bookings()->whereIn('status', Booking::ACTIVE_STATUSES)->with(['requestLeg.request', 'pickupStop', 'dropoffStop', 'bookedBy'])->orderBy('id')->get();
        $counting = $active->filter(fn (Booking $b) => in_array($b->status, Booking::COUNTING_STATUSES, true));
        $loads = $this->seats->loads($stops->count(), $counting->map(fn (Booking $b) => [
            'pickup' => $sequence[$b->pickup_stop_id], 'dropoff' => $sequence[$b->dropoff_stop_id], 'pax' => $b->passenger_count,
        ]));

        $places = $stops->map(fn (TripStop $s) => $s->latitude !== null && $s->longitude !== null
            ? (float) $s->latitude.','.(float) $s->longitude
            : GoogleMaps::locationQuery($s->maps_url, $s->name, $s->address))->all();

        $otherTrips = Trip::query()->whereIn('status', Trip::EDITABLE_STATUSES)->whereKeyNot($trip->id)
            ->with('stops')->orderByDesc('id')->limit(50)->get();

        return [
            'trip' => $trip,
            'stops' => $stops,
            'conflicts' => $this->availability->conflictsFor($trip),
            'loads' => $loads,
            'bookings' => $active,
            'latestDeparture' => $this->trips->latestDeparture($trip),
            'locations' => Location::query()->where('is_active', true)->get()->sortBy('display_name')->values(),
            'vehicles' => $this->offeredVehicles($trip),
            'drivers' => $this->offeredDrivers($trip),
            'legs' => $this->allocatableLegs(),
            'otherTrips' => $otherTrips,
            'mapsUrl' => GoogleMaps::directionsUrl($places),
            'embedUrl' => GoogleMaps::directionsEmbedUrl($places),
            'automaticClose' => $this->trips->automaticBookingClose($trip),
            // Phase 8B: merge history (merges into this trip, and the merge that retired it, if any).
            'mergesIn' => TripMerge::query()->where('target_trip_id', $trip->id)->with(['source', 'merger'])->orderByDesc('id')->get(),
            'mergedInto' => TripMerge::query()->where('source_trip_id', $trip->id)->whereNull('reverted_at')->with('target')->latest('id')->first(),
        ];
    }

    /** §9.1 step 5: only vehicles free in the trip's window (pair span included); without a timetable, every assignable vehicle. */
    private function offeredVehicles(Trip $trip): Collection
    {
        if ($trip->hasWindow()) {
            [$from, $until] = $this->availability->resourceWindow($trip, $trip->pairedTrip, 'vehicle');
            $vehicles = $this->availability->freeVehicles($from, $until, null, array_values(array_filter([$trip->id, $trip->paired_trip_id])));
        } else {
            $vehicles = Vehicle::query()->where('operational_status', Vehicle::STATUS_OPERATIONAL)->whereNotNull('vehicle_type_id')->whereNotNull('passenger_capacity')->orderBy('fleet_number')->get();
        }

        return $this->withCurrent($vehicles, $trip->vehicle);
    }

    private function offeredDrivers(Trip $trip): Collection
    {
        if ($trip->hasWindow()) {
            [$from, $until] = $this->availability->resourceWindow($trip, $trip->pairedTrip, 'driver');
            $drivers = $this->availability->freeDrivers($from, $until, array_values(array_filter([$trip->id, $trip->paired_trip_id])));
        } else {
            $drivers = Driver::query()->where('employment_status', Driver::STATUS_ACTIVE)->orderBy('name')->get();
        }

        return $this->withCurrent($drivers, $trip->driver);
    }

    private function withCurrent(Collection $items, $current): Collection
    {
        return $current && ! $items->contains('id', $current->id) ? $items->prepend($current)->values() : $items;
    }

    /** Legs of approved requests that still have passengers to allocate (§11.6 aggregate), nearest deadline first. */
    private function allocatableLegs(): Collection
    {
        $legs = MovementRequestLeg::query()
            ->whereHas('request', fn ($q) => $q->where('status', MovementRequest::STATUS_APPROVED))
            ->where('required_arrival_at', '>=', now()->subDay())
            ->with('request')
            ->orderBy('required_arrival_at')
            ->limit(100)
            ->get();

        $allocated = Booking::query()
            ->whereIn('request_leg_id', $legs->pluck('id'))
            ->where('status', Booking::STATUS_CONFIRMED)
            ->whereHas('trip', fn ($q) => $q->whereIn('status', Trip::ALLOCATED_STATUSES))
            ->selectRaw('request_leg_id, SUM(passenger_count) AS pax')
            ->groupBy('request_leg_id')
            ->pluck('pax', 'request_leg_id');

        return $legs->map(function (MovementRequestLeg $leg) use ($allocated) {
            $leg->setAttribute('remaining_passengers', $leg->passenger_count - (int) ($allocated[$leg->id] ?? 0));

            return $leg;
        })->filter(fn (MovementRequestLeg $leg) => $leg->remaining_passengers > 0)->values();
    }
}
