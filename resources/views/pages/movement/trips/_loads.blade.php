{{-- Section loads (§11.1–11.3): passengers on board between consecutive stops against the seats offered. --}}
<div class="card event-card mb-4" id="trip-loads">
    <div class="card-body">
        <h2 class="event-section-title"><i class="fas fa-users"></i> {{ __('movement.trips.loads') }}</h2>
        @if($loads === [])
            @include('pages.movement.partials.empty', ['text' => __('movement.trips.no_sections')])
        @else
            @php($byStop = $stops->keyBy('sequence'))
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" data-section-loads>
                    <thead><tr><th>{{ __('movement.trips.section') }}</th><th>{{ __('movement.trips.load') }}</th><th>{{ __('movement.trips.free') }}</th></tr></thead>
                    <tbody>
                    @foreach($loads as $k => $load)
                        @php($over = $trip->seat_capacity !== null && $load > $trip->seat_capacity)
                        <tr class="{{ $over ? 'table-danger' : '' }}" data-section="{{ $k }}">
                            <td>{{ $byStop[$k]->name ?? $k }} → {{ $byStop[$k + 1]->name ?? $k + 1 }}</td>
                            <td>{{ $load }} / {{ $trip->seat_capacity ?? '—' }}</td>
                            <td>{{ $trip->seat_capacity !== null ? $trip->seat_capacity - $load : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
