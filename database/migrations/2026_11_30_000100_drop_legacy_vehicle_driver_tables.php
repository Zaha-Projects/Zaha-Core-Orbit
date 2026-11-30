<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Movement Phase 5 (release set 5B): retire the old fleet masters `vehicles` and `drivers`
 * (docs/movement-module-implementation-plan.md §18.3, Revision 6). The last migration of Phase 5: A, B and C,
 * which held every inbound foreign key, are already gone. D1 is confirmed (import not needed), and the Movement
 * fleet lives in movement_vehicles / movement_drivers.
 *
 * Category 4 (destructive legacy retirement, §18.0):
 * - up() drops `vehicles` and `drivers`. Absent tables are skipped, so the migration is idempotent. A `vehicles`
 *   table without the legacy `vehicle_no` column is not the legacy master and is never dropped here.
 * - up() refuses, before dropping anything, when another table still references one of them (MySQL), or when a
 *   table still contains rows unless config('movement.legacy.allow_drop_with_rows') is true
 *   (env MOVEMENT_ALLOW_LEGACY_DROP), the explicit "disaster-recovery backup verified" switch (§18.1).
 *   No legacy row is migrated or archived here (R3; the optional import was ruled out by D1).
 * - down() recreates the EMPTY structure exactly as defined by 2024_02_01_012000 / 012100. It never restores
 *   data: rows are recoverable only from the disaster-recovery backup.
 */
return new class extends Migration {
    private const TABLES = ['drivers', 'vehicles'];

    public function up(): void
    {
        $allowDropWithRows = (bool) config('movement.legacy.allow_drop_with_rows', false);
        $tables = array_values(array_filter(self::TABLES, fn (string $table) => $this->isLegacy($table)));

        // Check every table before dropping any, so a refusal leaves the schema untouched.
        $referencing = $this->referencingTables($tables);
        if ($referencing !== []) {
            throw new RuntimeException(sprintf(
                'Refusing to drop the legacy fleet tables: still referenced by %s. Retire those first (§18.3).',
                implode(', ', $referencing)
            ));
        }
        foreach ($tables as $table) {
            if (! $allowDropWithRows && DB::table($table)->exists()) {
                throw new RuntimeException(sprintf(
                    'Refusing to drop legacy table [%s]: it contains rows. Verify the disaster-recovery backup, '
                    .'then set MOVEMENT_ALLOW_LEGACY_DROP=true for this deploy (see docs/movement-module-implementation-plan.md §18.1).',
                    $table
                ));
            }
        }

        foreach ($tables as $table) {
            Schema::drop($table);
        }
    }

    public function down(): void
    {
        // Each block mirrors its original migration verbatim.
        if (! Schema::hasTable('vehicles')) {
            Schema::create('vehicles', function (Blueprint $table) {
                $table->id();
                $table->string('plate_no')->nullable();
                $table->string('vehicle_no')->nullable();
                $table->string('status')->default('available');
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->softDeletes();
                $table->index('status', 'vehicles_status_idx');
            });
        }

        if (! Schema::hasTable('drivers')) {
            Schema::create('drivers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('phone')->nullable();
                $table->string('status')->default('active');
                $table->timestamps();
                $table->softDeletes();
                $table->index('status', 'drivers_status_idx');
            });
        }
    }

    /** `drivers` is always legacy; `vehicles` only while it still has the legacy `vehicle_no` column. */
    private function isLegacy(string $table): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        return $table !== 'vehicles' || Schema::hasColumn('vehicles', 'vehicle_no');
    }

    /**
     * Other tables whose foreign keys still point at the legacy tables (MySQL information_schema; other drivers
     * rely on the database refusing the drop).
     *
     * @param list<string> $tables
     * @return list<string> "table.column → referenced" descriptions
     */
    private function referencingTables(array $tables): array
    {
        if ($tables === [] || DB::getDriverName() !== 'mysql') {
            return [];
        }

        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->whereIn('REFERENCED_TABLE_NAME', $tables)
            ->whereNotIn('TABLE_NAME', $tables)
            ->orderBy('TABLE_NAME')
            ->get(['TABLE_NAME', 'COLUMN_NAME', 'REFERENCED_TABLE_NAME'])
            ->map(fn ($row) => "{$row->TABLE_NAME}.{$row->COLUMN_NAME} → {$row->REFERENCED_TABLE_NAME}")
            ->all();
    }
};
