{{-- Year / month picker. $action: GET URL; $tab: optional tab to keep. --}}
<form class="row g-2 align-items-end" method="GET" action="{{ $action }}">
    @isset($tab)<input type="hidden" name="tab" value="{{ $tab }}">@endisset
    <div class="col-6 col-md-auto">
        <label class="form-label small fw-semibold" for="sheet-year">السنة</label>
        <select id="sheet-year" name="year" class="form-select">
            @foreach ($years as $year)
                <option value="{{ $year }}" {{ $period['year'] === $year ? 'selected' : '' }}>{{ $year }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-auto">
        <label class="form-label small fw-semibold" for="sheet-month">الشهر</label>
        <select id="sheet-month" name="month" class="form-select">
            @foreach ($sheet->months() as $number => $name)
                <option value="{{ $number }}" {{ $period['month'] === $number ? 'selected' : '' }}>{{ $number }} — {{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-auto d-grid">
        <button type="submit" class="btn btn-primary"><i class="fas fa-filter me-1" aria-hidden="true"></i> عرض</button>
    </div>
</form>
