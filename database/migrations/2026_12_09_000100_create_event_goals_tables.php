<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event goals ("الهدف من إقامة الفعالية") reference catalogue.
 *
 * Goals are administrator-managed reference data, exactly like target groups:
 * a goal may demand an amount (e.g. raising revenue) and may make one execution
 * need mandatory (e.g. promoting the center's services requires media coverage).
 * Selections are stored per event subject so Ramadan iftars and bazaars can
 * adopt the catalogue later without another schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_goals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name')->unique();
            $table->boolean('is_other')->default(false);
            $table->boolean('requires_amount')->default(false);
            $table->string('required_execution_need_code', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_monthly_activity')->default(true);
            $table->boolean('is_ramadan_iftar')->default(false);
            $table->boolean('is_bazaar')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('event_goal_selections', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('event_goal_id')->constrained('event_goals')->restrictOnDelete();
            $table->string('custom_text')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'event_goal_id'], 'event_goal_selections_subject_goal_unique');
            $table->index(['subject_type', 'subject_id'], 'event_goal_selections_subject_idx');
        });

        Schema::table('monthly_activities', function (Blueprint $table) {
            $table->boolean('is_national_occasion')->default(false)->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('monthly_activities', function (Blueprint $table) {
            $table->dropColumn('is_national_occasion');
        });
        Schema::dropIfExists('event_goal_selections');
        Schema::dropIfExists('event_goals');
    }
};
