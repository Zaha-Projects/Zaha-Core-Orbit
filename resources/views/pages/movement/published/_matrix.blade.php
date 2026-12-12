{{--
    Pickup × drop-off seat matrix (§11.2–11.3, screen 10): free seats for every ride the route allows, pickup before
    drop-off. Rows are pickup stops, columns drop-off stops, in route order. Params: $stops, $matrix.
--}}
@php
    $pickups = $stops->filter(fn ($s) => $s->allows_pickup && $s->sequence < $stops->count())->values();
    $dropoffs = $stops->filter(fn ($s) => $s->allows_drop_off && $s->sequence > 1)->values();
@endphp
@if($matrix === [] || $pickups->isEmpty() || $dropoffs->isEmpty())
    @include('pages.movement.partials.empty', ['text' => __('movement.published.no_matrix')])
@else
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle text-center mb-0" data-seat-matrix>
            <thead>
                <tr>
                    <th class="text-start">{{ __('movement.published.from_to') }}</th>
                    @foreach($dropoffs as $dropoff)<th>{{ $dropoff->name }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($pickups as $pickup)
                    <tr>
                        <th class="text-start">{{ $pickup->name }}</th>
                        @foreach($dropoffs as $dropoff)
                            @if($dropoff->sequence > $pickup->sequence)
                                @php($free = $matrix[$pickup->sequence][$dropoff->sequence] ?? 0)
                                <td class="{{ $free > 0 ? '' : 'table-danger' }}" data-pickup="{{ $pickup->sequence }}" data-dropoff="{{ $dropoff->sequence }}">{{ max(0, $free) }}</td>
                            @else
                                <td class="text-muted">—</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
