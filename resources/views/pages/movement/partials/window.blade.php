{{-- Local time window form (§9.5; Revision 12 item 10). Params: $window [from, until] local strings, optional $fieldsView (extra filter fields). --}}
<form method="GET" class="row g-2 align-items-end" data-movement-window>
    <div class="col-6 col-md-3">
        <label class="form-label" for="window-from">{{ __('movement.availability.from') }}</label>
        <input class="form-control" id="window-from" name="from" value="{{ request('from', $window[0]) }}" data-movement-datetime autocomplete="off" placeholder="YYYY-MM-DD HH:MM">
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label" for="window-until">{{ __('movement.availability.until') }}</label>
        <input class="form-control" id="window-until" name="until" value="{{ request('until', $window[1]) }}" data-movement-datetime autocomplete="off" placeholder="YYYY-MM-DD HH:MM">
    </div>
    @isset($fieldsView)@include($fieldsView)@endisset
    <div class="col-12 col-md-2"><button class="btn btn-outline-primary w-100">{{ __('movement.common.apply') }}</button></div>
    <div class="col-12 small text-muted">{{ __('movement.availability.timezone_hint', ['timezone' => \App\Modules\Movement\Support\MovementTime::timezone()]) }}</div>
</form>
