/* Movement execution (Phase 9B): confirmations on the driver workspace and the settings page, and the on-behalf /
   walk-in field toggle of the planner's booking form. Served through AssetVersion; no build step. The planner's own
   data-confirm forms are handled by movement-trips.js, so confirmations here are bound only outside the planner. */
(function () {
    'use strict';

    document.querySelectorAll('[data-driver-workspace] form[data-confirm], [data-movement-settings] form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-manager-booking]').forEach(function (form) {
        var mode = form.querySelector('[data-booking-mode]');
        var note = form.querySelector('input[name="notes"]');
        if (!mode) {
            return;
        }
        var sync = function () {
            var walkIn = mode.value === 'walk_in';
            form.querySelectorAll('[data-mode-field="on_behalf"]').forEach(function (field) {
                field.hidden = walkIn;
            });
            if (note) {
                note.required = walkIn;
            }
        };
        mode.addEventListener('change', sync);
        sync();
    });
})();
