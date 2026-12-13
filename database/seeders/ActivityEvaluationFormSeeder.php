<?php

namespace Database\Seeders;

use App\Models\EvaluationForm;
use App\Models\EvaluationQuestion;
use App\Modules\Events\Models\EventSubjectTypes;
use Illuminate\Database\Seeder;

class ActivityEvaluationFormSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedForm(EventSubjectTypes::MONTHLY_ACTIVITY, 'Activity Evaluation Form', 'نموذج تقييم الفعالية', 'النموذج القياسي لتقييم الفعاليات بعد التنفيذ.', 'Standard post-execution activity evaluation.', [
            ['مدى تحقيق الفعالية لأهدافها', 'Achievement of activity objectives'],
            ['مستوى تنظيم الفعالية', 'Activity organization'],
            ['مدى الالتزام بالخطة المعتمدة', 'Compliance with the approved plan'],
            ['مستوى تفاعل المشاركين', 'Participant engagement'],
            ['ملاءمة مكان تنفيذ الفعالية', 'Suitability of the venue'],
            ['كفاءة فريق التنفيذ', 'Execution team efficiency'],
            ['جودة إدارة الوقت', 'Time management quality'],
            ['جودة المخرجات والنتائج', 'Quality of outputs and outcomes'],
            ['دقة بيانات إكمال ما بعد التنفيذ', 'Post-execution data accuracy'],
            ['التقييم العام للفعالية', 'Overall activity evaluation'],
        ]);

        // Provisional questions (plan §3.0, decision 5): editable from "Evaluation forms".
        $this->seedForm(EventSubjectTypes::BAZAAR, 'Bazaar Evaluation Form', 'نموذج تقييم البازار', 'تقييم البازار بعد التحقق من تنفيذه.', 'Post-execution bazaar evaluation.', [
            ['مدى تحقيق البازار لأهدافه', 'Achievement of the bazaar objectives'],
            ['تنظيم الموقع وتوزيع الطاولات', 'Site organization and table layout'],
            ['الالتزام بالخطة المعتمدة (الموعد والموقع والفئات)', 'Compliance with the approved plan (date, place, groups)'],
            ['تنوع المعروضات وجودتها', 'Variety and quality of the products'],
            ['الالتزام بشروط تأجير الطاولات والتحصيل', 'Compliance with the table rental terms and collection'],
            ['الإقبال والترويج', 'Turnout and promotion'],
            ['كفاءة فريق التنفيذ', 'Execution team efficiency'],
            ['التقييم العام للبازار', 'Overall bazaar evaluation'],
        ]);

        $this->seedForm(EventSubjectTypes::RAMADAN_IFTAR, 'Ramadan Iftar Evaluation Form', 'نموذج تقييم الإفطار الرمضاني', 'تقييم الإفطار بعد اعتماد تقرير المتابعة.', 'Post-execution Ramadan iftar evaluation, after the monitoring report is approved.', [
            ['مدى تحقيق الإفطار لأهدافه', 'Achievement of the iftar objectives'],
            ['مستوى التنظيم والاستقبال', 'Organization and reception'],
            ['الالتزام بالخطة المعتمدة (الموعد والمكان والفئات)', 'Compliance with the approved plan (date, place, groups)'],
            ['جودة الوجبات وكفايتها', 'Quality and sufficiency of the meals'],
            ['الالتزام بإرشادات الإفطارات', 'Compliance with the iftar guidance'],
            ['البرنامج المرافق', 'Accompanying program'],
            ['كفاءة فريق التنفيذ والمتطوعين', 'Execution team and volunteers efficiency'],
            ['التقييم العام للإفطار', 'Overall iftar evaluation'],
        ]);
    }

    /** Idempotent: the form is found by subject type and English name; existing questions are kept as edited. */
    private function seedForm(string $subjectType, string $nameEn, string $nameAr, string $descriptionAr, string $descriptionEn, array $questions): void
    {
        $form = EvaluationForm::query()->firstOrCreate(
            ['subject_type' => $subjectType, 'name_en' => $nameEn],
            ['name_ar' => $nameAr, 'description_ar' => $descriptionAr, 'description_en' => $descriptionEn, 'is_active' => true]
        );

        foreach ($questions as $index => $labels) {
            EvaluationQuestion::query()->firstOrCreate(
                ['evaluation_form_id' => $form->id, 'question_ar' => $labels[0]],
                [
                    'question' => $labels[0],
                    'question_en' => $labels[1],
                    'answer_type' => 'score_10',
                    'minimum_score' => 1,
                    'maximum_score' => 10,
                    'weight' => 1,
                    'sort_order' => $index + 1,
                    'is_required' => true,
                    'is_active' => true,
                ]
            );
        }
    }
}
