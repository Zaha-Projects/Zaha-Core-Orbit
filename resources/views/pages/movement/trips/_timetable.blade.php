{{-- Manual running and dwell minutes plus the anchor (§9.1 steps 3–4, §9.4). Excess running % and buffers come from config (D4). --}}
@if($editable && $stops->count() > 1)
    @php
        $last = $stops->count() - 1;
        $defaultDwell = (int) config('movement.buffers.default_dwell_minutes');
        $anchorType = old('anchor_type', $latestDeparture ? 'latest' : 'depart_at');
    @endphp
    <div class="card event-card mb-4" id="trip-timetable">
        <div class="card-body">
            <h2 class="event-section-title"><i class="fas fa-clock"></i> {{ __('movement.trips.timetable') }}</h2>
            <p class="small text-muted">{{ __('movement.trips.timetable_hint', ['excess' => config('movement.buffers.excess_running_percent'), 'pre' => $trip->pre_trip_buffer_minutes, 'post' => $trip->post_trip_buffer_minutes]) }}</p>
            <form method="POST" action="{{ route('movement.trips.timetable', $trip) }}" class="row g-2" data-timetable-form>
                @csrf @method('PUT')
                <div class="col-12 table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>{{ __('movement.trips.stop') }}</th><th>{{ __('movement.trips.running_minutes') }}</th><th>{{ __('movement.trips.dwell_minutes') }}</th></tr></thead>
                        <tbody>
                        @foreach($stops->values() as $i => $stop)
                            @php($dwell = $stop->planned_arrival_at && $stop->planned_departure_at ? intdiv($stop->planned_departure_at->diffInSeconds($stop->planned_arrival_at), 60) : $defaultDwell)
                            <tr>
                                <td>{{ $stop->sequence }}. {{ $stop->name }}</td>
                                <td>@if($i > 0)<input class="form-control form-control-sm" name="running[{{ $stop->id }}]" type="number" min="1" max="1440" value="{{ old('running.'.$stop->id, $stop->running_seconds_from_previous !== null ? intdiv($stop->running_seconds_from_previous, 60) : '') }}" required>@else — @endif</td>
                                <td>@if($i > 0 && $i < $last)<input class="form-control form-control-sm" name="dwell[{{ $stop->id }}]" type="number" min="0" max="600" value="{{ old('dwell.'.$stop->id, $dwell) }}">@else — @endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="col-12">
                    <span class="form-label d-block">{{ __('movement.trips.anchor') }}</span>
                    @foreach(['depart_at', 'arrive_by', 'latest'] as $type)
                        <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="anchor_type" value="{{ $type }}" data-anchor-type {{ $anchorType === $type ? 'checked' : '' }} {{ $type === 'latest' && ! $latestDeparture ? 'disabled' : '' }}> {{ __('movement.trips.anchor_'.$type) }}</label>
                    @endforeach
                    <div class="form-text">{{ $latestDeparture ? __('movement.trips.latest_hint', ['time' => $local($latestDeparture)]) : __('movement.trips.no_latest') }}</div>
                </div>
                <div class="col-12 col-md-4" data-anchor-field="at"><label class="form-label" for="anchor-at">{{ __('movement.trips.anchor_at') }}</label><input class="form-control" id="anchor-at" name="anchor_at" value="{{ old('anchor_at', $trip->planned_departure_at ? $local($trip->planned_departure_at) : '') }}" data-movement-datetime autocomplete="off" placeholder="YYYY-MM-DD HH:MM"></div>
                <div class="col-12 col-md-4" data-anchor-field="stop">
                    <label class="form-label" for="anchor-stop">{{ __('movement.trips.anchor_stop') }}</label>
                    <select class="form-select" id="anchor-stop" name="anchor_stop_id">
                        @foreach($stops->slice(1) as $stop)<option value="{{ $stop->id }}" {{ (string) old('anchor_stop_id', $stops->last()->id) === (string) $stop->id ? 'selected' : '' }}>{{ $stop->sequence }}. {{ $stop->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-12"><button class="btn btn-primary">{{ __('movement.trips.set_timetable') }}</button></div>
            </form>
        </div>
    </div>
@endif
