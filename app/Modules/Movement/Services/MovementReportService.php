<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Models\Unavailability;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Movement reports (plan §17.2; Phase 9C, Revision 16 item 10): five read-only reports over UTC data, bucketed by the
 * Asia/Amman day (MovementTime).
 *
 * - trips: trips by local date of planned departure and route (first → last stop, via the stops in between), by status.
 *   Drafts and merged trips are not trips that ran or were offered, so they are left out.
 * - vehicles: per vehicle Σ(blocked_until − blocked_from) of in-progress and completed trips, clipped to the range,
 *   ÷ the range hours minus the vehicle's unavailability windows (merged, clipped).
 * - seats: per in-progress or completed trip, seat-minutes used ÷ offered = Σ_k load[k] × running_k ÷ (seat_capacity ×
 *   Σ_k running_k), running_k from the planned stop times; load counts confirmed and no-show bookings (D21: a no-show
 *   keeps its seats). No-shows are shown separately: their passengers and the utilisation without them. The peak
 *   section is the first section with the highest load.
 * - drivers: per driver, in-progress and completed trips, driving hours (actual departure → actual arrival, else the
 *   planned time for the missing end), days with a trip, and trips per such day.
 * - cancellations: cancelled trips, bookings and requests by reason and by the cancelling user's roles (cancelled_at in
 *   range). Requests carry no vehicle or driver, so they are left out while a vehicle type, vehicle or driver filter is set.
 *
 * D7: users who cannot manage vehicles (movement.vehicles.manage) see vehicles as "type #n", and users who cannot view
 * drivers see "Driver #n". Reports never read a booking's notes (the walk-in contact note).
 *
 *
 * Phase 11 (Revision 22 item 3) adds the three deferred §17.2 reports:
 * - requests: requests by local month of submission and current status, and the average submit → decision hours.
 *   Requests carry no vehicle or driver, so this report ignores the vehicle type, vehicle and driver filters.
 * - unavailability: per vehicle or driver and window type, the windows and the hours out of service in the range
 *   (windows clipped, overlapping windows merged). A vehicle type or vehicle filter leaves drivers out; a driver
 *   filter leaves vehicles out.
 * - merges: each merge by merged_at, with its revert; trips saved = 1 for a merge not reverted; vehicle-hours saved
 *   = the source trip's blocked hours, estimated, for a merge not reverted. Resource filters apply to the target trip.
 *
 * Each report returns ['columns' => [key => [label, type]], 'rows' => list<array>, 'totals' => ?array]. Types: text,
 * int, hours, decimal, percent (a ratio, null when undefined).
 */
class MovementReportService
{
    public const TRIPS = 'trips';
    public const VEHICLES = 'vehicles';
    public const SEATS = 'seats';
    public const DRIVERS = 'drivers';
    public const CANCELLATIONS = 'cancellations';
    public const REQUESTS = 'requests';
    public const UNAVAILABILITY = 'unavailability';
    public const MERGES = 'merges';
    public const REPORTS = [self::TRIPS, self::VEHICLES, self::SEATS, self::DRIVERS, self::CANCELLATIONS, self::REQUESTS, self::UNAVAILABILITY, self::MERGES];

    /** §16 screen 15: a date range of at most one year. */
    public const MAX_DAYS = 366;

    public function __construct(private SeatCapacityService $seats)
    {
    }

    /**
     * @param array{from: string, to: string, vehicle_type_id?: ?int, vehicle_id?: ?int, driver_id?: ?int} $filters local dates Y-m-d
     * @return array{columns: array<string, array{0: string, 1: string}>, rows: list<array<string, mixed>>, totals: ?array<string, mixed>}
     */
    public function build(string $report, array $filters, User $viewer): array
    {
        [$from] = MovementTime::localDayBoundsUtc($filters['from']);
        [, $until] = MovementTime::localDayBoundsUtc($filters['to']);
        $context = ['from' => $from, 'until' => $until, 'filters' => $filters, 'viewer' => $viewer];

        return match ($report) {
            self::TRIPS => $this->tripsReport($context),
            self::VEHICLES => $this->vehiclesReport($context),
            self::SEATS => $this->seatsReport($context),
            self::DRIVERS => $this->driversReport($context),
            self::CANCELLATIONS => $this->cancellationsReport($context),
            self::REQUESTS => $this->requestsReport($context),
            self::UNAVAILABILITY => $this->unavailabilityReport($context),
            self::MERGES => $this->mergesReport($context),
            default => throw new InvalidArgumentException("Unknown movement report [{$report}]."),
        };
    }

