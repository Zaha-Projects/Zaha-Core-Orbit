{{-- View tabs and previous / today / next, keeping the filters. --}}
@php
    $keep = collect($filters)->except(['view', 'date', 'from_date', 'to_date'])->filter(fn ($v) => $v !== null && $v !== '')->all();
    $step = ['day' => 'addDay', 'week' => 'addWeek', 'month' => 'addMonth'][$view] ?? null;
    $back = ['day' => 'subDay', 'week' => 'subWeek', 'month' => 'subMonth'][$view] ?? null;
    $title = match ($view) {
        'day' => $anchor->format('Y-m-d'),
        'week' => $days[0].' – '.end($days),
        'month' => $anchor->format('Y-m'),
        default => $days[0].' – '.end($days),
    };
@endphp
<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
    <ul class="nav nav-pills" role="tablist">
        @foreach(\App\Modules\Movement\Http\Controllers\ScheduleController::VIEWS as $option)
            <li class="nav-item"><a class="nav-link {{ $view === $option ? 'active' : '' }}" href="{{ route('movement.schedule', $keep + ['view' => $option] + ($option === 'list' ? [] : ['date' => $anchor->format('Y-m-d')])) }}" data-view-link="{{ $option }}">{{ __('movement.schedule.views.'.$option) }}</a></li>
        @endforeach
    </ul>
    <div class="d-flex align-items-center gap-2">
        @if($step)
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('movement.schedule', $keep + ['view' => $view, 'date' => $anchor->{$back}()->format('Y-m-d')]) }}" aria-label="{{ __('movement.schedule.previous') }}" data-nav="previous"><i class="fas fa-chevron-{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}"></i></a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('movement.schedule', $keep + ['view' => $view]) }}">{{ __('movement.schedule.today') }}</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('movement.schedule', $keep + ['view' => $view, 'date' => $anchor->{$step}()->format('Y-m-d')]) }}" aria-label="{{ __('movement.schedule.next') }}" data-nav="next"><i class="fas fa-chevron-{{ app()->getLocale() === 'ar' ? 'left' : 'right' }}"></i></a>
        @endif
        <strong data-range-title>{{ $title }}</strong>
    </div>
</div>
