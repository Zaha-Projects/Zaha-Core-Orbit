<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Support\MovementPermission as P;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Route planner over HTTP (plan §16 screen 8, §14.3 planning/assignment/scheduling/cancellation rows, Revision 6).
 * Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementTripHttpTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function user(?string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['status' => 'active']);
        if ($role) {
            $user->assignRole($role);
        }

        return $user->fresh();
    }

    private function withPermission(string $permission): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    /** A draft trip from an approved leg (stops Amman → Irbid), seats 10, with one 3-passenger request booking. */
    private function plannedTrip(): array
    {
        $leg = $this->approvedLeg(5, '2030-01-15 10:00');
        $trip = $this->trips()->createDraft($this->actor(), $leg);
        $trip = $this->trips()->setSeatCapacity($trip, $this->actor(), 10);
        $booking = $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 2), 3, $this->actor());

        return [$trip->fresh(), $leg, $booking];
    }

    /** Every trip route with a request that the manager may send. @return array<string, array{0: string, 1: string, 2: array}> */
    private function routes(Trip $trip, Booking $booking, Trip $other): array
    {
        $stop = $this->stopAt($trip, 1);

        return [
            'index' => ['GET', route('movement.trips.index'), []],
            'show' => ['GET', route('movement.trips.show', $trip), []],
            'store' => ['POST', route('movement.trips.store'), []],
            'stops.store' => ['POST', route('movement.trips.stops.store', $trip), ['name' => 'Zarqa', 'allows_pickup' => 1, 'allows_drop_off' => 1]],
            'stops.update' => ['PUT', route('movement.trips.stops.update', [$trip, $stop]), ['name' => 'Amman centre', 'allows_pickup' => 1, 'allows_drop_off' => 0]],
            'stops.destroy' => ['DELETE', route('movement.trips.stops.destroy', [$trip, $stop]), []],
            'stops.reorder' => ['PUT', route('movement.trips.stops.reorder', $trip), ['order' => $trip->stops()->pluck('id')->all()]],
            'timetable' => ['PUT', route('movement.trips.timetable', $trip), ['running' => [$this->stopAt($trip, 2)->id => 60], 'anchor_type' => 'depart_at', 'anchor_at' => '2030-01-15 08:00']],
            'seats' => ['PUT', route('movement.trips.seats', $trip), ['seat_capacity' => 8]],
            'assign' => ['PUT', route('movement.trips.assign', $trip), ['vehicle_id' => '', 'driver_id' => '']],
            'pair' => ['POST', route('movement.trips.pair', $trip), ['paired_trip_id' => $other->id, 'vehicle_waits_between' => 1]],
            'unpair' => ['DELETE', route('movement.trips.unpair', $trip), []],
            'allocations.store' => ['POST', route('movement.trips.allocations.store', $trip), ['request_leg_id' => $booking->request_leg_id, 'pickup_stop_id' => $stop->id, 'dropoff_stop_id' => $this->stopAt($trip, 2)->id, 'passenger_count' => 1]],
            'allocations.release' => ['POST', route('movement.trips.allocations.release', [$trip, $booking]), ['passengers' => 1]],
            'allocations.move' => ['POST', route('movement.trips.allocations.move', [$trip, $booking]), ['to_trip_id' => $other->id, 'pickup_stop_id' => $this->stopAt($other, 1)->id, 'dropoff_stop_id' => $this->stopAt($other, 2)->id, 'passenger_count' => 1]],
            'schedule' => ['POST', route('movement.trips.schedule', $trip), []],
            'unschedule' => ['POST', route('movement.trips.unschedule', $trip), []],
            'cancel' => ['POST', route('movement.trips.cancel', $trip), ['reason' => 'Event postponed']],
        ];
    }

    // ---- §14.3 authorization ----------------------------------------------------------------------------------

    public function test_only_trip_planners_reach_any_trip_route(): void
    {
        $this->get(route('movement.trips.index'))->assertRedirect(); // guests: the auth group

        [$trip, , $booking] = $this->plannedTrip();
        $other = $this->tripWithStops(['A', 'B'], 10);
        $routes = $this->routes($trip, $booking, $other);

        $denied = ['relations_officer', 'supervisor', 'movement_driver', null];
        foreach ($denied as $role) {
            $user = $this->user($role);
            foreach ($routes as $name => [$method, $url, $data]) {
                $this->actingAs($user)->call($method, $url, $data)->assertStatus(403);
            }
        }
        $this->actingAs($this->user('movement_manager', ['status' => 'inactive']))->get(route('movement.trips.index'))->assertStatus(403);
        $this->assertSame(Trip::STATUS_DRAFT, $trip->fresh()->status);
        $this->assertSame(3, $booking->fresh()->passenger_count);

        foreach (['movement_manager', 'super_admin'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('movement.trips.index'))->assertOk();
            $this->actingAs($user)->get(route('movement.trips.show', $trip))->assertOk();
        }
    }

    public function test_every_write_action_is_allowed_for_the_manager(): void
    {
        $manager = $this->user('movement_manager');

        foreach (array_keys($this->routes(...$this->freshRouteSet())) as $name) {
            if (in_array($name, ['index', 'show'], true)) {
                continue;
            }
            [$trip, $booking, $other] = $this->freshRouteSet();
            [$method, $url, $data] = $this->routes($trip, $booking, $other)[$name];
            if ($name === 'unschedule') {
                $trip = $this->schedulable($trip);
                $this->trips()->schedule($trip, $this->actor());
            }
            if ($name === 'unpair') {
                $this->trips()->pair($trip, $other, $this->actor(), false);
            }
            if ($name === 'schedule') {
                $trip = $this->schedulable($trip);
            }
            if ($name === 'stops.destroy') { // a stop no booking uses (§11.4)
                $spare = $this->trips()->addStop($trip, $this->actor(), ['name' => 'Spare']);
                $url = route('movement.trips.stops.destroy', [$trip, $spare]);
            }
            $response = $this->actingAs($manager)->call($method, $url, $data);
            $response->assertStatus(302);
            $response->assertSessionHasNoErrors();
        }
    }

    /** @return array{0: Trip, 1: Booking, 2: Trip} */
    private function freshRouteSet(): array
    {
        [$trip, , $booking] = $this->plannedTrip();

        return [$trip, $booking, $this->tripWithStops(['A', 'B'], 10)];
    }

    private function schedulable(Trip $trip): Trip
    {
        $trip = $this->timed($trip, '2030-01-15 08:00', [60]);

        return $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $this->driver()->id);
    }

    public function test_permissions_split_planning_scheduling_and_cancelling(): void
    {
        [$trip] = $this->plannedTrip();
        $trip = $this->schedulable($trip);

        $publisher = $this->withPermission(P::TRIPS_PUBLISH);
        $this->actingAs($publisher)->get(route('movement.trips.show', $trip))->assertOk();
        $this->actingAs($publisher)->put(route('movement.trips.seats', $trip), ['seat_capacity' => 5])->assertStatus(403);
        $this->actingAs($publisher)->post(route('movement.trips.cancel', $trip), ['reason' => 'x'])->assertStatus(403);
        $this->actingAs($publisher)->post(route('movement.trips.schedule', $trip))->assertRedirect(route('movement.trips.show', $trip));
        $this->assertSame(Trip::STATUS_SCHEDULED, $trip->fresh()->status);

        $canceller = $this->withPermission(P::TRIPS_CANCEL);
        $this->actingAs($canceller)->post(route('movement.trips.unschedule', $trip))->assertStatus(403);
        $this->actingAs($canceller)->post(route('movement.trips.store'))->assertStatus(403);
        $this->actingAs($canceller)->post(route('movement.trips.cancel', $trip), ['reason' => 'Weather'])->assertRedirect(route('movement.trips.show', $trip));
        $this->assertSame(Trip::STATUS_CANCELLED, $trip->fresh()->status);

        $planner = $this->withPermission(P::TRIPS_PLAN);
        $this->actingAs($planner)->post(route('movement.trips.store'))->assertStatus(302);
        $draft = Trip::query()->latest('id')->first();
        $this->actingAs($planner)->post(route('movement.trips.schedule', $draft))->assertStatus(403);
    }

    public function test_sidebar_shows_trips_to_planners_only_and_approved_requests_offer_plan_trip(): void
    {
        $leg = $this->approvedLeg(4, '2030-01-15 10:00');
        $manager = $this->user('movement_manager');

        $page = $this->actingAs($manager)->get(route('movement.requests.show', $leg->movement_request_id))->assertOk();
        $page->assertSee('href="'.route('movement.trips.index').'"', false); // sidebar item
        $page->assertSee(__('movement.trips.plan_trip'));
        $page->assertSee('name="request_leg_id" value="'.$leg->id.'"', false);

        $this->actingAs($manager)->post(route('movement.trips.store'), ['request_leg_id' => $leg->id])->assertRedirect();
        $trip = Trip::query()->latest('id')->first();
        $this->assertSame(['Amman', 'Irbid'], $trip->stops()->pluck('name')->all());

        $officer = $this->user('relations_officer');
        $this->actingAs($officer)->get(route('movement.requests.index'))->assertOk()->assertDontSee('href="'.route('movement.trips.index').'"', false);
    }

    // ---- Form Request validation ------------------------------------------------------------------------------

    public function test_form_requests_reject_invalid_input_and_change_nothing(): void
    {
        [$trip, $leg, $booking] = $this->plannedTrip();
        $manager = $this->user('movement_manager');
        $before = [$trip->fresh()->toArray(), $trip->stops()->count(), $booking->fresh()->passenger_count];
        $as = fn () => $this->actingAs($manager)->from(route('movement.trips.show', $trip));

        $as()->post(route('movement.trips.store'), ['request_leg_id' => 999999])->assertSessionHasErrors('request_leg_id');
        $as()->post(route('movement.trips.stops.store', $trip), ['allows_pickup' => 1, 'allows_drop_off' => 1])->assertSessionHasErrors('name');
        $as()->post(route('movement.trips.stops.store', $trip), ['name' => 'X', 'maps_url' => 'not a url', 'allows_pickup' => 1, 'allows_drop_off' => 1, 'running_minutes' => 0])->assertSessionHasErrors(['maps_url', 'running_minutes']);
        $as()->put(route('movement.trips.stops.update', [$trip, $this->stopAt($trip, 1)]), ['name' => '', 'allows_pickup' => 'maybe', 'allows_drop_off' => 1])->assertSessionHasErrors(['name', 'allows_pickup']);
        $as()->put(route('movement.trips.stops.reorder', $trip), ['order' => [1]])->assertSessionHasErrors('order');
        $as()->put(route('movement.trips.timetable', $trip), ['anchor_type' => 'whenever'])->assertSessionHasErrors('anchor_type');
        $as()->put(route('movement.trips.timetable', $trip), ['anchor_type' => 'depart_at', 'anchor_at' => '15/01/2030'])->assertSessionHasErrors('anchor_at');
        $as()->put(route('movement.trips.timetable', $trip), ['anchor_type' => 'arrive_by', 'anchor_at' => '2030-01-15 09:00'])->assertSessionHasErrors('anchor_stop_id');
        $as()->put(route('movement.trips.seats', $trip), ['seat_capacity' => 0])->assertSessionHasErrors('seat_capacity');
        $as()->put(route('movement.trips.assign', $trip), ['vehicle_id' => 999999, 'driver_id' => 999999])->assertSessionHasErrors(['vehicle_id', 'driver_id']);
        $as()->post(route('movement.trips.pair', $trip), ['paired_trip_id' => $trip->id, 'vehicle_waits_between' => 1])->assertSessionHasErrors('paired_trip_id');
        $as()->post(route('movement.trips.allocations.store', $trip), ['request_leg_id' => $leg->id, 'pickup_stop_id' => 1, 'dropoff_stop_id' => 1])->assertSessionHasErrors(['dropoff_stop_id', 'passenger_count']);
        $as()->post(route('movement.trips.allocations.release', [$trip, $booking]), ['passengers' => 0])->assertSessionHasErrors('passengers');
        $as()->post(route('movement.trips.allocations.move', [$trip, $booking]), ['to_trip_id' => $trip->id, 'passenger_count' => 1])->assertSessionHasErrors(['to_trip_id', 'pickup_stop_id', 'dropoff_stop_id']);
        $as()->post(route('movement.trips.cancel', $trip), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->assertSame($before, [$trip->fresh()->toArray(), $trip->stops()->count(), $booking->fresh()->passenger_count]);
    }

    public function test_service_refusals_come_back_as_errors_on_the_planner(): void
    {
        [$trip, , $booking] = $this->plannedTrip();
        $manager = $this->user('movement_manager');

        // The stop is used by a booking (§11.4).
        $this->actingAs($manager)->delete(route('movement.trips.stops.destroy', [$trip, $this->stopAt($trip, 1)]))
            ->assertRedirect(route('movement.trips.show', $trip))->assertSessionHasErrors('trip');
        // Scheduling a trip with conflicts is refused (§13.5).
        $this->actingAs($manager)->post(route('movement.trips.schedule', $trip))->assertSessionHasErrors('trip');
        // Unscheduling a draft is not a Phase 5 transition.
        $this->actingAs($manager)->post(route('movement.trips.unschedule', $trip))->assertSessionHasErrors('trip');
        // A stop or booking of another trip is not found through this trip.
        $other = $this->tripWithStops(['A', 'B'], 10);
        $this->actingAs($manager)->put(route('movement.trips.stops.update', [$trip, $this->stopAt($other, 1)]), ['name' => 'X', 'allows_pickup' => 1, 'allows_drop_off' => 1])->assertNotFound();
        $this->actingAs($manager)->post(route('movement.trips.allocations.release', [$other, $booking]))->assertNotFound();

        $this->assertSame([Trip::STATUS_DRAFT, 2, 3], [$trip->fresh()->status, $trip->stops()->count(), $booking->fresh()->passenger_count]);
    }

    // ---- transitions (Revision 6: draft → scheduled, scheduled → draft, draft/scheduled → cancelled) -------------

    public function test_each_phase_5_transition_over_http(): void
    {
        $manager = $this->user('movement_manager');
        [$trip] = $this->plannedTrip();
        $trip = $this->schedulable($trip);

        $this->actingAs($manager)->post(route('movement.trips.schedule', $trip))->assertSessionHas('success', __('movement.trips.flash.scheduled'));
        $this->assertSame(Trip::STATUS_SCHEDULED, $trip->fresh()->status);

        $this->actingAs($manager)->post(route('movement.trips.unschedule', $trip))->assertSessionHas('success', __('movement.trips.flash.unscheduled'));
        $this->assertSame(Trip::STATUS_DRAFT, $trip->fresh()->status);

        $this->actingAs($manager)->post(route('movement.trips.cancel', $trip), ['reason' => 'Event postponed'])->assertSessionHas('success', __('movement.trips.flash.cancelled'));
        $this->assertSame([Trip::STATUS_CANCELLED, 'Event postponed', $manager->id], [$trip->fresh()->status, $trip->fresh()->cancellation_reason, $trip->fresh()->cancelled_by]);

        [$scheduled] = $this->plannedTrip();
        $scheduled = $this->schedulable($scheduled);
        $this->trips()->schedule($scheduled, $this->actor());
        $this->actingAs($manager)->post(route('movement.trips.cancel', $scheduled), ['reason' => 'Bus broke down'])->assertSessionHasNoErrors();
        $this->assertSame(Trip::STATUS_CANCELLED, $scheduled->fresh()->status);

        // A cancelled trip cannot be scheduled again, and its page is read-only.
        $this->actingAs($manager)->post(route('movement.trips.schedule', $trip))->assertSessionHasErrors('trip');
        $this->actingAs($manager)->get(route('movement.trips.show', $trip))->assertOk()->assertSee(__('movement.trips.read_only'))->assertDontSee(route('movement.trips.stops.store', $trip), false);
    }

    public function test_planner_actions_change_the_trip(): void
    {
        $manager = $this->user('movement_manager');
        [$trip, $leg, $booking] = $this->plannedTrip();
        $show = route('movement.trips.show', $trip);

        $this->actingAs($manager)->post(route('movement.trips.stops.store', $trip), ['name' => 'Jerash', 'allows_pickup' => 1, 'allows_drop_off' => 0, 'position' => 2, 'running_minutes' => 30, 'distance_km' => '42.5', 'next_running_minutes' => 25])->assertRedirect($show);
        $jerash = $this->stopAt($trip, 2);
        $this->assertSame(['Jerash', true, false, 1800, 42500], [$jerash->name, $jerash->allows_pickup, $jerash->allows_drop_off, $jerash->running_seconds_from_previous, $jerash->distance_m_from_previous]);

        $this->actingAs($manager)->put(route('movement.trips.timetable', $trip), [
            'running' => [$jerash->id => 30, $this->stopAt($trip, 3)->id => 25], 'dwell' => [$jerash->id => 10], 'anchor_type' => 'arrive_by', 'anchor_at' => '2030-01-15 09:30', 'anchor_stop_id' => $this->stopAt($trip, 3)->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('2030-01-15 08:15', $this->localTime($trip->fresh()->planned_departure_at)); // 09:30 − (35 + 10 + 29) = 08:16 → 08:15

        $vehicle = $this->vehicle(12);
        $driver = $this->driver();
        $this->actingAs($manager)->put(route('movement.trips.assign', $trip), ['vehicle_id' => $vehicle->id, 'driver_id' => $driver->id])->assertSessionHasNoErrors();
        $this->assertSame([$vehicle->id, $driver->id, 10], [$trip->fresh()->vehicle_id, $trip->fresh()->driver_id, $trip->fresh()->seat_capacity]);

        $this->actingAs($manager)->post(route('movement.trips.allocations.release', [$trip, $booking]), ['passengers' => 1, 'reason' => 'One fewer'])->assertSessionHasNoErrors();
        $this->assertSame(2, $booking->fresh()->passenger_count);

        $other = $this->tripWithStops(['Amman', 'Irbid'], 10);
        $this->actingAs($manager)->post(route('movement.trips.allocations.move', [$trip, $booking]), ['to_trip_id' => $other->id, 'pickup_stop_id' => $this->stopAt($other, 1)->id, 'dropoff_stop_id' => $this->stopAt($other, 2)->id, 'passenger_count' => 2])->assertSessionHasNoErrors();
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(2, (int) $other->bookings()->where('status', Booking::STATUS_CONFIRMED)->sum('passenger_count'));

        $this->actingAs($manager)->post(route('movement.trips.allocations.store', $trip), ['request_leg_id' => $leg->id, 'pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id, 'passenger_count' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) $trip->bookings()->where('status', Booking::STATUS_CONFIRMED)->sum('passenger_count'));

        $this->actingAs($manager)->post(route('movement.trips.pair', $trip), ['paired_trip_id' => $other->id, 'vehicle_waits_between' => 0, 'driver_waits_between' => ''])->assertSessionHasNoErrors();
        $this->assertSame([$other->id, false, false], [$trip->fresh()->paired_trip_id, $trip->fresh()->vehicle_waits_between, $trip->fresh()->driver_waits_between]);
        $this->actingAs($manager)->delete(route('movement.trips.unpair', $trip))->assertSessionHasNoErrors();
        $this->assertNull($trip->fresh()->paired_trip_id);
    }

    // ---- planner output ---------------------------------------------------------------------------------------

    public function test_conflicts_panel_shows_not_yet_checked_then_conflicts_then_none(): void
    {
        $manager = $this->user('movement_manager');
        $trip = $this->tripWithStops(['Amman', 'Irbid']);
        $vehicle = $this->vehicle(10);
        $trip = $this->trips()->assign($trip, $this->actor(), $vehicle->id, $this->driver()->id);

        $page = $this->actingAs($manager)->get(route('movement.trips.show', $trip))->assertOk();
        $page->assertSee('data-conflict-code="times_missing"', false);
        $page->assertSee('data-conflict-code="availability_not_checked"', false);
        $page->assertSee(__('movement.trips.not_yet_checked'));
        $page->assertSee(__('movement.trips.conflicts.availability_not_checked'));
        $page->assertSee(__('movement.trips.schedule_blocked'));

        $trip = $this->timed($trip, '2030-01-15 08:00', [60]);
        $vehicle->update(['operational_status' => 'maintenance']);
        $page = $this->actingAs($manager)->get(route('movement.trips.show', $trip))->assertOk();
        $page->assertSee('data-conflict-code="vehicle_not_operational"', false);
        $page->assertDontSee('data-conflict-code="availability_not_checked"', false);

        $vehicle->update(['operational_status' => 'operational']);
        $page = $this->actingAs($manager)->get(route('movement.trips.show', $trip))->assertOk();
        $page->assertSee('data-conflicts-none', false);
        $page->assertSee(__('movement.trips.conflicts_none'));
    }

    public function test_planner_shows_section_loads_maps_link_and_keyless_embed(): void
    {
        $manager = $this->user('movement_manager');
        [$trip] = $this->plannedTrip();
        $this->trips()->addStop($trip, $this->actor(), ['name' => 'Jerash', 'maps_url' => 'https://www.google.com/maps/@32.28,35.89,15z'], 2);

        $page = $this->actingAs($manager)->get(route('movement.trips.show', $trip))->assertOk();
        $page->assertSee('data-section-loads', false);
        $page->assertSee('3 / 10');
        $page->assertSee('https://www.google.com/maps/dir/?api=1&amp;travelmode=driving&amp;origin=Amman&amp;destination=Irbid&amp;waypoints=32.28%2C35.89', false);
        $page->assertSee('https://maps.google.com/maps?saddr=Amman&amp;daddr=32.28%2C35.89+to:Irbid&amp;output=embed', false);
        $page->assertSee('movement-trips.js', false);
    }

    // ---- CSRF -------------------------------------------------------------------------------------------------

    public function test_trip_writes_are_csrf_protected(): void
    {
        $writes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'movement.trips.') && array_diff($r->methods(), ['GET', 'HEAD']) !== []);
        $this->assertCount(28, $writes); // 16 in Phase 5; Phase 6 adds publish, unpublish, booking-close and joining; Phase 8B adds merge.store and merges.revert (Revision 14); Phase 9B adds the six execution.* writes (Revisions 16–17)
        foreach ($writes as $route) {
            $this->assertContains('web', $route->gatherMiddleware(), $route->getName());
        }
        $this->assertContains(VerifyCsrfToken::class, app('router')->getMiddlewareGroups()['web']);

        // The real middleware (with the testing bypass switched off) refuses a write without a token.
        $middleware = new class(app(), app('encrypter')) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $request = Request::create(route('movement.trips.schedule', 1), 'POST');
        $request->setLaravelSession(app('session')->driver());
        $this->expectException(TokenMismatchException::class);
        $middleware->handle($request, fn () => response('passed'));
    }
}
