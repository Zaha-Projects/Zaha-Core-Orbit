{{--
    The viewer's own bookings (screen 12, own part). Params: $bookings, $withTrip (show the trip column).
    Cancel: own join bookings that are still active, before booking closes (§15.4); the service re-checks it.
--}}
@php
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
@endphp
<div class="d-flex flex-column gap-2">
    @foreach($bookings as $booking)
        @php
            $trip = $booking->trip;
            $canCancel = $booking->source === 'join' && in_array($booking->status, ['pending', 'confirmed'], true)
                && $trip && $trip->isNonTerminal() && $trip->booking_closes_at && now()->lt($trip->booking_closes_at);
        @endphp
        <div class="border rounded p-2" data-booking="{{ $booking->id }}">
            <div class="d-flex justify-content-between gap-2 flex-wrap">
                <div>
                    @if($withTrip && $trip)
                        <a href="{{ route('movement.published.show', $trip) }}"><strong>{{ $trip->reference_no }}</strong></a>
                        <span class="text-muted small">· {{ $local($trip->planned_departure_at) }}</span>
                    @endif
                    <div class="small">{{ $booking->pickupStop?->name }} → {{ $booking->dropoffStop?->name }} · <i class="fas fa-users"></i> {{ $booking->passenger_count }}</div>
                    <div class="small text-muted">
                        @if($booking->source === 'request' && $booking->requestLeg?->request)
                            {{ __('movement.bookings.via_request', ['reference' => $booking->requestLeg->request->reference_no]) }}
                        @else
                            {{ __('movement.bookings.sources.'.$booking->source) }}
                        @endif
                        @if($booking->decision_comment) · “{{ $booking->decision_comment }}”@endif
                        @if($booking->cancellation_reason) · “{{ $booking->cancellation_reason }}”@endif
                    </div>
                </div>
                <div>@include('pages.movement.bookings._status', ['booking' => $booking])</div>
            </div>
            @if($canCancel)
                <form method="POST" action="{{ route('movement.bookings.cancel', $booking) }}" class="row g-2 align-items-end mt-1" data-confirm="{{ __('movement.bookings.confirm_cancel') }}">
                    @csrf
                    <div class="col-12 col-md-8"><input class="form-control form-control-sm" name="reason" maxlength="2000" placeholder="{{ __('movement.bookings.cancel_reason_optional') }}" aria-label="{{ __('movement.bookings.cancel_reason_optional') }}"></div>
                    <div class="col-12 col-md-4"><button class="btn btn-sm btn-outline-danger w-100">{{ __('movement.bookings.cancel') }}</button></div>
                </form>
            @elseif($booking->source === 'join' && in_array($booking->status, ['pending', 'confirmed'], true))
                <div class="small text-muted mt-1">{{ __('movement.bookings.cancel_closed') }}</div>
            @endif
        </div>
    @endforeach
</div>
