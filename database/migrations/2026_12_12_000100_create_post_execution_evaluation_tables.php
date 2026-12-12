<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_satisfaction_scores', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('activity_evaluation_id')->nullable()->constrained('activity_evaluations')->cascadeOnDelete();
            $table->string('stakeholder_type', 50);
            $table->boolean('is_applicable')->default(true);
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedInteger('respondents_count')->nullable();
            $table->string('collection_method', 30)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'stakeholder_type'], 'evaluation_satisfaction_subject_unique');
        });

        Schema::create('evaluation_department_scores', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('activity_evaluation_id')->nullable()->constrained('activity_evaluations')->cascadeOnDelete();
            $table->string('department', 50);
            $table->string('item_code', 80);
            $table->string('option_code', 50)->nullable();
            $table->boolean('is_applicable')->default(true);
            $table->decimal('score', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'item_code'], 'evaluation_department_subject_item_unique');
            $table->index(['subject_type', 'subject_id', 'department'], 'evaluation_department_subject_idx');
        });

        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->decimal('satisfaction_percent', 5, 2)->nullable()->after('normalized_score');
            $table->unsignedInteger('total_attendance_count')->nullable()->after('satisfaction_percent');
            $table->unsignedInteger('suitable_attendance_count')->nullable()->after('total_attendance_count');
            $table->decimal('suitable_attendance_percent', 5, 2)->nullable()->after('suitable_attendance_count');
            $table->decimal('departments_percent', 5, 2)->nullable()->after('suitable_attendance_percent');
        });

        // Legacy single "audience satisfaction %" becomes the service recipients
        // satisfaction of older activities (preliminary decision, see plan).
        if (Schema::hasColumn('monthly_activities', 'audience_satisfaction_percent')) {
            DB::table('monthly_activities')
                ->whereNotNull('audience_satisfaction_percent')
                ->orderBy('id')
                ->select(['id', 'audience_satisfaction_percent'])
                ->chunk(500, function ($rows) {
                    $now = now();
                    DB::table('evaluation_satisfaction_scores')->insertOrIgnore($rows->map(fn ($row) => [
                        'subject_type' => 'monthly_activity',
                        'subject_id' => $row->id,
                        'stakeholder_type' => 'service_recipients',
                        'is_applicable' => true,
                        'percent' => max(0, min(100, (float) $row->audience_satisfaction_percent)),
                        'notes' => 'منقول من حقل رضا الجمهور القديم',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all());
                });
        }
    }

    public function down(): void
    {
        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->dropColumn(['satisfaction_percent', 'total_attendance_count', 'suitable_attendance_count', 'suitable_attendance_percent', 'departments_percent']);
        });
        Schema::dropIfExists('evaluation_department_scores');
        Schema::dropIfExists('evaluation_satisfaction_scores');
    }
};
