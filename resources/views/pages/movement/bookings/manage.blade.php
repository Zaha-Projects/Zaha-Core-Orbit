@extends('layouts.app')

@section('title', __('movement.bookings.manage_title'))

{{--
    Booking management (plan §16 screen 12, manager part; movement.bookings.manage): every booking, pending first.
    Confirm/reject pending bookings (manager_approval mode, D5) and cancel any active join booking with a reason.
    Request bookings are changed in the planner (allocation), not here.
--}}
@php($local = fn ($value) => $value ? \App\Modules\Movement\Support\MovementTime::toLocal($value)->format('Y-m-d H:i') : '—')

@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-bookings>
    @include('pages.movement.partials.header', ['icon' => 'fa-list-check', 'title' => __('movement.bookings.manage_title'), 'subtitle' => __($approvalMode ? 'movement.bookings.mode_approval' : 'movement.bookings.mode_auto')])
    @include('pages.movement.partials.alerts')

    <div class="card event-card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end mb-3">
                <div class="col-12 col-md-3">
                    <label class="form-label" for="manage-status">{{ __('movement.bookings.status') }}</label>
                    <select class="form-select" id="manage-status" name="status">
                        <option value="">{{ __('movement.common.all') }}</option>
                        @foreach(['pending', 'confirmed', 'rejected', 'cancelled', 'no_show'] as $option)
                            <option value="{{ $option }}" {{ ($filters['status'] ?? null) === $option ? 'selected' : '' }}>{{ __('movement.booking_statuses.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="manage-source">{{ __('movement.bookings.source') }}</label>
                    <select class="form-select" id="manage-source" name="source">
                        <option value="">{{ __('movement.common.all') }}</option>
                        @foreach(['join', 'request', 'manager'] as $option)
                            <option value="{{ $option }}" {{ ($filters['source'] ?? null) === $option ? 'selected' : '' }}>{{ __('movement.bookings.sources.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="manage-trip">{{ __('movement.trips.reference') }}</label>
                    <input class="form-control" id="manage-trip" name="trip" value="{{ $filters['trip'] ?? '' }}" placeholder="MT-…" dir="ltr">
                </div>
                <div class="col-12 col-md-3"><button class="btn btn-outline-primary w-100">{{ __('movement.common.apply') }}</button></div>
            </form>

            @if($bookings->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.bookings.manage_empty')])
            @else
                <div class="d-flex flex-column gap-2">
                    @foreach($bookings as $booking)
                        @php($active = in_array($booking->status, ['pending', 'confirmed'], true))
                        <div class="border rounded p-2" data-booking="{{ $booking->id }}">
                            <div class="d-flex justify-content-between gap-2 flex-wrap">
                                <div>
                                    <a href="{{ route('movement.trips.show', $booking->trip) }}"><strong>{{ $booking->trip?->reference_no }}</strong></a>
                                    <span class="text-muted small">· {{ $local($booking->trip?->planned_departure_at) }} · @include('pages.movement.trips._status', ['trip' => $booking->trip])</span>
                                    <div class="small">{{ $booking->pickupStop?->name }} → {{ $booking->dropoffStop?->name }} · <i class="fas fa-users"></i> {{ $booking->passenger_count }}</div>
                                    <div class="small text-muted">
                                        {{ $booking->bookedBy?->name }} · {{ $booking->source === 'request' && $booking->requestLeg?->request ? __('movement.bookings.via_request', ['reference' => $booking->requestLeg->request->reference_no]) : __('movement.bookings.sources.'.$booking->source) }}
                                        @if($booking->contact_phone) · <span dir="ltr">{{ $booking->contact_phone }}</span>@endif
                                        @if($booking->context_label) · {{ $booking->context_label }}@endif
                                        · {{ $local($booking->created_at) }}
                                    </div>
                                    @if($booking->notes)<div class="small fst-italic">{{ $booking->notes }}</div>@endif
                                    @if($booking->decision_comment)<div class="small">{{ __('movement.bookings.comment') }}: “{{ $booking->decision_comment }}”</div>@endif
                                    @if($booking->cancellation_reason)<div class="small">{{ __('movement.bookings.cancel_reason') }}: “{{ $booking->cancellation_reason }}”</div>@endif
                                </div>
                                <div>@include('pages.movement.bookings._status', ['booking' => $booking])</div>
                            </div>
                            @if($booking->source === 'join' && $active)
                                <div class="row g-2 mt-1">
                                    @if($booking->status === 'pending')
                                        <div class="col-12 col-md-2">
                                            <form method="POST" action="{{ route('movement.bookings.confirm', $booking) }}">@csrf<button class="btn btn-sm btn-success w-100">{{ __('movement.bookings.confirm') }}</button></form>
                                        </div>
                                        <form method="POST" action="{{ route('movement.bookings.reject', $booking) }}" class="col-12 col-md-5 d-flex gap-2">
                                            @csrf
                                            <input class="form-control form-control-sm" name="comment" maxlength="2000" required placeholder="{{ __('movement.bookings.reject_comment') }}" aria-label="{{ __('movement.bookings.reject_comment') }}">
                                            <button class="btn btn-sm btn-outline-warning">{{ __('movement.bookings.reject') }}</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('movement.bookings.manager-cancel', $booking) }}" class="col-12 col-md-5 d-flex gap-2" data-confirm="{{ __('movement.bookings.confirm_manager_cancel') }}">
                                        @csrf
                                        <input class="form-control form-control-sm" name="reason" maxlength="2000" required placeholder="{{ __('movement.bookings.cancel_reason') }}" aria-label="{{ __('movement.bookings.cancel_reason') }}">
                                        <button class="btn btn-sm btn-outline-danger">{{ __('movement.bookings.cancel') }}</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="mt-3">{{ $bookings->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection

@include('pages.movement.bookings._assets')
