<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Services\TripMergeService;
use App\Modules\Movement\Support\MovementSettings;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 9A (plan §13.6, §15.3–15.4, Revision 16): the driver self-service setting (D13), TripExecutionService
 * (acknowledge, departures and arrivals, in_progress/completed, no-shows, manager corrections), the completed
 * fulfilment, manager-created bookings (on behalf and walk-in), the revert guard, the policies, and the schedule
 * visibility rule. Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementTripExecutionTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $manager;
    private User $driverUser;
    private Driver $driverRecord;
    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
        $this->officer = $this->roleUser('relations_officer');
        $this->driverUser = $this->roleUser('movement_driver');
        $this->driverRecord = $this->driver(['user_id' => $this->driverUser->id, 'name' => 'Linked Driver']);
        $this->freeze('2030-01-10 09:00'); // building trips: everything is ahead
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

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

    private function exec(): TripExecutionService
    {
        return app(TripExecutionService::class);
    }

    private function selfService(bool $on): void
    {
        MovementSettings::setDriverSelfService($on, $this->manager);
    }

    /** A → B → C, 30 min per section (dwell 5): A dep 08:00, B arr 08:30 / dep 08:35, C arr 09:05 local. */
    private function trip(?Driver $driver = null, bool $publish = true, int $seats = 10, string $depart = '2030-01-15 08:00', ?array $places = null): Trip
    {
        if ($places) {
            $trip = $this->trips()->createDraft($this->actor());
            foreach ($places as $place) {
                $this->trips()->addStop($trip, $this->actor(), ['location_id' => $place->id]);
            }
            $trip = $trip->fresh();
        } else {
            $trip = $this->tripWithStops(['A', 'B', 'C']);
        }
        $trip = $this->timed($trip, $depart, [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle($seats)->id, ($driver ?? $this->driverRecord)->id);
        $trip = $this->trips()->schedule($trip, $this->actor());

        return ($publish ? $this->trips()->publish($trip, $this->actor()) : $trip)->fresh();
    }

    private function join(Trip $trip, int $from, int $to, int $pax, ?User $user = null): Booking
    {
        return app(BookingService::class)->join($trip, $user ?? User::factory()->create(['status' => 'active', 'name' => 'Booker '.uniqid()]), [
            'pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => $pax,
        ]);
    }

    private function managerBooking(Trip $trip, array $data): Booking
    {
        $data['pickup_stop_id'] ??= $this->stopAt($trip, 1)->id;
        $data['dropoff_stop_id'] ??= $trip->stops()->get()->last()->id;

        return app(BookingService::class)->createForOthers($trip, $this->manager, $data);
    }

    private function refused(callable $call, ?string $message = null): void
    {
        try {
            $call();
            $this->fail('Expected the operation to be refused.');
        } catch (IllegalMovementTransition $e) {
            if ($message !== null) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    private function denied(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected an authorization refusal.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    private function err(string $key, array $replace = []): string
    {
        return __('movement.execution.errors.'.$key, $replace);
    }

    /** @return array<int, int> section → load from the counting bookings */
    private function loads(Trip $trip): array
    {
        return app(BookingService::class)->loads($trip->fresh());
    }

    // ------------------------------------------------------------------ the setting (D13)

    public function test_driver_self_service_is_off_by_default_changed_only_by_execution_managers_and_audited(): void
    {
        $this->assertFalse(MovementSettings::driverSelfService());
        $this->assertNull(Setting::query()->where('key', MovementSettings::DRIVER_SELF_SERVICE)->first());

        // movement.settings.manage only (Revision 17 item 1): movement.trips.execute alone is not enough.
        $executor = User::factory()->create(['status' => 'active']);
        $executor->givePermissionTo(\App\Modules\Movement\Support\MovementPermission::TRIPS_EXECUTE);
        $this->assertTrue($executor->fresh()->can('manageExecution', Trip::class));
        foreach ([$this->officer, $this->driverUser, User::factory()->create(['status' => 'active']), $executor->fresh()] as $user) {
            $this->denied(fn () => MovementSettings::setDriverSelfService(true, $user));
        }
        $this->assertTrue($this->manager->can('manageDriverSelfService', Trip::class));
        $inactive = $this->roleUser('movement_manager');
        $inactive->update(['status' => 'inactive']);
        $this->denied(fn () => MovementSettings::setDriverSelfService(true, $inactive->fresh()));
        $this->assertFalse(MovementSettings::driverSelfService());

        $this->assertTrue(MovementSettings::setDriverSelfService(true, $this->manager));
        $this->assertTrue(MovementSettings::driverSelfService());
        $this->assertFalse(MovementSettings::setDriverSelfService(true, $this->manager), 'no change, no audit');
        $this->assertTrue(MovementSettings::setDriverSelfService(false, $this->manager));
        $this->assertFalse(MovementSettings::driverSelfService());

        $audits = AuditLog::query()->where('action', 'settings.driver_self_service_changed')->orderBy('id')->get();
        $this->assertCount(2, $audits);
        $this->assertSame([['driver_self_service' => false], ['driver_self_service' => true], $this->manager->id], [$audits[0]->old_values, $audits[0]->new_values, (int) $audits[0]->user_id]);
        $this->assertSame([['driver_self_service' => true], ['driver_self_service' => false]], [$audits[1]->old_values, $audits[1]->new_values]);
    }

    // ------------------------------------------------------------------ who may act (D13, §14.3)

    public function test_with_self_service_off_every_driver_action_is_refused_and_managers_record_everything(): void
    {
        $trip = $this->trip();
        $booking = $this->join($trip, 1, 2, 2);
        $this->freeze('2030-01-15 08:40');

        $this->denied(fn () => $this->exec()->acknowledge($trip, $this->driverUser));
        $this->denied(fn () => $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->driverUser));
        $this->denied(fn () => $this->exec()->stopSheet($trip, $this->driverUser));
        $this->assertFalse($this->driverUser->can('execute', $trip));
        $this->assertFalse($this->driverUser->can('acknowledge', $trip));

        $this->assertTrue($this->manager->can('execute', $trip));
        $trip = $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager, $this->local('2030-01-15 08:02'));
        $this->assertSame([Trip::STATUS_IN_PROGRESS, '2030-01-15 08:02'], [$trip->status, $this->localTime($trip->actual_departure_at)]);
        $this->denied(fn () => $this->exec()->recordNoShow($booking, $this->driverUser));
        $this->exec()->recordNoShow($booking, $this->manager);
        $this->exec()->recordArrival($trip, $this->stopAt($trip, 2), $this->manager);
        $this->exec()->recordDeparture($trip, $this->stopAt($trip, 2), $this->manager);
        $trip = $this->exec()->recordArrival($trip, $this->stopAt($trip, 3), $this->manager);

        $this->assertSame([Trip::STATUS_COMPLETED, '2030-01-15 08:40', Booking::STATUS_NO_SHOW], [$trip->status, $this->localTime($trip->actual_arrival_at), $booking->fresh()->status]);
        $this->assertSame('2030-01-15 05:40:00', $trip->getRawOriginal('actual_arrival_at'), 'stored in UTC (Amman is UTC+3)');
        $this->assertSame(1, AuditLog::query()->where('action', 'trip.completed')->where('entity_id', $trip->id)->count());
    }

    public function test_with_self_service_on_a_linked_driver_acts_only_on_own_trips(): void
    {
        $this->selfService(true);
        $own = $this->trip();
        $otherDriver = $this->driver(['name' => 'No account']);
        $others = $this->trip($otherDriver, true, 10, '2030-01-15 10:00');

        $acknowledged = $this->exec()->acknowledge($own, $this->driverUser);
        $this->assertNotNull($acknowledged->driver_acknowledged_at);
        $this->assertSame($acknowledged->driver_acknowledged_at->toIso8601String(), $this->exec()->acknowledge($own, $this->driverUser)->driver_acknowledged_at->toIso8601String(), 'repeating is a no-op');
        $this->assertTrue($this->driverUser->can('acknowledge', $own));
        $this->assertFalse($this->driverUser->can('acknowledge', $others));
        $this->assertFalse($this->manager->can('acknowledge', $own), 'managers do not acknowledge for drivers');
        $this->denied(fn () => $this->exec()->acknowledge($own, $this->manager));

        // Another driver's trip, and a driver record without an account: nobody but managers can act on it.
        $this->denied(fn () => $this->exec()->acknowledge($others, $this->driverUser));
        $this->freeze('2030-01-15 10:05');
        $this->denied(fn () => $this->exec()->recordDeparture($others, $this->stopAt($others, 1), $this->driverUser));
        $unlinked = $this->roleUser('movement_driver');
        $this->denied(fn () => $this->exec()->recordDeparture($others, $this->stopAt($others, 1), $unlinked));
        $this->denied(fn () => $this->exec()->recordDeparture($own, $this->stopAt($own, 1), $unlinked));

        // Drivers record the current time only; managers may enter an earlier one.
        $this->refused(fn () => $this->exec()->recordDeparture($own, $this->stopAt($own, 1), $this->driverUser, $this->local('2030-01-15 08:00')), $this->err('driver_records_now'));
        $own = $this->exec()->recordDeparture($own, $this->stopAt($own, 1), $this->driverUser);
        $this->assertSame([Trip::STATUS_IN_PROGRESS, '2030-01-15 10:05'], [$own->status, $this->localTime($own->actual_departure_at)]);
        $this->assertSame('driver', AuditLog::query()->where('action', 'trip.stop_departure_recorded')->latest('id')->first()->new_values['recorded_as']);

        // Managers keep recording in both modes; the link must be to an active driver record.
        $this->exec()->recordArrival($own, $this->stopAt($own, 2), $this->manager);
        $this->driverRecord->update(['employment_status' => Driver::STATUS_INACTIVE]);
        $this->denied(fn () => $this->exec()->recordDeparture($own, $this->stopAt($own, 2), $this->driverUser));
        $this->driverRecord->update(['employment_status' => Driver::STATUS_ACTIVE]);
        $this->exec()->recordDeparture($own, $this->stopAt($own, 2), $this->driverUser);

        // Switched off mid-trip: the driver is refused at once.
        $this->selfService(false);
        $this->denied(fn () => $this->exec()->recordArrival($own, $this->stopAt($own, 3), $this->driverUser));
        $this->assertSame(Trip::STATUS_COMPLETED, $this->exec()->recordArrival($own, $this->stopAt($own, 3), $this->manager)->status);
    }

    public function test_changing_the_driver_clears_the_acknowledgement(): void
    {
        $this->selfService(true);
        $trip = $this->trip();
        $this->exec()->acknowledge($trip, $this->driverUser);
        $this->assertNotNull($trip->fresh()->driver_acknowledged_at);

        $this->trips()->assign($trip->fresh(), $this->actor(), $trip->vehicle_id, $this->driver()->id);
        $this->assertNull($trip->fresh()->driver_acknowledged_at);
    }

    // ------------------------------------------------------------------ transitions and refusals (§15.3)

    public function test_each_transition_and_its_refusals(): void
    {
        $trip = $this->trip(null, false); // scheduled, not published: it can start too
        $draft = $this->tripWithStops(['X', 'Y'], 5);
        $this->freeze('2030-01-15 08:10');
        [$a, $b, $c] = [$this->stopAt($trip, 1), $this->stopAt($trip, 2), $this->stopAt($trip, 3)];

        $this->refused(fn () => $this->exec()->recordDeparture($draft, $this->stopAt($draft, 1), $this->manager), $this->err('not_startable'));
        $this->refused(fn () => $this->exec()->recordArrival($trip, $a, $this->manager), $this->err('no_arrival_at_first'));
        $this->refused(fn () => $this->exec()->recordDeparture($trip, $c, $this->manager), $this->err('no_departure_at_last'));
        $this->refused(fn () => $this->exec()->recordArrival($trip, $b, $this->manager), $this->err('first_departure_first'));
        $this->refused(fn () => $this->exec()->recordDeparture($trip, $a, $this->manager, $this->local('2030-01-15 08:11')), $this->err('future'));
        $this->refused(fn () => $this->exec()->recordDeparture($trip, $this->stopAt($draft, 1), $this->manager), $this->err('stop_not_on_trip'));

        $trip = $this->exec()->recordDeparture($trip, $a, $this->manager, $this->local('2030-01-15 08:01'));
        $this->assertSame(Trip::STATUS_IN_PROGRESS, $trip->status);
        $this->refused(fn () => $this->exec()->recordDeparture($trip, $a, $this->manager), $this->err('already_recorded'));
        $this->refused(fn () => $this->exec()->recordArrival($trip, $b, $this->manager, $this->local('2030-01-15 08:00')), $this->err('before_previous', ['time' => '2030-01-15 08:01']));

        // An in-progress trip is not editable, not cancellable, not mergeable.
        $this->refused(fn () => $this->trips()->addStop($trip, $this->actor(), ['name' => 'D']), __('movement.trips.errors.not_editable'));
        $this->refused(fn () => $this->trips()->cancel($trip, $this->actor(), 'Too late'));
        $this->refused(fn () => $this->trips()->unschedule($trip, $this->actor()));

        // Skipping B is allowed; a skipped time is never back-filled.
        $this->exec()->recordArrival($trip, $c, $this->manager, $this->local('2030-01-15 08:09'));
        $trip = $trip->fresh();
        $this->assertSame([Trip::STATUS_COMPLETED, '2030-01-15 08:01', '2030-01-15 08:09'], [$trip->status, $this->localTime($trip->actual_departure_at), $this->localTime($trip->actual_arrival_at)]);
        $this->refused(fn () => $this->exec()->recordArrival($trip, $b, $this->manager, $this->local('2030-01-15 08:05')), $this->err('not_in_progress'));
        $this->refused(fn () => $this->trips()->cancel($trip, $this->actor(), 'Done already'));
        $this->assertSame([null, null], [$b->fresh()->actual_arrival_at, $b->fresh()->actual_departure_at]);
    }

    public function test_a_published_trip_starts_and_a_later_time_blocks_an_earlier_stop(): void
    {
        $trip = $this->trip();
        $this->freeze('2030-01-15 09:30');
        [$a, $b, $c] = [$this->stopAt($trip, 1), $this->stopAt($trip, 2), $this->stopAt($trip, 3)];
        $this->assertSame(Trip::STATUS_PUBLISHED, $trip->status);
        $this->exec()->recordDeparture($trip, $a, $this->manager, $this->local('2030-01-15 09:00'));
        $this->exec()->recordDeparture($trip, $b, $this->manager, $this->local('2030-01-15 09:20')); // arrival skipped
        $this->refused(fn () => $this->exec()->recordArrival($trip, $b, $this->manager, $this->local('2030-01-15 09:10')), $this->err('out_of_order'));
        $this->assertFalse(Trip::query()->find($trip->id)->isJoinable(), 'an in-progress trip is never joinable');
        $this->refused(fn () => $this->join($trip->fresh(), 2, 3, 1), __('movement.bookings.errors.not_joinable'));
        $this->assertSame(Trip::STATUS_COMPLETED, $this->exec()->recordArrival($trip, $c, $this->manager)->status);
    }

    // ------------------------------------------------------------------ no-shows (§13.6, D21)

    public function test_no_show_timing_seats_stay_counted_and_managers_correct_it(): void
    {
        $this->selfService(true);
        $trip = $this->trip();
        $atA = $this->join($trip, 1, 3, 2);
        $atB = $this->join($trip, 2, 3, 3);
        $before = $this->loads($trip);
        $this->assertSame([1 => 2, 2 => 5], $before);

        $this->freeze('2030-01-15 07:50');
        $this->refused(fn () => $this->exec()->recordNoShow($atA, $this->manager), $this->err('no_show_trip_status'));
        $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager);
        $this->freeze('2030-01-15 08:05');
        // B's pickup: not yet departed (planned 08:40 with the running buffer and dwell, nothing recorded).
        $this->refused(fn () => $this->exec()->recordNoShow($atB, $this->driverUser), $this->err('no_show_too_early', ['time' => '2030-01-15 08:40']));
        // A's pickup departed at 07:50 (actual), so the driver may mark it.
        $this->assertSame(Booking::STATUS_NO_SHOW, $this->exec()->recordNoShow($atA, $this->driverUser)->status);
        $this->refused(fn () => $this->exec()->recordNoShow($atA, $this->manager), $this->err('no_show_not_confirmed'));
        $this->freeze('2030-01-15 08:41'); // B's planned departure has passed
        $this->exec()->recordNoShow($atB, $this->manager);
        $this->assertSame($before, $this->loads($trip), 'no-show seats stay counted for the whole span (D21)');

        // Corrections: managers only, with a reason, audited.
        $this->denied(fn () => $this->exec()->revokeNoShow($atA, $this->driverUser, 'Was there'));
        $this->refused(fn () => $this->exec()->revokeNoShow($atA, $this->manager, '  '), $this->err('reason_required'));
        $this->assertSame(Booking::STATUS_CONFIRMED, $this->exec()->revokeNoShow($atA, $this->manager, 'Boarded late')->status);
        $this->refused(fn () => $this->exec()->revokeNoShow($atA, $this->manager, 'Again'), $this->err('not_no_show'));
        $audit = AuditLog::query()->where('action', 'booking.no_show_corrected')->sole();
        $this->assertEquals(['status' => Booking::STATUS_CONFIRMED, 'comment' => 'Boarded late'], $audit->new_values);
        $this->assertSame('driver', AuditLog::query()->where('action', 'booking.no_show')->where('entity_id', $atA->id)->sole()->new_values['recorded_as']);
    }

    // ------------------------------------------------------------------ corrections

    public function test_managers_correct_recorded_times_with_a_reason_in_order(): void
    {
        $this->selfService(true);
        $trip = $this->trip();
        $this->freeze('2030-01-15 09:10');
        [$a, $b, $c] = [$this->stopAt($trip, 1), $this->stopAt($trip, 2), $this->stopAt($trip, 3)];
        $this->exec()->recordDeparture($trip, $a, $this->manager, $this->local('2030-01-15 08:00'));
        $this->exec()->recordArrival($trip, $b, $this->manager, $this->local('2030-01-15 08:30'));
        $this->exec()->recordArrival($trip, $c, $this->manager, $this->local('2030-01-15 09:00'));

        $this->denied(fn () => $this->exec()->correctTime($trip, $a, TripExecutionService::DEPARTURE, $this->local('2030-01-15 08:03'), $this->driverUser, 'Typo'));
        $this->refused(fn () => $this->exec()->correctTime($trip, $a, TripExecutionService::DEPARTURE, $this->local('2030-01-15 08:03'), $this->manager, ''), $this->err('reason_required'));
        $this->refused(fn () => $this->exec()->correctTime($trip, $a, TripExecutionService::DEPARTURE, $this->local('2030-01-15 08:31'), $this->manager, 'Typo'), $this->err('correction_order'));
        $this->refused(fn () => $this->exec()->correctTime($trip, $b, TripExecutionService::DEPARTURE, $this->local('2030-01-15 08:40'), $this->manager, 'Typo'), $this->err('not_recorded'));
        $this->refused(fn () => $this->exec()->correctTime($trip, $c, TripExecutionService::ARRIVAL, $this->local('2030-01-15 09:11'), $this->manager, 'Typo'), $this->err('future'));

        $trip = $this->exec()->correctTime($trip, $a, TripExecutionService::DEPARTURE, $this->local('2030-01-15 08:03'), $this->manager, 'Typo');
        $trip = $this->exec()->correctTime($trip, $c, TripExecutionService::ARRIVAL, $this->local('2030-01-15 08:58'), $this->manager, 'Clock');
        $this->assertSame(['2030-01-15 08:03', '2030-01-15 08:58', Trip::STATUS_COMPLETED], [$this->localTime($trip->actual_departure_at), $this->localTime($trip->actual_arrival_at), $trip->status]);
        $audit = AuditLog::query()->where('action', 'trip.stop_time_corrected')->orderBy('id')->first();
        // assertEquals: the JSON column does not keep key order.
        $this->assertEquals([['stop_id' => $a->id, 'actual_departure_at' => '2030-01-15 05:00:00'], ['stop_id' => $a->id, 'actual_departure_at' => '2030-01-15 05:03:00', 'comment' => 'Typo']], [$audit->old_values, $audit->new_values]);
    }

    // ------------------------------------------------------------------ fulfilment (§8.5)

    public function test_completing_the_serving_trip_makes_the_request_fulfilment_completed(): void
    {
        $leg = $this->approvedLeg(4, '2030-01-15 12:00');
        $trip = $this->tripWithStops(['A', 'B', 'C']);
        $trip = $this->timed($trip, '2030-01-15 08:00', [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $this->driverRecord->id);
        $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 3), 4, $this->actor());
        $this->trips()->schedule($trip->fresh(), $this->actor());
        $request = fn () => MovementRequest::query()->findOrFail($leg->movement_request_id);
        $this->assertSame(MovementRequest::FULFILMENT_SCHEDULED, $request()->fulfilment_status);

        $this->freeze('2030-01-15 09:10');
        $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager, $this->local('2030-01-15 08:00'));
        $this->assertSame(MovementRequest::FULFILMENT_SCHEDULED, $request()->fulfilment_status);
        $this->exec()->recordArrival($trip, $this->stopAt($trip, 3), $this->manager);
        $this->assertSame(MovementRequest::FULFILMENT_COMPLETED, $request()->fulfilment_status);
        $this->assertNull($request()->fulfilment_dropped_at);
    }

    // ------------------------------------------------------------------ manager-created bookings (Revision 16 item 7)

    public function test_on_behalf_and_walk_in_bookings_use_the_seat_check(): void
    {
        $trip = $this->trip(null, true, 10);
        $booker = User::factory()->create(['status' => 'active', 'name' => 'Behalf Booker']);
        $this->assertTrue($this->manager->can('createForOthers', [Booking::class, $trip]));
        $this->assertFalse($this->officer->can('createForOthers', [Booking::class, $trip]));

        $behalf = $this->managerBooking($trip, ['booked_by_user_id' => $booker->id, 'passenger_count' => 6]);
        $this->assertSame([Booking::SOURCE_MANAGER, Booking::STATUS_CONFIRMED, $booker->id, $this->manager->id], [$behalf->source, $behalf->status, (int) $behalf->booked_by_user_id, (int) $behalf->decided_by]);

        $this->refused(fn () => $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 2]), __('movement.bookings.errors.walk_in_note_required'));
        $this->refused(fn () => $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 5, 'notes' => 'Two teachers, 0790000000']), __('movement.trips.errors.no_seats', ['available' => 4]));
        $walkIn = $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 4, 'notes' => 'Two teachers, 0790000000']);
        $this->assertSame([$this->manager->id, 'Two teachers, 0790000000'], [(int) $walkIn->booked_by_user_id, $walkIn->notes]);
        $this->assertSame([1 => 10, 2 => 10], $this->loads($trip));
        $this->refused(fn () => $this->managerBooking($trip, ['booked_by_user_id' => $booker->id, 'passenger_count' => 1]), __('movement.trips.errors.no_seats', ['available' => 0]));

        $inactive = User::factory()->create(['status' => 'inactive']);
        $this->refused(fn () => $this->managerBooking($trip, ['booked_by_user_id' => $inactive->id, 'passenger_count' => 1]), __('movement.bookings.errors.booker_inactive'));
        $this->refused(fn () => $this->managerBooking($trip, ['booked_by_user_id' => $booker->id, 'passenger_count' => 0]), __('movement.bookings.errors.pax_min'));
        $this->assertFalse(AuditLog::query()->where('action', 'booking.created_by_manager')->get()->contains(fn ($a) => str_contains(json_encode($a->new_values), 'teachers')), 'the contact note stays out of the audit');

        // Idempotent by client token; joining switches and the booking close time do not apply.
        $this->trips()->setAllowsJoin($trip, $this->actor(), false);
        app(BookingService::class)->cancel($behalf, $this->manager, true, 'Plans changed');
        $this->assertSame(Booking::STATUS_CANCELLED, $behalf->fresh()->status, 'managers cancel manager bookings with a reason');
        $this->refused(fn () => app(BookingService::class)->cancel($walkIn, $this->manager, false), __('movement.bookings.errors.not_join_booking'));
        $token = (string) \Illuminate\Support\Str::uuid();
        $first = app(BookingService::class)->createForOthers($trip, $this->manager, ['booked_by_user_id' => $booker->id, 'passenger_count' => 2, 'pickup_stop_id' => $this->stopAt($trip, 2)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id], $token);
        $again = app(BookingService::class)->createForOthers($trip, $this->manager, ['booked_by_user_id' => $booker->id, 'passenger_count' => 2, 'pickup_stop_id' => $this->stopAt($trip, 2)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id], $token);
        $this->assertSame($first->id, $again->id);

        // Not on a trip without seats. After the start (Revision 17 item 4): only from a stop not yet departed or passed.
        $draft = $this->tripWithStops(['X', 'Y']);
        $this->refused(fn () => $this->managerBooking($draft, ['booked_by_user_id' => $booker->id, 'passenger_count' => 1, 'pickup_stop_id' => $this->stopAt($draft, 1)->id, 'dropoff_stop_id' => $this->stopAt($draft, 2)->id]), __('movement.bookings.errors.not_manager_bookable'));
        $this->freeze('2030-01-15 08:01');
        $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager);
        $this->refused(fn () => $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 1, 'notes' => 'Late walk-in']), __('movement.bookings.errors.pickup_departed'));
        $atB = $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 4, 'notes' => 'Walk-in at B', 'pickup_stop_id' => $this->stopAt($trip, 2)->id]);
        $this->assertSame(Booking::STATUS_CONFIRMED, $atB->status);
        $this->refused(fn () => $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 1, 'notes' => 'Too many', 'pickup_stop_id' => $this->stopAt($trip, 2)->id]), __('movement.trips.errors.no_seats', ['available' => 0]));
        $this->exec()->recordArrival($trip, $this->stopAt($trip, 2), $this->manager); // arrived, not yet departed: still open
        $this->assertSame(Booking::STATUS_CANCELLED, app(BookingService::class)->cancel($atB, $this->manager, true, 'Left')->status, 'managers cancel a walk-in on a running trip');
        $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 1, 'notes' => 'At B, arrived', 'pickup_stop_id' => $this->stopAt($trip, 2)->id]);
        $this->exec()->recordArrival($trip, $this->stopAt($trip, 3), $this->manager); // B skipped on departure; C reached
        $this->refused(fn () => $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 1, 'notes' => 'Too late']), __('movement.bookings.errors.not_manager_bookable'));
    }

    public function test_the_contact_note_is_shown_to_managers_only_and_booker_names_to_the_driver_only_with_self_service(): void
    {
        $trip = $this->trip();
        $booker = User::factory()->create(['status' => 'active', 'name' => 'Behalf Booker']);
        $this->managerBooking($trip, ['booked_by_user_id' => $booker->id, 'passenger_count' => 2, 'notes' => 'NOTE-SECRET-behalf']);
        $this->managerBooking($trip, ['walk_in' => true, 'passenger_count' => 1, 'notes' => 'NOTE-SECRET-walkin']);
        $joiner = User::factory()->create(['status' => 'active', 'name' => 'Joining Booker']);
        $this->join($trip, 2, 3, 1, $joiner);

        foreach ([$booker, $joiner, $this->officer] as $user) {
            $this->actingAs($user)->get(route('movement.bookings.index'))->assertOk()->assertDontSee('NOTE-SECRET', false);
            $page = $this->actingAs($user)->get(route('movement.published.show', $trip))->assertOk()->assertDontSee('NOTE-SECRET', false);
            if ($user->isNot($booker)) {
                $page->assertDontSee('Behalf Booker'); // the header shows the signed-in user's own name
            }
        }
        $this->actingAs($this->manager)->get(route('movement.bookings.manage'))->assertOk()->assertSee('NOTE-SECRET-behalf')->assertSee('NOTE-SECRET-walkin');

        // Driver sheet: refused while self-service is off; with it on, booker names and counts, no notes.
        $this->denied(fn () => $this->exec()->stopSheet($trip, $this->driverUser));
        $managerSheet = $this->exec()->stopSheet($trip, $this->manager);
        $this->assertSame(['Behalf Booker', $this->manager->name], array_column($managerSheet[0]['boarding'], 'booker'));
        $this->assertSame('NOTE-SECRET-behalf', $managerSheet[0]['boarding'][0]['notes']);

        $this->selfService(true);
        $sheet = $this->exec()->stopSheet($trip, $this->driverUser);
        $this->assertSame([['Behalf Booker', 2], [$this->manager->name, 1]], array_map(fn ($l) => [$l['booker'], $l['passengers']], $sheet[0]['boarding']));
        $this->assertSame([['Joining Booker', 1]], array_map(fn ($l) => [$l['booker'], $l['passengers']], $sheet[1]['boarding']));
        $this->assertCount(3, $sheet[2]['alighting']);
        $this->assertStringNotContainsString('NOTE-SECRET', json_encode(array_map(fn ($s) => [$s['boarding'], $s['alighting']], $sheet)));
        $this->denied(fn () => $this->exec()->stopSheet($this->trip($this->driver(), true, 10, '2030-01-15 11:00'), $this->driverUser));
        $this->assertSame(['Behalf Booker', $this->manager->name], array_column($this->exec()->stopSheet($trip, $this->manager)[0]['boarding'], 'booker'), 'managers see names in both modes');
    }

    // ------------------------------------------------------------------ merge with a manager booking; revert guard (§12.4)

    public function test_a_merge_moves_a_manager_booking_and_a_revert_is_refused_once_the_target_has_a_recorded_time(): void
    {
        [$a, $b, $c] = [
            Location::create(['name_en' => 'A', 'name_ar' => 'A', 'latitude' => 31.95, 'longitude' => 35.91, 'is_active' => true]),
            Location::create(['name_en' => 'B', 'name_ar' => 'B', 'latitude' => 32.07, 'longitude' => 36.09, 'is_active' => true]),
            Location::create(['name_en' => 'C', 'name_ar' => 'C', 'latitude' => 32.56, 'longitude' => 35.85, 'is_active' => true]),
        ];
        $target = $this->trip(null, true, 20, '2030-01-15 08:00', [$a, $b, $c]);
        $source = $this->trip($this->driver(), true, 10, '2030-01-15 08:30', [$a, $b, $c]);
        $walkIn = $this->managerBooking($source, ['walk_in' => true, 'passenger_count' => 3, 'notes' => 'Walk-in group']);

        $merges = app(TripMergeService::class);
        $preview = $merges->preview($target, [$source->id], $this->manager);
        $this->assertTrue($preview['ok'], json_encode($preview));
        $merges->merge($target, [$source->id], $this->manager, 'Consolidate', $preview['version']);
        $walkIn = $walkIn->fresh();
        $this->assertSame([$target->id, $this->stopAt($target, 1)->id, $this->stopAt($target, 3)->id, Booking::STATUS_CONFIRMED], [(int) $walkIn->movement_trip_id, (int) $walkIn->pickup_stop_id, (int) $walkIn->dropoff_stop_id, $walkIn->status]);

        $merge = TripMerge::query()->sole();
        TripStop::query()->whereKey($this->stopAt($target, 1)->id)->update(['actual_departure_at' => now()]); // defensive guard only
        $this->refused(fn () => $merges->revert($merge, $this->manager, 'Undo'), __('movement.merge.errors.revert_target_executed'));
        TripStop::query()->whereKey($this->stopAt($target, 1)->id)->update(['actual_departure_at' => null]);

        $merges->revert($merge, $this->manager, 'Undo');
        $this->assertSame($source->id, (int) $walkIn->fresh()->movement_trip_id, 'the manager booking moves back with the revert');
    }

    // ------------------------------------------------------------------ schedule visibility (Revision 16 item 5)

    public function test_in_progress_trips_are_public_and_completed_ones_only_for_bookers_and_planners(): void
    {
        $published = $this->trip(null, true, 10, '2030-01-15 06:00');
        $running = $this->trip($this->driver(), true, 10, '2030-01-15 06:10');
        $done = $this->trip($this->driver(), true, 10, '2030-01-15 06:20');
        $doneUnbooked = $this->trip($this->driver(), true, 10, '2030-01-15 06:30');
        $booker = User::factory()->create(['status' => 'active']);
        $this->join($done, 1, 3, 1, $booker);

        $this->freeze('2030-01-15 07:30');
        foreach ([$running, $done, $doneUnbooked] as $trip) {
            $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager, $trip->planned_departure_at);
        }
        foreach ([$done, $doneUnbooked] as $trip) {
            $this->exec()->recordArrival($trip, $this->stopAt($trip, 3), $this->manager);
        }

        $ids = fn (User $user) => $this->actingAs($user)->get(route('movement.schedule', ['from_date' => '2030-01-15', 'to_date' => '2030-01-16']))
            ->assertOk()->viewData('rows')->pluck('id')->sort()->values()->all();
        $other = User::factory()->create(['status' => 'active']);
        $this->assertSame([$published->id, $running->id], $ids($other));
        $this->assertSame([$published->id, $running->id, $done->id], $ids($booker));
        $this->assertSame([$published->id, $running->id, $done->id, $doneUnbooked->id], $ids($this->manager));

        $this->actingAs($other)->get(route('movement.published.show', $running))->assertOk();
        $this->actingAs($other)->get(route('movement.published.show', $done))->assertNotFound();
        $this->actingAs($booker)->get(route('movement.published.show', $done))->assertOk();
        $this->actingAs($this->manager)->get(route('movement.published.show', $doneUnbooked))->assertOk();
    }
}
