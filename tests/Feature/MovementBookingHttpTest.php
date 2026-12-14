<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\BookingService;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 6B HTTP layer (plan §14.3 join, booking and publish rows; §10.2, §11.7, §16 screens 10–12; Revisions 10–11):
 * policies, Form Request validation, CSRF, the movement-bookings limiter, the joining_enabled flag, D7 on the public
 * pages, the suggested trips, the leg reduction and the planner's publish controls.
 * Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementBookingHttpTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    /** The schedule window holding the fixtures' day (2030-01-15, local). */
    private const FIXTURE_DAY = ['from_date' => '2030-01-15', 'to_date' => '2030-01-16'];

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

    private function roleUser(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    /** A scheduled trip A → B → C, 10 seats, departing 2030-01-15 08:00 with a named driver and a plated vehicle. */
    private function scheduledAbc(array $stops = ['A' => [], 'B' => [], 'C' => []]): Trip
    {
        $trip = $this->trips()->createDraft($this->actor());
        foreach ($stops as $name => $data) {
            $this->trips()->addStop($trip, $this->actor(), $data + ['name' => $name]);
        }
        $trip = $this->timed($trip->fresh(), '2030-01-15 08:00', array_fill(0, count($stops) - 1, 30));
        $vehicle = $this->vehicle(10, ['plate_number' => 'PLATE-7788-'.uniqid(), 'fleet_number' => 'FLEET-4455-'.uniqid()]);
        $trip = $this->trips()->assign($trip, $this->actor(), $vehicle->id, $this->driver(['name' => 'Secret Driver Name'])->id);

        return $this->trips()->schedule($trip, $this->actor())->fresh();
    }

    private function publishedAbc(array $stops = ['A' => [], 'B' => [], 'C' => []]): Trip
    {
        return $this->trips()->publish($this->scheduledAbc($stops), $this->actor())->fresh();
    }

    /** POST a join with a token issued by the join form. */
    private function join(User $user, Trip $trip, int $pickup, int $dropoff, int $pax = 1, ?string $token = null)
    {
        $token ??= $this->actingAs($user)->get(route('movement.published.join', $trip))->assertOk()->viewData('clientToken');

        return $this->actingAs($user)->post(route('movement.published.join.store', $trip), [
            'pickup_stop_id' => $this->stopAt($trip, $pickup)->id,
            'dropoff_stop_id' => $this->stopAt($trip, $dropoff)->id,
            'passenger_count' => $pax,
            'client_token' => $token,
        ]);
    }

    // ---- §14.3: publish / unpublish ---------------------------------------------------------------------------

    public function test_publish_and_unpublish_need_trips_publish(): void
    {
        $trip = $this->scheduledAbc();
        foreach ([$this->officer, $this->other] as $user) {
            $this->actingAs($user)->post(route('movement.trips.publish', $trip))->assertForbidden();
        }

        $this->actingAs($this->manager)->post(route('movement.trips.publish', $trip))->assertRedirect(route('movement.trips.show', $trip))->assertSessionHas('success');
        $this->assertSame(Trip::STATUS_PUBLISHED, $trip->fresh()->status);
        $this->assertSame('2030-01-15 07:00', $this->localTime($trip->fresh()->booking_closes_at), 'Automatic close: departure − 60 min (D4).');

        $this->actingAs($this->officer)->post(route('movement.trips.unpublish', $trip))->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.trips.unpublish', $trip))->assertSessionHas('success');
        $this->assertSame(Trip::STATUS_SCHEDULED, $trip->fresh()->status);
    }

    public function test_booking_close_and_joining_switch_need_trips_plan_and_validate(): void
    {
        $trip = $this->publishedAbc();
        $this->actingAs($this->officer)->put(route('movement.trips.booking-close', $trip), ['booking_closes_at' => '2030-01-15 06:00'])->assertForbidden();
        $this->actingAs($this->officer)->put(route('movement.trips.joining', $trip), ['allows_join' => 0])->assertForbidden();

        $this->actingAs($this->manager)->put(route('movement.trips.booking-close', $trip), ['booking_closes_at' => '15/01/2030'])->assertSessionHasErrors('booking_closes_at');
        $this->actingAs($this->manager)->put(route('movement.trips.booking-close', $trip), [])->assertSessionHasErrors('booking_closes_at');
        $this->actingAs($this->manager)->put(route('movement.trips.booking-close', $trip), ['booking_closes_at' => '2030-01-15 09:00'])->assertSessionHasErrors('trip');

        $this->actingAs($this->manager)->put(route('movement.trips.booking-close', $trip), ['booking_closes_at' => '2030-01-15 06:00'])->assertSessionHas('success');
        $this->assertTrue($trip->fresh()->booking_closes_manually);
        $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk()->assertSee('data-booking-close="manual"', false)->assertSee(__('movement.trips.close_reset', ['minutes' => 60]));

        $this->actingAs($this->manager)->put(route('movement.trips.booking-close', $trip), ['automatic' => 1])->assertSessionHas('success');
        $this->assertFalse($trip->fresh()->booking_closes_manually);
        $this->assertSame('2030-01-15 07:00', $this->localTime($trip->fresh()->booking_closes_at));

        $this->actingAs($this->manager)->put(route('movement.trips.joining', $trip), ['allows_join' => 'maybe'])->assertSessionHasErrors('allows_join');
        $this->actingAs($this->manager)->put(route('movement.trips.joining', $trip), ['allows_join' => 0])->assertSessionHas('success');
        $this->assertFalse($trip->fresh()->allows_join);
    }

    public function test_planner_shows_publish_controls_and_keeps_published_trips_editable(): void
    {
        $trip = $this->scheduledAbc();
        $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk()
            ->assertSee(route('movement.trips.publish', $trip), false)->assertDontSee(route('movement.trips.unpublish', $trip), false)
            ->assertSee(route('movement.trips.joining', $trip), false);

        $this->trips()->publish($trip, $this->actor());
        $page = $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk();
        $page->assertSee(route('movement.trips.unpublish', $trip), false)->assertDontSee(route('movement.trips.schedule', $trip), false);
        $page->assertSee(route('movement.trips.timetable', $trip), false)->assertDontSee(__('movement.trips.read_only'));
        $page->assertSee(route('movement.published.show', $trip), false)->assertSee('data-booking-close="automatic"', false);

        $this->actingAs($this->manager)->get(route('movement.trips.index', ['status' => 'published']))->assertOk()->assertSee($trip->reference_no);
    }

    // ---- §14.3: view public trip details, join ------------------------------------------------------------------

    public function test_public_trip_page_and_list_are_open_to_every_active_user_for_published_trips_only(): void
    {
        $published = $this->publishedAbc();
        $scheduled = $this->scheduledAbc();

        foreach ([$this->other, $this->officer, $this->manager] as $user) {
            $this->actingAs($user)->get(route('movement.published.show', $published))->assertOk()->assertSee('data-seat-matrix', false);
        }
        // The schedule defaults to today → +7 days (Revision 12 item 10); the fixtures are on 2030-01-15.
        $this->actingAs($this->other)->get(route('movement.schedule', self::FIXTURE_DAY))->assertOk()->assertSee(route('movement.published.show', $published), false)
            ->assertDontSee(route('movement.published.show', $scheduled), false);

        // Revision 11 item 2: a non-published trip is 404 for strangers, visible to its bookers and planners.
        $this->actingAs($this->other)->get(route('movement.published.show', $scheduled))->assertNotFound();
        $this->actingAs($this->manager)->get(route('movement.published.show', $scheduled))->assertOk()->assertSee(__('movement.published.not_public', ['status' => __('movement.trip_statuses.scheduled')]));
        $leg = $this->approvedLeg(2, '2030-01-15 12:00');
        $this->trips()->allocateRequestLeg($leg, $scheduled, $this->stopAt($scheduled, 1), $this->stopAt($scheduled, 3), 2, $this->actor());
        $this->actingAs($leg->request->requester)->get(route('movement.published.show', $scheduled))->assertOk()->assertDontSee('data-join-link', false);

        $inactive = User::factory()->create(['status' => 'inactive']);
        $this->actingAs($inactive)->get(route('movement.published.show', $published))->assertNotFound();
        $this->actingAs($inactive)->get(route('movement.schedule'))->assertForbidden();
    }

    public function test_any_active_user_can_join_and_the_join_form_is_validated(): void
    {
        $trip = $this->publishedAbc();
        $token = $this->actingAs($this->other)->get(route('movement.published.join', $trip))->assertOk()->assertSee('name="client_token"', false)->assertSee('data-join-matrix', false)->viewData('clientToken');

        // Form Request: span stops of this trip, distinct, 1..10 passengers, a token.
        $foreign = $this->publishedAbc();
        $base = ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id, 'passenger_count' => 2, 'client_token' => $token];
        $post = fn (array $data) => $this->actingAs($this->other)->post(route('movement.published.join.store', $trip), $data);
        $post(['passenger_count' => 11] + $base)->assertSessionHasErrors('passenger_count');
        $post(['passenger_count' => 0] + $base)->assertSessionHasErrors('passenger_count');
        $post(['dropoff_stop_id' => $this->stopAt($foreign, 3)->id] + $base)->assertSessionHasErrors('dropoff_stop_id');
        $post(['dropoff_stop_id' => $base['pickup_stop_id']] + $base)->assertSessionHasErrors('dropoff_stop_id');
        $post(['client_token' => 'not-a-uuid'] + $base)->assertSessionHasErrors('client_token');
        $post(['client_token' => (string) Str::uuid()] + $base)->assertSessionHasErrors('client_token'); // never issued: form expired
        $this->assertSame(0, Booking::query()->count());

        $post($base)->assertRedirect(route('movement.bookings.index'))->assertSessionHas('success', __('movement.bookings.flash.confirmed'));
        $this->assertSame(1, Booking::query()->where('booked_by_user_id', $this->other->id)->where('status', Booking::STATUS_CONFIRMED)->count());

        // A repeated submission with the same token returns the existing booking (§11.7).
        $post($base)->assertRedirect(route('movement.bookings.index'))->assertSessionHas('info', __('movement.bookings.flash.already_booked'));
        $this->assertSame(1, Booking::query()->count());

        $inactive = User::factory()->create(['status' => 'inactive']);
        $this->actingAs($inactive)->post(route('movement.published.join.store', $trip), $base)->assertForbidden();
    }

    public function test_join_refusals_are_clear_messages(): void
    {
        $trip = $this->publishedAbc();
        $refusal = fn (User $user) => $this->actingAs($user)->get(route('movement.published.join', $trip))->assertOk();

        // Already joined.
        $this->join($this->other, $trip, 1, 3, 2)->assertSessionHas('success');
        $refusal($this->other)->assertSee(__('movement.bookings.errors.already_joined'))->assertDontSee('data-join-form', false);
        $this->join($this->other, $trip, 1, 2, 1)->assertSessionHasErrors(['booking' => __('movement.bookings.errors.already_joined')]);

        // Full for the requested span: the service's capacity refusal.
        $this->join($this->officer, $trip, 1, 2, 9)->assertSessionHasErrors(['booking' => __('movement.trips.errors.no_seats', ['available' => 8])]);
        // Full on every ride.
        app(BookingService::class)->join($trip, $this->manager, ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id, 'passenger_count' => 8]);
        $refusal($this->officer)->assertSee(__('movement.bookings.errors.full'));

        // Closed.
        $this->trips()->setBookingClose($trip, $this->actor(), $this->local('2026-01-01 00:00'));
        $refusal($this->officer)->assertSee(__('movement.bookings.errors.join_closed'));
        $this->join($this->officer, $trip, 1, 2, 1)->assertSessionHasErrors(['booking' => __('movement.bookings.errors.join_closed')]);

        // Not open: joining switched off on the trip.
        $this->trips()->setBookingClose($trip, $this->actor(), null);
        $this->trips()->setAllowsJoin($trip, $this->actor(), false);
        $refusal($this->officer)->assertSee(__('movement.bookings.errors.not_joinable'));
    }

    // ---- the rollback flag (Revision 10 item 6) ------------------------------------------------------------------

    public function test_joining_disabled_blocks_new_publishes_and_joins_only(): void
    {
        $trip = $this->publishedAbc();
        $this->join($this->other, $trip, 1, 3, 2)->assertSessionHas('success');
        $this->join($this->manager, $trip, 1, 2, 1)->assertSessionHas('success');
        [$own, $managed] = Booking::query()->orderBy('id')->get()->all();
        $scheduled = $this->scheduledAbc();
        config(['movement.booking.joining_enabled' => false]);

        $this->actingAs($this->manager)->post(route('movement.trips.publish', $scheduled))->assertSessionHasErrors(['trip' => __('movement.trips.errors.joining_disabled')]);
        $this->assertSame(Trip::STATUS_SCHEDULED, $scheduled->fresh()->status);
        $this->actingAs($this->officer)->get(route('movement.published.join', $trip))->assertOk()->assertSee(__('movement.trips.errors.joining_disabled'));
        $this->join($this->officer, $trip, 1, 2)->assertSessionHasErrors(['booking' => __('movement.trips.errors.joining_disabled')]);
        $this->actingAs($this->officer)->get(route('movement.published.show', $trip))->assertOk()->assertSee(__('movement.trips.errors.joining_disabled')); // the Phase 6 list became the schedule (Revision 12 item 6)

        // Existing bookings stay visible; own cancels, manager cancels and unpublishing keep working.
        $this->actingAs($this->other)->get(route('movement.published.show', $trip))->assertOk()->assertSee('data-booking="'.$own->id.'"', false);
        $this->actingAs($this->other)->post(route('movement.bookings.cancel', $own))->assertSessionHas('success');
        $this->actingAs($this->officer)->get(route('movement.bookings.index'))->assertOk();
        $this->actingAs($this->manager)->post(route('movement.bookings.manager-cancel', $managed), ['reason' => 'Rollback'])->assertSessionHas('success');
        $this->assertSame([Booking::STATUS_CANCELLED, Booking::STATUS_CANCELLED], [$own->fresh()->status, $managed->fresh()->status]);
        $this->actingAs($this->manager)->post(route('movement.trips.unpublish', $trip))->assertSessionHas('success');
        $this->assertSame(Trip::STATUS_SCHEDULED, $trip->fresh()->status);
    }

    // ---- §14.3: cancel / confirm / reject -----------------------------------------------------------------------

    public function test_cancel_own_booking_and_manager_booking_rows(): void
    {
        $trip = $this->publishedAbc();
        $this->join($this->other, $trip, 1, 3, 2);
        $booking = Booking::query()->firstOrFail();

        $this->actingAs($this->officer)->post(route('movement.bookings.cancel', $booking))->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.bookings.cancel', $booking))->assertForbidden(); // managers use manager-cancel
        $this->actingAs($this->officer)->post(route('movement.bookings.manager-cancel', $booking), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.bookings.manager-cancel', $booking), [])->assertSessionHasErrors('reason');

        $this->actingAs($this->other)->get(route('movement.bookings.index'))->assertOk()->assertSee(route('movement.bookings.cancel', $booking), false);
        $this->actingAs($this->other)->post(route('movement.bookings.cancel', $booking), ['reason' => 'Plans changed'])->assertSessionHas('success');
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_manager_list_confirm_and_reject_in_approval_mode(): void
    {
        config(['movement.booking.mode' => 'manager_approval']);
        $trip = $this->publishedAbc();
        $this->join($this->other, $trip, 1, 3, 2)->assertSessionHas('success', __('movement.bookings.flash.pending'));
        $this->join($this->officer, $trip, 1, 2, 1);
        [$first, $second] = Booking::query()->orderBy('id')->get()->all();

        foreach ([$this->officer, $this->other] as $user) {
            $this->actingAs($user)->get(route('movement.bookings.manage'))->assertForbidden();
            $this->actingAs($user)->post(route('movement.bookings.confirm', $first))->assertForbidden();
            $this->actingAs($user)->post(route('movement.bookings.reject', $first), ['comment' => 'x'])->assertForbidden();
        }

        $this->actingAs($this->manager)->get(route('movement.bookings.manage', ['status' => 'pending']))->assertOk()
            ->assertSee(route('movement.bookings.confirm', $first), false)->assertSee($this->other->name);
        $this->actingAs($this->manager)->post(route('movement.bookings.reject', $second), [])->assertSessionHasErrors('comment');
        $this->actingAs($this->manager)->post(route('movement.bookings.confirm', $first))->assertSessionHas('success');
        $this->actingAs($this->manager)->post(route('movement.bookings.reject', $second), ['comment' => 'Group full'])->assertSessionHas('success');
        $this->assertSame([Booking::STATUS_CONFIRMED, Booking::STATUS_REJECTED], [$first->fresh()->status, $second->fresh()->status]);
        $this->actingAs($this->manager)->post(route('movement.bookings.confirm', $first))->assertSessionHasErrors(['booking' => __('movement.bookings.errors.not_pending')]);
    }

    // ---- leg reduction (§11.6, Revision 10 items 13 and 17) -----------------------------------------------------

    public function test_leg_reduction_is_manager_only_with_a_reason_and_refused_below_the_allocation(): void
    {
        $leg = $this->approvedLeg(10, '2030-01-15 12:00');
        $request = $leg->request;
        $trip = $this->tripWithStops(['A', 'B'], 20);
        $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 2), 4, $this->actor());
        $url = route('movement.requests.legs.reduce', [$request, $leg]);

        $this->actingAs($request->requester)->post($url, ['passenger_count' => 6, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->officer)->post($url, ['passenger_count' => 6, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->manager)->get(route('movement.requests.show', $request))->assertOk()->assertSee('data-reduce-leg="'.$leg->id.'"', false);
        $this->actingAs($request->requester)->get(route('movement.requests.show', $request))->assertOk()->assertDontSee('data-reduce-leg', false);

        $this->actingAs($this->manager)->post($url, ['passenger_count' => 6])->assertSessionHasErrors('reason');
        $this->actingAs($this->manager)->post($url, ['passenger_count' => 3, 'reason' => 'Fewer volunteers'])->assertSessionHasErrors(['request' => __('movement.bookings.errors.reduce_below_allocation', ['allocated' => 4])]);
        $this->actingAs($this->manager)->post($url, ['passenger_count' => 6, 'reason' => 'Fewer volunteers'])->assertSessionHas('success');
        $this->assertSame(6, $leg->fresh()->passenger_count);

        $otherLeg = $this->approvedLeg(5, '2030-01-15 12:00');
        $this->actingAs($this->manager)->post(route('movement.requests.legs.reduce', [$request, $otherLeg]), ['passenger_count' => 2, 'reason' => 'x'])->assertNotFound();
    }

    // ---- suggested trips (§8.2, Revision 10 item 11) ------------------------------------------------------------

    public function test_suggestions_match_saved_locations_in_order_on_the_leg_date_with_enough_seats(): void
    {
        $amman = Location::create(['name_ar' => 'عمان', 'name_en' => 'Amman', 'is_active' => true]);
        $irbid = Location::create(['name_ar' => 'إربد', 'name_en' => 'Irbid', 'is_active' => true]);
        $trip = $this->publishedAbc(['A' => ['location_id' => $amman->id], 'B' => [], 'C' => ['location_id' => $irbid->id]]);
        $ask = fn (array $query) => $this->actingAs($this->other)->getJson(route('movement.published.suggestions', $query + ['required_arrival_at' => '2030-01-15 12:00']))->assertOk()->json('trips');

        $found = $ask(['origin_location_id' => $amman->id, 'destination_location_id' => $irbid->id, 'passenger_count' => 4]);
        $this->assertCount(1, $found);
        $this->assertSame([$trip->reference_no, 10, route('movement.published.show', $trip)], [$found[0]['reference'], $found[0]['free_seats'], $found[0]['url']]);
        $this->assertArrayNotHasKey('driver', $found[0]);

        $this->assertSame([], $ask(['origin_location_id' => $irbid->id, 'destination_location_id' => $amman->id]), 'Pickup must come before drop-off.');
        $this->assertSame([], $ask(['origin_location_id' => $amman->id, 'destination_location_id' => $irbid->id, 'passenger_count' => 11]), 'Not enough seats.');
        $this->assertSame([], $ask(['origin_location_id' => $amman->id]), 'Free-text places get no suggestions.');
        $this->assertSame([], $this->actingAs($this->other)->getJson(route('movement.published.suggestions', ['origin_location_id' => $amman->id, 'destination_location_id' => $irbid->id, 'required_arrival_at' => '2030-01-16 12:00']))->json('trips'), 'Another date.');
        $this->actingAs($this->other)->getJson(route('movement.published.suggestions', ['required_arrival_at' => 'tomorrow']))->assertStatus(422);
    }

    // ---- D7: no driver, booker, fleet number or plate on the public pages --------------------------------------

    public function test_public_pages_never_show_driver_booker_fleet_number_or_plate(): void
    {
        $trip = $this->publishedAbc();
        $booker = User::factory()->create(['status' => 'active', 'name' => 'Other Booker Person']);
        app(BookingService::class)->join($trip, $booker, ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 2)->id, 'passenger_count' => 3, 'contact_phone' => '0790000123']);

        foreach ([route('movement.schedule', self::FIXTURE_DAY), route('movement.published.show', $trip), route('movement.published.join', $trip)] as $url) {
            $page = $this->actingAs($this->other)->get($url)->assertOk();
            if ($url === route('movement.schedule', self::FIXTURE_DAY)) {
                $page->assertSee(route('movement.published.show', $trip), false); // the trip is really on the page
            }
            foreach (['Secret Driver Name', 'PLATE-7788', 'FLEET-4455', 'Other Booker Person', '0790000123'] as $secret) {
                $page->assertDontSee($secret);
            }
        }
        // Even planners see only public data on the public page; the planner holds the rest.
        $this->actingAs($this->manager)->get(route('movement.published.show', $trip))->assertOk()->assertDontSee('Secret Driver Name')->assertDontSee('PLATE-7788')->assertDontSee('Other Booker Person');
        $this->actingAs($this->other)->get(route('movement.published.show', $trip))->assertSee($trip->vehicle->vehicleType->display_name)->assertSee('data-free-seats', false);
    }

    // ---- CSRF and the limiter (§11.7, D20) ----------------------------------------------------------------------

    public function test_every_phase_6_write_route_is_csrf_protected(): void
    {
        $names = ['movement.trips.publish', 'movement.trips.unpublish', 'movement.trips.booking-close', 'movement.trips.joining', 'movement.published.join.store',
            'movement.bookings.cancel', 'movement.bookings.confirm', 'movement.bookings.reject', 'movement.bookings.manager-cancel', 'movement.requests.legs.reduce'];
        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertNotEmpty(array_diff($route->methods(), ['GET', 'HEAD']), $name);
            $this->assertContains('web', $route->gatherMiddleware(), $name);
        }
        $this->assertContains(VerifyCsrfToken::class, app('router')->getMiddlewareGroups()['web']);

        $middleware = new class(app(), app('encrypter')) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        foreach ([route('movement.published.join.store', 1), route('movement.bookings.cancel', 1), route('movement.trips.publish', 1)] as $url) {
            $request = Request::create($url, 'POST');
            $request->setLaravelSession(app('session')->driver());
            try {
                $middleware->handle($request, fn () => response('passed'));
                $this->fail("{$url} accepted a write without a CSRF token.");
            } catch (TokenMismatchException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_join_and_own_cancel_are_throttled_and_manager_routes_are_not(): void
    {
        foreach (['movement.published.join.store', 'movement.bookings.cancel'] as $name) {
            $this->assertContains('throttle:movement-bookings', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
        foreach (['movement.bookings.confirm', 'movement.bookings.reject', 'movement.bookings.manager-cancel'] as $name) {
            $this->assertEmpty(array_filter(Route::getRoutes()->getByName($name)->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle')), $name);
        }

        $trip = $this->publishedAbc();
        $data = ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 2)->id, 'passenger_count' => 20, 'client_token' => (string) Str::uuid()];
        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($this->other)->post(route('movement.published.join.store', $trip), $data)->assertStatus(302);
        }
        $this->actingAs($this->other)->post(route('movement.published.join.store', $trip), $data)->assertStatus(429);
        $this->actingAs($this->officer)->post(route('movement.published.join.store', $trip), $data)->assertStatus(302); // per user
    }

    // ---- sidebar ------------------------------------------------------------------------------------------------

    public function test_sidebar_items_follow_the_permissions(): void
    {
        $this->actingAs($this->other)->get(route('movement.schedule'))->assertOk()
            ->assertSee(__('movement.nav.schedule'))->assertSee(__('movement.nav.my_bookings'))->assertDontSee(__('movement.nav.booking_management'));
        $this->actingAs($this->manager)->get(route('movement.schedule'))->assertOk()->assertSee(__('movement.nav.booking_management'));
        $this->actingAs($this->other)->get(route('movement.bookings.index'))->assertOk()->assertSee('movement-bookings.js', false);
    }
}
