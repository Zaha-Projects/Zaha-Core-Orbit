<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quarterly impact measurement per branch (config evaluation.impact).
 * Additive: a new table only; no existing table or row is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evaluation_impact_measures')) {
            return;
        }

        Schema::create('evaluation_impact_measures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter');
            $table->string('indicator_code', 20);
            $table->decimal('achieved_value', 12, 2)->nullable();
            $table->decimal('target_value', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'year', 'quarter', 'indicator_code'], 'evaluation_impact_branch_quarter_unique');
            $table->index(['year', 'quarter'], 'evaluation_impact_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_impact_measures');
    }
};
