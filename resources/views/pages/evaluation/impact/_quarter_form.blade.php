{{-- Year / quarter picker. $action: the GET URL to reload with the chosen quarter. --}}
<form class="row g-2 align-items-end" method="GET" action="{{ $action }}">
    <div class="col-6 col-md-auto">
        <label class="form-label small fw-semibold" for="impact-year">السنة</label>
        <select id="impact-year" name="year" class="form-select">
            @foreach ($years as $year)
                <option value="{{ $year }}" {{ $quarter['year'] === $year ? 'selected' : '' }}>{{ $year }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-auto">
        <label class="form-label small fw-semibold" for="impact-quarter">الربع</label>
        <select id="impact-quarter" name="quarter" class="form-select">
            @foreach ([1 => 'الأول (كانون الثاني – آذار)', 2 => 'الثاني (نيسان – حزيران)', 3 => 'الثالث (تموز – أيلول)', 4 => 'الرابع (تشرين الأول – كانون الأول)'] as $number => $label)
                <option value="{{ $number }}" {{ $quarter['quarter'] === $number ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-auto d-grid">
        <button type="submit" class="btn btn-primary"><i class="fas fa-filter me-1" aria-hidden="true"></i> عرض</button>
    </div>
</form>
