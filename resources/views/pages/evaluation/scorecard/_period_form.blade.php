@php($in = $period['input'])
<form class="row g-2 align-items-end" method="GET" data-scorecard-period>
    <div class="col-md-2"><label class="form-label" for="sc-period">نوع التقييم</label>
        <select id="sc-period" name="period" class="form-select">@foreach ($periods as $key => $label)<option value="{{ $key }}" {{ $period['type'] === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label" for="sc-year">السنة</label><input id="sc-year" type="number" name="year" class="form-control" value="{{ $in['year'] ?? now()->year }}" min="2000" max="2100"></div>
    <div class="col-md-2" data-period-field="monthly"><label class="form-label" for="sc-month">الشهر</label><select id="sc-month" name="month" class="form-select">@for ($m = 1; $m <= 12; $m++)<option value="{{ $m }}" {{ (int) ($in['month'] ?? now()->month) === $m ? 'selected' : '' }}>{{ $m }}</option>@endfor</select></div>
    <div class="col-md-2" data-period-field="quarterly"><label class="form-label" for="sc-quarter">الربع</label><select id="sc-quarter" name="quarter" class="form-select">@for ($q = 1; $q <= 4; $q++)<option value="{{ $q }}" {{ (int) ($in['quarter'] ?? now()->quarter) === $q ? 'selected' : '' }}>{{ $q }}</option>@endfor</select></div>
    <div class="col-md-2" data-period-field="semiannual"><label class="form-label" for="sc-half">النصف</label><select id="sc-half" name="half" class="form-select"><option value="1" {{ (int) ($in['half'] ?? 1) === 1 ? 'selected' : '' }}>الأول</option><option value="2" {{ (int) ($in['half'] ?? 1) === 2 ? 'selected' : '' }}>الثاني</option></select></div>
    <div class="col-md-2" data-period-field="custom"><label class="form-label" for="sc-from">من</label><input id="sc-from" type="date" name="from" class="form-control" value="{{ $in['from'] ?? '' }}"></div>
    <div class="col-md-2" data-period-field="custom"><label class="form-label" for="sc-to">إلى</label><input id="sc-to" type="date" name="to" class="form-control" value="{{ $in['to'] ?? '' }}"></div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary">عرض</button></div>
</form>
<script>
(function () {
    var form = document.currentScript.previousElementSibling, select = form.querySelector('[name=period]');
    function sync() { form.querySelectorAll('[data-period-field]').forEach(function (el) { var on = el.dataset.periodField === select.value; el.hidden = !on; el.querySelectorAll('input,select').forEach(function (i) { i.disabled = !on; }); }); }
    select.addEventListener('change', sync); sync();
})();
</script>
