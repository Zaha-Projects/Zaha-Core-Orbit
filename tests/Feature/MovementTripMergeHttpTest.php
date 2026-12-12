<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Services\BookingService;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 8B merge screen 13 and revert over HTTP (plan §12, §14.3, §16; Revisions 14–15): TripPolicy::merge, the
 * screen, the preview (blockers, the named same-user block, the paired-source warning), merge and revert with their
 * validation, the planner's merge history, and CSRF. Database test — run only against a disposable database.
 */
class MovementTripMergeHttpTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private User $manager;
    private Location $a;
    private Location $b;
    private Location $c;
    private Location $d;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = $this->roleUser('movement_manager');
        foreach (['a' => [31.95, 35.91], 'b' => [32.07, 36.09], 'c' => [32.56, 35.85], 'd' => [32.02, 35.99]] as $key => [$lat, $lng]) {
            $this->{$key} = Location::create(['name_ar' => strtoupper($key), 'name_en' => strtoupper($key), 'latitude' => $lat, 'longitude' => $lng, 'is_active' => true]);
        }
    }

    private function roleUser(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function trip(array $places, string $departLocal, string $status = Trip::STATUS_PUBLISHED, $vehicle = null, $driver = null): Trip
    {
        $trip = $this->trips()->createDraft($this->actor());
        foreach ($places as $place) {
            $this->trips()->addStop($trip, $this->actor(), ['location_id' => $place->id]);
        }
        $trip = $this->timed($trip->fresh(), $departLocal, array_fill(0, count($places) - 1, 30));
        $trip = $this->trips()->assign($trip, $this->actor(), ($vehicle ?? $this->vehicle(10))->id, ($driver ?? $this->driver())->id);
        $trip = $this->trips()->schedule($trip, $this->actor());

        return ($status === Trip::STATUS_PUBLISHED ? $this->trips()->publish($trip, $this->actor()) : $trip)->fresh();
    }

    private function join(Trip $trip, int $from, int $to, ?User $user = null): void
    {
        app(BookingService::class)->join($trip, $user ?? User::factory()->create(['status' => 'active']), [
            'pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => 1,
        ]);
    }

    /** @return array{0: Trip, 1: Trip} */
    private function pairOfTrips(): array
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30');
        $this->join($source, 1, 3);

        return [$target, $source];
    }

    private function previewVersion(Trip $target, array $sources): string
    {
        return $this->actingAs($this->manager)->get(route('movement.trips.merge', ['trip' => $target, 'sources' => $sources]))->assertOk()->viewData('preview')['version'];
    }

    // ---- §14.3: trips.merge only -----------------------------------------------------------------------------------

    public function test_only_trips_merge_holders_open_the_screen_merge_and_revert(): void
    {
        [$target, $source] = $this->pairOfTrips();
        $officer = $this->roleUser('relations_officer');
        $plain = User::factory()->create(['status' => 'active']);
        $inactive = $this->roleUser('movement_manager', ['status' => 'inactive']);
        $admin = $this->roleUser('super_admin');

        $this->get(route('movement.trips.merge', $target))->assertRedirect(route('login'));
        foreach ([$officer, $plain, $inactive] as $user) {
            $this->assertFalse($user->can('merge', $target));
            $this->actingAs($user)->get(route('movement.trips.merge', $target))->assertForbidden();
            $this->actingAs($user)->post(route('movement.trips.merge.store', $target), ['sources' => [$source->id], 'version' => str_repeat('a', 64), 'reason' => 'x'])->assertForbidden();
        }
        foreach ([$this->manager, $admin] as $user) {
            $this->assertTrue($user->can('merge', $target));
            $this->actingAs($user)->get(route('movement.trips.merge', $target))->assertOk()->assertSee('data-merge-candidate="'.$source->id.'"', false);
        }

        $version = $this->previewVersion($target, [$source->id]);
        $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), ['sources' => [$source->id], 'version' => $version, 'reason' => 'Low demand'])
            ->assertRedirect(route('movement.trips.show', $target));
        $merge = TripMerge::query()->sole();
        $this->actingAs($officer)->post(route('movement.trips.merges.revert', [$target, $merge]), ['reason' => 'x'])->assertForbidden();
        $this->assertNull($merge->fresh()->reverted_at);
    }

    // ---- screen 13: candidates, preview, merge -----------------------------------------------------------------------

    public function test_merge_through_the_screen_with_validation_and_new_section_minutes(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20');
        $this->join($source, 1, 2);

        $page = $this->actingAs($this->manager)->get(route('movement.trips.merge', ['trip' => $target, 'sources' => [$source->id]]))->assertOk();
        $page->assertSee('data-merge-minutes', false)->assertSee('data-merge-blocked', false)->assertDontSee('data-merge-confirm', false);
        $keys = array_column($page->viewData('preview')['sections'], 'key');
        $minutes = array_fill_keys($keys, 20);

        $page = $this->actingAs($this->manager)->get(route('movement.trips.merge', ['trip' => $target, 'sources' => [$source->id], 'minutes' => $minutes]))->assertOk();
        $page->assertSee('data-merge-confirm', false)->assertSee('data-merge-stops', false)->assertSee('data-merge-loads', false);
        $version = $page->viewData('preview')['version'];

        $store = fn (array $data) => $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), $data + ['sources' => [$source->id], 'minutes' => $minutes, 'version' => $version]);
        $store(['reason' => ''])->assertSessionHasErrors('reason');
        $store(['reason' => 'x', 'version' => 'short'])->assertSessionHasErrors('version');
        $store(['reason' => 'x', 'minutes' => [$keys[0] => 0]])->assertSessionHasErrors('minutes.'.$keys[0]);
        $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), ['reason' => 'x', 'version' => $version])->assertSessionHasErrors('sources');
        $this->assertSame(Trip::STATUS_PUBLISHED, $source->fresh()->status);

        $store(['reason' => 'Low demand'])->assertRedirect(route('movement.trips.show', $target))->assertSessionHas('success');
        $this->assertSame([Trip::STATUS_MERGED, 4], [$source->fresh()->status, $target->fresh()->stops()->count()]);

        // A stale version is refused with the "re-preview" message and nothing changes.
        $other = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:40');
        $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), ['sources' => [$other->id], 'version' => $version, 'reason' => 'x'])
            ->assertSessionHasErrors(['merge' => __('movement.merge.errors.changed')]);
        $this->assertSame(Trip::STATUS_PUBLISHED, $other->fresh()->status);
    }

    public function test_the_preview_names_users_booked_on_both_trips_and_blocks_the_merge(): void
    {
        [$target, $source] = $this->pairOfTrips();
        $twice = User::factory()->create(['status' => 'active', 'name' => 'Huda Both']);
        $this->join($target, 1, 3, $twice);
        $this->join($source, 1, 2, $twice);

        $this->actingAs($this->manager)->get(route('movement.trips.merge', $target))->assertOk()->assertSee('data-merge-same-user', false)->assertSee('Huda Both');
        $this->actingAs($this->manager)->get(route('movement.trips.merge', ['trip' => $target, 'sources' => [$source->id]]))->assertOk()
            ->assertSee('data-merge-blocker', false)->assertSee(__('movement.merge.errors.same_user', ['users' => 'Huda Both']))
            ->assertDontSee('data-merge-confirm', false);
    }

    public function test_a_paired_source_shows_the_warning_and_needs_an_acknowledgement(): void
    {
        $vehicle = $this->vehicle(10);
        $driver = $this->driver();
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30', Trip::STATUS_PUBLISHED, $vehicle, $driver);
        $return = $this->trip([$this->c, $this->a], '2030-01-15 12:00', Trip::STATUS_SCHEDULED, $vehicle, $driver);
        $this->trips()->pair($source, $return, $this->actor(), true);

        $page = $this->actingAs($this->manager)->get(route('movement.trips.merge', ['trip' => $target, 'sources' => [$source->id]]))->assertOk();
        $page->assertSee('data-pair-warning', false)
            ->assertSee(__('movement.merge.pair_warning', ['trip' => $source->reference_no, 'pair' => $return->reference_no]))
            ->assertSee('name="acknowledge_pairing"', false);
        $version = $page->viewData('preview')['version'];

        $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), ['sources' => [$source->id], 'version' => $version, 'reason' => 'x'])
            ->assertSessionHasErrors('acknowledge_pairing');
        $this->assertSame($return->id, (int) $source->fresh()->paired_trip_id);

        $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), ['sources' => [$source->id], 'version' => $version, 'reason' => 'x', 'acknowledge_pairing' => 1])
            ->assertRedirect(route('movement.trips.show', $target));
        $this->assertNull($return->fresh()->paired_trip_id);
    }

    // ---- revert and history ------------------------------------------------------------------------------------------

    public function test_the_planner_shows_the_merge_history_and_reverts_with_a_reason(): void
    {
        [$target, $source] = $this->pairOfTrips();
        $this->actingAs($this->manager)->get(route('movement.trips.show', $target))->assertOk()->assertSee('data-merge-link', false);
        $this->actingAs($this->manager)->post(route('movement.trips.merge.store', $target), ['sources' => [$source->id], 'version' => $this->previewVersion($target, [$source->id]), 'reason' => 'Low demand']);
        $merge = TripMerge::query()->sole();

        $this->actingAs($this->manager)->get(route('movement.trips.show', $target))->assertOk()
            ->assertSee('data-merge-row="'.$merge->id.'"', false)->assertSee('data-merge-revert', false)->assertSee('Low demand');
        $this->actingAs($this->manager)->get(route('movement.trips.show', $source))->assertOk()
            ->assertSee('data-merged-into', false)->assertSee($target->reference_no)->assertDontSee('data-merge-link', false);
        // A planner without trips.merge sees the history but no revert form.
        $planner = User::factory()->create(['status' => 'active']);
        $planner->givePermissionTo('movement.trips.plan');
        $this->actingAs($planner->fresh())->get(route('movement.trips.show', $target))->assertOk()->assertSee('data-merge-row="'.$merge->id.'"', false)->assertDontSee('data-merge-revert', false);

        $this->actingAs($this->manager)->post(route('movement.trips.merges.revert', [$target, $merge]), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->manager)->post(route('movement.trips.merges.revert', [$source, $merge]), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->manager)->post(route('movement.trips.merges.revert', [$target, $merge]), ['reason' => 'Second bus'])
            ->assertRedirect(route('movement.trips.show', $target))->assertSessionHas('success');
        $this->assertSame(Trip::STATUS_DRAFT, $source->fresh()->status);
        $this->actingAs($this->manager)->get(route('movement.trips.show', $target))->assertOk()->assertDontSee('data-merge-revert', false)->assertSee('Second bus');
        $this->actingAs($this->manager)->post(route('movement.trips.merges.revert', [$target, $merge]), ['reason' => 'Again'])
            ->assertSessionHasErrors(['merge' => __('movement.merge.errors.already_reverted')]);
    }

    public function test_merge_writes_are_csrf_protected(): void
    {
        foreach (['movement.trips.merge.store', 'movement.trips.merges.revert'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame(['POST'], array_values(array_diff($route->methods(), ['HEAD'])), $name);
            $this->assertContains('web', $route->gatherMiddleware(), $name);
        }
        $this->assertContains(VerifyCsrfToken::class, app('router')->getMiddlewareGroups()['web']);

        $middleware = new class(app(), app('encrypter')) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        foreach ([route('movement.trips.merge.store', 1), route('movement.trips.merges.revert', [1, 1])] as $url) {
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
}
