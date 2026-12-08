<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\MovementRequestWorkflow;
use App\Modules\Movement\Services\TripExecutionService;
use Database\Seeders\MovementPermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 9A execution races (plan §5.2, §11.5, §15.3; Revision 16): starting or completing a trip against manager-created
 * bookings, planner edits and no-shows, each in its own PHP process (tests/Support/movement-booking-worker.php) against
 * the same MySQL database, released at the same instant; plus one forced-order test. Invariants are checked on the
 * committed rows afterwards.
 *
 * Runs migrate:fresh and commits rows, so it needs a disposable MySQL database (MOVEMENT_DISPOSABLE_DB=true).
 */
class MovementTripExecutionConcurrencyTest extends TestCase
{
    use MovementTripFixtures;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        if (! filter_var(env('MOVEMENT_DISPOSABLE_DB', false), FILTER_VALIDATE_BOOLEAN) || config('database.connections.'.config('database.default').'.driver') !== 'mysql') {
            $this->markTestSkipped('Needs a disposable MySQL database (MOVEMENT_DISPOSABLE_DB=true), e.g. the test container.');
        }
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        $this->seed(RolesSeeder::class);
        $this->seed(MovementPermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->manager->assignRole('movement_manager');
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

    /** A published A → B → C trip at 2030-01-15 $time with $seats seats. Workers record "now", before the plan: allowed. */
    private function published(string $time, int $seats): Trip
    {
        $trip = $this->timed($this->tripWithStops(['A', 'B', 'C']), '2030-01-15 '.$time, [30, 30]);
        $trip = $this->trips()->assign($trip, $this->actor(), $this->vehicle($seats)->id, $this->driver()->id);
        $this->trips()->schedule($trip, $this->actor());

        return $this->trips()->publish($trip->fresh(), $this->actor())->fresh();
    }

    /** @return array<int, int> section → load from the committed counting bookings */
    private function loads(Trip $trip): array
    {
        return app(BookingService::class)->loads($trip->fresh());
    }

    private function outcomes(array $results): string
    {
        return json_encode(array_map(fn ($r) => $r['ok'] ? 'ok' : $r['error'], $results), JSON_UNESCAPED_UNICODE);
    }

    public function test_starting_a_trip_racing_walk_in_bookings_never_oversells_and_only_later_stops_book_after_the_start(): void
    {
        $trip = $this->published('08:00', 12);
        $jobs = [];
        for ($i = 0; $i < 8; $i++) {
            // Half from A (the start departs it), half from B (not yet departed: may land after the start, Revision 17 item 4).
            $jobs[] = ['op' => 'manager_book', 'trip' => $trip->id, 'user' => $this->manager->id, 'pax' => 2, 'from' => $i % 2 === 0 ? 1 : 2];
        }
        $jobs[] = ['op' => 'start', 'trip' => $trip->id, 'user' => $this->manager->id];

        $t0 = microtime(true);
        $results = $this->parallel($jobs);
        $start = array_pop($results);

        $this->assertTrue($start['ok'], json_encode($start));
        $trip = $trip->fresh();
        $this->assertSame(Trip::STATUS_IN_PROGRESS, $trip->status);
        $full = __('movement.trips.errors.no_seats', ['available' => 0]);
        $startedAudit = AuditLog::query()->where('action', 'trip.started')->where('entity_id', $trip->id)->sole()->id;
        $after = 0;
        foreach ($results as $i => $r) {
            $fromA = $i % 2 === 0;
            if (! $r['ok']) {
                $this->assertContains($r['error'], $fromA ? [__('movement.bookings.errors.pickup_departed'), $full] : [$full], $this->outcomes($results));
                continue;
            }
            $auditId = AuditLog::query()->where('action', 'booking.created_by_manager')->where('entity_id', $r['id'])->sole()->id;
            if ($fromA) {
                $this->assertLessThan($startedAudit, $auditId, 'a walk-in at the departed stop A never lands after the start');
            } elseif ($auditId > $startedAudit) {
                $after++;
            }
        }
        $loads = $this->loads($trip);
        $this->assertLessThanOrEqual(12, max($loads), 'never oversold');
        $this->assertSame(collect($results)->where('ok', true)->count() * 2, $loads[2], 'every landed walk-in rides section B → C');
        fwrite(STDERR, sprintf("\n[execution race, walk-ins] landed: %d from A, %d from B (%d after the start), %.2fs\n",
            collect($results)->filter(fn ($r, $i) => $r['ok'] && $i % 2 === 0)->count(), collect($results)->filter(fn ($r, $i) => $r['ok'] && $i % 2 === 1)->count(), $after, microtime(true) - $t0));
    }

    public function test_starting_a_trip_racing_planner_edits_leaves_every_edit_either_before_the_start_or_refused(): void
    {
        $trip = $this->published('08:00', 12);
        app(BookingService::class)->createForOthers($trip, $this->manager, ['walk_in' => true, 'notes' => 'Group', 'passenger_count' => 3, 'pickup_stop_id' => $this->stopAt($trip, 1)->id, 'dropoff_stop_id' => $this->stopAt($trip, 3)->id]);
        $jobs = [
            ['op' => 'seats', 'trip' => $trip->id, 'user' => $this->manager->id, 'seats' => 11],
            ['op' => 'seats', 'trip' => $trip->id, 'user' => $this->manager->id, 'seats' => 10],
            ['op' => 'assign_driver', 'trip' => $trip->id, 'user' => $this->manager->id, 'driver' => $this->driver()->id],
            ['op' => 'assign_driver', 'trip' => $trip->id, 'user' => $this->manager->id, 'driver' => $this->driver()->id],
            ['op' => 'start', 'trip' => $trip->id, 'user' => $this->manager->id],
        ];

        $t0 = microtime(true);
        $results = $this->parallel($jobs);
        $start = array_pop($results);

        $this->assertTrue($start['ok'], json_encode($start));
        $this->assertSame(Trip::STATUS_IN_PROGRESS, $trip->fresh()->status);
        $startedAudit = AuditLog::query()->where('action', 'trip.started')->where('entity_id', $trip->id)->sole()->id;
        $edits = AuditLog::query()->where('entity_id', $trip->id)->whereIn('action', ['trip.seat_capacity_changed', 'trip.assigned', 'trip.driver_reassigned', 'trip.vehicle_reassigned', 'trip.reassigned'])->pluck('id');
        foreach ($edits as $id) {
            $this->assertLessThan($startedAudit, $id, 'no edit committed after the start');
        }
        foreach (collect($results)->where('ok', false) as $refused) {
            $this->assertSame(__('movement.trips.errors.not_editable'), $refused['error'], $this->outcomes($results));
        }
        $trip = $trip->fresh();
        $this->assertGreaterThanOrEqual(3, max($this->loads($trip)));
        $this->assertLessThanOrEqual((int) $trip->seat_capacity, max($this->loads($trip)));
        fwrite(STDERR, sprintf("\n[execution race, edits] %d/4 edits landed before the start: %s, %.2fs\n", collect($results)->where('ok', true)->count(), $this->outcomes($results), microtime(true) - $t0));
    }

    public function test_completing_a_trip_racing_no_shows_leaves_every_request_fulfilment_consistent(): void
    {
        $trip = $this->published('08:00', 20);
        $legs = [];
        for ($i = 0; $i < 4; $i++) {
            $legs[] = $leg = $this->approvedLeg(3, '2030-01-15 12:00');
            $this->trips()->allocateRequestLeg($leg, $trip->fresh(), $this->stopAt($trip, 1), $this->stopAt($trip, 3), 3, $this->actor());
        }
        $bookings = Booking::query()->where('movement_trip_id', $trip->id)->orderBy('id')->get();
        app(TripExecutionService::class)->recordDeparture($trip, $this->stopAt($trip, 1), $this->manager);

        $jobs = [];
        foreach ($bookings->take(3) as $booking) {
            $jobs[] = ['op' => 'no_show', 'booking' => $booking->id, 'user' => $this->manager->id];
        }
        $jobs[] = ['op' => 'complete', 'trip' => $trip->id, 'user' => $this->manager->id];

        $t0 = microtime(true);
        $results = $this->parallel($jobs);
        $complete = array_pop($results);

        $this->assertTrue($complete['ok'], json_encode($complete));
        $this->assertTrue(collect($results)->every(fn ($r) => $r['ok']), 'no-shows are allowed before and after completion: '.$this->outcomes($results));
        $this->assertSame(Trip::STATUS_COMPLETED, $trip->fresh()->status);
        $this->assertSame([Booking::STATUS_NO_SHOW, Booking::STATUS_NO_SHOW, Booking::STATUS_NO_SHOW, Booking::STATUS_CONFIRMED], $bookings->map(fn ($b) => $b->fresh()->status)->all());
        $this->assertSame([1 => 12, 2 => 12], $this->loads($trip), 'no-show seats stay counted (D21)');

        // Stored fulfilment equals a fresh derivation: no update was lost between the completion and the no-shows.
        // A no-show counts as served (Revision 17 item 3): every request completes, none is flagged as dropped.
        foreach ($legs as $i => $leg) {
            $request = MovementRequest::query()->findOrFail($leg->movement_request_id);
            $stored = $request->fulfilment_status;
            app(MovementRequestWorkflow::class)->refreshFulfilment($request);
            $this->assertSame($stored, $request->fresh()->fulfilment_status, "request {$i}");
            $this->assertSame([MovementRequest::FULFILMENT_COMPLETED, null], [$stored, $request->fulfilment_dropped_at], "request {$i}");
        }
        fwrite(STDERR, sprintf("\n[execution race, completion vs no-shows] %.2fs\n", microtime(true) - $t0));
    }

    public function test_forced_order_a_booking_and_an_edit_waiting_behind_a_start_are_refused_after_its_commit(): void
    {
        $trip = $this->published('08:00', 12);
        $signal = sys_get_temp_dir().'/movement-start-lock-'.Str::uuid();
        try {
            [$start, $book, $edit] = $this->parallel([
                ['op' => 'start_hold', 'trip' => $trip->id, 'user' => $this->manager->id, 'signal' => $signal, 'hold_ms' => 3000],
                ['op' => 'manager_book', 'trip' => $trip->id, 'user' => $this->manager->id, 'pax' => 2, 'wait_for' => $signal],
                ['op' => 'seats', 'trip' => $trip->id, 'user' => $this->manager->id, 'seats' => 10, 'wait_for' => $signal],
            ]);
        } finally {
            @unlink($signal);
        }

        $this->assertTrue($start['ok'], json_encode($start));
        foreach ([$book, $edit] as $waiter) {
            $this->assertGreaterThanOrEqual($start['committed_at'], $waiter['finished_at'], 'it finished only after the start committed');
        }
        $this->assertSame(__('movement.bookings.errors.pickup_departed'), $book['error'] ?? null, 'the start departed stop A (Revision 17 item 4)');
        $this->assertSame(__('movement.trips.errors.not_editable'), $edit['error'] ?? null);
        $this->assertSame([Trip::STATUS_IN_PROGRESS, 12, 0], [$trip->fresh()->status, (int) $trip->fresh()->seat_capacity, Booking::query()->where('movement_trip_id', $trip->id)->count()]);
        fwrite(STDERR, sprintf("\n[execution forced order] booking waited %.2fs, edit waited %.2fs behind the start\n", $book['finished_at'] - $book['started_at'], $edit['finished_at'] - $edit['started_at']));
    }
}
