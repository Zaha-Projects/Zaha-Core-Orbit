@extends('layouts.app')

@section('title', 'التقييم العام — '.$row['branch'])

@section('content')
@php($pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%')
<div class="container-fluid py-4" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">{{ $row['branch'] }}</h1>
            <p class="text-muted mb-0">{{ $period['label'] }} · {{ $row['activities_count'] }} فعالية منفذة · الترتيب {{ $row['rank'] ?? '—' }}</p>
        </div>
        <div class="text-center border rounded-3 px-4 py-2"><small class="text-muted d-block">النتيجة العامة</small><span class="fs-2 fw-bold" data-branch-score>{{ $pct($row['score']) }}</span></div>
    </div>

    <div class="row g-3">
        @foreach ($indicators as $key => $indicator)
            @php($data = $row['indicators'][$key] ?? ['score' => null, 'note' => null, 'parts' => []])
            <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                <div class="d-flex justify-content-between"><strong>{{ $indicator['ar'] }} <span class="text-muted fw-normal">({{ $indicator['weight'] }}%)</span></strong><span class="fs-5 fw-bold">{{ $pct($data['score']) }}</span></div>
                @if ($data['note'])<div class="small text-muted mt-1">{{ $data['note'] }}</div>@endif
                @if (! empty($data['parts']))
                    <table class="table table-sm mt-2 mb-0"><tbody>@foreach ($data['parts'] as $part)
                        <tr><td>{{ $part['label'] }} <span class="text-muted">({{ $part['weight'] }})</span></td><td class="text-end">{{ $pct($part['score']) }}@if (isset($part['raw']) && $part['raw'] !== null) <small class="text-muted">(متوسط {{ $pct($part['raw']) }})</small>@endif</td><td class="text-end small text-muted">{{ $part['count'] ?? 0 }} فعالية</td></tr>
                    @endforeach</tbody></table>
                @endif
            </div></div></div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm mt-4"><div class="card-header bg-transparent fw-bold">الفعاليات المحتسبة</div><div class="table-responsive">
        <table class="table align-middle mb-0"><thead><tr><th>الفعالية</th><th>التاريخ</th><th>الحضور</th><th>الرضا</th><th>تقييم ما بعد التنفيذ</th></tr></thead>
            <tbody>@forelse ($activities as $activity)
                <tr><td>{{ $activity->title }}</td><td>{{ optional($activity->actual_date ?? $activity->proposed_date)->format('Y-m-d') }}</td><td>{{ $activity->actual_attendance ?? '—' }}</td><td>{{ $pct($activity->activityEvaluation?->satisfaction_percent) }}</td><td>{{ $activity->activityEvaluation ? $pct((float) $activity->activityEvaluation->normalized_score * 10) : '—' }}</td></tr>
            @empty<tr><td colspan="5" class="text-center text-muted py-4">لا توجد فعاليات منفذة في الفترة.</td></tr>@endforelse</tbody>
        </table>
    </div></div>
    <a class="btn btn-light mt-3" href="{{ route('evaluations.scorecard.index', $period['input']) }}">رجوع للترتيب</a>
</div>
@endsection
