/*
 * Movement booking pages (Phase 6B: screens 10–12). Served through AssetVersion, no asset build.
 * - Confirmation for state-changing forms (data-confirm="message").
 * - Join form (screen 11): drop-off stops after the chosen pickup only, and the live free seats for the chosen
 *   span from the trip's seat matrix. Advisory only: BookingService re-checks everything under the trip lock.
 */
(function () {
    'use strict';

    document.querySelectorAll('[data-movement-bookings] form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    var form = document.querySelector('[data-join-form]');
    if (!form) {
        return;
    }

    var matrixNode = form.querySelector('[data-join-matrix]');
    var matrix = matrixNode ? JSON.parse(matrixNode.textContent || '{}') : {};
    var pickup = form.querySelector('[data-join-pickup]');
    var dropoff = form.querySelector('[data-join-dropoff]');
    var passengers = form.querySelector('[data-join-passengers]');
    var seats = form.querySelector('[data-join-seats]');
    var submit = form.querySelector('[data-join-submit]');

    function sequenceOf(select) {
        var option = select.options[select.selectedIndex];
        return option ? parseInt(option.getAttribute('data-sequence'), 10) : NaN;
    }

    function filterDropoffs() {
        var from = sequenceOf(pickup);
        var firstValid = null;
        Array.prototype.forEach.call(dropoff.options, function (option) {
            var valid = parseInt(option.getAttribute('data-sequence'), 10) > from;
            option.disabled = !valid;
            option.hidden = !valid;
            if (valid && firstValid === null) {
                firstValid = option;
            }
        });
        var selected = dropoff.options[dropoff.selectedIndex];
        if ((!selected || selected.disabled) && firstValid) {
            firstValid.selected = true;
        }
    }

    function updateSeats() {
        var from = sequenceOf(pickup);
        var to = sequenceOf(dropoff);
        var row = matrix[from] || {};
        if (!(to > from) || row[to] === undefined) {
            seats.textContent = seats.getAttribute('data-invalid');
            seats.className = 'alert alert-warning py-2 mb-0 small';
            submit.disabled = true;
            return;
        }
        var free = Math.max(0, parseInt(row[to], 10));
        var wanted = parseInt(passengers.value, 10) || 0;
        seats.textContent = seats.getAttribute('data-template').replace(':count', free);
        seats.className = 'alert py-2 mb-0 small ' + (free >= Math.max(1, wanted) ? 'alert-info' : 'alert-warning');
        submit.disabled = free < 1;
    }

    pickup.addEventListener('change', function () { filterDropoffs(); updateSeats(); });
    dropoff.addEventListener('change', updateSeats);
    passengers.addEventListener('input', updateSeats);
    filterDropoffs();
    updateSeats();
})();
