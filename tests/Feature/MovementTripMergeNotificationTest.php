<?php

namespace Tests\Feature;

use App\Models\InAppNotification;
use App\Models\User;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripMergeService;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 8B merge notifications (plan §15.5; Revision 14 item 6): movement.trip.merged and movement.trip.merge_reverted,
 * sent inside the transaction — recipients, triggers, links, the actor exclusion, and never a plate or fleet number in
 * a booker's notice (D7). Database test — run only against a disposable database.
 */
class MovementTripMergeNotificationTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $actorManager;
    private User $otherManager;
    private Location $a;
    private Location $b;
    private Location $c;
    private Location $d;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actorManager = $this->manager();
        $this->otherManager = $this->manager();
        foreach (['a' => [31.95, 35.91], 'b' => [32.07, 36.09], 'c' => [32.56, 35.85], 'd' => [32.02, 35.99]] as $key => [$lat, $lng]) {
            $this->{$key} = Location::create(['name_ar' => strtoupper($key), 'name_en' => strtoupper($key), 'latitude' => $lat, 'longitude' => $lng, 'is_active' => true]);
        }
    }

    private function manager(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('movement_manager');

        return $user->fresh();
    }

    private function merges(): TripMergeService
    {
        return app(TripMergeService::class);
    }

    /** A published trip whose driver is linked to a user; returns [trip, driver user]. */
    private function trip(array $places, string $departLocal, string $plate): array
    {
        $driverUser = User::factory()->create(['status' => 'active']);
        $trip = $this->trips()->createDraft($this->actor());
        foreach ($places as $place) {
            $this->trips()->addStop($trip, $this->actor(), ['location_id' => $place->id]);
        }
        $trip = $this->timed($trip->fresh(), $departLocal, array_fill(0, count($places) - 1, 30));
        $vehicle = $this->vehicle(10, ['plate_number' => $plate, 'fleet_number' => 'FLEET-'.$plate]);
        $trip = $this->trips()->assign($trip, $this->actor(), $vehicle->id, $this->driver(['user_id' => $driverUser->id])->id);
        $this->trips()->schedule($trip, $this->actor());

        return [$this->trips()->publish($trip, $this->actor())->fresh(), $driverUser];
    }

    private function join(Trip $trip, int $from, int $to): User
    {
        $user = User::factory()->create(['status' => 'active']);
        app(BookingService::class)->join($trip, $user, ['pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => 1]);

        return $user;
    }

    private function notices(User $user, string $type)
    {
        return InAppNotification::query()->where('user_id', $user->id)->where('type', $type)->orderBy('id')->get();
    }

    private function merge(Trip $target, Trip $source, array $minutes = []): void
    {
        $preview = $this->merges()->preview($target, [$source->id], $this->actorManager, $minutes);
        $this->assertTrue($preview['ok'], json_encode($preview, JSON_UNESCAPED_UNICODE));
        $this->merges()->merge($target, [$source->id], $this->actorManager, 'Low demand', $preview['version'], $minutes);
    }

    public function test_a_merge_notifies_moved_bookers_request_owners_drivers_and_managers_but_never_the_actor(): void
    {
        [$target, $targetDriver] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 'PLATE-1001');
        [$source, $sourceDriver] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30', 'PLATE-2002');
        $moved = $this->join($source, 1, 3);
        $leg = $this->approvedLeg(2, '2030-01-15 10:30');
        $this->trips()->allocateRequestLeg($leg, $source, $this->stopAt($source, 1), $this->stopAt($source, 3), 2, $this->actor());
        $owner = $leg->request->requester;
        $targetBooker = $this->join($target, 1, 2);
        InAppNotification::query()->delete();

        $preview = $this->merges()->preview($target, [$source->id], $this->actorManager);
        $this->assertSame(0, InAppNotification::query()->count(), 'a preview sends nothing');
        $this->merges()->merge($target, [$source->id], $this->actorManager, 'Low demand', $preview['version']);

        $type = $target->vehicle->vehicleType->display_name;
        foreach ([$moved, $owner] as $user) {
            $notice = $this->notices($user, 'movement.trip.merged')->sole();
            $this->assertSame('trip_merged', $notice->meta['event']);
            $this->assertSame(route('movement.published.show', $target), $notice->action_url);
            $this->assertStringContainsString($type, $notice->message);
            $this->assertStringContainsString($source->reference_no, $notice->message);
            foreach (['PLATE-1001', 'PLATE-2002', 'FLEET-PLATE'] as $secret) {
                $this->assertStringNotContainsString($secret, $notice->title.$notice->message.json_encode($notice->meta));
            }
        }
        $this->assertCount(0, $this->notices($targetBooker, 'movement.trip.merged'), 'the target\'s own times did not change');
        foreach ([$targetDriver, $sourceDriver] as $driver) {
            $notice = $this->notices($driver, 'movement.trip.merged')->sole();
            $this->assertSame(['trip_merged_staff', null], [$notice->meta['event'], $notice->action_url], 'drivers get no link while driver self-service is off (Phase 9B)');
        }
        $staff = $this->notices($this->otherManager, 'movement.trip.merged')->sole();
        $this->assertSame(['trip_merged_staff', route('movement.trips.show', $target)], [$staff->meta['event'], $staff->action_url]);
        $this->assertStringContainsString('Low demand', $staff->message);
        $this->assertCount(0, InAppNotification::query()->where('user_id', $this->actorManager->id)->get(), 'never the actor');
    }

    public function test_the_targets_own_bookers_are_told_only_when_the_merge_changes_its_times(): void
    {
        [$target] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 'PLATE-3003');
        [$source] = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20', 'PLATE-4004');
        $targetBooker = $this->join($target, 1, 3);
        $this->join($source, 1, 2);
        $sections = array_column($this->merges()->preview($target, [$source->id], $this->actorManager)['sections'], 'key');

        $this->merge($target, $source, array_fill_keys($sections, 20));

        $notice = $this->notices($targetBooker, 'movement.trip.merged')->sole();
        $this->assertSame('trip_merged_target', $notice->meta['event']);
        $this->assertStringNotContainsString('PLATE-3003', $notice->message);
    }

    public function test_a_revert_notifies_the_moved_back_bookers_drivers_and_managers_but_never_the_actor(): void
    {
        [$target, $targetDriver] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 'PLATE-5005');
        [$source, $sourceDriver] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30', 'PLATE-6006');
        $moved = $this->join($source, 1, 3);
        $this->merge($target, $source);
        InAppNotification::query()->delete();

        $this->merges()->revert(TripMerge::query()->sole(), $this->actorManager, 'Second bus');

        $notice = $this->notices($moved, 'movement.trip.merge_reverted')->sole();
        $this->assertSame(['trip_merge_reverted', route('movement.published.show', $source)], [$notice->meta['event'], $notice->action_url]);
        $this->assertStringContainsString($target->reference_no, $notice->message);
        foreach ([$targetDriver, $sourceDriver] as $driver) {
            $this->assertSame([null], $this->notices($driver, 'movement.trip.merge_reverted')->pluck('action_url')->all());
        }
        $staff = $this->notices($this->otherManager, 'movement.trip.merge_reverted')->sole();
        $this->assertSame('trip_merge_reverted_staff', $staff->meta['event']);
        $this->assertStringContainsString('Second bus', $staff->message);
        $this->assertCount(0, InAppNotification::query()->where('user_id', $this->actorManager->id)->get());
    }

    public function test_a_refused_merge_sends_nothing(): void
    {
        [$target] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 'PLATE-7007');
        [$source] = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30', 'PLATE-8008');
        $this->join($source, 1, 3);
        $version = $this->merges()->preview($target, [$source->id], $this->actorManager)['version'];
        $this->join($target, 1, 3); // the target changed after the preview
        InAppNotification::query()->delete();

        try {
            $this->merges()->merge($target, [$source->id], $this->actorManager, 'Low demand', $version);
            $this->fail('The merge should have been refused.');
        } catch (\App\Modules\Movement\Exceptions\IllegalMovementTransition) {
        }

        $this->assertSame(0, InAppNotification::query()->count());
    }
}
