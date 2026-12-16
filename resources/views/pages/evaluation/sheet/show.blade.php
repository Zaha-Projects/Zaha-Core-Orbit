@extends('layouts.app')

@section('title', 'صحيفة التقييم — '.$branch->name)

@include('pages.evaluation.sheet._styles')

@php($tabs = [
    'events' => ['١ · تقييم الفعاليات', $data['axes']['event']],
    'plan' => ['٢ · الخطة الشهرية', $data['axes']['plan']],
    'departments' => ['٣ · الأقسام المساندة', $data['axes']['dept']],
    'impact' => ['٤ · قياس الأثر', $data['impact']['score']],
    'accounts' => ['٥ · كفاءة أصحاب الحسابات', $data['axes']['users']],
    'summary' => ['٦ · الملخص', $data['overall']],
])
@php($here = fn (array $extra = []) => route('evaluations.sheet.show', ['branch' => $branch->id] + $period['query'] + $extra))

@section('content')
<div class="container-fluid py-4 impact-page sheet-page" dir="rtl">

    <nav aria-label="مسار التنقل" class="mb-3">
        <a class="text-decoration-none small" href="{{ route('evaluations.sheet.index', $period['query']) }}"><i class="fas fa-arrow-right me-1" aria-hidden="true"></i> العودة إلى صحيفة تقييم الفروع</a>
    </nav>

    <section class="card im-hero mb-4">
        <div class="card-body p-4 im-hero-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="opacity-75 small mb-1"><i class="fas fa-building me-1" aria-hidden="true"></i> {{ $branch->name }}</div>
                <h1 class="h3 fw-bold mb-1">صحيفة التقييم الشهرية</h1>
                <p class="mb-0 opacity-75">{{ $period['label'] }} · {{ count($data['activities']) }} فعالية منفذة، {{ $data['reviewed'] }} منها مقيّمة</p>
            </div>
            <div class="text-center bg-white bg-opacity-25 rounded-4 px-4 py-3">
                <div class="small opacity-75">الدرجة الكلية</div>
                <div class="display-6 fw-bold">{{ $sheet->formatScore($data['overall']) }}</div>
            </div>
        </div>
    </section>

    @if (session('success'))
        <div class="alert alert-success" role="status"><i class="fas fa-circle-check me-1" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i> لم يُحفظ شيء. راجع الحقول التالية:</div>
            <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card im-panel mb-4"><div class="card-body">
        @include('pages.evaluation.sheet._period_form', ['action' => route('evaluations.sheet.show', $branch), 'tab' => $tab])
    </div></div>

    <nav aria-label="أقسام الصحيفة" class="mb-4">
        <ul class="sh-tabs">
            @foreach ($tabs as $key => [$label, $score])
                <li><a href="{{ $here(['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }} @include('pages.evaluation.sheet._pill', ['score' => $score])</a></li>
            @endforeach
        </ul>
    </nav>

    @if (! $canManage)
        <div class="alert alert-secondary py-2" role="note"><i class="fas fa-eye me-1" aria-hidden="true"></i> عرض فقط — الإدخال لمسؤول التقييم ومدير العلاقات.</div>
    @endif

    @include('pages.evaluation.sheet.tabs.'.$tab)
</div>
@endsection

@include('pages.evaluation.sheet._live_script')
