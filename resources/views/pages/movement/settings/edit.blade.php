@extends('layouts.app')

@section('title', __('movement.settings.title'))

{{-- Movement settings (Phase 9B; D13, Revisions 16–17): the driver self-service switch, movement.settings.manage, audited. --}}
@php($local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—')

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-settings>
    @include('pages.movement.partials.header', ['icon' => 'fa-sliders', 'title' => __('movement.settings.title'), 'subtitle' => __('movement.settings.subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body d-flex flex-column gap-3">
            <h2 class="event-section-title mb-0"><i class="fas fa-id-badge"></i> {{ __('movement.settings.driver_self_service') }}</h2>
            <p class="small mb-0">{{ __('movement.settings.driver_self_service_help') }}</p>
            <div data-current-state>
                <span class="badge bg-{{ $driverSelfService ? 'success' : 'secondary' }}">{{ $driverSelfService ? __('movement.settings.on') : __('movement.settings.off') }}</span>
            </div>
            <form method="POST" action="{{ route('movement.settings.update') }}" data-confirm="{{ $driverSelfService ? __('movement.settings.confirm_off') : __('movement.settings.confirm_on') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="driver_self_service" value="{{ $driverSelfService ? 0 : 1 }}">
                <button class="btn {{ $driverSelfService ? 'btn-outline-danger' : 'btn-success' }}">{{ $driverSelfService ? __('movement.settings.turn_off') : __('movement.settings.turn_on') }}</button>
            </form>
            <div>
                <h3 class="h6">{{ __('movement.settings.history') }}</h3>
                @forelse($history as $entry)
                    <div class="small border-top py-1">{{ $local($entry->created_at) }} · {{ $entry->user?->name ?? '—' }} · {{ ($entry->new_values['driver_self_service'] ?? false) ? __('movement.settings.on') : __('movement.settings.off') }}</div>
                @empty
                    @include('pages.movement.partials.empty', ['text' => __('movement.settings.no_history')])
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/event-ui-shared.css') }}">
@endpush
@push('scripts')
    <script src="{{ \App\Support\AssetVersion::url('assets/js/pages/movement-execution.js') }}"></script>
@endpush
