<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\Unavailability;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\MovementReportService;
use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 9C (plan §17.1–17.2, §16 screen 15; Revision 16 item 10): the five Movement reports reconciled with raw rows,
 * filters and validation, CSV, movement.reports.view (D12), D7 for non-managers, the walk-in contact note never shown,
 * the reports hub card, the old report URL redirect and the admin overview trips count.
 * Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementReportsTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private const NOTE = 'SECRET-WALKIN-NOTE';
    private const RANGE = ['from' => '2030-01-14', 'to' => '2030-01-20'];

    private User $manager;
    private User $executive;
    private User $driverUser;
    private Driver $d1;
    private Driver $d2;
    private Vehicle $v1;
    private Vehicle $v2;
    private Trip $t1;
    private Trip $t2;
    private Trip $t3;
    private Trip $t4;
    private Booking $noShow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
        $this->executive = $this->roleUser('executive_manager');
        $this->driverUser = $this->roleUser('movement_driver');
        $this->d1 = $this->driver(['user_id' => $this->driverUser->id, 'name' => 'Alpha Driver']);
        $this->d2 = $this->driver(['name' => 'Bravo Driver']);
        $this->v1 = $this->vehicle(10, ['fleet_number' => 'FLT-ONE', 'plate_number' => '11-1111']);
        $this->v2 = $this->vehicle(10, ['fleet_number' => 'FLT-TWO', 'plate_number' => '22-2222']);
        $this->freeze('2030-01-10 09:00');
        $this->scenario();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixture

    private function freeze(string $local): void
    {
        Carbon::setTestNow($this->local($local));
        CarbonImmutable::setTestNow($this->local($local));
    }

    private function roleUser(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function trip(Vehicle $vehicle, Driver $driver, string $depart): Trip
    {
        $trip = $this->timed($this->tripWithStops(['A', 'B', 'C']), $depart, [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $vehicle->id, $driver->id);
        $trip = $this->trips()->schedule($trip, $this->actor());

        return $this->trips()->publish($trip, $this->actor())->fresh();
    }

    private function join(Trip $trip, int $from, int $to, int $pax, ?User $user = null): Booking
    {
        return app(BookingService::class)->join($trip, $user ?? User::factory()->create(['status' => 'active']), [
            'pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => $pax,
        ]);
    }

    /**
     * T1 (V1, D1) 15 Jan completed: 3 pax A→C (no-show), 2 pax A→B, walk-in 1 pax B→C. T2 (V2, D2) 16 Jan in progress.
     * T3 (V1, D1) 17 Jan published, with a booking its booker cancelled. T4 (V2, D2) 18 Jan cancelled by the manager
     * with one booking. V1 unavailable 20 Jan 00:00–12:00 and 06:00–18:00 local (18 h after merging). One request
     * cancelled on 12 Jan (outside the range) and one on 14 Jan.
     */
    private function scenario(): void
    {
        $exec = app(TripExecutionService::class);
        $this->t1 = $this->trip($this->v1, $this->d1, '2030-01-15 08:00');
        $this->t2 = $this->trip($this->v2, $this->d2, '2030-01-16 10:00');
        $this->t3 = $this->trip($this->v1, $this->d1, '2030-01-17 08:00');
        $this->t4 = $this->trip($this->v2, $this->d2, '2030-01-18 08:00');
        $this->noShow = $this->join($this->t1, 1, 3, 3);
        $this->join($this->t1, 1, 2, 2);
        app(BookingService::class)->createForOthers($this->t1, $this->manager, ['walk_in' => true, 'pickup_stop_id' => $this->stopAt($this->t1, 2)->id,
            'dropoff_stop_id' => $this->stopAt($this->t1, 3)->id, 'passenger_count' => 1, 'notes' => self::NOTE]);
        $selfCancelled = $this->join($this->t3, 1, 3, 1);
        $this->join($this->t4, 1, 3, 4);
        $this->freeze('2030-01-14 12:00');
        app(BookingService::class)->cancel($selfCancelled, $selfCancelled->bookedBy, false, 'Plans changed');
        $this->trips()->cancel($this->t4, $this->manager, 'Bus broke down');
        foreach (['2030-01-12 10:00', '2030-01-14 10:00'] as $at) {
            $leg = $this->approvedLeg(1, '2030-01-25 12:00');
            MovementRequest::query()->whereKey($leg->movement_request_id)->update(['status' => MovementRequest::STATUS_CANCELLED, 'cancelled_at' => $this->local($at), 'cancelled_by' => null, 'cancellation_reason' => null]);
        }
        Unavailability::create(['vehicle_id' => $this->v1->id, 'type' => Unavailability::TYPE_MAINTENANCE, 'starts_at' => $this->local('2030-01-20 00:00'), 'ends_at' => $this->local('2030-01-20 12:00'), 'reason' => 'Service', 'created_by' => $this->manager->id]);
        Unavailability::create(['vehicle_id' => $this->v1->id, 'type' => Unavailability::TYPE_OTHER, 'starts_at' => $this->local('2030-01-20 06:00'), 'ends_at' => $this->local('2030-01-20 18:00'), 'reason' => 'Tyres', 'created_by' => $this->manager->id]);

        $this->freeze('2030-01-15 08:04');
        $exec->recordDeparture($this->t1, $this->stopAt($this->t1, 1), $this->manager);
        $this->freeze('2030-01-15 08:10');
        $exec->recordNoShow($this->noShow, $this->manager);
        $this->freeze('2030-01-15 09:20');
        $exec->recordArrival($this->t1, $this->stopAt($this->t1, 3), $this->manager);
        $this->freeze('2030-01-16 10:05');
        $exec->recordDeparture($this->t2, $this->stopAt($this->t2, 1), $this->manager);
        $this->freeze('2030-01-21 09:00');
        $this->t1 = $this->t1->fresh(['stops']);
        $this->t2 = $this->t2->fresh(['stops']);
    }

    private function report(string $report, array $filters = [], ?User $viewer = null): array
    {
        return app(MovementReportService::class)->build($report, $filters + self::RANGE + ['vehicle_type_id' => null, 'vehicle_id' => null, 'driver_id' => null], $viewer ?? $this->manager);
    }

    private function hours(\DateTimeInterface $from, \DateTimeInterface $to): float
    {
        return ($to->getTimestamp() - $from->getTimestamp()) / 3600;
    }

    // ------------------------------------------------------------------ figures against raw rows

    public function test_trips_by_date_and_route_reconcile_with_the_trip_rows(): void
    {
        $data = $this->report(MovementReportService::TRIPS);
        $route = 'A → C ('.__('movement.reports.via', ['stops' => 'B']).')';
        $this->assertSame([
            ['date' => '2030-01-15', 'route' => $route, 'total' => 1, 'completed' => 1, 'in_progress' => 0, 'upcoming' => 0, 'cancelled' => 0],
            ['date' => '2030-01-16', 'route' => $route, 'total' => 1, 'completed' => 0, 'in_progress' => 1, 'upcoming' => 0, 'cancelled' => 0],
            ['date' => '2030-01-17', 'route' => $route, 'total' => 1, 'completed' => 0, 'in_progress' => 0, 'upcoming' => 1, 'cancelled' => 0],
            ['date' => '2030-01-18', 'route' => $route, 'total' => 1, 'completed' => 0, 'in_progress' => 0, 'upcoming' => 0, 'cancelled' => 1],
        ], $data['rows']);
        $raw = Trip::query()->whereNotIn('status', [Trip::STATUS_DRAFT, Trip::STATUS_MERGED])
            ->whereBetween('planned_departure_at', [MovementTime::localDayBoundsUtc('2030-01-14')[0], MovementTime::localDayBoundsUtc('2030-01-20')[1]])->count();
        $this->assertSame($raw, $data['totals']['total']);

        // Local-day bucketing: a trip at 01:30 Amman time (22:30 UTC the day before) counts on the local day.
        $this->freeze('2030-01-10 09:00');
        $this->trip($this->vehicle(10), $this->driver(), '2030-01-19 01:30');
        $this->assertSame('2030-01-19', collect($this->report(MovementReportService::TRIPS)['rows'])->last()['date']);
        // The vehicle filter.
        $this->assertSame([1, 1], [$this->report(MovementReportService::TRIPS, ['vehicle_id' => $this->v1->id])['totals']['completed'], $this->report(MovementReportService::TRIPS, ['vehicle_id' => $this->v1->id])['totals']['upcoming']]);
    }

    public function test_vehicle_utilisation_is_blocked_hours_over_available_hours(): void
    {
        $data = $this->report(MovementReportService::VEHICLES, ['vehicle_type_id' => $this->v1->vehicle_type_id]);
        $rows = collect($data['rows'])->keyBy('vehicle');
        $range = 7 * 24;
        $blocked1 = $this->hours($this->t1->blocked_from, $this->t1->blocked_until);
        $blocked2 = $this->hours($this->t2->blocked_from, $this->t2->blocked_until);

        $one = $rows['FLT-ONE · 11-1111'];
        $this->assertSame(1, $one['trips'], 'only executed trips: T3 is published');
        $this->assertEqualsWithDelta($blocked1, $one['blocked_hours'], 1e-9);
        $this->assertEqualsWithDelta(18.0, $one['unavailable_hours'], 1e-9, 'overlapping windows are merged');
        $this->assertEqualsWithDelta($range - 18, $one['available_hours'], 1e-9);
        $this->assertEqualsWithDelta($blocked1 / ($range - 18), $one['utilisation'], 1e-9);

        $two = $rows['FLT-TWO · 22-2222'];
        $this->assertSame(1, $two['trips'], 'T4 is cancelled');
        $this->assertEqualsWithDelta($blocked2 / $range, $two['utilisation'], 1e-9);
        $this->assertEqualsWithDelta(array_sum(array_column($data['rows'], 'blocked_hours')) / array_sum(array_column($data['rows'], 'available_hours')), $data['totals']['utilisation'], 1e-9);

        // Windows and blocks are clipped to the range: on 20 Jan alone V1 is out 18 of 24 hours and ran no trip.
        $day = collect($this->report(MovementReportService::VEHICLES, ['from' => '2030-01-20', 'to' => '2030-01-20'])['rows'])->firstWhere('vehicle', 'FLT-ONE · 11-1111');
        $this->assertEquals([0, 0, 18.0, 6.0, 0], [$day['trips'], $day['blocked_hours'], $day['unavailable_hours'], $day['available_hours'], $day['utilisation']]);
    }

    public function test_seat_utilisation_and_occupancy_show_no_shows_separately(): void
    {
        $data = $this->report(MovementReportService::SEATS);
        $this->assertSame([$this->t1->reference_no, $this->t2->reference_no], array_column($data['rows'], 'trip'), 'in-progress and completed trips only');
        $row = $data['rows'][0];
        $stops = $this->t1->stops->values();
        $r1 = intdiv($stops[1]->planned_arrival_at->getTimestamp() - $stops[0]->planned_departure_at->getTimestamp(), 60);
        $r2 = intdiv($stops[2]->planned_arrival_at->getTimestamp() - $stops[1]->planned_departure_at->getTimestamp(), 60);

        // Counting bookings (confirmed + no-show, D21): A→B 3 + 2 = 5, B→C 3 + 1 = 4. Without the no-show: 2 and 1.
        $this->assertSame([10, 6, 3], [$row['seats'], $row['passengers'], $row['no_show_passengers']]);
        $this->assertEquals(Booking::query()->where('movement_trip_id', $this->t1->id)->whereIn('status', Booking::COUNTING_STATUSES)->sum('passenger_count'), $row['passengers']);
        $this->assertEqualsWithDelta((5 * $r1 + 4 * $r2) / (10 * ($r1 + $r2)), $row['utilisation'], 1e-9);
        $this->assertEqualsWithDelta((2 * $r1 + 1 * $r2) / (10 * ($r1 + $r2)), $row['utilisation_without_no_shows'], 1e-9);
        $this->assertSame(['A → B', 0.5], [$row['peak_section'], $row['peak_occupancy']]);
        $this->assertEquals([0, 0, 0], [$data['rows'][1]['passengers'], $data['rows'][1]['no_show_passengers'], $data['rows'][1]['utilisation']]);

        $s2 = $this->t2->stops->values();
        $offered2 = 10 * (intdiv($s2[1]->planned_arrival_at->getTimestamp() - $s2[0]->planned_departure_at->getTimestamp(), 60)
            + intdiv($s2[2]->planned_arrival_at->getTimestamp() - $s2[1]->planned_departure_at->getTimestamp(), 60));
        $this->assertEqualsWithDelta((5 * $r1 + 4 * $r2) / (10 * ($r1 + $r2) + $offered2), $data['totals']['utilisation'], 1e-9);
        $this->assertSame([6, 3], [$data['totals']['passengers'], $data['totals']['no_show_passengers']]);
    }

    public function test_driver_workload_counts_trips_hours_and_days(): void
    {
        $data = $this->report(MovementReportService::DRIVERS);
        $rows = collect($data['rows'])->keyBy('driver');
        $this->assertSame(['Alpha Driver', 'Bravo Driver'], $rows->keys()->all());
        $this->assertSame([1, 1, 1.0], [$rows['Alpha Driver']['trips'], $rows['Alpha Driver']['days'], $rows['Alpha Driver']['trips_per_day']]);
        $this->assertEqualsWithDelta($this->hours($this->t1->actual_departure_at, $this->t1->actual_arrival_at), $rows['Alpha Driver']['driving_hours'], 1e-9);
        $this->assertEqualsWithDelta($this->hours($this->t2->actual_departure_at, $this->t2->planned_arrival_at), $rows['Bravo Driver']['driving_hours'], 1e-9, 'in progress: planned arrival');
        $this->assertSame(2, $data['totals']['trips']);
        $this->assertSame([1], array_column($this->report(MovementReportService::DRIVERS, ['driver_id' => $this->d2->id])['rows'], 'trips'));
    }

    public function test_cancellations_by_reason_and_role_reconcile_with_the_raw_rows(): void
    {
        $managerRole = $this->manager->roles->first();
        $role = $managerRole->name_en ?: $managerRole->name;
        app()->setLocale('en');
        $data = $this->report(MovementReportService::CANCELLATIONS);
        $rows = collect($data['rows']);
        $find = fn (string $kind, string $reason) => $rows->first(fn ($r) => $r['kind'] === __('movement.reports.kinds.'.$kind) && $r['reason'] === $reason);

        $this->assertEquals(['count' => 1, 'actor_role' => $role], collect($find('trip', 'Bus broke down'))->only(['count', 'actor_role'])->all());
        $this->assertEquals(['count' => 1, 'actor_role' => $role], collect($find('booking', 'Bus broke down'))->only(['count', 'actor_role'])->all());
        $this->assertSame(1, $find('booking', 'Plans changed')['count']);
        $this->assertSame([1, __('movement.reports.unknown_actor')], [$find('request', __('movement.reports.no_reason'))['count'], $find('request', __('movement.reports.no_reason'))['actor_role']], 'the 12 Jan request is outside the range');

        [$from] = MovementTime::localDayBoundsUtc('2030-01-14');
        [, $until] = MovementTime::localDayBoundsUtc('2030-01-20');
        $raw = Trip::query()->where('status', 'cancelled')->whereBetween('cancelled_at', [$from, $until])->count()
            + Booking::query()->where('status', 'cancelled')->whereBetween('cancelled_at', [$from, $until])->count()
            + MovementRequest::query()->where('status', 'cancelled')->whereBetween('cancelled_at', [$from, $until])->count();
        $this->assertSame($raw, $data['totals']['count']);
        $this->assertSame(4, $raw);

        // A driver filter leaves requests out (they carry no driver).
        $filtered = collect($this->report(MovementReportService::CANCELLATIONS, ['driver_id' => $this->d2->id])['rows']);
        $this->assertSame([__('movement.reports.kinds.trip'), __('movement.reports.kinds.booking')], $filtered->pluck('kind')->all());
    }

    // ------------------------------------------------------------------ screens, CSV, permissions, D7

    public function test_reports_need_movement_reports_view(): void
    {
        foreach ([$this->manager, $this->executive, $this->roleUser('super_admin')] as $user) {
            $this->actingAs($user)->get(route('movement.reports.index'))->assertOk()->assertSee(route('movement.reports.show', 'seats'), false);
            foreach (MovementReportService::REPORTS as $report) {
                $this->actingAs($user)->get(route('movement.reports.show', ['report' => $report] + self::RANGE))->assertOk()->assertSee(__('movement.reports.names.'.$report));
            }
            $this->actingAs($user)->get(route('movement.overview'))->assertSee('href="'.route('movement.reports.index').'"', false);
        }
        foreach ([$this->roleUser('relations_officer'), $this->roleUser('reports_viewer'), $this->driverUser] as $user) {
            $this->actingAs($user)->get(route('movement.reports.index'))->assertForbidden();
            $this->actingAs($user)->get(route('movement.reports.show', 'trips'))->assertForbidden();
            $this->actingAs($user)->get(route('movement.reports.export', 'trips'))->assertForbidden();
            $this->actingAs($user)->get(route('movement.overview'))->assertDontSee('href="'.route('movement.reports.index').'"', false);
        }
        $this->actingAs($this->manager)->get('/dashboard/movement/reports/unknown')->assertNotFound();
    }

    public function test_filters_are_validated_and_default_to_the_last_30_days(): void
    {
        $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => 'trips', 'from' => '2030-01-01', 'to' => '2031-01-02']))->assertSessionHasErrors('to');
        $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => 'trips', 'from' => '2030-01-01', 'to' => '2030-12-31']))->assertOk();
        $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => 'trips', 'from' => '2030-01-10', 'to' => '2030-01-09']))->assertSessionHasErrors('to');
        $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => 'trips', 'from' => '10/01/2030']))->assertSessionHasErrors('from');
        $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => 'trips', 'vehicle_type_id' => 999999]))->assertSessionHasErrors('vehicle_type_id');
        $page = $this->actingAs($this->manager)->get(route('movement.reports.show', 'trips'))->assertOk();
        $this->assertSame('2029-12-23', $page->viewData('filters')['from']);
        $this->assertSame('2030-01-21', $page->viewData('filters')['to']);
    }

    public function test_non_managers_get_d7_labels_and_no_vehicle_or_driver_filters(): void
    {
        app()->setLocale('en');
        foreach (['vehicles', 'drivers'] as $report) {
            $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => $report] + self::RANGE))->assertOk()
                ->assertSee($report === 'vehicles' ? 'FLT-ONE' : 'Alpha Driver');
            $this->actingAs($this->executive)->get(route('movement.reports.show', ['report' => $report] + self::RANGE))->assertOk()
                ->assertDontSee('FLT-ONE')->assertDontSee('11-1111')->assertDontSee('Alpha Driver')->assertDontSee('Bravo Driver')
                ->assertDontSee('name="vehicle_id"', false)->assertDontSee('name="driver_id"', false);
        }
        $this->assertSame(['Driver #1', 'Driver #2'], array_column($this->report(MovementReportService::DRIVERS, [], $this->executive)['rows'], 'driver'));
        $this->assertContains('Bus #1', array_column($this->report(MovementReportService::VEHICLES, [], $this->executive)['rows'], 'vehicle'));
        $this->actingAs($this->executive)->get(route('movement.reports.show', ['report' => 'vehicles', 'vehicle_id' => $this->v1->id] + self::RANGE))->assertSessionHasErrors('vehicle_id');
        $this->actingAs($this->executive)->get(route('movement.reports.show', ['report' => 'drivers', 'driver_id' => $this->d1->id] + self::RANGE))->assertSessionHasErrors('driver_id');
        $csv = $this->actingAs($this->executive)->get(route('movement.reports.export', ['report' => 'drivers'] + self::RANGE))->streamedContent();
        $this->assertStringNotContainsString('Alpha Driver', $csv);
    }

    public function test_csv_export_streams_the_same_rows_and_totals(): void
    {
        app()->setLocale('en');
        $response = $this->actingAs($this->manager)->get(route('movement.reports.export', ['report' => 'trips'] + self::RANGE))->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('movement-trips-2030-01-14-2030-01-20.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)))));
        $this->assertSame(['Date', 'Route', 'Total', 'Completed', 'In progress', 'Upcoming', 'Cancelled'], $lines[0]);
        $this->assertCount(1 + 4 + 1, $lines, 'header, four rows, totals');
        $this->assertSame(['2030-01-15', 'A → C (via B)', '1', '1', '0', '0', '0'], $lines[1]);
        $this->assertSame(['Total', '', '4', '1', '1', '1', '1'], $lines[5]);

        $seats = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($this->actingAs($this->manager)->get(route('movement.reports.export', ['report' => 'seats'] + self::RANGE))->streamedContent(), 3)))));
        $this->assertSame('50.0%', $seats[1][10]);
        $this->assertSame('3', $seats[1][6]);
    }

    public function test_the_walk_in_contact_note_never_appears_in_a_report(): void
    {
        foreach (MovementReportService::REPORTS as $report) {
            $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => $report] + self::RANGE))->assertOk()->assertDontSee(self::NOTE);
            $this->assertStringNotContainsString(self::NOTE, $this->actingAs($this->manager)->get(route('movement.reports.export', ['report' => $report] + self::RANGE))->streamedContent());
        }
    }

    // ------------------------------------------------------------------ hub, redirect, admin overview (§17.1)

    public function test_hub_card_old_url_gone_and_admin_trips_count(): void
    {
        $admin = $this->roleUser('super_admin');
        $this->actingAs($admin)->get(route('role.reports.index'))->assertOk()->assertSee(route('movement.reports.index'), false);
        $this->actingAs($this->roleUser('reports_viewer'))->get(route('role.reports.index'))->assertOk()->assertDontSee(route('movement.reports.index'), false);
        // Phase 10 (D23, Revision 19 item 5): the old report URL's redirect is removed; it returns 404.
        $this->actingAs($this->manager)->get('/dashboard/reports/transport')->assertNotFound();

        $response = $this->actingAs($admin)->get(route('role.super_admin.reports'))->assertOk();
        $this->assertSame(Trip::query()->count(), $response->viewData('reportData')['overview']['trips']);
        $this->assertSame(4, $response->viewData('reportData')['overview']['trips']);
        $response->assertSee(__('app.reports.structure.trips'));
    }

    public function test_format(): void
    {
        $this->assertSame(['—', '', '1,234', '1234', '2.5', '33.3%', '1.50', 'x'], [
            MovementReportService::format(null, 'int'), MovementReportService::format(null, 'int', false), MovementReportService::format(1234, 'int'),
            MovementReportService::format(1234, 'int', false), MovementReportService::format(2.5, 'hours'), MovementReportService::format(1 / 3, 'percent'),
            MovementReportService::format(1.5, 'decimal'), MovementReportService::format('x', 'text'),
        ]);
    }

    // ------------------------------------------------------------------ Phase 11 (Revision 22)

    /** Two requests submitted 15 Jan: approved after 4 h, rejected after 2 h. */
    private function decidedRequests(): void
    {
        foreach ([[MovementRequest::STATUS_APPROVED, 4], [MovementRequest::STATUS_REJECTED, 2]] as [$status, $hours]) {
            $leg = $this->approvedLeg(1, '2030-01-25 12:00');
            MovementRequest::query()->whereKey($leg->movement_request_id)->update([
                'status' => $status, 'submitted_at' => $this->local('2030-01-15 10:00'), 'decided_at' => $this->local('2030-01-15 10:00')->addHours($hours),
            ]);
        }
    }

    private function kpi(array $filters = []): array
    {
        return collect(app(\App\Modules\Movement\Services\MovementKpiService::class)
            ->summary($filters + self::RANGE + ['vehicle_type_id' => null, 'vehicle_id' => null, 'driver_id' => null], $this->manager))
            ->pluck('value', 'key')->all();
    }

    public function test_requests_unavailability_and_merges_reports_reconcile_with_raw_rows(): void
    {
        $this->decidedRequests();
        $requests = $this->report(MovementReportService::REQUESTS);
        $this->assertSame([['month' => '2030-01', 'submitted' => 2, 'pending' => 0, 'approved' => 1, 'rejected' => 1, 'cancelled' => 0, 'avg_decision_hours' => 3.0]], $requests['rows']);
        $this->assertSame(3.0, $requests['totals']['avg_decision_hours']);
        $this->assertSame($requests['rows'], $this->report(MovementReportService::REQUESTS, ['vehicle_id' => $this->v1->id])['rows'], 'requests ignore resource filters');

        $unavailability = $this->report(MovementReportService::UNAVAILABILITY);
        $this->assertCount(2, $unavailability['rows'], 'one row per vehicle and window type');
        $this->assertSame(2, $unavailability['totals']['windows']);
        $this->assertEqualsWithDelta(24.0, $unavailability['totals']['hours_out'], 1e-9);
        $this->assertSame([], $this->report(MovementReportService::UNAVAILABILITY, ['vehicle_id' => $this->v2->id])['rows']);
        $this->assertSame([], $this->report(MovementReportService::UNAVAILABILITY, ['driver_id' => $this->d1->id])['rows'], 'a driver filter leaves vehicles out');

        $merges = $this->report(MovementReportService::MERGES);
        $this->assertSame([], $merges['rows']);
        $this->assertSame(0, $merges['totals']['trips_saved']);
    }

    public function test_indicators_reconcile_with_raw_rows_and_reports(): void
    {
        $this->decidedRequests();
        $k = $this->kpi();
        $tolerance = (int) config('movement.kpi.on_time_tolerance_minutes') * 60;

        $this->assertSame(1.0, $k['k1'], 'T1 left 4 min late and T2 5 min late: both within the tolerance');
        $t1 = $this->t1->fresh();
        $this->assertSame($t1->actual_arrival_at->getTimestamp() <= $t1->planned_arrival_at->getTimestamp() + $tolerance ? 1.0 : 0.0, $k['k2']);

        $seats = $this->report(MovementReportService::SEATS)['totals'];
        $this->assertEqualsWithDelta($seats['no_show_passengers'] / $seats['passengers'], $k['k3'], 1e-9);
        $this->assertSame($seats['utilisation'], $k['k4']);
        $this->assertSame($seats['utilisation_without_no_shows'], $k['k4b']);
        $this->assertSame($this->report(MovementReportService::VEHICLES)['totals']['utilisation'], $k['k5']);
        $drivers = collect($this->report(MovementReportService::DRIVERS)['rows']);
        $this->assertEqualsWithDelta($drivers->sum('driving_hours') / $drivers->count(), $k['k6'], 1e-9);
        $this->assertEqualsWithDelta($drivers->sum('trips') / $drivers->sum('days'), $k['k6b'], 1e-9);

        $this->assertEqualsWithDelta(3.0, $k['k7'], 1e-9);
        $this->assertEqualsWithDelta(3.0, $k['k7b'], 1e-9);
        $this->assertSame([0.5, 0.5, 0.0], [$k['k8a'], $k['k8r'], $k['k8c']]);
        $this->assertNull($k['k8f'], 'no approved request has its last leg in the range');

        $this->assertSame(0.25, $k['k9t'], 'T4 of the four planned trips');
        $bookings = Booking::query()->whereIn('movement_trip_id', [$this->t1->id, $this->t2->id, $this->t3->id, $this->t4->id])->get();
        $this->assertEqualsWithDelta($bookings->where('status', Booking::STATUS_CANCELLED)->count() / $bookings->count(), $k['k9b'], 1e-9);
        $this->assertSame([0, 0, null], [$k['k10'], $k['k10r'], $k['k10h']]);

        // A resource filter leaves the request indicators undefined.
        $filtered = $this->kpi(['vehicle_id' => $this->v1->id]);
        $this->assertNull($filtered['k7']);
        $this->assertNull($filtered['k8a']);
    }

    public function test_indicators_are_null_on_an_empty_range_and_the_page_needs_the_permission(): void
    {
        $empty = $this->kpi(['from' => '2031-01-01', 'to' => '2031-01-07']);
        foreach (['k1', 'k2', 'k3', 'k4', 'k6', 'k7', 'k8a', 'k9t', 'k9b', 'k10h'] as $key) {
            $this->assertNull($empty[$key], $key);
        }
        // K5 (§17.1) is the vehicle report's utilisation total: the active vehicles were available and unused, so 0, not null.
        $vehicles = $this->report(MovementReportService::VEHICLES, ['from' => '2031-01-01', 'to' => '2031-01-07']);
        $this->assertSame($vehicles['totals']['utilisation'], $empty['k5']);
        $this->assertEquals(0, $empty['k5']);
        $this->assertSame(0, $empty['k10']);

        $this->actingAs($this->manager)->get(route('movement.reports.show', ['report' => 'kpi'] + self::RANGE))
            ->assertOk()->assertSee(__('movement.reports.kpi.k1.name'))->assertSee('100.0%');
        $this->actingAs($this->manager)->get(route('movement.reports.export', ['report' => 'kpi'] + self::RANGE))->assertOk();
        $this->actingAs($this->roleUser('relations_officer'))->get(route('movement.reports.show', 'kpi'))->assertForbidden();
    }
}
