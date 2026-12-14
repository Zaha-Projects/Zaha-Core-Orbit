{{-- Keyless Google Maps (§9.2 options 1 + 2; D10 not needed in Phase 5): directions link with waypoints and an embedded preview. --}}
<div class="card event-card mb-4" id="trip-map">
    <div class="card-body">
        <h2 class="event-section-title"><i class="fas fa-map"></i> {{ __('movement.trips.maps') }}</h2>
        @if($mapsUrl)
            <a class="btn btn-outline-primary mb-3" href="{{ $mapsUrl }}" target="_blank" rel="noopener" data-maps-link><i class="fas fa-up-right-from-square"></i> {{ __('movement.trips.open_in_maps') }}</a>
            <div class="ratio ratio-16x9">
                <iframe src="{{ $embedUrl }}" title="{{ __('movement.trips.map_preview') }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" data-maps-embed></iframe>
            </div>
            <div class="form-text">{{ __('movement.trips.keyless_note') }}</div>
        @else
            @include('pages.movement.partials.empty', ['text' => __('movement.trips.map_unavailable')])
        @endif
    </div>
</div>
