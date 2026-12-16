@php($impact = $data['impact'])
<div class="card im-panel"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <h2 class="h5 fw-bold mb-1">قياس الأثر في الفرع</h2>
            <p class="small text-muted mb-0">يُقاس ربعياً لا شهرياً. هذا الشهر ضمن {{ $impact['quarter']['label'] }}، ودرجته تأتي من شاشة «قياس الأثر الربعي».</p>
        </div>
        <div class="text-center"><div class="small text-muted">درجة الربع</div>@include('pages.evaluation.sheet._pill', ['score' => $impact['score']])</div>
    </div>

    <div class="alert {{ $impact['counted'] ? 'alert-success' : 'alert-info' }} mt-3 mb-0" role="note">
        @if ($impact['counted'])
            <i class="fas fa-circle-check me-1" aria-hidden="true"></i> الربع مكتمل، فدرجة الأثر تدخل الدرجة الكلية لهذا الشهر.
        @elseif ($impact['quarter']['state'] === 'upcoming')
            <i class="fas fa-hourglass-start me-1" aria-hidden="true"></i> الربع لم يبدأ بعد، فلا تدخل درجة الأثر الدرجة الكلية.
        @else
            <i class="fas fa-hourglass-half me-1" aria-hidden="true"></i> الربع لم يكتمل بعد (ينتهي في {{ $impact['quarter']['to']->format('d/m/Y') }})، فلا تُجمع درجة الأثر مع درجة الشهر حتى يكتمل.
        @endif
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3">
        <a class="btn btn-outline-primary" href="{{ route('evaluations.impact.index', $impact['quarter']['query']) }}"><i class="fas fa-seedling me-1" aria-hidden="true"></i> فتح قياس الأثر الربعي</a>
        @can('evaluation.impact.manage')
            <a class="btn btn-primary" href="{{ route('evaluations.impact.edit', ['branch' => $branch->id] + $impact['quarter']['query']) }}"><i class="fas fa-pen me-1" aria-hidden="true"></i> إدخال أثر {{ $branch->name }}</a>
        @endcan
    </div>
</div></div>
