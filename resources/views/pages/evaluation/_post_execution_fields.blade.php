@php
    use App\Modules\Evaluation\Services\PostExecutionEvaluationService as PostEval;
    $na = PostEval::NOT_APPLICABLE;
    $defaults = $postExecutionDefaults ?? [];
@endphp

@if ($postExecution->has('satisfaction'))
<section class="card border-0 shadow-sm mt-4" data-post-execution="satisfaction">
    <div class="card-header bg-transparent">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-face-smile me-1" aria-hidden="true"></i> {{ __('evaluation.post.satisfaction_title') }}</h2>
        <p class="small text-muted mb-0">{{ __('evaluation.post.satisfaction_help') }}</p>
    </div>
    <div class="card-body">
        @foreach ($postExecution->stakeholders() as $key => $definition)
            @php $isNa = (bool) old("satisfaction.$key.not_applicable", false); @endphp
            <div class="border rounded-3 p-3 mb-3" data-satisfaction-row>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <strong>{{ PostEval::label($definition) }} <span class="text-danger">*</span></strong>
                    @if ($definition['allows_not_applicable'] ?? false)
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="satisfaction[{{ $key }}][not_applicable]" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="satisfaction-{{ $key }}-na" name="satisfaction[{{ $key }}][not_applicable]" value="1" {{ ($isNa) ? 'checked' : '' }} data-satisfaction-na>
                            <label class="form-check-label" for="satisfaction-{{ $key }}-na">{{ __('evaluation.post.not_applicable') }}</label>
                        </div>
                    @endif
                </div>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label" for="satisfaction-{{ $key }}-percent">{{ __('evaluation.post.percent') }}</label>
                        <input id="satisfaction-{{ $key }}-percent" type="number" min="0" max="100" step="0.01" class="form-control @error("satisfaction.$key.percent") is-invalid @enderror" name="satisfaction[{{ $key }}][percent]" value="{{ old("satisfaction.$key.percent", data_get($defaults, "satisfaction.$key.percent")) }}" {{ ($isNa) ? 'disabled' : '' }} data-satisfaction-input>
                        @error("satisfaction.$key.percent")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="satisfaction-{{ $key }}-respondents">{{ __('evaluation.post.respondents') }}</label>
                        <input id="satisfaction-{{ $key }}-respondents" type="number" min="0" step="1" class="form-control @error("satisfaction.$key.respondents_count") is-invalid @enderror" name="satisfaction[{{ $key }}][respondents_count]" value="{{ old("satisfaction.$key.respondents_count") }}" {{ ($isNa) ? 'disabled' : '' }} data-satisfaction-input>
                        @error("satisfaction.$key.respondents_count")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="satisfaction-{{ $key }}-method">{{ __('evaluation.post.method') }}</label>
                        <select id="satisfaction-{{ $key }}-method" class="form-select" name="satisfaction[{{ $key }}][collection_method]" {{ ($isNa) ? 'disabled' : '' }} data-satisfaction-input>
                            <option value="">{{ __('evaluation.post.choose') }}</option>
                            @foreach ($postExecution->collectionMethods() as $methodKey => $method)
                                <option value="{{ $methodKey }}" {{ (old("satisfaction.$key.collection_method") === $methodKey) ? 'selected' : '' }}>{{ PostEval::label($method) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="satisfaction-{{ $key }}-notes">{{ __('evaluation.post.notes') }}</label>
                        <input id="satisfaction-{{ $key }}-notes" type="text" maxlength="1000" class="form-control" name="satisfaction[{{ $key }}][notes]" value="{{ old("satisfaction.$key.notes") }}">
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

@if ($postExecution->has('attendance'))
<section class="card border-0 shadow-sm mt-4" data-post-execution="attendance">
    <div class="card-header bg-transparent">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-users me-1" aria-hidden="true"></i> {{ __('evaluation.post.attendance_title') }}</h2>
        <p class="small text-muted mb-0">{{ __('evaluation.post.attendance_help') }}</p>
    </div>
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="attendance-total">{{ __('evaluation.post.total_attendance') }} <span class="text-danger">*</span></label>
            <input id="attendance-total" type="number" min="0" step="1" required class="form-control @error('attendance.total') is-invalid @enderror" name="attendance[total]" value="{{ old('attendance.total', data_get($defaults, 'attendance.total')) }}">
            @error('attendance.total')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="form-label" for="attendance-suitable">{{ __('evaluation.post.suitable_attendance') }} <span class="text-danger">*</span></label>
            <input id="attendance-suitable" type="number" min="0" step="1" required class="form-control @error('attendance.suitable') is-invalid @enderror" name="attendance[suitable]" value="{{ old('attendance.suitable', data_get($defaults, 'attendance.suitable')) }}">
            @error('attendance.suitable')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
</section>
@endif

@if ($postExecution->has('conformity'))
<section class="card border-0 shadow-sm mt-4" data-post-execution="conformity">
    <div class="card-header bg-transparent">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-clipboard-check me-1" aria-hidden="true"></i> {{ __('evaluation.post.conformity_title') }}</h2>
        <p class="small text-muted mb-0">{{ __('evaluation.post.conformity_help') }}</p>
    </div>
    <div class="card-body row g-3">
        @php $planned = $postExecution->planned($subject); @endphp
        @foreach ($postExecution->conformityItems() as $key => $item)
            @php $selected = old("conformity.$key"); @endphp
            <div class="col-md-6">
                <label class="form-label" for="conformity-{{ $key }}">{{ PostEval::label($item) }} <span class="text-danger">*</span></label>
                <div class="small text-muted mb-1">{{ __('evaluation.post.planned') }}: {{ $planned[$key] ?? '—' }}</div>
                <select id="conformity-{{ $key }}" class="form-select @error("conformity.$key") is-invalid @enderror" name="conformity[{{ $key }}]" required>
                    <option value="">{{ __('evaluation.post.choose') }}</option>
                    @foreach ((array) $item['options'] as $optionKey => $option)
                        <option value="{{ $optionKey }}" {{ ($selected === $optionKey) ? 'selected' : '' }}>{{ PostEval::label($option) }} ({{ $option['score'] }}%)</option>
                    @endforeach
                </select>
                @error("conformity.$key")<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        @endforeach
        <div class="col-12">
            <label class="form-label" for="conformity-notes">{{ __('evaluation.post.notes') }}</label>
            <input id="conformity-notes" type="text" maxlength="1000" class="form-control" name="conformity[notes]" value="{{ old('conformity.notes') }}">
        </div>
    </div>
</section>
@endif

@if ($postExecution->has('impact'))
<section class="card border-0 shadow-sm mt-4" data-post-execution="impact">
    <div class="card-header bg-transparent">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-seedling me-1" aria-hidden="true"></i> {{ __('evaluation.post.impact_title') }}</h2>
        <p class="small text-muted mb-0">{{ __('evaluation.post.impact_help') }}</p>
    </div>
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="impact-percent">{{ __('evaluation.post.impact_percent') }} <span class="text-danger">*</span></label>
            <input id="impact-percent" type="number" min="0" max="100" step="0.01" required class="form-control @error('impact.percent') is-invalid @enderror" name="impact[percent]" value="{{ old('impact.percent') }}">
            @error('impact.percent')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-8">
            <label class="form-label" for="impact-notes">{{ __('evaluation.post.impact_notes') }}</label>
            <input id="impact-notes" type="text" maxlength="1000" class="form-control" name="impact[notes]" value="{{ old('impact.notes') }}">
        </div>
    </div>
</section>
@endif

@if ($postExecution->has('departments'))
<section class="card border-0 shadow-sm mt-4" data-post-execution="departments">
    <div class="card-header bg-transparent">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-sitemap me-1" aria-hidden="true"></i> {{ __('evaluation.post.departments_title') }}</h2>
        <p class="small text-muted mb-0">{{ __('evaluation.post.departments_help') }}</p>
    </div>
    <div class="card-body">
        @foreach ($postExecution->departments() as $departmentKey => $department)
            <h3 class="h6 fw-bold mt-2">{{ PostEval::label($department) }}</h3>
            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle mb-0">
                    <tbody>
                        @foreach ((array) $department['items'] as $code => $item)
                            @php $selected = old("departments.$code.option", data_get($defaults, "departments.$code.option")); @endphp
                            <tr>
                                <th scope="row" class="w-25 fw-normal">{{ PostEval::label($item) }} <span class="text-danger">*</span></th>
                                <td>
                                    <select class="form-select form-select-sm @error("departments.$code.option") is-invalid @enderror" name="departments[{{ $code }}][option]" required aria-label="{{ PostEval::label($department) }} — {{ PostEval::label($item) }}">
                                        <option value="">{{ __('evaluation.post.choose') }}</option>
                                        @foreach ((array) $item['options'] as $optionKey => $option)
                                            <option value="{{ $optionKey }}" {{ ($selected === $optionKey) ? 'selected' : '' }}>{{ PostEval::label($option) }} ({{ $option['score'] }}%)</option>
                                        @endforeach
                                        <option value="{{ $na }}" {{ ($selected === $na) ? 'selected' : '' }}>{{ __('evaluation.post.not_applicable') }}</option>
                                    </select>
                                    @error("departments.$code.option")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                                <td class="w-25"><input type="text" maxlength="1000" class="form-control form-control-sm" name="departments[{{ $code }}][notes]" value="{{ old("departments.$code.notes") }}" placeholder="{{ __('evaluation.post.notes') }}"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
</section>
@endif

@once
    @push('scripts')
        <script>
            document.addEventListener('change', function (event) {
                if (!event.target.matches('[data-satisfaction-na]')) return;
                var row = event.target.closest('[data-satisfaction-row]');
                row.querySelectorAll('[data-satisfaction-input]').forEach(function (input) { input.disabled = event.target.checked; });
            });
        </script>
    @endpush
@endonce
