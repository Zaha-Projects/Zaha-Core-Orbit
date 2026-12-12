@extends('layouts.app')

@section('title', $trip->reference_no)

@php
    $user = auth()->user();
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $editable = $user->can('plan', $trip) && in_array($trip->status, \App\Modules\Movement\Models\Trip::EDITABLE_STATUSES, true); // §15.3, Revision 10 item 16
    $canSchedule = $user->can('schedule', $trip) && $trip->status === 'draft'; // published → scheduled is unpublish
    $canUnschedule = $user->can('unschedule', $trip) && $trip->status === 'scheduled';
    $canPublish = $user->can('publish', $trip) && $trip->status === 'scheduled';
    $canUnpublish = $user->can('unpublish', $trip) && $trip->status === 'published';
    $joiningEnabled = (bool) config('movement.booking.joining_enabled');
    $canCancel = $user->can('cancel', $trip) && $trip->canTransitionTo('cancelled');
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-trip-planner>
    @include('pages.movement.partials.header', ['icon' => 'fa-map-location-dot', 'title' => __('movement.trips.reference').' '.$trip->reference_no, 'subtitle' => __('movement.trips.planner_subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between gap-2 flex-wrap mb-3">
                <div>@include('pages.movement.trips._status', ['trip' => $trip])</div>
                <div class="d-flex gap-3 small">
                    @if(in_array($trip->status, \App\Modules\Movement\Models\Trip::PUBLIC_STATUSES, true))<a href="{{ route('movement.published.show', $trip) }}"><i class="fas fa-eye"></i> {{ __('movement.trips.public_page') }}</a>@endif
                    <a href="{{ route('movement.trips.index') }}"><i class="fas fa-list"></i> {{ __('movement.trips.title') }}</a>
                </div>
            </div>
            <dl class="row mb-0 small">
                <dt class="col-6 col-md-3">{{ __('movement.trips.departure') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->planned_departure_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.arrival') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->planned_arrival_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.blocked') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->blocked_from) }} – {{ $local($trip->blocked_until) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.seats') }}</dt><dd class="col-6 col-md-3">{{ $trip->seat_capacity ?? '—' }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.vehicle') }}</dt><dd class="col-6 col-md-3">{{ $trip->vehicle ? $trip->vehicle->fleet_number.' · '.($trip->vehicle->vehicleType?->display_name ?? '—').' · '.$trip->vehicle->passenger_capacity : '—' }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.driver') }}</dt><dd class="col-6 col-md-3">{{ $trip->driver?->name ?? '—' }}</dd>
                @if($trip->cancelled_at)
                    <dt class="col-12 col-md-3">{{ __('movement.trip_statuses.cancelled') }}</dt><dd class="col-12 col-md-9">{{ __('movement.trips.cancelled_info', ['date' => $local($trip->cancelled_at), 'reason' => $trip->cancellation_reason ?? '—']) }}</dd>
                @endif
            </dl>
        </div>
    </div>

    @include('pages.movement.trips._conflicts')
    @include('pages.movement.trips._execution')
    @include('pages.movement.trips._merges')
    @include('pages.movement.trips._publication')

    @if($canSchedule || $canUnschedule || $canPublish || $canUnpublish || $canCancel)
        <div class="card event-card mb-4">
            <div class="card-body d-flex flex-column gap-3">
                <h2 class="event-section-title mb-0"><i class="fas fa-flag-checkered"></i> {{ __('movement.trips.actions') }}</h2>
                <div class="d-flex gap-2 flex-wrap">
                    @if($canSchedule)
                        <form method="POST" action="{{ route('movement.trips.schedule', $trip) }}">@csrf<button class="btn btn-success" {{ $conflicts ? 'disabled' : '' }}>{{ __('movement.trips.schedule') }}</button></form>
                    @endif
                    @if($canPublish)
                        <form method="POST" action="{{ route('movement.trips.publish', $trip) }}" data-confirm="{{ __('movement.trips.confirm_publish') }}">@csrf<button class="btn btn-success" {{ $conflicts || ! $joiningEnabled ? 'disabled' : '' }}><i class="fas fa-bullhorn"></i> {{ __('movement.trips.publish') }}</button></form>
                    @endif
                    @if($canUnpublish)
                        <form method="POST" action="{{ route('movement.trips.unpublish', $trip) }}" data-confirm="{{ __('movement.trips.confirm_unpublish') }}">@csrf<button class="btn btn-outline-warning">{{ __('movement.trips.unpublish') }}</button></form>
                    @endif
                    @if($canUnschedule)
                        <form method="POST" action="{{ route('movement.trips.unschedule', $trip) }}" data-confirm="{{ __('movement.trips.confirm_unschedule') }}">@csrf<button class="btn btn-outline-warning">{{ __('movement.trips.unschedule') }}</button></form>
                    @endif
                </div>
                @if($canSchedule && $conflicts)<div class="form-text">{{ __('movement.trips.schedule_blocked') }}</div>@endif
                @if($canPublish && $conflicts)<div class="form-text">{{ __('movement.trips.publish_blocked') }}</div>@endif
                @if($canPublish && ! $joiningEnabled)<div class="form-text">{{ __('movement.trips.errors.joining_disabled') }}</div>@endif
                @if($canCancel)
                    <form method="POST" action="{{ route('movement.trips.cancel', $trip) }}" class="row g-2 align-items-end" data-confirm="{{ __('movement.trips.confirm_cancel') }}">
                        @csrf
                        <div class="col-12 col-md-9">
                            <label class="form-label" for="trip-cancel-reason">{{ __('movement.trips.cancel_reason') }}</label>
                            <input class="form-control" id="trip-cancel-reason" name="reason" maxlength="2000" required>
                        </div>
                        <div class="col-12 col-md-3"><button class="btn btn-outline-danger w-100">{{ __('movement.trips.cancel') }}</button></div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if(! $editable)
        <div class="alert alert-secondary" role="status">{{ __('movement.trips.read_only') }}</div>
    @endif

    @include('pages.movement.trips._stops')
    @include('pages.movement.trips._timetable')
    @include('pages.movement.trips._map')
    @include('pages.movement.trips._resources')
    @include('pages.movement.trips._loads')
    @include('pages.movement.trips._allocation')
</div>
@endsection

@include('pages.movement.trips._assets')
@push('scripts')
    <script src="{{ \App\Support\AssetVersion::url('assets/js/pages/movement-execution.js') }}"></script>
@endpush
