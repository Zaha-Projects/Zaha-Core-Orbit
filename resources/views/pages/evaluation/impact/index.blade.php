@extends('layouts.app')

@section('title', 'قياس الأثر الربعي')

@include('pages.evaluation.impact._styles')

@section('content')
@php($canManage = auth()->user()->can('evaluation.impact.manage'))
@php($branchCount = count($matrix['rows']))
<div class="container-fluid py-4 impact-page" dir="rtl">

    <section class="card im-hero mb-4">
        <div class="card-body p-4 im-hero-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="opacity-75 small mb-1"><i class="fas fa-seedling me-1" aria-hidden="true"></i> التقييم والمتابعة</div>
                    <h1 class="h3 fw-bold mb-2">قياس الأثر الربعي</h1>
                    <p class="mb-0 opacity-75">المتحقق مقابل المستهدف لكل فرع في <strong class="text-white">{{ $quarter['label'] }}</strong>. نسبة المؤشر = المتحقق ÷ المستهدف بحد أقصى 100%، ودرجة الفرع متوسط مؤشراته المُدخلة.</p>
                </div>
                <div class="text-center bg-white bg-opacity-25 rounded-4 px-4 py-3">
                    <div class="small opacity-75">متوسط الفروع</div>
                    <div class="display-6 fw-bold" data-impact-overall>{{ $impact->formatScore($matrix['overall']) }}</div>
                    <div class="small opacity-75">{{ $matrix['branches_with_data'] }} من {{ $branchCount }} فروع لها بيانات</div>
                </div>
            </div>
        </div>
    </section>

    @if (session('success'))
        <div class="alert alert-success d-flex gap-2 align-items-center" role="status"><i class="fas fa-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="card im-panel mb-4"><div class="card-body">
        @include('pages.evaluation.impact._quarter_form', ['action' => route('evaluations.impact.index')])
    </div></div>

    @include('pages.evaluation.impact._quarter_state')

    <div class="row g-3 mb-4">
        @foreach ($indicators as $code => $indicator)
            @php($average = $matrix['indicator_averages'][$code])
            <div class="col-sm-6 col-xl-3">
                <div class="card im-stat"><div class="card-body">
                    <div class="d-flex gap-3 align-items-start mb-3">
                        <span class="im-icon"><i class="fas {{ $indicator['icon'] ?? 'fa-chart-line' }}" aria-hidden="true"></i></span>
                        <div class="min-w-0">
                            <span class="im-code">{{ $code }}</span>
                            <div class="fw-bold mt-1">{{ $indicator['ar'] }}</div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small text-muted">متوسط الفروع</span>
                        @include('pages.evaluation.impact._score_pill', ['score' => $average])
                    </div>
                    <div class="im-bar" aria-hidden="true"><span style="width: {{ $average ?? 0 }}%"></span></div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card im-panel">
        <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <h2 class="h5 fw-bold mb-0">الفروع</h2>
            <span class="small text-muted">النسبة الملونة: أخضر 85% فأكثر · برتقالي من 60% · أحمر أقل من 60%</span>
        </div>
        @if ($branchCount === 0)
            <div class="im-empty"><i class="fas fa-building fa-2x mb-2 d-block" aria-hidden="true"></i>لا توجد فروع مسجلة.</div>
        @else
            <div class="table-responsive">
                <table class="table im-table align-middle mb-0">
                    <thead><tr>
                        <th scope="col">الفرع</th>
                        @foreach ($indicators as $code => $indicator)
                            <th scope="col" class="text-center"><span class="im-code">{{ $code }}</span><div class="fw-normal mt-1">{{ $indicator['ar'] }}</div></th>
                        @endforeach
                        <th scope="col" class="text-center" style="min-width:150px">درجة الربع</th>
                        @if ($canManage)<th scope="col" class="text-end"><span class="visually-hidden">إجراءات</span></th>@endif
                    </tr></thead>
                    <tbody>
                        @foreach ($matrix['rows'] as $row)
                            <tr data-impact-branch="{{ $row['branch_id'] }}">
                                <th scope="row" class="fw-semibold">{{ $row['branch'] }}
                                    <div class="small text-muted fw-normal">{{ $row['filled'] }} من {{ count($indicators) }} مؤشرات</div>
                                </th>
                                @foreach ($indicators as $code => $indicator)
                                    @php($measure = $row['measures'][$code])
                                    <td class="text-center">
                                        @include('pages.evaluation.impact._score_pill', ['score' => $measure['score']])
                                        @if ($measure['achieved'] !== null || $measure['target'] !== null)
                                            <div class="im-values" title="المتحقق / المستهدف">{{ $impact->formatValue($measure['achieved'], $code) }} / {{ $impact->formatValue($measure['target'], $code) }}</div>
                                        @endif
                                    </td>
                                @endforeach
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="im-bar flex-grow-1" aria-hidden="true"><span style="width: {{ $row['score'] ?? 0 }}%"></span></div>
                                        @include('pages.evaluation.impact._score_pill', ['score' => $row['score']])
                                    </div>
                                </td>
                                @if ($canManage)
                                    <td class="text-end">
                                        <a class="btn btn-sm {{ $row['has_data'] ? 'btn-outline-primary' : 'btn-primary' }} text-nowrap"
                                           href="{{ route('evaluations.impact.edit', ['branch' => $row['branch_id']] + $quarter['query']) }}"
                                           aria-label="{{ ($row['has_data'] ? 'تعديل' : 'إدخال').' قياس الأثر — '.$row['branch'] }}">
                                            <i class="fas {{ $row['has_data'] ? 'fa-pen' : 'fa-plus' }} me-1" aria-hidden="true"></i>{{ $row['has_data'] ? 'تعديل' : 'إدخال' }}
                                        </a>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <p class="small text-muted mt-3 mb-0"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>المؤشر الذي ينقصه المتحقق أو المستهدف لا يدخل في درجة الفرع. هذه الصفحة منفصلة عن «قياس الأثر» الذي يُدخل لكل فعالية في التقييم بعد التنفيذ، وهو باقٍ كما هو.</p>
</div>
@endsection
