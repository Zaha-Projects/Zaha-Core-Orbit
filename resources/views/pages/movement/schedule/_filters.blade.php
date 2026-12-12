{{-- Schedule filters (Revision 12 item 4): saved locations from / to / via, "stop name contains", vehicle type, minimum free seats, local time of day; planners also get the status filter. --}}
<div class="card event-card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end" data-schedule-filters>
            <input type="hidden" name="view" value="{{ $view }}">
            @if($view === 'list')
                <div class="col-6 col-md-2"><label class="form-label" for="from-date">{{ __('movement.schedule.from_date') }}</label><input class="form-control" id="from-date" name="from_date" value="{{ $filters['from_date'] ?? $days[0] }}" data-movement-date autocomplete="off"></div>
                <div class="col-6 col-md-2"><label class="form-label" for="to-date">{{ __('movement.schedule.to_date') }}</label><input class="form-control" id="to-date" name="to_date" value="{{ $filters['to_date'] ?? end($days) }}" data-movement-date autocomplete="off"></div>
            @else
                <div class="col-6 col-md-2"><label class="form-label" for="schedule-date">{{ __('movement.schedule.date') }}</label><input class="form-control" id="schedule-date" name="date" value="{{ $anchor->format('Y-m-d') }}" data-movement-date autocomplete="off"></div>
            @endif
            @foreach(['from_location_id' => 'from', 'to_location_id' => 'to', 'via_location_id' => 'via'] as $field => $label)
                <div class="col-6 col-md-2">
                    <label class="form-label" for="schedule-{{ $label }}">{{ __('movement.schedule.'.$label) }}</label>
                    <select class="form-select" id="schedule-{{ $label }}" name="{{ $field }}" data-auto-submit>
                        <option value="">{{ __('movement.common.all') }}</option>
                        @foreach($locations as $location)<option value="{{ $location->id }}" {{ (string) ($filters[$field] ?? '') === (string) $location->id ? 'selected' : '' }}>{{ $location->display_name }}</option>@endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-6 col-md-2"><label class="form-label" for="schedule-stop">{{ __('movement.schedule.stop_name') }}</label><input class="form-control" id="schedule-stop" name="stop_name" maxlength="100" value="{{ $filters['stop_name'] ?? '' }}"></div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="schedule-type">{{ __('movement.overview.type') }}</label>
                <select class="form-select" id="schedule-type" name="vehicle_type_id" data-auto-submit>
                    <option value="">{{ __('movement.common.all') }}</option>
                    @foreach($typeOptions as $type)<option value="{{ $type->id }}" {{ (string) ($filters['vehicle_type_id'] ?? '') === (string) $type->id ? 'selected' : '' }}>{{ $type->display_name }}</option>@endforeach
                </select>
            </div>
            <div class="col-4 col-md-1"><label class="form-label" for="schedule-free">{{ __('movement.schedule.min_free') }}</label><input class="form-control" id="schedule-free" type="number" min="1" max="1000" name="min_free" value="{{ $filters['min_free'] ?? '' }}"></div>
            <div class="col-4 col-md-1"><label class="form-label" for="schedule-time-from">{{ __('movement.schedule.time_from') }}</label><input class="form-control" id="schedule-time-from" name="time_from" value="{{ $filters['time_from'] ?? '' }}" placeholder="HH:MM" dir="ltr"></div>
            <div class="col-4 col-md-1"><label class="form-label" for="schedule-time-to">{{ __('movement.schedule.time_to') }}</label><input class="form-control" id="schedule-time-to" name="time_to" value="{{ $filters['time_to'] ?? '' }}" placeholder="HH:MM" dir="ltr"></div>
            @if($planner)
                <div class="col-6 col-md-2">
                    <label class="form-label" for="schedule-status">{{ __('movement.schedule.status') }}</label>
                    <select class="form-select" id="schedule-status" name="status" data-auto-submit>
                        <option value="">{{ __('movement.schedule.status_default') }}</option>
                        <option value="all" {{ ($filters['status'] ?? '') === 'all' ? 'selected' : '' }}>{{ __('movement.common.all') }}</option>
                        @foreach(['draft', 'scheduled', 'published', 'in_progress', 'completed', 'cancelled', 'merged'] as $status)<option value="{{ $status }}" {{ ($filters['status'] ?? '') === $status ? 'selected' : '' }}>{{ __('movement.trip_statuses.'.$status) }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-6 col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary flex-grow-1">{{ __('movement.common.apply') }}</button>
                <a class="btn btn-link" href="{{ route('movement.schedule', ['view' => $view]) }}">{{ __('movement.common.reset') }}</a>
            </div>
            <div class="col-12 small text-muted">{{ __('movement.availability.timezone_hint', ['timezone' => \App\Modules\Movement\Support\MovementTime::timezone()]) }}</div>
        </form>
    </div>
</div>
