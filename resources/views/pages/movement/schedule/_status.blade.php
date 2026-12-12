@php($badge = ['draft' => 'secondary', 'scheduled' => 'primary', 'published' => 'success', 'in_progress' => 'info', 'completed' => 'success', 'cancelled' => 'dark', 'merged' => 'warning'][$row['status']] ?? 'secondary')
<span class="badge bg-{{ $badge }}">{{ __('movement.trip_statuses.'.$row['status']) }}</span>
