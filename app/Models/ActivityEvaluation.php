<?php

namespace App\Models;

use App\Modules\Events\Models\MonthlyActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActivityEvaluation extends Model
{
    use HasFactory;

    protected $fillable = ['monthly_activity_id', 'evaluation_form_id', 'branch_id', 'evaluated_by', 'weighted_points', 'weight_total', 'normalized_score', 'visibility', 'notes', 'submitted_at', 'visibility_updated_by', 'visibility_updated_at', 'satisfaction_percent', 'total_attendance_count', 'suitable_attendance_count', 'suitable_attendance_percent', 'departments_percent', 'location_conformity', 'location_conformity_score', 'target_group_conformity', 'target_group_conformity_score', 'conformity_notes', 'impact_percent', 'impact_notes'];
    protected $casts = ['submitted_at' => 'datetime', 'visibility_updated_at' => 'datetime', 'normalized_score' => 'decimal:2', 'satisfaction_percent' => 'decimal:2', 'suitable_attendance_percent' => 'decimal:2', 'departments_percent' => 'decimal:2', 'location_conformity_score' => 'decimal:2', 'target_group_conformity_score' => 'decimal:2', 'impact_percent' => 'decimal:2', 'total_attendance_count' => 'integer', 'suitable_attendance_count' => 'integer'];

    public function activity() { return $this->belongsTo(MonthlyActivity::class, 'monthly_activity_id'); }
    public function form() { return $this->belongsTo(EvaluationForm::class, 'evaluation_form_id'); }
    public function branch() { return $this->belongsTo(Branch::class); }
    public function evaluator() { return $this->belongsTo(User::class, 'evaluated_by'); }
    public function satisfactionScores() { return $this->hasMany(\App\Modules\Evaluation\Models\SatisfactionScore::class); }
    public function departmentScores() { return $this->hasMany(\App\Modules\Evaluation\Models\DepartmentScore::class); }
    public function answers() { return $this->hasMany(ActivityEvaluationAnswer::class)->orderBy('question_sort_order'); }
}