    /**
     * One cell as text: hours with one decimal, percent as a ratio × 100 with one decimal, decimal with two. On screen
     * an empty value is "—" and thousands are grouped; in the CSV it is empty and ungrouped.
     */
    public static function format(mixed $value, string $type, bool $display = true): string
    {
        if ($value === null || $value === '') {
            return $display ? '—' : '';
        }
        $sep = $display ? ',' : '';

        return match ($type) {
            'int' => number_format((int) $value, 0, '.', $sep),
            'hours' => number_format((float) $value, 1, '.', $sep),
            'decimal' => number_format((float) $value, 2, '.', $sep),
            'percent' => number_format((float) $value * 100, 1, '.', $sep).'%',
            default => (string) $value,
        };
    }

    /** Whether the viewer may see vehicle plates and fleet numbers (D7). */
    public function showsVehicles(User $viewer): bool
    {
        return $viewer->can('viewAny', Vehicle::class);
    }

    /** Whether the viewer may see driver names (D7). */
    public function showsDrivers(User $viewer): bool
    {
        return $viewer->can('viewAny', Driver::class);
    }

    // ------------------------------------------------------------------ trips by date and route

    private function tripsReport(array $c): array
    {
        $groups = [];
        $trips = $this->tripQuery($c, [Trip::STATUS_SCHEDULED, Trip::STATUS_PUBLISHED, Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED])
            ->where('planned_departure_at', '>=', $c['from'])->where('planned_departure_at', '<', $c['until'])
            ->with('stops')->get();
        foreach ($trips as $trip) {
            $date = $this->localDate($trip->planned_departure_at);
            $route = $this->route($trip->stops);
            $row = &$groups[$date."\0".$route];
            $row ??= ['date' => $date, 'route' => $route, 'total' => 0, 'completed' => 0, 'in_progress' => 0, 'upcoming' => 0, 'cancelled' => 0];
            $row['total']++;
            $row[match ($trip->status) {
                Trip::STATUS_COMPLETED => 'completed',
                Trip::STATUS_IN_PROGRESS => 'in_progress',
                Trip::STATUS_CANCELLED => 'cancelled',
                default => 'upcoming',
            }]++;
            unset($row);
        }
        ksort($groups);
        $rows = array_values($groups);

        return [
            'columns' => $this->columns(['date' => 'text', 'route' => 'text', 'total' => 'int', 'completed' => 'int', 'in_progress' => 'int', 'upcoming' => 'int', 'cancelled' => 'int']),
            'rows' => $rows,
            'totals' => ['date' => __('movement.reports.total'), 'route' => null] + $this->sums($rows, ['total', 'completed', 'in_progress', 'upcoming', 'cancelled']),
        ];
    }

    // ------------------------------------------------------------------ vehicle utilisation

