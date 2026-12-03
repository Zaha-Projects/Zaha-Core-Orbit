{{--
    Joining controls (Phase 6, Revision 10 items 4–6): the per-trip joining switch and the booking close time, shown as
    automatic (planned departure − the configured minutes) or manual, with a reset to automatic. Needs trips.plan and
    an editable trip. Joining is closed whenever the trip is not published.
--}}
@php($closeMinutes = (int) config('movement.booking.close_minutes_before_departure'))
<div class="card event-card mb-4" id="trip-publication">
    <div class="card-body d-flex flex-column gap-3">
        <h2 class="event-section-title mb-0"><i class="fas fa-ticket"></i> {{ __('movement.trips.joining_title') }}</h2>
        <dl class="row mb-0 small">
            <dt class="col-6 col-md-3">{{ __('movement.trips.allows_join') }}</dt>
            <dd class="col-6 col-md-3" data-allows-join="{{ $trip->allows_join ? '1' : '0' }}">{{ $trip->allows_join ? __('movement.trips.joining_on') : __('movement.trips.joining_off') }}</dd>
            <dt class="col-6 col-md-3">{{ __('movement.trips.booking_close') }}</dt>
            <dd class="col-6 col-md-3" data-booking-close="{{ $trip->booking_closes_manually ? 'manual' : 'automatic' }}">
                @if($trip->booking_closes_manually)
                    {{ $local($trip->booking_closes_at) }} <span class="badge bg-info text-dark">{{ __('movement.trips.close_manual') }}</span>
                @elseif($trip->booking_closes_at)
                    {{ $local($trip->booking_closes_at) }} <span class="badge bg-light text-dark">{{ __('movement.trips.close_automatic') }}</span>
                @else
                    {{ __('movement.trips.close_on_publish', ['minutes' => $closeMinutes, 'time' => $local($automaticClose)]) }}
                @endif
            </dd>
        </dl>
        @if(! $joiningEnabled)<div class="alert alert-warning small mb-0" role="status">{{ __('movement.trips.errors.joining_disabled') }}</div>@endif
        @if($editable)
            <div class="row g-3">
                <form method="POST" action="{{ route('movement.trips.joining', $trip) }}" class="col-12 col-md-4">
                    @csrf @method('PUT')
                    <input type="hidden" name="allows_join" value="{{ $trip->allows_join ? 0 : 1 }}">
                    <button class="btn btn-sm {{ $trip->allows_join ? 'btn-outline-warning' : 'btn-outline-success' }} w-100">{{ $trip->allows_join ? __('movement.trips.joining_turn_off') : __('movement.trips.joining_turn_on') }}</button>
                </form>
                <form method="POST" action="{{ route('movement.trips.booking-close', $trip) }}" class="col-12 col-md-8 d-flex gap-2 align-items-start">
                    @csrf @method('PUT')
                    <input class="form-control form-control-sm" name="booking_closes_at" value="{{ old('booking_closes_at', $trip->booking_closes_manually ? $local($trip->booking_closes_at) : '') }}" data-movement-datetime autocomplete="off" placeholder="YYYY-MM-DD HH:MM" aria-label="{{ __('movement.trips.booking_close') }}" required>
                    <button class="btn btn-sm btn-outline-primary text-nowrap">{{ __('movement.trips.close_set_manual') }}</button>
                </form>
                @if($trip->booking_closes_manually)
                    <form method="POST" action="{{ route('movement.trips.booking-close', $trip) }}" class="col-12">
                        @csrf @method('PUT')
                        <input type="hidden" name="automatic" value="1">
                        <button class="btn btn-sm btn-link px-0">{{ __('movement.trips.close_reset', ['minutes' => $closeMinutes]) }}</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
