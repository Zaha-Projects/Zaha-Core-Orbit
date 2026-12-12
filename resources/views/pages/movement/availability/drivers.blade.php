@extends('layouts.app')

@section('title', __('movement.availability.drivers_title'))

{{--
    Driver availability (plan §16 screen 5; Phase 7). Public: counts only (D7). With movement.drivers.view_details or
    drivers.manage (Revision 12 item 7): each active driver's timeline over the window (trips and unavailability).
--}}
@php
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $span = max(1, $until->getTimestamp() - $from->getTimestamp());
    $pct = fn ($moment) => round(100 * (min(max($moment->getTimestamp(), $from->getTimestamp()), $until->getTimestamp()) - $from->getTimestamp()) / $span, 2);
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    @include('pages.movement.partials.header', ['icon' => 'fa-id-card', 'title' => __('movement.availability.drivers_title'), 'subtitle' => __('movement.availability.drivers_subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4"><div class="card-body">@include('pages.movement.partials.window', ['window' => $window])</div></div>

    <div class="row g-3 mb-4" data-driver-counts>
        @foreach(['active', 'free', 'assigned'] as $key)
            <div class="col-4"><div class="card event-card h-100"><div class="card-body text-center">
                <div class="text-muted small">{{ __('movement.availability.drivers_'.$key) }}</div>
                <div class="h3 mb-0" data-count="{{ $key }}">{{ $counts[$key] }}</div>
            </div></div></div>
        @endforeach
    </div>

    @if($details !== null)
        <div class="card event-card" data-driver-details>
            <div class="card-body">
                <h2 class="event-section-title"><i class="fas fa-timeline"></i> {{ __('movement.availability.driver_timeline') }}</h2>
                <div class="d-flex justify-content-between small text-muted mb-2"><span>{{ $window[0] }}</span><span>{{ $window[1] }}</span></div>
                @forelse($details as $row)
                    <div class="border-top py-2">
                        <div class="d-flex justify-content-between small gap-2 flex-wrap">
                            <strong>{{ $row['driver']->name }}</strong>
                            @if($row['conflicts'] === [])<span class="badge bg-success">{{ __('movement.availability.free') }}</span>@else<span class="badge bg-warning text-dark">{{ __('movement.availability.busy') }}</span>@endif
                        </div>
                        <div class="position-relative bg-light rounded my-1" style="height: 1.25rem" aria-hidden="true">
                            @foreach($row['items'] as $item)
                                <div class="position-absolute top-0 h-100 rounded {{ $item['kind'] === 'trip' ? 'bg-primary' : 'bg-secondary' }}" style="inset-inline-start: {{ $pct($item['from']) }}%; width: {{ max(0.5, $pct($item['until']) - $pct($item['from'])) }}%" title="{{ $item['label'] }}"></div>
                            @endforeach
                        </div>
                        <ul class="small mb-0">
                            @foreach($row['items'] as $item)<li>{{ $item['label'] }}: {{ $local($item['from']) }} – {{ $local($item['until']) }}</li>@endforeach
                            @foreach($row['conflicts'] as $conflict)@if(in_array($conflict['code'], ['driver_licence_expired', 'driver_reserved'], true))<li>{{ $conflict['message'] }}</li>@endif @endforeach
                        </ul>
                    </div>
                @empty
                    @include('pages.movement.partials.empty', ['text' => __('movement.availability.no_drivers')])
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection

@include('pages.movement.partials.assets')
