{{-- One trip in a week or month cell: real local times (a midnight-crossing trip shows its full times on both days). --}}
<a class="d-block small border rounded px-1 mb-1 text-reset text-decoration-none {{ $row['status'] === 'published' ? 'border-success' : 'border-secondary' }}" href="{{ $row['url'] }}" data-chip="{{ $row['id'] }}" title="{{ $row['route'] }}">
    <span dir="ltr">{{ $row['departure']->format('H:i') }}–{{ $row['arrival']->format('H:i') }}</span>@if($row['continues_before'] || $row['continues_after']) <i class="fas fa-moon" aria-label="{{ __('movement.schedule.crosses_midnight') }}"></i>@endif
    <span class="d-block text-truncate">{{ $row['route'] }}</span>
</a>
