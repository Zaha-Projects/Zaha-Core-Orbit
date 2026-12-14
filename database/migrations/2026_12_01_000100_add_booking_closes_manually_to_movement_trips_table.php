<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Movement Phase 6A (docs/movement-module-implementation-plan.md §7.8, Revision 10 item 4): remembers that a trip's
 * booking_closes_at was set manually, so retiming a published trip keeps it instead of recomputing
 * departure − movement.booking.close_minutes_before_departure.
 *
 * Category 5 (§18.0): an additive column on movement_trips, which already holds operational data.
 * - up() adds `booking_closes_manually` boolean NOT NULL default false; existing trips are automatic.
 * - down() refuses while any trip has a manual close time (dropping the column would silently turn those back into
 *   automatic ones on the next retime); otherwise it drops the column. Fix forward once manual values exist.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('movement_trips', function (Blueprint $table) {
            $table->boolean('booking_closes_manually')->default(false)->after('booking_closes_at');
        });
    }

    public function down(): void
    {
        if (DB::table('movement_trips')->where('booking_closes_manually', true)->exists()) {
            throw new RuntimeException(
                'Refusing to drop movement_trips.booking_closes_manually: some trips have a manually set booking close time. '
                .'Category 5 migrations fix forward (docs/movement-module-implementation-plan.md §18.0).'
            );
        }

        Schema::table('movement_trips', function (Blueprint $table) {
            $table->dropColumn('booking_closes_manually');
        });
    }
};
