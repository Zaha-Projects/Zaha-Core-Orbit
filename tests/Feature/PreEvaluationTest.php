<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Evaluation\Models\PreEvaluation;
use App\Modules\Evaluation\Models\PreEvaluationQuestion;
use App\Modules\Evaluation\Services\PreEvaluationService;
use App\Modules\Events\Models\ExecutionNeedType;
use App\Modules\Events\Models\MonthlyActivity;
use App\Support\HijriDateFormatter;
use Database\Factories\MonthlyActivityFactory;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\PreEvaluationQuestionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PreEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private User $evaluator;
    private MonthlyActivity $activity;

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
        $this->seed(PreEvaluationQuestionSeeder::class);

        $this->evaluator = User::factory()->create();
        $this->evaluator->syncRoles(['evaluation_officer']);

        $this->activity = MonthlyActivityFactory::new()->create([
            'branch_id' => Branch::factory()->create()->id,
            'status' => 'approved',
            'needs_volunteers' => true,
            'needs_media_coverage' => false,
        ]);
        $this->activity->volunteerNeed()->create(['required_volunteers' => 12]);
    }

    private function needs(): array
    {
        return app(PreEvaluationService::class)->needsFor($this->activity);
    }

    /** Answers every question as the branch did, optionally overriding some. */
    private function payload(array $neededOverrides = [], array $detailOverrides = []): array
    {
        $needed = [];
        $detail = [];
        foreach ($this->needs() as $code => $need) {
            $needed[$code] = $need['selected'] ? '1' : '0';
            if ($need['selected']) {
                foreach ($need['questions'] as $question) $detail[$question['id']] = '1';
            }
        }

        return [
            'needed' => array_replace($needed, $neededOverrides),
            'detail' => array_replace($detail, $detailOverrides),
            'target_group_fit' => 'suitable',
            'goals_fit' => 'very_suitable',
            'notes' => 'خطة واضحة',
        ];
    }

    public function test_evaluation_officer_has_the_permission_and_sees_awaiting_activities(): void
    {
        $this->assertTrue($this->evaluator->can('evaluation.pre.submit'));
        MonthlyActivityFactory::new()->create(['title' => 'Draft only', 'status' => 'draft']);

        $this->actingAs($this->evaluator)->get(route('evaluations.pre.index'))
            ->assertOk()
            ->assertSee($this->activity->title)
            ->assertDontSee('Draft only');
    }

    public function test_needs_list_asks_detail_questions_only_for_requested_needs(): void
    {
        $needs = $this->needs();

        $this->assertTrue($needs['volunteers']['selected']);
        $this->assertSame(['هل عدد المتطوعين المطلوب مناسب؟'], array_column($needs['volunteers']['questions'], 'name'));
        $this->assertSame('12', $needs['volunteers']['context']['عدد المتطوعين']);
        $this->assertFalse($needs['media_coverage']['selected']);

        $this->actingAs($this->evaluator)->get(route('evaluations.pre.create', $this->activity))
            ->assertOk()
            ->assertSee('هل عدد المتطوعين المطلوب مناسب؟')
            ->assertDontSee('هل نوع التغطية الإعلامية المحدد مناسب؟')
            ->assertSee('لم يطلبه الفرع');
    }

    public function test_full_agreement_scores_one_hundred_percent(): void
    {
        $this->actingAs($this->evaluator)->post(route('evaluations.pre.store', $this->activity), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $pre = PreEvaluation::query()->sole();
        $this->assertEquals(100.0, (float) $pre->match_percent);
        $this->assertSame(count($this->needs()) + 1, $pre->questions_count); // every "needed?" + 1 volunteer detail
        $this->assertSame(75, $pre->target_group_fit);
        $this->assertSame(100, $pre->goals_fit);
        $this->assertSame($this->activity->branch_id, $pre->branch_id);
    }

    public function test_disagreements_lower_the_match_percent_and_are_recorded(): void
    {
        $volunteerQuestion = PreEvaluationQuestion::query()->where('code', 'volunteers_count')->sole();
        $payload = $this->payload(
            ['media_coverage' => '1'],              // the branch forgot a needed need
            [$volunteerQuestion->id => '0']           // the requested count is not suitable
        );

        $this->actingAs($this->evaluator)->post(route('evaluations.pre.store', $this->activity), $payload)->assertSessionHasNoErrors();

        $pre = PreEvaluation::query()->sole();
        $total = count($this->needs()) + 1;
        $this->assertSame($total - 2, $pre->matched_count);
        $this->assertEquals(round(($total - 2) / $total * 100, 2), (float) $pre->match_percent);
        $this->assertDatabaseHas('pre_evaluation_answers', [
            'pre_evaluation_id' => $pre->id, 'execution_need_code' => 'media_coverage', 'kind' => 'needed',
            'evaluator_answer' => true, 'planner_answer' => false, 'is_match' => false,
        ]);
        $this->assertDatabaseHas('pre_evaluation_answers', [
            'pre_evaluation_id' => $pre->id, 'pre_evaluation_question_id' => $volunteerQuestion->id, 'is_match' => false,
        ]);

        $this->actingAs($this->evaluator)->get(route('evaluations.pre.show', $pre))
            ->assertOk()
            ->assertSee('غير متطابق')
            ->assertSee(rtrim(rtrim(number_format((float) $pre->match_percent, 2), '0'), '.').'%');
    }

    public function test_every_need_and_both_ratings_are_required(): void
    {
        $payload = $this->payload();
        unset($payload['needed']['media_coverage'], $payload['target_group_fit']);
        $payload['detail'] = [];

        $volunteerQuestion = PreEvaluationQuestion::query()->where('code', 'volunteers_count')->sole();
        $this->actingAs($this->evaluator)->post(route('evaluations.pre.store', $this->activity), $payload)
            ->assertSessionHasErrors(['needed.media_coverage', 'target_group_fit', 'detail.'.$volunteerQuestion->id]);

        $this->assertDatabaseCount('pre_evaluations', 0);
    }

    public function test_only_approved_activities_can_be_pre_evaluated_once(): void
    {
        $draft = MonthlyActivityFactory::new()->create(['status' => 'draft']);
        $this->actingAs($this->evaluator)->get(route('evaluations.pre.create', $draft))->assertStatus(422);

        $this->actingAs($this->evaluator)->post(route('evaluations.pre.store', $this->activity), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->evaluator)->post(route('evaluations.pre.store', $this->activity), $this->payload())->assertSessionHasErrors('activity');
        $this->assertDatabaseCount('pre_evaluations', 1);

        // Opening the form again goes to the saved result.
        $this->actingAs($this->evaluator)->get(route('evaluations.pre.create', $this->activity))
            ->assertRedirect(route('evaluations.pre.show', PreEvaluation::query()->sole()));
    }

    public function test_other_roles_cannot_submit(): void
    {
        $followup = User::factory()->create();
        $followup->syncRoles(['followup_officer']);

        $this->actingAs($followup)->post(route('evaluations.pre.store', $this->activity), $this->payload())->assertForbidden();
        $this->actingAs($followup)->get(route('evaluations.pre.index'))->assertForbidden();
    }

    public function test_inactive_questions_are_not_asked(): void
    {
        PreEvaluationQuestion::query()->where('code', 'volunteers_count')->update(['is_active' => false]);

        $this->assertSame([], $this->needs()['volunteers']['questions']);
    }

    public function test_evaluation_officers_are_notified(): void
    {
        app(PreEvaluationService::class)->notifyEvaluationOfficers($this->activity);

        $this->assertDatabaseHas((new \App\Models\InAppNotification)->getTable(), [
            'user_id' => $this->evaluator->id, 'type' => 'activity_pre_evaluation_required',
        ]);
    }

    public function test_admin_can_manage_questions_and_used_questions_are_protected(): void
    {
        $admin = User::factory()->create();
        $admin->syncRoles(['super_admin']);
        ExecutionNeedType::query()->updateOrCreate(['code' => 'volunteers'], ['name' => 'الفرق التطوعية', 'is_active' => true, 'is_monthly_activity' => true, 'is_canonical' => true]);

        $this->actingAs($admin)->post(route('role.super_admin.relations_reference_data.store', 'pre_evaluation_questions'), [
            'code' => 'volunteers_age', 'name' => 'هل الفئة العمرية للمتطوعين مناسبة؟', 'execution_need_code' => 'volunteers',
            'is_active' => '1', 'sort_order' => 15,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pre_evaluation_questions', ['code' => 'volunteers_age', 'execution_need_code' => 'volunteers']);

        $this->actingAs($this->evaluator)->post(route('evaluations.pre.store', $this->activity), $this->payload())->assertSessionHasNoErrors();
        $used = PreEvaluationQuestion::query()->where('code', 'volunteers_age')->sole();
        $this->actingAs($admin)->delete(route('role.super_admin.relations_reference_data.destroy', ['pre_evaluation_questions', $used->id]))
            ->assertSessionHasErrors('delete');
    }
}
