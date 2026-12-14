@extends('layouts.app')

@section('title', 'نتيجة التقييم القبلي')

@section('content')
@php($pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%')
<div class="container-fluid py-4" dir="rtl">
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-1">التقييم القبلي: {{ $preEvaluation->monthlyActivity?->title ?? '—' }}</h1>
        <p class="text-muted mb-0">{{ $preEvaluation->branch?->name }} · {{ $preEvaluation->evaluator?->name }} · {{ optional($preEvaluation->submitted_at)->format('Y-m-d H:i') }}</p>
    </div>

    <div class="row g-3 mb-4 text-center">
        <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted d-block">نسبة التطابق مع مسؤول العلاقات</small><span class="fs-3 fw-bold" data-match-percent>{{ $pct($preEvaluation->match_percent) }}</span><small class="d-block text-muted">{{ $preEvaluation->matched_count }} من {{ $preEvaluation->questions_count }} سؤالًا</small></div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted d-block">ملاءمة الفئة المستهدفة للمحتوى</small><span class="fs-4 fw-bold">{{ $service->ratingLabel($preEvaluation->target_group_fit) }}</span><small class="d-block text-muted">{{ $pct($preEvaluation->target_group_fit) }}</small></div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted d-block">ملاءمة الفعالية لأهداف المركز</small><span class="fs-4 fw-bold">{{ $service->ratingLabel($preEvaluation->goals_fit) }}</span><small class="d-block text-muted">{{ $pct($preEvaluation->goals_fit) }}</small></div></div></div>
    </div>

    <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-transparent fw-bold">الإجابات والمقارنة</div><div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>السؤال</th><th>مسؤول العلاقات</th><th>مسؤول التقييم</th><th>النتيجة</th><th>ملاحظة</th></tr></thead>
            <tbody>@foreach ($preEvaluation->answers as $answer)
                <tr class="{{ $answer->is_match ? '' : 'table-warning' }}">
                    <td>{{ $answer->question_text }}</td>
                    <td>{{ $answer->planner_answer === null ? '—' : ($answer->planner_answer ? 'نعم' : 'لا') }}</td>
                    <td>{{ $answer->evaluator_answer ? 'نعم' : 'لا' }}</td>
                    <td><span class="badge {{ $answer->is_match ? 'bg-success' : 'bg-danger' }}">{{ $answer->is_match ? 'متطابق' : 'غير متطابق' }}</span></td>
                    <td class="small text-muted">{{ $answer->note }}</td>
                </tr>
            @endforeach</tbody>
        </table>
    </div></div>
    @if ($preEvaluation->notes)<div class="card border-0 shadow-sm mb-4"><div class="card-body"><strong>ملاحظات عامة:</strong> {{ $preEvaluation->notes }}</div></div>@endif
    <a class="btn btn-light" href="{{ route('evaluations.pre.index', ['tab' => 'done']) }}">رجوع</a>
</div>
@endsection
