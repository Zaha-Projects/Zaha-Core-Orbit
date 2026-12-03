@extends('layouts.app')

@section('title', __('movement.bookings.join_title'))

{{--
    Join trip (plan §16 screen 11, §10.2, §11.7): pickup and drop-off in route order, passengers (max per join, D20),
    optional contact and context, and the server-issued client_token. The live seat count reads the trip's matrix;
    BookingService decides under the trip lock. Every refusal is a clear message (full, closed, already joined,
    joining disabled).
--}}
@php
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $last = $stops->count();
    $pickups = $stops->filter(fn ($s) => $s->allows_pickup && $s->sequence < $last)->values();
    $dropoffs = $stops->filter(fn ($s) => $s->allows_drop_off && $s->sequence > 1)->values();
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-bookings>
    @include('pages.movement.partials.header', ['icon' => 'fa-user-plus', 'title' => __('movement.bookings.join_title').' · '.$trip->reference_no, 'subtitle' => __('movement.bookings.join_subtitle', ['departure' => $local($trip->planned_departure_at), 'type' => $trip->vehicle?->vehicleType?->display_name ?? '—'])])
    @include('pages.movement.partials.alerts')

    @if($refusal)
        <div class="alert alert-warning" role="status" data-join-refusal>{{ $refusal }}</div>
        <a class="btn btn-outline-secondary" href="{{ route('movement.published.show', $trip) }}">{{ __('movement.bookings.back_to_trip') }}</a>
    @else
        <div class="card event-card">
            <div class="card-body">
                <form method="POST" action="{{ route('movement.published.join.store', $trip) }}" class="row g-3" data-join-form>
                    @csrf
                    <input type="hidden" name="client_token" value="{{ $clientToken }}">
                    <script type="application/json" data-join-matrix>{!! json_encode($matrix, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="join-pickup">{{ __('movement.bookings.pickup') }}</label>
                        <select class="form-select" id="join-pickup" name="pickup_stop_id" required data-join-pickup>
                            @foreach($pickups as $stop)
                                <option value="{{ $stop->id }}" data-sequence="{{ $stop->sequence }}" {{ (string) old('pickup_stop_id') === (string) $stop->id ? 'selected' : '' }}>{{ $stop->sequence }}. {{ $stop->name }} · {{ $local($stop->planned_departure_at) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="join-dropoff">{{ __('movement.bookings.dropoff') }}</label>
                        <select class="form-select" id="join-dropoff" name="dropoff_stop_id" required data-join-dropoff>
                            @foreach($dropoffs as $stop)
                                <option value="{{ $stop->id }}" data-sequence="{{ $stop->sequence }}" {{ (string) old('dropoff_stop_id', $dropoffs->last()?->id) === (string) $stop->id ? 'selected' : '' }}>{{ $stop->sequence }}. {{ $stop->name }} · {{ $local($stop->planned_arrival_at) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-info py-2 mb-0 small" role="status" aria-live="polite" data-join-seats data-template="{{ __('movement.bookings.live_seats') }}" data-invalid="{{ __('movement.trips.errors.span_invalid') }}">{{ __('movement.bookings.live_seats_hint') }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="join-passengers">{{ __('movement.bookings.passengers') }}</label>
                        <input class="form-control" id="join-passengers" type="number" name="passenger_count" min="1" max="{{ $maxPassengers }}" value="{{ old('passenger_count', 1) }}" required data-join-passengers>
                        <div class="form-text">{{ __('movement.bookings.max_hint', ['max' => $maxPassengers]) }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="join-phone">{{ __('movement.bookings.contact_phone') }}</label>
                        <input class="form-control" id="join-phone" name="contact_phone" maxlength="30" dir="ltr" value="{{ old('contact_phone') }}">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="join-context">{{ __('movement.bookings.context_label') }}</label>
                        <input class="form-control" id="join-context" name="context_label" maxlength="255" value="{{ old('context_label') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="join-notes">{{ __('movement.bookings.notes') }}</label>
                        <textarea class="form-control" id="join-notes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea>
                    </div>
                    <div class="col-12 d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" data-join-submit><i class="fas fa-check"></i> {{ __('movement.bookings.join_submit') }}</button>
                        <a class="btn btn-link" href="{{ route('movement.published.show', $trip) }}">{{ __('movement.common.cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@include('pages.movement.bookings._assets')
