<?php

namespace Tests\Feature;

use App\Models\InAppNotification;
use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Services\BookingService;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 6 notifications (plan §15.5; Revisions 10–11): trip published, booking created (booker's receipt and one notice
 * per join to the managers), booking decided, booking cancelled by a manager, movement.trip.vehicle_changed,
 * movement.trip.unpublished (resource loss only; none on a manual unpublish) and movement.request.leg_reduced.
 * Recipients, triggers and links; the actor is never notified except the booker's receipt.
 * Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementBookingNotificationTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $manager;
    private User $otherManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
        $this->otherManager = $this->roleUser('movement_manager');
    }

    private function roleUser(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function user(): User
    {
        return User::factory()->create(['status' => 'active']);
    }

    private function bookings(): BookingService
    {
        return app(BookingService::class);
    }

    private function notices(User $user, ?string $type = null)
    {
        return InAppNotification::query()->where('user_id', $user->id)->when($type, fn ($q) => $q->where('type', $type))->orderBy('id')->get();
    }

    /** A scheduled trip A → B → C (10 seats) with a request booking A → C for 2 passengers; returns [trip, requester, driver user]. */
    private function scheduledWithRequestBooking(): array
    {
        $driverUser = $this->roleUser('movement_driver');
        $trip = $this->tripWithStops(['A', 'B', 'C']);
        $trip = $this->timed($trip, '2030-01-15 08:00', [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $this->driver(['user_id' => $driverUser->id])->id);
        $leg = $this->approvedLeg(2, '2030-01-15 12:00');
        $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 3), 2, $this->actor());

        return [$this->trips()->schedule($trip, $this->actor())->fresh(), $leg->request->requester, $driverUser];
    }

    private function joinAs(User $user, Trip $trip, int $pax = 1): Booking
    {
        return $this->bookings()->join($trip, $user, ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 2)->id, 'passenger_count' => $pax]);
    }

    public function test_publishing_notifies_the_request_owners_with_the_public_page(): void
    {
        [$trip, $owner, $driverUser] = $this->scheduledWithRequestBooking();

        $this->trips()->publish($trip, $this->manager);

        $notice = $this->notices($owner, 'movement.trip.published');
        $this->assertCount(1, $notice);
        $this->assertSame(route('movement.published.show', $trip), $notice->first()->action_url);
        $this->assertStringContainsString($trip->reference_no, $notice->first()->message);
        $this->assertCount(0, $this->notices($driverUser, 'movement.trip.published'), 'Only request owners (§15.5).');
        $this->assertCount(0, $this->notices($this->manager, 'movement.trip.published'));
        $this->assertCount(0, $this->notices($this->otherManager, 'movement.trip.published'));
    }

    public function test_a_join_sends_the_booker_a_receipt_and_every_manager_one_notice(): void
    {
        [$trip] = $this->scheduledWithRequestBooking();
        $trip = $this->trips()->publish($trip, $this->manager);
        $booker = $this->user();

        $booking = $this->joinAs($booker, $trip, 3);

        $receipt = $this->notices($booker, 'movement.booking.created');
        $this->assertCount(1, $receipt, 'The booker\'s receipt is the one exception to the actor rule (Revision 11 item 1).');
        $this->assertSame('booking_confirmed', $receipt->first()->meta['event']);
        $this->assertSame(route('movement.published.show', $trip), $receipt->first()->action_url);
        foreach ([$this->manager, $this->otherManager] as $manager) {
            $notice = $this->notices($manager, 'movement.booking.created');
            $this->assertCount(1, $notice, 'One notice per join (D5).');
            $this->assertSame(route('movement.bookings.manage', ['trip' => $trip->reference_no]), $notice->first()->action_url);
            $this->assertStringContainsString('3', $notice->first()->message);
        }
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);

        // A manager who joins gets the receipt but not the manager notice for their own join.
        $this->joinAs($this->manager, $trip);
        $this->assertSame(['booking_confirmed', 'booking_created_manager'], $this->notices($this->manager, 'movement.booking.created')->map(fn ($n) => $n->meta['event'])->sort()->values()->all());
        $this->assertCount(2, $this->notices($this->otherManager, 'movement.booking.created'));

        // A refused join sends nothing.
        try {
            $this->joinAs($booker, $trip);
            $this->fail('A second active join must be refused.');
        } catch (\App\Modules\Movement\Exceptions\IllegalMovementTransition) {
        }
        $this->assertCount(1, $this->notices($booker, 'movement.booking.created'));
        $this->assertCount(2, $this->notices($this->otherManager, 'movement.booking.created'));
    }

    public function test_decisions_and_manager_cancels_notify_the_booker_only(): void
    {
        [$trip] = $this->scheduledWithRequestBooking();
        $trip = $this->trips()->publish($trip, $this->manager);
        config(['movement.booking.mode' => 'manager_approval']);
        [$a, $b, $c] = [$this->user(), $this->user(), $this->user()];
        $first = $this->joinAs($a, $trip);
        $second = $this->joinAs($b, $trip);
        $this->assertSame('booking_pending', $this->notices($a, 'movement.booking.created')->first()->meta['event']);

        $this->bookings()->confirm($first, $this->manager);
        $this->bookings()->reject($second, $this->manager, 'Group is full');
        $this->assertSame(['booking_decided_confirmed'], $this->notices($a, 'movement.booking.decided')->map(fn ($n) => $n->meta['event'])->all());
        $this->assertSame(['booking_decided_rejected'], $this->notices($b, 'movement.booking.decided')->map(fn ($n) => $n->meta['event'])->all());
        $this->assertStringContainsString('Group is full', $this->notices($b, 'movement.booking.decided')->first()->message);
        $this->assertCount(0, $this->notices($this->manager, 'movement.booking.decided'));
        $this->assertCount(0, $this->notices($this->otherManager, 'movement.booking.decided'));

        // Manager cancel → the booker; the booker's own cancel → nobody.
        $this->bookings()->cancel($first, $this->manager, true, 'Vehicle reassigned');
        $this->assertCount(1, $this->notices($a, 'movement.booking.cancelled'));
        $this->assertStringContainsString('Vehicle reassigned', $this->notices($a, 'movement.booking.cancelled')->first()->message);
        $this->assertSame(route('movement.published.show', $trip), $this->notices($a, 'movement.booking.cancelled')->first()->action_url);
        $own = $this->joinAs($c, $trip);
        $this->bookings()->cancel($own, $c, false);
        $this->assertCount(0, InAppNotification::query()->where('type', 'movement.booking.cancelled')->where('user_id', '!=', $a->id)->get());
    }

    public function test_vehicle_type_change_notifies_active_bookers_only_when_the_type_changes(): void
    {
        [$trip, $owner, $driverUser] = $this->scheduledWithRequestBooking();
        $trip = $this->trips()->publish($trip, $this->manager);
        $booker = $this->user();
        $this->joinAs($booker, $trip);
        $cancelled = $this->user();
        $this->bookings()->cancel($this->joinAs($cancelled, $trip), $cancelled, false);

        // Same type: nothing.
        $this->trips()->assign($trip, $this->manager, $this->vehicle(12)->id, $trip->driver_id);
        $this->assertSame(0, InAppNotification::query()->where('type', 'movement.trip.vehicle_changed')->count());

        // Another type: the active bookers (join and request), not the cancelled booker, the driver or the actor.
        $van = VehicleType::create(['code' => 'test_midibus', 'name_ar' => 'حافلة متوسطة', 'name_en' => 'Midibus', 'size_class' => 'medium']);
        $this->trips()->assign($trip->fresh(), $this->manager, $this->vehicle(12, ['vehicle_type_id' => $van->id])->id, $trip->driver_id);
        foreach ([$booker, $owner] as $user) {
            $this->assertCount(1, $this->notices($user, 'movement.trip.vehicle_changed'));
            $this->assertSame(route('movement.published.show', $trip), $this->notices($user, 'movement.trip.vehicle_changed')->first()->action_url);
        }
        $this->assertStringContainsString($van->display_name, $this->notices($booker, 'movement.trip.vehicle_changed')->first()->message);
        foreach ([$cancelled, $driverUser, $this->manager] as $user) {
            $this->assertCount(0, $this->notices($user, 'movement.trip.vehicle_changed'));
        }

        // Draft trips: no notice (only scheduled or published trips, Revision 10 item 12).
        $draft = $this->trips()->assign($this->timed($this->tripWithStops(['X', 'Y'], 5), '2030-02-01 08:00', [30]), $this->actor(), $this->vehicle(5)->id, null);
        $leg = $this->approvedLeg(1, '2030-02-01 12:00');
        $this->trips()->allocateRequestLeg($leg, $draft, $this->stopAt($draft, 1), $this->stopAt($draft, 2), 1, $this->actor());
        $this->trips()->assign($draft->fresh(), $this->manager, $this->vehicle(5, ['vehicle_type_id' => $van->id])->id, null);
        $this->assertCount(0, $this->notices($leg->request->requester, 'movement.trip.vehicle_changed'));
    }

    public function test_unpublished_only_on_resource_loss_and_never_on_a_manual_unpublish(): void
    {
        [$trip, $owner, $driverUser] = $this->scheduledWithRequestBooking();
        $trip = $this->trips()->publish($trip, $this->manager);
        $booker = $this->user();
        $this->joinAs($booker, $trip);

        // Manual unpublish: bookings kept, the trip still runs, nobody is told (Revision 10 item 12).
        $this->trips()->unpublish($trip, $this->manager);
        $this->assertSame(0, InAppNotification::query()->where('type', 'movement.trip.unpublished')->count());

        // Resource loss on a published trip: active bookers and request owners.
        $trip = $this->trips()->publish($trip->fresh(), $this->manager);
        $trip = $this->trips()->assign($trip, $this->manager, $trip->vehicle_id, null);
        $this->assertSame(Trip::STATUS_DRAFT, $trip->status);
        foreach ([$booker, $owner] as $user) {
            $notice = $this->notices($user, 'movement.trip.unpublished');
            $this->assertCount(1, $notice);
            $this->assertSame(route('movement.published.show', $trip), $notice->first()->action_url);
        }
        $this->assertCount(0, $this->notices($this->manager, 'movement.trip.unpublished'));
        $this->assertCount(0, $this->notices($this->otherManager, 'movement.trip.unpublished'));
        $this->assertCount(1, $this->notices($driverUser, 'movement.trip.driver_changed')->filter(fn ($n) => $n->meta['event'] === 'trip_driver_removed'), 'The removed driver still gets the driver notice (Revision 7).');

        // The booker can still open the (now draft) trip page from the notice (Revision 11 item 2).
        $this->actingAs($booker)->get(route('movement.published.show', $trip))->assertOk();

        // Resource loss on a scheduled (not published) trip: no unpublished notice.
        [$scheduled] = $this->scheduledWithRequestBooking();
        $this->trips()->assign($scheduled, $this->manager, $scheduled->vehicle_id, null);
        $this->assertSame(2, InAppNotification::query()->where('type', 'movement.trip.unpublished')->count());
    }

    public function test_leg_reduction_notifies_the_requester_with_the_request_page(): void
    {
        $leg = $this->approvedLeg(10, '2030-01-15 12:00');
        $requester = $leg->request->requester;

        $this->bookings()->reduceLeg($leg, $this->manager, 6, 'Fewer volunteers');

        $notice = $this->notices($requester, 'movement.request.leg_reduced');
        $this->assertCount(1, $notice);
        $this->assertSame(route('movement.requests.show', $leg->movement_request_id), $notice->first()->action_url);
        $this->assertStringContainsString('10', $notice->first()->message);
        $this->assertStringContainsString('6', $notice->first()->message);
        $this->assertSame(['leg'], $notice->first()->meta['i18n']['translated_replace_keys'], 'The leg type is rendered in the viewer\'s locale.');
        $this->assertCount(0, $this->notices($this->manager));

        // A refused reduction sends nothing.
        try {
            $this->bookings()->reduceLeg($leg->fresh(), $this->manager, 8, 'Typo');
        } catch (\App\Modules\Movement\Exceptions\IllegalMovementTransition) {
        }
        $this->assertCount(1, $this->notices($requester, 'movement.request.leg_reduced'));
    }
}
