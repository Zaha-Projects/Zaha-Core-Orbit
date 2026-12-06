@extends('layouts.app')

@section('title', __('movement.schedule.title'))

{{--
    The schedule (plan §16 screen 9; Phase 7, Revisions 11–12, D16): list, day, week and month views without a
    calendar library. Local times (§9.5); a midnight-crossing trip appears on both days with its real times.
    Public data only (D7): route, stops, vehicle type, seats and counts; one row per trip (never per vehicle).
--}}
@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-schedule data-view="{{ $view }}">
    @include('pages.movement.partials.header', ['icon' => 'fa-calendar-days', 'title' => __('movement.schedule.title'), 'subtitle' => __('movement.schedule.subtitle')])
    @include('pages.movement.partials.alerts')
    @include('pages.movement.schedule._filters')
    @include('pages.movement.schedule._nav')
    @if($truncated)<div class="alert alert-warning small" role="status">{{ __('movement.schedule.truncated', ['count' => \App\Modules\Movement\Http\Controllers\ScheduleController::MAX_TRIPS]) }}</div>@endif
    <div class="card event-card">
        <div class="card-body">
            @if($view === 'day')
                @include('pages.movement.schedule._day')
            @elseif($view === 'week')
                @include('pages.movement.schedule._week')
            @elseif($view === 'month')
                @include('pages.movement.schedule._month')
            @else
                @include('pages.movement.schedule._list')
            @endif
        </div>
    </div>
</div>
@endsection

@include('pages.movement.partials.assets')
@push('scripts')
    <script src="{{ \App\Support\AssetVersion::url('assets/js/pages/movement-schedule.js') }}"></script>
@endpush
