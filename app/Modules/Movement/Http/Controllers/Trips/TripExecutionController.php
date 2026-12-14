<?php

namespace App\Modules\Movement\Http\Controllers\Trips;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Trips\CancelManagerBookingRequest;
use App\Modules\Movement\Http\Requests\Trips\CorrectExecutionRequest;
use App\Modules\Movement\Http\Requests\Trips\ExecutionBookingRequest;
use App\Modules\Movement\Http\Requests\Trips\RecordExecutionRequest;
use App\Modules\Movement\Http\Requests\Trips\RevokeNoShowRequest;
use App\Modules\Movement\Http\Requests\Trips\StoreManagerBookingRequest;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripExecutionService;

/**
 * The manager's execution panel on the planner (plan §16 screen 8, Phase 9B; Revisions 16–17): record departures and
 * arrivals (optionally an earlier local time), correct a recorded time with a reason, mark and revoke no-shows, add an
 * on-behalf or walk-in booking, and cancel a manager-created booking with a reason. Times and no-shows need
 * movement.trips.execute (TripPolicy::manageExecution); bookings need movement.bookings.manage (BookingPolicy).
 * Starting and completing are confirmed in the browser (data-confirm, Revision 17 item 5). Every rule is re-checked by
 * TripExecutionService / BookingService under the trip lock.
 */
class TripExecutionController extends Controller
{
    public function __construct(private TripExecutionService $execution, private BookingService $bookings)
    {
    }

    public function record(RecordExecutionRequest $request, Trip $trip)
    {
        $stop = $this->stopOf($trip, $request->stopId());

        return $this->run($trip, fn () => $request->event() === TripExecutionService::DEPARTURE
            ? $this->execution->recordDeparture($trip, $stop, $request->user(), $request->at())
            : $this->execution->recordArrival($trip, $stop, $request->user(), $request->at()), 'movement.execution.flash.recorded');
    }

    public function correct(CorrectExecutionRequest $request, Trip $trip)
    {
        $stop = $this->stopOf($trip, $request->stopId());

        return $this->run($trip, fn () => $this->execution->correctTime($trip, $stop, $request->event(), $request->at(), $request->user(), $request->validated()['reason']), 'movement.execution.flash.corrected');
    }

    public function noShow(ExecutionBookingRequest $request, Trip $trip, Booking $booking)
    {
        $this->ensureBookingOf($trip, $booking);

        return $this->run($trip, fn () => $this->execution->recordNoShow($booking, $request->user()), 'movement.execution.flash.no_show');
    }

    public function revokeNoShow(RevokeNoShowRequest $request, Trip $trip, Booking $booking)
    {
        $this->ensureBookingOf($trip, $booking);

        return $this->run($trip, fn () => $this->execution->revokeNoShow($booking, $request->user(), $request->validated()['reason']), 'movement.execution.flash.no_show_revoked');
    }

    public function storeBooking(StoreManagerBookingRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->bookings->createForOthers($trip, $request->user(), $request->bookingData(), $request->validated()['client_token'] ?? null), 'movement.execution.flash.booking_added');
    }

    public function cancelBooking(CancelManagerBookingRequest $request, Trip $trip, Booking $booking)
    {
        $this->ensureBookingOf($trip, $booking);
        abort_unless($booking->source === Booking::SOURCE_MANAGER, 404);

        return $this->run($trip, fn () => $this->bookings->cancel($booking, $request->user(), true, $request->validated()['reason']), 'movement.execution.flash.booking_cancelled');
    }

    private function run(Trip $trip, callable $operation, string $flash)
    {
        try {
            $operation();
        } catch (IllegalMovementTransition $e) {
            return redirect()->to(route('movement.trips.show', $trip).'#trip-execution')->withErrors(['execution' => $e->getMessage()])->withInput();
        }

        return redirect()->to(route('movement.trips.show', $trip).'#trip-execution')->with('success', __($flash));
    }

    private function stopOf(Trip $trip, int $stopId): TripStop
    {
        return TripStop::query()->where('movement_trip_id', $trip->id)->findOrFail($stopId);
    }

    private function ensureBookingOf(Trip $trip, Booking $booking): void
    {
        abort_unless((int) $booking->movement_trip_id === (int) $trip->id, 404);
    }
}
