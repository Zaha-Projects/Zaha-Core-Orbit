@php
    $summaryGoals = $monthlyActivity->eventGoals ?? collect();
    $summaryMediaTypes = \App\Modules\Events\Services\EventGoalSelectionService::mediaCoverageTypeLabels((array) data_get($monthlyActivity->execution_needs_payload, 'media_coverage.types', []));
    $summaryMediaOther = data_get($monthlyActivity->execution_needs_payload, 'media_coverage.other');
@endphp
<div class="event-goals-summary">
    <div class="mb-2"><strong>الهدف من إقامة الفعالية:</strong>
        @forelse($summaryGoals as $goal)
            <span class="badge bg-light text-dark border mb-1">
                {{ $goal->name }}@if($goal->is_other && filled($goal->pivot->custom_text)): {{ $goal->pivot->custom_text }}@endif
                @if($goal->requires_amount && $goal->pivot->amount !== null) — {{ number_format((float) $goal->pivot->amount, 2) }} دينار @endif
            </span>
        @empty
            <span class="text-muted">-</span>
        @endforelse
    </div>
    <div class="mb-2"><strong>ضمن المناسبات الوطنية أو العالمية:</strong> {{ $monthlyActivity->is_national_occasion ? 'نعم' : 'لا' }}</div>
    @if($monthlyActivity->needs_media_coverage)
        <div><strong>نوع التغطية الإعلامية:</strong>
            {{ $summaryMediaTypes !== [] ? implode('، ', $summaryMediaTypes) : '-' }}@if(filled($summaryMediaOther)) ({{ $summaryMediaOther }})@endif
        </div>
    @endif
</div>
