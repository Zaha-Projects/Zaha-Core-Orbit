<?php

namespace Database\Seeders;

use App\Modules\Evaluation\Models\PreEvaluationQuestion;
use Illuminate\Database\Seeder;

/**
 * Detail questions the evaluation officer answers (yes/no) for every execution
 * need the branch requested. "Is it needed?" is asked automatically for every
 * need and is not stored here. Existing codes are never overwritten so admin
 * edits survive re-seeding.
 */
class PreEvaluationQuestionSeeder extends Seeder
{
    public function run(): void
    {
        $questions = [
            ['volunteers_count', 'هل عدد المتطوعين المطلوب مناسب؟', 'volunteers', ['required_volunteers' => 'عدد المتطوعين', 'volunteer_tasks_summary' => 'المهام']],
            ['correspondence_target', 'هل الجهة المحددة للمخاطبة مناسبة؟', 'official_correspondence', ['official_correspondence_target' => 'الجهة', 'official_correspondence_reason' => 'السبب']],
            ['media_coverage_type', 'هل نوع التغطية الإعلامية المحدد مناسب؟', 'media_coverage', ['execution_needs_payload.media_coverage.types' => 'أنواع التغطية', 'media_coverage_notes' => 'ملاحظات']],
            ['supplies_count', 'هل المستلزمات المطلوبة وعددها مناسبة؟', 'supplies', ['supplies.*.item_name' => 'المستلزمات', 'supplies.*.quantity' => 'الكميات']],
            ['transport_count', 'هل عدد المركبات والركاب مناسب؟', 'transport', ['execution_needs_payload.transport.vehicles_count' => 'عدد المركبات', 'execution_needs_payload.transport.passengers_count' => 'عدد الركاب']],
            ['maintenance_related', 'هل الصيانة المطلوبة مرتبطة بالفعالية؟', 'maintenance_workers', ['execution_needs_payload.maintenance.type' => 'نوع الصيانة']],
            ['gifts_count', 'هل عدد الهدايا والدروع مناسب؟', 'gifts_shields', ['execution_needs_payload.gifts.count' => 'العدد', 'execution_needs_payload.gifts.description' => 'الوصف']],
            ['invitations_fit', 'هل نوع الدعوات وعددها مناسب؟', 'invitations', ['execution_needs_payload.invitations.type' => 'نوع الدعوة', 'execution_needs_payload.invitations.paper_copies' => 'النسخ الورقية']],
            ['partners_fit', 'هل الشركاء المحددون مناسبون؟', 'external_partners', ['partners.*.name' => 'الشركاء']],
            ['sponsorship_fit', 'هل الرعاية المحددة مناسبة؟', 'official_sponsorship', ['sponsors.*.name' => 'الرعاة']],
            ['ceremony_fit', 'هل فقرات الحفل مناسبة؟', 'ceremony_agenda', ['execution_needs_payload.ceremony.items_count' => 'عدد الفقرات']],
            ['programs_fit', 'هل مشاركة البرامج المطلوبة مناسبة؟', 'programs_participation', []],
        ];

        foreach ($questions as $index => [$code, $name, $need, $context]) {
            PreEvaluationQuestion::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'execution_need_code' => $need,
                'context_fields' => $context,
                'is_active' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
        }
    }
}
