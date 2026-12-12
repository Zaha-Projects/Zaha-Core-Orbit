<?php

namespace App\Modules\Evaluation\Models;

use App\Models\ActivityEvaluation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class DepartmentScore extends Model
{
    protected $table = 'evaluation_department_scores';

    protected $fillable = ['subject_type', 'subject_id', 'activity_evaluation_id', 'department', 'item_code', 'option_code', 'is_applicable', 'score', 'notes', 'entered_by'];

    protected $casts = ['is_applicable' => 'boolean', 'score' => 'decimal:2'];

    public function evaluation() { return $this->belongsTo(ActivityEvaluation::class, 'activity_evaluation_id'); }
    public function enteredBy() { return $this->belongsTo(User::class, 'entered_by'); }
}
