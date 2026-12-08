<?php

namespace App\Modules\Movement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The schedule (plan §16 screen 9; Phase 7, Revisions 11–12): list, day, week and month views, server-rendered with no
 * calendar library (D16). It replaces Phase 6's minimal published-trips list.
 *
 * Visibility (Revision 12 item 3): published trips for every active user, plus the draft or scheduled trips the
 * viewer has a booking on; planners may pick any status with the status filter.
 * Filters: dates, saved locations from / to / via (Revision 10 item 11 rule), "stop name contains", vehicle type,
 * minimum free seats and a local time-of-day range. Boundaries are local days (§9.5); a trip is in a day when it
 * overlaps it, so a midnight-crossing trip appears on both days (Revision 12 item 8). Weeks start on Sunday.
 * Public data only (D7): route, stops, vehicle type, seats and counts — never the vehicle, driver or bookers.
 */
class ScheduleController extends Controller
{
    public const VIEWS = ['list', 'day', 'week', 'month'];

    /** Bounds the query (Phase 7 risk): the list range and the number of trips loaded. */
    public const MAX_LIST_DAYS = 62;
    public const MAX_TRIPS = 500;

    public function __construct(private BookingService $bookings)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Booking::class);
        $user = $request->user();
        $planner = $user->can('viewAny', Trip::class);

        $filters = $request->validate([
            'view' => ['nullable', Rule::in(self::VIEWS)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
            'from_location_id' => ['nullable', 'integer'],
            'to_location_id' => ['nullable', 'integer'],
            'via_location_id' => ['nullable', 'integer'],
            'stop_name' => ['nullable', 'string', 'max:100'],
            'vehicle_type_id' => ['nullable', 'integer'],
            'min_free' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'time_from' => ['nullable', 'date_format:H:i'],
            'time_to' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', Rule::in(array_merge(['all'], [Trip::STATUS_DRAFT, Trip::STATUS_SCHEDULED, Trip::STATUS_PUBLISHED, Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED, Trip::STATUS_MERGED]))],
        ]);
        $view = $filters['view'] ?? 'list';
        [$rangeStart, $rangeEnd, $days, $anchor] = $this->range($view, $filters);

        $trips = $this->query($user->id, $planner, $planner ? ($filters['status'] ?? null) : null, $filters, $rangeStart, $rangeEnd)
            ->with(['stops', 'vehicle.vehicleType', 'countingBookings'])
            ->orderBy('planned_departure_at')
            ->limit(self::MAX_TRIPS + 1)
            ->get();
        $truncated = $trips->count() > self::MAX_TRIPS;
        $rows = $this->rows($trips->take(self::MAX_TRIPS), $filters);

        return view('pages.movement.schedule.index', [
            'view' => $view,
            'filters' => $filters,
            'planner' => $planner,
            'anchor' => $anchor,
            'days' => $days,
            'rows' => $rows,
            'byDay' => $view === 'list' ? null : $this->byDay($rows, $days),
            'truncated' => $truncated,
            'locations' => Location::query()->where('is_active', true)->get()->sortBy('display_name')->values(),
            'typeOptions' => VehicleType::query()->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    // ------------------------------------------------------------------ range

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: list<string>, 3: CarbonImmutable} UTC [start, end), the
     *         local days shown, and the local anchor date
     */
    private function range(string $view, array $filters): array
    {
        $tz = MovementTime::timezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $anchor = isset($filters['date']) ? CarbonImmutable::createFromFormat('Y-m-d', $filters['date'], $tz)->startOfDay() : $today;

        [$first, $last] = match ($view) {
            'day' => [$anchor, $anchor],
            'week' => [$this->weekStart($anchor), $this->weekStart($anchor)->addDays(6)],
            'month' => [$this->weekStart($anchor->startOfMonth()), $this->weekStart($anchor->endOfMonth()->startOfDay())->addDays(6)],
            default => $this->listRange($filters, $today),
        };

        $days = [];
        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }

        return [MovementTime::localDayBoundsUtc($first->format('Y-m-d'))[0], MovementTime::localDayBoundsUtc($last->format('Y-m-d'))[1], $days, $view === 'list' ? $first : $anchor];
    }

    /** Weeks start on Sunday (the Jordanian working week). */
    private function weekStart(CarbonImmutable $date): CarbonImmutable
    {
        return $date->subDays($date->dayOfWeek)->startOfDay(); // dayOfWeek: 0 = Sunday
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} default today → +7 days (Revision 12 item 10) */
    private function listRange(array $filters, CarbonImmutable $today): array
    {
        $tz = MovementTime::timezone();
        $first = isset($filters['from_date']) ? CarbonImmutable::createFromFormat('Y-m-d', $filters['from_date'], $tz)->startOfDay() : $today;
        $last = isset($filters['to_date']) ? CarbonImmutable::createFromFormat('Y-m-d', $filters['to_date'], $tz)->startOfDay() : $first->addDays(7);
        if ($last->lt($first)) {
            throw ValidationException::withMessages(['to_date' => __('movement.schedule.errors.range_order')]);
        }
        if ($first->addDays(self::MAX_LIST_DAYS)->lt($last)) {
            throw ValidationException::withMessages(['to_date' => __('movement.schedule.errors.range_length', ['days' => self::MAX_LIST_DAYS])]);
        }

        return [$first, $last];
    }

    // ------------------------------------------------------------------ query

    /**
     * Visible trips overlapping [start, end), with the database-side filters. Default visibility (Revision 16 item 5):
     * published and in-progress trips for everyone; draft, scheduled and completed trips for their bookers; completed
     * trips also for planners.
     */
    private function query(int $userId, bool $planner, ?string $status, array $filters, CarbonImmutable $start, CarbonImmutable $end)
    {
        $query = Trip::query()
            ->whereNotNull('planned_departure_at')
            ->whereNotNull('planned_arrival_at')
            ->where('planned_departure_at', '<', $end)
            ->where('planned_arrival_at', '>', $start);

        if ($status === 'all') {
            // planners: every status
        } elseif ($status !== null) {
            $query->where('status', $status);
        } else {
            $query->where(fn ($q) => $q->whereIn('status', Trip::PUBLIC_STATUSES)
                ->orWhere(fn ($own) => $own->whereIn('status', [Trip::STATUS_DRAFT, Trip::STATUS_SCHEDULED, Trip::STATUS_COMPLETED])
                    ->whereHas('bookings', fn ($b) => $b->where('booked_by_user_id', $userId)))
                ->when($planner, fn ($q) => $q->orWhere('status', Trip::STATUS_COMPLETED)));
        }

        foreach (['from_location_id' => 'allows_pickup', 'to_location_id' => 'allows_drop_off', 'via_location_id' => null] as $field => $flag) {
            if (! empty($filters[$field])) {
                $query->whereHas('stops', fn ($q) => $q->where('location_id', (int) $filters[$field])->when($flag, fn ($q) => $q->where($flag, true)));
            }
        }
        if (! empty($filters['stop_name'])) {
            $needle = '%'.addcslashes(trim($filters['stop_name']), '\\%_').'%';
            $query->whereHas('stops', fn ($q) => $q->where('name', 'like', $needle));
        }
        if (! empty($filters['vehicle_type_id'])) {
            $query->whereHas('vehicle', fn ($q) => $q->where('vehicle_type_id', (int) $filters['vehicle_type_id']));
        }

        return $query;
    }

    // ------------------------------------------------------------------ rows

    /** @return Collection<int, array> public rows, after the filters that need the stops or the seat matrix */
    private function rows(Collection $trips, array $filters): Collection
    {
        return $trips->map(function (Trip $trip) use ($filters) {
            $stops = $trip->stops;
            if (! empty($filters['from_location_id']) && ! empty($filters['to_location_id']) && ! $this->servesInOrder($stops, (int) $filters['from_location_id'], (int) $filters['to_location_id'])) {
                return null;
            }

            $departure = MovementTime::toLocal($trip->planned_departure_at);
            $time = $departure->format('H:i');
            if ((! empty($filters['time_from']) && $time < $filters['time_from']) || (! empty($filters['time_to']) && $time > $filters['time_to'])) {
                return null;
            }

            $free = $trip->seat_capacity === null ? null : $this->bookings->bestFreeSeats($trip);
            if (! empty($filters['min_free']) && ($free ?? 0) < (int) $filters['min_free']) {
                return null;
            }
            $loads = $this->bookings->loads($trip);

            return [
                'id' => $trip->id,
                'reference' => $trip->reference_no,
                'status' => $trip->status,
                'departure' => $departure,
                'arrival' => MovementTime::toLocal($trip->planned_arrival_at),
                'departure_utc' => CarbonImmutable::instance($trip->planned_departure_at),
                'arrival_utc' => CarbonImmutable::instance($trip->planned_arrival_at),
                'route' => $stops->first()?->name.' → '.$stops->last()?->name,
                'stops' => $stops->pluck('name')->all(),
                'type' => $trip->vehicle?->vehicleType?->display_name,
                'seats' => $trip->seat_capacity,
                'booked' => $loads === [] ? 0 : max($loads),
                'free' => $free,
                'url' => route('movement.published.show', $trip),
            ];
        })->filter()->values();
    }

    /** A pickup stop at $from comes before a drop-off stop at $to (Revision 10 item 11). */
    private function servesInOrder(Collection $stops, int $from, int $to): bool
    {
        foreach ($stops as $pickup) {
            /** @var TripStop $pickup */
            if ((int) $pickup->location_id === $from && $pickup->allows_pickup
                && $stops->contains(fn (TripStop $d) => $d->sequence > $pickup->sequence && (int) $d->location_id === $to && $d->allows_drop_off)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rows per local day: a row belongs to every day it overlaps (midnight-crossing trips appear on both days). For the
     * day view each entry also carries its bar position within the day, cut at midnight.
     *
     * @return array<string, list<array>> local date → rows with 'start_pct' and 'width_pct'
     */
    private function byDay(Collection $rows, array $days): array
    {
        $result = [];
        foreach ($days as $day) {
            [$start, $end] = MovementTime::localDayBoundsUtc($day);
            $length = $end->getTimestamp() - $start->getTimestamp();
            $result[$day] = $rows->filter(fn (array $r) => $r['departure_utc']->lt($end) && $r['arrival_utc']->gt($start))
                ->map(function (array $r) use ($start, $end, $length) {
                    $from = max($r['departure_utc']->getTimestamp(), $start->getTimestamp());
                    $until = min($r['arrival_utc']->getTimestamp(), $end->getTimestamp());

                    return $r + [
                        'start_pct' => round(100 * ($from - $start->getTimestamp()) / $length, 2),
                        'width_pct' => max(0.5, round(100 * ($until - $from) / $length, 2)),
                        'continues_before' => $r['departure_utc']->lt($start),
                        'continues_after' => $r['arrival_utc']->gt($end),
                    ];
                })->values()->all();
        }

        return $result;
    }
}
