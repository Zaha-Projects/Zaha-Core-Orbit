{{-- Followup verification, table by table (plan §3.2). Stored as a monitoring report of the bazaar. --}}
@php
    $matchLabels = collect(\App\Modules\Events\Models\PostExecutionVerification::matchStatuses())->mapWithKeys(fn ($status) => [$status => __('bazaars.verification.match.'.$status)]);
    $yesNo = fn ($value) => $value === null ? '—' : ($value ? __('bazaars.verification.yes') : __('bazaars.verification.no'));
    $money = fn ($value) => $value === null ? '—' : number_format((float) $value, 2);
@endphp
<section class="card mt-3" data-bazaar-verification>
    <div class="card-body">
        <h2 class="h5">{{ __('bazaars.verification.title') }}</h2>
        <p class="text-muted">{{ __('bazaars.verification.help') }}</p>
        <form method="POST" action="{{ route('events.bazaars.verify', $bazaar) }}">
            @csrf
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label" for="bazaar-monitoring-method">{{ __('bazaars.verification.method') }} <span class="text-danger">*</span></label>
                    <select id="bazaar-monitoring-method" class="form-select @error('monitoring_method_id') is-invalid @enderror" name="monitoring_method_id" required>
                        <option value="">{{ __('bazaars.verification.choose') }}</option>
                        @foreach ($monitoringMethods as $method)
                            <option value="{{ $method->id }}" {{ (string) old('monitoring_method_id', $verificationReport?->monitoring_method_id) === (string) $method->id ? 'selected' : '' }}>{{ $method->name_ar ?? $method->name }}</option>
                        @endforeach
                    </select>
                    @error('monitoring_method_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr>
                        <th scope="col">{{ __('bazaars.verification.table') }}</th>
                        <th scope="col">{{ __('bazaars.verification.planned') }}</th>
                        <th scope="col">{{ __('bazaars.verification.actual') }}</th>
                        <th scope="col">{{ __('bazaars.verification.result') }} <span class="text-danger">*</span></th>
                        <th scope="col">{{ __('bazaars.verification.note') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($verificationRows as $row)
                            @php
                                $table = $row['table'];
                                $previous = $verificationReport?->verifications->firstWhere('detail_id', $table->id);
                                $selected = old("tables.{$table->id}.match_status", $previous?->match_status);
                            @endphp
                            <tr>
                                <th scope="row">{{ $table->table_number }}</th>
                                <td class="small">
                                    <div>{{ __('bazaars.verification.renter') }}: {{ $row['planned']['renter'] ?: '—' }}</div>
                                    <div>{{ __('bazaars.verification.material') }}: {{ $row['planned']['material'] ?: '—' }}</div>
                                    <div>{{ __('bazaars.verification.amount') }}: {{ $money($row['planned']['amount']) }}</div>
                                </td>
                                <td class="small">
                                    <div>{{ __('bazaars.verification.booked') }}: {{ $yesNo($row['actual']['booked']) }}</div>
                                    @if ($row['actual']['booked'])
                                        <div>{{ __('bazaars.verification.renter') }}: {{ $row['actual']['renter'] ?: '—' }} ({{ __('bazaars.verification.matches') }}: {{ $yesNo($row['actual']['renter_matches']) }})</div>
                                        <div>{{ __('bazaars.verification.material') }}: {{ $row['actual']['material'] ?: '—' }} ({{ __('bazaars.verification.matches') }}: {{ $yesNo($row['actual']['material_matches']) }})</div>
                                        <div>{{ __('bazaars.verification.paid') }}: {{ $money($row['actual']['amount_paid']) }} / {{ $money($row['actual']['amount_due']) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <select class="form-select form-select-sm @error("tables.{$table->id}.match_status") is-invalid @enderror" name="tables[{{ $table->id }}][match_status]" required aria-label="{{ __('bazaars.verification.result') }} — {{ $table->table_number }}">
                                        <option value="">{{ __('bazaars.verification.choose') }}</option>
                                        @foreach ($matchLabels as $value => $label)
                                            <option value="{{ $value }}" {{ $selected === $value ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error("tables.{$table->id}.match_status")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                                <td>
                                    <input type="text" maxlength="2000" class="form-control form-control-sm @error("tables.{$table->id}.note") is-invalid @enderror" name="tables[{{ $table->id }}][note]" value="{{ old("tables.{$table->id}.note", $previous?->note) }}" aria-label="{{ __('bazaars.verification.note') }} — {{ $table->table_number }}" placeholder="{{ __('bazaars.verification.note_help') }}">
                                    @error("tables.{$table->id}.note")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <label class="form-label" for="bazaar-verification-note">{{ __('bazaars.verification.general_note') }}</label>
            <textarea id="bazaar-verification-note" class="form-control mb-2 @error('verification_note') is-invalid @enderror" name="verification_note" placeholder="{{ __('bazaars.verification.general_note_help') }}">{{ old('verification_note') }}</textarea>
            @error('verification_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <button class="btn btn-primary" name="decision" value="verify">{{ __('bazaars.verification.verify') }}</button>
            <button class="btn btn-warning" name="decision" value="return">{{ __('bazaars.verification.return') }}</button>
        </form>
    </div>
</section>
