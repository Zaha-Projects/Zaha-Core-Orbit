@extends('layouts.app')

@section('title', __('movement.driver.title'))

{{-- Driver workspace (plan §16 screen 14; Phase 9B): own upcoming and running trips, only while driver self-service is on (D13). --}}
@php($local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—')

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-driver-workspace>
    @include('pages.movement.partials.header', ['icon' => 'fa-id-badge', 'title' => __('movement.driver.title'), 'subtitle' => __('movement.driver.subtitle', ['name' => $driver->name])])
    @include('pages.movement.partials.alerts')

    <div class="d-flex flex-column gap-3">
        @forelse($trips as $trip)
            <a class="card event-card text-reset text-decoration-none" href="{{ route('movement.driver.trips.show', $trip) }}" data-driver-trip="{{ $trip->id }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <strong>{{ $trip->reference_no }}</strong>
                        <span>@include('pages.movement.trips._status', ['trip' => $trip])</span>
                    </div>
                    <div class="small mt-1">{{ $local($trip->planned_departure_at) }} → {{ $local($trip->planned_arrival_at) }}</div>
                    <div class="small text-muted">{{ $trip->stops->pluck('name')->implode(' → ') }}</div>
                    <div class="small mt-1">
                        @if($trip->driver_acknowledged_at)
                            <i class="fas fa-circle-check text-success"></i> {{ __('movement.execution.acknowledged_at', ['date' => $local($trip->driver_acknowledged_at)]) }}
                        @else
                            <i class="fas fa-circle-exclamation text-warning"></i> {{ __('movement.execution.not_acknowledged') }}
                        @endif
                    </div>
                </div>
            </a>
        @empty
            @include('pages.movement.partials.empty', ['text' => __('movement.driver.no_trips')])
        @endforelse
    </div>
</div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/event-ui-shared.css') }}">
@endpush
