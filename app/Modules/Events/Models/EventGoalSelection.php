<?php

namespace App\Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;

class EventGoalSelection extends Model
{
    protected $fillable = [
        'subject_type',
        'subject_id',
        'event_goal_id',
        'custom_text',
        'amount',
    ];

    protected $casts = [
        'subject_id' => 'integer',
        'event_goal_id' => 'integer',
        'amount' => 'decimal:2',
    ];

    public function eventGoal()
    {
        return $this->belongsTo(EventGoal::class);
    }
}
