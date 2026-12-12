{{--
    Execution panel on the planner (plan §16 screen 8; Phase 9B; Revisions 16–17).
    - Times and no-shows: movement.trips.execute. Each stop lists its planned and recorded times, a "record" form for the
      times that may be recorded next (empty time = now), a correction form (reason required) for recorded times, and
      per stop the boarding bookings with the booker's name and passenger count (D9 for Phase 9), source and contact note
      (managers only). Starting and completing ask for confirmation (Revision 17 item 5).
    - On-behalf and walk-in bookings, and cancelling a manager-created booking: movement.bookings.manage.
    The services re-check every rule under the trip lock; this view only offers what is likely to pass.
--}}
@php
    $Trip = \App\Modules\Movement\Models\Trip::class;
    $canExecute = $execution !== null;
    $canBook = auth()->user()->can('createForOthers', [\App\Modules\Movement\Models\Booking::class, $trip]);
    $timesOpen = in_array($trip->status, [...$Trip::STARTABLE_STATUSES, ...$Trip::EXECUTED_STATUSES], true);
    $bookingOpen = $trip->seat_capacity !== null && in_array($trip->status, [...$Trip::ALLOCATABLE_STATUSES, $Trip::STATUS_IN_PROGRESS], true);
    $stopList = $stops->values();
    $lastIndex = $stopList->count() - 1;
    $maxRecorded = -1;
    foreach ($stopList as $i => $s) {
        if ($s->actual_arrival_at) { $maxRecorded = max($maxRecorded, 2 * $i - 1); }
        if ($s->actual_departure_at) { $maxRecorded = max($maxRecorded, 2 * $i); }
    }
    $recordable = function (int $i, string $event) use ($trip, $Trip, $stopList, $lastIndex, $maxRecorded): bool {
        $stop = $stopList[$i];
        if (($event === 'arrival' && $i === 0) || ($event === 'departure' && $i === $lastIndex) || $stop->{'actual_'.$event.'_at'} !== null) {
            return false;
        }
        $ordinal = $event === 'departure' ? 2 * $i : 2 * $i - 1;
        if ($ordinal < $maxRecorded) {
            return false;
        }
        return $ordinal === 0 ? in_array($trip->status, $Trip::STARTABLE_STATUSES, true) : $trip->status === $Trip::STATUS_IN_PROGRESS;
    };
    $confirmFor = fn (int $i, string $event) => $event === 'departure' && $i === 0 ? __('movement.execution.confirm_start') : ($event === 'arrival' && $i === $lastIndex ? __('movement.execution.confirm_complete') : null);
    $sheetByStop = collect($execution ?? [])->keyBy(fn ($row) => $row['stop']->id);
