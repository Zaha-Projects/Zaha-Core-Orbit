<?php

namespace App\Modules\Evaluation\Models;

use Illuminate\Database\Eloquent\Model;

class PreEvaluationAnswer extends Model
{
    public const KIND_NEEDED = 'needed';
    public const KIND_DETAIL = 'detail';

    protected $fillable = ['pre_evaluation_id', 'pre_evaluation_question_id', 'execution_need_code', 'kind', 'question_text', 'evaluator_answer', 'planner_answer', 'is_match', 'note'];

    protected $casts = ['evaluator_answer' => 'boolean', 'planner_answer' => 'boolean', 'is_match' => 'boolean'];

    public function preEvaluation() { return $this->belongsTo(PreEvaluation::class); }
}
