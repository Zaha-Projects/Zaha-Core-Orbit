@extends('layouts.app')
@section('title', __('evaluation.reports.title.'.$module))
@section('content')
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
    $score = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'/10';
    $query = array_filter($filters);
@endphp
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">{{ __('evaluation.reports.title.'.$module) }}</h1>
        <a class="btn btn-outline-success" href="{{ route('evaluations.dashboard.subject.export', [$module] + $query) }}"><i class="fas fa-file-csv me-1" aria-hidden="true"></i>{{ __('evaluation.reports.export') }}</a>
    </div>
    @include('pages.evaluation._module_tabs', ['activeModule' => $module])

    <form method="GET" class="card card-body mb-4" aria-label="{{ __('evaluation.reports.filters') }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label" for="report-branch">{{ __('evaluation.reports.columns.branch') }}</label>
                <select id="report-branch" name="branch_id" class="form-select"><option value="">{{ __('evaluation.reports.all_branches') }}</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" {{ (string) ($filters['branch_id'] ?? '') === (string) $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="report-from">{{ __('evaluation.reports.date_from') }}</label><input id="report-from" type="date" name="date_from" class="form-control" value="{{ $filters['date_from'] }}"></div>
            <div class="col-md-3"><label class="form-label" for="report-to">{{ __('evaluation.reports.date_to') }}</label><input id="report-to" type="date" name="date_to" class="form-control" value="{{ $filters['date_to'] }}"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('evaluation.reports.apply') }}</button></div>
        </div>
    </form>

    <div class="row g-3 mb-4" data-report-stats>
        @foreach (['executed', 'evaluated', 'awaiting', 'closed'] as $key)
            <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">{{ __('evaluation.reports.stats.'.$key) }}</div><div class="fs-3 fw-bold">{{ $report['stats'][$key] }}</div></div></div></div>
        @endforeach
        <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">{{ __('evaluation.reports.stats.completion_rate') }}</div><div class="fs-3 fw-bold">{{ $pct($report['stats']['completion_rate']) }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">{{ __('evaluation.reports.stats.average_score') }}</div><div class="fs-3 fw-bold">{{ $score($report['averages']['normalized_score']) }}</div></div></div></div>
        @foreach ($report['indicators'] as $column)
            <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">{{ __('evaluation.reports.indicators.'.$column) }}</div><div class="fs-3 fw-bold">{{ $pct($report['averages'][$column]) }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <section class="card h-100"><div class="card-header fw-bold">{{ __('evaluation.reports.latest') }}</div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">{{ __('evaluation.reports.columns.title') }}</th><th scope="col">{{ __('evaluation.reports.columns.branch') }}</th><th scope="col">{{ __('evaluation.reports.columns.date') }}</th><th scope="col">{{ __('evaluation.reports.columns.score') }}</th>@foreach ($report['indicators'] as $column)<th scope="col">{{ __('evaluation.reports.indicators.'.$column) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse ($report['evaluations'] as $row)
                            <tr><td><a href="{{ route('evaluations.show', $row['evaluation']) }}">{{ $row['title'] }}</a></td><td>{{ $row['branch'] ?? '—' }}</td><td>{{ $row['date'] ?? '—' }}</td><td>{{ $score($row['score']) }}</td>@foreach ($report['indicators'] as $column)<td>{{ $pct($row[$column]) }}</td>@endforeach</tr>
                        @empty
                            <tr><td colspan="{{ 4 + count($report['indicators']) }}" class="text-center text-muted py-4">{{ __('evaluation.reports.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="card mb-4"><div class="card-header fw-bold">{{ __('evaluation.reports.awaiting') }}</div>
                <ul class="list-group list-group-flush">
                    @forelse ($report['awaiting'] as $subject)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2"><span><a href="{{ $subject->evaluationSubjectUrl() }}">{{ $subject->evaluationTitle() }}</a><small class="d-block text-muted">{{ $subject->branch?->name }} · {{ optional($subject->evaluationDate())->format('Y-m-d') }}</small></span>
                            @can('evaluation.submit_branch')<a class="btn btn-sm btn-primary" href="{{ route('evaluations.subjects.create', [$module, $subject->id]) }}">{{ __('evaluation.subjects.evaluate') }}</a>@endcan</li>
                    @empty
                        <li class="list-group-item text-muted">{{ __('evaluation.reports.none_awaiting') }}</li>
                    @endforelse
                </ul>
            </section>
            <section class="card"><div class="card-header fw-bold">{{ __('evaluation.reports.by_branch') }}</div>
                <ul class="list-group list-group-flush">
                    @forelse ($report['branches'] as $row)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ $row['name'] }} <small class="text-muted">({{ $row['count'] }})</small></span><strong>{{ $score($row['average']) }}</strong></li>
                    @empty
                        <li class="list-group-item text-muted">{{ __('evaluation.reports.empty') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</div>
@endsection
