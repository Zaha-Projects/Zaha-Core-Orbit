{{-- Ordered stops (§9.1 step 2): add, edit, remove, reorder. Running time and distance belong to the section ending at a stop. --}}
<div class="card event-card mb-4" id="trip-stops">
    <div class="card-body">
        <h2 class="event-section-title"><i class="fas fa-location-dot"></i> {{ __('movement.trips.stops') }}</h2>
        @if($stops->isEmpty())
            @include('pages.movement.partials.empty', ['text' => __('movement.trips.no_stops')])
        @else
            <ol class="list-unstyled mb-3" data-stop-list>
                @foreach($stops as $stop)
                    <li class="border rounded p-2 mb-2" data-stop-id="{{ $stop->id }}" @if($editable && $stops->count() > 1) draggable="true" title="{{ __('movement.trips.drag_hint') }}" @endif>
                        <div class="d-flex justify-content-between gap-2 flex-wrap">
                            <div>
                                <strong>{{ $stop->sequence }}. {{ $stop->name }}</strong>
                                @if($stop->maps_url) <a href="{{ $stop->maps_url }}" target="_blank" rel="noopener"><i class="fas fa-map"></i></a>@endif
                                @if($stop->address)<div class="small text-muted">{{ $stop->address }}</div>@endif
                                <div class="small">
                                    @if($stop->allows_pickup)<span class="badge bg-light text-dark">{{ __('movement.trips.pickup') }}</span>@endif
                                    @if($stop->allows_drop_off)<span class="badge bg-light text-dark">{{ __('movement.trips.drop_off') }}</span>@endif
                                    @if($stop->sequence > 1)
                                        <span class="text-muted">· {{ __('movement.trips.running_short', ['minutes' => $stop->running_seconds_from_previous !== null ? intdiv($stop->running_seconds_from_previous, 60) : '—']) }}</span>
                                        @if($stop->distance_m_from_previous !== null)<span class="text-muted">· {{ __('movement.trips.distance_short', ['km' => round($stop->distance_m_from_previous / 1000, 1)]) }}</span>@endif
                                    @endif
                                </div>
                            </div>
                            <div class="small text-end">
                                <div>{{ __('movement.trips.planned_arrival') }}: {{ $local($stop->planned_arrival_at) }}</div>
                                <div>{{ __('movement.trips.planned_departure') }}: {{ $local($stop->planned_departure_at) }}</div>
                            </div>
                        </div>
                        @if($editable)
                            <div class="d-flex gap-2 flex-wrap mt-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-stop-move="up" aria-label="{{ __('movement.trips.move_up') }}"><i class="fas fa-arrow-up"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-stop-move="down" aria-label="{{ __('movement.trips.move_down') }}"><i class="fas fa-arrow-down"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#stop-edit-{{ $stop->id }}">{{ __('movement.common.edit') }}</button>
                                <form method="POST" action="{{ route('movement.trips.stops.destroy', [$trip, $stop]) }}" data-confirm="{{ __('movement.trips.confirm_remove_stop') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">{{ __('movement.trips.remove_stop') }}</button></form>
                            </div>
                            <form method="POST" action="{{ route('movement.trips.stops.update', [$trip, $stop]) }}" class="collapse row g-2 mt-2" id="stop-edit-{{ $stop->id }}">
                                @csrf @method('PUT')
                                <div class="col-12 col-md-4"><label class="form-label">{{ __('movement.trips.stop_name') }}</label><input class="form-control" name="name" value="{{ $stop->name }}" maxlength="255" required></div>
                                <div class="col-12 col-md-4"><label class="form-label">{{ __('movement.trips.address') }}</label><input class="form-control" name="address" value="{{ $stop->address }}" maxlength="500"></div>
                                <div class="col-12 col-md-4"><label class="form-label">{{ __('movement.trips.maps_url') }}</label><input class="form-control" name="maps_url" value="{{ $stop->maps_url }}" maxlength="2048" type="url"></div>
                                @if($stop->sequence > 1)
                                    <div class="col-6 col-md-3"><label class="form-label">{{ __('movement.trips.running_minutes') }}</label><input class="form-control" name="running_minutes" type="number" min="1" max="1440" value="{{ $stop->running_seconds_from_previous !== null ? intdiv($stop->running_seconds_from_previous, 60) : '' }}"></div>
                                    <div class="col-6 col-md-3"><label class="form-label">{{ __('movement.trips.distance_km') }}</label><input class="form-control" name="distance_km" type="number" min="0" step="0.1" value="{{ $stop->distance_m_from_previous !== null ? round($stop->distance_m_from_previous / 1000, 1) : '' }}"></div>
                                @endif
                                <div class="col-12 col-md-6 d-flex gap-3 align-items-end">
                                    <input type="hidden" name="allows_pickup" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="allows_pickup" value="1" {{ $stop->allows_pickup ? 'checked' : '' }}> {{ __('movement.trips.pickup') }}</label>
                                    <input type="hidden" name="allows_drop_off" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="allows_drop_off" value="1" {{ $stop->allows_drop_off ? 'checked' : '' }}> {{ __('movement.trips.drop_off') }}</label>
                                </div>
                                <div class="col-12"><button class="btn btn-sm btn-primary">{{ __('movement.common.save') }}</button></div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if($editable && $stops->count() > 1)
                <form method="POST" action="{{ route('movement.trips.stops.reorder', $trip) }}" class="d-none mb-3" data-reorder-form>
                    @csrf @method('PUT')
                    <div data-reorder-inputs></div>
                    <div class="form-text mb-2">{{ __('movement.trips.reorder_hint') }}</div>
                    <button class="btn btn-sm btn-primary">{{ __('movement.trips.save_order') }}</button>
                </form>
            @endif
        @endif

        @if($editable)
            <h3 class="h6 mt-3">{{ __('movement.trips.add_stop') }}</h3>
            <form method="POST" action="{{ route('movement.trips.stops.store', $trip) }}" class="row g-2" data-add-stop-form>
                @csrf
                <div class="col-12 col-md-4">
                    <label class="form-label" for="stop-location">{{ __('movement.trips.saved_location') }}</label>
                    <select class="form-select" id="stop-location" name="location_id" data-stop-location>
                        <option value="">{{ __('movement.trips.custom_place') }}</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" {{ (string) old('location_id') === (string) $location->id ? 'selected' : '' }}>{{ $location->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4" data-custom-place><label class="form-label" for="stop-name">{{ __('movement.trips.stop_name') }}</label><input class="form-control" id="stop-name" name="name" value="{{ old('name') }}" maxlength="255"></div>
                <div class="col-12 col-md-4" data-custom-place><label class="form-label" for="stop-address">{{ __('movement.trips.address') }}</label><input class="form-control" id="stop-address" name="address" value="{{ old('address') }}" maxlength="500"></div>
                <div class="col-12 col-md-6" data-custom-place><label class="form-label" for="stop-maps-url">{{ __('movement.trips.maps_url') }}</label><input class="form-control" id="stop-maps-url" name="maps_url" type="url" value="{{ old('maps_url') }}" maxlength="2048"><div class="form-text">{{ __('movement.trips.maps_url_hint') }}</div></div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="stop-position">{{ __('movement.trips.position') }}</label>
                    <select class="form-select" id="stop-position" name="position">
                        <option value="">{{ __('movement.trips.append') }}</option>
                        @foreach($stops as $stop)<option value="{{ $stop->sequence }}">{{ __('movement.trips.before_stop', ['stop' => $stop->sequence.'. '.$stop->name]) }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3"><label class="form-label" for="stop-running">{{ __('movement.trips.running_minutes') }}</label><input class="form-control" id="stop-running" name="running_minutes" type="number" min="1" max="1440" value="{{ old('running_minutes') }}"></div>
                <div class="col-6 col-md-3"><label class="form-label" for="stop-distance">{{ __('movement.trips.distance_km') }}</label><input class="form-control" id="stop-distance" name="distance_km" type="number" min="0" step="0.1" value="{{ old('distance_km') }}"></div>
                <div class="col-6 col-md-3"><label class="form-label" for="stop-next-running">{{ __('movement.trips.next_running_minutes') }}</label><input class="form-control" id="stop-next-running" name="next_running_minutes" type="number" min="1" max="1440" value="{{ old('next_running_minutes') }}"><div class="form-text">{{ __('movement.trips.next_running_hint') }}</div></div>
                <div class="col-12 d-flex gap-3">
                    <input type="hidden" name="allows_pickup" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="allows_pickup" value="1" checked> {{ __('movement.trips.pickup') }}</label>
                    <input type="hidden" name="allows_drop_off" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="allows_drop_off" value="1" checked> {{ __('movement.trips.drop_off') }}</label>
                </div>
                <div class="col-12"><button class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('movement.trips.add_stop') }}</button></div>
            </form>
        @endif
    </div>
</div>
