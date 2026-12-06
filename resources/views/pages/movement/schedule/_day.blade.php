{{--
    Day view (Revision 12 item 2): one row per trip on a 24-hour axis, labelled with the route and the vehicle type —
    never one row per vehicle (D7). A trip crossing midnight is cut at the day's edges and keeps its real times.
--}}
@php($rowsToday = $byDay[$days[0]] ?? [])
<div class="d-flex justify-content-between small text-muted mb-1" dir="ltr" aria-hidden="true">@foreach([0, 6, 12, 18, 24] as $hour)<span>{{ sprintf('%02d:00', $hour) }}</span>@endforeach</div>
@forelse($rowsToday as $row)
    <div class="border-top py-2" data-day-row="{{ $row['id'] }}">
        <div class="d-flex justify-content-between small gap-2 flex-wrap">
            <a href="{{ $row['url'] }}"><strong>{{ $row['route'] }}</strong></a>
            <span>{{ $row['type'] ?? '—' }} · <span dir="ltr">{{ $row['departure']->format('Y-m-d H:i') }} → {{ $row['arrival']->format('Y-m-d H:i') }}</span> · @include('pages.movement.schedule._status')</span>
        </div>
        <div class="position-relative bg-light rounded mt-1" style="height: 1rem" dir="ltr">
            <div class="position-absolute top-0 h-100 rounded {{ $row['status'] === 'published' ? 'bg-success' : 'bg-secondary' }}" style="left: {{ $row['start_pct'] }}%; width: {{ $row['width_pct'] }}%" data-bar data-start="{{ $row['start_pct'] }}" data-width="{{ $row['width_pct'] }}"></div>
        </div>
        @if($row['continues_before'] || $row['continues_after'])<div class="small text-muted">{{ __('movement.schedule.crosses_midnight') }}</div>@endif
    </div>
@empty
    @include('pages.movement.partials.empty', ['text' => __('movement.schedule.empty')])
@endforelse
