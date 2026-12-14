<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EvaluationForm extends Model
{
    use HasFactory;

    protected $fillable = ['subject_type', 'name_ar', 'name_en', 'description_ar', 'description_en', 'is_active', 'created_by', 'updated_by'];
    protected $attributes = ['subject_type' => 'monthly_activity'];
    protected $casts = ['is_active' => 'boolean'];

    public function scopeForSubjectType($query, string $type)
    {
        return $query->where('subject_type', $type);
    }

    /** The active form used to evaluate a subject type (the oldest one when several are active, as before). */
    public static function activeFor(string $type): ?self
    {
        return static::query()->forSubjectType($type)->where('is_active', true)
            ->with(['questions' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('id')->first();
    }

    public function questions()
    {
        return $this->hasMany(EvaluationQuestion::class)->orderBy('sort_order');
    }

    public function evaluations()
    {
        return $this->hasMany(ActivityEvaluation::class);
    }
}
