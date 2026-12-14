@extends('layouts.app')

@section('title', 'التقييم القبلي')

@section('content')
<div class="container-fluid py-4" dir="rtl">
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-1"><i class="fas fa-clipboard-list me-1" aria-hidden="true"></i> التقييم القبلي للفعاليات</h1>
        <p class="text-muted mb-0">قيّم خطة الفعالية المعتمدة قبل تنفيذها: هل الاحتياجات المطلوبة لازمة وتفاصيلها مناسبة؟ تُقارن إجاباتك بما أدخله مسؤول العلاقات.</p>
    </div>
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <form class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="col-md-4"><label class="form-label" for="pre-branch">الفرع</label>
                <select id="pre-branch" name="branch_id" class="form-select"><option value="">كل الفروع</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" {{ (int) $branchId === $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">تصفية</button></div>
        </form>
    </div></div>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link {{ $tab === 'awaiting' ? 'active' : '' }}" href="{{ route('evaluations.pre.index', ['tab' => 'awaiting', 'branch_id' => $branchId]) }}">بانتظار التقييم القبلي <span class="badge bg-warning text-dark">{{ $awaitingCount }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $tab === 'done' ? 'active' : '' }}" href="{{ route('evaluations.pre.index', ['tab' => 'done', 'branch_id' => $branchId]) }}">تم تقييمها <span class="badge bg-success">{{ $doneCount }}</span></a></li>
    </ul>

    <div class="card border-0 shadow-sm"><div class="table-responsive">
        <table class="table align-middle mb-0">
            @if ($tab === 'awaiting')
                <thead><tr><th>الفعالية</th><th>الفرع</th><th>التاريخ المقترح</th><th></th></tr></thead>
                <tbody>@forelse ($rows as $activity)
                    <tr><td><strong>{{ $activity->title }}</strong></td><td>{{ $activity->branch?->name ?? '—' }}</td><td>{{ optional($activity->proposed_date)->format('Y-m-d') }}</td>
                        <td class="text-end">@can('evaluation.pre.submit')<a class="btn btn-sm btn-primary" href="{{ route('evaluations.pre.create', $activity) }}">بدء التقييم القبلي</a>@endcan</td></tr>
                @empty<tr><td colspan="4" class="text-center text-muted py-5">لا توجد فعاليات بانتظار التقييم القبلي.</td></tr>@endforelse</tbody>
            @else
                <thead><tr><th>الفعالية</th><th>الفرع</th><th>نسبة التطابق</th><th>ملاءمة الفئة</th><th>ملاءمة الأهداف</th><th>المقيّم</th><th></th></tr></thead>
                <tbody>@forelse ($rows as $pre)
                    <tr><td><strong>{{ $pre->monthlyActivity?->title ?? '—' }}</strong></td><td>{{ $pre->branch?->name ?? '—' }}</td>
                        <td>{{ $pre->match_percent !== null ? rtrim(rtrim(number_format((float) $pre->match_percent, 2), '0'), '.').'%' : '—' }} <small class="text-muted">({{ $pre->matched_count }}/{{ $pre->questions_count }})</small></td>
                        <td>{{ $service->ratingLabel($pre->target_group_fit) }}</td><td>{{ $service->ratingLabel($pre->goals_fit) }}</td>
                        <td>{{ $pre->evaluator?->name ?? '—' }}<div class="small text-muted">{{ optional($pre->submitted_at)->format('Y-m-d') }}</div></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('evaluations.pre.show', $pre) }}">عرض</a></td></tr>
                @empty<tr><td colspan="7" class="text-center text-muted py-5">لا توجد تقييمات قبلية بعد.</td></tr>@endforelse</tbody>
            @endif
        </table>
    </div></div>
    <div class="mt-3">{{ $rows->links() }}</div>
</div>
@endsection
