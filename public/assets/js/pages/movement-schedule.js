/*
 * Movement schedule (Phase 7, screen 9). Served through AssetVersion, no asset build.
 * Dropdown filters apply on change; the server renders every view (no calendar library, D16).
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-schedule-filters]');
    if (!form) {
        return;
    }
    form.querySelectorAll('select[data-auto-submit]').forEach(function (select) {
        select.addEventListener('change', function () {
            form.submit();
        });
    });
})();
