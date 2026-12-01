<?php

/*
 * Child process for MovementBookingConcurrencyTest (plan §11.5–11.7, Phase 6A). Boots the application against the
 * same disposable MySQL database as the test, waits for a shared start instant so every worker acts at once, runs
 * one BookingService / TripSchedulingService operation and prints one JSON line with the outcome.
 *
 * Usage: php tests/Support/movement-booking-worker.php '<json>'
 *   {"op": "join|confirm|reduce|allocate", "start_at": <unix float>, "mode": "auto_confirm|manager_approval", ...op args}
 * Never run it outside the disposable test container.
 */

use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripSchedulingService;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$args = json_decode($argv[1] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
if (! filter_var(env('MOVEMENT_DISPOSABLE_DB', false), FILTER_VALIDATE_BOOLEAN)) {
    fwrite(STDERR, "Refusing to run: MOVEMENT_DISPOSABLE_DB is not true.\n");
    exit(2);
}
config(['movement.booking.mode' => $args['mode'] ?? 'auto_confirm']);

$late = microtime(true) > (float) ($args['start_at'] ?? 0); // booted after the start instant: not a real race
while (microtime(true) < (float) ($args['start_at'] ?? 0)) {
    usleep(1000);
}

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
        'allocate' => app(TripSchedulingService::class)->allocateRequestLeg(
            MovementRequestLeg::query()->findOrFail($args['leg']),
            Trip::query()->findOrFail($args['trip']),
            TripStop::query()->findOrFail($args['pickup']),
            TripStop::query()->findOrFail($args['dropoff']),
            (int) $args['pax'],
            User::query()->findOrFail($args['user'])
        ),
    };
    echo json_encode(['ok' => true, 'id' => $result->id, 'late' => $late]), "\n";
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'class' => get_class($e), 'error' => $e->getMessage(), 'late' => $late]), "\n";
}
