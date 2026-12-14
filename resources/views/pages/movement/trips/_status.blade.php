@php($badge = ['draft' => 'secondary', 'scheduled' => 'primary', 'published' => 'success', 'in_progress' => 'info', 'completed' => 'success', 'cancelled' => 'dark', 'merged' => 'warning'][$trip->status] ?? 'secondary')
<span class="badge bg-{{ $badge }}">{{ __('movement.trip_statuses.'.$trip->status) }}</span>
