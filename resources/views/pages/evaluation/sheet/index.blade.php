@extends('layouts.app')

@section('title', 'صحيفة تقييم الفروع')

@include('pages.evaluation.sheet._styles')

@php($axisLabels = ['event' => 'تقييم الفعاليات', 'plan' => 'الخطة الشهرية', 'dept' => 'الأقسام المساندة', 'impact' => 'قياس الأثر', 'users' => 'كفاءة أصحاب الحسابات'])
@php($weights = $sheet->config('weights.final'))

@section('content')
<div class="container-fluid py-4 impact-page sheet-page" dir="rtl">

    <section class="card im-hero mb-4">
        <div class="card-body p-4 im-hero-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="opacity-75 small mb-1"><i class="fas fa-table-list me-1" aria-hidden="true"></i> التقييم والمتابعة</div>
                <h1 class="h3 fw-bold mb-1">صحيفة تقييم الفروع</h1>
                <p class="mb-0 opacity-75">درجة كل فرع في <strong>{{ $period['label'] }}</strong> من خمسة محاور: الفعاليات {{ $weights['event'] }}%، الخطة {{ $weights['plan'] }}%، الأقسام {{ $weights['dept'] }}%، الأثر {{ $weights['impact'] }}%، الحسابات {{ $weights['users'] }}%. المحور الذي لا بيانات له يخرج من الحساب ولا يُحسب صفراً.</p>
            </div>
            <div class="text-center bg-white bg-opacity-25 rounded-4 px-4 py-3">
                <div class="small opacity-75">متوسط الفروع</div>
                <div class="display-6 fw-bold">{{ $sheet->formatScore($overview['overall']) }}</div>
                <div class="small opacity-75">{{ $overview['with_data'] }} من {{ count($overview['rows']) }} فروع لها بيانات</div>
            </div>
        </div>
    </section>

    @if (session('success'))
        <div class="alert alert-success" role="status"><i class="fas fa-circle-check me-1" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif

    <div class="card im-panel mb-4"><div class="card-body">
        @include('pages.evaluation.sheet._period_form', ['action' => route('evaluations.sheet.index')])
    </div></div>

    <div class="row g-3 mb-4">
        @foreach ($axisLabels as $axis => $label)
            <div class="col-sm-6 col-xl">
                <div class="card sh-axis"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="fw-bold">{{ $label }}</div>
                        <span class="sh-owner">الوزن {{ $weights[$axis] }}%</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-3">
                        <span class="small text-muted">متوسط الفروع</span>
                        @include('pages.evaluation.sheet._pill', ['score' => $overview['averages'][$axis]])
                    </div>
                    <div class="im-bar mt-2" aria-hidden="true"><span style="width: {{ $overview['averages'][$axis] ?? 0 }}%"></span></div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card im-panel">
        <div class="card-body pb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h5 fw-bold mb-0">الفروع</h2>
            <span class="small text-muted">مرتبة من الأعلى. الألوان: أخضر 85% فأكثر · برتقالي من 60% · أحمر أقل من 60%</span>
        </div>
        <div class="table-responsive mt-3">
            <table class="table im-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">الفرع</th>
                        @foreach ($axisLabels as $axis => $label)<th scope="col" class="text-center">{{ $label }}</th>@endforeach
                        <th scope="col" class="text-center">الدرجة الكلية</th>
                        <th scope="col"><span class="visually-hidden">فتح</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($overview['rows'] as $row)
                        <tr>
                            <th scope="row" class="fw-semibold">{{ $row['branch']->name }}<div class="im-values fw-normal">{{ $row['reviewed'] }} فعالية مقيّمة</div></th>
                            @foreach (array_keys($axisLabels) as $axis)
                                <td class="text-center">@include('pages.evaluation.sheet._pill', ['score' => $row['axes'][$axis]])</td>
                            @endforeach
                            <td class="text-center"><strong>{{ $sheet->formatScore($row['overall']) }}</strong>
                                <div class="im-bar mt-1" aria-hidden="true"><span style="width: {{ $row['overall'] ?? 0 }}%"></span></div></td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('evaluations.sheet.show', ['branch' => $row['branch']->id] + $period['query']) }}">فتح الصحيفة</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <p class="small text-muted mt-3 mb-0"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>هذه الصحيفة إدخال يدوي من قسم المتابعة ومنفصلة عن «التقييم العام للفروع». قياس الأثر يدخل الدرجة الكلية فقط بعد اكتمال الربع.</p>
</div>
@endsection
