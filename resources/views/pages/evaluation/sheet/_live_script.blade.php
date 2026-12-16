{{-- Live scores of a sheet form; the same rules as EvaluationSheetService. The server recalculates on save. --}}
@push('scripts')
<script>
(function () {
    var form = document.querySelector('[data-sheet-form]');
    if (!form) return;
    var kind = form.getAttribute('data-sheet-form');
    var weights = JSON.parse(form.getAttribute('data-weights') || '{}');
    var tones = ['im-good', 'im-warn', 'im-bad', 'im-none'];
    var dirty = false;

    function num(v) { if (v === '' || v === null || v === undefined) return null; var n = parseFloat(v); return isFinite(n) ? n : null; }
    function mean(list) { var kept = list.filter(function (v) { return v !== null; }); return kept.length ? kept.reduce(function (s, v) { return s + v; }, 0) / kept.length : null; }
    function weighted(parts) { var s = 0, w = 0; parts.forEach(function (p) { if (p[0] !== null && p[1] > 0) { s += p[0] * p[1]; w += p[1]; } }); return w ? s / w : null; }
    function ratio(part, whole) { return part !== null && whole !== null && whole > 0 ? Math.min(part / whole, 1) * 100 : null; }
    function tone(v) { return v === null ? 'im-none' : v >= 85 ? 'im-good' : v >= 60 ? 'im-warn' : 'im-bad'; }
    function paint(name, value, scope) {
        (scope || form).querySelectorAll('[data-live="' + name + '"]').forEach(function (pill) {
            pill.classList.remove.apply(pill.classList, tones);
            pill.classList.add(tone(value));
            pill.textContent = value === null ? '—' : (Math.round(value * 10) / 10) + '%';
        });
    }
    function field(selector, scope) { var el = (scope || form).querySelector(selector); return el ? num(el.value) : null; }

    function eventForm() {
        var rows = [];
        form.querySelectorAll('[data-need]').forEach(function (row) {
            var code = row.getAttribute('data-need');
            var requested = row.querySelector('[data-req]').checked;
            row.classList.toggle('sh-off', !requested);
            row.querySelectorAll('select').forEach(function (s) { s.disabled = !requested; });
            var extra = form.querySelector('[data-extra="' + code + '"]');
            if (extra) { extra.hidden = !requested; extra.querySelectorAll('input,select').forEach(function (el) { el.disabled = !requested; }); }
            var score = null;
            if (requested) {
                if (code === 'vol') {
                    score = mean([mean([field('[data-plan]', row), field('[data-vol=src]')]),
                                  mean([ratio(field('[data-vol=given]'), field('[data-vol=need]')), field('[data-vol=fit]')])]);
                } else {
                    score = mean([field('[data-plan]', row), field('[data-exec]', row)]);
                }
            }
            paint('need-' + code, score);
            rows.push(score);
        });
        var channel = form.querySelector('[data-chan]');
        if (channel) {
            var owner = channel.options[channel.selectedIndex].getAttribute('data-owner');
            form.querySelectorAll('[data-media-owner]').forEach(function (el) { el.textContent = owner || '—'; });
        }
        var parts = { needs: mean(rows), place: field('[data-place]'), sat: mean(Array.prototype.map.call(form.querySelectorAll('[data-sat]'), function (s) { return num(s.value); })) };
        Object.keys(parts).forEach(function (k) { paint(k, parts[k]); });
        paint('total', weighted(Object.keys(parts).map(function (k) { return [parts[k], weights[k] || 0]; })));
    }

    function planForm() {
        var count = field('[data-plan-field=outcount]'), top = field('[data-plan-field=outtop]');
        var parts = {
            inno: count === null ? null : (count > 0 ? (top === null ? null : Math.max(0, Math.min(top, 100))) : 0),
            match: ratio(field('[data-plan-field=taken]'), field('[data-plan-field=required]')),
            scope: ratio(field('[data-plan-field=covered]'), field('[data-plan-field=target]')),
            sync: num(form.getAttribute('data-sync'))
        };
        Object.keys(parts).forEach(function (k) { paint(k, parts[k]); });
        paint('total', weighted(Object.keys(parts).map(function (k) { return [parts[k], weights[k] || 0]; })));
    }

    // Departments and account holders: row = mean of its ratings, group = mean of rows, total = mean of groups.
    function rowsForm() {
        var groups = [];
        form.querySelectorAll('[data-group]').forEach(function (group) {
            var rows = [];
            group.querySelectorAll('[data-row]').forEach(function (row) {
                var value = mean(Array.prototype.map.call(row.querySelectorAll('select'), function (s) { return num(s.value); }));
                paint('row', value, row);
                rows.push(value);
            });
            var value = mean(rows);
            paint('group', value, group);
            groups.push(value);
        });
        paint('total', mean(groups));
    }

    var refresh = kind === 'event' ? eventForm : kind === 'plan' ? planForm : rowsForm;
    form.addEventListener('input', function () { dirty = true; refresh(); });
    form.addEventListener('change', function () { dirty = true; refresh(); });
    form.addEventListener('click', function (event) {
        var button = event.target.closest('[data-fill]');
        if (!button) return;
        var input = form.querySelector('[data-plan-field="' + button.getAttribute('data-fill') + '"]');
        input.value = button.getAttribute('data-value');
        dirty = true;
        refresh();
        input.focus();
    });
    window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    form.addEventListener('submit', function () {
        dirty = false;
        // Disabled controls are not submitted; enable them so the stored values of unrequested needs are kept.
        form.querySelectorAll('[data-need] select:disabled, [data-extra] :disabled').forEach(function (el) { el.disabled = false; });
        var button = form.querySelector('[data-sheet-submit]');
        if (button) { button.disabled = true; button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> جارٍ الحفظ…'; }
    });
    refresh();
})();
</script>
@endpush
