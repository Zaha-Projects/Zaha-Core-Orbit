<?php

/*
 * Child process for MovementBookingConcurrencyTest (plan §11.5–11.7, Phase 6A), MovementTripMergeConcurrencyTest
 * (§12.3, Phase 8A) and MovementTripExecutionConcurrencyTest (§15.3, Phase 9A). Boots the application against the
 * same disposable MySQL database as the test, waits for a shared start instant so every worker acts at once, runs
 * one BookingService / TripSchedulingService operation and prints one JSON line with the outcome.
 *
 * Usage: php tests/Support/movement-booking-worker.php '<json>'
 *   {"op": "join|confirm|reduce|allocate|allocate_hold|merge|merge_hold|start|start_hold|complete|manager_book|seats|assign_driver|no_show",
 *    "start_at": <unix float>, "mode": "auto_confirm|manager_approval", ...op args}
 * Execution (9A): "start" records the departure from the first stop and "complete" the arrival at the last stop, now, as
 * "user"; "start_hold" starts inside an outer transaction like "allocate_hold". "manager_book" adds a walk-in of "pax"
 * from stop "from" (sequence, default 1) to the last stop; "seats" and "assign_driver" are planner edits; "no_show" marks "booking".
 * "merge" previews and merges "sources" into "trip" as a manager would; when a join lands between its preview and its
 * merge (the "trip changed" refusal) it previews again, up to 10 times. "merge_hold" previews, then merges inside an
 * outer transaction like "allocate_hold": it creates "signal" while its locks are held, holds them "hold_ms", commits.
 * Forced ordering (6B): "allocate_hold" allocates inside an outer transaction, so the leg lock is still held when it
 * returns; it then creates the "signal" file, holds the lock for "hold_ms" and commits. A worker with "wait_for" starts
 * its operation only once that file exists, so it runs while the lock is held and must wait for the commit.
 * Never run it outside the disposable test container.
 */

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Services\TripMergeService;
use App\Modules\Movement\Services\TripSchedulingService;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$args = json_decode($argv[1] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
if (! filter_var(env('MOVEMENT_DISPOSABLE_DB', false), FILTER_VALIDATE_BOOLEAN)) {
    fwrite(STDERR, "Refusing to run: MOVEMENT_DISPOSABLE_DB is not true.\n");
    exit(2);
}
// Without an .env the worker's cache store is the file store, which outlives the tests of a full run: drop any
// permission cache written against an earlier test's database, so roles and permissions load from this one.
app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
config(['movement.booking.mode' => $args['mode'] ?? 'auto_confirm']);

$late = microtime(true) > (float) ($args['start_at'] ?? 0); // booted after the start instant: not a real race
while (microtime(true) < (float) ($args['start_at'] ?? 0)) {
    usleep(1000);
}

if (isset($args['wait_for'])) {
    $deadline = microtime(true) + 30;
    while (! file_exists($args['wait_for']) && microtime(true) < $deadline) {
        usleep(1000);
    }
}
$startedAt = microtime(true);

$allocate = fn () => app(TripSchedulingService::class)->allocateRequestLeg(
    MovementRequestLeg::query()->findOrFail($args['leg']),
    Trip::query()->findOrFail($args['trip']),
    TripStop::query()->findOrFail($args['pickup']),
    TripStop::query()->findOrFail($args['dropoff']),
    (int) $args['pax'],
    User::query()->findOrFail($args['user'])
);
$committedAt = null;
$attempts = null;
$start = function () use ($args) {
    $trip = Trip::query()->findOrFail($args['trip']);

    return app(TripExecutionService::class)->recordDeparture($trip, $trip->stops()->get()->first(), User::query()->findOrFail($args['user']));
};
$merge = function () use ($args, &$attempts) {
    $merges = app(TripMergeService::class);
    $actor = User::query()->findOrFail($args['user']);
    $target = Trip::query()->findOrFail($args['trip']);
    for ($attempts = 1; ; $attempts++) {
        $preview = $merges->preview($target, $args['sources'], $actor);
        if (! $preview['ok']) {
            throw new IllegalMovementTransition(implode(' ', array_merge($preview['blockers'], $preview['conflicts'])));
        }
        try {
            return $merges->merge($target, $args['sources'], $actor, 'Merge race', $preview['version']);
        } catch (IllegalMovementTransition $e) {
            if ($attempts >= 10 || $e->getMessage() !== __('movement.merge.errors.changed')) {
                throw $e;
            }
        }
    }
};

try {
    $result = match ($args['op']) {
        'join' => app(BookingService::class)->join(
            Trip::query()->findOrFail($args['trip']),
            User::query()->findOrFail($args['user']),
            ['pickup_stop_id' => $args['pickup'], 'dropoff_stop_id' => $args['dropoff'], 'passenger_count' => $args['pax']],
            $args['token'] ?? null
        ),
        'confirm' => app(BookingService::class)->confirm(Booking::query()->findOrFail($args['booking']), User::query()->findOrFail($args['user'])),
        'reduce' => app(BookingService::class)->reduceLeg(MovementRequestLeg::query()->findOrFail($args['leg']), User::query()->findOrFail($args['user']), (int) $args['pax'], 'Fewer volunteers'),
        'allocate' => $allocate(),
        'merge' => $merge(),
        'merge_hold' => (function () use ($args, &$committedAt) {
            $merges = app(TripMergeService::class);
            $actor = User::query()->findOrFail($args['user']);
            $target = Trip::query()->findOrFail($args['trip']);
            $preview = $merges->preview($target, $args['sources'], $actor);
            if (! $preview['ok']) {
                throw new IllegalMovementTransition(implode(' ', array_merge($preview['blockers'], $preview['conflicts'])));
            }
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            DB::beginTransaction();
            $merged = $merges->merge($target, $args['sources'], $actor, 'Merge race', $preview['version']); // locks stay held
            touch($args['signal']);
            usleep(1000 * (int) $args['hold_ms']);
            $committedAt = microtime(true);
            DB::commit();

            return $merged;
        })(),
        'start' => $start(),
        'complete' => (function () use ($args) {
            $trip = Trip::query()->findOrFail($args['trip']);

            return app(TripExecutionService::class)->recordArrival($trip, $trip->stops()->get()->last(), User::query()->findOrFail($args['user']));
        })(),
        'start_hold' => (function () use ($start, $args, &$committedAt) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            DB::beginTransaction();
            $trip = $start(); // the leg and trip locks stay held
            touch($args['signal']);
            usleep(1000 * (int) $args['hold_ms']);
            $committedAt = microtime(true);
            DB::commit();

            return $trip;
        })(),
        'manager_book' => (function () use ($args) {
            $trip = Trip::query()->findOrFail($args['trip']);
            $stops = $trip->stops()->get();

            return app(BookingService::class)->createForOthers($trip, User::query()->findOrFail($args['user']), [
                'walk_in' => true, 'notes' => 'Race walk-in', 'passenger_count' => (int) $args['pax'],
                'pickup_stop_id' => $stops->firstWhere('sequence', (int) ($args['from'] ?? 1))->id, 'dropoff_stop_id' => $stops->last()->id,
            ]);
        })(),
        'seats' => app(TripSchedulingService::class)->setSeatCapacity(Trip::query()->findOrFail($args['trip']), User::query()->findOrFail($args['user']), (int) $args['seats']),
        'assign_driver' => (function () use ($args) {
            $trip = Trip::query()->findOrFail($args['trip']);

            return app(TripSchedulingService::class)->assign($trip, User::query()->findOrFail($args['user']), $trip->vehicle_id, (int) $args['driver']);
        })(),
        'no_show' => app(TripExecutionService::class)->recordNoShow(Booking::query()->findOrFail($args['booking']), User::query()->findOrFail($args['user'])),
        'allocate_hold' => (function () use ($allocate, $args, &$committedAt) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'); // as MovementTransaction does at top level
            DB::beginTransaction();
            $booking = $allocate(); // joins the outer transaction: the leg and trip locks stay held
            touch($args['signal']);
            usleep(1000 * (int) $args['hold_ms']);
            $committedAt = microtime(true);
            DB::commit();

            return $booking;
        })(),
    };
    $outcome = ['ok' => true, 'id' => $result->id];
} catch (Throwable $e) {
    $outcome = ['ok' => false, 'class' => get_class($e), 'error' => $e->getMessage()];
}
$timing = isset($args['wait_for']) || in_array($args['op'], ['allocate_hold', 'merge_hold', 'start_hold'], true) ? ['started_at' => $startedAt, 'finished_at' => microtime(true), 'committed_at' => $committedAt] : [];
$extra = $args['op'] === 'merge' ? ['attempts' => $attempts, 'started_at' => $startedAt, 'finished_at' => microtime(true)] : [];
echo json_encode($outcome + $timing + $extra + ['late' => $late]), "\n";
