<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Movement Phase 8 (docs/movement-module-implementation-plan.md §7.8, §9.4; Revision 15): remembers how a trip was
 * timed, so a merge (and its revert) keeps the trip's anchor: a depart-at trip keeps its departure, an arrive-by trip
 * keeps its arrival at the anchor stop, a "latest" trip gets the latest departure that meets every deadline.
 *
 * Category 5 (§18.0): additive columns on movement_trips, which already holds operational data.
 * - up() adds `timetable_anchor` (depart_at | arrive_by | latest, nullable: null = timed before this column, treated
 *   as depart_at) and `timetable_anchor_stop_id` (the arrive-by stop; FK movement_trip_stops, null on delete).
 * - down() refuses while any trip has an anchor (dropping it would silently turn arrive-by trips into depart-at ones);
 *   otherwise it drops the columns. Fix forward once anchors exist.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('movement_trips', function (Blueprint $table) {
            $table->string('timetable_anchor')->nullable()->after('planned_arrival_at');
            $table->foreignId('timetable_anchor_stop_id')->nullable()->after('timetable_anchor')
                ->constrained('movement_trip_stops')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('movement_trips')->whereNotNull('timetable_anchor')->exists()) {
            throw new RuntimeException(
                'Refusing to drop movement_trips.timetable_anchor: some trips record how they were timed. '
                .'Category 5 migrations fix forward (docs/movement-module-implementation-plan.md §18.0).'
            );
        }

        Schema::table('movement_trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('timetable_anchor_stop_id');
            $table->dropColumn('timetable_anchor');
        });
    }
};
