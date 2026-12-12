<?php

namespace Tests\Feature;

use App\Models\ActivityEvaluation;
use App\Models\Branch;
use App\Models\EvaluationForm;
use App\Models\EvaluationQuestion;
use App\Models\User;
use App\Modules\Evaluation\Models\DepartmentScore;
use App\Modules\Evaluation\Models\SatisfactionScore;
use App\Modules\Evaluation\Services\PostExecutionEvaluationService;
use App\Modules\Events\Models\MonthlyActivity;
use App\Services\ActivityEvaluationService;
use App\Support\HijriDateFormatter;
use Database\Factories\MonthlyActivityFactory;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostExecutionEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;
    private MonthlyActivity $activity;
    private EvaluationForm $form;
    private EvaluationQuestion $question;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(HijriDateFormatter::class, new class extends HijriDateFormatter {
            public function format(\Carbon\CarbonInterface $date): string
            {
                return '';
            }
        });
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolesSeeder::class);
        $this->seed(EvaluationWorkflowPermissionSeeder::class);

        $branch = Branch::factory()->create();
        $this->officer = User::factory()->create(['branch_id' => $branch->id]);
        $this->officer->syncRoles(['followup_officer']);
        $this->officer->assignedBranches()->sync([$branch->id]);

        $this->activity = MonthlyActivityFactory::new()->create([
            'branch_id' => $branch->id,
            'status' => 'post_execution_submitted',
            'actual_attendance' => 80,
            'needs_volunteers' => true,
            'needs_media_coverage' => true,
            'post_execution_payload' => ['attendance' => 80],
        ]);
        $this->form = EvaluationForm::create(['name_ar' => 'نموذج', 'name_en' => 'Form', 'is_active' => true]);
        $this->question = EvaluationQuestion::create([
            'evaluation_form_id' => $this->form->id, 'question' => 'Quality', 'question_ar' => 'الجودة', 'question_en' => 'Quality',
            'answer_type' => 'score_10', 'minimum_score' => 1, 'maximum_score' => 10, 'weight' => 1, 'is_required' => true, 'is_active' => true,
        ]);
        app(ActivityEvaluationService::class)->synchronizeVerificationFields($this->activity);
        $this->activity->postExecutionVerifications()->update(['status' => 'correct']);
    }

    private function departments(array $overrides = []): array
    {
        $rows = [];
        foreach (config('evaluation.departments') as $department) {
            foreach ($department['items'] as $code => $item) {
                $rows[$code] = ['option' => PostExecutionEvaluationService::NOT_APPLICABLE];
            }
        }

        return array_replace($rows, $overrides);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'evaluation_form_id' => (string) $this->form->id,
            'answers' => [$this->question->id => ['score' => 8]],
            'satisfaction' => [
                'service_recipients' => ['percent' => 90, 'respondents_count' => 40, 'collection_method' => 'electronic'],
                'partners' => ['not_applicable' => '1'],
                'employees' => ['percent' => 70],
            ],
            'attendance' => ['total' => 80, 'suitable' => 60],
            'conformity' => ['location' => 'as_planned', 'target_group' => 'partial', 'notes' => 'حضور أطفال مع الأمهات'],
            'impact' => ['percent' => 65, 'notes' => 'تغير ملحوظ في المهارات'],
            'departments' => $this->departments([
                'media_coverage' => ['option' => 'yes'],
                'volunteers_count' => ['option' => 'no'],
                'volunteers_source' => ['option' => 'liaison_officer'],
            ]),
        ], $overrides);
    }

    public function test_followup_officer_submits_satisfaction_attendance_and_departments(): void
    {
        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), $this->payload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $evaluation = ActivityEvaluation::query()->where('monthly_activity_id', $this->activity->id)->sole();

        // (90 + 70) / 2 — partners are not applicable and excluded.
        $this->assertEquals(80.0, (float) $evaluation->satisfaction_percent);
        $this->assertSame(80, $evaluation->total_attendance_count);
        $this->assertSame(60, $evaluation->suitable_attendance_count);
        $this->assertEquals(75.0, (float) $evaluation->suitable_attendance_percent);
        // communication = 100 (media only), volunteering = (0 + 50) / 2 = 25 → (100 + 25) / 2.
        $this->assertEquals(62.5, (float) $evaluation->departments_percent);

        $this->assertDatabaseHas('evaluation_satisfaction_scores', [
            'subject_type' => 'monthly_activity', 'subject_id' => $this->activity->id, 'stakeholder_type' => 'partners',
            'is_applicable' => false, 'percent' => null, 'activity_evaluation_id' => $evaluation->id,
        ]);
        $this->assertSame(3, SatisfactionScore::query()->where('activity_evaluation_id', $evaluation->id)->count());
        $this->assertSame(
            count(array_merge(...array_map(fn ($d) => array_keys($d['items']), array_values(config('evaluation.departments'))))),
            DepartmentScore::query()->where('activity_evaluation_id', $evaluation->id)->count()
        );
        $this->assertDatabaseHas('evaluation_department_scores', [
            'activity_evaluation_id' => $evaluation->id, 'item_code' => 'volunteers_source', 'option_code' => 'liaison_officer', 'score' => 50,
        ]);
    }

    public function test_plan_conformity_is_required_and_stored_with_scores(): void
    {
        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), array_replace($this->payload(), ['conformity' => ['location' => 'somewhere']]))
            ->assertSessionHasErrors(['conformity.location', 'conformity.target_group']);
        $this->assertSame(0, ActivityEvaluation::query()->where('monthly_activity_id', $this->activity->id)->count());

        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('activity_evaluations', [
            'monthly_activity_id' => $this->activity->id,
            'location_conformity' => 'as_planned', 'location_conformity_score' => 100,
            'target_group_conformity' => 'partial', 'target_group_conformity_score' => 50,
            'conformity_notes' => 'حضور أطفال مع الأمهات',
            'impact_percent' => 65, 'impact_notes' => 'تغير ملحوظ في المهارات',
        ]);
    }

    public function test_failed_submission_returns_to_the_form_with_errors_and_entered_values(): void
    {
        $payload = $this->payload();
        unset($payload['impact']);

        $this->actingAs($this->officer)
            ->from(route('evaluations.create', $this->activity))
            ->followingRedirects()
            ->post(route('evaluations.store', $this->activity), $payload)
            ->assertOk()
            ->assertSee(__('evaluation.validation.fix_errors'))
            ->assertSee('value="'.$payload['attendance']['suitable'].'"', false);
    }

    public function test_arabic_counts_use_the_arabic_plural_forms(): void
    {
        app()->setLocale('ar');

        $this->assertSame('سؤال واحد', trans_choice('evaluation.form.questions_count', 1, ['count' => 1]));
        $this->assertSame('سؤالان', trans_choice('evaluation.form.questions_count', 2, ['count' => 2]));
        $this->assertSame('10 أسئلة', trans_choice('evaluation.form.questions_count', 10, ['count' => 10]));
        $this->assertSame('13 حقلًا', trans_choice('evaluation.verification.fields_count', 13, ['count' => 13]));
    }

    public function test_required_satisfaction_cannot_be_marked_not_applicable(): void
    {
        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), $this->payload([
                'satisfaction' => ['service_recipients' => ['percent' => null], 'employees' => ['not_applicable' => '1']],
            ]))
            ->assertSessionHasErrors(['satisfaction.service_recipients.percent', 'satisfaction.employees.not_applicable']);

        $this->assertDatabaseCount('activity_evaluations', 0);
    }

    public function test_partners_percent_is_required_when_applicable(): void
    {
        $payload = $this->payload();
        $payload['satisfaction']['partners'] = ['not_applicable' => '0'];

        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), $payload)
            ->assertSessionHasErrors('satisfaction.partners.percent');
    }

    public function test_suitable_attendance_cannot_exceed_total_and_departments_need_valid_options(): void
    {
        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), $this->payload([
                'attendance' => ['total' => 10, 'suitable' => 11],
                'departments' => ['media_coverage' => ['option' => 'excellent']],
            ]))
            ->assertSessionHasErrors(['attendance.suitable', 'departments.media_coverage.option']);

        $payload = $this->payload();
        unset($payload['departments']['invitation_cards']);
        $this->actingAs($this->officer)
            ->post(route('evaluations.store', $this->activity), $payload)
            ->assertSessionHasErrors('departments.invitation_cards.option');

        $this->assertDatabaseCount('activity_evaluations', 0);
    }

    public function test_all_not_applicable_departments_leave_the_percent_empty(): void
    {
        $payload = $this->payload(['attendance' => ['total' => 0, 'suitable' => 0]]);
        $payload['departments'] = $this->departments();

        $this->actingAs($this->officer)->post(route('evaluations.store', $this->activity), $payload)->assertSessionHasNoErrors();

        $evaluation = ActivityEvaluation::query()->sole();
        $this->assertNull($evaluation->departments_percent);
        $this->assertNull($evaluation->suitable_attendance_percent);
    }

    public function test_form_shows_new_sections_with_defaults_from_the_activity(): void
    {
        $response = $this->actingAs($this->officer)->get(route('evaluations.create', $this->activity))->assertOk();

        $response->assertSee('نسب الرضا')
            ->assertSee('رضا متلقي الخدمة')
            ->assertSee('الحضور الملائم للفئة المستهدفة')
            ->assertSee('تقييم الأقسام الداخلية')
            ->assertSee('name="attendance[total]" value="80"', false);

        $defaults = app(PostExecutionEvaluationService::class)->defaults($this->activity);
        // Volunteers were requested → must be rated; invitations were not → not applicable.
        $this->assertNull($defaults['departments']['volunteers_count']['option']);
        $this->assertSame(PostExecutionEvaluationService::NOT_APPLICABLE, $defaults['departments']['invitation_cards']['option']);
    }

    public function test_evaluation_page_shows_the_post_execution_summary(): void
    {
        $this->actingAs($this->officer)->post(route('evaluations.store', $this->activity), $this->payload())->assertSessionHasNoErrors();
        $evaluation = ActivityEvaluation::query()->sole();

        $this->actingAs($this->officer)->get(route('evaluations.show', $evaluation))
            ->assertOk()
            ->assertSee('التقييم بعد التنفيذ')
            ->assertSee('ضابط ارتباط التطوع')
            ->assertSee('62.5%')
            ->assertSee('60 / 80');
    }

    public function test_service_submission_without_post_execution_data_keeps_working(): void
    {
        $evaluation = app(ActivityEvaluationService::class)->submit($this->activity, $this->form, $this->officer, [$this->question->id => ['score' => 10]]);

        $this->assertNull($evaluation->fresh()->satisfaction_percent);
        $this->assertSame(0, SatisfactionScore::query()->count());
    }

    public function test_legacy_audience_satisfaction_prefills_service_recipients(): void
    {
        SatisfactionScore::create([
            'subject_type' => 'monthly_activity', 'subject_id' => $this->activity->id,
            'stakeholder_type' => 'service_recipients', 'percent' => 66.5,
        ]);

        $defaults = app(PostExecutionEvaluationService::class)->defaults($this->activity);
        $this->assertEquals(66.5, (float) $defaults['satisfaction']['service_recipients']['percent']);

        // Submitting overwrites the legacy row instead of duplicating it.
        $this->actingAs($this->officer)->post(route('evaluations.store', $this->activity), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('evaluation_satisfaction_scores')->where('stakeholder_type', 'service_recipients')->count());
        $this->assertEquals(90.0, (float) SatisfactionScore::query()->where('stakeholder_type', 'service_recipients')->value('percent'));
    }
}
