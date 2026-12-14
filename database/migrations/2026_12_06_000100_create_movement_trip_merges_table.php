<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Movement Phase 8A (docs/movement-module-implementation-plan.md §7.11, §12.3–12.4; Revisions 13–14): one row per
 * source trip merged into a target, with what a revert needs to restore it.
 *
 * Category 3 (retains reversal/history data, §18.0, §7.11): down() refuses while the table has any row, so a routine
 * migrate:rollback can never drop merge history. Once production holds merges, fix forward.
 * - FKs follow D19: both trips restrict (trips are never deleted, §7.12); the actor columns null on delete.
 * - booking_map: {booking_id: {from_trip_id, from_pickup_stop_id, from_dropoff_stop_id, to_pickup_stop_id, to_dropoff_stop_id}}.
 * - added_target_stop_ids: the stops inserted into the target by this merge.
 * - target_timing_before (Revision 15, added before any merge existed): the target's planned departure before and
 *   after the merge, and, per target stop whose preceding section the merge changed, its previous stop, running
 *   seconds and distance before the merge, so a revert restores the original section times exactly.
 */
return new class extends Migration {
    private const TABLE = 'movement_trip_merges';

    public function up(): void
    {
        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_trip_id')->constrained('movement_trips')->restrictOnDelete();
            $table->foreignId('source_trip_id')->constrained('movement_trips')->restrictOnDelete();
            $table->json('booking_map');
            $table->json('added_target_stop_ids');
            $table->json('target_timing_before');
            $table->text('reason');
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('merged_at');
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reverted_at')->nullable();
            $table->text('revert_reason')->nullable();
            $table->timestamps();
            $table->index(['source_trip_id', 'reverted_at'], 'movement_trip_merges_source_idx');
            $table->index(['target_trip_id', 'reverted_at'], 'movement_trip_merges_target_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists()) {
            throw new RuntimeException(sprintf(
                'Refusing to drop [%s]: it holds merge history, which reverts need. Category 3 migrations are never rolled back once used; fix forward instead (docs/movement-module-implementation-plan.md §7.11, §18.0).',
                self::TABLE
            ));
        }

        Schema::dropIfExists(self::TABLE);
    }
};
