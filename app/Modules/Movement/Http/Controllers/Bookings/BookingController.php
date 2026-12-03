<?php

namespace App\Modules\Movement\Http\Controllers\Bookings;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Bookings\CancelOwnBookingRequest;
use App\Modules\Movement\Http\Requests\Bookings\JoinTripRequest;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Joining and the booker's own bookings (plan §16 screens 11–12, §10.2, §11.7; Phase 6B). Any active user
 * (BookingPolicy). Thin: policy → Form Request → one BookingService call. Join and cancel are throttled by
 * movement-bookings (D20 booking part).
 */
class BookingController extends Controller
{
    private const TOKEN_SESSION_KEY = 'movement.booking_tokens';

    public function __construct(private BookingService $bookings)
    {
    }

    /** Screen 11: the join form, or the reason joining is not possible. */
    public function create(Request $request, Trip $trip)
    {
        abort_unless($request->user()->can('viewPublic', $trip), 404);
        $this->authorize('create', [Booking::class, $trip]);

        return $this->joinForm($request, $trip);
    }

    public function store(JoinTripRequest $form, Trip $trip)
    {
        abort_unless($form->user()->can('viewPublic', $trip), 404);
        $token = $form->validated()['client_token'];
        $issued = in_array($token, $form->session()->get(self::TOKEN_SESSION_KEY, []), true);
        $existing = Booking::query()->where('client_token', $token)->where('booked_by_user_id', $form->user()->id)->exists();
        if (! $issued && ! $existing) {
            throw ValidationException::withMessages(['client_token' => __('movement.bookings.errors.form_expired')]);
        }

        try {
            $booking = $this->bookings->join($trip, $form->user(), $form->payload(), $token);
        } catch (IllegalMovementTransition $e) {
            return redirect()->route('movement.published.join', $trip)->withErrors(['booking' => $e->getMessage()])->withInput();
        }

        if (! $booking->wasRecentlyCreated) {
            // §11.7: a repeat with the same token returns the existing booking.
            return redirect()->route('movement.bookings.index')->with('info', __('movement.bookings.flash.already_booked'));
        }

        return redirect()->route('movement.bookings.index')->with('success', __($booking->status === Booking::STATUS_PENDING ? 'movement.bookings.flash.pending' : 'movement.bookings.flash.confirmed'));
    }

    /** Screen 12, own part: every booking the user made or that was booked for them through a request. */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Booking::class);
        $status = $request->validate(['status' => ['nullable', Rule::in([Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED, Booking::STATUS_REJECTED, Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW])]])['status'] ?? null;

        $bookings = Booking::query()
            ->where('booked_by_user_id', $request->user()->id)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with(['trip', 'pickupStop', 'dropoffStop', 'requestLeg.request'])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('pages.movement.bookings.index', ['bookings' => $bookings, 'status' => $status]);
    }

    /** The booker cancels their own join booking before booking closes (§15.4). */
    public function cancel(CancelOwnBookingRequest $form, Booking $booking)
    {
        try {
            $this->bookings->cancel($booking, $form->user(), false, $form->validated()['reason'] ?? null);
        } catch (IllegalMovementTransition $e) {
            return redirect()->route('movement.bookings.index')->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('movement.bookings.index')->with('success', __('movement.bookings.flash.cancelled'));
    }

    private function joinForm(Request $request, Trip $trip)
    {
        $trip->load(['stops', 'vehicle.vehicleType']);

        return view('pages.movement.bookings.join', [
            'trip' => $trip,
            'stops' => $trip->stops,
            'matrix' => $this->bookings->matrix($trip),
            'refusal' => $this->bookings->joinRefusal($trip, $request->user()),
            'clientToken' => $this->issueToken($request),
            'maxPassengers' => (int) config('movement.booking.max_passengers_per_join'),
        ]);
    }

    /** Server-generated idempotency token (§11.7), remembered in the session for this form. */
    private function issueToken(Request $request): string
    {
        $token = (string) Str::uuid();
        $request->session()->put(self::TOKEN_SESSION_KEY, array_slice(array_merge($request->session()->get(self::TOKEN_SESSION_KEY, []), [$token]), -20));

        return $token;
    }
}