@endphp
@if(($canExecute && $timesOpen) || ($canBook && $bookingOpen))
<div class="card event-card mb-4" id="trip-execution" data-trip-execution>
    <div class="card-body d-flex flex-column gap-3">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <h2 class="event-section-title mb-0"><i class="fas fa-route"></i> {{ __('movement.execution.title') }}</h2>
            <span class="small text-muted" data-acknowledgement>
                @if($trip->driver_acknowledged_at)
                    <i class="fas fa-circle-check text-success"></i> {{ __('movement.execution.acknowledged_at', ['date' => $local($trip->driver_acknowledged_at)]) }}
                @else
                    <i class="fas fa-circle-question"></i> {{ __('movement.execution.not_acknowledged') }}
                @endif
            </span>
        </div>
        @if($canExecute && $timesOpen)
            <dl class="row mb-0 small">
                <dt class="col-6 col-md-3">{{ __('movement.execution.actual_departure') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->actual_departure_at) }}</dd>
                <dt class="col-6 col-md-3">{{ __('movement.execution.actual_arrival') }}</dt><dd class="col-6 col-md-3">{{ $local($trip->actual_arrival_at) }}</dd>
            </dl>
            @foreach($stopList as $i => $stop)
                @php($row = $sheetByStop->get($stop->id))
                <div class="border rounded p-2" data-execution-stop="{{ $stop->id }}">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <strong>{{ $stop->sequence }}. {{ $stop->name }}</strong>
                        <span class="small text-muted">
                            @if($i > 0){{ __('movement.execution.arrival') }}: {{ $local($stop->planned_arrival_at) }} → <strong>{{ $local($stop->actual_arrival_at) }}</strong>@endif
                            @if($i < $lastIndex) · {{ __('movement.execution.departure') }}: {{ $local($stop->planned_departure_at) }} → <strong>{{ $local($stop->actual_departure_at) }}</strong>@endif
                        </span>
                    </div>
                    <div class="d-flex gap-2 flex-wrap mt-2">
                        @foreach(['arrival', 'departure'] as $event)
                            @if($recordable($i, $event))
                                <form method="POST" action="{{ route('movement.trips.execution.record', $trip) }}" class="d-flex gap-1" @if($confirmFor($i, $event)) data-confirm="{{ $confirmFor($i, $event) }}" @endif data-execution-record="{{ $event }}">
                                    @csrf
                                    <input type="hidden" name="stop_id" value="{{ $stop->id }}"><input type="hidden" name="event" value="{{ $event }}">
                                    <input class="form-control form-control-sm" name="at" placeholder="{{ __('movement.execution.time_now_hint') }}" pattern="\d{4}-\d{2}-\d{2} \d{2}:\d{2}" dir="ltr" aria-label="{{ __('movement.execution.time') }}">
                                    <button class="btn btn-sm btn-primary text-nowrap">{{ __('movement.execution.record_'.$event) }}</button>
                                </form>
                            @endif
                            @if($stop->{'actual_'.$event.'_at'})
                                <details class="small">
                                    <summary>{{ __('movement.execution.correct_'.$event) }}</summary>
                                    <form method="POST" action="{{ route('movement.trips.execution.correct', $trip) }}" class="d-flex gap-1 flex-wrap mt-1" data-execution-correct="{{ $event }}">
                                        @csrf
                                        <input type="hidden" name="stop_id" value="{{ $stop->id }}"><input type="hidden" name="event" value="{{ $event }}">
                                        <input class="form-control form-control-sm" name="at" required value="{{ $local($stop->{'actual_'.$event.'_at'}) }}" pattern="\d{4}-\d{2}-\d{2} \d{2}:\d{2}" dir="ltr" aria-label="{{ __('movement.execution.time') }}">
                                        <input class="form-control form-control-sm" name="reason" required maxlength="2000" placeholder="{{ __('movement.execution.reason') }}" aria-label="{{ __('movement.execution.reason') }}">
                                        <button class="btn btn-sm btn-outline-secondary">{{ __('movement.execution.correct') }}</button>
                                    </form>
                                </details>
                            @endif
                        @endforeach
                    </div>
                    @if($row && $row['boarding'] !== [])
                        <div class="small mt-2">{{ __('movement.execution.boarding') }}</div>
                        <ul class="list-unstyled small mb-0">
                            @foreach($row['boarding'] as $line)
                                <li class="d-flex justify-content-between align-items-center gap-2 flex-wrap border-top py-1" data-execution-booking="{{ $line['booking_id'] }}">
                                    <span>
                                        {{ $line['booker'] ?? '—' }} · {{ trans_choice('movement.execution.passengers', $line['passengers'], ['count' => $line['passengers']]) }}
                                        · {{ __('movement.bookings.sources.'.$line['source']) }}
                                        @if($line['status'] === 'no_show')<span class="badge bg-warning text-dark">{{ __('movement.booking_statuses.no_show') }}</span>@endif
                                        @if($line['notes'])<span class="fst-italic text-muted" data-contact-note> · {{ $line['notes'] }}</span>@endif
                                        @if($line['contact_phone'])<span dir="ltr"> · {{ $line['contact_phone'] }}</span>@endif
                                    </span>
                                    <span class="d-flex gap-1 flex-wrap">
                                        @if($line['status'] === 'confirmed' && in_array($trip->status, $Trip::EXECUTED_STATUSES, true))
                                            <form method="POST" action="{{ route('movement.trips.execution.no-show', [$trip, $line['booking_id']]) }}" data-confirm="{{ __('movement.execution.confirm_no_show') }}">@csrf<button class="btn btn-sm btn-outline-warning">{{ __('movement.execution.mark_no_show') }}</button></form>
                                        @endif
                                        @if($line['status'] === 'no_show')
                                            <form method="POST" action="{{ route('movement.trips.execution.revoke-no-show', [$trip, $line['booking_id']]) }}" class="d-flex gap-1">
                                                @csrf
                                                <input class="form-control form-control-sm" name="reason" required maxlength="2000" placeholder="{{ __('movement.execution.reason') }}" aria-label="{{ __('movement.execution.reason') }}">
                                                <button class="btn btn-sm btn-outline-secondary text-nowrap">{{ __('movement.execution.revoke_no_show') }}</button>
                                            </form>
                                        @endif
                                        @if($canBook && $line['source'] === 'manager' && $line['status'] === 'confirmed')
                                            <form method="POST" action="{{ route('movement.trips.execution.bookings.cancel', [$trip, $line['booking_id']]) }}" class="d-flex gap-1" data-confirm="{{ __('movement.bookings.confirm_manager_cancel') }}">
                                                @csrf
                                                <input class="form-control form-control-sm" name="reason" required maxlength="2000" placeholder="{{ __('movement.execution.reason') }}" aria-label="{{ __('movement.execution.reason') }}">
                                                <button class="btn btn-sm btn-outline-danger text-nowrap">{{ __('movement.bookings.cancel') }}</button>
                                            </form>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if($row && $row['alighting'] !== [])
                        <div class="small text-muted mt-1">{{ __('movement.execution.alighting', ['count' => collect($row['alighting'])->sum('passengers')]) }}</div>
                    @endif
                </div>
            @endforeach
        @endif

        @if($canBook && $bookingOpen && $stopList->count() >= 2)
            <div class="border-top pt-3" data-execution-booking-form>
                <h3 class="h6">{{ __('movement.execution.add_booking') }}</h3>
                <form method="GET" action="{{ route('movement.trips.show', $trip) }}#trip-execution" class="d-flex gap-2 mb-2">
                    <input class="form-control form-control-sm" name="booker_search" value="{{ $bookerSearch }}" maxlength="100" placeholder="{{ __('movement.execution.booker_search') }}" aria-label="{{ __('movement.execution.booker_search') }}">
                    <button class="btn btn-sm btn-outline-primary">{{ __('movement.common.search') }}</button>
                </form>
                <form method="POST" action="{{ route('movement.trips.execution.bookings.store', $trip) }}" class="row g-2 align-items-end" data-manager-booking>
                    @csrf
                    <input type="hidden" name="client_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="exec-mode">{{ __('movement.execution.mode') }}</label>
                        <select class="form-select form-select-sm" id="exec-mode" name="mode" data-booking-mode>
                            <option value="on_behalf" {{ old('mode', $bookerCandidates->isNotEmpty() ? 'on_behalf' : 'walk_in') === 'on_behalf' ? 'selected' : '' }}>{{ __('movement.execution.mode_on_behalf') }}</option>
                            <option value="walk_in" {{ old('mode', $bookerCandidates->isNotEmpty() ? 'on_behalf' : 'walk_in') === 'walk_in' ? 'selected' : '' }}>{{ __('movement.execution.mode_walk_in') }}</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-8" data-mode-field="on_behalf">
                        <label class="form-label" for="exec-booker">{{ __('movement.execution.booker') }}</label>
                        <select class="form-select form-select-sm" id="exec-booker" name="booked_by_user_id">
                            <option value="">{{ $bookerCandidates->isEmpty() ? __('movement.execution.booker_search_first') : '—' }}</option>
                            @foreach($bookerCandidates as $candidate)
                                <option value="{{ $candidate->id }}" {{ (int) old('booked_by_user_id') === $candidate->id ? 'selected' : '' }}>{{ $candidate->name }} ({{ $candidate->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="exec-pickup">{{ __('movement.bookings.pickup') }}</label>
                        <select class="form-select form-select-sm" id="exec-pickup" name="pickup_stop_id" required>
                            @foreach($stopList->slice(0, -1) as $s)<option value="{{ $s->id }}" {{ (int) old('pickup_stop_id') === $s->id ? 'selected' : '' }}>{{ $s->sequence }}. {{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="exec-dropoff">{{ __('movement.bookings.dropoff') }}</label>
                        <select class="form-select form-select-sm" id="exec-dropoff" name="dropoff_stop_id" required>
                            @foreach($stopList->slice(1) as $s)<option value="{{ $s->id }}" {{ (int) old('dropoff_stop_id', $stopList->last()->id) === $s->id ? 'selected' : '' }}>{{ $s->sequence }}. {{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="exec-pax">{{ __('movement.bookings.passengers') }}</label>
                        <input class="form-control form-control-sm" id="exec-pax" name="passenger_count" type="number" min="1" max="1000" required value="{{ old('passenger_count', 1) }}">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label" for="exec-phone">{{ __('movement.bookings.contact_phone') }}</label>
                        <input class="form-control form-control-sm" id="exec-phone" name="contact_phone" maxlength="30" dir="ltr" value="{{ old('contact_phone') }}">
                    </div>
                    <div class="col-12 col-md-9">
                        <label class="form-label" for="exec-note">{{ __('movement.execution.contact_note') }}</label>
                        <input class="form-control form-control-sm" id="exec-note" name="notes" maxlength="2000" value="{{ old('notes') }}" aria-describedby="exec-note-help">
                        <div class="form-text" id="exec-note-help">{{ __('movement.execution.contact_note_help') }}</div>
                    </div>
                    <div class="col-12 col-md-3"><button class="btn btn-sm btn-success w-100">{{ __('movement.execution.add_booking') }}</button></div>
                </form>
            </div>
        @endif
    </div>
</div>
@endif
