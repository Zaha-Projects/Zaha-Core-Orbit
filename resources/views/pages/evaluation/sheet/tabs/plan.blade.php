@php
    $plan = (array) ($data['sheet']?->plan ?? []);
    $scores = $data['plan_scores'];
    $w = $sheet->config('weights.plan');
    $field = fn (string $name, string $label, $step, int $max) => [
        'field' => $name, 'label' => $label, 'step' => $step, 'max' => $max,
        'value' => old('plan.'.$name, $plan[$name] ?? null), 'hint' => $data['hints'][$name] ?? null,
    ];
    $parts = [
        ['inno', '١ · الإبداع والابتكار', 'عدد الفعاليات خارج الأجندة، وأعلى تقييم نالته إحداها. إذا لم توجد فعاليات خارج الأجندة فالدرجة صفر.',
            [$field('outcount', 'عدد الفعاليات خارج الأجندة', 1, 999), $field('outtop', 'أعلى تقييم نالته إحداها %', '0.01', 100)]],
        ['match', '٢ · مطابقة الخطة للأجندة', 'المأخوذ من الأجندة ÷ الحد الإلزامي، بحد أقصى 100%.',
            [$field('taken', 'المأخوذ من الأجندة', 1, 999), $field('required', 'الحد الإلزامي', 1, 999)]],
        ['scope', '٣ · شمولية الخطة', 'فئات المستفيدين المغطاة ÷ الفئات المستهدفة، بحد أقصى 100%.',
            [$field('covered', 'فئات المستفيدين المغطاة', 1, 999), $field('target', 'الفئات المستهدفة', 1, 999)]],
    ];
@endphp
<form method="POST" action="{{ route('evaluations.sheet.update', ['branch' => $branch->id, 'section' => 'plan']) }}"
      data-sheet-form="plan" data-weights='@json($w)' data-sync="{{ $scores['sync'] }}" novalidate>
    @csrf
    @method('PUT')
    <input type="hidden" name="year" value="{{ $period['year'] }}">
    <input type="hidden" name="month" value="{{ $period['month'] }}">

    <div class="card im-panel"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-1">تقييم الخطة الشهرية للفرع</h2>
                <p class="small text-muted mb-0">يُقيَّم الفرع على خطته ككل. الأوزان: الإبداع {{ $w['inno'] }}% · مطابقة الأجندة {{ $w['match'] }}% · الشمولية {{ $w['scope'] }}% · المزامنة {{ $w['sync'] }}%.</p>
            </div>
            <div class="text-center"><div class="small text-muted">درجة الخطة</div>@include('pages.evaluation.sheet._pill', ['score' => $scores['plan'], 'live' => 'total'])</div>
        </div>

        <fieldset {{ $canManage ? '' : 'disabled' }}>
            @foreach ($parts as [$part, $title, $help, $fields])
                <div class="sh-sub d-flex flex-wrap align-items-end gap-3">
                    <div class="flex-grow-1" style="min-width:220px">
                        <div class="sh-tag">{{ $title }}</div>
                        <div class="small text-muted">{{ $help }}</div>
                    </div>
                    @foreach ($fields as $f)
                        <div style="width:190px">
                            <label class="form-label small fw-semibold" for="plan-{{ $f['field'] }}">{{ $f['label'] }}</label>
                            <input id="plan-{{ $f['field'] }}" type="number" inputmode="decimal" dir="ltr" min="0"
                                   step="{{ $f['step'] }}" max="{{ $f['max'] }}"
                                   name="plan[{{ $f['field'] }}]" value="{{ $f['value'] }}" data-plan-field="{{ $f['field'] }}"
                                   class="form-control text-center @error('plan.'.$f['field']) is-invalid @enderror">
                            @error('plan.'.$f['field'])<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @if ($f['hint'] !== null && $canManage)
                                <div class="sh-hint mt-1">من النظام: {{ $f['hint'] }} <button type="button" class="btn btn-link" data-fill="{{ $f['field'] }}" data-value="{{ $f['hint'] }}">استخدم</button></div>
                            @endif
                        </div>
                    @endforeach
                    <div class="ms-auto">@include('pages.evaluation.sheet._pill', ['score' => $scores[$part], 'live' => $part])</div>
                </div>
            @endforeach
        </fieldset>

        <div class="sh-sub">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div>
                    <div class="sh-tag">٤ · مزامنة التنفيذ الفعلي مع الأجندة السنوية</div>
                    <div class="small text-muted">تُحسب تلقائياً من تاريخ الأجندة وتاريخ التنفيذ بأيام العمل، دون الجمعة والسبت: ±3 أيام = 100% · ±5 = 75% · ±7 = 50% · أكثر = 0%.</div>
                </div>
                @include('pages.evaluation.sheet._pill', ['score' => $scores['sync'], 'live' => 'sync'])
            </div>
            @if (empty($data['sync_rows']))
                <div class="small text-muted">لا توجد فعاليات منفذة من الأجندة في هذا الشهر، فالمزامنة تخرج من الحساب.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm im-table align-middle mb-0">
                        <thead><tr><th scope="col">الفعالية</th><th scope="col">تاريخ الأجندة</th><th scope="col">تاريخ التنفيذ</th><th scope="col" class="text-center">فرق أيام العمل</th><th scope="col" class="text-center">النسبة</th></tr></thead>
                        <tbody>
                            @foreach ($data['sync_rows'] as $row)
                                <tr>
                                    <td>{{ $row['title'] }}</td>
                                    <td class="text-nowrap">{{ $row['agenda_date']->format('d/m/Y') }}</td>
                                    <td class="text-nowrap">{{ $row['executed_date']->format('d/m/Y') }}</td>
                                    <td class="text-center">{{ $row['days'] }}</td>
                                    <td class="text-center">@include('pages.evaluation.sheet._pill', ['score' => $row['score']])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div></div>

    @include('pages.evaluation.sheet._last_update', ['model' => $data['sheet']])
    @if ($canManage)
        @include('pages.evaluation.sheet._savebar', ['note' => 'الحقل الفارغ يُخرج جزأه من الحساب. «استخدم» يضع القيمة التي يعدّها النظام، ويمكن تعديلها.', 'cancel' => $here(['tab' => 'plan'])])
    @endif
</form>
