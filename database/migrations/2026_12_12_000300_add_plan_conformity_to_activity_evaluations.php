<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPlanConformityToActivityEvaluations extends Migration
{
    public function up()
    {
        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->string('location_conformity', 40)->nullable()->after('departments_percent');
            $table->decimal('location_conformity_score', 5, 2)->nullable()->after('location_conformity');
            $table->string('target_group_conformity', 40)->nullable()->after('location_conformity_score');
            $table->decimal('target_group_conformity_score', 5, 2)->nullable()->after('target_group_conformity');
            $table->text('conformity_notes')->nullable()->after('target_group_conformity_score');
        });
    }

    public function down()
    {
        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->dropColumn(['location_conformity', 'location_conformity_score', 'target_group_conformity', 'target_group_conformity_score', 'conformity_notes']);
        });
    }
}
