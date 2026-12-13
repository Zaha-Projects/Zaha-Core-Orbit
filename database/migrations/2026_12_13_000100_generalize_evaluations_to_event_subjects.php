<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive (release v5, plan §3.0): post-execution evaluation for bazaars and
 * Ramadan iftars next to monthly activities.
 *
 * - activity_evaluations gets a subject (type + id). Existing rows are filled
 *   from monthly_activity_id, which stays (now nullable) for the code and
 *   reports that read it.
 * - Computed indicators of the new subjects get their own columns.
 * - evaluation_forms gets the subject type it applies to.
 * - bazaars gets its own approval note: the decision note was written to
 *   verification_note, which the followup verification overwrote.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->string('subject_type', 50)->nullable()->after('id');
            $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            $table->decimal('occupancy_percent', 5, 2)->nullable()->after('departments_percent');
            $table->decimal('collection_percent', 5, 2)->nullable()->after('occupancy_percent');
            $table->decimal('meals_fulfilment_percent', 5, 2)->nullable()->after('collection_percent');
        });

        DB::table('activity_evaluations')
            ->whereNull('subject_type')
            ->whereNotNull('monthly_activity_id')
            ->update(['subject_type' => 'monthly_activity', 'subject_id' => DB::raw('monthly_activity_id')]);

        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->unique(['subject_type', 'subject_id'], 'activity_evaluation_subject_unique');
        });
        $this->setNullability('activity_evaluations', 'monthly_activity_id', true);

        Schema::table('evaluation_forms', function (Blueprint $table) {
            $table->string('subject_type', 50)->default('monthly_activity')->after('id')->index('evaluation_forms_subject_type_idx');
        });

        Schema::table('bazaars', function (Blueprint $table) {
            $table->text('approval_note')->nullable()->after('approved_at');
        });

        // Not yet verified: the note is the approval decision note.
        DB::table('bazaars')
            ->whereNull('verified_by')
            ->whereNotNull('verification_note')
            ->update(['approval_note' => DB::raw('verification_note'), 'verification_note' => null]);
    }

    public function down(): void
    {
        DB::table('bazaars')
            ->whereNull('verified_by')
            ->whereNotNull('approval_note')
            ->whereNull('verification_note')
            ->update(['verification_note' => DB::raw('approval_note')]);

        Schema::table('bazaars', function (Blueprint $table) {
            $table->dropColumn('approval_note');
        });

        Schema::table('evaluation_forms', function (Blueprint $table) {
            $table->dropIndex('evaluation_forms_subject_type_idx');
            $table->dropColumn('subject_type');
        });

        // Bazaar and iftar evaluations cannot exist without the subject columns;
        // their answers and scores are removed by the foreign keys.
        DB::table('activity_evaluations')->whereNull('monthly_activity_id')->delete();
        $this->setNullability('activity_evaluations', 'monthly_activity_id', false);

        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->dropUnique('activity_evaluation_subject_unique');
            $table->dropColumn(['subject_type', 'subject_id', 'occupancy_percent', 'collection_percent', 'meals_fulfilment_percent']);
        });
    }

    private function setNullability(string $table, string $column, bool $nullable): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(sprintf('ALTER TABLE `%s` MODIFY `%s` BIGINT UNSIGNED %s', $table, $column, $nullable ? 'NULL' : 'NOT NULL'));

            return;
        }

        if ($driver === 'pgsql') {
            DB::statement(sprintf('ALTER TABLE "%s" ALTER COLUMN "%s" %s NOT NULL', $table, $column, $nullable ? 'DROP' : 'SET'));

            return;
        }

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unsignedBigInteger($column)->nullable($nullable)->change());
    }
};
