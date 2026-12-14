@extends('layouts.app')

@section('title', __('movement.trips.title'))

@php
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $route = fn ($trip) => $trip->stops->isEmpty() ? '—' : $trip->stops->first()->name.' → '.$trip->stops->last()->name;
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    @include('pages.movement.partials.header', ['icon' => 'fa-map-location-dot', 'title' => __('movement.trips.title'), 'subtitle' => __('movement.trips.subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body d-flex justify-content-between align-items-end gap-3 flex-wrap">
            <form method="GET" class="row g-2 align-items-end flex-grow-1">
                <div class="col-8 col-md-4">
                    <label class="form-label" for="trip-status">{{ __('movement.trips.status') }}</label>
                    <select class="form-select" id="trip-status" name="status">
                        <option value="">{{ __('movement.common.all') }}</option>
                        @foreach(\App\Modules\Movement\Http\Controllers\Trips\TripPlanningController::LISTED_STATUSES as $option)
                            <option value="{{ $option }}" {{ $status === $option ? 'selected' : '' }}>{{ __('movement.trip_statuses.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2"><button class="btn btn-outline-primary w-100">{{ __('movement.common.apply') }}</button></div>
            </form>
            @can('create', \App\Modules\Movement\Models\Trip::class)
                <form method="POST" action="{{ route('movement.trips.store') }}">@csrf<button class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('movement.trips.new') }}</button></form>
            @endcan
        </div>
    </div>

    <div class="card event-card"><div class="card-body">
        @if($trips->isEmpty())
            @include('pages.movement.partials.empty', ['text' => __('movement.trips.empty')])
        @else
            <div class="table-responsive d-none d-md-block">
                <table class="table align-middle mb-0">
                    <thead><tr>
                        <th>{{ __('movement.trips.reference') }}</th>
                        <th>{{ __('movement.trips.route') }}</th>
                        <th>{{ __('movement.trips.departure') }}</th>
                        <th>{{ __('movement.trips.vehicle') }}</th>
                        <th>{{ __('movement.trips.driver') }}</th>
                        <th>{{ __('movement.trips.seats') }}</th>
                        <th>{{ __('movement.trips.status') }}</th>
                        <th>{{ __('movement.common.actions') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach($trips as $trip)
                        <tr>
                            <td><strong>{{ $trip->reference_no }}</strong></td>
                            <td>{{ $route($trip) }}</td>
                            <td>{{ $local($trip->planned_departure_at) }}</td>
                            <td>{{ $trip->vehicle?->fleet_number ?? '—' }}</td>
                            <td>{{ $trip->driver?->name ?? '—' }}</td>
                            <td>{{ $trip->seat_capacity ?? '—' }}</td>
                            <td>@include('pages.movement.trips._status', ['trip' => $trip])</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('movement.trips.show', $trip) }}">{{ __('movement.trips.open_planner') }}</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-md-none">
                @foreach($trips as $trip)
                    <div class="border rounded p-3 mb-2">
                        <div class="d-flex justify-content-between gap-2"><strong>{{ $trip->reference_no }}</strong>@include('pages.movement.trips._status', ['trip' => $trip])</div>
                        <div class="small">{{ $route($trip) }}</div>
                        <div class="small text-muted">{{ $local($trip->planned_departure_at) }} · {{ $trip->vehicle?->fleet_number ?? '—' }} · {{ $trip->driver?->name ?? '—' }}</div>
                        <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('movement.trips.show', $trip) }}">{{ __('movement.trips.open_planner') }}</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div></div>
    <div class="mt-3">{{ $trips->links('pagination::bootstrap-5') }}</div>
</div>
@endsection

@include('pages.movement.trips._assets')
