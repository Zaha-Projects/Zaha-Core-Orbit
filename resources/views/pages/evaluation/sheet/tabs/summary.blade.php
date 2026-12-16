@php
    $weights = $sheet->config('weights.final');
    $axes = [
        'event' => ['تقييم الفعاليات', $data['reviewed'].' فعالية مقيّمة', 'events'],
        'plan' => ['الخطة الشهرية', 'خطة الشهر', 'plan'],
        'dept' => ['الأقسام المساندة', count($sheet->config('departments')).' ملفات', 'departments'],
        'impact' => ['قياس الأثر', $data['impact']['counted'] ? $data['impact']['quarter']['label'] : 'لا يدخل قبل اكتمال الربع', 'impact'],
        'users' => ['كفاءة أصحاب الحسابات', 'الالتزام بالوقت', 'accounts'],
    ];
@endphp
<div class="row g-3 mb-4">
    @foreach ($axes as $axis => [$label, $note, $target])
        <div class="col-sm-6 col-xl">
            <a class="card sh-axis text-decoration-none text-reset" href="{{ $here(['tab' => $target]) }}"><div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="fw-bold">{{ $label }}</div>
                    <span class="sh-owner">الوزن {{ $weights[$axis] }}%</span>
                </div>
                <div class="sh-score mt-2 text-{{ ['good' => 'success', 'warn' => 'warning', 'bad' => 'danger', 'none' => 'secondary'][$sheet->tone($data['axes'][$axis])] }}">{{ $sheet->formatScore($data['axes'][$axis]) }}</div>
                <div class="small text-muted">{{ $note }}</div>
                <div class="im-bar mt-2" aria-hidden="true"><span style="width: {{ $data['axes'][$axis] ?? 0 }}%"></span></div>
            </div></a>
        </div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card im-panel h-100"><div class="card-body">
            <h2 class="h5 fw-bold mb-1">الدرجة الكلية</h2>
            <div class="display-5 fw-bold my-2">{{ $sheet->formatScore($data['overall']) }}</div>
            <p class="small text-muted">متوسط موزون للمحاور الخمسة. المحور الذي لم يُدخل فيه شيء يخرج من البسط والمقام ولا يُحسب صفراً.</p>
            <div class="sh-weights">
                @foreach ($axes as $axis => [$label])
                    <span>{{ $label }} {{ $weights[$axis] }}%</span>
                @endforeach
            </div>
        </div></div>
    </div>
    <div class="col-lg-7">
        <div class="card im-panel h-100"><div class="card-body">
            <h2 class="h5 fw-bold mb-3"><i class="fas fa-scale-balanced me-1 text-warning" aria-hidden="true"></i> ما يحتاج قراراً قبل الاعتماد</h2>
            <ul class="sh-flags small mb-0 ps-3">
                @foreach ($flags as [$title, $detail])
                    <li><strong>{{ $title }}</strong> {{ $detail }}</li>
                @endforeach
            </ul>
        </div></div>
    </div>
</div>
