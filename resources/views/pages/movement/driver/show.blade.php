@extends('layouts.app')

@section('title', $trip->reference_no)

{{--
    Driver workspace, one own trip (plan §16 screen 14; Phase 9B; D13, D9 for Phase 9). Stops with planned and recorded
    times, "Open in Google Maps", and per stop each booking's booker name and passenger count (no passenger names, no
    contact notes). The driver acknowledges, records the current time, and marks no-shows. Starting and completing ask
    for confirmation (Revision 17 item 5). Every action is re-checked under the trip lock.
--}}
@php
    $Trip = \App\Modules\Movement\Models\Trip::class;
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $stopList = $trip->stops->values();
    $lastIndex = $stopList->count() - 1;
    $maxRecorded = -1;
    foreach ($stopList as $i => $s) {
        if ($s->actual_arrival_at) { $maxRecorded = max($maxRecorded, 2 * $i - 1); }
        if ($s->actual_departure_at) { $maxRecorded = max($maxRecorded, 2 * $i); }
    }
    $recordable = function (int $i, string $event) use ($trip, $Trip, $stopList, $lastIndex, $maxRecorded): bool {
        if (($event === 'arrival' && $i === 0) || ($event === 'departure' && $i === $lastIndex) || $stopList[$i]->{'actual_'.$event.'_at'} !== null) {
            return false;
        }
        $ordinal = $event === 'departure' ? 2 * $i : 2 * $i - 1;
        if ($ordinal < $maxRecorded) {
            return false;
        }
        return $ordinal === 0 ? in_array($trip->status, $Trip::STARTABLE_STATUSES, true) : $trip->status === $Trip::STATUS_IN_PROGRESS;
    };
    $sheetByStop = collect($sheet)->keyBy(fn ($row) => $row['stop']->id);
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-driver-workspace>
    @include('pages.movement.partials.header', ['icon' => 'fa-route', 'title' => $trip->reference_no, 'subtitle' => __('movement.driver.trip_subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-3">
        <div class="card-body d-flex flex-column gap-2">
            <div class="d-flex justify-content-between gap-2 flex-wrap">
                <span>@include('pages.movement.trips._status', ['trip' => $trip])</span>
                <a class="small" href="{{ route('movement.driver.index') }}"><i class="fas fa-list"></i> {{ __('movement.driver.my_trips') }}</a>
            </div>
            <div class="small">{{ $local($trip->planned_departure_at) }} → {{ $local($trip->planned_arrival_at) }} · {{ $trip->vehicle?->vehicleType?->display_name }} {{ $trip->vehicle?->fleet_number }}</div>
            @if($routeUrl)<a class="btn btn-outline-primary btn-sm align-self-start" href="{{ $routeUrl }}" target="_blank" rel="noopener"><i class="fas fa-map"></i> {{ __('movement.driver.open_route') }}</a>@endif
            @if($trip->driver_acknowledged_at)
                <div class="small"><i class="fas fa-circle-check text-success"></i> {{ __('movement.execution.acknowledged_at', ['date' => $local($trip->driver_acknowledged_at)]) }}</div>
            @elseif(in_array($trip->status, $Trip::STARTABLE_STATUSES, true))
                <form method="POST" action="{{ route('movement.driver.trips.acknowledge', $trip) }}">@csrf<button class="btn btn-success w-100">{{ __('movement.driver.acknowledge') }}</button></form>
            @endif
        </div>
    </div>

    @foreach($stopList as $i => $stop)
        @php($row = $sheetByStop->get($stop->id))
        <div class="card event-card mb-2" data-driver-stop="{{ $stop->id }}">
            <div class="card-body d-flex flex-column gap-2">
                <div class="d-flex justify-content-between gap-2 flex-wrap">
                    <strong>{{ $stop->sequence }}. {{ $stop->name }}</strong>
                    @if($stopUrls[$stop->id] ?? null)<a class="small" href="{{ $stopUrls[$stop->id] }}" target="_blank" rel="noopener"><i class="fas fa-location-arrow"></i> {{ __('movement.driver.open_in_maps') }}</a>@endif
                </div>
                <div class="small text-muted">
                    @if($i > 0){{ __('movement.execution.arrival') }}: {{ $local($stop->planned_arrival_at) }} → <strong>{{ $local($stop->actual_arrival_at) }}</strong>@endif
                    @if($i < $lastIndex)<div>{{ __('movement.execution.departure') }}: {{ $local($stop->planned_departure_at) }} → <strong>{{ $local($stop->actual_departure_at) }}</strong></div>@endif
                </div>
                @foreach(['arrival', 'departure'] as $event)
                    @if($recordable($i, $event))
                        @php($confirm = $event === 'departure' && $i === 0 ? __('movement.execution.confirm_start') : ($event === 'arrival' && $i === $lastIndex ? __('movement.execution.confirm_complete') : null))
                        <form method="POST" action="{{ route('movement.driver.trips.record', $trip) }}" @if($confirm) data-confirm="{{ $confirm }}" @endif data-driver-record="{{ $event }}">
                            @csrf
                            <input type="hidden" name="stop_id" value="{{ $stop->id }}"><input type="hidden" name="event" value="{{ $event }}">
                            <button class="btn btn-primary w-100">{{ __('movement.execution.record_'.$event.'_now') }}</button>
                        </form>
                    @endif
                @endforeach
                @if($row && $row['boarding'] !== [])
                    <div class="small fw-semibold">{{ __('movement.execution.boarding') }}</div>
                    <ul class="list-unstyled small mb-0">
                        @foreach($row['boarding'] as $line)
                            <li class="d-flex justify-content-between align-items-center gap-2 border-top py-1" data-driver-booking="{{ $line['booking_id'] }}">
                                <span>{{ $line['booker'] ?? '—' }} · {{ trans_choice('movement.execution.passengers', $line['passengers'], ['count' => $line['passengers']]) }}
                                    @if($line['status'] === 'no_show')<span class="badge bg-warning text-dark">{{ __('movement.booking_statuses.no_show') }}</span>@endif
                                </span>
                                @if($line['status'] === 'confirmed' && in_array($trip->status, $Trip::EXECUTED_STATUSES, true))
                                    <form method="POST" action="{{ route('movement.driver.trips.no-show', [$trip, $line['booking_id']]) }}" data-confirm="{{ __('movement.execution.confirm_no_show') }}">@csrf<button class="btn btn-sm btn-outline-warning">{{ __('movement.execution.mark_no_show') }}</button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($row && $row['alighting'] !== [])
                    <div class="small text-muted">{{ __('movement.execution.alighting', ['count' => collect($row['alighting'])->sum('passengers')]) }}</div>
                @endif
            </div>
        </div>
    @endforeach
</div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/event-ui-shared.css') }}">
@endpush
@push('scripts')
    <script src="{{ \App\Support\AssetVersion::url('assets/js/pages/movement-execution.js') }}"></script>
@endpush
