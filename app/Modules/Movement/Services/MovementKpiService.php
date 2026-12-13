<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;

/**
 * Derived performance indicators K1–K10 (plan Phase 11, Revision 22 item 1; owner decision Q2: no new manual input).
 * Read-only, over the data Movement already records. Every figure that a §17.2 report also shows is read from that
 * report (MovementReportService), so each figure has one definition. A ratio is null ("—") when its denominator is
 * zero. No branch or context filter (D24 (b)): the figures are organisation-wide.
 *
 * summary() is the only read point for other modules (the Evaluation dashboard's Movement tab, Revision 22 item 1).
 *
 * @phpstan-type Indicator array{key: string, value: float|int|null, type: string, detail: ?string}
 */
class MovementKpiService
{
    public const INDICATORS = ['k1', 'k2', 'k3', 'k4', 'k4b', 'k5', 'k6', 'k6b', 'k7', 'k7b', 'k8a', 'k8r', 'k8c', 'k8f', 'k9t', 'k9b', 'k10', 'k10r', 'k10h'];

    public function __construct(private MovementReportService $reports)
    {
    }

    /**
     * @param array{from: string, to: string, vehicle_type_id?: ?int, vehicle_id?: ?int, driver_id?: ?int} $filters local dates Y-m-d
     * @return list<array{key: string, value: float|int|null, type: string}>
     */
    public function summary(array $filters, User $viewer): array
    {
        $filters += ['vehicle_type_id' => null, 'vehicle_id' => null, 'driver_id' => null];
        [$from, $until] = $this->reports->bounds($filters);
        $tolerance = (int) config('movement.kpi.on_time_tolerance_minutes', 10) * 60;
        $resourceFilter = $filters['vehicle_type_id'] || $filters['vehicle_id'] || $filters['driver_id'];

        // K1, K2: executed trips planned in the range, by recorded times.
        $executed = $this->reports->filteredTrips($filters, Trip::EXECUTED_STATUSES)
            ->where('planned_departure_at', '>=', $from)->where('planned_departure_at', '<', $until)
            ->get(['id', 'status', 'planned_departure_at', 'planned_arrival_at', 'actual_departure_at', 'actual_arrival_at']);
        $departed = $executed->whereNotNull('actual_departure_at');
        $arrived = $executed->where('status', Trip::STATUS_COMPLETED)->whereNotNull('actual_arrival_at');
        $onTime = fn ($trips, string $actual, string $planned) => $trips->filter(fn (Trip $t) => $t->{$actual}->getTimestamp() <= $t->{$planned}->getTimestamp() + $tolerance)->count();

        // K3–K6, K10: the report totals.
        $seats = $this->reports->build(MovementReportService::SEATS, $filters, $viewer)['totals'];
        $vehicles = $this->reports->build(MovementReportService::VEHICLES, $filters, $viewer)['totals'];
        $drivers = $this->reports->build(MovementReportService::DRIVERS, $filters, $viewer);
        $merges = $this->reports->build(MovementReportService::MERGES, $filters, $viewer);
        $driverRows = collect($drivers['rows']);
        $driverDays = $driverRows->sum('days');

        // K7, K8: requests have no vehicle or driver, so a resource filter leaves them undefined (as in 9C).
        $requests = $resourceFilter ? collect() : MovementRequest::query()->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $from)->where('submitted_at', '<', $until)->get(['id', 'status', 'submitted_at', 'decided_at']);
        $decisionHours = $requests->map(fn (MovementRequest $r) => $this->reports->decisionHours($r))->filter(fn ($h) => $h !== null)->sort()->values();
        $approvedInRange = $resourceFilter ? collect() : MovementRequest::query()->where('status', MovementRequest::STATUS_APPROVED)
            ->whereIn('id', MovementRequestLeg::query()->select('movement_request_id')->groupBy('movement_request_id')
                ->havingRaw('MAX(required_arrival_at) >= ? AND MAX(required_arrival_at) < ?', [$from, $until]))
            ->get(['id', 'fulfilment_status']);

        // K9: non-draft trips planned in the range, and the bookings on them.
        $planned = $this->reports->filteredTrips($filters, [Trip::STATUS_SCHEDULED, Trip::STATUS_PUBLISHED, Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED])
            ->where('planned_departure_at', '>=', $from)->where('planned_departure_at', '<', $until)->get(['id', 'status']);
        $bookings = $planned->isEmpty() ? collect() : Booking::query()->whereIn('movement_trip_id', $planned->modelKeys())->get(['id', 'status']);

        $values = [
            'k1' => [$this->ratio($onTime($departed, 'actual_departure_at', 'planned_departure_at'), $departed->count()), 'percent'],
            'k2' => [$this->ratio($onTime($arrived, 'actual_arrival_at', 'planned_arrival_at'), $arrived->count()), 'percent'],
            'k3' => [$this->ratio($seats['no_show_passengers'] ?? 0, $seats['passengers'] ?? 0), 'percent'],
            'k4' => [$seats['utilisation'] ?? null, 'percent'],
            'k4b' => [$seats['utilisation_without_no_shows'] ?? null, 'percent'],
            'k5' => [$vehicles['utilisation'] ?? null, 'percent'],
            'k6' => [$driverRows->isEmpty() ? null : $driverRows->sum('driving_hours') / $driverRows->count(), 'hours'],
            'k6b' => [$driverDays > 0 ? $driverRows->sum('trips') / $driverDays : null, 'decimal'],
            'k7' => [$decisionHours->isEmpty() ? null : $decisionHours->avg(), 'hours'],
            'k7b' => [$decisionHours->isEmpty() ? null : $this->median($decisionHours->all()), 'hours'],
            'k8a' => [$this->ratio($requests->where('status', MovementRequest::STATUS_APPROVED)->count(), $requests->count()), 'percent'],
            'k8r' => [$this->ratio($requests->where('status', MovementRequest::STATUS_REJECTED)->count(), $requests->count()), 'percent'],
            'k8c' => [$this->ratio($requests->where('status', MovementRequest::STATUS_CANCELLED)->count(), $requests->count()), 'percent'],
            'k8f' => [$this->ratio($approvedInRange->where('fulfilment_status', MovementRequest::FULFILMENT_COMPLETED)->count(), $approvedInRange->count()), 'percent'],
            'k9t' => [$this->ratio($planned->where('status', Trip::STATUS_CANCELLED)->count(), $planned->count()), 'percent'],
            'k9b' => [$this->ratio($bookings->where('status', Booking::STATUS_CANCELLED)->count(), $bookings->count()), 'percent'],
            'k10' => [count($merges['rows']), 'int'],
            'k10r' => [count($merges['rows']) - (int) ($merges['totals']['trips_saved'] ?? 0), 'int'],
            'k10h' => [$merges['rows'] === [] ? null : (float) $merges['totals']['vehicle_hours_saved'], 'hours'],
        ];

        return collect(self::INDICATORS)->map(fn (string $key) => ['key' => $key, 'value' => $values[$key][0], 'type' => $values[$key][1]])->all();
    }

    private function ratio(int|float $numerator, int|float $denominator): ?float
    {
        return $denominator > 0 ? $numerator / $denominator : null;
    }

    /** @param list<float> $sorted ascending */
    private function median(array $sorted): float
    {
        $n = count($sorted);
        $mid = intdiv($n, 2);

        return $n % 2 ? $sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2;
    }
}
