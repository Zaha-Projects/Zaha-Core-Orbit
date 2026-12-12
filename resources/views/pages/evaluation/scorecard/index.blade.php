@extends('layouts.app')

@section('title', 'التقييم العام للفروع')

@section('content')
@php($pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%')
<div class="container-fluid py-4" dir="rtl">
    <div class="mb-3">
        <h1 class="h3 fw-bold mb-1"><i class="fas fa-ranking-star me-1" aria-hidden="true"></i> التقييم العام للفروع</h1>
        <p class="text-muted mb-0">مؤشر مركّب من {{ count($indicators) }} مؤشرات موزونة للفعاليات المنفذة في الفترة: <strong>{{ $period['label'] }}</strong>. المؤشر الذي لا تتوفر له بيانات يُستبعد ويُعاد توزيع وزنه.</p>
    </div>
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">@include('pages.evaluation.scorecard._period_form', ['periods' => $periods])</div></div>

    <div class="card border-0 shadow-sm"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-center">
            <thead class="table-light"><tr>
                <th>الترتيب</th><th class="text-start">الفرع</th><th>الفعاليات</th><th>النتيجة</th>
                @foreach ($indicators as $key => $indicator)<th class="small">{{ $indicator['ar'] }}<div class="text-muted fw-normal">{{ $indicator['weight'] }}%</div></th>@endforeach
            </tr></thead>
            <tbody>@foreach ($rows as $row)
                <tr data-branch-row="{{ $row['branch_id'] }}">
                    <td>{{ $row['rank'] ?? '—' }}</td>
                    <td class="text-start"><a href="{{ route('evaluations.scorecard.show', ['branch' => $row['branch_id']] + $period['input']) }}">{{ $row['branch'] }}</a></td>
                    <td>{{ $row['activities_count'] }}</td>
                    <td class="fw-bold fs-5">{{ $pct($row['score']) }}</td>
                    @foreach ($indicators as $key => $indicator)<td>{{ $pct($row['indicators'][$key]['score'] ?? null) }}</td>@endforeach
                </tr>
            @endforeach</tbody>
        </table>
    </div></div>
    <p class="small text-muted mt-2">قياس الأثر يُدخل يدويًا لكل فعالية في التقييم بعد التنفيذ لحين اعتماد صيغته. المكان والفئة الفعلية في مطابقة الخطة يُحسبان من تقييم ما بعد التنفيذ، والتقييمات السابقة لهذا التحديث لا تحتويهما فيُستبعدان منها.</p>
</div>
@endsection
