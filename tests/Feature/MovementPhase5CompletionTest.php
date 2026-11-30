<?php

namespace Tests\Feature;

use App\Models\InAppNotification;
use App\Models\User;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Services\MovementRequestWorkflow;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * 5A completion (plan Revision 7 items 6–7): the review-queue re-planning filter (§8.5), the affected-driver notice on
 * request cancellation (§8.4, §15.5), drag reordering in the planner (§9.1) and the targeted rescheduled notice for
 * stop-flag changes. Database test — run only against a disposable database (CLAUDE.md, database safety).
 */
class MovementPhase5CompletionTest extends TestCase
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

    private function events(User $user, string $type, ?string $event = null): int
    {
        return InAppNotification::query()->where('user_id', $user->id)->where('type', $type)->get()
            ->filter(fn ($n) => $event === null || ($n->meta['event'] ?? null) === $event)->count();
    }

    /**
     * Scheduled trip A → B → C with a linked driver and two request bookings: owner 1 rides A → C, owner 2 rides B → C.
     *
     * @return array{trip: \App\Modules\Movement\Models\Trip, driver: User, owner1: User, owner2: User, leg1: \App\Modules\Movement\Models\MovementRequestLeg, leg2: \App\Modules\Movement\Models\MovementRequestLeg}
     */
    private function scheduledWithTwoBookings(bool $schedule = true): array
    {
        $driverUser = $this->roleUser('movement_driver');
        $leg1 = $this->approvedLeg(3, '2030-01-15 12:00');
        $leg2 = $this->approvedLeg(2, '2030-01-15 12:00');
        $trip = $this->tripWithStops(['A', 'B', 'C'], 10);
        $this->trips()->allocateRequestLeg($leg1, $trip, $this->stopAt($trip, 1), $this->stopAt($trip, 3), 3, $this->actor());
        $this->trips()->allocateRequestLeg($leg2, $trip, $this->stopAt($trip, 2), $this->stopAt($trip, 3), 2, $this->actor());
        $trip = $this->timed($trip, '2030-01-15 08:00', [60, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle(10)->id, $this->driver(['user_id' => $driverUser->id])->id);
        if ($schedule) {
            $trip = $this->trips()->schedule($trip, $this->actor());
        }

        return ['trip' => $trip->fresh(), 'driver' => $driverUser, 'owner1' => $leg1->request->requester, 'owner2' => $leg2->request->requester, 'leg1' => $leg1, 'leg2' => $leg2];
    }

    // ---- §8.5 review-queue filter -------------------------------------------------------------------------------

    public function test_review_queue_filters_approved_requests_needing_replanning(): void
    {
        $set = $this->scheduledWithTwoBookings();
        $dropped = MovementRequest::query()->find($set['leg1']->movement_request_id);
        $steady = $this->approvedLeg(1, '2030-01-16 12:00')->request;

        $this->trips()->unschedule($set['trip'], $this->actor()); // both requests drop from scheduled to allocated
        app(MovementRequestWorkflow::class)->refreshFulfilment($steady->fresh());
        $this->assertTrue($dropped->fresh()->needsReplanning());
        $this->assertFalse($steady->fresh()->needsReplanning(), 'Approved but never dropped.');

        // The list is checked through the view data: the layout's notification menu also mentions the references.
        $listed = fn (array $query) => $this->actingAs($this->manager)->get(route('movement.requests.review.index', $query))->assertOk()->viewData('requests')->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$set['leg1']->movement_request_id, $set['leg2']->movement_request_id], $listed(['replanning' => 1]), 'Both requests on the unscheduled trip dropped.');
        $this->assertNotContains($steady->id, $listed(['replanning' => 1]));
        $this->assertNotContains($dropped->id, $listed([]), 'The default queue shows submitted and under-review requests only.');
        $this->actingAs($this->manager)->get(route('movement.requests.review.index', ['replanning' => 1]))->assertSee('data-needs-replanning', false);

        // Reaching scheduled again clears the flag, so the request leaves the filter.
        $this->trips()->schedule($set['trip'], $this->actor());
        $this->assertFalse($dropped->fresh()->needsReplanning());
        $this->assertNotContains($dropped->id, $listed(['replanning' => 1]));

        $this->actingAs($this->manager)->get(route('movement.requests.review.index', ['replanning' => 'x']))->assertSessionHasErrors('replanning');
        $this->actingAs($this->roleUser('relations_officer'))->get(route('movement.requests.review.index', ['replanning' => 1]))->assertStatus(403);
    }

    // ---- §8.4 / §15.5 request cancellation reaches the affected trip drivers -------------------------------------

    public function test_request_cancellation_notifies_the_drivers_of_affected_trips_only(): void
    {
        $set = $this->scheduledWithTwoBookings();
        $otherDriver = $this->roleUser('movement_driver');
        $this->scheduledTrip('2030-01-16 08:00', 60, $this->vehicle(10), $this->driver(['user_id' => $otherDriver->id]));
        $request = MovementRequest::query()->find($set['leg1']->movement_request_id);

        app(MovementRequestWorkflow::class)->cancel($request, $this->manager, 'Event cancelled');

        $this->assertSame(1, $this->events($set['driver'], 'movement.request.cancelled', 'request_cancelled_trip'));
        $notice = InAppNotification::query()->where('user_id', $set['driver']->id)->where('type', 'movement.request.cancelled')->first();
        $this->assertNull($notice->action_url);
        $this->assertStringContainsString($request->reference_no, $notice->message);
        $this->assertStringContainsString($set['trip']->reference_no, $notice->message);
        $this->assertSame(0, $this->events($otherDriver, 'movement.request.cancelled'), 'Not on an affected trip.');
        $this->assertSame(1, $this->events($set['owner1'], 'movement.request.cancelled', 'cancelled'), 'A manager cancel still informs the requester.');
        $this->assertSame(0, $this->events($this->manager, 'movement.request.cancelled'), 'The actor is never notified.');
    }

    // ---- Revision 7 item 6: stop-flag changes ---------------------------------------------------------------------

    public function test_stop_flag_change_notifies_only_the_bookers_boarding_or_alighting_there(): void
    {
        $set = $this->scheduledWithTwoBookings();
        $trip = $set['trip'];
        $count = fn () => [
            $this->events($set['owner1'], 'movement.trip.rescheduled'),
            $this->events($set['owner2'], 'movement.trip.rescheduled'),
            $this->events($set['driver'], 'movement.trip.rescheduled'),
        ];

        // Stop A: owner 1 boards there; its unused drop-off flag is switched off.
        $this->trips()->updateStop($trip, $this->stopAt($trip, 1), $this->actor(), ['allows_drop_off' => false]);
        $this->assertSame([1, 0, 0], $count());

        // Same value again: nothing.
        $this->trips()->updateStop($trip, $this->stopAt($trip, 1), $this->actor(), ['allows_drop_off' => false]);
        $this->assertSame([1, 0, 0], $count());

        // Stop C: both alight there; its unused pickup flag is switched off.
        $this->trips()->updateStop($trip, $this->stopAt($trip, 3), $this->actor(), ['allows_pickup' => false]);
        $this->assertSame([2, 1, 0], $count());

        // A flag and a name change in one edit: the full notice once, to every booker and the driver.
        $this->trips()->updateStop($trip, $this->stopAt($trip, 2), $this->actor(), ['allows_drop_off' => false, 'name' => 'B centre']);
        $this->assertSame([3, 2, 1], $count());
    }

    public function test_stop_flag_change_on_a_draft_trip_notifies_nobody(): void
    {
        $set = $this->scheduledWithTwoBookings(false);
        $this->trips()->updateStop($set['trip'], $this->stopAt($set['trip'], 1), $this->actor(), ['allows_drop_off' => false]);

        $this->assertSame(0, InAppNotification::query()->where('type', 'movement.trip.rescheduled')->count());
    }

    // ---- §9.1 drag to reorder -------------------------------------------------------------------------------------

    public function test_planner_stops_are_draggable_only_when_editable(): void
    {
        $trip = $this->tripWithStops(['A', 'B', 'C']);
        $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk()
            ->assertSee('draggable="true"', false)
            ->assertSee(__('movement.trips.drag_hint'));

        $this->trips()->cancel($trip, $this->actor(), 'Not needed');
        $this->actingAs($this->manager)->get(route('movement.trips.show', $trip))->assertOk()->assertDontSee('draggable="true"', false);
    }
}
