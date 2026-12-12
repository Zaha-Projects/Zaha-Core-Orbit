<?php

namespace App\Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;

class EventGoal extends Model
{
    protected $fillable = [
        'code',
        'name',
        'is_other',
        'requires_amount',
        'required_execution_need_code',
        'is_active',
        'is_monthly_activity',
        'is_ramadan_iftar',
        'is_bazaar',
        'sort_order',
    ];

    protected $casts = [
        'is_other' => 'boolean',
        'requires_amount' => 'boolean',
        'is_active' => 'boolean',
        'is_monthly_activity' => 'boolean',
        'is_ramadan_iftar' => 'boolean',
        'is_bazaar' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function selections()
    {
        return $this->hasMany(EventGoalSelection::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForMonthlyActivities($query)
    {
        return $query->where('is_monthly_activity', true);
    }

    public function scopeForRamadanIftars($query)
    {
        return $query->where('is_ramadan_iftar', true);
    }

    public function scopeForBazaars($query)
    {
        return $query->where('is_bazaar', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
