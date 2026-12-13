@extends('layouts.app')
@section('title', __('evaluation.followup.view_form'))
@section('content')
@php $subject = $evaluation->subject; @endphp
<div class="container-fluid py-4">
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="card border-0 shadow-sm mb-4"><div class="card-body p-4"><div class="row align-items-center">
        <div class="col-lg-8">
            <span class="badge bg-primary-subtle text-primary mb-2">{{ __('evaluation.subjects.types.'.$evaluation->subject_type) }} · {{ __('evaluation.statuses.evaluated') }}</span>
            <h1 class="h3 fw-bold">{{ $subject?->evaluationTitle() ?? '—' }}</h1>
            <p class="text-muted mb-0">{{ $evaluation->branch?->name }} · {{ optional($evaluation->submitted_at)->translatedFormat('d M Y H:i') }}</p>
        </div>
        <div class="col-lg-4 text-lg-end">
            <div class="display-5 fw-bold text-primary">{{ rtrim(rtrim(number_format($evaluation->normalized_score, 2), '0'), '.') }}/10</div>
            <div class="small text-muted">{{ __('evaluation.followup.evaluation_result') }}</div>
        </div>
    </div></div></div>

    <div class="row g-4 mb-4">
        <div class="col-xl-7"><div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent fw-bold">{{ __('evaluation.subjects.types.'.$evaluation->subject_type) }}</div>
            <div class="card-body row g-3">
                <div class="col-md-6"><small class="text-muted">{{ __('evaluation.show.execution_date') }}</small><div>{{ optional($subject?->evaluationDate())->translatedFormat('d M Y') ?: '—' }}</div></div>
                <div class="col-md-6"><small class="text-muted">{{ __('evaluation.subjects.planned_location') }}</small><div>{{ $subject?->evaluationPlanned()['location'] ?? '—' }}</div></div>
                <div class="col-12">@if ($subject)<a class="btn btn-sm btn-outline-primary" href="{{ $subject->evaluationSubjectUrl() }}"><i class="fas fa-arrow-up-right-from-square me-1" aria-hidden="true"></i>{{ __('evaluation.subjects.open_subject') }}</a>@endif</div>
            </div>
        </div></div>
        <div class="col-xl-5"><div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent fw-bold">{{ __('evaluation.followup.evaluation_result') }}</div>
            <div class="card-body"><dl class="row">
                <dt class="col-5">{{ __('evaluation.followup.form') }}</dt><dd class="col-7">{{ app()->isLocale('ar') ? $evaluation->form?->name_ar : $evaluation->form?->name_en }}</dd>
                <dt class="col-5">{{ __('evaluation.followup.evaluator') }}</dt><dd class="col-7">{{ $evaluation->evaluator?->name }}</dd>
                <dt class="col-5">{{ __('evaluation.followup.visibility') }}</dt>
                <dd class="col-7">@can('updateVisibility', $evaluation)<form method="POST" action="{{ route('evaluations.visibility.update', $evaluation) }}" class="d-flex gap-2" data-evaluation-visibility>@csrf @method('PATCH')<select name="visibility" class="form-select form-select-sm" aria-label="{{ __('evaluation.followup.visibility') }}">@foreach (\App\Support\EvaluationVisibility::values() as $value)<option value="{{ $value }}" {{ $evaluation->visibility === $value ? 'selected' : '' }}>{{ __('evaluation.visibility.'.$value) }}</option>@endforeach</select><button class="btn btn-sm btn-outline-primary text-nowrap" type="submit">{{ __('evaluation.show.save_visibility') }}</button></form>@else{{ __('evaluation.visibility.'.$evaluation->visibility) }}@endcan</dd>
                <dt class="col-5">{{ __('evaluation.show.method') }}</dt><dd class="col-7">{{ __('evaluation.show.method_text') }}</dd>
            </dl><p>{{ $evaluation->notes }}</p></div>
        </div></div>
    </div>

    @include('pages.evaluation._post_execution_summary')
    @include('pages.evaluation._answers')
</div>
@endsection
