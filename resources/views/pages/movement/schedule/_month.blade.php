{{-- Month view: weeks Sunday → Saturday covering the month; up to 3 chips per day and "+N more" linking to that day. --}}
@php($month = $anchor->format('Y-m'))
<div class="d-none d-md-grid" style="grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .25rem" aria-hidden="true">
    @foreach(range(0, 6) as $weekday)<div class="small text-muted text-center">{{ __('movement.schedule.weekdays.'.$weekday) }}</div>@endforeach
</div>
<div class="d-grid" style="grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .25rem" data-month>
    @foreach($days as $day)
        @php($items = $byDay[$day])
        <div class="border rounded p-1 {{ str_starts_with($day, $month) ? '' : 'bg-light text-muted' }}" data-day="{{ $day }}" style="min-height: 5rem">
            <a class="small fw-bold" href="{{ route('movement.schedule', ['view' => 'day', 'date' => $day]) }}">{{ (int) substr($day, 8) }}</a>
            @foreach(array_slice($items, 0, 3) as $row)
                @include('pages.movement.schedule._chip')
            @endforeach
            @if(count($items) > 3)
                <a class="small" href="{{ route('movement.schedule', ['view' => 'day', 'date' => $day]) }}" data-more="{{ count($items) - 3 }}">{{ __('movement.schedule.more', ['count' => count($items) - 3]) }}</a>
            @endif
        </div>
    @endforeach
</div>
