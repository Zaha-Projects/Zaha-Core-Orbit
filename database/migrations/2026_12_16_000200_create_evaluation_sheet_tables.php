<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly branch evaluation sheet (config evaluation.sheet). Additive: two new
 * tables, nothing existing is altered.
 *
 * - evaluation_event_reviews: one row per monthly activity (execution needs,
 *   place and satisfaction). The month comes from the activity itself.
 * - evaluation_monthly_sheets: one row per branch and month (monthly plan,
 *   supporting departments and account-holder efficiency).
 *
 * The rated values are stored as JSON keyed by the config codes; every score
 * is calculated when read, so it always follows the current data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('evaluation_event_reviews')) {
            Schema::create('evaluation_event_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monthly_activity_id')->unique()->constrained('monthly_activities')->cascadeOnDelete();
                $table->json('needs')->nullable();
                $table->unsignedTinyInteger('place')->nullable();
                $table->string('place_reason', 500)->nullable();
                $table->json('satisfaction')->nullable();
                $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('evaluation_monthly_sheets')) {
            Schema::create('evaluation_monthly_sheets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->json('plan')->nullable();
                $table->json('departments')->nullable();
                $table->json('accounts')->nullable();
                $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['branch_id', 'year', 'month'], 'evaluation_sheet_branch_month_unique');
                $table->index(['year', 'month'], 'evaluation_sheet_period_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_monthly_sheets');
        Schema::dropIfExists('evaluation_event_reviews');
    }
};
