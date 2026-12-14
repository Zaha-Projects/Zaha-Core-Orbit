<?php

namespace App\Modules\Evaluation\Models;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonthlyActivity;
use Illuminate\Database\Eloquent\Model;

class PreEvaluation extends Model
{
    protected $fillable = ['subject_type', 'subject_id', 'branch_id', 'evaluated_by', 'questions_count', 'matched_count', 'match_percent', 'target_group_fit', 'goals_fit', 'notes', 'submitted_at'];

    protected $casts = ['match_percent' => 'decimal:2', 'target_group_fit' => 'integer', 'goals_fit' => 'integer', 'questions_count' => 'integer', 'matched_count' => 'integer', 'submitted_at' => 'datetime'];

    public function answers() { return $this->hasMany(PreEvaluationAnswer::class)->orderBy('id'); }
    public function evaluator() { return $this->belongsTo(User::class, 'evaluated_by'); }
    public function branch() { return $this->belongsTo(Branch::class); }

    public function monthlyActivity()
    {
        return $this->belongsTo(MonthlyActivity::class, 'subject_id');
    }

    public function isMonthlyActivity(): bool
    {
        return $this->subject_type === EventSubjectTypes::MONTHLY_ACTIVITY;
    }
}
