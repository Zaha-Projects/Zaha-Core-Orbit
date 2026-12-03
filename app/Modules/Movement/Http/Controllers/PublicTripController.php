<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Support\MovementTime;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Public trip pages (plan §16 screen 10, §10.2; Phase 6, Revisions 10–11):
 * - index: the minimal published-trips list (upcoming, published, joining open, free seats; Revision 10 item 7),
 *   replaced by Phase 7's schedule;
 * - show: trip details with the per-section seat matrix;
 * - suggestions: JSON for the request form's suggested published trips (§8.2, Revision 10 item 11).
 * Public data only (D7): stops, times, vehicle type and seats; never the driver, bookers, fleet number or plate.
 */
class PublicTripController extends Controller
{
    public function __construct(private BookingService $bookings)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Booking::class);

        $trips = $this->joinableTrips()
            ->with(['stops', 'vehicle.vehicleType', 'countingBookings'])
            ->orderBy('planned_departure_at')
            ->paginate(25);
        $trips->getCollection()->each(fn (Trip $trip) => $trip->setAttribute('free_seats', $this->bookings->bestFreeSeats($trip)));

        return view('pages.movement.published.index', ['trips' => $trips, 'joiningEnabled' => (bool) config('movement.booking.joining_enabled')]);
    }

    public function show(Request $request, Trip $trip)
    {
        $user = $request->user();
        abort_unless($user->can('viewPublic', $trip), 404); // Revision 11 item 2: not visible → not found

        $trip->load(['stops', 'vehicle.vehicleType']);
        $mine = Booking::query()->where('movement_trip_id', $trip->id)->where('booked_by_user_id', $user->id)
            ->with(['pickupStop', 'dropoffStop'])->orderByDesc('id')->get();

        return view('pages.movement.published.show', [
            'trip' => $trip,
            'stops' => $trip->stops,
            'loads' => $this->bookings->loads($trip),
            'matrix' => $this->bookings->matrix($trip),
            'freeSeats' => $this->bookings->bestFreeSeats($trip),
            'myBookings' => $mine,
            'joinRefusal' => $this->bookings->joinRefusal($trip, $user),
        ]);
    }

    /**
     * Suggested published trips for one request leg (Revision 10 item 11): saved locations only; a joinable trip with a
     * pickup stop at the origin before a drop-off stop at the destination; the drop-off on the leg's local date; enough
     * free seats on that span. Free-text places get none.
     */
    public function suggestions(Request $request)
    {
        $this->authorize('viewAny', Booking::class);
        $data = $request->validate([
            'origin_location_id' => ['nullable', 'integer'],
            'destination_location_id' => ['nullable', 'integer'],
            'required_arrival_at' => ['required', 'date_format:Y-m-d H:i'],
            'passenger_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $origin = (int) ($data['origin_location_id'] ?? 0);
        $destination = (int) ($data['destination_location_id'] ?? 0);
        if (! $origin || ! $destination || $origin === $destination || Location::query()->whereKey([$origin, $destination])->count() !== 2) {
            return response()->json(['trips' => []]);
        }

        $date = MovementTime::toUtc($data['required_arrival_at'])->setTimezone(MovementTime::timezone())->format('Y-m-d');
        $dayStart = MovementTime::toUtc($date.' 00:00');
        $pax = (int) ($data['passenger_count'] ?? 1);

        $trips = $this->joinableTrips()
            ->whereBetween('planned_departure_at', [$dayStart->subDay(), $dayStart->addDay()])
            ->whereHas('stops', fn ($q) => $q->where('location_id', $origin))
            ->whereHas('stops', fn ($q) => $q->where('location_id', $destination))
            ->with(['stops', 'vehicle.vehicleType', 'countingBookings'])
            ->orderBy('planned_departure_at')
            ->limit(50)
            ->get();

        $suggestions = $trips->map(function (Trip $trip) use ($origin, $destination, $date, $pax) {
            $span = $this->spanFor($trip->stops, $origin, $destination, $date);
            if (! $span) {
                return null;
            }
            [$pickup, $dropoff] = $span;
            $free = $this->bookings->matrix($trip)[$pickup->sequence][$dropoff->sequence] ?? 0;

            return $free < $pax ? null : [
                'reference' => $trip->reference_no,
                'pickup' => $pickup->name,
                'pickup_at' => $this->local($pickup->planned_departure_at),
                'dropoff' => $dropoff->name,
                'dropoff_at' => $this->local($dropoff->planned_arrival_at),
                'vehicle_type' => $trip->vehicle?->vehicleType?->display_name,
                'free_seats' => $free,
                'url' => route('movement.published.show', $trip),
            ];
        })->filter()->values();

        return response()->json(['trips' => $suggestions]);
    }

    // ------------------------------------------------------------------ internals

    /** Published, joinable and still ahead: the trips a user can join now (§10.2, Revision 10 items 5–6). */
    private function joinableTrips()
    {
        return Trip::query()
            ->where('status', Trip::STATUS_PUBLISHED)
            ->where('allows_join', true)
            ->where('booking_closes_at', '>', now())
            ->where('planned_departure_at', '>', now())
            ->when(! config('movement.booking.joining_enabled'), fn ($q) => $q->whereRaw('1 = 0'));
    }

    /** @return array{0: TripStop, 1: TripStop}|null the first pickup at $origin with a later drop-off at $destination on $date */
    private function spanFor(Collection $stops, int $origin, int $destination, string $date): ?array
    {
        foreach ($stops as $pickup) {
            if ((int) $pickup->location_id !== $origin || ! $pickup->allows_pickup) {
                continue;
            }
            foreach ($stops as $dropoff) {
                if ($dropoff->sequence > $pickup->sequence && (int) $dropoff->location_id === $destination && $dropoff->allows_drop_off
                    && $dropoff->planned_arrival_at && MovementTime::toLocal($dropoff->planned_arrival_at)->format('Y-m-d') === $date) {
                    return [$pickup, $dropoff];
                }
            }
        }

        return null;
    }

    private function local($value): ?string
    {
        return $value ? MovementTime::toLocal($value)->format('Y-m-d H:i') : null;
    }
}
