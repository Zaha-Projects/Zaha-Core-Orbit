<?php

/*
 * Movement module configuration (docs/movement-module-implementation-plan.md §9.3).
 * Keys are added by the phase that first reads them.
 */
return [
    // Business timezone for entering and displaying movement times. Storage stays UTC
    // (config('app.timezone')), which is intentionally not changed globally.
    'timezone' => env('MOVEMENT_TIMEZONE', 'Asia/Amman'),

    'requests' => [
        // Indicative availability window on the request form (Revision 5):
        // [required_arrival − hours, required_arrival). Indicative only; the manager assigns resources.
        'indicative_window_hours' => (int) env('MOVEMENT_REQUEST_INDICATIVE_WINDOW_HOURS', 3),
    ],

    'buffers' => [
        // Trip timing defaults (§9.4; D4 Approved, Revision 6). Trips snapshot the pre/post values
        // into pre_trip_buffer_minutes / post_trip_buffer_minutes when they are created.
        'pre_trip_minutes' => 15,
        'post_trip_minutes' => 15,
        'excess_running_percent' => 15,
        'default_dwell_minutes' => 5,
    ],

    'booking' => [
        // Public joining and booking rules (Phase 6; D5, D20 booking part, D4 booking close: Approved, Revision 10).
        // auto_confirm: a join is inserted as confirmed once the capacity check passes; manager_approval: inserted
        // as pending (pending bookings never hold seats, §11.1) and confirmed by the manager under the trip lock.
        'mode' => env('MOVEMENT_BOOKING_MODE', 'auto_confirm'),
        // booking_closes_at = planned departure − this, unless the manager set it manually.
        'close_minutes_before_departure' => 60,
        'max_passengers_per_join' => 10,
        // Rollback switch: false blocks new publishes and new joins only; existing bookings, cancels and
        // manager actions keep working. Strict parsing like the legacy flag.
        'joining_enabled' => filter_var(env('MOVEMENT_JOINING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'merge' => [
        // Merge candidates (§12.1; D4 merge part Approved, Revision 14): same local date, departure within ± this many
        // minutes of the target's, and stops matched by saved location or, without one, by coordinates within this
        // distance.
        'time_tolerance_minutes' => 60,
        'distance_km' => 2,
    ],

    'kpi' => [
        // Derived indicators K1/K2 (Phase 11, Revision 22): a departure or arrival up to this many minutes after the
        // planned time still counts as on time.
        'on_time_tolerance_minutes' => 10,
    ],

    'legacy' => [
        // Explicit "disaster-recovery backup verified" switch for legacy-table drop
        // migrations: they refuse to drop a table that still contains rows unless true.
        // Strict parsing: only true/1/yes/on enable it; anything else (including "no", "off") stays false.
        'allow_drop_with_rows' => filter_var(env('MOVEMENT_ALLOW_LEGACY_DROP', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
