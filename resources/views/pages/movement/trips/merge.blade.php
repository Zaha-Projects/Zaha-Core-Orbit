@extends('layouts.app')

@section('title', __('movement.merge.title').' · '.$trip->reference_no)

{{--
    Merge screen 13 (plan §12, §16; Phase 8B, Revisions 14–15). Candidates → preview → confirm with a reason.
    The preview is the whole merge run under locks and rolled back; the confirm re-checks everything.
--}}
@php
    $local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—';
    $rows = $candidates['trips'];
    $legRows = $candidates['legs'];
@endphp

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-merge>
    @include('pages.movement.partials.header', ['icon' => 'fa-object-group', 'title' => __('movement.merge.title').' · '.$trip->reference_no, 'subtitle' => __('movement.merge.subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between gap-2 flex-wrap mb-3">
                <div>@include('pages.movement.trips._status', ['trip' => $trip])</div>
                <a class="small" href="{{ route('movement.trips.show', $trip) }}"><i class="fas fa-arrow-left"></i> {{ __('movement.merge.back_to_planner') }}</a>
            </div>
            <dl class="row mb-0 small">
                <dt class="col-6 col-md-3">{{ __('movement.trips.departure') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->planned_departure_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.arrival') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->planned_arrival_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.trips.seats') }}</dt><dd class="col-6 col-md-3">{{ $trip->seat_capacity ?? '—' }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.merge.route') }}</dt><dd class="col-6 col-md-3">{{ $trip->stops->pluck('name')->implode(' → ') ?: '—' }}</dd>
            </dl>
        </div>
    </div>

    @if(! $mergeable)
        <div class="alert alert-secondary" role="status" data-merge-not-mergeable>{{ __('movement.merge.errors.target_status') }}</div>
    @else
        {{-- 1. Candidates (§12.1): ranked; the manager selects explicitly. --}}
        <form method="GET" action="{{ route('movement.trips.merge', $trip) }}" class="card event-card mb-4" data-merge-candidates>
            <div class="card-body d-flex flex-column gap-3">
                <h2 class="event-section-title mb-0"><i class="fas fa-list-ol"></i> {{ __('movement.merge.candidates') }}</h2>
                <p class="small text-muted mb-0">{{ __('movement.merge.candidates_help', ['minutes' => (int) config('movement.merge.time_tolerance_minutes'), 'km' => config('movement.merge.distance_km')]) }}</p>
                @if($rows === [])
                    @include('pages.movement.partials.empty', ['text' => __('movement.merge.no_candidates')])
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr>
                                <th></th><th>{{ __('movement.trips.reference') }}</th><th>{{ __('movement.trips.departure') }}</th>
                                <th>{{ __('movement.merge.shared_stops') }}</th><th>{{ __('movement.merge.inserted_stops') }}</th>
                                <th>{{ __('movement.merge.moved_bookings') }}</th><th>{{ __('movement.merge.seat_headroom') }}</th><th>{{ __('movement.merge.deadlines') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach($rows as $row)
                                <tr data-merge-candidate="{{ $row['trip']->id }}">
                                    <td><input class="form-check-input" type="checkbox" name="sources[]" value="{{ $row['trip']->id }}" id="merge-source-{{ $row['trip']->id }}" {{ in_array($row['trip']->id, $selected, true) ? 'checked' : '' }} aria-label="{{ $row['trip']->reference_no }}" data-merge-source></td>
                                    <td>
                                        <label for="merge-source-{{ $row['trip']->id }}">{{ $row['trip']->reference_no }}</label>
                                        <div class="small text-muted">{{ $row['trip']->stops->pluck('name')->implode(' → ') }}</div>
                                        @if($row['same_user'] !== [])
                                            <div class="small text-danger" data-merge-same-user>{{ __('movement.merge.same_user_badge', ['users' => implode(', ', $row['same_user'])]) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $local($row['trip']->planned_departure_at) }} <span class="small text-muted">({{ __('movement.merge.minutes_apart', ['minutes' => $row['minutes_apart']]) }})</span></td>
                                    <td>{{ $row['shared_stops'] }}</td>
                                    <td>{{ $row['inserted_stops'] }}</td>
                                    <td>{{ $row['moved_bookings'] }}</td>
                                    <td class="{{ $row['seat_headroom'] !== null && $row['seat_headroom'] < 0 ? 'text-danger' : '' }}">{{ $row['seat_headroom'] ?? '—' }}</td>
                                    <td>{{ $row['deadlines_met'] === null ? __('movement.merge.deadlines_in_preview') : ($row['deadlines_met'] ? __('movement.merge.yes') : __('movement.merge.no')) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @foreach($minutes as $key => $value)
                        <input type="hidden" name="minutes[{{ $key }}]" value="{{ $value }}">
                    @endforeach
                    <div><button class="btn btn-primary" data-merge-preview-button><i class="fas fa-eye"></i> {{ __('movement.merge.preview') }}</button></div>
                @endif
            </div>
        </form>

        @if($legRows !== [])
            <div class="card event-card mb-4" data-merge-leg-candidates>
                <div class="card-body">
                    <h2 class="event-section-title"><i class="fas fa-route"></i> {{ __('movement.merge.leg_candidates') }}</h2>
                    <p class="small text-muted">{{ __('movement.merge.leg_candidates_help') }}</p>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>{{ __('movement.merge.request') }}</th><th>{{ __('movement.merge.remaining') }}</th><th>{{ __('movement.trips.free') }}</th><th>{{ __('movement.merge.before_deadline') }}</th></tr></thead>
                            <tbody>
                            @foreach($legRows as $row)
                                <tr>
                                    <td>{{ $row['leg']->request?->reference_no }} · {{ $row['leg']->originLabel() }} → {{ $row['leg']->destinationLabel() }}</td>
                                    <td>{{ $row['remaining'] }}</td>
                                    <td>{{ $row['free_seats'] ?? '—' }}</td>
                                    <td>{{ __('movement.merge.minutes', ['minutes' => $row['minutes_before_deadline']]) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('movement.trips.show', $trip) }}#trip-allocation">{{ __('movement.merge.allocate_on_planner') }}</a>
                </div>
            </div>
        @endif

        {{-- 2. Preview and 3. confirm. --}}
        @if($previewError)
            <div class="alert alert-danger" role="alert" data-merge-preview-error>{{ $previewError }}</div>
        @endif
        @if($preview)
            @include('pages.movement.trips._merge_preview')
        @endif
    @endif
</div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/event-ui-shared.css') }}">
@endpush
@push('scripts')
    <script src="{{ \App\Support\AssetVersion::url('assets/js/pages/movement-merge.js') }}"></script>
@endpush
