<?php

namespace App\Modules\Evaluation\Models;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One branch's evaluation sheet for one month (plan, departments, account holders). */
class MonthlySheet extends Model
{
    protected $table = 'evaluation_monthly_sheets';

    protected $fillable = ['branch_id', 'year', 'month', 'plan', 'departments', 'accounts', 'entered_by', 'updated_by'];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'plan' => 'array',
        'departments' => 'array',
        'accounts' => 'array',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
