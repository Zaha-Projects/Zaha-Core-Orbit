<?php

namespace App\Modules\Evaluation\Models;

use App\Models\ActivityEvaluation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SatisfactionScore extends Model
{
    protected $table = 'evaluation_satisfaction_scores';

    protected $fillable = ['subject_type', 'subject_id', 'activity_evaluation_id', 'stakeholder_type', 'is_applicable', 'percent', 'respondents_count', 'collection_method', 'notes', 'entered_by'];

    protected $casts = ['is_applicable' => 'boolean', 'percent' => 'decimal:2', 'respondents_count' => 'integer'];

    public function evaluation() { return $this->belongsTo(ActivityEvaluation::class, 'activity_evaluation_id'); }
    public function enteredBy() { return $this->belongsTo(User::class, 'entered_by'); }
}
