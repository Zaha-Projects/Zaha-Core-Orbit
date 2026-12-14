{{-- Request-leg allocation (§9.1 step 6, §11.6) with deallocate and re-allocate (Revision 6 item 4). --}}
<div class="card event-card mb-4" id="trip-allocation">
    <div class="card-body">
        <h2 class="event-section-title"><i class="fas fa-ticket"></i> {{ __('movement.trips.allocation') }}</h2>
        @if($bookings->isEmpty())
            @include('pages.movement.partials.empty', ['text' => __('movement.trips.no_bookings')])
        @else
            @foreach($bookings as $booking)
                @php($leg = $booking->requestLeg)
                <div class="border rounded p-2 mb-2" data-booking-id="{{ $booking->id }}">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <div>
                            @if($leg?->request)<a href="{{ route('movement.requests.show', $leg->request) }}"><strong>{{ $leg->request->reference_no }}</strong></a> · {{ __('movement.requests.'.$leg->leg_type) }}@endif
                            <div class="small">{{ $booking->pickupStop?->name }} → {{ $booking->dropoffStop?->name }} · {{ __('movement.trips.passengers_count', ['count' => $booking->passenger_count]) }}</div>
                            @if($leg?->required_arrival_at)<div class="small text-muted">{{ __('movement.trips.deadline') }}: {{ $local($leg->required_arrival_at) }}</div>@endif
                        </div>
                        @if($editable && $booking->source === 'request' && $booking->status === 'confirmed')
                            <div class="d-flex gap-2 align-items-start">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#release-{{ $booking->id }}">{{ __('movement.trips.release') }}</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#move-{{ $booking->id }}">{{ __('movement.trips.move') }}</button>
                            </div>
                        @endif
                    </div>
                    @if($editable && $booking->source === 'request' && $booking->status === 'confirmed')
                        <form method="POST" action="{{ route('movement.trips.allocations.release', [$trip, $booking]) }}" class="collapse row g-2 mt-2" id="release-{{ $booking->id }}">
                            @csrf
                            <div class="col-6 col-md-3"><label class="form-label">{{ __('movement.trips.release_passengers') }}</label><input class="form-control" name="passengers" type="number" min="1" max="{{ $booking->passenger_count }}"><div class="form-text">{{ __('movement.trips.release_hint') }}</div></div>
                            <div class="col-12 col-md-6"><label class="form-label">{{ __('movement.trips.reason') }}</label><input class="form-control" name="reason" maxlength="500"></div>
                            <div class="col-12 col-md-3 align-self-end"><button class="btn btn-sm btn-outline-danger w-100">{{ __('movement.trips.release') }}</button></div>
                        </form>
                        <form method="POST" action="{{ route('movement.trips.allocations.move', [$trip, $booking]) }}" class="collapse row g-2 mt-2" id="move-{{ $booking->id }}" data-move-form>
                            @csrf
                            <div class="col-12 col-md-3">
                                <label class="form-label">{{ __('movement.trips.move_to') }}</label>
                                <select class="form-select" name="to_trip_id" required data-move-trip>
                                    <option value=""></option>
                                    @foreach($otherTrips->whereNotNull('seat_capacity') as $other)<option value="{{ $other->id }}">{{ $other->reference_no }} · {{ $local($other->planned_departure_at) }}</option>@endforeach
                                </select>
                            </div>
                            @foreach(['pickup_stop_id' => 'pickup_stop', 'dropoff_stop_id' => 'dropoff_stop'] as $field => $label)
                                <div class="col-6 col-md-3">
                                    <label class="form-label">{{ __('movement.trips.'.$label) }}</label>
                                    <select class="form-select" name="{{ $field }}" required data-move-stop>
                                        <option value=""></option>
                                        @foreach($otherTrips->whereNotNull('seat_capacity') as $other)
                                            @foreach($other->stops as $stop)<option value="{{ $stop->id }}" data-trip="{{ $other->id }}">{{ $stop->sequence }}. {{ $stop->name }}</option>@endforeach
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                            <div class="col-6 col-md-2"><label class="form-label">{{ __('movement.trips.passengers') }}</label><input class="form-control" name="passenger_count" type="number" min="1" max="{{ $booking->passenger_count }}" value="{{ $booking->passenger_count }}" required></div>
                            <div class="col-6 col-md-1 align-self-end"><button class="btn btn-sm btn-primary w-100">{{ __('movement.trips.move') }}</button></div>
                        </form>
                    @endif
                </div>
            @endforeach
        @endif

        @if($editable && $stops->count() > 1)
            <h3 class="h6 mt-3">{{ __('movement.trips.allocate_title') }}</h3>
            @if($legs->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.trips.no_legs')])
            @else
                <form method="POST" action="{{ route('movement.trips.allocations.store', $trip) }}" class="row g-2">
                    @csrf
                    <div class="col-12">
                        <label class="form-label" for="allocate-leg">{{ __('movement.trips.select_leg') }}</label>
                        <select class="form-select" id="allocate-leg" name="request_leg_id" required>
                            @foreach($legs as $leg)
                                <option value="{{ $leg->id }}" {{ (string) old('request_leg_id') === (string) $leg->id ? 'selected' : '' }}>{{ $leg->request->reference_no }} · {{ __('movement.requests.'.$leg->leg_type) }} · {{ $leg->originLabel() }} → {{ $leg->destinationLabel() }} · {{ $local($leg->required_arrival_at) }} · {{ __('movement.trips.remaining', ['count' => $leg->remaining_passengers]) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label" for="allocate-pickup">{{ __('movement.trips.pickup_stop') }}</label>
                        <select class="form-select" id="allocate-pickup" name="pickup_stop_id" required>
                            @foreach($stops->where('allows_pickup', true) as $stop)<option value="{{ $stop->id }}">{{ $stop->sequence }}. {{ $stop->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label" for="allocate-dropoff">{{ __('movement.trips.dropoff_stop') }}</label>
                        <select class="form-select" id="allocate-dropoff" name="dropoff_stop_id" required>
                            @foreach($stops->where('allows_drop_off', true)->sortByDesc('sequence') as $stop)<option value="{{ $stop->id }}">{{ $stop->sequence }}. {{ $stop->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2"><label class="form-label" for="allocate-pax">{{ __('movement.trips.passengers') }}</label><input class="form-control" id="allocate-pax" name="passenger_count" type="number" min="1" max="1000" value="{{ old('passenger_count') }}" required></div>
                    <div class="col-6 col-md-2 align-self-end"><button class="btn btn-primary w-100">{{ __('movement.trips.allocate') }}</button></div>
                </form>
            @endif
        @endif
    </div>
</div>
