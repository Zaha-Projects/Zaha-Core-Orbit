@php
    $stored = (array) ($data['sheet']?->accounts ?? []);
    $scores = $data['account_scores'];
@endphp
<form method="POST" action="{{ route('evaluations.sheet.update', ['branch' => $branch->id, 'section' => 'accounts']) }}" data-sheet-form="rows" novalidate>
    @csrf
    @method('PUT')
    <input type="hidden" name="year" value="{{ $period['year'] }}">
    <input type="hidden" name="month" value="{{ $period['month'] }}">

    <div class="card im-panel mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <h2 class="h5 fw-bold mb-1">كفاءة أصحاب الحسابات</h2>
            <p class="small text-muted mb-0">لكل مهمة تقييمان: مدة بقاء المعاملة مقابل المدة المطلوبة، والتأخر في المعاملات. درجة المهمة متوسطهما، ودرجة الحساب متوسط مهامه، ودرجة المحور متوسط الحسابات. المدة المطلوبة مبدئية تقرّها الإدارة.</p>
        </div>
        <div class="text-center"><div class="small text-muted">درجة المحور</div>@include('pages.evaluation.sheet._pill', ['score' => $scores['users'], 'live' => 'total'])</div>
    </div></div>

    <fieldset {{ $canManage ? '' : 'disabled' }}>
        <div class="row g-3">
            @foreach ($sheet->config('accounts') as $role => $definition)
                <div class="col-xl-6">
                    <section class="card im-measure h-100" data-group aria-labelledby="role-{{ $role }}"><div class="card-body">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <h3 class="h6 fw-bold mb-1" id="role-{{ $role }}">{{ $definition['ar'] }}</h3>
                                <div class="small text-muted">{{ $definition['duty'] }}</div>
                            </div>
                            @include('pages.evaluation.sheet._pill', ['score' => $scores['roles'][$role], 'live' => 'group'])
                        </div>
                        <label class="form-label small fw-semibold" for="accounts-{{ $role }}-name">اسم صاحب الحساب <span class="text-muted fw-normal">(اختياري)</span></label>
                        <input id="accounts-{{ $role }}-name" type="text" maxlength="120" name="accounts[{{ $role }}][name]"
                               value="{{ old("accounts.$role.name", $stored[$role]['name'] ?? '') }}"
                               class="form-control form-control-sm mb-3 @error("accounts.$role.name") is-invalid @enderror">
                        @foreach ($definition['tasks'] as $task => $taskDefinition)
                            @php($values = $stored[$role]['tasks'][$task] ?? [])
                            <div class="sh-sub" data-row>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="fw-semibold small">{{ $taskDefinition['ar'] }} <span class="sh-owner ms-1">@php($days = $taskDefinition['days'])المدة المطلوبة: {{ $days == 1 ? 'يوم واحد' : ($days == 2 ? 'يومان' : $days.' أيام') }}</span></div>
                                    @include('pages.evaluation.sheet._pill', ['score' => $scores['tasks'][$role][$task], 'live' => 'row'])
                                </div>
                                <div class="row g-2">
                                    <div class="col-sm-6">
                                        <label class="form-label small" for="f-accounts-{{ $role }}-tasks-{{ $task }}-dur">{{ $taskDefinition['label'] }}</label>
                                        @include('pages.evaluation.sheet._select', [
                                            'name' => "accounts[$role][tasks][$task][dur]", 'key' => "accounts.$role.tasks.$task.dur",
                                            'options' => $sheet->scale($taskDefinition['scale']), 'stored' => $values['dur'] ?? null, 'label' => $taskDefinition['ar'].' — '.$taskDefinition['label'],
                                        ])
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label small" for="f-accounts-{{ $role }}-tasks-{{ $task }}-late">التأخر</label>
                                        @include('pages.evaluation.sheet._select', [
                                            'name' => "accounts[$role][tasks][$task][late]", 'key' => "accounts.$role.tasks.$task.late",
                                            'options' => $sheet->scale('late'), 'stored' => $values['late'] ?? null, 'label' => $taskDefinition['ar'].' — التأخر',
                                        ])
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div></section>
                </div>
            @endforeach
        </div>
    </fieldset>

    @include('pages.evaluation.sheet._last_update', ['model' => $data['sheet']])
    @if ($canManage)
        @include('pages.evaluation.sheet._savebar', ['note' => 'المهمة التي لا تُقيَّم تخرج من الحساب. مهام «متابعة الإشعارات» و«متابعة سير الاعتمادات» لا تُقاس بالزمن فلم تدخل.', 'cancel' => $here(['tab' => 'accounts'])])
    @endif
</form>
