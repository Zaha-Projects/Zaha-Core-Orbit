@extends('layouts.app')

@section('title', __('movement.reports.names.'.$report))

{{--
    One Movement report (plan §16 screen 15, §17.2; Phase 9C). Filters: local date range (≤ 1 year), vehicle type, and
    vehicle and driver only for users who may see them (D7). Paged table with totals over every row; CSV export of the
    same rows. Figures and their definitions: MovementReportService.
--}}
@php($format = fn ($value, $type) => \App\Modules\Movement\Services\MovementReportService::format($value, $type))

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-report="{{ $report }}">
    @include('pages.movement.partials.header', ['icon' => 'fa-chart-column', 'title' => __('movement.reports.names.'.$report), 'subtitle' => __('movement.reports.descriptions.'.$report)])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('movement.reports.show', $report) }}" class="row g-2 align-items-end mb-3" data-report-filters>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="report-from">{{ __('movement.reports.from') }}</label>
                    <input class="form-control" type="date" id="report-from" name="from" value="{{ $filters['from'] }}" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="report-to">{{ __('movement.reports.to') }}</label>
                    <input class="form-control" type="date" id="report-to" name="to" value="{{ $filters['to'] }}" required>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label" for="report-type">{{ __('movement.reports.vehicle_type') }}</label>
                    <select class="form-select" id="report-type" name="vehicle_type_id">
                        <option value="">{{ __('movement.common.all') }}</option>
                        @foreach($types as $type)<option value="{{ $type->id }}" {{ $filters['vehicle_type_id'] === $type->id ? 'selected' : '' }}>{{ $type->display_name }}</option>@endforeach
                    </select>
                </div>
                @if($vehicles !== null)
                    <div class="col-12 col-md-2">
                        <label class="form-label" for="report-vehicle">{{ __('movement.reports.vehicle') }}</label>
                        <select class="form-select" id="report-vehicle" name="vehicle_id">
                            <option value="">{{ __('movement.common.all') }}</option>
                            @foreach($vehicles as $vehicle)<option value="{{ $vehicle->id }}" {{ $filters['vehicle_id'] === $vehicle->id ? 'selected' : '' }}>{{ trim($vehicle->fleet_number.' · '.$vehicle->plate_number, ' ·') }}</option>@endforeach
                        </select>
                    </div>
                @endif
                @if($drivers !== null)
                    <div class="col-12 col-md-2">
                        <label class="form-label" for="report-driver">{{ __('movement.reports.driver') }}</label>
                        <select class="form-select" id="report-driver" name="driver_id">
                            <option value="">{{ __('movement.common.all') }}</option>
                            @foreach($drivers as $driver)<option value="{{ $driver->id }}" {{ $filters['driver_id'] === $driver->id ? 'selected' : '' }}>{{ $driver->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="col-6 col-md-1"><button class="btn btn-outline-primary w-100">{{ __('movement.common.apply') }}</button></div>
                <div class="col-6 col-md-1">
                    <a class="btn btn-outline-secondary w-100" href="{{ route('movement.reports.export', ['report' => $report] + array_filter($filters, fn ($v) => $v !== null)) }}" data-report-export>{{ __('movement.reports.export_csv') }}</a>
                </div>
            </form>
            <p class="small text-muted">{{ __('movement.reports.notes.'.$report) }} {{ __('movement.reports.local_days') }}</p>

            @if($rows->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.reports.empty')])
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle" data-report-table>
                        <thead><tr>
                            @foreach($columns as $key => [$label, $type])<th scope="col" class="{{ $type === 'text' ? '' : 'text-end' }}">{{ $label }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>@foreach($columns as $key => [$label, $type])<td class="{{ $type === 'text' ? '' : 'text-end' }}" dir="{{ $type === 'text' ? 'auto' : 'ltr' }}">{{ $format($row[$key] ?? null, $type) }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                        @if($totals !== null)
                            <tfoot><tr class="fw-semibold" data-report-totals>
                                @foreach($columns as $key => [$label, $type])<td class="{{ $type === 'text' ? '' : 'text-end' }}" dir="{{ $type === 'text' ? 'auto' : 'ltr' }}">{{ ($totals[$key] ?? null) === null ? '' : $format($totals[$key], $type) }}</td>@endforeach
                            </tr></tfoot>
                        @endif
                    </table>
                </div>
                {{ $rows->links() }}
            @endif
            <a class="small" href="{{ route('movement.reports.index') }}">← {{ __('movement.reports.all_reports') }}</a>
        </div>
    </div>
</div>
@endsection

@include('pages.movement.partials.assets')
