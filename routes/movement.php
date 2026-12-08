<?php

/*
 * Movement module routes (docs/movement-module-implementation-plan.md, D14).
 * Required from routes/web.php inside the existing auth group. URL prefix /dashboard/movement,
 * route names movement.*. Authorization is permission-based through Policies; no role: middleware.
 */

use App\Modules\Movement\Http\Controllers\Fleet\DriverController;
use App\Modules\Movement\Http\Controllers\Fleet\LocationController;
use App\Modules\Movement\Http\Controllers\Fleet\UnavailabilityController;
use App\Modules\Movement\Http\Controllers\Fleet\VehicleController;
use App\Modules\Movement\Http\Controllers\Fleet\VehicleTypeController;
use App\Modules\Movement\Http\Controllers\AvailabilityController;
use App\Modules\Movement\Http\Controllers\DriverWorkspaceController;
use App\Modules\Movement\Http\Controllers\MovementReportController;
use App\Modules\Movement\Http\Controllers\MovementSettingsController;
use App\Modules\Movement\Services\MovementReportService;
use App\Modules\Movement\Http\Controllers\Bookings\BookingController;
use App\Modules\Movement\Http\Controllers\Bookings\BookingDecisionController;
use App\Modules\Movement\Http\Controllers\MovementDashboardController;
use App\Modules\Movement\Http\Controllers\PublicTripController;
use App\Modules\Movement\Http\Controllers\ScheduleController;
use App\Modules\Movement\Http\Controllers\Requests\MovementRequestController;
use App\Modules\Movement\Http\Controllers\Requests\MovementRequestReviewController;
use App\Modules\Movement\Http\Controllers\Trips\TripPlanningController;
use App\Modules\Movement\Http\Controllers\Trips\TripPublicationController;
use App\Modules\Movement\Http\Controllers\Trips\TripExecutionController;
use App\Modules\Movement\Http\Controllers\Trips\TripMergeController;
use Illuminate\Support\Facades\Route;

