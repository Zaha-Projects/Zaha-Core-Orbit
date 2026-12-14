<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * monthly_activities.evaluation_score becomes a percentage (0–100) written only
 * by the evaluation workflow (normalized_score 1–10 × 10). The legacy formless
 * questions (old evaluation card) are deactivated; their data is kept.
 * Legacy tables/columns (monthly_activity_evaluation_responses,
 * monthly_activity_followups, evaluation_reason, audience_satisfaction_percent,
 * evaluation_assigned_*) are no longer used by the code and are kept as archive.
 */
class UnifyEvaluationScoreAndRetireLegacyQuestions extends Migration
{
    public function up()
    {
        DB::table('activity_evaluations')
            ->whereNotNull('normalized_score')
            ->orderBy('id')
            ->get(['monthly_activity_id', 'normalized_score'])
            ->each(fn ($row) => DB::table('monthly_activities')
                ->where('id', $row->monthly_activity_id)
                ->update(['evaluation_score' => round((float) $row->normalized_score * 10, 2)]));

        if (Schema::hasColumn('evaluation_questions', 'evaluation_form_id')) {
            DB::table('evaluation_questions')->whereNull('evaluation_form_id')->update(['is_active' => false]);
        }
    }

    public function down()
    {
        DB::table('activity_evaluations')
            ->whereNotNull('normalized_score')
            ->get(['monthly_activity_id', 'normalized_score'])
            ->each(fn ($row) => DB::table('monthly_activities')
                ->where('id', $row->monthly_activity_id)
                ->update(['evaluation_score' => $row->normalized_score]));
    }
}
