<?php

namespace App\Modules\Evaluation\Models;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One impact indicator of one branch in one quarter (config evaluation.impact).
 */
class ImpactMeasure extends Model
{
    protected $table = 'evaluation_impact_measures';

    protected $fillable = ['branch_id', 'year', 'quarter', 'indicator_code', 'achieved_value', 'target_value', 'notes', 'entered_by', 'updated_by'];

    protected $casts = [
        'year' => 'integer',
        'quarter' => 'integer',
        'achieved_value' => 'decimal:2',
        'target_value' => 'decimal:2',
    ];

    public function branch() { return $this->belongsTo(Branch::class); }
    public function enteredBy() { return $this->belongsTo(User::class, 'entered_by'); }
    public function updatedBy() { return $this->belongsTo(User::class, 'updated_by'); }

    public function scopeForQuarter(Builder $query, int $year, int $quarter): Builder
    {
        return $query->where('year', $year)->where('quarter', $quarter);
    }
}
