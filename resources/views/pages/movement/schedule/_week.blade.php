{{-- Week view (Sunday → Saturday): one column per local day; a trip appears on every day it overlaps. --}}
<div class="row row-cols-1 row-cols-md-7 g-2" data-week>
    @foreach($days as $day)
        <div class="col" data-day="{{ $day }}">
            <div class="border rounded p-1 h-100">
                <a class="small fw-bold d-block mb-1" href="{{ route('movement.schedule', ['view' => 'day', 'date' => $day]) }}">{{ __('movement.schedule.weekdays.'.\Carbon\CarbonImmutable::parse($day)->dayOfWeek) }} {{ substr($day, 5) }}</a>
                @forelse($byDay[$day] as $row)
                    @include('pages.movement.schedule._chip')
                @empty
                    <div class="small text-muted">—</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>
