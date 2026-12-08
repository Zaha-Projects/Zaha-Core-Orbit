<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\AuditLog;
use App\Models\InAppNotification;
use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Support\MovementPermission;
use App\Modules\Movement\Support\MovementSettings;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 9B screens (plan §16 screens 8 and 14, §15.3; Revisions 16–17): the planner's execution panel, the driver
 * workspace (only while driver self-service is on), the settings switch (movement.settings.manage, audited), the
 * started/completed notifications and the driver links, the trip list and booking source filters, the Overview's
 * late-trip conflict, and CSRF. Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementTripExecutionHttpTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $manager;
    private User $otherManager;
    private User $driverUser;
    private Driver $driverRecord;
    private User $officer;
    private User $planner;
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
        $this->otherManager = $this->roleUser('movement_manager');
        $this->officer = $this->roleUser('relations_officer');
        $this->superAdmin = $this->roleUser('super_admin');
        $this->driverUser = $this->roleUser('movement_driver');
        $this->driverRecord = $this->driver(['user_id' => $this->driverUser->id, 'name' => 'Linked Driver']);
        $this->planner = User::factory()->create(['status' => 'active']);
        $this->planner->givePermissionTo(MovementPermission::TRIPS_PLAN);
        $this->planner = $this->planner->fresh();
        $this->freeze('2030-01-10 09:00');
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

    private function selfService(bool $on): void
    {
        MovementSettings::setDriverSelfService($on, $this->manager);
    }

    /** A → B → C published, A dep 08:00, B arr 08:30 (+ buffer), C arr ~09:10 local on 2030-01-15. */
    private function trip(?Driver $driver = null, string $depart = '2030-01-15 08:00', bool $publish = true): Trip
    {
        $trip = $this->timed($this->tripWithStops(['A', 'B', 'C']), $depart, [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, ($driver ?? $this->driverRecord)->id);
        $trip = $this->trips()->schedule($trip, $this->actor());

        return ($publish ? $this->trips()->publish($trip, $this->actor()) : $trip)->fresh();
    }

    private function join(Trip $trip, int $from, int $to, int $pax, ?User $user = null): Booking
    {
        return app(BookingService::class)->join($trip, $user ?? User::factory()->create(['status' => 'active', 'name' => 'Booker '.uniqid()]), [
            'pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => $pax,
        ]);
    }

    private function walkIn(Trip $trip, string $note = 'Two visitors, call 0790000000'): Booking
    {
        return app(BookingService::class)->createForOthers($trip, $this->manager, [
            'walk_in' => true, 'pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id,
            'passenger_count' => 2, 'notes' => $note,
        ]);
    }

    private function exec(): TripExecutionService
    {
        return app(TripExecutionService::class);
    }

    private function notices(User $user, string $type)
    {
        return InAppNotification::query()->where('user_id', $user->id)->where('type', $type)->orderBy('id')->get();
    }

    private function panel(Trip $trip): string
    {
        return route('movement.trips.show', $trip).'#trip-execution';
    }

    // ------------------------------------------------------------------ planner execution panel (screen 8)

    public function test_the_execution_panel_is_shown_to_execution_managers_with_booker_names_and_the_contact_note(): void
    {
        $trip = $this->trip();
        $this->join($trip, 1, 3, 3, User::factory()->create(['status' => 'active', 'name' => 'Panel Booker']));
        $this->walkIn($trip, 'Guest delegation contact');

        $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk()
            ->assertSee('data-trip-execution', false)
            ->assertSee('Panel Booker')
            ->assertSee('Guest delegation contact')
            ->assertSee(__('movement.execution.confirm_start'))
            ->assertSee(route('movement.trips.execution.record', $trip), false)
            ->assertSee(route('movement.trips.execution.bookings.store', $trip), false)
            ->assertSee('movement-execution.js', false);

        // Planning alone (movement.trips.plan) opens the planner but not the panel.
        $this->actingAs($this->planner)->get(route('movement.trips.show', $trip))->assertOk()
            ->assertDontSee('data-trip-execution', false)
            ->assertDontSee('Guest delegation contact');
        $this->actingAs($this->officer)->get(route('movement.trips.show', $trip))->assertForbidden();
    }

    public function test_managers_record_correct_and_complete_from_the_panel_and_others_are_refused(): void
    {
        $trip = $this->trip();
        $this->freeze('2030-01-15 08:02');

        foreach ([$this->planner, $this->officer, $this->driverUser] as $user) {
            $this->actingAs($user)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure'])->assertForbidden();
        }
        $this->assertSame(Trip::STATUS_PUBLISHED, $trip->fresh()->status);

        // Validation: the event, the time format; a stop of another trip is not found.
        $this->actingAs($this->manager)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'start'])->assertSessionHasErrors('event');
        $this->actingAs($this->manager)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure', 'at' => '15/01/2030 08:00'])->assertSessionHasErrors('at');
        $other = $this->trip(null, '2030-01-16 08:00');
        $this->actingAs($this->manager)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($other, 1)->id, 'event' => 'departure'])->assertNotFound();

        // An empty time is now; a local time is stored in UTC; a refusal comes back under "execution".
        $this->actingAs($this->manager)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure'])
            ->assertRedirect($this->panel($trip))->assertSessionHas('success', __('movement.execution.flash.recorded'));
        $this->assertSame([Trip::STATUS_IN_PROGRESS, '2030-01-15 08:02'], [$trip->fresh()->status, $this->localTime($trip->fresh()->actual_departure_at)]);
        $this->actingAs($this->manager)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($trip, 2)->id, 'event' => 'arrival', 'at' => '2030-01-15 09:30'])
            ->assertRedirect($this->panel($trip))->assertSessionHasErrors(['execution' => __('movement.execution.errors.future')]);

        // Corrections need a reason and are audited; non-managers are refused.
        $this->actingAs($this->manager)->post(route('movement.trips.execution.correct', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure', 'at' => '2030-01-15 08:01'])->assertSessionHasErrors('reason');
        $this->actingAs($this->planner)->post(route('movement.trips.execution.correct', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure', 'at' => '2030-01-15 08:01', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.trips.execution.correct', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure', 'at' => '2030-01-15 08:01', 'reason' => 'Driver radioed in'])
            ->assertRedirect($this->panel($trip))->assertSessionHas('success', __('movement.execution.flash.corrected'));
        $this->assertSame('2030-01-15 08:01', $this->localTime($trip->fresh()->actual_departure_at));
        $this->assertSame(1, AuditLog::query()->where('action', 'trip.stop_time_corrected')->count());

        $this->freeze('2030-01-15 09:20');
        $page = $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk();
        $page->assertSee(__('movement.execution.confirm_complete'))->assertDontSee(__('movement.execution.confirm_start'));
        $this->actingAs($this->manager)->post(route('movement.trips.execution.record', $trip), ['stop_id' => $this->stopAt($trip, 3)->id, 'event' => 'arrival'])->assertSessionHasNoErrors();
        $this->assertSame(Trip::STATUS_COMPLETED, $trip->fresh()->status);
    }

    public function test_no_shows_and_their_correction_from_the_panel(): void
    {
        $trip = $this->trip();
        $booking = $this->join($trip, 1, 3, 2);
        $other = $this->trip(null, '2030-01-16 08:00');
        $this->freeze('2030-01-15 08:05');
        $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager);

        $this->actingAs($this->planner)->post(route('movement.trips.execution.no-show', [$trip, $booking]))->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.trips.execution.no-show', [$other, $booking]))->assertNotFound();
        $this->actingAs($this->manager)->post(route('movement.trips.execution.no-show', [$trip, $booking]))
            ->assertRedirect($this->panel($trip))->assertSessionHas('success', __('movement.execution.flash.no_show'));
        $this->assertSame(Booking::STATUS_NO_SHOW, $booking->fresh()->status);

        $this->actingAs($this->manager)->post(route('movement.trips.execution.revoke-no-show', [$trip, $booking]), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->manager)->post(route('movement.trips.execution.revoke-no-show', [$trip, $booking]), ['reason' => 'Boarded late'])
            ->assertSessionHas('success', __('movement.execution.flash.no_show_revoked'));
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_on_behalf_and_walk_in_bookings_from_the_panel_and_cancelling_them(): void
    {
        $trip = $this->trip();
        $booker = User::factory()->create(['status' => 'active', 'name' => 'Searchable Person', 'email' => 'searchable@example.test']);

        // Booker search: active users by name or email, for booking managers only.
        $this->actingAs($this->manager)->get(route('movement.trips.show', ['trip' => $trip, 'booker_search' => 'Searchable']))->assertOk()
            ->assertSee('searchable@example.test');
        $this->actingAs($this->planner)->get(route('movement.trips.show', ['trip' => $trip, 'booker_search' => 'Searchable']))->assertOk()
            ->assertDontSee('searchable@example.test');

        $base = ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id, 'passenger_count' => 2];
        $this->actingAs($this->planner)->post(route('movement.trips.execution.bookings.store', $trip), $base + ['mode' => 'walk_in', 'notes' => 'n'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.store', $trip), $base + ['mode' => 'walk_in'])->assertSessionHasErrors('notes');
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.store', $trip), $base + ['mode' => 'on_behalf'])->assertSessionHasErrors('booked_by_user_id');
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.store', $trip), ['mode' => 'teleport', 'passenger_count' => 0] + $base)->assertSessionHasErrors(['mode', 'passenger_count']);
        $this->assertSame(0, Booking::query()->where('source', Booking::SOURCE_MANAGER)->count());

        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.store', $trip), $base + ['mode' => 'on_behalf', 'booked_by_user_id' => $booker->id])
            ->assertRedirect($this->panel($trip))->assertSessionHas('success', __('movement.execution.flash.booking_added'));
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.store', $trip), $base + ['mode' => 'walk_in', 'notes' => 'Visitor from HQ'])
            ->assertSessionHasNoErrors();
        $bookings = Booking::query()->where('source', Booking::SOURCE_MANAGER)->orderBy('id')->get();
        $this->assertSame([$booker->id, $this->manager->id], $bookings->pluck('booked_by_user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([Booking::STATUS_CONFIRMED, Booking::STATUS_CONFIRMED], $bookings->pluck('status')->all());
        // The contact note is never written to the audit log.
        $this->assertStringNotContainsString('Visitor from HQ', AuditLog::query()->where('action', 'booking.created_by_manager')->get()->toJson());

        // Seats: 10 offered, 4 taken; 7 more is refused under the lock.
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.store', $trip), ['passenger_count' => 7, 'mode' => 'walk_in', 'notes' => 'Group'] + $base)
            ->assertSessionHasErrors('execution');

        // Cancelling: a reason, manager-source bookings only, booking managers only.
        $join = $this->join($trip, 1, 2, 1);
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.cancel', [$trip, $bookings[1]]), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->planner)->post(route('movement.trips.execution.bookings.cancel', [$trip, $bookings[1]]), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.cancel', [$trip, $join]), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->manager)->post(route('movement.trips.execution.bookings.cancel', [$trip, $bookings[1]]), ['reason' => 'Visit postponed'])
            ->assertSessionHas('success', __('movement.execution.flash.booking_cancelled'));
        $this->assertSame(Booking::STATUS_CANCELLED, $bookings[1]->fresh()->status);
    }

    // ------------------------------------------------------------------ driver workspace (screen 14)

    public function test_with_self_service_off_the_workspace_refuses_everyone_and_has_no_sidebar_item(): void
    {
        $trip = $this->trip();
        foreach ([$this->driverUser, $this->superAdmin, $this->manager, $this->officer] as $user) {
            $this->actingAs($user)->get(route('movement.driver.index'))->assertForbidden();
            $this->actingAs($user)->get(route('movement.driver.trips.show', $trip))->assertForbidden();
            $this->actingAs($user)->post(route('movement.driver.trips.acknowledge', $trip))->assertForbidden();
            $this->actingAs($user)->post(route('movement.driver.trips.record', $trip), ['stop_id' => $this->stopAt($trip, 1)->id, 'event' => 'departure'])->assertForbidden();
        }
        $this->assertNull($trip->fresh()->driver_acknowledged_at);
        $this->actingAs($this->manager)->get(route('movement.overview'))->assertOk()->assertDontSee('href="'.route('movement.driver.index').'"', false);
    }

    public function test_with_self_service_on_a_linked_driver_uses_the_workspace_on_own_trips_only(): void
    {
        $this->selfService(true);
        $own = $this->trip();
        $others = $this->trip($this->driver(['name' => 'Someone else']), '2030-01-15 10:00');
        $this->join($own, 1, 3, 3, User::factory()->create(['status' => 'active', 'name' => 'Visible Booker']));
        $this->walkIn($own, 'Manager only note');

        $this->actingAs($this->driverUser)->get(route('movement.overview'))->assertSee('href="'.route('movement.driver.index').'"', false);
        $this->actingAs($this->driverUser)->get(route('movement.driver.index'))->assertOk()
            ->assertSee($own->reference_no)->assertDontSee($others->reference_no);
        $this->actingAs($this->driverUser)->get(route('movement.driver.trips.show', $own))->assertOk()
            ->assertSee('Visible Booker')->assertDontSee('Manager only note')->assertSee('google.com/maps', false);
        $this->actingAs($this->driverUser)->get(route('movement.driver.trips.show', $others))->assertForbidden();

        // Holding the permission without a linked driver record is not enough (super_admin, managers).
        foreach ([$this->superAdmin, $this->manager] as $user) {
            $this->actingAs($user)->get(route('movement.driver.index'))->assertForbidden();
            $this->actingAs($user)->get(route('movement.driver.trips.show', $own))->assertForbidden();
        }

        $this->actingAs($this->driverUser)->post(route('movement.driver.trips.acknowledge', $own))
            ->assertRedirect(route('movement.driver.trips.show', $own))->assertSessionHas('success', __('movement.execution.flash.acknowledged'));
        $this->assertNotNull($own->fresh()->driver_acknowledged_at);
        $this->actingAs($this->driverUser)->post(route('movement.driver.trips.acknowledge', $others))->assertForbidden();

        $this->freeze('2030-01-15 08:03');
        $this->actingAs($this->driverUser)->post(route('movement.driver.trips.record', $own), ['stop_id' => $this->stopAt($own, 1)->id, 'event' => 'sideways'])->assertSessionHasErrors('event');
        $this->actingAs($this->driverUser)->post(route('movement.driver.trips.record', $own), ['stop_id' => $this->stopAt($own, 1)->id, 'event' => 'departure', 'at' => '2030-01-15 07:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2030-01-15 08:03', $this->localTime($own->fresh()->actual_departure_at), 'drivers record the current time; a sent time is ignored');
        $this->assertSame(Trip::STATUS_IN_PROGRESS, $own->fresh()->status);

        // Switched off: refused at once, and the sidebar item disappears.
        $this->selfService(false);
        $this->actingAs($this->driverUser)->get(route('movement.driver.trips.show', $own))->assertForbidden();
        $this->actingAs($this->driverUser)->post(route('movement.driver.trips.record', $own), ['stop_id' => $this->stopAt($own, 2)->id, 'event' => 'arrival'])->assertForbidden();
        $this->actingAs($this->driverUser)->get(route('movement.overview'))->assertDontSee('href="'.route('movement.driver.index').'"', false);
    }

    // ------------------------------------------------------------------ settings switch (Revision 17 item 1)

    public function test_the_settings_switch_needs_settings_manage_and_is_audited(): void
    {
        $executor = User::factory()->create(['status' => 'active']);
        $executor->givePermissionTo(MovementPermission::TRIPS_EXECUTE);
        foreach ([$this->officer, $this->driverUser, $this->planner, $executor->fresh()] as $user) {
            $this->actingAs($user)->get(route('movement.settings.edit'))->assertForbidden();
            $this->actingAs($user)->put(route('movement.settings.update'), ['driver_self_service' => '1'])->assertForbidden();
        }
        $this->assertFalse(MovementSettings::driverSelfService());
        $this->actingAs($this->officer)->get(route('movement.overview'))->assertDontSee('href="'.route('movement.settings.edit').'"', false);

        $this->actingAs($this->manager)->get(route('movement.settings.edit'))->assertOk()
            ->assertSee(__('movement.settings.driver_self_service'))->assertSee(__('movement.settings.no_history'));
        $this->actingAs($this->manager)->get(route('movement.overview'))->assertSee('href="'.route('movement.settings.edit').'"', false);
        $this->actingAs($this->manager)->put(route('movement.settings.update'), [])->assertSessionHasErrors('driver_self_service');
        $this->actingAs($this->manager)->put(route('movement.settings.update'), ['driver_self_service' => 'maybe'])->assertSessionHasErrors('driver_self_service');

        $this->actingAs($this->manager)->put(route('movement.settings.update'), ['driver_self_service' => '1'])
            ->assertRedirect(route('movement.settings.edit'))->assertSessionHas('success', __('movement.settings.flash.saved'));
        $this->assertTrue(MovementSettings::driverSelfService());
        $this->actingAs($this->manager)->put(route('movement.settings.update'), ['driver_self_service' => '1'])->assertSessionHasNoErrors();
        $audits = AuditLog::query()->where('action', 'settings.driver_self_service_changed')->get();
        $this->assertCount(1, $audits, 'only a real change is audited');
        $this->assertSame($this->manager->id, (int) $audits[0]->user_id);
        $this->actingAs($this->manager)->get(route('movement.settings.edit'))->assertOk()->assertDontSee(__('movement.settings.no_history'))->assertSee($this->manager->name);
    }

    // ------------------------------------------------------------------ notifications (§15.3)

    public function test_started_and_completed_notify_managers_and_request_owners_never_the_actor(): void
    {
        $leg = $this->approvedLeg(2, '2030-01-15 12:00');
        $trip = $this->timed($this->tripWithStops(['A', 'B', 'C']), '2030-01-15 08:00', [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $this->driverRecord->id);
        $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 3), 2, $this->actor());
        $trip = $this->trips()->schedule($trip->fresh(), $this->actor())->fresh();
        $requester = $leg->request->requester;
        $joiner = User::factory()->create(['status' => 'active']);
        $this->trips()->publish($trip, $this->actor());
        $this->join($trip->fresh(), 1, 3, 1, $joiner);

        $this->freeze('2030-01-15 08:01');
        $this->exec()->recordDeparture($trip->fresh(), $this->stopAt($trip, 1), $this->manager);
        $this->assertCount(0, $this->notices($this->manager, 'movement.trip.started'), 'the actor is never notified');
        $started = $this->notices($this->otherManager, 'movement.trip.started')->sole();
        $this->assertSame(route('movement.trips.show', $trip), $started->action_url);
        $this->assertStringContainsString($trip->reference_no, $started->message);
        foreach ([$requester, $joiner, $this->driverUser] as $user) {
            $this->assertCount(0, $this->notices($user, 'movement.trip.started'));
        }

        $this->freeze('2030-01-15 09:30');
        $this->exec()->recordArrival($trip->fresh(), $this->stopAt($trip, 3), $this->otherManager);
        $this->assertCount(0, $this->notices($this->otherManager, 'movement.trip.completed'));
        $this->assertSame(route('movement.trips.show', $trip), $this->notices($this->manager, 'movement.trip.completed')->sole()->action_url);
        $this->assertSame(route('movement.published.show', $trip), $this->notices($requester, 'movement.trip.completed')->sole()->action_url);
        $this->assertCount(0, $this->notices($joiner, 'movement.trip.completed'), 'joiners are not request owners');
        $this->assertCount(0, $this->notices($this->driverUser, 'movement.trip.completed'));
    }

    public function test_driver_notices_link_to_the_workspace_only_while_self_service_is_on(): void
    {
        $other = $this->driver(['name' => 'Spare']);
        $trip = $this->trip($other, '2030-01-15 08:00', false);

        $this->trips()->assign($trip, $this->actor(), $trip->vehicle_id, $this->driverRecord->id);
        $this->assertNull($this->notices($this->driverUser, 'movement.trip.driver_changed')->sole()->action_url);

        $this->selfService(true);
        $this->trips()->assign($trip->fresh(), $this->actor(), $trip->vehicle_id, $other->id);
        $this->trips()->assign($trip->fresh(), $this->actor(), $trip->vehicle_id, $this->driverRecord->id);
        $notices = $this->notices($this->driverUser, 'movement.trip.driver_changed');
        $this->assertSame([null, route('movement.driver.trips.show', $trip)], $notices->pluck('action_url')->slice(-2)->values()->all(),
            'removed from the trip: no link; assigned while on: the workspace');
    }

    // ------------------------------------------------------------------ lists, filters and the Overview

    public function test_the_trip_list_filters_running_and_completed_trips_and_bookings_filter_by_manager_source(): void
    {
        $running = $this->trip();
        $done = $this->trip(null, '2030-01-14 08:00');
        $this->walkIn($running, 'Filter note');
        $this->join($running, 1, 3, 1);
        $this->freeze('2030-01-14 08:01');
        $this->exec()->recordDeparture($done, $this->stopAt($done, 1), $this->manager);
        $this->freeze('2030-01-15 08:01');
        $this->exec()->recordArrival($done, $this->stopAt($done, 3), $this->manager);
        $this->exec()->recordDeparture($running, $this->stopAt($running, 1), $this->manager);

        // The list cell (the layout's notification menu may also mention a trip).
        $cell = fn (Trip $trip) => '<td><strong>'.$trip->reference_no.'</strong></td>';
        $this->actingAs($this->manager)->get(route('movement.trips.index', ['status' => 'in_progress']))->assertOk()
            ->assertSee($cell($running), false)->assertDontSee($cell($done), false);
        $this->actingAs($this->manager)->get(route('movement.trips.index', ['status' => 'completed']))->assertOk()
            ->assertSee($cell($done), false)->assertDontSee($cell($running), false);
        $this->actingAs($this->manager)->get(route('movement.trips.index', ['status' => 'merged']))->assertSessionHasErrors('status');

        $page = $this->actingAs($this->manager)->get(route('movement.bookings.manage', ['source' => 'manager']))->assertOk()->assertSessionHasNoErrors();
        $this->assertSame([Booking::SOURCE_MANAGER], $page->viewData('bookings')->pluck('source')->unique()->values()->all());
        $page->assertSee(__('movement.bookings.sources.manager'));
    }

    public function test_the_overview_shows_a_running_trip_past_its_planned_arrival_as_a_conflict(): void
    {
        $trip = $this->trip();
        $this->freeze('2030-01-15 08:01');
        $this->exec()->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager);
        $late = __('movement.overview.running_late', ['arrival' => $this->localTime($trip->fresh()->planned_arrival_at)]);

        $this->actingAs($this->manager)->get(route('movement.overview'))->assertOk()->assertDontSee($late);
        $this->freeze('2030-01-15 11:00');
        $this->actingAs($this->manager)->get(route('movement.overview'))->assertOk()->assertSee($late)->assertSee($trip->reference_no);
        $this->exec()->recordArrival($trip->fresh(), $this->stopAt($trip, 3), $this->manager);
        $this->actingAs($this->manager)->get(route('movement.overview'))->assertOk()->assertDontSee($late);
    }

    // ------------------------------------------------------------------ CSRF

    public function test_execution_driver_and_settings_writes_are_csrf_protected(): void
    {
        $names = [
            'movement.trips.execution.record' => [1], 'movement.trips.execution.correct' => [1], 'movement.trips.execution.no-show' => [1, 1],
            'movement.trips.execution.revoke-no-show' => [1, 1], 'movement.trips.execution.bookings.store' => [1], 'movement.trips.execution.bookings.cancel' => [1, 1],
            'movement.driver.trips.acknowledge' => [1], 'movement.driver.trips.record' => [1], 'movement.driver.trips.no-show' => [1, 1], 'movement.settings.update' => [],
        ];
        $middleware = new class(app(), app('encrypter')) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $this->assertContains(VerifyCsrfToken::class, app('router')->getMiddlewareGroups()['web']);
        foreach ($names as $name => $params) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('web', $route->gatherMiddleware(), $name);
            $method = $name === 'movement.settings.update' ? 'PUT' : 'POST';
            $this->assertSame([$method], array_values(array_diff($route->methods(), ['HEAD'])), $name);
            $request = Request::create(route($name, $params), $method);
            $request->setLaravelSession(app('session')->driver());
            try {
                $middleware->handle($request, fn () => response('passed'));
                $this->fail("{$name} accepted a write without a CSRF token.");
            } catch (TokenMismatchException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
