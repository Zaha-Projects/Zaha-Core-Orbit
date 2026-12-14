<?php

namespace Database\Seeders;

use App\Modules\Events\Models\EventGoal;
use Illuminate\Database\Seeder;

class EventGoalSeeder extends Seeder
{
    public function run(): void
    {
        $goals = [
            'promote_services' => [
                'name' => 'الترويج والإعلان لخدمات المركز',
                'required_execution_need_code' => 'media_coverage',
            ],
            'increase_partners' => [
                'name' => 'زيادة عدد الشركاء (الداخليين / الخارجيين / المؤسسات / المجتمع المحلي / المنظمات)',
            ],
            'raise_revenue' => [
                'name' => 'رفع الإيراد',
                'requires_amount' => true,
            ],
            'raise_wellbeing' => [
                'name' => 'رفع نسبة الرفاه النفسي والاجتماعي والاقتصادي والوطني والصحي لدى شرائح المجتمع المحلي',
            ],
            'other' => [
                'name' => 'أخرى',
                'is_other' => true,
            ],
        ];

        $sortOrder = 10;
        foreach ($goals as $code => $goal) {
            $existing = EventGoal::query()->where('code', $code)->first();
            if ($existing) {
                // Administrators own the catalogue after the first seed: never
                // overwrite their names, links or activation on a re-run.
                $sortOrder += 10;
                continue;
            }

            EventGoal::query()->create([
                'code' => $code,
                'name' => $goal['name'],
                'is_other' => $goal['is_other'] ?? false,
                'requires_amount' => $goal['requires_amount'] ?? false,
                'required_execution_need_code' => $goal['required_execution_need_code'] ?? null,
                'is_active' => true,
                'is_monthly_activity' => true,
                'is_ramadan_iftar' => false,
                'is_bazaar' => false,
                'sort_order' => $sortOrder,
            ]);
            $sortOrder += 10;
        }
    }
}
