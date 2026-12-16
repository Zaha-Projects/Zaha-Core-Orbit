@php
    $stored = (array) ($data['sheet']?->departments ?? []);
    $scores = $data['department_scores'];
    $levels = $sheet->scale('level');
@endphp
<form method="POST" action="{{ route('evaluations.sheet.update', ['branch' => $branch->id, 'section' => 'departments']) }}" data-sheet-form="rows" novalidate>
    @csrf
    @method('PUT')
    <input type="hidden" name="year" value="{{ $period['year'] }}">
    <input type="hidden" name="month" value="{{ $period['month'] }}">

    <div class="card im-panel"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-1">تقييم الأقسام المسؤولة عن احتياجات التنفيذ</h2>
                <p class="small text-muted mb-0">كل ملف يُقيَّم على معاييره بأربعة مستويات: ممتاز 100% · جيد 75% · مقبول 50% · ضعيف 0%. درجة الملف متوسط معاييره، ودرجة المحور متوسط الملفات المقيّمة.</p>
            </div>
            <div class="text-center"><div class="small text-muted">درجة المحور</div>@include('pages.evaluation.sheet._pill', ['score' => $scores['dept'], 'live' => 'total'])</div>
        </div>

        <fieldset {{ $canManage ? '' : 'disabled' }}>
            @foreach ($sheet->config('departments') as $code => $file)
                <div class="sh-sub" data-group><div class="d-flex flex-wrap align-items-end gap-3" data-row>
                    <div class="flex-grow-1" style="min-width:220px">
                        <div class="sh-tag">{{ $file['dept'] }}</div>
                        <div class="small text-muted">{{ $file['file'] }}</div>
                    </div>
                    @foreach ($file['criteria'] as $index => $criterion)
                        <div style="width:200px">
                            <label class="form-label small fw-semibold" for="f-departments-{{ $code }}-{{ $index }}">{{ $criterion }}</label>
                            @include('pages.evaluation.sheet._select', [
                                'name' => "departments[$code][$index]", 'key' => "departments.$code.$index",
                                'options' => $levels, 'stored' => $stored[$code][$index] ?? null, 'label' => $file['file'].' — '.$criterion,
                            ])
                        </div>
                    @endforeach
                    <div class="ms-auto">@include('pages.evaluation.sheet._pill', ['score' => $scores['files'][$code], 'live' => 'row'])</div>
                </div></div>
            @endforeach
        </fieldset>
    </div></div>

    @include('pages.evaluation.sheet._last_update', ['model' => $data['sheet']])
    @if ($canManage)
        @include('pages.evaluation.sheet._savebar', ['note' => 'الملف الذي لا يُقيَّم أي من معاييره يخرج من الحساب.', 'cancel' => $here(['tab' => 'departments'])])
    @endif
</form>
