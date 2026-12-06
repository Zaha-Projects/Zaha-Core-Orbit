{{-- List view (default; also the mobile view): one row per trip. --}}
@if($rows->isEmpty())
    @include('pages.movement.partials.empty', ['text' => __('movement.schedule.empty')])
@else
    <div class="table-responsive d-none d-md-block">
        <table class="table align-middle mb-0" data-schedule-list>
            <thead><tr>
                <th>{{ __('movement.trips.departure') }}</th><th>{{ __('movement.trips.arrival') }}</th><th>{{ __('movement.trips.route') }}</th>
                <th>{{ __('movement.published.vehicle_type') }}</th><th>{{ __('movement.trips.seats') }}</th><th>{{ __('movement.schedule.booked') }}</th>
                <th>{{ __('movement.schedule.free') }}</th><th>{{ __('movement.trips.status') }}</th>
            </tr></thead>
            <tbody>
            @foreach($rows as $row)
                <tr data-trip="{{ $row['id'] }}">
                    <td>{{ $row['departure']->format('Y-m-d H:i') }}</td>
                    <td>{{ $row['arrival']->format('Y-m-d H:i') }}</td>
                    <td><a href="{{ $row['url'] }}">{{ $row['route'] }}</a><div class="small text-muted">{{ implode(' · ', $row['stops']) }}</div></td>
                    <td>{{ $row['type'] ?? '—' }}</td>
                    <td>{{ $row['seats'] ?? '—' }}</td>
                    <td>{{ $row['booked'] }}</td>
                    <td>{{ $row['free'] ?? '—' }}</td>
                    <td>@include('pages.movement.schedule._status')</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="d-md-none d-flex flex-column gap-2">
        @foreach($rows as $row)
            <a class="border rounded p-2 text-reset text-decoration-none" href="{{ $row['url'] }}" data-trip-card="{{ $row['id'] }}">
                <div class="d-flex justify-content-between"><strong>{{ $row['departure']->format('Y-m-d H:i') }}</strong>@include('pages.movement.schedule._status')</div>
                <div class="small">{{ $row['route'] }}</div>
                <div class="small text-muted">{{ $row['type'] ?? '—' }} · {{ __('movement.published.free_count', ['count' => $row['free'] ?? 0]) }}</div>
            </a>
        @endforeach
    </div>
@endif
