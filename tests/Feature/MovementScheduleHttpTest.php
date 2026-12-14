<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Services\BookingService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 7 (plan §16 screens 1, 4, 5, 9; Revision 12): the Overview with its manager panels, vehicle and driver
 * availability, the schedule (list / day / week / month, filters, local-day boundaries, midnight-crossing trips),
 * D7 and Revision 11 visibility, the summary endpoint's from/until window, movement.home, and the removed redirects (404).
 * Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementScheduleHttpTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $manager;
    private User $officer;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
        $this->officer = $this->roleUser('relations_officer');
        $this->other = User::factory()->create(['status' => 'active']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Freeze both clocks: the code uses now() (Carbon) and CarbonImmutable::now(). */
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

    /**
     * A trip over $stops (name => addStop data), departing at $departLocal with $minutes per section, a vehicle with a
     * plate and a named driver; scheduled, then published unless $publish is false.
     */
    private function trip(string $departLocal, int $minutes = 30, array $stops = ['A' => [], 'B' => []], bool $publish = true, array $vehicle = []): Trip
    {
        $trip = $this->trips()->createDraft($this->actor());
        foreach ($stops as $name => $data) {
            $this->trips()->addStop($trip, $this->actor(), $data + ['name' => $name]);
        }
        $trip = $this->timed($trip->fresh(), $departLocal, array_fill(0, count($stops) - 1, $minutes));
        $vehicle = $this->vehicle(10, $vehicle + ['plate_number' => 'PLATE-SECRET-'.uniqid(), 'fleet_number' => 'FLEET-SECRET-'.uniqid()]);
        $trip = $this->trips()->assign($trip, $this->actor(), $vehicle->id, $this->driver(['name' => 'Driver Secret '.uniqid()])->id);
        $trip = $this->trips()->schedule($trip, $this->actor());

        return ($publish ? $this->trips()->publish($trip, $this->actor()) : $trip)->fresh();
    }

    private function schedule(User $user, array $query)
    {
        return $this->actingAs($user)->get(route('movement.schedule', $query))->assertOk();
    }

    /** @return list<int> trip ids in the rendered rows */
    private function ids($response): array
    {
        return $response->viewData('rows')->pluck('id')->sort()->values()->all();
    }

    // ---- entry points and redirects -----------------------------------------------------------------------

    public function test_home_opens_the_overview_and_the_old_pages_are_gone(): void
    {
        $this->actingAs($this->other)->get(route('movement.home'))->assertRedirect('/dashboard/movement/overview');
        // Phase 10 (D23, Revision 19 item 5): the fleet-overview and minimal-list redirects are removed.
        $this->actingAs($this->other)->get('/dashboard/movement/fleet-overview')->assertNotFound();
        $this->actingAs($this->other)->get('/dashboard/movement/published-trips')->assertNotFound();
        $this->actingAs($this->other)->get(route('movement.overview'))->assertOk()->assertSee(__('movement.nav.overview'))->assertSee(__('movement.nav.schedule'));
    }

    // ---- policy per screen ----------------------------------------------------------------------------------

    public function test_every_screen_is_open_to_active_users_only(): void
    {
        $inactive = User::factory()->create(['status' => 'inactive']);
        $names = ['movement.overview', 'movement.schedule', 'movement.availability.vehicles', 'movement.availability.drivers'];
        foreach ($names as $name) {
            $this->get(route($name))->assertRedirect(route('login')); // guests first: actingAs() persists
        }
        foreach ($names as $name) {
            $this->actingAs($inactive)->get(route($name))->assertForbidden();
            foreach ([$this->other, $this->officer, $this->manager] as $user) {
                $this->actingAs($user)->get(route($name))->assertOk();
            }
        }
    }

    public function test_manager_panels_follow_their_permissions(): void
    {
        $trip = $this->trip('2030-01-15 09:00');
        $trip->driver->update(['licence_expires_on' => '2030-01-01']); // flagged conflict and an expired licence
        $this->approvedLeg(3, '2030-01-16 12:00', 'Amman', 'Irbid', MovementRequest::STATUS_SUBMITTED);
        $this->freeze('2030-01-15 07:00');

        $public = $this->actingAs($this->other)->get(route('movement.overview'))->assertOk();
        foreach (['todayTrips', 'conflicts', 'pendingRequests', 'licences'] as $panel) {
            $this->assertNull($public->viewData($panel), $panel);
        }
        $public->assertDontSee('data-panel', false)->assertDontSee($trip->driver->name)->assertDontSee($trip->vehicle->fleet_number);

        $manager = $this->actingAs($this->manager)->get(route('movement.overview'))->assertOk();
        $this->assertSame([$trip->id], $manager->viewData('todayTrips')->pluck('id')->all());
        $this->assertSame([$trip->id], $manager->viewData('conflicts')->pluck('trip.id')->all());
        $this->assertSame(1, $manager->viewData('pendingRequests')['count']);
        $this->assertSame([$trip->driver_id], $manager->viewData('licences')->pluck('id')->all());

        // One permission each (Revision 12 item 7).
        $planner = User::factory()->create(['status' => 'active']);
        $planner->givePermissionTo('movement.trips.plan');
        $page = $this->actingAs($planner->fresh())->get(route('movement.overview'))->assertOk();
        $this->assertNotNull($page->viewData('todayTrips'));
        $this->assertNotNull($page->viewData('conflicts'));
        $this->assertNull($page->viewData('pendingRequests'));
        $this->assertNull($page->viewData('licences'));

        $reviewer = User::factory()->create(['status' => 'active']);
        $reviewer->givePermissionTo('movement.requests.review');
        $page = $this->actingAs($reviewer->fresh())->get(route('movement.overview'))->assertOk();
        $this->assertSame([null, null, 1, null], [$page->viewData('todayTrips'), $page->viewData('conflicts'), $page->viewData('pendingRequests')['count'], $page->viewData('licences')]);

        $details = User::factory()->create(['status' => 'active']);
        $details->givePermissionTo('movement.drivers.view_details');
        $page = $this->actingAs($details->fresh())->get(route('movement.overview'))->assertOk();
        $this->assertNull($page->viewData('todayTrips'));
        $this->assertNotNull($page->viewData('licences'));
    }

    public function test_vehicle_and_driver_availability_details_need_their_permissions(): void
    {
        $trip = $this->trip('2030-01-15 09:00');
        $window = ['from' => '2030-01-15 08:00', 'until' => '2030-01-15 12:00'];

        $public = $this->actingAs($this->officer)->get(route('movement.availability.vehicles', $window))->assertOk();
        $this->assertNull($public->viewData('details'));
        $public->assertDontSee($trip->vehicle->fleet_number)->assertDontSee($trip->vehicle->plate_number);
        $this->assertSame([0, 1], [$public->viewData('types')->first()['free'], $public->viewData('types')->first()['total']], 'The only vehicle is on the trip.');

        $manager = $this->actingAs($this->manager)->get(route('movement.availability.vehicles', $window))->assertOk();
        $this->assertSame([$trip->vehicle_id], $manager->viewData('details')->pluck('vehicle.id')->all());
        $manager->assertSee($trip->vehicle->fleet_number)->assertSee($trip->reference_no);

        $drivers = $this->actingAs($this->officer)->get(route('movement.availability.drivers', $window))->assertOk();
        $this->assertNull($drivers->viewData('details'));
        $this->assertSame(['active' => 1, 'free' => 0, 'assigned' => 1], array_intersect_key($drivers->viewData('counts'), array_flip(['active', 'free', 'assigned'])));
        $drivers->assertDontSee($trip->driver->name);

        $details = User::factory()->create(['status' => 'active']);
        $details->givePermissionTo('movement.drivers.view_details');
        $page = $this->actingAs($details->fresh())->get(route('movement.availability.drivers', $window))->assertOk();
        $page->assertSee($trip->driver->name)->assertSee($trip->reference_no);
        $this->assertSame('trip', $page->viewData('details')->first()['items'][0]['kind']);

        // Filters and the window rules.
        $van = VehicleType::create(['code' => 'test_van', 'name_ar' => 'فان', 'name_en' => 'Van', 'size_class' => 'medium']);
        $this->vehicle(14, ['vehicle_type_id' => $van->id]);
        $byType = $this->actingAs($this->manager)->get(route('movement.availability.vehicles', $window + ['vehicle_type_id' => $van->id]))->assertOk();
        $this->assertSame([$van->id], $byType->viewData('types')->pluck('type_id')->all());
        $this->assertCount(1, $byType->viewData('details'));
        $this->assertSame(0, $this->actingAs($this->manager)->get(route('movement.availability.vehicles', $window + ['min_capacity' => 20]))->viewData('types')->sum('free_with_capacity'));
        $this->actingAs($this->officer)->get(route('movement.availability.vehicles', ['from' => '2030-01-15 12:00', 'until' => '2030-01-15 08:00']))->assertSessionHasErrors('until');
        $this->actingAs($this->officer)->get(route('movement.availability.vehicles', ['from' => '2030-01-01 00:00', 'until' => '2030-03-01 00:00']))->assertSessionHasErrors('until');
    }

    public function test_summary_endpoint_accepts_a_from_until_window_and_keeps_the_phase_4_form(): void
    {
        $this->trip('2030-01-15 09:00');
        $busy = $this->actingAs($this->other)->getJson(route('movement.availability.summary', ['from' => '2030-01-15 09:00', 'until' => '2030-01-15 10:00']))->assertOk();
        $this->assertFalse($busy->json('indicative'));
        $this->assertSame(0, $busy->json('types.0.free'));
        $this->assertSame(0, $busy->json('drivers.free'));
        $this->assertSame(1, $this->actingAs($this->other)->getJson(route('movement.availability.summary', ['from' => '2030-01-16 09:00', 'until' => '2030-01-16 10:00']))->json('types.0.free'));

        $this->actingAs($this->other)->getJson(route('movement.availability.summary', ['required_arrival_at' => '2030-01-16 12:00']))->assertOk()->assertJsonPath('indicative', true);
        $this->actingAs($this->other)->getJson(route('movement.availability.summary', ['from' => '2030-01-16 09:00']))->assertStatus(422);
        $this->actingAs($this->other)->getJson(route('movement.availability.summary'))->assertStatus(422);
        $this->assertStringNotContainsString('FLEET-SECRET', $busy->getContent());
    }

    // ---- schedule: visibility (Revision 11, Revision 12 item 3) ---------------------------------------------

    public function test_schedule_visibility_for_a_booker_a_non_booker_and_a_planner(): void
    {
        $published = $this->trip('2030-01-15 08:00');
        $scheduled = $this->trip('2030-01-15 10:00', 30, ['A' => [], 'B' => []], false);
        $leg = $this->approvedLeg(2, '2030-01-15 12:00');
        $this->trips()->allocateRequestLeg($leg, $scheduled, $this->stopAt($scheduled, 1), $this->stopAt($scheduled, 2), 2, $this->actor());
        $booker = $leg->request->requester;
        $draft = $this->timed($this->tripWithStops(['X', 'Y'], 5), '2030-01-15 12:00', [30]);
        $range = ['from_date' => '2030-01-15', 'to_date' => '2030-01-15'];

        $this->assertSame([$published->id], $this->ids($this->schedule($this->other, $range)), 'Non-booker: published only.');
        $this->assertSame([$published->id], $this->ids($this->schedule($this->other, $range + ['status' => 'all'])), 'The status filter is for planners only.');
        $page = $this->schedule($booker, $range);
        $this->assertSame([$published->id, $scheduled->id], $this->ids($page), 'Booker: also their scheduled trip.');
        $page->assertSee(__('movement.trip_statuses.scheduled'));

        $this->assertSame([$published->id], $this->ids($this->schedule($this->manager, $range)), 'Planner default: like everyone.');
        $this->assertSame([$published->id, $scheduled->id, $draft->id], $this->ids($this->schedule($this->manager, $range + ['status' => 'all'])));
        $this->assertSame([$draft->id], $this->ids($this->schedule($this->manager, $range + ['status' => 'draft'])));

        // Ended trips drop out of the booker's view.
        $this->trips()->cancel($scheduled, $this->actor(), 'Postponed');
        $this->assertSame([$published->id], $this->ids($this->schedule($booker, $range)));
    }

    // ---- schedule: filters (Revision 12 item 4) ---------------------------------------------------------------

    public function test_schedule_filters(): void
    {
        $amman = Location::create(['name_ar' => 'عمان', 'name_en' => 'Amman', 'is_active' => true]);
        $salt = Location::create(['name_ar' => 'السلط', 'name_en' => 'Salt', 'is_active' => true]);
        $irbid = Location::create(['name_ar' => 'إربد', 'name_en' => 'Irbid', 'is_active' => true]);
        $van = VehicleType::create(['code' => 'test_van', 'name_ar' => 'فان', 'name_en' => 'Van', 'size_class' => 'medium']);

        $north = $this->trip('2030-01-15 08:00', 30, ['A' => ['location_id' => $amman->id], 'B' => ['location_id' => $salt->id], 'C' => ['location_id' => $irbid->id]]);
        $south = $this->trip('2030-01-15 21:00', 30, ['A' => ['location_id' => $irbid->id], 'B' => ['location_id' => $amman->id]], true, ['vehicle_type_id' => $van->id]);
        $custom = $this->trip('2030-01-15 14:00', 30, ['Zarqa University Gate' => [], 'Mafraq' => []]);
        app(BookingService::class)->join($north, $this->officer, ['pickup_stop_id' => $this->stopAt($north, 1)->id, 'dropoff_stop_id' => $this->stopAt($north, 3)->id, 'passenger_count' => 6]);
        $q = fn (array $filters) => $this->ids($this->schedule($this->other, ['from_date' => '2030-01-15', 'to_date' => '2030-01-15'] + $filters));

        $this->assertSame([$north->id, $south->id, $custom->id], $q([]));
        $this->assertSame([$north->id], $q(['from_location_id' => $amman->id, 'to_location_id' => $irbid->id]), 'From before to.');
        $this->assertSame([$south->id], $q(['from_location_id' => $irbid->id, 'to_location_id' => $amman->id]));
        $this->assertSame([$north->id, $south->id], $q(['from_location_id' => $amman->id]), 'A pickup at Amman.');
        $this->assertSame([$north->id], $q(['via_location_id' => $salt->id]));
        $this->assertSame([$custom->id], $q(['stop_name' => 'university']), 'Free-text stop names match.');
        $this->assertSame([$custom->id], $q(['stop_name' => 'mafraq', 'time_from' => '13:00']), 'Filters combine.');
        $this->assertSame([], $q(['stop_name' => 'mafraq', 'via_location_id' => $salt->id]));
        $this->assertSame([], $q(['stop_name' => '%']), 'LIKE wildcards are literal.');
        $this->assertSame([$south->id], $q(['vehicle_type_id' => $van->id]));
        $this->assertSame([$south->id, $custom->id], $q(['min_free' => 5]), 'north has 4 free seats on its busiest span.');
        $this->assertSame([$south->id], $q(['time_from' => '20:00']));
        $this->assertSame([$north->id, $custom->id], $q(['time_from' => '07:00', 'time_to' => '15:00']));

        $this->actingAs($this->other)->get(route('movement.schedule', ['from_date' => '2030-01-20', 'to_date' => '2030-01-10']))->assertSessionHasErrors('to_date');
        $this->actingAs($this->other)->get(route('movement.schedule', ['from_date' => '2030-01-01', 'to_date' => '2030-06-01']))->assertSessionHasErrors('to_date');
        $this->actingAs($this->other)->get(route('movement.schedule', ['time_from' => '8am']))->assertSessionHasErrors('time_from');
    }

    // ---- schedule: views, local boundaries, midnight crossing (§9.5, Revision 12 items 8–10) ------------------

    public function test_day_view_one_row_per_trip_and_a_midnight_crossing_trip_on_both_days(): void
    {
        $late = $this->trip('2030-01-15 23:30', 60); // arrives after local midnight
        $morning = $this->trip('2030-01-16 08:00');

        $day15 = $this->schedule($this->other, ['view' => 'day', 'date' => '2030-01-15']);
        $this->assertSame([$late->id], collect($day15->viewData('byDay')['2030-01-15'])->pluck('id')->all());
        $row = $day15->viewData('byDay')['2030-01-15'][0];
        $this->assertTrue($row['continues_after']);
        $this->assertEqualsWithDelta(97.92, $row['start_pct'], 0.01, '23:30 is 97.9 % of the local day.');
        $day15->assertSee('2030-01-15 23:30')->assertSee(__('movement.schedule.crosses_midnight'));

        $day16 = $this->schedule($this->other, ['view' => 'day', 'date' => '2030-01-16']);
        $this->assertSame([$late->id, $morning->id], collect($day16->viewData('byDay')['2030-01-16'])->pluck('id')->all());
        $this->assertTrue($day16->viewData('byDay')['2030-01-16'][0]['continues_before']);
        $this->assertSame(0.0, (float) $day16->viewData('byDay')['2030-01-16'][0]['start_pct'], 'Cut at midnight.');
        $day16->assertSee('2030-01-15 23:30', false);

        // D7: one row per trip, even for two trips on the same vehicle; no vehicle, plate or driver.
        $day16->assertDontSee('FLEET-SECRET')->assertDontSee('PLATE-SECRET')->assertDontSee('Driver Secret');
        $this->assertSame(2, substr_count($day16->getContent(), 'data-day-row='));
    }

    public function test_week_view_runs_sunday_to_saturday_and_shows_crossing_trips_on_both_days(): void
    {
        $saturdayNight = $this->trip('2030-01-19 23:30', 60); // Saturday → Sunday 20th
        $tuesday = $this->trip('2030-01-15 08:00');
        $nextSunday = $this->trip('2030-01-20 08:00');

        $week = $this->schedule($this->other, ['view' => 'week', 'date' => '2030-01-15']);
        $this->assertSame(['2030-01-13', '2030-01-14', '2030-01-15', '2030-01-16', '2030-01-17', '2030-01-18', '2030-01-19'], $week->viewData('days'));
        $this->assertSame([$tuesday->id], collect($week->viewData('byDay')['2030-01-15'])->pluck('id')->all());
        $this->assertSame([$saturdayNight->id], collect($week->viewData('byDay')['2030-01-19'])->pluck('id')->all());
        $this->assertNotContains($nextSunday->id, $this->ids($week), 'Sunday the 20th starts the next week.');

        $next = $this->schedule($this->other, ['view' => 'week', 'date' => '2030-01-20']);
        $this->assertSame('2030-01-20', $next->viewData('days')[0]);
        $this->assertSame([$saturdayNight->id, $nextSunday->id], collect($next->viewData('byDay')['2030-01-20'])->pluck('id')->all(), 'The crossing trip also appears on Sunday.');
        $next->assertSee(route('movement.schedule', ['view' => 'week', 'date' => '2030-01-13'])); // previous week (escaped like the page)
    }

    public function test_month_view_covers_whole_weeks_and_collapses_busy_days(): void
    {
        $first = $this->trip('2030-01-01 08:00');
        $last = $this->trip('2030-01-31 23:30', 60); // into February 1st
        $trailing = $this->trip('2030-02-02 08:00'); // Saturday of the grid's last week
        $outside = $this->trip('2030-02-03 08:00');
        $busy = collect(range(0, 4))->map(fn ($i) => $this->trip(sprintf('2030-01-10 %02d:00', 6 + 2 * $i)));

        $month = $this->schedule($this->other, ['view' => 'month', 'date' => '2030-01-15']);
        $days = $month->viewData('days');
        $this->assertSame(['2029-12-30', '2030-02-02'], [$days[0], end($days)], 'Sunday before the 1st to Saturday after the 31st.');
        $this->assertSame(0, count($days) % 7);
        $this->assertContains($first->id, collect($month->viewData('byDay')['2030-01-01'])->pluck('id')->all());
        $this->assertContains($last->id, collect($month->viewData('byDay')['2030-01-31'])->pluck('id')->all());
        $this->assertContains($last->id, collect($month->viewData('byDay')['2030-02-01'])->pluck('id')->all(), 'Midnight-crossing trip on both days.');
        $this->assertContains($trailing->id, $this->ids($month));
        $this->assertNotContains($outside->id, $this->ids($month));

        $this->assertCount(5, $month->viewData('byDay')['2030-01-10']);
        $month->assertSee('data-more="2"', false)->assertSee(__('movement.schedule.more', ['count' => 2]));
        $month->assertSee(route('movement.schedule', ['view' => 'day', 'date' => '2030-01-10']));
        $this->assertCount(5, $busy);
    }

    public function test_list_view_defaults_to_today_plus_seven_days_in_local_time(): void
    {
        $this->freeze('2030-01-15 00:30'); // 2030-01-14 21:30 UTC: the local date is already the 15th
        $todayTrip = $this->trip('2030-01-15 09:00');
        $inRange = $this->trip('2030-01-22 09:00');
        $outOfRange = $this->trip('2030-01-23 09:00');

        $list = $this->actingAs($this->other)->get(route('movement.schedule'))->assertOk();
        $this->assertSame('2030-01-15', $list->viewData('days')[0]);
        $this->assertSame([$todayTrip->id, $inRange->id], $this->ids($list));
        $this->assertNotContains($outOfRange->id, $this->ids($list));
        $list->assertSee('movement-schedule.js', false)->assertSee('data-schedule-list', false);
    }
}
