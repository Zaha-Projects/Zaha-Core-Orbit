<?php

namespace Tests\Feature;

use App\Models\InAppNotification;
use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\MovementRequestWorkflow;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Trip notifications and the fulfilment-drop notice (plan §15.3, §15.5, §8.5; Revisions 6 and 7): who receives each
 * one, when, with which link, and that a no-op or refused edit sends nothing. Since 6B, bookers and request owners
 * get the public trip page (Revision 10 item 10).
 * Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementTripNotificationTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
    }

    private function roleUser(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    /** A driver linked to an active movement_driver user. @return array{0: Driver, 1: User} */
    private function linkedDriver(): array
    {
        $user = $this->roleUser('movement_driver');

        return [$this->driver(['user_id' => $user->id]), $user];
    }

    private function notices(User $user, ?string $type = null)
    {
        return InAppNotification::query()->where('user_id', $user->id)->when($type, fn ($q) => $q->where('type', $type))->orderBy('id')->get();
    }

    private function event(User $user, string $event): int
    {
        return $this->notices($user)->filter(fn ($n) => ($n->meta['event'] ?? null) === $event)->count();
    }

    /** A timed, assigned trip from an approved leg with all 4 passengers allocated (fulfilment `allocated`). */
    private function readyTrip(Driver $driver): array
    {
        $leg = $this->approvedLeg(4, '2030-01-15 10:00');
        $trip = $this->trips()->createDraft($this->actor(), $leg);
        $trip = $this->timed($trip, '2030-01-15 08:00', [60]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $driver->id);
        $this->trips()->allocateRequestLeg($leg, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 2), 4, $this->actor());

        return [$trip->fresh(), $leg, $leg->request->requester];
    }

    public function test_scheduling_notifies_the_driver_and_the_request_owner_with_their_own_links(): void
    {
        [$driver, $driverUser] = $this->linkedDriver();
        [$trip, $leg, $owner] = $this->readyTrip($driver);
        $this->assertCount(0, $this->notices($owner, 'movement.trip.scheduled'));

        $this->trips()->schedule($trip, $this->actor());

        $ownerNotice = $this->notices($owner, 'movement.trip.scheduled');
        $driverNotice = $this->notices($driverUser, 'movement.trip.scheduled');
        $this->assertCount(1, $ownerNotice);
        $this->assertCount(1, $driverNotice);
        $this->assertSame(route('movement.published.show', $trip), $ownerNotice->first()->action_url, 'Trip notices link to the public trip page (Revision 10 item 10).');
        $this->assertNull($driverNotice->first()->action_url, 'Drivers get no link while driver self-service is off (screen 14, Phase 9B).');
        $this->assertSame(['trip_scheduled', $trip->reference_no], [$ownerNotice->first()->meta['event'], $ownerNotice->first()->meta['reference_no']]);
        $this->assertStringContainsString('2030-01-15 08:00', $ownerNotice->first()->message);
        $this->assertCount(0, $this->notices($this->actor()));
        $this->assertCount(0, $this->notices($this->manager, 'movement.trip.scheduled'));
        $this->assertCount(0, $this->notices($this->manager, 'movement.request.fulfilment_dropped'), 'allocated → scheduled is progress, not a drop.');
    }

    public function test_rescheduled_only_for_real_time_or_stop_changes_on_scheduled_trips(): void
    {
        [$driver, $driverUser] = $this->linkedDriver();
        [$trip, , $owner] = $this->readyTrip($driver);
        $count = fn () => [$this->notices($owner, 'movement.trip.rescheduled')->count(), $this->notices($driverUser, 'movement.trip.rescheduled')->count()];

        // Draft trip: no notice for time or stop changes.
        $this->timed($trip, '2030-01-15 08:10', [60]);
        $this->trips()->updateStop($trip, $this->stopAt($trip, 2), $this->actor(), ['name' => 'Irbid branch']);
        $this->assertSame([0, 0], $count());

        $this->trips()->schedule($trip, $this->actor());

        // No-op edits: the same timetable, the same name.
        $this->timed($trip, '2030-01-15 08:10', [60]);
        $this->trips()->updateStop($trip, $this->stopAt($trip, 2), $this->actor(), ['name' => 'Irbid branch']);
        $this->assertSame([0, 0], $count());

        // A flag change at the stop where the owner boards (its drop-off is switched on): only the owner, not the driver (Revision 7 item 6).
        $this->trips()->updateStop($trip, $this->stopAt($trip, 1), $this->actor(), ['allows_drop_off' => true]);
        $this->assertSame([1, 0], $count());

        // A refused edit (deadline missed) sends nothing.
        try {
            $this->timed($trip, '2030-01-15 09:30', [60]);
            $this->fail('A departure after the latest one must be refused.');
        } catch (IllegalMovementTransition) {
        }
        $this->assertSame([1, 0], $count());

        // Real changes: new departure time, renamed stop.
        $this->timed($trip, '2030-01-15 08:20', [60]);
        $this->assertSame([2, 1], $count());
        $this->trips()->updateStop($trip, $this->stopAt($trip, 2), $this->actor(), ['name' => 'Irbid hall']);
        $this->assertSame([3, 2], $count());
        $this->assertStringContainsString('08:20', $this->notices($owner, 'movement.trip.rescheduled')->get(1)->message);
        $this->assertCount(0, $this->notices($this->actor()));
    }

    public function test_cancellation_notifies_bookers_driver_request_owners_and_managers_but_not_the_actor(): void
    {
        [$driver, $driverUser] = $this->linkedDriver();
        [$trip, $leg, $owner] = $this->readyTrip($driver);
        $this->trips()->schedule($trip, $this->actor());
        $otherManager = $this->roleUser('movement_manager');

        $this->trips()->cancel($trip, $this->manager, 'Event postponed');

        foreach ([$owner, $driverUser, $otherManager] as $user) {
            $this->assertCount(1, $this->notices($user, 'movement.trip.cancelled'));
        }
        $this->assertCount(0, $this->notices($this->manager, 'movement.trip.cancelled'), 'The acting manager is not notified.');
        $this->assertSame(route('movement.trips.show', $trip), $this->notices($otherManager, 'movement.trip.cancelled')->first()->action_url);
        $this->assertSame(route('movement.published.show', $trip), $this->notices($owner, 'movement.trip.cancelled')->first()->action_url, 'Revision 10 item 10.');
        $this->assertStringContainsString('Event postponed', $this->notices($owner, 'movement.trip.cancelled')->first()->message);
    }

    public function test_driver_changes_notify_the_new_and_the_previous_driver_on_draft_and_scheduled_trips(): void
    {
        [$first, $firstUser] = $this->linkedDriver();
        [$second, $secondUser] = $this->linkedDriver();
        $trip = $this->timed($this->tripWithStops(['Amman', 'Irbid']), '2030-01-15 08:00', [60]);
        $vehicle = $this->vehicle(10);

        $this->trips()->assign($trip, $this->actor(), $vehicle->id, $first->id); // draft: assigned
        $this->assertSame(1, $this->event($firstUser, 'trip_driver_assigned'));

        $this->trips()->assign($trip, $this->actor(), $vehicle->id, $first->id); // same driver: nothing
        $this->trips()->setSeatCapacity($trip, $this->actor(), 8);
        $this->assertCount(1, $this->notices($firstUser));

        $this->trips()->schedule($trip, $this->actor());
        $this->trips()->assign($trip, $this->actor(), $vehicle->id, $second->id); // scheduled: replaced
        $this->assertSame([1, 1], [$this->event($secondUser, 'trip_driver_assigned'), $this->event($firstUser, 'trip_driver_removed')]);

        $this->trips()->assign($trip, $this->actor(), $vehicle->id, null); // removed: back to draft
        $this->assertSame(1, $this->event($secondUser, 'trip_driver_removed'));
        $this->assertSame(Trip::STATUS_DRAFT, $trip->fresh()->status);
        $this->assertSame(1, $this->notices($secondUser, 'movement.trip.driver_changed')->where('meta.event', 'trip_driver_removed')->count());
        $this->assertCount(0, $this->notices($this->actor()));
    }

    public function test_fulfilment_drops_notify_the_managers_once_per_drop(): void
    {
        [$driver] = $this->linkedDriver();
        [$trip, $leg] = $this->readyTrip($driver);
        $request = MovementRequest::query()->find($leg->movement_request_id);
        $drops = fn () => $this->notices($this->manager, 'movement.request.fulfilment_dropped');

        $this->trips()->schedule($trip, $this->actor());
        $this->assertSame(MovementRequest::FULFILMENT_SCHEDULED, $request->fresh()->fulfilment_status);
        $this->assertCount(0, $drops());

        $this->trips()->unschedule($trip, $this->actor()); // scheduled → allocated: a drop
        $this->assertSame(MovementRequest::FULFILMENT_ALLOCATED, $request->fresh()->fulfilment_status);
        $this->assertCount(1, $drops());
        $this->assertSame(route('movement.requests.show', $request), $drops()->first()->action_url);

        app(MovementRequestWorkflow::class)->refreshFulfilment($request->fresh()); // nothing changed: no second notice
        $this->assertCount(1, $drops());

        $this->trips()->schedule($trip, $this->actor());
        $booking = $trip->bookings()->first();
        $this->trips()->deallocate($booking, $this->actor(), 1); // scheduled → partially_allocated: a second drop
        $this->assertSame(MovementRequest::FULFILMENT_PARTIALLY_ALLOCATED, $request->fresh()->fulfilment_status);
        $this->assertCount(2, $drops());
        $this->assertNotNull($request->fresh()->fulfilment_dropped_at);
    }

    public function test_driver_without_a_linked_user_and_trips_without_bookings_notify_nobody(): void
    {
        $trip = $this->timed($this->tripWithStops(['Amman', 'Irbid']), '2030-01-15 08:00', [60]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $this->driver()->id);
        $this->trips()->schedule($trip, $this->actor());
        $this->trips()->cancel($trip, $this->actor(), 'No demand');

        $types = InAppNotification::query()->pluck('type')->unique()->values()->all();
        $this->assertSame(['movement.trip.cancelled'], $types, 'Only the managers hear about the cancellation.');
        $this->assertSame([$this->manager->id], InAppNotification::query()->pluck('user_id')->unique()->values()->all());
    }
}
