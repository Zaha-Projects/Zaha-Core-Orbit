@extends('layouts.app')
@section('title', __('evaluation.reports.title.movement'))
@section('content')
@php($format = fn ($value, $type) => \App\Modules\Movement\Services\MovementReportService::format($value, $type))
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">{{ __('evaluation.reports.title.movement') }}</h1>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-primary" href="{{ route('movement.reports.show', ['report' => 'kpi', 'from' => $filters['from'], 'to' => $filters['to']]) }}"><i class="fas fa-chart-column me-1" aria-hidden="true"></i>{{ __('evaluation.reports.movement.details') }}</a>
            <a class="btn btn-outline-success" href="{{ route('movement.reports.export', ['report' => 'kpi', 'from' => $filters['from'], 'to' => $filters['to']]) }}"><i class="fas fa-file-csv me-1" aria-hidden="true"></i>{{ __('evaluation.reports.export') }}</a>
        </div>
    </div>
    @include('pages.evaluation._module_tabs', ['activeModule' => 'movement'])

    <form method="GET" class="card card-body mb-3" aria-label="{{ __('evaluation.reports.filters') }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label" for="movement-from">{{ __('evaluation.reports.date_from') }}</label><input id="movement-from" type="date" name="date_from" class="form-control" value="{{ $filters['from'] }}" required></div>
            <div class="col-md-4"><label class="form-label" for="movement-to">{{ __('evaluation.reports.date_to') }}</label><input id="movement-to" type="date" name="date_to" class="form-control" value="{{ $filters['to'] }}" required></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('evaluation.reports.apply') }}</button></div>
        </div>
    </form>
    <p class="text-muted small">{{ __('evaluation.reports.movement.note') }}</p>

    <div class="row g-3" data-report-stats>
        @foreach ($indicators as $indicator)
            <div class="col-sm-6 col-lg-4 col-xxl-3">
                <div class="card h-100" data-movement-indicator="{{ $indicator['key'] }}"><div class="card-body">
                    <div class="text-muted small">{{ __('movement.reports.kpi.'.$indicator['key'].'.name') }}</div>
                    <div class="fs-3 fw-bold" dir="ltr">{{ $format($indicator['value'], $indicator['type']) }}</div>
                    <div class="small text-muted mt-1">{{ __('movement.reports.kpi.'.$indicator['key'].'.definition', ['minutes' => $tolerance]) }}</div>
                </div></div>
            </div>
        @endforeach
    </div>
</div>
@endsection
