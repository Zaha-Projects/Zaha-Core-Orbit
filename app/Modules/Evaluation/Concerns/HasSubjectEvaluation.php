<?php

namespace App\Modules\Evaluation\Concerns;

use App\Models\ActivityEvaluation;

/**
 * The evaluation of a subject stored through activity_evaluations.subject_*.
 * Monthly activities keep their monthly_activity_id relation (activityEvaluation).
 */
trait HasSubjectEvaluation
{
    public function evaluation()
    {
        return $this->hasOne(ActivityEvaluation::class, 'subject_id')
            ->where('subject_type', $this->evaluationSubjectType());
    }

    public function evaluationSubjectId(): int
    {
        return (int) $this->getKey();
    }

    public function evaluationBranchId(): int
    {
        return (int) $this->branch_id;
    }
}
