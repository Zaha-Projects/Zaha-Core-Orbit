@extends('layouts.app')

@section('title', __('movement.overview.title'))

{{--
    Overview (plan §16 screen 1; Phase 7, Revision 12). Public part: aggregates only (D7) — never fleet numbers,
    plates, per-vehicle status or driver names. Manager panels are passed only to users with their permission
    (null otherwise) and may show per-trip and per-driver detail.
--}}
@php($local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—')

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    @include('pages.movement.partials.header', ['icon' => 'fa-gauge', 'title' => __('movement.overview.title'), 'subtitle' => __('movement.overview.subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4"><div class="card-body">@include('pages.movement.partials.window', ['window' => $window])</div></div>

    <div class="row g-3 mb-4" data-overview-tiles>
        <div class="col-6 col-md-3"><div class="card event-card h-100"><div class="card-body text-center">
            <div class="text-muted small">{{ __('movement.overview.vehicles_free') }}</div>
            <div class="h3 mb-0" data-tile="vehicles-free">{{ $types->sum('free') }} / {{ $types->sum('total') }}</div>
        </div></div></div>
        <div class="col-6 col-md-3"><div class="card event-card h-100"><div class="card-body text-center">
            <div class="text-muted small">{{ __('movement.overview.unavailable') }}</div>
            <div class="h3 mb-0" data-tile="vehicles-unavailable">{{ $types->sum('unavailable') }}</div>
        </div></div></div>
        <div class="col-6 col-md-3"><div class="card event-card h-100"><div class="card-body text-center">
            <div class="text-muted small">{{ __('movement.overview.drivers_free') }}</div>
            <div class="h3 mb-0" data-tile="drivers-free">{{ $drivers['free'] }} / {{ $drivers['active'] }}</div>
        </div></div></div>
        <div class="col-6 col-md-3"><div class="card event-card h-100"><div class="card-body text-center">
            <div class="text-muted small">{{ __('movement.overview.drivers_assigned') }}</div>
            <div class="h3 mb-0" data-tile="drivers-assigned">{{ $drivers['assigned'] }}</div>
        </div></div></div>
    </div>

    <div class="card event-card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between gap-2 flex-wrap mb-2">
                <h2 class="event-section-title mb-0"><i class="fas fa-bus"></i> {{ __('movement.overview.by_type') }}</h2>
                <div class="d-flex gap-3 small">
                    <a href="{{ route('movement.availability.vehicles', ['from' => $window[0], 'until' => $window[1]]) }}">{{ __('movement.availability.vehicles_title') }}</a>
                    <a href="{{ route('movement.availability.drivers', ['from' => $window[0], 'until' => $window[1]]) }}">{{ __('movement.availability.drivers_title') }}</a>
                    <a href="{{ route('movement.schedule') }}">{{ __('movement.schedule.title') }}</a>
                </div>
            </div>
            @if($types->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.overview.empty')])
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0" data-overview-types>
                        <thead><tr>
                            <th>{{ __('movement.overview.type') }}</th>
                            <th>{{ __('movement.overview.total') }}</th>
                            <th>{{ __('movement.overview.free') }}</th>
                            <th>{{ __('movement.overview.unavailable') }}</th>
                            <th>{{ __('movement.overview.capacity') }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach($types as $row)
                            <tr>
                                <td>{{ $row['type'] }} <span class="text-muted small">({{ __('movement.size_classes.'.$row['size_class']) }})</span></td>
                                <td>{{ $row['total'] }}</td>
                                <td>{{ $row['free'] }}</td>
                                <td>{{ $row['unavailable'] }}</td>
                                <td>@foreach($row['capacities'] as $seats => $count)<span class="badge bg-light text-dark me-1">{{ __('movement.overview.capacity_item', ['count' => $count, 'seats' => $seats]) }}</span>@endforeach</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="small text-muted mt-2">{{ __('movement.overview.drivers_line', ['total' => $drivers['total'], 'active' => $drivers['active'], 'free' => $drivers['free'], 'assigned' => $drivers['assigned']]) }}</div>
        </div>
    </div>

    <div class="row g-4">
        @if($todayTrips !== null)
            <div class="col-12 col-lg-6">
                <div class="card event-card h-100" data-panel="today-trips"><div class="card-body">
                    <h2 class="event-section-title"><i class="fas fa-route"></i> {{ __('movement.overview.today_trips') }}</h2>
                    @forelse($todayTrips as $trip)
                        <div class="border-top py-2 small d-flex justify-content-between gap-2 flex-wrap">
                            <div><a href="{{ route('movement.trips.show', $trip) }}"><strong>{{ $trip->reference_no }}</strong></a> · {{ $local($trip->planned_departure_at) }} · {{ $trip->stops->first()?->name }} → {{ $trip->stops->last()?->name }}</div>
                            <div>{{ $trip->vehicle?->fleet_number ?? '—' }} · {{ $trip->driver?->name ?? '—' }} @include('pages.movement.trips._status', ['trip' => $trip])</div>
                        </div>
                    @empty
                        @include('pages.movement.partials.empty', ['text' => __('movement.overview.no_trips_today')])
                    @endforelse
                </div></div>
            </div>
        @endif
        @if($conflicts !== null)
            <div class="col-12 col-lg-6">
                <div class="card event-card h-100" data-panel="conflicts"><div class="card-body">
                    <h2 class="event-section-title"><i class="fas fa-triangle-exclamation"></i> {{ __('movement.overview.conflicts', ['days' => 7]) }}</h2>
                    @forelse($conflicts as $row)
                        <div class="border-top py-2 small">
                            <a href="{{ route('movement.trips.show', $row['trip']) }}"><strong>{{ $row['trip']->reference_no }}</strong></a> · {{ $local($row['trip']->planned_departure_at) }}
                            <ul class="mb-0">@foreach($row['conflicts'] as $conflict)<li>{{ $conflict['message'] }}</li>@endforeach</ul>
                        </div>
                    @empty
                        @include('pages.movement.partials.empty', ['text' => __('movement.overview.no_conflicts')])
                    @endforelse
                </div></div>
            </div>
        @endif
        @if($pendingRequests !== null)
            <div class="col-12 col-lg-6">
                <div class="card event-card h-100" data-panel="pending-requests"><div class="card-body">
                    <div class="d-flex justify-content-between gap-2">
                        <h2 class="event-section-title">{{ __('movement.overview.pending_requests', ['count' => $pendingRequests['count']]) }}</h2>
                        <a class="small" href="{{ route('movement.requests.review.index') }}">{{ __('movement.nav.review_queue') }}</a>
                    </div>
                    @forelse($pendingRequests['items'] as $item)
                        <div class="border-top py-2 small">
                            <a href="{{ route('movement.requests.show', $item) }}"><strong>{{ $item->reference_no }}</strong></a> · {{ $item->requester?->name }} · {{ $local($item->legs->min('required_arrival_at')) }}
                        </div>
                    @empty
                        @include('pages.movement.partials.empty', ['text' => __('movement.overview.no_pending')])
                    @endforelse
                </div></div>
            </div>
        @endif
        @if($licences !== null)
            <div class="col-12 col-lg-6">
                <div class="card event-card h-100" data-panel="licences"><div class="card-body">
                    <h2 class="event-section-title"><i class="fas fa-id-card"></i> {{ __('movement.overview.licences') }}</h2>
                    @forelse($licences as $driver)
                        <div class="border-top py-2 small d-flex justify-content-between">
                            <span>{{ $driver->name }}</span>
                            <span>{{ $driver->licence_expires_on?->format('Y-m-d') }} · {{ __('movement.licence_states.'.$driver->licenceState()) }}</span>
                        </div>
                    @empty
                        @include('pages.movement.partials.empty', ['text' => __('movement.overview.no_licences')])
                    @endforelse
                </div></div>
            </div>
        @endif
    </div>
</div>
@endsection

@include('pages.movement.partials.assets')