Route::prefix('dashboard/movement')->name('movement.')->group(function () {
    // Module entry (5B, Revision 8): the target of the /dashboard/transport* redirects. Since Phase 7 it opens the
    // Overview (screen 1, Revision 12 item 5).
    Route::redirect('/', '/dashboard/movement/overview')->name('home');

    // Public (every authenticated user): aggregates only (D7); manager panels and details behind their permissions
    // (Revision 12 item 7). The Revision 4 fleet overview is absorbed by the Overview and redirects to it.
    Route::get('/overview', [MovementDashboardController::class, 'overview'])->name('overview');
    Route::redirect('/fleet-overview', '/dashboard/movement/overview')->name('fleet.overview');
    Route::get('/availability/summary', [AvailabilityController::class, 'summary'])->name('availability.summary');
    Route::get('/availability/vehicles', [AvailabilityController::class, 'vehicles'])->name('availability.vehicles');
    Route::get('/availability/drivers', [AvailabilityController::class, 'drivers'])->name('availability.drivers');

    // The schedule (screen 9, Phase 7): list, day, week and month; it replaces Phase 6's minimal list.
    Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule');

    // Requests (Phase 4A). Requester writes are throttled by movement-requests (D20 request part).
    Route::prefix('requests')->name('requests.')->group(function () {
        Route::get('/', [MovementRequestController::class, 'index'])->name('index');
        Route::get('/review', [MovementRequestReviewController::class, 'index'])->name('review.index');
        Route::get('/create', [MovementRequestController::class, 'create'])->name('create');
        Route::post('/', [MovementRequestController::class, 'store'])->middleware('throttle:movement-requests')->name('store');
        Route::get('/{movementRequest}', [MovementRequestController::class, 'show'])->whereNumber('movementRequest')->name('show');
        Route::get('/{movementRequest}/edit', [MovementRequestController::class, 'edit'])->whereNumber('movementRequest')->name('edit');
        Route::put('/{movementRequest}', [MovementRequestController::class, 'update'])->whereNumber('movementRequest')->middleware('throttle:movement-requests')->name('update');
        Route::post('/{movementRequest}/submit', [MovementRequestController::class, 'submit'])->whereNumber('movementRequest')->middleware('throttle:movement-requests')->name('submit');
        Route::post('/{movementRequest}/cancel', [MovementRequestController::class, 'cancel'])->whereNumber('movementRequest')->middleware('throttle:movement-requests')->name('cancel');
        Route::delete('/{movementRequest}', [MovementRequestController::class, 'destroy'])->whereNumber('movementRequest')->middleware('throttle:movement-requests')->name('destroy');
        Route::post('/{movementRequest}/review', [MovementRequestReviewController::class, 'startReview'])->whereNumber('movementRequest')->name('review.start');
        Route::post('/{movementRequest}/decision', [MovementRequestReviewController::class, 'decide'])->whereNumber('movementRequest')->name('review.decide');
        Route::post('/{movementRequest}/legs/{leg}/reduce', [MovementRequestReviewController::class, 'reduceLeg'])->whereNumber(['movementRequest', 'leg'])->name('legs.reduce');
    });

    // Trips: route planner (Phase 5A-2, screen 8). trips.plan for planning, the booking close time and the joining
    // switch; trips.publish for schedule/unschedule and publish/unpublish (Phase 6); trips.cancel for cancel.
    Route::prefix('trips')->name('trips.')->group(function () {
        Route::get('/', [TripPlanningController::class, 'index'])->name('index');
        Route::post('/', [TripPlanningController::class, 'store'])->name('store');
        Route::get('/{trip}', [TripPlanningController::class, 'show'])->whereNumber('trip')->name('show');
        Route::post('/{trip}/stops', [TripPlanningController::class, 'storeStop'])->whereNumber('trip')->name('stops.store');
        Route::put('/{trip}/stops/order', [TripPlanningController::class, 'reorderStops'])->whereNumber('trip')->name('stops.reorder');
        Route::put('/{trip}/stops/{stop}', [TripPlanningController::class, 'updateStop'])->whereNumber(['trip', 'stop'])->name('stops.update');
        Route::delete('/{trip}/stops/{stop}', [TripPlanningController::class, 'destroyStop'])->whereNumber(['trip', 'stop'])->name('stops.destroy');
        Route::put('/{trip}/timetable', [TripPlanningController::class, 'timetable'])->whereNumber('trip')->name('timetable');
        Route::put('/{trip}/seats', [TripPlanningController::class, 'seats'])->whereNumber('trip')->name('seats');
        Route::put('/{trip}/booking-close', [TripPlanningController::class, 'bookingClose'])->whereNumber('trip')->name('booking-close');
        Route::put('/{trip}/joining', [TripPlanningController::class, 'joining'])->whereNumber('trip')->name('joining');
        Route::put('/{trip}/assignment', [TripPlanningController::class, 'assign'])->whereNumber('trip')->name('assign');
        Route::post('/{trip}/pair', [TripPlanningController::class, 'pair'])->whereNumber('trip')->name('pair');
        Route::delete('/{trip}/pair', [TripPlanningController::class, 'unpair'])->whereNumber('trip')->name('unpair');
        Route::post('/{trip}/allocations', [TripPlanningController::class, 'allocate'])->whereNumber('trip')->name('allocations.store');
        Route::post('/{trip}/allocations/{booking}/release', [TripPlanningController::class, 'deallocate'])->whereNumber(['trip', 'booking'])->name('allocations.release');
        Route::post('/{trip}/allocations/{booking}/move', [TripPlanningController::class, 'reallocate'])->whereNumber(['trip', 'booking'])->name('allocations.move');
        Route::post('/{trip}/schedule', [TripPublicationController::class, 'schedule'])->whereNumber('trip')->name('schedule');
        Route::post('/{trip}/unschedule', [TripPublicationController::class, 'unschedule'])->whereNumber('trip')->name('unschedule');
        Route::post('/{trip}/publish', [TripPublicationController::class, 'publish'])->whereNumber('trip')->name('publish');
        Route::post('/{trip}/unpublish', [TripPublicationController::class, 'unpublish'])->whereNumber('trip')->name('unpublish');
        Route::post('/{trip}/cancel', [TripPublicationController::class, 'cancel'])->whereNumber('trip')->name('cancel');
        // Merge screen 13 (Phase 8B, §12): trips.merge for the screen, preview, merge and revert.
        Route::get('/{trip}/merge', [TripMergeController::class, 'show'])->whereNumber('trip')->name('merge');
        Route::post('/{trip}/merge', [TripMergeController::class, 'store'])->whereNumber('trip')->name('merge.store');
        Route::post('/{trip}/merges/{merge}/revert', [TripMergeController::class, 'revert'])->whereNumber(['trip', 'merge'])->name('merges.revert');
        // Execution panel (Phase 9B, Revisions 16–17): trips.execute for times and no-shows, bookings.manage for
        // on-behalf and walk-in bookings and cancelling them.
        Route::prefix('/{trip}/execution')->name('execution.')->group(function () {
            Route::post('/record', [TripExecutionController::class, 'record'])->whereNumber('trip')->name('record');
            Route::post('/correct', [TripExecutionController::class, 'correct'])->whereNumber('trip')->name('correct');
            Route::post('/bookings/{booking}/no-show', [TripExecutionController::class, 'noShow'])->whereNumber(['trip', 'booking'])->name('no-show');
            Route::post('/bookings/{booking}/revoke-no-show', [TripExecutionController::class, 'revokeNoShow'])->whereNumber(['trip', 'booking'])->name('revoke-no-show');
            Route::post('/bookings', [TripExecutionController::class, 'storeBooking'])->whereNumber('trip')->name('bookings.store');
            Route::post('/bookings/{booking}/cancel', [TripExecutionController::class, 'cancelBooking'])->whereNumber(['trip', 'booking'])->name('bookings.cancel');
        });
    });

    // Driver workspace (screen 14, Phase 9B; D13): only while driver self-service is on, for a linked driver; the
    // controller refuses (403) otherwise.
    Route::prefix('driver')->name('driver.')->group(function () {
        Route::get('/', [DriverWorkspaceController::class, 'index'])->name('index');
        Route::get('/trips/{trip}', [DriverWorkspaceController::class, 'show'])->whereNumber('trip')->name('trips.show');
        Route::post('/trips/{trip}/acknowledge', [DriverWorkspaceController::class, 'acknowledge'])->whereNumber('trip')->name('trips.acknowledge');
        Route::post('/trips/{trip}/record', [DriverWorkspaceController::class, 'record'])->whereNumber('trip')->name('trips.record');
        Route::post('/trips/{trip}/bookings/{booking}/no-show', [DriverWorkspaceController::class, 'noShow'])->whereNumber(['trip', 'booking'])->name('trips.no-show');
    });

    // Reports (screen 15, §17.2; Phase 9C): movement.reports.view; filters, CSV export.
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [MovementReportController::class, 'index'])->name('index');
        Route::get('/{report}', [MovementReportController::class, 'show'])->where('report', implode('|', MovementReportService::REPORTS))->name('show');
        Route::get('/{report}/export', [MovementReportController::class, 'export'])->where('report', implode('|', MovementReportService::REPORTS))->name('export');
    });

    // Movement settings (Phase 9B; movement.settings.manage, Revision 17): the driver self-service switch.
    Route::get('/settings', [MovementSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [MovementSettingsController::class, 'update'])->name('settings.update');

    // Published trips and joining (Phase 6, screens 10–11; R8: every authenticated active user). The minimal list
    // redirects to the schedule since Phase 7 (Revision 12 item 6). Join is throttled by movement-bookings (D20).
    Route::prefix('published-trips')->name('published.')->group(function () {
        Route::redirect('/', '/dashboard/movement/schedule')->name('index');
        Route::get('/suggestions', [PublicTripController::class, 'suggestions'])->name('suggestions');
        Route::get('/{trip}', [PublicTripController::class, 'show'])->whereNumber('trip')->name('show');
        Route::get('/{trip}/join', [BookingController::class, 'create'])->whereNumber('trip')->name('join');
        Route::post('/{trip}/join', [BookingController::class, 'store'])->whereNumber('trip')->middleware('throttle:movement-bookings')->name('join.store');
    });

    // Bookings (screen 12): own bookings for everyone (own cancel throttled); management needs movement.bookings.manage
    // (not throttled, §11.7).
    Route::prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::post('/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking')->middleware('throttle:movement-bookings')->name('cancel');
        Route::get('/manage', [BookingDecisionController::class, 'index'])->name('manage');
        Route::post('/{booking}/confirm', [BookingDecisionController::class, 'confirm'])->whereNumber('booking')->name('confirm');
        Route::post('/{booking}/reject', [BookingDecisionController::class, 'reject'])->whereNumber('booking')->name('reject');
        Route::post('/{booking}/manager-cancel', [BookingDecisionController::class, 'cancel'])->whereNumber('booking')->name('manager-cancel');
    });

    Route::prefix('vehicle-types')->name('vehicle-types.')->group(function () {
        Route::get('/', [VehicleTypeController::class, 'index'])->name('index');
        Route::post('/', [VehicleTypeController::class, 'store'])->name('store');
        Route::get('/{vehicleType}/edit', [VehicleTypeController::class, 'edit'])->whereNumber('vehicleType')->name('edit');
        Route::put('/{vehicleType}', [VehicleTypeController::class, 'update'])->whereNumber('vehicleType')->name('update');
        Route::delete('/{vehicleType}', [VehicleTypeController::class, 'destroy'])->whereNumber('vehicleType')->name('destroy');
        Route::post('/{vehicleType}/restore', [VehicleTypeController::class, 'restore'])->whereNumber('vehicleType')->withTrashed()->name('restore');
    });

    Route::prefix('vehicles')->name('vehicles.')->group(function () {
        Route::get('/', [VehicleController::class, 'index'])->name('index');
        Route::get('/create', [VehicleController::class, 'create'])->name('create');
        Route::post('/', [VehicleController::class, 'store'])->name('store');
        Route::get('/{vehicle}', [VehicleController::class, 'show'])->whereNumber('vehicle')->name('show');
        Route::get('/{vehicle}/edit', [VehicleController::class, 'edit'])->whereNumber('vehicle')->name('edit');
        Route::put('/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle')->name('update');
        Route::post('/{vehicle}/status', [VehicleController::class, 'changeStatus'])->whereNumber('vehicle')->name('status');
        Route::delete('/{vehicle}', [VehicleController::class, 'destroy'])->whereNumber('vehicle')->name('destroy');
        Route::post('/{vehicle}/restore', [VehicleController::class, 'restore'])->whereNumber('vehicle')->withTrashed()->name('restore');
    });

    Route::prefix('drivers')->name('drivers.')->group(function () {
        Route::get('/', [DriverController::class, 'index'])->name('index');
        Route::get('/create', [DriverController::class, 'create'])->name('create');
        Route::post('/', [DriverController::class, 'store'])->name('store');
        Route::get('/{driver}', [DriverController::class, 'show'])->whereNumber('driver')->name('show');
        Route::get('/{driver}/edit', [DriverController::class, 'edit'])->whereNumber('driver')->name('edit');
        Route::put('/{driver}', [DriverController::class, 'update'])->whereNumber('driver')->name('update');
        Route::post('/{driver}/link', [DriverController::class, 'link'])->whereNumber('driver')->name('link');
        Route::delete('/{driver}/link', [DriverController::class, 'unlink'])->whereNumber('driver')->name('unlink');
        Route::delete('/{driver}', [DriverController::class, 'destroy'])->whereNumber('driver')->name('destroy');
        Route::post('/{driver}/restore', [DriverController::class, 'restore'])->whereNumber('driver')->withTrashed()->name('restore');
    });

    Route::post('/unavailabilities', [UnavailabilityController::class, 'store'])->name('unavailabilities.store');
    Route::delete('/unavailabilities/{unavailability}', [UnavailabilityController::class, 'destroy'])->whereNumber('unavailability')->name('unavailabilities.destroy');

    Route::prefix('locations')->name('locations.')->group(function () {
        Route::get('/', [LocationController::class, 'index'])->name('index');
        Route::get('/create', [LocationController::class, 'create'])->name('create');
        Route::post('/', [LocationController::class, 'store'])->name('store');
        Route::get('/{location}/edit', [LocationController::class, 'edit'])->whereNumber('location')->name('edit');
        Route::put('/{location}', [LocationController::class, 'update'])->whereNumber('location')->name('update');
        Route::delete('/{location}', [LocationController::class, 'destroy'])->whereNumber('location')->name('destroy');
        Route::post('/{location}/restore', [LocationController::class, 'restore'])->whereNumber('location')->withTrashed()->name('restore');
    });
});
