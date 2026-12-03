@extends('layouts.app')

@section('title', $trip->reference_no)

{{--
    Trip details (plan §16 screen 10, §11.3): stops and times, vehicle type and seats, section loads and the seat matrix.
    Public data only (D7): never the driver, other bookers, the fleet number or the plate. The viewer's own bookings are
    shown with their cancel action. Non-published trips are visible only to their bookers and planners (Revision 11).
--}}
@php
    $user = auth()->user();
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $published = $trip->status === 'published';
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-bookings>
    @include('pages.movement.partials.header', ['icon' => 'fa-bus-simple', 'title' => __('movement.trips.reference').' '.$trip->reference_no, 'subtitle' => __('movement.published.show_subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between gap-2 flex-wrap mb-3">
                <div>@include('pages.movement.trips._status', ['trip' => $trip])</div>
                <div class="d-flex gap-3 small">
                    <a href="{{ route('movement.published.index') }}"><i class="fas fa-calendar-days"></i> {{ __('movement.published.title') }}</a>
                    @can('view', $trip)<a href="{{ route('movement.trips.show', $trip) }}"><i class="fas fa-map-location-dot"></i> {{ __('movement.trips.open_planner') }}</a>@endcan
                </div>
            </div>
            @unless($published)
                <div class="alert alert-secondary small" role="status">{{ __('movement.published.not_public', ['status' => __('movement.trip_statuses.'.$trip->status)]) }}</div>
            @endunless
            <dl class="row mb-0 small">
                <dt class="col-6 col-md-3">{{ __('movement.trips.departure') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->planned_departure_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.arrival') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->planned_arrival_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.published.vehicle_type') }}</dt><dd class="col-6 col-md-3">{{ $trip->vehicle?->vehicleType?->display_name ?? '—' }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.seats') }}</dt><dd class="col-6 col-md-3">{{ $trip->seat_capacity ?? '—' }}</dd>
                @if($published)
                    <dt class="col-6 col-md-3">{{ __('movement.published.free_seats') }}</dt><dd class="col-6 col-md-3" data-free-seats>{{ $freeSeats }}</dd>
                    <dt class="col-6 col-md-3">{{ __('movement.published.booking_closes') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->booking_closes_at) }}</dd>
                @endif
            </dl>
        </div>
    </div>

    @if($published)
        <div class="card event-card mb-4">
            <div class="card-body d-flex justify-content-between align-items-center gap-3 flex-wrap">
                @if($joinRefusal)
                    <div class="alert alert-warning mb-0 flex-grow-1" role="status" data-join-refusal>{{ $joinRefusal }}</div>
                @else
                    <div class="text-muted small">{{ __('movement.published.join_hint', ['max' => (int) config('movement.booking.max_passengers_per_join')]) }}</div>
                    <a class="btn btn-primary" href="{{ route('movement.published.join', $trip) }}" data-join-link><i class="fas fa-user-plus"></i> {{ __('movement.published.join') }}</a>
                @endif
            </div>
        </div>
    @endif

    @if($myBookings->isNotEmpty())
        <div class="card event-card mb-4">
            <div class="card-body">
                <h2 class="event-section-title"><i class="fas fa-ticket"></i> {{ __('movement.published.my_bookings') }}</h2>
                @include('pages.movement.bookings._own_list', ['bookings' => $myBookings, 'withTrip' => false])
            </div>
        </div>
    @endif

    <div class="card event-card mb-4">
        <div class="card-body">
            <h2 class="event-section-title"><i class="fas fa-location-dot"></i> {{ __('movement.trips.stops') }}</h2>
            <ol class="list-unstyled mb-0">
                @foreach($stops as $stop)
                    <li class="border-top py-2 d-flex justify-content-between gap-2 flex-wrap" data-stop="{{ $stop->sequence }}">
                        <div><strong>{{ $stop->sequence }}. {{ $stop->name }}</strong>@if($stop->address)<div class="small text-muted">{{ $stop->address }}</div>@endif</div>
                        <div class="small text-muted">
                            @if($stop->planned_arrival_at){{ __('movement.published.arrives') }} {{ $local($stop->planned_arrival_at) }}@endif
                            @if($stop->planned_departure_at) · {{ __('movement.published.departs') }} {{ $local($stop->planned_departure_at) }}@endif
                            · @if($stop->allows_pickup)<span class="badge bg-light text-dark">{{ __('movement.trips.pickup') }}</span>@endif
                            @if($stop->allows_drop_off)<span class="badge bg-light text-dark">{{ __('movement.trips.drop_off') }}</span>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    @if($trip->seat_capacity !== null && $loads !== [])
        <div class="card event-card mb-4">
            <div class="card-body">
                <h2 class="event-section-title"><i class="fas fa-users"></i> {{ __('movement.trips.loads') }}</h2>
                @php($byStop = $stops->keyBy('sequence'))
                @foreach($loads as $k => $load)
                    @php($percent = $trip->seat_capacity > 0 ? min(100, (int) round(100 * $load / $trip->seat_capacity)) : 100)
                    <div class="mb-2" data-section="{{ $k }}">
                        <div class="d-flex justify-content-between small"><span>{{ $byStop[$k]->name ?? $k }} → {{ $byStop[$k + 1]->name ?? $k + 1 }}</span><span>{{ __('movement.published.section_free', ['free' => max(0, $trip->seat_capacity - $load), 'seats' => $trip->seat_capacity]) }}</span></div>
                        <div class="progress" role="progressbar" aria-valuenow="{{ $load }}" aria-valuemin="0" aria-valuemax="{{ $trip->seat_capacity }}" aria-label="{{ __('movement.trips.load') }}">
                            <div class="progress-bar {{ $percent >= 100 ? 'bg-danger' : ($percent >= 80 ? 'bg-warning' : '') }}" style="width: {{ $percent }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card event-card mb-4">
            <div class="card-body">
                <h2 class="event-section-title"><i class="fas fa-table-cells"></i> {{ __('movement.published.matrix_title') }}</h2>
                <p class="small text-muted">{{ __('movement.published.matrix_hint') }}</p>
                @include('pages.movement.published._matrix')
            </div>
        </div>
    @endif
</div>
@endsection

@include('pages.movement.bookings._assets')
