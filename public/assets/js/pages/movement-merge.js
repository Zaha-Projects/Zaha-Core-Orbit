/*
 * Movement merge screen (Phase 8B: screen 13). Served through AssetVersion, no asset build.
 * - Confirmation before a merge (data-confirm="message").
 * - The preview button is enabled only while at least one candidate trip is ticked.
 * Advisory only: TripMergeService re-checks everything under the locks.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-movement-merge]');
    if (!root) {
        return;
    }

    root.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    var candidates = root.querySelector('[data-merge-candidates]');
    if (!candidates) {
        return;
    }
    var button = candidates.querySelector('[data-merge-preview-button]');
    var boxes = candidates.querySelectorAll('[data-merge-source]');
    var refresh = function () {
        if (!button) {
            return;
        }
        button.disabled = !Array.prototype.some.call(boxes, function (box) { return box.checked; });
    };
    boxes.forEach(function (box) { box.addEventListener('change', refresh); });
    refresh();
}());
