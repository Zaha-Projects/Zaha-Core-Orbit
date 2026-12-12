/* Movement request form (Phase 4): return-leg toggle and the indicative availability panel.
   Phase 6: the suggested published trips for each leg (saved locations only; Revision 10 item 11). */
(function () {
    'use strict';

    var form = document.querySelector('[data-movement-request-form]');
    if (!form) {
        return;
    }

    var direction = form.querySelector('[data-trip-direction]');
    var returnLeg = form.querySelector('[data-return-leg]');
    function toggleReturn() {
        var roundTrip = direction.value === 'round_trip';
        returnLeg.classList.toggle('d-none', !roundTrip);
        // A hidden return leg must not be submitted with a one-way request.
        returnLeg.querySelectorAll('input, select, textarea').forEach(function (field) { field.disabled = !roundTrip; });
    }
    direction.addEventListener('change', toggleReturn);
    toggleReturn();

    var panel = document.querySelector('[data-availability-panel]');
    var body = panel ? panel.querySelector('[data-availability-body]') : null;
    var labelsNode = document.getElementById('movement-request-labels');
    var labels = labelsNode ? JSON.parse(labelsNode.textContent) : {};
    var arrival = form.querySelector('[data-availability-arrival="outbound"]');
    var passengers = form.querySelector('[data-availability-passengers="outbound"]');
    var timer = null;

    function text(value) {
        var span = document.createElement('span');
        span.textContent = value;
        return span.innerHTML;
    }

    function render(data) {
        if (!data.types.length) {
            body.innerHTML = text(labels.empty);
            return;
        }
        var rows = data.types.map(function (row) {
            return '<tr><td>' + text(row.type) + '</td><td>' + row.free + ' / ' + row.total + '</td><td>' + row.free_with_capacity + '</td></tr>';
        }).join('');
        body.innerHTML = '<table class="table table-sm mb-2"><thead><tr><th>' + text(labels.type) + '</th><th>' + text(labels.free) + '</th><th>' + text(labels.fit) + '</th></tr></thead><tbody>' + rows + '</tbody></table>'
            + '<div>' + text(labels.drivers.replace(':free', data.drivers.free).replace(':active', data.drivers.active)) + '</div>';
    }

    function load() {
        if (!panel || !arrival || !/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(arrival.value)) {
            return;
        }
        var url = new URL(panel.getAttribute('data-endpoint'), window.location.origin);
        url.searchParams.set('required_arrival_at', arrival.value);
        if (passengers && passengers.value) {
            url.searchParams.set('passenger_count', passengers.value);
        }
        body.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + text(labels.loading);
        fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (response) { if (!response.ok) { throw new Error(response.status); } return response.json(); })
            .then(render)
            .catch(function () { body.innerHTML = text(labels.error); });
    }

    function schedule() {
        window.clearTimeout(timer);
        timer = window.setTimeout(load, 400);
    }

    [arrival, passengers].forEach(function (field) {
        if (field) {
            field.addEventListener('change', schedule);
            field.addEventListener('input', schedule);
        }
    });
    load();

    // Suggested published trips (§8.2, Phase 6): one request per visible leg with both ends at saved locations.
    var suggestions = document.querySelector('[data-suggestions-panel]');
    var suggestionsBody = suggestions ? suggestions.querySelector('[data-suggestions-body]') : null;
    var suggestionLabels = labels.suggestions || {};
    var suggestionTimer = null;
    var suggestionRun = 0;

    function legFields(type) {
        return {
            type: type,
            origin: form.querySelector('#' + type + '-origin-location'),
            destination: form.querySelector('#' + type + '-destination-location'),
            arrival: form.querySelector('[data-availability-arrival="' + type + '"]'),
            passengers: form.querySelector('[data-availability-passengers="' + type + '"]')
        };
    }

    function legReady(leg) {
        return leg.origin && leg.destination && leg.arrival && !leg.origin.disabled
            && leg.origin.value && leg.destination.value && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(leg.arrival.value);
    }

    function renderSuggestions(results) {
        var html = results.map(function (result) {
            var title = '<div class="fw-semibold mt-2">' + text(suggestionLabels[result.type] || result.type) + '</div>';
            if (!result.trips.length) {
                return title + '<div>' + text(suggestionLabels.none) + '</div>';
            }
            return title + result.trips.map(function (trip) {
                return '<div class="border rounded p-2 mt-1"><div><strong>' + text(trip.reference) + '</strong> · ' + text(trip.pickup) + ' ' + text(trip.pickup_at || '')
                    + ' → ' + text(trip.dropoff) + ' ' + text(trip.dropoff_at || '') + '</div><div>' + text((trip.vehicle_type || '—') + ' · ' + (suggestionLabels.seats || '').replace(':count', trip.free_seats))
                    + ' · <a href="' + encodeURI(trip.url) + '">' + text(suggestionLabels.open) + '</a></div></div>';
            }).join('');
        }).join('');
        suggestionsBody.innerHTML = html || text(suggestionLabels.saved_only);
    }

    function loadSuggestions() {
        var legs = ['outbound', 'return'].map(legFields).filter(legReady);
        var run = ++suggestionRun;
        if (!legs.length) {
            suggestionsBody.innerHTML = text(suggestionLabels.saved_only);
            return;
        }
        suggestionsBody.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + text(labels.loading);
        Promise.all(legs.map(function (leg) {
            var url = new URL(suggestions.getAttribute('data-endpoint'), window.location.origin);
            url.searchParams.set('origin_location_id', leg.origin.value);
            url.searchParams.set('destination_location_id', leg.destination.value);
            url.searchParams.set('required_arrival_at', leg.arrival.value);
            if (leg.passengers && leg.passengers.value) {
                url.searchParams.set('passenger_count', leg.passengers.value);
            }
            return fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (response) { if (!response.ok) { throw new Error(response.status); } return response.json(); })
                .then(function (data) { return { type: leg.type, trips: data.trips || [] }; });
        })).then(function (results) {
            if (run === suggestionRun) {
                renderSuggestions(results);
            }
        }).catch(function () {
            if (run === suggestionRun) {
                suggestionsBody.innerHTML = text(labels.error);
            }
        });
    }

    function scheduleSuggestions() {
        window.clearTimeout(suggestionTimer);
        suggestionTimer = window.setTimeout(loadSuggestions, 400);
    }

    if (suggestionsBody) {
        ['outbound', 'return'].map(legFields).forEach(function (leg) {
            [leg.origin, leg.destination, leg.arrival, leg.passengers].forEach(function (field) {
                if (field) {
                    field.addEventListener('change', scheduleSuggestions);
                    field.addEventListener('input', scheduleSuggestions);
                }
            });
        });
        direction.addEventListener('change', scheduleSuggestions);
        loadSuggestions();
    }
})();
