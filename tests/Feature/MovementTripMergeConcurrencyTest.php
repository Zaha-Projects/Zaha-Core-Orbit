<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 8A merge race (plan §5.2, §11.5, §12.3; Revision 14): a merge against concurrent joins on the source and the
 * target, each in its own PHP process (tests/Support/movement-booking-worker.php) against the same MySQL database,
 * all released at the same instant. Invariants are checked on the committed rows afterwards.
 *
 * Runs migrate:fresh and commits rows, so it needs a disposable MySQL database (MOVEMENT_DISPOSABLE_DB=true).
 */
class MovementTripMergeConcurrencyTest extends TestCase
{
    use MovementTripFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        if (! filter_var(env('MOVEMENT_DISPOSABLE_DB', false), FILTER_VALIDATE_BOOLEAN) || config('database.connections.'.config('database.default').'.driver') !== 'mysql') {
            $this->markTestSkipped('Needs a disposable MySQL database (MOVEMENT_DISPOSABLE_DB=true), e.g. the test container.');
        }
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false; // committed rows: the next RefreshDatabase class rebuilds the schema
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> decoded outcomes in job order */
    private function parallel(array $jobs): array
    {
        $startAt = microtime(true) + max(4.0, 0.25 * count($jobs));
        $processes = [];
        foreach ($jobs as $i => $job) {
            $command = [PHP_BINARY, base_path('tests/Support/movement-booking-worker.php'), json_encode($job + ['start_at' => $startAt])];
            $processes[$i] = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path());
        }

