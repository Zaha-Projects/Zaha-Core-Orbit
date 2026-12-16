@extends('layouts.app')

@section('title', 'إدخال قياس الأثر — '.$branch->name)

@include('pages.evaluation.impact._styles')

@section('content')
<div class="container-fluid py-4 impact-page" dir="rtl">

    <nav aria-label="مسار التنقل" class="mb-3">
        <a class="text-decoration-none small" href="{{ route('evaluations.impact.index', $quarter['query']) }}"><i class="fas fa-arrow-right me-1" aria-hidden="true"></i> العودة إلى قياس الأثر الربعي</a>
    </nav>

    <section class="card im-hero mb-4">
        <div class="card-body p-4 im-hero-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="opacity-75 small mb-1"><i class="fas fa-building me-1" aria-hidden="true"></i> {{ $branch->name }}</div>
                <h1 class="h3 fw-bold mb-1">إدخال قياس الأثر</h1>
                <p class="mb-0 opacity-75">{{ $quarter['label'] }} · من {{ $quarter['from']->format('d/m/Y') }} إلى {{ $quarter['to']->format('d/m/Y') }}</p>
            </div>
            <div class="text-center bg-white bg-opacity-25 rounded-4 px-4 py-3">
                <div class="small opacity-75">درجة الربع</div>
                <div class="display-6 fw-bold" data-impact-total>{{ $impact->formatScore($summary['score']) }}</div>
            </div>
        </div>
    </section>

    <div class="card im-panel mb-4"><div class="card-body">
        @include('pages.evaluation.impact._quarter_form', ['action' => route('evaluations.impact.edit', $branch)])
    </div></div>

    @include('pages.evaluation.impact._quarter_state')

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i> لم يُحفظ شيء. راجع الحقول التالية:</div>
            <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('evaluations.impact.update', $branch) }}" data-impact-form novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="year" value="{{ $quarter['year'] }}">
        <input type="hidden" name="quarter" value="{{ $quarter['quarter'] }}">

        <div class="row g-3 mb-4">
            @foreach ($indicators as $code => $indicator)
                @php($measure = $summary['measures'][$code])
                @php($unit = $impact->unit($code))
                @php($key = "measures.$code")
                <div class="col-xl-6">
                    <fieldset class="card im-measure h-100" data-impact-measure="{{ $code }}">
                        <div class="card-body">
                            <legend class="d-flex gap-3 align-items-start mb-3 float-none w-auto p-0 fs-6">
                                <span class="im-icon"><i class="fas {{ $indicator['icon'] ?? 'fa-chart-line' }}" aria-hidden="true"></i></span>
                                <span class="flex-grow-1">
                                    <span class="im-code">{{ $code }}</span>
                                    <span class="d-block fw-bold mt-1">{{ $indicator['ar'] }}</span>
                                    <span class="d-block small text-muted fw-normal">{{ $indicator['hint'] ?? '' }}</span>
                                </span>
                                @include('pages.evaluation.impact._score_pill', ['score' => $measure['score'], 'live' => $code])
                            </legend>

                            <div class="row g-3">
                                @foreach (['achieved' => 'المتحقق', 'target' => 'المستهدف'] as $name => $label)
                                    @php($id = 'impact-'.$code.'-'.$name)
                                    <div class="col-sm-6">
                                        <label class="form-label small fw-semibold" for="{{ $id }}">{{ $label }}</label>
                                        <div class="input-group has-validation">
                                            <input id="{{ $id }}" type="number" inputmode="decimal" dir="ltr"
                                                   name="measures[{{ $code }}][{{ $name }}]"
                                                   value="{{ old($key.'.'.$name, $impact->inputValue($measure[$name])) }}"
                                                   min="{{ $name === 'target' ? $unit['step'] : 0 }}" max="{{ $unit['max'] }}" step="{{ $unit['step'] }}"
                                                   class="form-control text-center @error($key.'.'.$name) is-invalid @enderror"
                                                   data-impact-input="{{ $name }}"
                                                   @error($key.'.'.$name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
                                            <span class="input-group-text">{{ $unit['ar'] }}</span>
                                            @error($key.'.'.$name)<div id="{{ $id }}-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="im-bar mt-3" aria-hidden="true"><span data-impact-bar style="width: {{ $measure['score'] ?? 0 }}%"></span></div>

                            <div class="mt-3">
                                <label class="form-label small fw-semibold" for="impact-{{ $code }}-notes">ملاحظات <span class="text-muted fw-normal">(اختياري)</span></label>
                                <textarea id="impact-{{ $code }}-notes" name="measures[{{ $code }}][notes]" rows="2" maxlength="1000"
                                          class="form-control @error($key.'.notes') is-invalid @enderror"
                                          placeholder="مصدر الرقم أو أي توضيح">{{ old($key.'.notes', $measure['notes']) }}</textarea>
                                @error($key.'.notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            @if ($measure['updated_at'])
                                <div class="small text-muted mt-2"><i class="fas fa-clock-rotate-left me-1" aria-hidden="true"></i>آخر تعديل {{ $measure['updated_at']->format('d/m/Y H:i') }}@if ($measure['updated_by']) — {{ $measure['updated_by'] }}@endif</div>
                            @endif
                        </div>
                    </fieldset>
                </div>
            @endforeach
        </div>

        <div class="im-savebar p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-muted"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>المؤشر الذي يُترك فارغًا بالكامل يُحذف من هذا الربع. النسبة لا تتجاوز 100% حتى لو زاد المتحقق على المستهدف.</div>
            <div class="d-flex gap-2">
                <a class="btn btn-outline-secondary" href="{{ route('evaluations.impact.index', $quarter['query']) }}">إلغاء</a>
                <button type="submit" class="btn btn-primary px-4" data-impact-submit><i class="fas fa-floppy-disk me-1" aria-hidden="true"></i> حفظ</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.querySelector('[data-impact-form]');
    if (!form) return;
    var total = document.querySelector('[data-impact-total]');
    var tones = ['im-good', 'im-warn', 'im-bad', 'im-none'];
    var dirty = false;

    // Same rules as ImpactMeasureService::score / formatScore / tone.
    function score(achieved, target) {
        if (achieved === '' || target === '') return null;
        var a = parseFloat(achieved), t = parseFloat(target);
        if (!isFinite(a) || !isFinite(t) || t <= 0) return null;
        return Math.min(a / t, 1) * 100;
    }
    function format(value) { return value === null ? '—' : (Math.round(value * 10) / 10) + '%'; }
    function tone(value) { return value === null ? 'im-none' : value >= 85 ? 'im-good' : value >= 60 ? 'im-warn' : 'im-bad'; }
    function paint(pill, value) {
        pill.classList.remove.apply(pill.classList, tones);
        pill.classList.add(tone(value));
        pill.textContent = format(value);
    }

    function refresh() {
        var scores = [];
        form.querySelectorAll('[data-impact-measure]').forEach(function (card) {
            var value = score(card.querySelector('[data-impact-input=achieved]').value, card.querySelector('[data-impact-input=target]').value);
            paint(card.querySelector('[data-impact-pill]'), value);
            card.querySelector('[data-impact-bar]').style.width = (value === null ? 0 : value) + '%';
            if (value !== null) scores.push(value);
        });
        total.textContent = format(scores.length ? scores.reduce(function (s, v) { return s + v; }, 0) / scores.length : null);
    }

    form.addEventListener('input', function () { dirty = true; refresh(); });
    window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    form.addEventListener('submit', function () {
        dirty = false;
        var button = form.querySelector('[data-impact-submit]');
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> جارٍ الحفظ…';
    });
    refresh();
})();
</script>
@endpush
