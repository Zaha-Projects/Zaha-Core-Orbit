{{--
    Rating select. $name (form name), $key (dot key for old()/errors), $options (value => label),
    $stored (saved value), $label (accessible name). Optional: $percent (default true), $attr (data-* attribute name; not $data, which the parent page already uses),
    $placeholder, $small (default true).
--}}
@php($current = old($key, $stored))
<select id="{{ $id ?? 'f-'.str_replace('.', '-', $key) }}" name="{{ $name }}"
        class="form-select {{ ($small ?? true) ? 'form-select-sm' : '' }} @error($key) is-invalid @enderror"
        aria-label="{{ $label }}" @isset($attr) {{ $attr }} @endisset @error($key) aria-invalid="true" @enderror>
    <option value="">{{ $placeholder ?? '— لم يُقيَّم —' }}</option>
    @foreach ($options as $value => $text)
        <option value="{{ $value }}" {{ $sheet->selected($current, $value) ? 'selected' : '' }}>{{ $text }}@if ($percent ?? true) — {{ $value }}%@endif</option>
    @endforeach
</select>
@error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
