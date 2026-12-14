{{-- Decision notes, verification result, post-execution evaluation, closure and the action log. --}}
@php $matchClass = ['matched' => 'bg-success', 'mismatched' => 'bg-danger', 'not_observed' => 'bg-secondary', 'not_applicable' => 'bg-light text-dark']; @endphp

@if (filled($bazaar->approval_note) || filled($bazaar->verification_note))
    <section class="card mt-3" data-bazaar-notes><div class="card-body">
        <h2 class="h6">{{ __('bazaars.notes.title') }}</h2>
        <dl class="row mb-0">
            @if (filled($bazaar->approval_note))<dt class="col-md-3">{{ __('bazaars.notes.approval') }}</dt><dd class="col-md-9">{{ $bazaar->approval_note }}</dd>@endif
            @if (filled($bazaar->verification_note))<dt class="col-md-3">{{ __('bazaars.notes.verification') }}</dt><dd class="col-md-9">{{ $bazaar->verification_note }}</dd>@endif
        </dl>
    </div></section>
@endif

@if ($verificationReport && $verificationReport->verifications->isNotEmpty() && $bazaar->status !== 'post_execution')
    <section class="card mt-3" data-bazaar-verification-result><div class="card-body">
        <h2 class="h6">{{ __('bazaars.verification.result_title') }} <span class="badge {{ $verificationReport->status === 'approved' ? 'bg-success' : 'bg-warning text-dark' }}">{{ __('bazaars.verification.report_statuses.'.$verificationReport->status) }}</span></h2>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th scope="col">{{ __('bazaars.verification.table') }}</th><th scope="col">{{ __('bazaars.verification.result') }}</th><th scope="col">{{ __('bazaars.verification.note') }}</th></tr></thead>
            <tbody>@foreach ($verificationReport->verifications->sortBy('detail_id') as $row)
                <tr><td>{{ $row->field_label }}</td><td><span class="badge {{ $matchClass[$row->match_status] ?? 'bg-light text-dark' }}">{{ __('bazaars.verification.match.'.$row->match_status) }}</span></td><td class="small">{{ $row->note ?: '—' }}</td></tr>
            @endforeach</tbody>
        </table></div>
    </div></section>
@endif

@if (in_array($bazaar->status, ['verified', 'completed'], true))
    <section class="card mt-3" data-bazaar-evaluation><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 mb-1">{{ __('evaluation.subjects.evaluate') }}</h2>
            @if ($evaluation)
                <span class="fs-5 fw-bold text-primary">{{ rtrim(rtrim(number_format($evaluation->normalized_score, 2), '0'), '.') }}/10</span>
                <span class="text-muted small">· {{ __('evaluation.subjects.computed.occupancy_percent') }}: {{ $evaluation->occupancy_percent ?? '—' }}% · {{ __('evaluation.subjects.computed.collection_percent') }}: {{ $evaluation->collection_percent ?? '—' }}%</span>
            @else
                <span class="text-muted small">{{ __('evaluation.subjects.awaiting') }}</span>
            @endif
        </div>
        @if ($evaluation)
            @can('view', $evaluation)<a class="btn btn-outline-primary" href="{{ route('evaluations.show', $evaluation) }}">{{ __('evaluation.subjects.view_evaluation') }}</a>@endcan
        @elseif ($canEvaluate)
            <a class="btn btn-primary" href="{{ route('evaluations.subjects.create', ['bazaar', $bazaar->id]) }}"><i class="fas fa-star me-1" aria-hidden="true"></i>{{ __('evaluation.subjects.evaluate') }}</a>
        @endif
    </div></section>
@endif

@can('bazaars.close')
    @if ($bazaar->status === 'verified')
        <section class="card mt-3" data-bazaar-closure><div class="card-body">
            <h2 class="h5">{{ __('bazaars.closure.title') }}</h2>
            @if ($evaluationRequired && ! $evaluation)
                <p class="text-muted mb-0">{{ __('bazaars.closure.awaiting_evaluation') }}</p>
            @else
                <p>{{ __('bazaars.closure.ready') }}</p>
                <form method="POST" action="{{ route('events.bazaars.close', $bazaar) }}">@csrf<button class="btn btn-success">{{ __('bazaars.closure.submit') }}</button></form>
            @endif
        </div></section>
    @endif
@endcan

@if ($actionLog->isNotEmpty())
    <section class="card mt-3" data-bazaar-log><div class="card-body">
        <h2 class="h6">{{ __('bazaars.log.title') }}</h2>
        <ul class="list-unstyled mb-0 small">
            @foreach ($actionLog as $entry)
                <li class="border-bottom py-2"><strong>{{ __('bazaars.log.actions.'.$entry->action_type) }}</strong> — {{ $entry->performer?->name ?? '—' }} · {{ optional($entry->performed_at)->format('Y-m-d H:i') }}@if (filled($entry->notes))<div class="text-muted">{{ $entry->notes }}</div>@endif</li>
            @endforeach
        </ul>
    </div></section>
@endif
