@extends('layouts.app')

@section('title', 'التقييم القبلي — '.$activity->title)

@section('content')
@php
    $yesNo = function (string $name, $selected, string $id) {
        $selected = $selected === null ? null : (string) (int) filter_var($selected, FILTER_VALIDATE_BOOLEAN);
        $html = '';
        foreach (['1' => 'نعم', '0' => 'لا'] as $value => $label) {
            $html .= '<div class="form-check form-check-inline"><input class="form-check-input" type="radio" required name="'.e($name).'" id="'.e($id.'-'.$value).'" value="'.$value.'" '.($selected === $value ? 'checked' : '').'><label class="form-check-label" for="'.e($id.'-'.$value).'">'.$label.'</label></div>';
        }
        return $html;
    };
@endphp
<div class="container-fluid py-4" dir="rtl">
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-1">التقييم القبلي: {{ $activity->title }}</h1>
        <p class="text-muted mb-0">{{ $activity->branch?->name }} · {{ optional($activity->proposed_date)->format('Y-m-d') }}</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><strong>يرجى مراجعة الحقول التالية:</strong><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-transparent fw-bold">بيانات التخطيط</div><div class="card-body row g-3">
        <div class="col-md-3"><small class="text-muted d-block">الحضور المتوقع</small>{{ $activity->expected_attendance_from ?? '—' }} – {{ $activity->expected_attendance_to ?? $activity->expected_attendance ?? '—' }}</div>
        <div class="col-md-3"><small class="text-muted d-block">مناسبة وطنية أو عالمية</small>{{ $activity->is_national_occasion ? 'نعم' : 'لا' }}</div>
        <div class="col-md-6"><small class="text-muted d-block">أهداف الفعالية</small>{{ $activity->eventGoals->map(fn ($g) => $g->name.($g->pivot->custom_text ? ' ('.$g->pivot->custom_text.')' : ''))->join('، ') ?: '—' }}</div>
        <div class="col-md-6"><small class="text-muted d-block">الفئات المستهدفة</small>{{ $activity->targetGroups->pluck('name')->join('، ') ?: '—' }}</div>
        <div class="col-md-6"><small class="text-muted d-block">الوصف</small>{{ $activity->description ?: '—' }}</div>
    </div></div>

    <form method="POST" action="{{ route('evaluations.pre.store', $activity) }}">
        @csrf
        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-transparent">
            <h2 class="h5 fw-bold mb-1">احتياجات التنفيذ</h2>
            <p class="small text-muted mb-0">أجب عن «هل الفعالية بحاجة؟» لكل احتياج، حتى التي لم يطلبها الفرع. أسئلة التفاصيل تظهر للاحتياجات المطلوبة فقط.</p>
        </div><div class="card-body">
            @foreach ($needs as $code => $need)
                <div class="border rounded-3 p-3 mb-3 {{ $need['selected'] ? 'border-primary' : '' }}">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <strong>{{ $need['name'] }}</strong>
                        <span class="badge {{ $need['selected'] ? 'bg-primary' : 'bg-secondary' }}">{{ $need['selected'] ? 'طلبه الفرع' : 'لم يطلبه الفرع' }}</span>
                    </div>
                    @if ($need['selected'] && $need['context'] !== [])
                        <div class="small text-muted mt-1">@foreach ($need['context'] as $label => $value)<span class="me-3">{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</div>
                    @endif
                    <div class="mt-2 d-flex flex-wrap align-items-center gap-3">
                        <span>هل الفعالية بحاجة إليه؟</span>
                        {!! $yesNo("needed[$code]", old("needed.$code"), "needed-$code") !!}
                        @error("needed.$code")<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>
                    @if ($need['selected'])
                        @foreach ($need['questions'] as $question)
                            <div class="mt-2 d-flex flex-wrap align-items-center gap-3">
                                <span>{{ $question['name'] }}</span>
                                {!! $yesNo("detail[{$question['id']}]", old("detail.{$question['id']}"), "detail-{$question['id']}") !!}
                                @error("detail.{$question['id']}")<span class="text-danger small">{{ $message }}</span>@enderror
                            </div>
                        @endforeach
                    @endif
                    <input type="text" maxlength="1000" class="form-control form-control-sm mt-2" name="need_notes[{{ $code }}]" value="{{ old("need_notes.$code") }}" placeholder="ملاحظة (اختياري)">
                </div>
            @endforeach
        </div></div>

        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-transparent fw-bold">الملاءمة</div><div class="card-body row g-3">
            @foreach (['target_group_fit' => 'ملاءمة الفئة المستهدفة للمحتوى', 'goals_fit' => 'ملاءمة الفعالية لأهداف المركز'] as $field => $label)
                <div class="col-md-6">
                    <label class="form-label" for="{{ $field }}">{{ $label }} <span class="text-danger">*</span></label>
                    <select id="{{ $field }}" name="{{ $field }}" class="form-select @error($field) is-invalid @enderror" required>
                        <option value="">اختر</option>
                        @foreach ($ratingScale as $key => $rating)<option value="{{ $key }}" {{ old($field) === $key ? 'selected' : '' }}>{{ $rating['ar'] }} ({{ $rating['score'] }}%)</option>@endforeach
                    </select>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="col-12"><label class="form-label" for="pre-notes">ملاحظات عامة</label><textarea id="pre-notes" name="notes" rows="3" class="form-control">{{ old('notes') }}</textarea></div>
        </div></div>

        <div class="d-flex justify-content-between">
            <a class="btn btn-light" href="{{ route('evaluations.pre.index') }}">رجوع</a>
            <button class="btn btn-primary btn-lg px-5" type="submit">اعتماد التقييم القبلي</button>
        </div>
    </form>
</div>
@endsection
