@extends('layouts.app')

@section('title', 'تقييم الفعالية — '.$activity->title)

@include('pages.evaluation.sheet._styles')

@php
    $needs = (array) ($review?->needs ?? []);
    $satisfaction = (array) ($review?->satisfaction ?? []);
    $w = $sheet->config('weights.event');
    $hasOld = session()->hasOldInput();
    $back = route('evaluations.sheet.show', ['branch' => $activity->branch_id] + $period['query'] + ['tab' => 'events']);
    $channels = $sheet->config('channels');
    $storedChannel = old('needs.media.chan', $needs['media']['chan'] ?? null);
    $date = $activity->actual_date ?? $activity->proposed_date;
@endphp

@section('content')
<div class="container-fluid py-4 impact-page sheet-page" dir="rtl">

    <nav aria-label="مسار التنقل" class="mb-3">
        <a class="text-decoration-none small" href="{{ $back }}"><i class="fas fa-arrow-right me-1" aria-hidden="true"></i> العودة إلى صحيفة {{ $activity->branch?->name }} — {{ $period['label'] }}</a>
    </nav>

    <section class="card im-hero mb-4">
        <div class="card-body p-4 im-hero-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="opacity-75 small mb-1"><i class="fas fa-building me-1" aria-hidden="true"></i> {{ $activity->branch?->name }}</div>
                <h1 class="h3 fw-bold mb-1">{{ $activity->title }}</h1>
                <p class="mb-0 opacity-75">تاريخ التنفيذ {{ optional($date)->format('d/m/Y') ?? '—' }} · {{ $activity->agenda_event_id ? 'ضمن الأجندة السنوية (إلزامية)' : 'مقترحة من الفرع' }}</p>
            </div>
            <div class="text-center bg-white bg-opacity-25 rounded-4 px-4 py-3">
                <div class="small opacity-75">درجة الفعالية</div>
                <div class="display-6 fw-bold" data-live-host>@include('pages.evaluation.sheet._pill', ['score' => $scores['event'], 'live' => 'total'])</div>
            </div>
        </div>
    </section>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i> لم يُحفظ شيء. راجع الحقول التالية:</div>
            <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if (! $canManage)
        <div class="alert alert-secondary py-2" role="note"><i class="fas fa-eye me-1" aria-hidden="true"></i> عرض فقط — الإدخال لمسؤول التقييم ومدير العلاقات.</div>
    @endif

    <form method="POST" action="{{ route('evaluations.sheet.events.update', $activity) }}" data-sheet-form="event" data-weights='@json($w)' novalidate>
        @csrf
        @method('PUT')
        <fieldset {{ $canManage ? '' : 'disabled' }}>

        {{-- 1/a needs --}}
        <div class="card im-panel mb-4">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-start gap-3 pb-0">
                <div>
                    <h2 class="h5 fw-bold mb-1">١/أ · احتياجات التنفيذ التي طلبها رئيس الفرع <span class="sh-owner">الوزن {{ $w['needs'] }}%</span></h2>
                    <p class="small text-muted mb-0">علّم الاحتياجات التي طُلبت فقط. كل احتياج يُقيَّم مرتين: عند التخطيط «هل كان بحاجة فعلاً ومناسباً؟» وبعد التنفيذ «هل تأكدت الحاجة؟». الاحتياج غير المطلوب يخرج من الحساب.</p>
                </div>
                @include('pages.evaluation.sheet._pill', ['score' => $scores['needs'], 'live' => 'needs'])
            </div>
            <div class="table-responsive mt-3">
                <table class="table im-table align-middle mb-0">
                    <thead><tr>
                        <th scope="col" style="width:60px">طُلب</th><th scope="col">الاحتياج</th><th scope="col">عند التخطيط</th>
                        <th scope="col">بعد التنفيذ</th><th scope="col" class="text-center">النسبة</th><th scope="col">الجهة المسؤولة</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($sheet->config('needs') as $code => $need)
                            @php
                                $stored = (array) ($needs[$code] ?? []);
                                $requested = $hasOld ? (bool) old("needs.$code.req") : ! empty($stored['req']);
                            @endphp
                            <tr data-need="{{ $code }}" class="{{ $requested ? '' : 'sh-off' }}">
                                <td>
                                    <input type="hidden" name="needs[{{ $code }}][req]" value="0">
                                    <input class="form-check-input" type="checkbox" id="need-{{ $code }}" name="needs[{{ $code }}][req]" value="1" data-req {{ $requested ? 'checked' : '' }}
                                           style="width:1.4rem;height:1.4rem">
                                </td>
                                <td><label class="fw-semibold mb-0" for="need-{{ $code }}">{{ $need['ar'] }}</label></td>
                                <td>@include('pages.evaluation.sheet._select', [
                                    'name' => "needs[$code][plan]", 'key' => "needs.$code.plan", 'options' => $sheet->scale($sheet->needPlanScale($code)),
                                    'stored' => $stored['plan'] ?? null, 'label' => $need['ar'].' — عند التخطيط', 'attr' => 'data-plan',
                                ])</td>
                                <td>
                                    @if ($code === 'vol')
                                        <span class="sh-owner">يُحسب من حقول المتطوعين أدناه</span>
                                    @else
                                        @include('pages.evaluation.sheet._select', [
                                            'name' => "needs[$code][exec]", 'key' => "needs.$code.exec", 'options' => $sheet->scale('exec'),
                                            'stored' => $stored['exec'] ?? null, 'label' => $need['ar'].' — بعد التنفيذ', 'attr' => 'data-exec',
                                        ])
                                    @endif
                                </td>
                                <td class="text-center">@include('pages.evaluation.sheet._pill', ['score' => $scores['rows'][$code], 'live' => 'need-'.$code])</td>
                                <td>
                                    @if ($code === 'media')
                                        <span class="sh-owner" data-media-owner>{{ $channels[$storedChannel]['owner'] ?? '—' }}</span>
                                    @else
                                        <span class="sh-owner">{{ $need['owner'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="card-body">
                @php($vol = (array) ($needs['vol'] ?? []))
                <div class="sh-sub" data-extra="vol" @if (! ($hasOld ? old('needs.vol.req') : ! empty($vol['req']))) hidden @endif>
                    <div class="sh-tag mb-2">المتطوعون</div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="f-needs-vol-src">مصدر التزويد</label>
                            @include('pages.evaluation.sheet._select', ['name' => 'needs[vol][src]', 'key' => 'needs.vol.src', 'options' => $sheet->scale('source'), 'stored' => $vol['src'] ?? null, 'label' => 'مصدر التزويد', 'attr' => 'data-vol=src', 'placeholder' => '— لم يُحدَّد —'])
                        </div>
                        @foreach (['need' => 'العدد المطلوب', 'given' => 'العدد المزوَّد'] as $field => $label)
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-semibold" for="vol-{{ $field }}">{{ $label }}</label>
                                <input id="vol-{{ $field }}" type="number" min="0" max="9999" step="1" dir="ltr" inputmode="numeric"
                                       name="needs[vol][{{ $field }}]" value="{{ old("needs.vol.$field", $vol[$field] ?? null) }}" data-vol="{{ $field }}"
                                       class="form-control form-control-sm text-center @error("needs.vol.$field") is-invalid @enderror">
                                @error("needs.vol.$field")<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="f-needs-vol-fit">الملاءمة للأعمار والمحتوى</label>
                            @include('pages.evaluation.sheet._select', ['name' => 'needs[vol][fit]', 'key' => 'needs.vol.fit', 'options' => $sheet->scale('fit'), 'stored' => $vol['fit'] ?? null, 'label' => 'ملاءمة المتطوعين', 'attr' => 'data-vol=fit'])
                        </div>
                    </div>
                    <div class="small text-muted mt-2">بعد التنفيذ = متوسط نسبة التزويد (المزوَّد ÷ المطلوب) والملاءمة. عند التخطيط = متوسط التقييم ومصدر التزويد.</div>
                </div>

                @php($media = (array) ($needs['media'] ?? []))
                <div class="sh-sub" data-extra="media" @if (! ($hasOld ? old('needs.media.req') : ! empty($media['req']))) hidden @endif>
                    <div class="sh-tag mb-2">التغطية الإعلامية</div>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold" for="media-chan">الوسيلة المختارة</label>
                            <select id="media-chan" name="needs[media][chan]" class="form-select form-select-sm @error('needs.media.chan') is-invalid @enderror" data-chan>
                                <option value="" data-owner="">— لم تُحدَّد —</option>
                                @foreach ($channels as $value => $channel)
                                    <option value="{{ $value }}" data-owner="{{ $channel['owner'] }}" {{ $sheet->selected($storedChannel, $value) ? 'selected' : '' }}>{{ $channel['ar'] }}</option>
                                @endforeach
                            </select>
                            @error('needs.media.chan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <div class="small fw-semibold mb-1">مسؤولية التنفيذ</div>
                            <span class="sh-owner fs-6" data-media-owner>{{ $channels[$storedChannel]['owner'] ?? '—' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            {{-- 1/b place --}}
            <div class="col-lg-6">
                <div class="card im-panel h-100"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <h2 class="h5 fw-bold mb-0">١/ب · مكان الفعالية <span class="sh-owner">الوزن {{ $w['place'] }}%</span></h2>
                        @include('pages.evaluation.sheet._pill', ['score' => $scores['place'], 'live' => 'place'])
                    </div>
                    <label class="form-label small fw-semibold" for="f-place">هل المكان مناسب للفعالية؟</label>
                    @include('pages.evaluation.sheet._select', ['name' => 'place', 'key' => 'place', 'options' => $sheet->scale('place'), 'stored' => $review?->place, 'label' => 'هل المكان مناسب للفعالية؟', 'attr' => 'data-place', 'small' => false])
                    <label class="form-label small fw-semibold mt-3" for="place-reason">سبب عدم المناسبة <span class="text-muted fw-normal">(يظهر في التقرير)</span></label>
                    <textarea id="place-reason" name="place_reason" rows="2" maxlength="500" class="form-control @error('place_reason') is-invalid @enderror">{{ old('place_reason', $review?->place_reason) }}</textarea>
                    @error('place_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div></div>
            </div>

            {{-- 1/c satisfaction --}}
            <div class="col-lg-6">
                <div class="card im-panel h-100"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <h2 class="h5 fw-bold mb-0">١/ج · رضى المستفيدين عن الفعالية <span class="sh-owner">الوزن {{ $w['sat'] }}%</span></h2>
                        @include('pages.evaluation.sheet._pill', ['score' => $scores['sat'], 'live' => 'sat'])
                    </div>
                    <p class="small text-muted">ثلاثة أطراف، كلٌّ على أربعة مستويات: ممتاز 100% · جيد 75% · مقبول 50% · ضعيف 0%.</p>
                    @if ($recordedSatisfaction !== null)
                        <div class="sh-hint small mb-3"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>نسبة الرضا المسجّلة في تقييم ما بعد التنفيذ لهذه الفعالية: <strong>{{ $sheet->formatScore((float) $recordedSatisfaction) }}</strong>. للاسترشاد فقط، ولا تُنقل تلقائياً.</div>
                    @endif
                    <div class="row g-3">
                        @foreach ($sheet->config('satisfaction') as $code => $label)
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold" for="f-satisfaction-{{ $code }}">{{ $label }}</label>
                                @include('pages.evaluation.sheet._select', ['name' => "satisfaction[$code]", 'key' => "satisfaction.$code", 'options' => $sheet->scale('level'), 'stored' => $satisfaction[$code] ?? null, 'label' => $label, 'attr' => 'data-sat'])
                            </div>
                        @endforeach
                    </div>
                </div></div>
            </div>
        </div>
        </fieldset>

        @include('pages.evaluation.sheet._last_update', ['model' => $review])
        @if ($canManage)
            @include('pages.evaluation.sheet._savebar', ['note' => 'درجة الفعالية = متوسط موزون للأجزاء المقيّمة فقط؛ الجزء الفارغ يخرج من الحساب.', 'cancel' => $back])
        @endif
    </form>
</div>
@endsection

@include('pages.evaluation.sheet._live_script')