        $results = [];
        foreach ($processes as $i => $process) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            proc_close($process);
            $decoded = json_decode(trim((string) collect(explode("\n", trim($out)))->last()), true);
            $this->assertIsArray($decoded, "Worker {$i} produced no result. stdout: {$out} stderr: {$err}");
            $this->assertFalse($decoded['late'] ?? true, "Worker {$i} booted after the start instant, so the race was not concurrent.");
            unset($decoded['late']);
            $results[$i] = $decoded;
        }
        $this->assertLessThan($startAt + 90, microtime(true), 'The workers took too long; the race may not have been concurrent.');

        return $results;
    }

    private function user(): User
    {
        return User::factory()->create(['status' => 'active']);
    }

    /** A published trip over the saved places A → B → C, $seats seats. */
    private function published(array $places, string $departLocal, int $seats): Trip
    {
        $trip = $this->trips()->createDraft($this->actor());
        foreach ($places as $place) {
            $this->trips()->addStop($trip, $this->actor(), ['location_id' => $place->id]);
        }
        $trip = $this->timed($trip->fresh(), $departLocal, array_fill(0, count($places) - 1, 30));
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle($seats)->id, $this->driver()->id);
        $this->trips()->schedule($trip, $this->actor());

        return $this->trips()->publish($trip, $this->actor())->fresh();
    }

    /** @return array<int, int> section → load from the committed counting bookings */
    private function loads(Trip $trip): array
    {
        $sequence = $trip->stops()->pluck('sequence', 'id');
        $loads = array_fill(1, $trip->stops()->count() - 1, 0);
        foreach (Booking::query()->where('movement_trip_id', $trip->id)->counting()->get() as $b) {
            for ($k = $sequence[$b->pickup_stop_id]; $k < $sequence[$b->dropoff_stop_id]; $k++) {
                $loads[$k] += $b->passenger_count;
            }
        }

        return $loads;
    }

    /** @return array{0: Trip, 1: Trip} a published target (08:00) and source (08:30) over A → B → C, with A → C bookings */
    private function targetAndSource(int $targetSeats, int $sourceSeats, int $targetBooked, int $sourceBooked): array
    {
        [$a, $b, $c] = [
            Location::create(['name_en' => 'A', 'name_ar' => 'A', 'latitude' => 31.95, 'longitude' => 35.91, 'is_active' => true]),
            Location::create(['name_en' => 'B', 'name_ar' => 'B', 'latitude' => 32.07, 'longitude' => 36.09, 'is_active' => true]),
            Location::create(['name_en' => 'C', 'name_ar' => 'C', 'latitude' => 32.56, 'longitude' => 35.85, 'is_active' => true]),
        ];
        $target = $this->published([$a, $b, $c], '2030-01-15 08:00', $targetSeats);
        $source = $this->published([$a, $b, $c], '2030-01-15 08:30', $sourceSeats);
        foreach ([[$target, $targetBooked], [$source, $sourceBooked]] as [$trip, $pax]) {
            if ($pax > 0) {
                app(BookingService::class)->join($trip, $this->user(), ['pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id, 'passenger_count' => $pax]);
            }
        }

        return [$target, $source];
    }

    /** @return array{0: Trip, 1: Trip, 2: list<int>, 3: list<int>, 4: array} target, source, target joins, source joins, merge outcome */
    private function race(int $targetSeats, int $sourceSeats, int $targetBooked, int $sourceBooked, int $joinsEach): array
    {
        [$target, $source] = $this->targetAndSource($targetSeats, $sourceSeats, $targetBooked, $sourceBooked);

        $spans = [[1, 2], [1, 3], [2, 3]];
        $jobs = [];
        foreach ([$target, $source] as $trip) {
            for ($i = 0; $i < $joinsEach; $i++) {
                [$p, $d] = $spans[$i % 3];
                $jobs[] = ['op' => 'join', 'trip' => $trip->id, 'user' => $this->user()->id, 'pickup' => $this->stopAt($trip, $p)->id, 'dropoff' => $this->stopAt($trip, $d)->id, 'pax' => 1];
            }
        }
        $jobs[] = ['op' => 'merge', 'trip' => $target->id, 'sources' => [$source->id], 'user' => $this->actor()->id];

        $results = $this->parallel($jobs);
        $merge = array_pop($results);

        return [$target->fresh(), $source->fresh(), array_slice($results, 0, $joinsEach), array_slice($results, $joinsEach), $merge];
    }

    /**
     * Forced order (step 1): the merge holds its locks after writing; one join on each trip starts only then, so it
     * waits for the merge's commit. @return array{0: Trip, 1: Trip, 2: array, 3: array, 4: array}
     */
    private function joinsBehindAMerge(int $targetSeats, int $targetBooked, int $sourceBooked): array
    {
        [$target, $source] = $this->targetAndSource($targetSeats, 10, $targetBooked, $sourceBooked);
        $signal = sys_get_temp_dir().'/movement-merge-lock-'.Str::uuid();
        $join = fn (Trip $trip) => ['op' => 'join', 'trip' => $trip->id, 'user' => $this->user()->id, 'pickup' => $this->stopAt($trip, 1)->id, 'dropoff' => $this->stopAt($trip, 3)->id, 'pax' => 1, 'wait_for' => $signal];
        try {
            [$merge, $onTarget, $onSource] = $this->parallel([
                ['op' => 'merge_hold', 'trip' => $target->id, 'sources' => [$source->id], 'user' => $this->actor()->id, 'signal' => $signal, 'hold_ms' => 3000],
                $join($target),
                $join($source),
            ]);
        } finally {
            @unlink($signal);
        }

        $this->assertTrue($merge['ok'], json_encode($merge));
        foreach ([$onTarget, $onSource] as $joined) {
            $this->assertGreaterThanOrEqual($merge['committed_at'], $joined['finished_at'], 'The join finished only after the merge committed.');
        }
        $this->assertSame(__('movement.bookings.errors.not_joinable'), $onSource['error'] ?? null, 'a join behind the merge sees the merged source');

        return [$target->fresh(), $source->fresh(), $merge, $onTarget, $onSource];
    }

    public function test_a_join_waiting_behind_a_merge_lands_on_the_target_and_one_on_the_source_is_refused(): void
    {
        [$target, $source, $merge, $onTarget] = $this->joinsBehindAMerge(30, 2, 3);

        $this->assertTrue($onTarget['ok'], json_encode($onTarget));
        $this->assertSame($target->id, (int) Booking::query()->findOrFail($onTarget['id'])->movement_trip_id);
        $this->assertSame([Trip::STATUS_MERGED, 0], [$source->status, Booking::query()->where('movement_trip_id', $source->id)->whereIn('status', Booking::ACTIVE_STATUSES)->count()]);
        $this->assertSame([1 => 6, 2 => 6], $this->loads($target), '2 + 3 moved + 1 joined after the merge');
        fwrite(STDERR, sprintf("\n[merge forced order] join waited %.2fs behind the merge\n", $onTarget['finished_at'] - $onTarget['started_at']));
    }

    public function test_a_merge_that_exactly_fills_the_target_succeeds_and_joins_behind_it_are_refused(): void
    {
        [$target, , , $onTarget] = $this->joinsBehindAMerge(12, 7, 5);

        $this->assertFalse($onTarget['ok'], 'the target is full after the merge');
        $this->assertSame([1 => 12, 2 => 12], $this->loads($target), 'exactly the seats offered, never more');
    }

    public function test_a_merge_racing_joins_on_both_trips_moves_every_source_booking_and_never_oversells(): void
    {
        [$target, $source, $targetJoins, $sourceJoins, $merge] = $this->race(30, 10, 0, 0, 10);

        $this->assertTrue($merge['ok'], json_encode($merge));
        $this->assertSame([Trip::STATUS_MERGED, $target->id], [$source->status, (int) $source->merged_into_trip_id]);
        $this->assertSame(0, Booking::query()->where('movement_trip_id', $source->id)->whereIn('status', Booking::ACTIVE_STATUSES)->count());
        $this->assertTrue(collect($targetJoins)->every(fn (array $r) => $r['ok']), 'joins on the target never conflict with the merge');

        // A join on the source either committed before the merge (and moved with it) or saw a merged trip.
        $landed = collect($sourceJoins)->where('ok', true)->pluck('id')->all();
        foreach (collect($sourceJoins)->where('ok', false) as $refused) {
            $this->assertSame(__('movement.bookings.errors.not_joinable'), $refused['error']);
        }
        $this->assertEqualsCanonicalizing($landed, array_map('intval', array_keys(TripMerge::query()->sole()->booking_map)));
        foreach (array_merge($landed, collect($targetJoins)->pluck('id')->all()) as $id) {
            $this->assertSame($target->id, (int) Booking::query()->findOrFail($id)->movement_trip_id);
        }
        $this->assertLessThanOrEqual(30, max($this->loads($target)));
        fwrite(STDERR, sprintf("\n[merge race, room] source joins landed %d/10, merge attempts %d, merge %.2fs\n", count($landed), $merge['attempts'], $merge['finished_at'] - $merge['started_at']));
    }

    public function test_a_merge_racing_joins_with_tight_seats_either_fits_or_is_refused_and_nothing_oversells(): void
    {
        [$target, $source, $targetJoins, $sourceJoins, $merge] = $this->race(12, 10, 6, 4, 6);

        if ($merge['ok']) {
            $this->assertSame(Trip::STATUS_MERGED, $source->status);
            $this->assertSame(0, Booking::query()->where('movement_trip_id', $source->id)->whereIn('status', Booking::ACTIVE_STATUSES)->count());
        } else {
            $overCapacity = collect(range(13, 40))->contains(fn (int $load) => str_contains($merge['error'], __('movement.trips.conflicts.load_exceeds_capacity', ['load' => $load, 'seats' => 12])));
            $this->assertTrue($overCapacity || $merge['error'] === __('movement.merge.errors.changed'), $merge['error']);
            $this->assertSame(Trip::STATUS_PUBLISHED, $source->status);
            $this->assertSame(0, TripMerge::query()->count());
            $this->assertLessThanOrEqual(10, max($this->loads($source)));
        }
        $this->assertLessThanOrEqual(12, max($this->loads($target)));
        $okSource = collect($sourceJoins)->where('ok', true)->count();
        fwrite(STDERR, sprintf("\n[merge race, tight] merge %s, source joins landed %d/6, target joins landed %d/6, attempts %s\n",
            $merge['ok'] ? 'committed' : 'refused: '.$merge['error'], $okSource, collect($targetJoins)->where('ok', true)->count(), $merge['attempts'] ?? '-'));
    }
}
