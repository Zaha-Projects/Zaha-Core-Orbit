<?php

namespace App\Modules\Evaluation\Models;

use App\Models\User;
use App\Modules\Events\Models\MonthlyActivity;
use Illuminate\Database\Eloquent\Model;

/** Follow-up review of one monthly activity (needs, place, satisfaction). */
class EventReview extends Model
{
    protected $table = 'evaluation_event_reviews';

    protected $fillable = ['monthly_activity_id', 'needs', 'place', 'place_reason', 'satisfaction', 'entered_by', 'updated_by'];

    protected $casts = [
        'needs' => 'array',
        'satisfaction' => 'array',
        'place' => 'integer',
    ];

    public function monthlyActivity()
    {
        return $this->belongsTo(MonthlyActivity::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
