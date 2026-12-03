<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 6A concurrency (plan §11.5–11.7, §11.6; Phase 6 acceptance; Revision 10) with real parallel writers: each
 * attempt runs in its own PHP process (tests/Support/movement-booking-worker.php) against the same MySQL database,
 * all released at the same instant. Invariants are checked on the committed rows afterwards.
 *
 * Runs migrate:fresh and commits rows, so it needs a disposable MySQL database (MOVEMENT_DISPOSABLE_DB=true).
 */
class MovementBookingConcurrencyTest extends TestCase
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

    /**
     * Run every job in its own process, released together; return the decoded outcomes in job order.
     *
     * @param list<array<string, mixed>> $jobs
     * @return list<array{ok: bool, id?: int, error?: string}>
     */
    private function parallel(array $jobs): array
    {
        $startAt = microtime(true) + max(4.0, 0.25 * count($jobs)); // time for every process to boot first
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
            $line = trim((string) collect(explode("\n", trim($out)))->last());
            $decoded = json_decode($line, true);
            $this->assertIsArray($decoded, "Worker {$i} produced no result. stdout: {$out} stderr: {$err}");
            $this->assertFalse($decoded['late'] ?? true, "Worker {$i} booted after the start instant, so the race was not concurrent.");
            unset($decoded['late']);
            $results[$i] = $decoded;
        }
        $this->assertLessThan($startAt + 60, microtime(true), 'The workers took too long; the race may not have been concurrent.');

        return $results;
    }

    private function user(): User
    {
        return User::factory()->create(['status' => 'active']);
    }

    /** A published trip over $names with $seats seats (vehicle capacity), booking open until 2030. */
    private function publishedTrip(array $names, int $seats): Trip
    {
        $trip = $this->tripWithStops($names);
        $trip = $this->timed($trip, '2030-01-15 08:00', array_fill(0, count($names) - 1, 30));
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

    public function test_fifty_parallel_joins_never_oversell_any_section(): void
    {
        $trip = $this->publishedTrip(['A', 'B', 'C', 'D'], 20);
        $stops = $trip->stops()->pluck('id')->values()->all(); // sequences 1..4
        $spans = [[0, 1], [0, 2], [0, 3], [1, 2], [1, 3], [2, 3]];
        $jobs = [];
        mt_srand(6);
        for ($i = 0; $i < 50; $i++) {
            [$p, $d] = $spans[$i % count($spans)];
            $jobs[] = ['op' => 'join', 'trip' => $trip->id, 'user' => $this->user()->id, 'pickup' => $stops[$p], 'dropoff' => $stops[$d], 'pax' => mt_rand(1, 3), 'token' => (string) Str::uuid()];
        }

        $results = $this->parallel($jobs);

        $ok = collect($results)->where('ok', true)->count();
        $refused = collect($results)->where('ok', false);
        $this->assertSame(50, $ok + $refused->count());
        $this->assertGreaterThan(0, $ok);
        $this->assertGreaterThan(0, $refused->count(), 'Demand (~100 seats) exceeds capacity (20): some joins must be refused.');
        foreach ($refused as $r) {
            $this->assertStringContainsString(explode(':', __('movement.trips.errors.no_seats'))[0], $r['error'], 'Only capacity refusals are expected.');
        }
        foreach ($this->loads($trip) as $k => $load) {
            $this->assertLessThanOrEqual(20, $load, "Section {$k} oversold.");
        }
        $this->assertSame($ok, Booking::query()->where('movement_trip_id', $trip->id)->where('status', Booking::STATUS_CONFIRMED)->count());
    }

    public function test_the_same_client_token_submitted_in_parallel_gives_one_booking(): void
    {
        $trip = $this->publishedTrip(['A', 'B'], 20);
        $stops = $trip->stops()->pluck('id')->all();
        $user = $this->user();
        $token = (string) Str::uuid();

        $results = $this->parallel(array_fill(0, 10, ['op' => 'join', 'trip' => $trip->id, 'user' => $user->id, 'pickup' => $stops[0], 'dropoff' => $stops[1], 'pax' => 2, 'token' => $token]));

        $this->assertSame(1, Booking::query()->where('client_token', $token)->count());
        $id = Booking::query()->where('client_token', $token)->value('id');
        $this->assertSame(array_fill(0, 10, ['ok' => true, 'id' => $id]), $results, 'Every repeat returns the same booking.');
        $this->assertSame([1 => 2], $this->loads($trip));
    }

    public function test_one_active_join_per_user_and_trip_holds_under_a_race(): void
    {
        $trip = $this->publishedTrip(['A', 'B'], 20);
        $stops = $trip->stops()->pluck('id')->all();
        $user = $this->user();
        $jobs = [];
        for ($i = 0; $i < 10; $i++) {
            $jobs[] = ['op' => 'join', 'trip' => $trip->id, 'user' => $user->id, 'pickup' => $stops[0], 'dropoff' => $stops[1], 'pax' => 1, 'token' => (string) Str::uuid()];
        }

        $results = $this->parallel($jobs);

        $this->assertSame(1, collect($results)->where('ok', true)->count());
        foreach (collect($results)->where('ok', false) as $r) {
            $this->assertSame(__('movement.bookings.errors.already_joined'), $r['error']);
        }
        $this->assertSame(1, Booking::query()->where('movement_trip_id', $trip->id)->where('booked_by_user_id', $user->id)->whereIn('status', Booking::ACTIVE_STATUSES)->count());
    }

    public function test_confirm_rechecks_capacity_when_two_pending_bookings_race_for_the_last_seats(): void
    {
        for ($round = 0; $round < 5; $round++) {
            $trip = $this->publishedTrip(['A', 'B'], 10);
            $stops = $trip->stops()->pluck('id')->all();
            $service = app(BookingService::class);
            $service->join($trip, $this->user(), ['pickup_stop_id' => $stops[0], 'dropoff_stop_id' => $stops[1], 'passenger_count' => 6]); // 4 seats left
            config(['movement.booking.mode' => 'manager_approval']);
            $first = $service->join($trip, $this->user(), ['pickup_stop_id' => $stops[0], 'dropoff_stop_id' => $stops[1], 'passenger_count' => 4]);
            $second = $service->join($trip, $this->user(), ['pickup_stop_id' => $stops[0], 'dropoff_stop_id' => $stops[1], 'passenger_count' => 4]);
            config(['movement.booking.mode' => 'auto_confirm']);
            $this->assertSame([Booking::STATUS_PENDING, Booking::STATUS_PENDING], [$first->status, $second->status], 'Pending bookings hold no seats, so both were accepted.');

            $manager = $this->user();
            $results = $this->parallel([
                ['op' => 'confirm', 'booking' => $first->id, 'user' => $manager->id, 'mode' => 'manager_approval'],
                ['op' => 'confirm', 'booking' => $second->id, 'user' => $manager->id, 'mode' => 'manager_approval'],
            ]);

            $this->assertSame(1, collect($results)->where('ok', true)->count(), "Round {$round}: exactly one confirmation wins.");
            $statuses = Booking::query()->whereKey([$first->id, $second->id])->pluck('status')->sort()->values()->all();
            $this->assertSame([Booking::STATUS_CONFIRMED, Booking::STATUS_PENDING], $statuses, 'The loser stays pending.');
            $this->assertSame([1 => 10], $this->loads($trip));
        }
    }

    public function test_leg_reduction_racing_an_allocation_never_leaves_the_leg_over_allocated(): void
    {
        $outcomes = [];
        for ($round = 0; $round < 6; $round++) {
            $leg = $this->approvedLeg(10, '2030-01-15 12:00');
            $trip = $this->tripWithStops(['A', 'B'], 20);
            [$from, $to] = [$this->stopAt($trip, 1), $this->stopAt($trip, 2)];
            $this->trips()->allocateRequestLeg($leg, $trip, $from, $to, 4, $this->actor()); // allocated 4 of 10
            $manager = $this->user();

            $jobs = [
                ['op' => 'reduce', 'leg' => $leg->id, 'user' => $manager->id, 'pax' => 6],
                ['op' => 'allocate', 'leg' => $leg->id, 'trip' => $trip->id, 'pickup' => $from->id, 'dropoff' => $to->id, 'pax' => 4, 'user' => $manager->id],
            ];
            $results = $this->parallel($round % 2 ? array_reverse($jobs) : $jobs);

            $this->assertSame(1, collect($results)->where('ok', true)->count(), "Round {$round}: exactly one of the two succeeds.");
            $fresh = MovementRequestLeg::query()->find($leg->id);
            $allocated = (int) Booking::query()->where('request_leg_id', $leg->id)->where('status', Booking::STATUS_CONFIRMED)->sum('passenger_count');
            $this->assertLessThanOrEqual($fresh->passenger_count, $allocated, "Round {$round}: the leg is over-allocated.");
            $this->assertContains([$fresh->passenger_count, $allocated], [[6, 4], [10, 8]]);
            $outcomes[] = $fresh->passenger_count === 6 ? 'reduce' : 'allocate';
        }
        fwrite(STDERR, "\n[leg race winners: ".implode(', ', $outcomes)."]\n");
    }

    /**
     * The ordering the random race never produced (6A report): the allocation takes the leg lock first and holds it,
     * then the reduction runs. The reduction must wait for the lock and then be refused below the new allocation.
     */
    public function test_a_reduction_waiting_behind_an_allocation_is_refused_below_the_new_allocation(): void
    {
        $leg = $this->approvedLeg(10, '2030-01-15 12:00');
        $trip = $this->tripWithStops(['A', 'B'], 20);
        [$from, $to] = [$this->stopAt($trip, 1), $this->stopAt($trip, 2)];
        $this->trips()->allocateRequestLeg($leg, $trip, $from, $to, 4, $this->actor()); // allocated 4 of 10
        $manager = $this->user();
        $signal = sys_get_temp_dir().'/movement-leg-lock-'.Str::uuid();

        try {
            [$allocation, $reduction] = $this->parallel([
                ['op' => 'allocate_hold', 'leg' => $leg->id, 'trip' => $trip->id, 'pickup' => $from->id, 'dropoff' => $to->id, 'pax' => 4, 'user' => $manager->id, 'signal' => $signal, 'hold_ms' => 3000],
                ['op' => 'reduce', 'leg' => $leg->id, 'user' => $manager->id, 'pax' => 6, 'wait_for' => $signal],
            ]);
        } finally {
            @unlink($signal);
        }

        $this->assertTrue($allocation['ok'], 'The allocation holding the lock succeeds: '.json_encode($allocation));
        $this->assertFalse($reduction['ok'], 'The reduction must be refused.');
        $this->assertSame(__('movement.bookings.errors.reduce_below_allocation', ['allocated' => 8]), $reduction['error'], 'Refused against the new allocation (8), not the old one (4).');
        $this->assertGreaterThanOrEqual($allocation['committed_at'], $reduction['finished_at'], 'The reduction finished only after the allocation committed.');
        $this->assertGreaterThan(2.0, $reduction['finished_at'] - $reduction['started_at'], 'The reduction started while the lock was held and waited for it.');

        $this->assertSame(10, MovementRequestLeg::query()->find($leg->id)->passenger_count);
        $this->assertSame(8, (int) Booking::query()->where('request_leg_id', $leg->id)->where('status', Booking::STATUS_CONFIRMED)->sum('passenger_count'));
    }
}
