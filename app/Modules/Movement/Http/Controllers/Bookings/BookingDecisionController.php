<?php

namespace App\Modules\Movement\Http\Controllers\Bookings;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Bookings\ConfirmBookingRequest;
use App\Modules\Movement\Http\Requests\Bookings\ManagerCancelBookingRequest;
use App\Modules\Movement\Http\Requests\Bookings\RejectBookingRequest;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Manager booking management (plan §16 screen 12, §15.4; Phase 6B): every booking, confirm/reject pending bookings
 * (manager_approval mode, D5), cancel any join booking with a reason. Needs movement.bookings.manage. Not throttled
 * (§11.7). Manager-created bookings are BookingService::createForOthers() (Phase 9A); their screen is 9B.
 */
class BookingDecisionController extends Controller
{
    public function __construct(private BookingService $bookings)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('manage', Booking::class);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED, Booking::STATUS_REJECTED, Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW])],
            'source' => ['nullable', Rule::in([Booking::SOURCE_JOIN, Booking::SOURCE_REQUEST, Booking::SOURCE_MANAGER])],
            'trip' => ['nullable', 'string', 'max:30'],
        ]);

        $bookings = Booking::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when($filters['trip'] ?? null, fn ($q, $reference) => $q->whereHas('trip', fn ($t) => $t->where('reference_no', trim($reference))))
            ->with(['trip', 'pickupStop', 'dropoffStop', 'bookedBy', 'requestLeg.request'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Booking::STATUS_PENDING])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('pages.movement.bookings.manage', ['bookings' => $bookings, 'filters' => $filters, 'approvalMode' => config('movement.booking.mode') === 'manager_approval']);
    }

    public function confirm(ConfirmBookingRequest $form, Booking $booking)
    {
        return $this->run(fn () => $this->bookings->confirm($booking, $form->user()), 'movement.bookings.flash.decided_confirmed');
    }

    public function reject(RejectBookingRequest $form, Booking $booking)
    {
        return $this->run(fn () => $this->bookings->reject($booking, $form->user(), $form->validated()['comment']), 'movement.bookings.flash.decided_rejected');
    }

    public function cancel(ManagerCancelBookingRequest $form, Booking $booking)
    {
        return $this->run(fn () => $this->bookings->cancel($booking, $form->user(), true, $form->validated()['reason']), 'movement.bookings.flash.cancelled');
    }

    private function run(callable $operation, string $successKey)
    {
        try {
            $operation();
        } catch (IllegalMovementTransition $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return back()->with('success', __($successKey));
    }
}
