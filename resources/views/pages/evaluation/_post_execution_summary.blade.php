@php $fmt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%'; @endphp
<div class="card border-0 shadow-sm mb-4" data-post-execution-summary>
    <div class="card-header bg-transparent fw-bold">{{ __('evaluation.post.summary_title') }}</div>
    <div class="card-body">
        @if (! $postExecutionSummary['has_data'])
            <p class="text-muted mb-0">{{ __('evaluation.post.no_data') }}</p>
        @else
            <div class="row g-3 mb-3 text-center">
                @if (in_array('satisfaction', $postExecutionSummary['sections'] ?? ['satisfaction'], true))
                <div class="col-md-4"><div class="border rounded-3 p-3"><small class="text-muted d-block">{{ __('evaluation.post.satisfaction_percent') }}</small><span class="fs-4 fw-bold">{{ $fmt($evaluation->satisfaction_percent) }}</span></div></div>
                @endif
                @if (in_array('attendance', $postExecutionSummary['sections'] ?? ['attendance'], true))
                <div class="col-md-4"><div class="border rounded-3 p-3"><small class="text-muted d-block">{{ __('evaluation.post.suitable_attendance_percent') }}</small><span class="fs-4 fw-bold">{{ $fmt($evaluation->suitable_attendance_percent) }}</span><small class="d-block text-muted">{{ $evaluation->suitable_attendance_count ?? '—' }} / {{ $evaluation->total_attendance_count ?? '—' }}</small></div></div>
                @endif
                @if (in_array('departments', $postExecutionSummary['sections'] ?? ['departments'], true))
                <div class="col-md-4"><div class="border rounded-3 p-3"><small class="text-muted d-block">{{ __('evaluation.post.departments_percent') }}</small><span class="fs-4 fw-bold">{{ $fmt($evaluation->departments_percent) }}</span></div></div>
                @endif
                @if (in_array('impact', $postExecutionSummary['sections'] ?? ['impact'], true))
                <div class="col-md-4"><div class="border rounded-3 p-3"><small class="text-muted d-block">{{ __('evaluation.post.impact_percent') }}</small><span class="fs-4 fw-bold">{{ $fmt($evaluation->impact_percent) }}</span>@if (filled($evaluation->impact_notes))<small class="d-block text-muted">{{ $evaluation->impact_notes }}</small>@endif</div></div>
                @endif
                @foreach (['occupancy_percent', 'collection_percent', 'meals_fulfilment_percent'] as $computedKey)
                    @if ($evaluation->{$computedKey} !== null)
                        <div class="col-md-4"><div class="border rounded-3 p-3"><small class="text-muted d-block">{{ __('evaluation.subjects.computed.'.$computedKey) }}</small><span class="fs-4 fw-bold">{{ $fmt($evaluation->{$computedKey}) }}</span><small class="d-block text-muted">{{ __('evaluation.subjects.computed.auto') }}</small></div></div>
                    @endif
                @endforeach
            </div>

            @if ($postExecutionSummary['satisfaction'] !== [])
                <h3 class="h6 fw-bold">{{ __('evaluation.post.satisfaction_title') }}</h3>
                <div class="table-responsive mb-3"><table class="table table-sm align-middle">
                    <thead><tr><th></th><th>{{ __('evaluation.post.percent') }}</th><th>{{ __('evaluation.post.respondents') }}</th><th>{{ __('evaluation.post.method') }}</th><th>{{ __('evaluation.post.notes') }}</th></tr></thead>
                    <tbody>@foreach ($postExecutionSummary['satisfaction'] as $row)
                        <tr><td>{{ $row['label'] }}</td><td>{{ $row['is_applicable'] ? $fmt($row['percent']) : __('evaluation.post.not_applicable') }}</td><td>{{ $row['respondents_count'] ?? '—' }}</td><td>{{ $row['collection_method'] ?? '—' }}</td><td>{{ $row['notes'] }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif

            @if (($postExecutionSummary['conformity'] ?? []) !== [])
                <h3 class="h6 fw-bold">{{ __('evaluation.post.conformity_title') }}</h3>
                <div class="table-responsive mb-3"><table class="table table-sm align-middle">
                    <tbody>@foreach ($postExecutionSummary['conformity'] as $row)
                        <tr><td>{{ $row['label'] }}</td><td>{{ $row['option'] }}</td><td>{{ $fmt($row['score']) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
                @if (filled($postExecutionSummary['conformity_notes'] ?? null))<p class="small text-muted">{{ $postExecutionSummary['conformity_notes'] }}</p>@endif
            @endif

            @if ($postExecutionSummary['departments'] !== [])
                <h3 class="h6 fw-bold">{{ __('evaluation.post.departments_title') }}</h3>
                @foreach ($postExecutionSummary['departments'] as $department)
                    <div class="table-responsive mb-2"><table class="table table-sm align-middle mb-0">
                        <thead><tr class="table-light"><th>{{ $department['label'] }}</th><th>{{ __('evaluation.post.option') }}</th><th>{{ $fmt($department['percent']) }}</th><th></th></tr></thead>
                        <tbody>@foreach ($department['items'] as $item)
                            <tr><td>{{ $item['label'] }}</td><td>{{ $item['is_applicable'] ? $item['option'] : __('evaluation.post.not_applicable') }}</td><td>{{ $item['is_applicable'] ? $fmt($item['score']) : '—' }}</td><td class="small text-muted">{{ $item['notes'] }}</td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endforeach
            @endif
        @endif
    </div>
</div>
