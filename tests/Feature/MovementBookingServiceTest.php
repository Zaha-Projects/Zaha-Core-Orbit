<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Support\MovementPermission as P;
use Carbon\Carbon;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 6A backend (plan §10.2, §11.4–11.7, §15.3–15.4; Revisions 9–10): publish and unpublish, the published-trip
 * edit rules, the booking close time, allows_join, the joining_enabled flag, BookingService (join, confirm, reject,
 * cancel, leg reduction), BookingPolicy, TripPolicy publish/unpublish, MovementRequestPolicy::reduceLeg, the config
 * keys and the movement-bookings limiter. Database test — run only against a disposable database.
 */
class MovementBookingServiceTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bookings(): BookingService
    {
        return app(BookingService::class);
    }

    private function user(?string $role = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['status' => 'active']);
        if ($role) {
            $user->assignRole($role);
        }

        return $user->fresh();
    }

    /** A scheduled trip A → B → C (30-min sections) departing 2030-01-15 08:00 local, $seats seats. */
    private function scheduled(int $seats = 10): Trip
    {
        $trip = $this->timed($this->tripWithStops(['A', 'B', 'C']), '2030-01-15 08:00', [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle($seats)->id, $this->driver()->id);

        return $this->trips()->schedule($trip, $this->actor())->fresh();
    }

    private function published(int $seats = 10): Trip
    {
        return $this->trips()->publish($this->scheduled($seats), $this->actor())->fresh();
    }

    private function join(Trip $trip, User $user, int $pax, int $from = 1, int $to = 3, ?string $token = null): Booking
    {
        return $this->bookings()->join($trip, $user, ['pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => $pax], $token);
    }

    private function refused(callable $call, ?string $message = null): void
    {
        try {
            $call();
            $this->fail('Expected the operation to be refused.');
        } catch (IllegalMovementTransition $e) {
            if ($message !== null) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    // ---- config, flag, limiter, migration ---------------------------------------------------------------------

    public function test_config_defaults_and_the_bookings_rate_limiter(): void
    {
        $this->assertSame(['mode' => 'auto_confirm', 'close_minutes_before_departure' => 60, 'max_passengers_per_join' => 10, 'joining_enabled' => true], config('movement.booking'));

        $limiter = RateLimiter::limiter('movement-bookings');
        $this->assertNotNull($limiter);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->user());
        $limit = $limiter($request);
        $this->assertSame(10, $limit->maxAttempts);
        $this->assertSame(60, $limit->decayMinutes * 60);
    }

    public function test_the_manual_close_column_migration_refuses_to_roll_back_while_manual_values_exist(): void
    {
        $trip = $this->scheduled();
        $this->trips()->setBookingClose($trip, $this->actor(), $this->local('2030-01-15 06:00'));
        $migration = require database_path('migrations/2026_12_01_000100_add_booking_closes_manually_to_movement_trips_table.php');

        $this->expectExceptionMessage('booking_closes_manually');
        $migration->down();
    }

    // ---- publish / unpublish (§15.3) ----------------------------------------------------------------------------

    public function test_publish_sets_the_automatic_close_and_only_scheduled_trips_publish(): void
    {
        $trip = $this->trips()->publish($this->scheduled(), $this->actor())->fresh();

        $this->assertSame([Trip::STATUS_PUBLISHED, $this->actor()->id, '2030-01-15 07:00', false], [$trip->status, $trip->published_by, $this->localTime($trip->booking_closes_at), $trip->booking_closes_manually]);
        $this->assertNotNull($trip->published_at);
        $this->assertTrue($trip->isJoinable($this->local('2030-01-15 06:59')));
        $this->assertFalse($trip->isJoinable($this->local('2030-01-15 07:00')), 'Booking closes at the close time.');

        $this->refused(fn () => $this->trips()->publish($trip, $this->actor())); // already published
        $this->refused(fn () => $this->trips()->schedule($trip, $this->actor())); // published → scheduled is unpublish only
        $this->refused(fn () => $this->trips()->publish($this->tripWithStops(['X', 'Y']), $this->actor())); // draft
    }

    public function test_publish_re_runs_every_check(): void
    {
        $trip = $this->scheduled();
        $trip->vehicle->update(['operational_status' => 'maintenance']); // a flagged conflict after scheduling

        $this->refused(fn () => $this->trips()->publish($trip, $this->actor()));
        $this->assertSame(Trip::STATUS_SCHEDULED, $trip->fresh()->status);
    }

    public function test_unpublish_keeps_bookings_and_closes_joining(): void
    {
        $trip = $this->published();
        $booking = $this->join($trip, $this->user(), 2);

        $trip = $this->trips()->unpublish($trip, $this->actor())->fresh();

        $this->assertSame([Trip::STATUS_SCHEDULED, Booking::STATUS_CONFIRMED], [$trip->status, $booking->fresh()->status]);
        $this->assertFalse($trip->isJoinable($this->local('2030-01-01 00:00')));
        $this->refused(fn () => $this->join($trip, $this->user(), 1), __('movement.bookings.errors.not_joinable'));
        $this->refused(fn () => $this->trips()->unpublish($trip, $this->actor()));
    }

    public function test_joining_disabled_blocks_publish_and_join_but_not_cancel_or_manager_actions(): void
    {
        $trip = $this->published();
        $user = $this->user();
        $booking = $this->join($trip, $user, 2);
        config(['movement.booking.joining_enabled' => false]);

        $this->refused(fn () => $this->trips()->publish($this->scheduled(), $this->actor()), __('movement.trips.errors.joining_disabled'));
        $this->refused(fn () => $this->join($trip, $this->user(), 1), __('movement.trips.errors.joining_disabled'));
        $this->assertSame(Booking::STATUS_CANCELLED, $this->bookings()->cancel($booking, $user, false)->status);
        $this->trips()->setSeatCapacity($trip, $this->actor(), 8); // manager actions keep working
        $this->trips()->unpublish($trip, $this->actor());
        $this->assertSame([8, Trip::STATUS_SCHEDULED], [$trip->fresh()->seat_capacity, $trip->fresh()->status]);
    }

    // ---- booking close and allows_join (D4, Revision 10 items 4–5) ----------------------------------------------

    public function test_automatic_close_follows_retiming_and_a_manual_close_is_kept_until_reset(): void
    {
        $trip = $this->published();
        $trip = $this->timed($trip, '2030-01-15 07:30', [30, 30]);
        $this->assertSame('2030-01-15 06:30', $this->localTime($trip->fresh()->booking_closes_at), 'Automatic: moved with the departure.');

        $this->trips()->setBookingClose($trip, $this->actor(), $this->local('2030-01-14 18:00'));
        $this->timed($trip, '2030-01-15 07:45', [30, 30]);
        $this->assertSame(['2030-01-14 18:00', true], [$this->localTime($trip->fresh()->booking_closes_at), $trip->fresh()->booking_closes_manually], 'Manual: kept on retime.');

        $this->trips()->setBookingClose($trip, $this->actor(), null);
        $this->assertSame(['2030-01-15 06:45', false], [$this->localTime($trip->fresh()->booking_closes_at), $trip->fresh()->booking_closes_manually], 'Reset to automatic.');

        $this->refused(fn () => $this->trips()->setBookingClose($trip, $this->actor(), $this->local('2030-01-15 08:00')), __('movement.trips.errors.close_after_departure'));
    }

    public function test_a_manual_close_set_before_publishing_is_used_at_publish(): void
    {
        $trip = $this->scheduled();
        $this->trips()->setBookingClose($trip, $this->actor(), $this->local('2030-01-14 12:00'));
        $this->assertSame('2030-01-14 12:00', $this->localTime($this->trips()->publish($trip, $this->actor())->fresh()->booking_closes_at));
    }

    public function test_allows_join_switch(): void
    {
        $trip = $this->published();
        $this->trips()->setAllowsJoin($trip, $this->actor(), false);
        $this->refused(fn () => $this->join($trip->fresh(), $this->user(), 1), __('movement.bookings.errors.not_joinable'));

        $this->trips()->setAllowsJoin($trip, $this->actor(), true);
        $this->assertSame(Booking::STATUS_CONFIRMED, $this->join($trip->fresh(), $this->user(), 1)->status);
        $this->assertTrue($this->tripWithStops(['X', 'Y'])->allows_join, 'Default on.');
    }

    // ---- published-trip edit rules (Revision 10 item 16) --------------------------------------------------------

    public function test_published_trips_can_be_edited_while_valid_and_drop_to_draft_without_a_resource(): void
    {
        $trip = $this->published();
        $booking = $this->join($trip, $this->user(), 3);

        $this->trips()->updateStop($trip, $this->stopAt($trip, 2), $this->actor(), ['name' => 'B centre']); // allowed
        $this->assertSame('B centre', $this->stopAt($trip, 2)->name);
        $this->refused(fn () => $this->trips()->setSeatCapacity($trip, $this->actor(), 2), __('movement.trips.errors.seats_below_load', ['load' => 3]));

        $trip = $this->trips()->assign($trip, $this->actor(), $trip->vehicle_id, null);
        $this->assertSame([Trip::STATUS_DRAFT, null, false], [$trip->status, $trip->booking_closes_at, $trip->booking_closes_manually]);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status, 'Bookings are kept.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'trip.unpublished', 'entity_id' => $trip->id]);
    }

    // ---- join (§10.2, §11.4, §11.7) ---------------------------------------------------------------------------

    public function test_join_confirms_with_metadata_and_enforces_span_count_and_seats(): void
    {
        $trip = $this->published(10);
        $branchUser = $this->user(null, ['branch_id' => Branch::factory()->create()->id]);

        $booking = $this->join($trip, $branchUser, 4, 1, 2);
        $this->assertSame([Booking::SOURCE_JOIN, Booking::STATUS_CONFIRMED, $branchUser->branch_id, null], [$booking->source, $booking->status, $booking->branch_id, $booking->request_leg_id]);

        $this->refused(fn () => $this->join($trip, $this->user(), 11), __('movement.bookings.errors.pax_range', ['max' => 10]));
        $this->refused(fn () => $this->join($trip, $this->user(), 0), __('movement.bookings.errors.pax_range', ['max' => 10]));
        $this->refused(fn () => $this->join($trip, $this->user(), 1, 3, 1), __('movement.trips.errors.span_invalid'));
        $flags = $this->published(10); // a stop that does not allow pickup
        $this->trips()->updateStop($flags, $this->stopAt($flags, 2), $this->actor(), ['allows_pickup' => false]);
        $this->refused(fn () => $this->join($flags, $this->user(), 1, 2, 3), __('movement.trips.errors.span_invalid'));

        // Section 1 has 6 free seats, section 2 has 10: A → C fits 6, not 7; B → C still fits 10.
        $this->refused(fn () => $this->join($trip, $this->user(), 7, 1, 3), __('movement.trips.errors.no_seats', ['available' => 6]));
        $this->join($trip, $this->user(), 6, 1, 3);
        $this->join($trip, $this->user(), 4, 2, 3);
        $this->refused(fn () => $this->join($trip, $this->user(), 1, 2, 3), __('movement.trips.errors.no_seats', ['available' => 0]));
    }

    public function test_join_is_refused_after_booking_closes(): void
    {
        $trip = $this->published();
        Carbon::setTestNow($this->local('2030-01-15 07:00'));
        // 6B: the closed case has its own message (screen 11 refusals: full, closed, already joined, joining disabled).
        $this->refused(fn () => $this->join($trip, $this->user(), 1), __('movement.bookings.errors.join_closed'));
    }

    public function test_one_active_join_per_user_and_trip_and_rebooking_after_cancel(): void
    {
        $trip = $this->published();
        $user = $this->user();
        $first = $this->join($trip, $user, 2);

        $this->refused(fn () => $this->join($trip, $user, 1, 2, 3), __('movement.bookings.errors.already_joined'));
        $this->bookings()->cancel($first, $user, false);
        $this->assertSame(Booking::STATUS_CONFIRMED, $this->join($trip, $user, 1, 2, 3)->status, 'Cancel and re-book (Revision 10 item 9).');
    }

    public function test_a_repeated_client_token_returns_the_same_booking(): void
    {
        $trip = $this->published();
        $user = $this->user();
        $token = (string) Str::uuid();

        $first = $this->join($trip, $user, 2, 1, 3, $token);
        $again = $this->join($trip, $user, 5, 1, 2, $token);

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, Booking::query()->where('client_token', $token)->count());
        $this->assertSame(2, $again->passenger_count, 'The repeat does not change the booking.');
    }

    public function test_manager_approval_mode_pending_bookings_hold_no_seats_and_confirm_rechecks(): void
    {
        $trip = $this->published(5);
        config(['movement.booking.mode' => 'manager_approval']);
        $first = $this->join($trip, $this->user(), 4);
        $second = $this->join($trip, $this->user(), 4);
        $this->assertSame([Booking::STATUS_PENDING, Booking::STATUS_PENDING], [$first->status, $second->status]);

        $manager = $this->user('movement_manager');
        $this->assertSame(Booking::STATUS_CONFIRMED, $this->bookings()->confirm($first, $manager)->status);
        $this->refused(fn () => $this->bookings()->confirm($second, $manager), __('movement.trips.errors.no_seats', ['available' => 1]));
        $this->assertSame(Booking::STATUS_PENDING, $second->fresh()->status, 'Stays pending.');
        $this->refused(fn () => $this->bookings()->confirm($first, $manager), __('movement.bookings.errors.not_pending'));

        $this->refused(fn () => $this->bookings()->reject($second, $manager, ' '), __('movement.bookings.errors.comment_required'));
        $rejected = $this->bookings()->reject($second, $manager, 'Bus full');
        $this->assertSame([Booking::STATUS_REJECTED, 'Bus full', $manager->id], [$rejected->status, $rejected->decision_comment, $rejected->decided_by]);
    }

    // ---- cancel (§15.4) ---------------------------------------------------------------------------------------

    public function test_cancel_rules_for_owners_and_managers(): void
    {
        $trip = $this->published();
        $owner = $this->user();
        $manager = $this->user('movement_manager');
        $booking = $this->join($trip, $owner, 2);

        Carbon::setTestNow($this->local('2030-01-15 07:30')); // after booking closes
        $this->refused(fn () => $this->bookings()->cancel($booking, $owner, false), __('movement.bookings.errors.closed'));
        $this->refused(fn () => $this->bookings()->cancel($booking, $manager, true, ''), __('movement.bookings.errors.reason_required'));
        $cancelled = $this->bookings()->cancel($booking, $manager, true, 'Passenger withdrew');
        $this->assertSame([Booking::STATUS_CANCELLED, 'Passenger withdrew', $manager->id], [$cancelled->status, $cancelled->cancellation_reason, $cancelled->cancelled_by]);
        $this->refused(fn () => $this->bookings()->cancel($booking, $manager, true, 'again'), __('movement.trips.errors.booking_not_active'));
        Carbon::setTestNow();

        // Request bookings are released through the planner, not cancelled here.
        $leg = $this->approvedLeg(2, '2030-01-15 12:00');
        $request = $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 3), 2, $this->actor());
        $this->refused(fn () => $this->bookings()->cancel($request, $manager, true, 'x'), __('movement.bookings.errors.not_join_booking'));
    }

    // ---- leg reduction (§11.6, Revisions 9–10) ----------------------------------------------------------------

    public function test_leg_reduction_rules_and_fulfilment(): void
    {
        $manager = $this->user('movement_manager');
        $leg = $this->approvedLeg(5, '2030-01-15 12:00');
        $trip = $this->tripWithStops(['A', 'B'], 10);
        $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 2), 3, $this->actor());
        $request = MovementRequest::query()->find($leg->movement_request_id);
        $this->assertSame(MovementRequest::FULFILMENT_PARTIALLY_ALLOCATED, $request->fresh()->fulfilment_status);

        $this->refused(fn () => $this->bookings()->reduceLeg($leg, $manager, 4, ' '), __('movement.bookings.errors.reason_required'));
        $this->refused(fn () => $this->bookings()->reduceLeg($leg, $manager, 2, 'Fewer'), __('movement.bookings.errors.reduce_below_allocation', ['allocated' => 3]));
        $this->refused(fn () => $this->bookings()->reduceLeg($leg, $manager, 5, 'Same'), __('movement.bookings.errors.reduce_range', ['current' => 5]));

        $this->assertSame(3, $this->bookings()->reduceLeg($leg, $manager, 3, 'Two volunteers withdrew')->passenger_count);
        $this->assertSame(MovementRequest::FULFILMENT_ALLOCATED, $request->fresh()->fulfilment_status, 'Fully allocated now.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'request.leg_reduced', 'entity_id' => $request->id]);

        $draft = $this->approvedLeg(4, '2030-01-15 12:00', 'A', 'B', MovementRequest::STATUS_SUBMITTED);
        $this->refused(fn () => $this->bookings()->reduceLeg($draft, $manager, 2, 'x'), __('movement.trips.errors.request_not_approved'));
    }

    // ---- policies (§14.3; Revision 10 item 17) ----------------------------------------------------------------

    public function test_policies(): void
    {
        $trip = $this->published();
        $owner = $this->user('relations_officer');
        $other = $this->user('supervisor');
        $manager = $this->user('movement_manager');
        $planner = $this->user();
        $planner->givePermissionTo(P::TRIPS_PLAN);
        $planner = $planner->fresh();
        $booking = $this->join($trip, $owner, 1);
        $request = MovementRequest::query()->find($this->approvedLeg(2, '2030-01-15 12:00')->movement_request_id);

        // Booking rows: join and own bookings for any active user; managing needs bookings.manage.
        $this->assertTrue($other->can('create', [Booking::class, $trip]));
        $this->assertFalse($this->user(null, ['status' => 'inactive'])->can('create', [Booking::class, $trip]));
        $this->assertTrue($owner->can('cancel', $booking));
        $this->assertFalse($other->can('cancel', $booking));
        $this->assertFalse($other->can('view', $booking));
        $this->assertTrue($manager->can('cancel', $booking));
        $this->assertTrue($manager->can('decide', $booking));
        $this->assertFalse($owner->can('decide', $booking));
        $this->assertTrue($manager->can('manage', Booking::class));
        $this->assertFalse($owner->can('manage', Booking::class));

        // Trip publish/unpublish need trips.publish.
        $this->assertTrue($manager->can('publish', $trip));
        $this->assertTrue($manager->can('unpublish', $trip));
        $this->assertFalse($planner->can('publish', $trip));
        $this->assertFalse($owner->can('unpublish', $trip));
        $this->assertTrue($planner->can('plan', $trip), 'Booking close and allows_join are planning (trips.plan).');

        // Leg reduction needs requests.review.
        $this->assertTrue($manager->can('reduceLeg', $request));
        $this->assertFalse($planner->can('reduceLeg', $request));
        $this->assertFalse($owner->can('reduceLeg', $request));
    }
}
