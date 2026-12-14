<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pre_evaluation_questions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name');
            $table->string('execution_need_code', 100)->index();
            $table->json('context_fields')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('pre_evaluations', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('questions_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->decimal('match_percent', 5, 2)->nullable();
            $table->unsignedTinyInteger('target_group_fit')->nullable();
            $table->unsignedTinyInteger('goals_fit')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id'], 'pre_evaluations_subject_unique');
            $table->index(['branch_id', 'submitted_at'], 'pre_evaluations_branch_date_idx');
        });

        Schema::create('pre_evaluation_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pre_evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pre_evaluation_question_id')->nullable()->constrained()->nullOnDelete();
            $table->string('execution_need_code', 100);
            $table->string('kind', 20);
            $table->string('question_text');
            $table->boolean('evaluator_answer');
            $table->boolean('planner_answer')->nullable();
            $table->boolean('is_match');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_evaluation_answers');
        Schema::dropIfExists('pre_evaluations');
        Schema::dropIfExists('pre_evaluation_questions');
    }
};