    private function vehiclesReport(array $c): array
    {
        $f = $c['filters'];
        $rangeSeconds = $c['until']->getTimestamp() - $c['from']->getTimestamp();
        $trips = $this->tripQuery($c, Trip::EXECUTED_STATUSES)->whereNotNull('vehicle_id')
            ->where('blocked_from', '<', $c['until'])->where('blocked_until', '>', $c['from'])->get(['id', 'vehicle_id', 'blocked_from', 'blocked_until']);
        $vehicles = Vehicle::withTrashed()->with('vehicleType')
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereIn('id', $trips->pluck('vehicle_id')->unique()))
            ->when($f['vehicle_type_id'] ?? null, fn ($q, $id) => $q->where('vehicle_type_id', $id))
            ->when($f['vehicle_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($f['driver_id'] ?? null, fn ($q) => $q->whereIn('id', $trips->pluck('vehicle_id')->unique()))
            ->orderBy('vehicle_type_id')->orderBy('id')->get();
        $windows = Unavailability::query()->whereIn('vehicle_id', $vehicles->modelKeys())
            ->where('starts_at', '<', $c['until'])->where('ends_at', '>', $c['from'])->get(['vehicle_id', 'starts_at', 'ends_at'])->groupBy('vehicle_id');
        $tripsByVehicle = $trips->groupBy('vehicle_id');
        $labels = $this->vehicleLabels($vehicles, $c['viewer']);

        $rows = $vehicles->map(function (Vehicle $vehicle) use ($c, $rangeSeconds, $windows, $tripsByVehicle, $labels) {
            $own = $tripsByVehicle->get($vehicle->id, collect());
            $blocked = $own->sum(fn (Trip $t) => $this->overlap($t->blocked_from, $t->blocked_until, $c['from'], $c['until']));
            $unavailable = $this->unionSeconds($windows->get($vehicle->id, collect())->map(fn ($w) => [$w->starts_at, $w->ends_at]), $c['from'], $c['until']);
            $available = max(0, $rangeSeconds - $unavailable);

            return [
                'vehicle' => $labels[$vehicle->id],
                'type' => (string) $vehicle->vehicleType?->display_name,
                'trips' => $own->count(),
                'blocked_hours' => $blocked / 3600,
                'unavailable_hours' => $unavailable / 3600,
                'available_hours' => $available / 3600,
                'utilisation' => $available > 0 ? $blocked / $available : null,
            ];
        })->values()->all();
        $totals = $this->sums($rows, ['trips', 'blocked_hours', 'unavailable_hours', 'available_hours']);

        return [
            'columns' => $this->columns(['vehicle' => 'text', 'type' => 'text', 'trips' => 'int', 'blocked_hours' => 'hours', 'unavailable_hours' => 'hours', 'available_hours' => 'hours', 'utilisation' => 'percent']),
            'rows' => $rows,
            'totals' => ['vehicle' => __('movement.reports.total'), 'type' => null] + $totals
                + ['utilisation' => $totals['available_hours'] > 0 ? $totals['blocked_hours'] / $totals['available_hours'] : null],
        ];
    }

    // ------------------------------------------------------------------ seat utilisation and occupancy

    private function seatsReport(array $c): array
    {
        $trips = $this->tripQuery($c, Trip::EXECUTED_STATUSES)
            ->where('planned_departure_at', '>=', $c['from'])->where('planned_departure_at', '<', $c['until'])
            ->with(['stops', 'vehicle.vehicleType', 'countingBookings:id,movement_trip_id,pickup_stop_id,dropoff_stop_id,passenger_count,status'])
            ->orderBy('planned_departure_at')->orderBy('id')->get();
        $used = $usedShown = $offered = 0;

        $rows = $trips->map(function (Trip $trip) use (&$used, &$usedShown, &$offered) {
            $stops = $trip->stops->values();
            $sequence = $stops->pluck('sequence', 'id');
            $spans = fn (Collection $bookings) => $bookings->map(fn (Booking $b) => ['pickup' => $sequence[$b->pickup_stop_id], 'dropoff' => $sequence[$b->dropoff_stop_id], 'pax' => (int) $b->passenger_count]);
            $loads = $this->seats->loads($stops->count(), $spans($trip->countingBookings));
            $shown = $this->seats->loads($stops->count(), $spans($trip->countingBookings->where('status', Booking::STATUS_CONFIRMED)));
            $running = [];
            for ($k = 1; $k < $stops->count(); $k++) {
                $running[$k] = $this->minutes($stops[$k - 1]->planned_departure_at, $stops[$k]->planned_arrival_at);
            }
            $capacity = (int) $trip->seat_capacity;
            $tripOffered = $capacity * array_sum($running);
            $tripUsed = array_sum(array_map(fn ($k) => ($loads[$k] ?? 0) * $running[$k], array_keys($running)));
            $tripShown = array_sum(array_map(fn ($k) => ($shown[$k] ?? 0) * $running[$k], array_keys($running)));
            $peak = $loads === [] ? null : array_search(max($loads), $loads, true);
            if ($tripOffered > 0) {
                $used += $tripUsed;
                $usedShown += $tripShown;
                $offered += $tripOffered;
            }

            return [
                'date' => $this->localDate($trip->planned_departure_at),
                'trip' => (string) $trip->reference_no,
                'route' => $this->route($trip->stops),
                'type' => (string) $trip->vehicle?->vehicleType?->display_name,
                'seats' => $trip->seat_capacity === null ? null : $capacity,
                'passengers' => (int) $trip->countingBookings->sum('passenger_count'),
                'no_show_passengers' => (int) $trip->countingBookings->where('status', Booking::STATUS_NO_SHOW)->sum('passenger_count'),
                'utilisation' => $tripOffered > 0 ? $tripUsed / $tripOffered : null,
                'utilisation_without_no_shows' => $tripOffered > 0 ? $tripShown / $tripOffered : null,
                'peak_section' => $peak === null ? null : $stops[$peak - 1]->name.' → '.$stops[$peak]->name,
                'peak_occupancy' => $peak === null || $capacity === 0 ? null : $loads[$peak] / $capacity,
            ];
        })->values()->all();

        return [
            'columns' => $this->columns(['date' => 'text', 'trip' => 'text', 'route' => 'text', 'type' => 'text', 'seats' => 'int', 'passengers' => 'int', 'no_show_passengers' => 'int',
                'utilisation' => 'percent', 'utilisation_without_no_shows' => 'percent', 'peak_section' => 'text', 'peak_occupancy' => 'percent']),
            'rows' => $rows,
            'totals' => ['date' => __('movement.reports.total'), 'trip' => (string) count($rows), 'route' => null, 'type' => null, 'seats' => null]
                + $this->sums($rows, ['passengers', 'no_show_passengers'])
                + ['utilisation' => $offered > 0 ? $used / $offered : null, 'utilisation_without_no_shows' => $offered > 0 ? $usedShown / $offered : null, 'peak_section' => null, 'peak_occupancy' => null],
        ];
    }

    // ------------------------------------------------------------------ driver workload

    private function driversReport(array $c): array
    {
        $trips = $this->tripQuery($c, Trip::EXECUTED_STATUSES)->whereNotNull('driver_id')
            ->where('planned_departure_at', '>=', $c['from'])->where('planned_departure_at', '<', $c['until'])
            ->get(['id', 'driver_id', 'planned_departure_at', 'planned_arrival_at', 'actual_departure_at', 'actual_arrival_at']);
        $drivers = Driver::withTrashed()->whereIn('id', $trips->pluck('driver_id')->unique())->orderBy('id')->get(['id', 'name']);
        $named = $this->showsDrivers($c['viewer']);
        $byDriver = $trips->groupBy('driver_id');

        $rows = $drivers->values()->map(function (Driver $driver, int $i) use ($byDriver, $named) {
            $own = $byDriver->get($driver->id);
            $seconds = $own->sum(fn (Trip $t) => $this->overlap($t->actual_departure_at ?? $t->planned_departure_at, $t->actual_arrival_at ?? $t->planned_arrival_at));
            $days = $own->map(fn (Trip $t) => $this->localDate($t->planned_departure_at))->unique()->count();

            return [
                'driver' => $named ? (string) $driver->name : __('movement.reports.driver_n', ['n' => $i + 1]),
                'trips' => $own->count(),
                'driving_hours' => $seconds / 3600,
                'days' => $days,
                'trips_per_day' => $days > 0 ? round($own->count() / $days, 2) : null,
            ];
        })->sortBy('driver', SORT_NATURAL)->values()->all();

        return [
            'columns' => $this->columns(['driver' => 'text', 'trips' => 'int', 'driving_hours' => 'hours', 'days' => 'int', 'trips_per_day' => 'decimal']),
            'rows' => $rows,
            'totals' => ['driver' => __('movement.reports.total')] + $this->sums($rows, ['trips', 'driving_hours']) + ['days' => null, 'trips_per_day' => null],
        ];
    }

    // ------------------------------------------------------------------ cancellations

    private function cancellationsReport(array $c): array
    {
        $f = $c['filters'];
        $inRange = fn ($q) => $q->where('cancelled_at', '>=', $c['from'])->where('cancelled_at', '<', $c['until']);
        $items = collect();
        $this->tripQuery($c, [Trip::STATUS_CANCELLED])->where($inRange)->get(['id', 'cancelled_by', 'cancellation_reason'])
            ->each(fn ($t) => $items->push(['trip', $t->cancelled_by, $t->cancellation_reason]));
        Booking::query()->where('status', Booking::STATUS_CANCELLED)->where($inRange)
            ->whereHas('trip', fn ($q) => $this->applyResourceFilters($q, $f))
            ->get(['id', 'cancelled_by', 'cancellation_reason'])
            ->each(fn ($b) => $items->push(['booking', $b->cancelled_by, $b->cancellation_reason]));
        if (! $this->hasResourceFilter($f)) {
            MovementRequest::query()->where('status', MovementRequest::STATUS_CANCELLED)->where($inRange)->get(['id', 'cancelled_by', 'cancellation_reason'])
                ->each(fn ($r) => $items->push(['request', $r->cancelled_by, $r->cancellation_reason]));
        }

        $roles = User::query()->with('roles')->whereIn('id', $items->pluck(1)->filter()->unique())->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $u->roles->map(fn ($r) => app()->getLocale() === 'en' ? ($r->name_en ?: $r->name) : ($r->name_ar ?: $r->name))->sort()->implode($this->separator()) ?: __('movement.reports.no_role')]);
        $kinds = ['trip' => 0, 'booking' => 1, 'request' => 2];
        $rows = $items->groupBy(fn ($i) => $i[0]."\0".$this->reason($i[2])."\0".($i[1] ? ($roles[$i[1]] ?? __('movement.reports.no_role')) : __('movement.reports.unknown_actor')))
            ->map(function (Collection $group, string $key) {
                [$kind, $reason, $role] = explode("\0", $key);

                return ['kind' => __('movement.reports.kinds.'.$kind), 'kind_key' => $kind, 'reason' => $reason, 'actor_role' => $role, 'count' => $group->count()];
            })
            ->sort(fn ($a, $b) => [$kinds[$a['kind_key']], -$a['count'], $a['reason']] <=> [$kinds[$b['kind_key']], -$b['count'], $b['reason']])
            ->map(fn ($row) => collect($row)->except('kind_key')->all())
            ->values()->all();

