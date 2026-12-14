<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Exercises 2026_11_30_000100_drop_legacy_vehicle_driver_tables (Phase 5B, category 4, §18.1/§18.3).
 * - The guard, flag, idempotency and down() structure run on an isolated in-memory SQLite connection; they never
 *   touch the configured default database and are skipped without pdo_sqlite.
 * - The "still referenced" refusal reads MySQL's information_schema, so it runs only on a disposable MySQL database
 *   (MOVEMENT_DISPOSABLE_DB=true) and cleans up its own tables.
 */
class MovementDropLegacyFleetMasterTablesMigrationTest extends TestCase
{
    private const SQLITE = 'movement_5b_migration_sqlite';

    private ?string $originalDefault = null;

    private array $mysqlTables = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->mysqlTables) as $table) {
            Schema::dropIfExists($table);
        }
        if ($this->originalDefault !== null) {
            DB::purge(self::SQLITE);
            config(['database.default' => $this->originalDefault]);
        }
        config(['movement.legacy.allow_drop_with_rows' => false]);

        parent::tearDown();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_11_30_000100_drop_legacy_vehicle_driver_tables.php');
    }

    /** Isolated SQLite with the legacy tables as created by 2024_02_01_012000 / 012100 (via down()). */
    private function sqliteWithLegacyTables(): object
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }
        $this->originalDefault = config('database.default');
        config([
            'database.connections.'.self::SQLITE => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => self::SQLITE,
        ]);
        DB::purge(self::SQLITE);
        Schema::create('branches', fn (Blueprint $table) => $table->id());

        $migration = $this->migration();
        $migration->down(); // recreates the empty legacy structure

        return $migration;
    }

    public function test_down_recreates_the_exact_empty_legacy_structure(): void
    {
        $this->sqliteWithLegacyTables();

        $this->assertSame(['id', 'plate_no', 'vehicle_no', 'status', 'branch_id', 'created_at', 'updated_at', 'deleted_at'], Schema::getColumnListing('vehicles'));
        $this->assertSame(['id', 'name', 'phone', 'status', 'created_at', 'updated_at', 'deleted_at'], Schema::getColumnListing('drivers'));
        $this->assertSame(0, DB::table('vehicles')->count() + DB::table('drivers')->count());
    }

    public function test_up_drops_empty_legacy_tables_and_is_idempotent(): void
    {
        $migration = $this->sqliteWithLegacyTables();

        $migration->up();
        $this->assertFalse(Schema::hasTable('vehicles'));
        $this->assertFalse(Schema::hasTable('drivers'));

        $migration->up(); // already gone: nothing to do
        $this->assertTrue(Schema::hasTable('branches'));
    }

    public function test_up_refuses_while_rows_exist_and_changes_nothing(): void
    {
        $migration = $this->sqliteWithLegacyTables();
        DB::table('branches')->insert(['id' => 1]);
        DB::table('vehicles')->insert(['vehicle_no' => 'TRN-101', 'branch_id' => 1]);

        try {
            $migration->up();
            $this->fail('The drop must be refused while a legacy table has rows.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('[vehicles]', $e->getMessage());
            $this->assertStringContainsString('MOVEMENT_ALLOW_LEGACY_DROP', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('vehicles'));
        $this->assertTrue(Schema::hasTable('drivers'), 'Checked before dropping anything.');

        config(['movement.legacy.allow_drop_with_rows' => true]); // backup verified (§18.1)
        $migration->up();
        $this->assertFalse(Schema::hasTable('vehicles'));
        $this->assertFalse(Schema::hasTable('drivers'));
    }

    public function test_a_non_legacy_vehicles_table_is_never_dropped(): void
    {
        $migration = $this->sqliteWithLegacyTables();
        Schema::drop('vehicles');
        Schema::create('vehicles', fn (Blueprint $table) => $table->id()); // no legacy vehicle_no column

        $migration->up();
        $this->assertTrue(Schema::hasTable('vehicles'));
        $this->assertFalse(Schema::hasTable('drivers'));
    }

    public function test_up_refuses_while_another_table_still_references_the_legacy_masters_on_mysql(): void
    {
        if (! filter_var(env('MOVEMENT_DISPOSABLE_DB', false), FILTER_VALIDATE_BOOLEAN) || DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs a disposable MySQL database (MOVEMENT_DISPOSABLE_DB=true).');
        }
        foreach (['movement_5b_probe', 'vehicles', 'drivers'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "[{$table}] must not exist before this test.");
        }

        $this->mysqlTables = ['drivers', 'vehicles', 'movement_5b_probe'];
        Schema::create('drivers', fn (Blueprint $table) => $table->id());
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_no')->nullable();
        });
        Schema::create('movement_5b_probe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers');
        });

        try {
            $this->migration()->up();
            $this->fail('The drop must be refused while another table references a legacy master.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('movement_5b_probe.driver_id → drivers', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('drivers'));
        $this->assertTrue(Schema::hasTable('vehicles'));
    }
}
