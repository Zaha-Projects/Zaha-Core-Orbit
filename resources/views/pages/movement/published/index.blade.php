@extends('layouts.app')

@section('title', __('movement.published.title'))

{{--
    Minimal published-trips list (Revision 10 item 7): upcoming published trips with joining open — date, route summary
    and free seats — each linking to the trip page. Replaced by Phase 7's schedule (screen 9). Public data only (D7).
--}}
@php($local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—')

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-bookings>
    @include('pages.movement.partials.header', ['icon' => 'fa-calendar-days', 'title' => __('movement.published.title'), 'subtitle' => __('movement.published.subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card">
        <div class="card-body">
            @if(! $joiningEnabled)
                <div class="alert alert-warning mb-0" role="status">{{ __('movement.trips.errors.joining_disabled') }}</div>
            @elseif($trips->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.published.empty')])
            @else
                <div class="table-responsive d-none d-md-block">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>{{ __('movement.trips.departure') }}</th><th>{{ __('movement.trips.route') }}</th><th>{{ __('movement.published.vehicle_type') }}</th><th>{{ __('movement.published.free_seats') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach($trips as $trip)
                            <tr data-trip="{{ $trip->id }}">
                                <td>{{ $local($trip->planned_departure_at) }}</td>
                                <td>{{ $trip->stops->pluck('name')->implode(' → ') }}</td>
                                <td>{{ $trip->vehicle?->vehicleType?->display_name ?? '—' }}</td>
                                <td>{{ $trip->free_seats }}</td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('movement.published.show', $trip) }}">{{ __('movement.published.details') }}</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="d-md-none d-flex flex-column gap-2">
                    @foreach($trips as $trip)
                        <a class="border rounded p-2 text-reset text-decoration-none" href="{{ route('movement.published.show', $trip) }}">
                            <div class="d-flex justify-content-between"><strong>{{ $local($trip->planned_departure_at) }}</strong><span class="badge bg-success">{{ __('movement.published.free_count', ['count' => $trip->free_seats]) }}</span></div>
                            <div class="small">{{ $trip->stops->pluck('name')->implode(' → ') }}</div>
                            <div class="small text-muted">{{ $trip->vehicle?->vehicleType?->display_name ?? '—' }}</div>
                        </a>
                    @endforeach
                </div>
                <div class="mt-3">{{ $trips->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection

@include('pages.movement.bookings._assets')
