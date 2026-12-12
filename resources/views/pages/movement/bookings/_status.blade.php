@php($badge = ['pending' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger', 'cancelled' => 'dark', 'no_show' => 'secondary'][$booking->status] ?? 'secondary')
<span class="badge bg-{{ $badge }}">{{ __('movement.booking_statuses.'.$booking->status) }}</span>
