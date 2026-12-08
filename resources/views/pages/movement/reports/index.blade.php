@extends('layouts.app')

@section('title', __('movement.reports.title'))

{{-- Movement reports (plan §16 screen 15, §17.2; Phase 9C): the five reports of Revision 16 item 10. movement.reports.view. --}}
@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-reports>
    @include('pages.movement.partials.header', ['icon' => 'fa-chart-column', 'title' => __('movement.reports.title'), 'subtitle' => __('movement.reports.subtitle')])

    <div class="row g-3">
        @foreach($reports as $report)
            <div class="col-12 col-md-6 col-xl-4">
                <a href="{{ route('movement.reports.show', $report) }}" class="card event-card h-100 text-decoration-none text-reset" data-report-link="{{ $report }}">
                    <div class="card-body">
                        <h2 class="h6 mb-2">{{ __('movement.reports.names.'.$report) }}</h2>
                        <p class="text-muted small mb-0">{{ __('movement.reports.descriptions.'.$report) }}</p>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
</div>
@endsection

@include('pages.movement.partials.assets')
