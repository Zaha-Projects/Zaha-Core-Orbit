@extends('layouts.app')

@section('title', __('movement.bookings.my_title'))

{{-- My bookings (plan §16 screen 12, own part): join bookings and bookings made for the user's requests. --}}
@section('content')
<div class="event-module movement-module" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-movement-bookings>
    @include('pages.movement.partials.header', ['icon' => 'fa-ticket', 'title' => __('movement.bookings.my_title'), 'subtitle' => __('movement.bookings.my_subtitle')])
    @include('pages.movement.partials.alerts')
    @if(session('info'))<div class="alert alert-info" role="status">{{ session('info') }}</div>@endif

    <div class="card event-card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end mb-3">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="booking-status">{{ __('movement.bookings.status') }}</label>
                    <select class="form-select" id="booking-status" name="status">
                        <option value="">{{ __('movement.common.all') }}</option>
                        @foreach(['pending', 'confirmed', 'rejected', 'cancelled', 'no_show'] as $option)
                            <option value="{{ $option }}" {{ $status === $option ? 'selected' : '' }}>{{ __('movement.booking_statuses.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2"><button class="btn btn-outline-primary w-100">{{ __('movement.common.apply') }}</button></div>
                <div class="col-12 col-md-6 text-md-end"><a href="{{ route('movement.published.index') }}"><i class="fas fa-calendar-days"></i> {{ __('movement.published.title') }}</a></div>
            </form>
            @if($bookings->isEmpty())
                @include('pages.movement.partials.empty', ['text' => __('movement.bookings.my_empty')])
            @else
                @include('pages.movement.bookings._own_list', ['bookings' => $bookings, 'withTrip' => true])
                <div class="mt-3">{{ $bookings->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection

@include('pages.movement.bookings._assets')
