{{--
    Merge preview and confirmation (screen 13; §12.3, Revisions 14–15). $preview comes from TripMergeService::preview():
    blockers (e.g. a user with an active join on two of the trips, named; missing minutes), conflicts, the paired-source
    warning, the new sections needing running minutes, the resulting stops and times, and the section loads.
--}}
<div class="card event-card mb-4" data-merge-preview>
    <div class="card-body d-flex flex-column gap-3">
        <h2 class="event-section-title mb-0"><i class="fas fa-eye"></i> {{ __('movement.merge.preview_title', ['trips' => $sourceTrips->pluck('reference_no')->implode(', ')]) }}</h2>

        @foreach($preview['blockers'] as $blocker)
            <div class="alert alert-danger mb-0" role="alert" data-merge-blocker>{{ $blocker }}</div>
        @endforeach
        @foreach($preview['conflicts'] as $conflict)
            <div class="alert alert-danger mb-0" role="alert" data-merge-conflict>{{ $conflict }}</div>
        @endforeach
        @foreach($preview['pair_warnings'] as $warning)
            <div class="alert alert-warning mb-0" role="status" data-pair-warning>
                {{ __('movement.merge.pair_warning', ['trip' => $warning['trip'], 'pair' => $warning['pair']]) }}
                @if($warning['vehicle_waits'] || $warning['driver_waits'])
                    {{ __('movement.merge.pair_reservation', [
                        'what' => implode(' / ', array_filter([$warning['vehicle_waits'] ? __('movement.merge.vehicle') : null, $warning['driver_waits'] ? __('movement.merge.driver') : null])),
                        'from' => $warning['reserved_from'] ?? '—', 'until' => $warning['reserved_until'] ?? '—',
                    ]) }}
                @endif
            </div>
        @endforeach

        @if($preview['sections'] !== [])
            <form method="GET" action="{{ route('movement.trips.merge', $trip) }}" class="d-flex flex-column gap-2" data-merge-minutes>
                <p class="small mb-0">{{ __('movement.merge.minutes_help') }}</p>
                @foreach($selected as $id)<input type="hidden" name="sources[]" value="{{ $id }}">@endforeach
                <div class="row g-2">
                    @foreach($preview['sections'] as $section)
                        <div class="col-12 col-md-6">
                            <label class="form-label small" for="merge-minutes-{{ $section['key'] }}">{{ $section['from'] }} → {{ $section['to'] }}</label>
                            <input class="form-control form-control-sm" type="number" min="1" max="600" id="merge-minutes-{{ $section['key'] }}" name="minutes[{{ $section['key'] }}]" value="{{ $section['minutes'] }}" required>
                        </div>
                    @endforeach
                </div>
                <div><button class="btn btn-sm btn-outline-primary">{{ __('movement.merge.update_preview') }}</button></div>
            </form>
        @endif

        <div class="row g-3">
            <div class="col-12 col-lg-7">
                <h3 class="h6">{{ __('movement.merge.resulting_stops') }}</h3>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" data-merge-stops>
                        <thead><tr><th>#</th><th>{{ __('movement.trips.stop') }}</th><th>{{ __('movement.trips.arrival') }}</th><th>{{ __('movement.trips.departure') }}</th></tr></thead>
                        <tbody>
                        @foreach($preview['stops'] as $i => $stop)
                            <tr><td>{{ $i + 1 }}</td><td>{{ $stop['name'] }}</td><td>{{ $stop['arrival'] ?? '—' }}</td><td>{{ $stop['departure'] ?? '—' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($preview['extra_minutes'] !== null)
                    <div class="small text-muted mt-1" data-merge-extra-minutes>{{ __('movement.merge.extra_minutes', ['minutes' => $preview['extra_minutes']]) }}</div>
                @endif
            </div>
            <div class="col-12 col-lg-5">
                <h3 class="h6">{{ __('movement.trips.loads') }}</h3>
                <table class="table table-sm align-middle mb-0" data-merge-loads>
                    <thead><tr><th>{{ __('movement.trips.section') }}</th><th>{{ __('movement.trips.load') }}</th></tr></thead>
                    <tbody>
                    @foreach($preview['loads'] as $k => $load)
                        <tr class="{{ $preview['seat_capacity'] !== null && $load > $preview['seat_capacity'] ? 'table-danger' : '' }}">
                            <td>{{ ($preview['stops'][$k - 1]['name'] ?? $k).' → '.($preview['stops'][$k]['name'] ?? $k + 1) }}</td>
                            <td>{{ $load }} / {{ $preview['seat_capacity'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($preview['ok'])
            <form method="POST" action="{{ route('movement.trips.merge.store', $trip) }}" class="d-flex flex-column gap-2" data-merge-confirm data-confirm="{{ __('movement.merge.confirm') }}">
                @csrf
                @foreach($selected as $id)<input type="hidden" name="sources[]" value="{{ $id }}">@endforeach
                @foreach($minutes as $key => $value)<input type="hidden" name="minutes[{{ $key }}]" value="{{ $value }}">@endforeach
                <input type="hidden" name="version" value="{{ $preview['version'] }}">
                <label class="form-label" for="merge-reason">{{ __('movement.merge.reason') }}</label>
                <textarea class="form-control" id="merge-reason" name="reason" rows="2" maxlength="2000" required>{{ old('reason') }}</textarea>
                @if($preview['pair_warnings'] !== [])
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="acknowledge_pairing" value="1" id="merge-acknowledge" required>
                        <label class="form-check-label" for="merge-acknowledge">{{ __('movement.merge.acknowledge_pairing') }}</label>
                    </div>
                @endif
                <div><button class="btn btn-success"><i class="fas fa-object-group"></i> {{ __('movement.merge.confirm_button') }}</button></div>
            </form>
        @else
            <div class="small text-muted" data-merge-blocked>{{ __('movement.merge.blocked') }}</div>
        @endif
    </div>
</div>
