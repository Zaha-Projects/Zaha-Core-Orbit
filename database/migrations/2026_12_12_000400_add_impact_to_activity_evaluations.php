<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddImpactToActivityEvaluations extends Migration
{
    public function up()
    {
        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->decimal('impact_percent', 5, 2)->nullable()->after('conformity_notes');
            $table->text('impact_notes')->nullable()->after('impact_percent');
        });
    }

    public function down()
    {
        Schema::table('activity_evaluations', function (Blueprint $table) {
            $table->dropColumn(['impact_percent', 'impact_notes']);
        });
    }
}
