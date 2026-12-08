<?php

namespace Tests\Concerns;

use App\Modules\Events\Models\EventGoal;

trait CreatesEventGoals
{
    /** Request fields for a valid, plain event goal selection on the monthly planning form. */
    protected function eventGoalPayload(): array
    {
        $goal = EventGoal::query()->firstOrCreate(['code' => 'test_plain_goal'], [
            'name' => 'هدف اختباري',
            'is_active' => true,
            'is_monthly_activity' => true,
            'sort_order' => 1,
        ]);

        return ['event_goal_ids' => [$goal->id]];
    }
}
