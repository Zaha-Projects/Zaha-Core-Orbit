/* Movement route planner (Phase 5, screen 8): stop reordering (drag or buttons), the timetable anchor, saved-place toggle,
   re-allocation stop filtering and confirmations. Served through AssetVersion; no build step. */
(function () {
    'use strict';

    // Confirmation for destructive or state-changing forms (data-confirm="message").
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    // Reorder stops with up/down buttons, then submit every stop id in the new order.
    var list = document.querySelector('[data-stop-list]');
    var reorderForm = document.querySelector('[data-reorder-form]');
    if (list && reorderForm) {
        var inputs = reorderForm.querySelector('[data-reorder-inputs]');
        var sync = function () {
            inputs.innerHTML = '';
            list.querySelectorAll('[data-stop-id]').forEach(function (item) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'order[]';
                input.value = item.getAttribute('data-stop-id');
                inputs.appendChild(input);
            });
            reorderForm.classList.remove('d-none');
        };
        // Drag to reorder (§9.1 step 2); the buttons remain for keyboard and touch users.
        var dragged = null;
        list.addEventListener('dragstart', function (event) {
            dragged = event.target.closest('[data-stop-id]');
            if (dragged && event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', dragged.getAttribute('data-stop-id'));
            }
        });
        list.addEventListener('dragover', function (event) {
            var target = event.target.closest('[data-stop-id]');
            if (!dragged || !target || target === dragged) {
                return;
            }
            event.preventDefault();
            var box = target.getBoundingClientRect();
            var after = event.clientY > box.top + box.height / 2;
            list.insertBefore(dragged, after ? target.nextElementSibling : target);
        });
        list.addEventListener('drop', function (event) {
            if (dragged) {
                event.preventDefault();
            }
        });
        list.addEventListener('dragend', function () {
            if (dragged) {
                dragged = null;
                sync();
            }
        });
        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-stop-move]');
            if (!button) {
                return;
            }
            var item = button.closest('[data-stop-id]');
            if (button.getAttribute('data-stop-move') === 'up' && item.previousElementSibling) {
                list.insertBefore(item, item.previousElementSibling);
                sync();
            } else if (button.getAttribute('data-stop-move') === 'down' && item.nextElementSibling) {
                list.insertBefore(item.nextElementSibling, item);
                sync();
            }
        });
    }

    // A saved location replaces the custom place fields.
    var placeSelect = document.querySelector('[data-stop-location]');
    if (placeSelect) {
        var toggleCustom = function () {
            var custom = placeSelect.value === '';
            document.querySelectorAll('[data-custom-place]').forEach(function (field) {
                field.classList.toggle('d-none', !custom);
                field.querySelectorAll('input').forEach(function (input) { input.disabled = !custom; });
            });
        };
        placeSelect.addEventListener('change', toggleCustom);
        toggleCustom();
    }

    // Anchor: "depart at" needs a time; "arrive by" needs a time and a stop; "latest" needs neither.
    var anchors = document.querySelectorAll('[data-anchor-type]');
    if (anchors.length) {
        var toggleAnchor = function () {
            var checked = document.querySelector('[data-anchor-type]:checked');
            var type = checked ? checked.value : 'depart_at';
            var show = { at: type !== 'latest', stop: type === 'arrive_by' };
            document.querySelectorAll('[data-anchor-field]').forEach(function (field) {
                var visible = show[field.getAttribute('data-anchor-field')];
                field.classList.toggle('d-none', !visible);
                field.querySelectorAll('input, select').forEach(function (input) { input.disabled = !visible; });
            });
        };
        anchors.forEach(function (radio) { radio.addEventListener('change', toggleAnchor); });
        toggleAnchor();
    }

    // Re-allocation: offer only the stops of the chosen target trip.
    document.querySelectorAll('[data-move-form]').forEach(function (form) {
        var trip = form.querySelector('[data-move-trip]');
        var filter = function () {
            form.querySelectorAll('[data-move-stop]').forEach(function (select) {
                Array.prototype.forEach.call(select.options, function (option) {
                    var owner = option.getAttribute('data-trip');
                    option.hidden = owner !== null && owner !== trip.value;
                    if (option.hidden && option.selected) {
                        select.value = '';
                    }
                });
            });
        };
        trip.addEventListener('change', filter);
        filter();
    });
})();
