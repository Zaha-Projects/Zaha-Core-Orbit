{{-- Seats offered (Revision 6 item 11), vehicle and driver assignment (§9.1 step 5, §13.5) and pairing (§13.7). --}}
<div class="card event-card mb-4" id="trip-resources">
    <div class="card-body">
        <h2 class="event-section-title"><i class="fas fa-bus"></i> {{ __('movement.trips.assignment') }}</h2>
        @if($editable)
            <p class="small text-muted">{{ $trip->hasWindow() ? __('movement.trips.assignment_hint_timed') : __('movement.trips.assignment_hint_untimed') }}</p>
            <form method="POST" action="{{ route('movement.trips.assign', $trip) }}" class="row g-2 mb-4" data-assign-form>
                @csrf @method('PUT')
                <div class="col-12 col-md-5">
                    <label class="form-label" for="assign-vehicle">{{ __('movement.trips.vehicle') }}</label>
                    <select class="form-select" id="assign-vehicle" name="vehicle_id">
                        <option value="">{{ __('movement.trips.no_vehicle') }}</option>
                        @foreach($vehicles as $vehicle)
                            <option value="{{ $vehicle->id }}" {{ (int) $trip->vehicle_id === $vehicle->id ? 'selected' : '' }}>{{ $vehicle->fleet_number }} · {{ $vehicle->vehicleType?->display_name ?? '—' }} · {{ __('movement.trips.capacity_short', ['seats' => $vehicle->passenger_capacity ?? '—']) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="assign-driver">{{ __('movement.trips.driver') }}</label>
                    <select class="form-select" id="assign-driver" name="driver_id">
                        <option value="">{{ __('movement.trips.no_driver') }}</option>
                        @foreach($drivers as $driver)
                            <option value="{{ $driver->id }}" {{ (int) $trip->driver_id === $driver->id ? 'selected' : '' }}>{{ $driver->name }} · {{ __('movement.licence_states.'.$driver->licenceState()) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="assign-seats">{{ __('movement.trips.seat_capacity_optional') }}</label>
                    <input class="form-control" id="assign-seats" name="seat_capacity" type="number" min="1" max="1000" value="{{ old('seat_capacity') }}">
                </div>
                <div class="col-12"><button class="btn btn-primary">{{ __('movement.trips.assign') }}</button></div>
            </form>

            <h3 class="h6">{{ __('movement.trips.seats_title') }}</h3>
            <form method="POST" action="{{ route('movement.trips.seats', $trip) }}" class="row g-2 align-items-end mb-4">
                @csrf @method('PUT')
                <div class="col-6 col-md-3"><label class="form-label" for="trip-seats">{{ __('movement.trips.seat_capacity') }}</label><input class="form-control" id="trip-seats" name="seat_capacity" type="number" min="1" max="1000" value="{{ $trip->seat_capacity }}" required></div>
                <div class="col-6 col-md-3"><button class="btn btn-outline-primary w-100">{{ __('movement.trips.set_seats') }}</button></div>
                <div class="col-12 form-text">{{ __('movement.trips.seats_hint') }}</div>
            </form>
        @endif

        <h3 class="h6">{{ __('movement.trips.pairing') }}</h3>
        @if($trip->pairedTrip)
            <p class="mb-2">
                {{ __('movement.trips.paired_with') }} <a href="{{ route('movement.trips.show', $trip->pairedTrip) }}">{{ $trip->pairedTrip->reference_no }}</a>
                · {{ __('movement.trips.vehicle_waits') }}: {{ $trip->vehicle_waits_between ? __('movement.trips.yes') : __('movement.trips.no') }}
                · {{ __('movement.trips.driver_waits') }}: {{ $trip->driver_waits_between ? __('movement.trips.yes') : __('movement.trips.no') }}
            </p>
            @if($editable)
                <form method="POST" action="{{ route('movement.trips.unpair', $trip) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">{{ __('movement.trips.unpair') }}</button></form>
            @endif
        @elseif($editable)
            <form method="POST" action="{{ route('movement.trips.pair', $trip) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label class="form-label" for="pair-trip">{{ __('movement.trips.pair_trip') }}</label>
                    <select class="form-select" id="pair-trip" name="paired_trip_id" required>
                        <option value=""></option>
                        @foreach($otherTrips->whereNull('paired_trip_id') as $other)<option value="{{ $other->id }}">{{ $other->reference_no }} · {{ __('movement.trip_statuses.'.$other->status) }} · {{ $local($other->planned_departure_at) }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <input type="hidden" name="vehicle_waits_between" value="0">
                    <label class="form-check"><input class="form-check-input" type="checkbox" name="vehicle_waits_between" value="1" checked> {{ __('movement.trips.vehicle_waits') }}</label>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="pair-driver-waits">{{ __('movement.trips.driver_waits') }}</label>
                    <select class="form-select" id="pair-driver-waits" name="driver_waits_between">
                        <option value="">{{ __('movement.trips.driver_waits_same') }}</option>
                        <option value="1">{{ __('movement.trips.yes') }}</option>
                        <option value="0">{{ __('movement.trips.no') }}</option>
                    </select>
                </div>
                <div class="col-12 col-md-2"><button class="btn btn-outline-primary w-100">{{ __('movement.trips.pair') }}</button></div>
            </form>
        @else
            <p class="text-muted small mb-0">{{ __('movement.trips.not_paired') }}</p>
        @endif
    </div>
</div>
