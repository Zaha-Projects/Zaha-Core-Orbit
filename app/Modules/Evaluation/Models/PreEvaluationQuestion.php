<?php

namespace App\Modules\Evaluation\Models;

use Illuminate\Database\Eloquent\Model;

class PreEvaluationQuestion extends Model
{
    protected $fillable = ['code', 'name', 'execution_need_code', 'context_fields', 'is_active', 'sort_order'];

    protected $casts = ['context_fields' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeOrdered($query) { return $query->orderBy('sort_order')->orderBy('id'); }
}
