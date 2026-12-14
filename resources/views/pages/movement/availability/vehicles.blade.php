@extends('layouts.app')

@section('title', __('movement.availability.vehicles_title'))

{{--
    Vehicle availability (plan §16 screen 4; Phase 7). Public: counts per type and size class free in the window (D7).
    Manager (movement.vehicles.manage, Revision 12 item 7): the per-vehicle list with what blocks each vehicle.
--}}
@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    @include('pages.movement.partials.header', ['icon' => 'fa-bus', 'title' => __('movement.availability.vehicles_title'), 'subtitle' => __('movement.availability.vehicles_subtitle')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4"><div class="card-body">@include('pages.movement.partials.window', ['window' => $window, 'fieldsView' => 'pages.movement.availability._vehicle_filters'])</div></div>

    <div class="card event-card mb-4">
        <div class="card-body">
            @if($types->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.overview.empty')])
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0" data-vehicle-counts>
                        <thead><tr>
                            <th>{{ __('movement.overview.type') }}</th>
                            <th>{{ __('movement.availability.size_class') }}</th>
                            <th>{{ __('movement.overview.total') }}</th>
                            <th>{{ __('movement.overview.free') }}</th>
                            <th>{{ __('movement.availability.free_with_capacity') }}</th>
                            <th>{{ __('movement.availability.largest_free') }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach($types as $row)
                            <tr data-type-row="{{ $row['type_id'] }}">
                                <td>{{ $row['type'] }}</td>
                                <td>{{ __('movement.size_classes.'.$row['size_class']) }}</td>
                                <td>{{ $row['total'] }}</td>
                                <td>{{ $row['free'] }}</td>
                                <td>{{ $row['free_with_capacity'] }}</td>
                                <td>{{ $row['max_free_capacity'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    @if($details !== null)
        <div class="card event-card" data-vehicle-details>
            <div class="card-body">
                <h2 class="event-section-title"><i class="fas fa-truck"></i> {{ __('movement.availability.vehicle_details') }}</h2>
                @forelse($details as $row)
                    <div class="border-top py-2 small d-flex justify-content-between gap-2 flex-wrap">
                        <div><strong>{{ $row['vehicle']->fleet_number }}</strong> · {{ $row['vehicle']->plate_number ?? '—' }} · {{ $row['vehicle']->vehicleType?->display_name ?? '—' }} · {{ $row['vehicle']->passenger_capacity ?? '—' }}</div>
                        <div>
                            @if($row['conflicts'] === [])
                                <span class="badge bg-success">{{ __('movement.availability.free') }}</span>
                            @else
                                <ul class="mb-0">@foreach($row['conflicts'] as $conflict)<li>{{ $conflict['message'] }}</li>@endforeach</ul>
                            @endif
                        </div>
                    </div>
                @empty
                    @include('pages.movement.partials.empty', ['text' => __('movement.overview.empty')])
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection

@include('pages.movement.partials.assets')
