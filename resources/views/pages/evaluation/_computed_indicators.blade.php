{{-- Indicators computed from the execution data; stored with the evaluation, not editable here. --}}
<section class="card border-0 shadow-sm mt-4" data-post-execution="computed">
    <div class="card-header bg-transparent">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-calculator me-1" aria-hidden="true"></i> {{ __('evaluation.subjects.computed.title') }}</h2>
        <p class="small text-muted mb-0">{{ __('evaluation.subjects.computed.help') }}</p>
    </div>
    <div class="card-body row g-3">
        @foreach ($computedIndicators as $indicator)
            <div class="col-md-4"><div class="border rounded-3 p-3 h-100"><small class="text-muted d-block">{{ $indicator['label'] }}</small><span class="fs-5 fw-bold">{{ $indicator['value'] }}</span></div></div>
        @endforeach
    </div>
</section>