        return [
            'columns' => $this->columns(['kind' => 'text', 'reason' => 'text', 'actor_role' => 'text', 'count' => 'int']),
            'rows' => $rows,
            'totals' => ['kind' => __('movement.reports.total'), 'reason' => null, 'actor_role' => null] + $this->sums($rows, ['count']),
        ];
    }

    // ------------------------------------------------------------------ requests by status (Phase 11)

    private function requestsReport(array $c): array
    {
        $requests = MovementRequest::query()->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $c['from'])->where('submitted_at', '<', $c['until'])
            ->get(['id', 'status', 'submitted_at', 'decided_at']);
        $groups = [];
        foreach ($requests as $request) {
            $month = MovementTime::toLocal($request->submitted_at)->format('Y-m');
            $row = &$groups[$month];
            $row ??= ['month' => $month, 'submitted' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'cancelled' => 0, 'decision_hours' => [], 'avg_decision_hours' => null];
            $row['submitted']++;
            $row[match ($request->status) {
                MovementRequest::STATUS_APPROVED => 'approved',
                MovementRequest::STATUS_REJECTED => 'rejected',
                MovementRequest::STATUS_CANCELLED => 'cancelled',
                default => 'pending',
            }]++;
            if ($hours = $this->decisionHours($request)) {
                $row['decision_hours'][] = $hours;
            }
            unset($row);
        }
        ksort($groups);
        $all = [];
        $rows = array_values(array_map(function (array $row) use (&$all) {
            $all = array_merge($all, $row['decision_hours']);
            $row['avg_decision_hours'] = $row['decision_hours'] === [] ? null : array_sum($row['decision_hours']) / count($row['decision_hours']);
            unset($row['decision_hours']);

            return $row;
        }, $groups));

        return [
            'columns' => $this->columns(['month' => 'text', 'submitted' => 'int', 'pending' => 'int', 'approved' => 'int', 'rejected' => 'int', 'cancelled' => 'int', 'avg_decision_hours' => 'hours']),
            'rows' => $rows,
            'totals' => ['month' => __('movement.reports.total')] + $this->sums($rows, ['submitted', 'pending', 'approved', 'rejected', 'cancelled'])
                + ['avg_decision_hours' => $all === [] ? null : array_sum($all) / count($all)],
        ];
    }

    /**
     * Hours from submission to decision of a decided request (approved or rejected: decided_at set), else null. The one
     * definition of "decision time", shared by the requests report and indicator K7.
     */
    public function decisionHours(MovementRequest $request): ?float
    {
        if (! $request->submitted_at || ! $request->decided_at) {
            return null;
        }

        return max(0, $request->decided_at->getTimestamp() - $request->submitted_at->getTimestamp()) / 3600;
    }

    // ------------------------------------------------------------------ maintenance / unavailability (Phase 11)

    private function unavailabilityReport(array $c): array
    {
        $f = $c['filters'];
        $vehicleFilter = ($f['vehicle_type_id'] ?? null) || ($f['vehicle_id'] ?? null);
        $windows = Unavailability::query()->with(['vehicle' => fn ($q) => $q->withTrashed()->with('vehicleType'), 'driver' => fn ($q) => $q->withTrashed()])
            ->where('starts_at', '<', $c['until'])->where('ends_at', '>', $c['from'])
            ->where(function ($q) use ($f, $vehicleFilter) {
                if (! ($f['driver_id'] ?? null)) {
                    $q->orWhereIn('vehicle_id', Vehicle::withTrashed()
                        ->when($f['vehicle_type_id'] ?? null, fn ($v, $id) => $v->where('vehicle_type_id', $id))
                        ->when($f['vehicle_id'] ?? null, fn ($v, $id) => $v->whereKey($id))->select('id'));
                }
                if (! $vehicleFilter) {
                    $q->orWhereIn('driver_id', Driver::withTrashed()->when($f['driver_id'] ?? null, fn ($d, $id) => $d->whereKey($id))->select('id'));
                }
            })
            ->orderBy('id')->get();
        $vehicleLabels = $this->vehicleLabels($windows->pluck('vehicle')->filter()->unique('id')->sortBy('id')->values(), $c['viewer']);
        $named = $this->showsDrivers($c['viewer']);
        $driverNumbers = $windows->pluck('driver')->filter()->unique('id')->sortBy('id')->values()->mapWithKeys(fn ($d, $i) => [$d->id => $i + 1]);

        $rows = $windows->groupBy(fn (Unavailability $w) => ($w->vehicle_id ? 'v'.$w->vehicle_id : 'd'.$w->driver_id).'|'.$w->type)
            ->map(function (Collection $group) use ($c, $vehicleLabels, $named, $driverNumbers) {
                $first = $group->first();
                $resource = $first->vehicle_id
                    ? ($vehicleLabels[$first->vehicle_id] ?? '#'.$first->vehicle_id)
                    : ($named ? (string) $first->driver?->name : __('movement.reports.driver_n', ['n' => $driverNumbers[$first->driver_id] ?? 0]));

                return [
                    'resource' => $resource,
                    'resource_kind' => __('movement.reports.resource_kinds.'.($first->vehicle_id ? 'vehicle' : 'driver')),
                    'window_type' => __('movement.unavailability.types.'.$first->type),
                    'windows' => $group->count(),
                    'hours_out' => $this->unionSeconds($group->map(fn ($w) => [$w->starts_at, $w->ends_at]), $c['from'], $c['until']) / 3600,
                ];
            })
            ->sort(fn ($a, $b) => [$b['resource_kind'], $a['resource'], $a['window_type']] <=> [$a['resource_kind'], $b['resource'], $b['window_type']])->values()->all();

        return [
            'columns' => $this->columns(['resource' => 'text', 'resource_kind' => 'text', 'window_type' => 'text', 'windows' => 'int', 'hours_out' => 'hours']),
            'rows' => $rows,
            'totals' => ['resource' => __('movement.reports.total'), 'resource_kind' => null, 'window_type' => null] + $this->sums($rows, ['windows', 'hours_out']),
        ];
    }

    // ------------------------------------------------------------------ merged trips (Phase 11)

    private function mergesReport(array $c): array
    {
        $merges = TripMerge::query()
            ->where('merged_at', '>=', $c['from'])->where('merged_at', '<', $c['until'])
            ->whereHas('target', fn ($q) => $this->applyResourceFilters($q, $c['filters']))
            ->with(['target:id,reference_no', 'source:id,reference_no,blocked_from,blocked_until'])
            ->orderBy('merged_at')->orderBy('id')->get();

        $rows = $merges->map(function (TripMerge $merge) {
            $active = $merge->reverted_at === null;

            return [
                'date' => $this->localDate($merge->merged_at),
                'target_trip' => (string) $merge->target?->reference_no,
                'source_trip' => (string) $merge->source?->reference_no,
                'reason' => $this->reason($merge->reason),
                'merge_status' => __('movement.reports.merge_statuses.'.($active ? 'active' : 'reverted')),
                'reverted_on' => $active ? null : $this->localDate($merge->reverted_at),
                'trips_saved' => $active ? 1 : 0,
                'vehicle_hours_saved' => $active ? $this->overlap($merge->source?->blocked_from, $merge->source?->blocked_until) / 3600 : 0,
            ];
        })->values()->all();

        return [
            'columns' => $this->columns(['date' => 'text', 'target_trip' => 'text', 'source_trip' => 'text', 'reason' => 'text', 'merge_status' => 'text', 'reverted_on' => 'text', 'trips_saved' => 'int', 'vehicle_hours_saved' => 'hours']),
            'rows' => $rows,
            'totals' => ['date' => __('movement.reports.total'), 'target_trip' => (string) count($rows), 'source_trip' => null, 'reason' => null, 'merge_status' => null, 'reverted_on' => null]
                + $this->sums($rows, ['trips_saved', 'vehicle_hours_saved']),
        ];
    }

    // ------------------------------------------------------------------ helpers

    /** Trips in the given statuses with the vehicle type, vehicle and driver filters applied (shared with MovementKpiService). */
    public function filteredTrips(array $filters, array $statuses): Builder
    {
        return $this->applyResourceFilters(Trip::query()->whereIn('status', $statuses), $filters);
    }

    /** UTC bounds [from, until) of the filters' local date range. */
    public function bounds(array $filters): array
    {
        [$from] = MovementTime::localDayBoundsUtc($filters['from']);
        [, $until] = MovementTime::localDayBoundsUtc($filters['to']);

        return [$from, $until];
    }

    private function tripQuery(array $c, array $statuses): Builder
    {
        return $this->applyResourceFilters(Trip::query()->whereIn('status', $statuses), $c['filters']);
    }

    private function applyResourceFilters($query, array $f)
    {
        return $query
            ->when($f['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($f['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->when($f['vehicle_type_id'] ?? null, fn ($q, $id) => $q->whereIn('vehicle_id', Vehicle::withTrashed()->where('vehicle_type_id', $id)->select('id')));
    }

    private function hasResourceFilter(array $f): bool
    {
        return ($f['vehicle_id'] ?? null) || ($f['driver_id'] ?? null) || ($f['vehicle_type_id'] ?? null);
    }

    /** @return array<int, string> vehicle id → label: fleet number / plate for vehicle managers, else "type #n" (D7) */
    private function vehicleLabels(Collection $vehicles, User $viewer): array
    {
        $named = $this->showsVehicles($viewer);
        $counters = [];
        $labels = [];
        foreach ($vehicles as $vehicle) {
            $type = (string) $vehicle->vehicleType?->display_name;
            $counters[$type] = ($counters[$type] ?? 0) + 1;
            $labels[$vehicle->id] = $named
                ? trim(implode(' · ', array_filter([$vehicle->fleet_number, $vehicle->plate_number]))) ?: '#'.$vehicle->id
                : __('movement.reports.vehicle_n', ['type' => $type, 'n' => $counters[$type]]);
        }

        return $labels;
    }

    private function columns(array $types): array
    {
        return collect($types)->mapWithKeys(fn (string $type, string $key) => [$key => [__('movement.reports.columns.'.$key), $type]])->all();
    }

    private function sums(array $rows, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn (string $key) => [$key => array_sum(array_column($rows, $key))])->all();
    }

    /** "A → C (via B, …)" from the ordered stops. */
    private function route(Collection $stops): string
    {
        $names = $stops->sortBy('sequence')->pluck('name')->values();
        if ($names->isEmpty()) {
            return '—';
        }
        $route = $names->first().' → '.$names->last();
        $via = $names->slice(1, -1);

        return $via->isEmpty() ? $route : $route.' ('.__('movement.reports.via', ['stops' => $via->implode($this->separator())]).')';
    }

    private function separator(): string
    {
        return app()->getLocale() === 'ar' ? '، ' : ', ';
    }

    private function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        return $reason === '' ? __('movement.reports.no_reason') : Str::limit(preg_replace('/\s+/u', ' ', $reason), 200);
    }

    private function localDate(?\DateTimeInterface $utc): string
    {
        return $utc ? MovementTime::toLocal($utc)->format('Y-m-d') : '—';
    }

    private function minutes(?\DateTimeInterface $from, ?\DateTimeInterface $to): int
    {
        return $from && $to ? max(0, intdiv($to->getTimestamp() - $from->getTimestamp(), 60)) : 0;
    }

    /** Seconds of [start, end) inside [from, until), or of [start, end) when no bounds are given. */
    private function overlap(?\DateTimeInterface $start, ?\DateTimeInterface $end, ?\DateTimeInterface $from = null, ?\DateTimeInterface $until = null): int
    {
        if (! $start || ! $end) {
            return 0;
        }
        $s = max($start->getTimestamp(), $from?->getTimestamp() ?? PHP_INT_MIN);
        $e = min($end->getTimestamp(), $until?->getTimestamp() ?? PHP_INT_MAX);

        return max(0, $e - $s);
    }

    /** Seconds covered by the union of the windows inside [from, until). */
    private function unionSeconds(Collection $windows, CarbonImmutable $from, CarbonImmutable $until): int
    {
        $spans = $windows->map(fn ($w) => [max($w[0]->getTimestamp(), $from->getTimestamp()), min($w[1]->getTimestamp(), $until->getTimestamp())])
            ->filter(fn ($s) => $s[1] > $s[0])->sortBy(0)->values();
        $total = 0;
        $current = null;
        foreach ($spans as [$s, $e]) {
            if ($current && $s <= $current[1]) {
                $current[1] = max($current[1], $e);
                continue;
            }
            $total += $current ? $current[1] - $current[0] : 0;
            $current = [$s, $e];
        }

        return $total + ($current ? $current[1] - $current[0] : 0);
    }
}
