<?php

namespace Tests\Feature;

use App\Models\ActivityEvaluation;
use App\Models\Branch;
use App\Models\EvaluationForm;
use App\Models\User;
use App\Modules\Evaluation\Models\PreEvaluation;
use App\Modules\Evaluation\Services\BranchScorecardService;
use App\Modules\Events\Models\AgendaEvent;
use App\Modules\Events\Models\MonthlyActivity;
use App\Modules\Events\Models\TargetGroup;
use App\Support\HijriDateFormatter;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BranchScorecardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;
    private Branch $beta;
    private EvaluationForm $form;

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

        $this->alpha = Branch::factory()->create(['name' => 'Alpha']);
        $this->beta = Branch::factory()->create(['name' => 'Beta']);
        $this->form = EvaluationForm::create(['name_ar' => 'نموذج', 'name_en' => 'Form', 'is_active' => true]);
    }

    private function activity(Branch $branch, array $attributes = []): MonthlyActivity
    {
        return MonthlyActivity::factory()->create(array_merge([
            'branch_id' => $branch->id,
            'status' => 'evaluated',
            'proposed_date' => '2026-11-10',
            'actual_date' => '2026-11-10',
            'location_type' => 'inside_center',
        ], $attributes));
    }

    private function evaluate(MonthlyActivity $activity, array $attributes = []): ActivityEvaluation
    {
        return ActivityEvaluation::create(array_merge([
            'monthly_activity_id' => $activity->id, 'evaluation_form_id' => $this->form->id, 'branch_id' => $activity->branch_id,
            'weighted_points' => 9, 'weight_total' => 1, 'normalized_score' => 9, 'visibility' => 'branch_only', 'submitted_at' => now(),
        ], $attributes));
    }

    private function compute(): array
    {
        $result = app(BranchScorecardService::class)->compute(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay());

        return collect($result['branches'])->keyBy('branch')->all();
    }

    public function test_period_resolution(): void
    {
        $service = app(BranchScorecardService::class);

        $q = $service->resolvePeriod(['period' => 'quarterly', 'year' => 2026, 'quarter' => 2]);
        $this->assertSame(['2026-04-01', '2026-06-30'], [$q['from']->toDateString(), $q['to']->toDateString()]);
        $h = $service->resolvePeriod(['period' => 'semiannual', 'year' => 2026, 'half' => 2]);
        $this->assertSame(['2026-07-01', '2026-12-31'], [$h['from']->toDateString(), $h['to']->toDateString()]);
        $y = $service->resolvePeriod(['period' => 'annual', 'year' => 2025]);
        $this->assertSame(['2025-01-01', '2025-12-31'], [$y['from']->toDateString(), $y['to']->toDateString()]);
        $m = $service->resolvePeriod(['period' => 'monthly', 'year' => 2026, 'month' => 2]);
        $this->assertSame('2026-02-28', $m['to']->toDateString());
        $c = $service->resolvePeriod(['period' => 'custom', 'from' => '2026-03-05', 'to' => '2026-03-20']);
        $this->assertSame(['2026-03-05', '2026-03-20'], [$c['from']->toDateString(), $c['to']->toDateString()]);
    }

    public function test_agenda_sync_and_occupancy_tiers(): void
    {
        $service = app(BranchScorecardService::class);

        $this->assertSame([100.0, 100.0, 75.0, 75.0, 50.0, 0.0], array_map([$service, 'agendaSyncScore'], [0, 3, 4, 5, 7, 8]));
        $this->assertSame([100.0, 100.0, 75.0, 50.0], array_map([$service, 'occupancyTier'], [100.0, 90.0, 85.0, 79.99]));
    }

    public function test_events_count_is_relative_to_the_busiest_branch_and_only_executed_activities_count(): void
    {
        $this->activity($this->alpha);
        $this->activity($this->alpha);
        $this->activity($this->beta);
        $this->activity($this->beta, ['status' => 'approved', 'execution_status' => 'planned']); // not executed
        $this->activity($this->beta, ['proposed_date' => '2026-10-01', 'actual_date' => '2026-10-01']); // other period

        $rows = $this->compute();

        $this->assertSame(2, $rows['Alpha']['activities_count']);
        $this->assertEquals(100.0, $rows['Alpha']['indicators']['events_count']['score']);
        $this->assertEquals(50.0, $rows['Beta']['indicators']['events_count']['score']);
    }

    public function test_indicators_and_weighted_ranking(): void
    {
        $agenda = AgendaEvent::query()->create(['event_name' => 'Agenda', 'event_date' => '2026-11-06', 'month' => 11, 'day' => 6, 'status' => 'published', 'created_by' => User::factory()->create()->id]);
        $groups = collect(['a', 'b', 'c', 'd'])->map(fn ($code) => TargetGroup::query()->create(['code' => "g_$code", 'name' => "Group $code", 'type' => 'community', 'is_active' => true, 'is_monthly_activity' => true, 'sort_order' => 1]));

        // Alpha: in agenda (4 days late → 75), inside, perfect attendance, satisfied.
        $a = $this->activity($this->alpha, [
            'agenda_event_id' => $agenda->id, 'is_in_agenda' => true, 'expected_attendance_from' => 50, 'actual_attendance' => 50,
            'post_execution_payload' => ['teams' => [['planned_members_count' => 4, 'actual_attendance_count' => 4]]],
        ]);
        $a->targetGroups()->attach([$groups[0]->id, $groups[1]->id]);
        $this->evaluate($a, ['satisfaction_percent' => 90, 'suitable_attendance_percent' => 80, 'departments_percent' => 100, 'impact_percent' => 70]);
        PreEvaluation::create(['subject_type' => 'monthly_activity', 'subject_id' => $a->id, 'branch_id' => $this->alpha->id, 'match_percent' => 80, 'target_group_fit' => 100, 'goals_fit' => 75, 'submitted_at' => now()]);

        // Beta: outside the agenda and the center, half attendance, rated 7/10.
        $b = $this->activity($this->beta, [
            'location_type' => 'outside_center', 'expected_attendance_from' => 40, 'actual_attendance' => 20, 'actual_date' => '2026-11-12',
        ]);
        $b->targetGroups()->attach([$groups[0]->id]);
        $this->evaluate($b, ['normalized_score' => 7, 'satisfaction_percent' => 60, 'location_conformity' => 'as_planned', 'location_conformity_score' => 100, 'target_group_conformity' => 'different', 'target_group_conformity_score' => 0]);

        $rows = $this->compute();
        $alpha = $rows['Alpha']['indicators'];
        $beta = $rows['Beta']['indicators'];

        $this->assertEquals(75.0, $alpha['plan_efficiency']['parts']['agenda_sync']['score']);
        $this->assertEquals(90.0, $alpha['plan_efficiency']['parts']['target_group_fit']['score']); // (100 + 80) / 2
        $this->assertEquals(75.0, $alpha['plan_efficiency']['parts']['goals_fit']['score']);
        $this->assertEquals(100.0, $alpha['plan_efficiency']['parts']['occupancy']['score']);
        $this->assertEquals(80.0, $alpha['plan_efficiency']['parts']['pre_evaluation']['score']);
        $this->assertEquals(84.0, $alpha['plan_efficiency']['score']); // (75 + 90 + 75 + 100 + 80) / 5
        $this->assertEquals(50.0, $beta['plan_efficiency']['parts']['occupancy']['score']); // 50% average < 80
        $this->assertEquals(50.0, $beta['plan_efficiency']['score']); // occupancy is the only part with data

        // time 10, attendance 10, needs 40, team 20 — all 100 for Alpha.
        $this->assertEquals(100.0, $alpha['plan_conformity']['score']);
        // Beta: time 0 (2 days late), location 100, target group 0, attendance 50 → (0 + 1000 + 0 + 500) / 40.
        $this->assertEquals(37.5, $beta['plan_conformity']['score']);
        $this->assertEquals(100.0, $beta['plan_conformity']['parts']['location']['score']);
        $this->assertEquals(0.0, $beta['plan_conformity']['parts']['target_group']['score']);
        $this->assertNull($alpha['plan_conformity']['parts']['location']['score']);

        $this->assertEquals(50.0, $alpha['community_inclusion']['score']);
        $this->assertEquals(25.0, $beta['community_inclusion']['score']);
        $this->assertEquals(100.0, $alpha['beneficiaries']['score']);
        $this->assertEquals(50.0, $beta['beneficiaries']['score']);
        $this->assertEquals(90.0, $alpha['satisfaction']['score']);
        $this->assertEquals(70.0, $alpha['impact']['score']);
        $this->assertNull($beta['impact']['score']);
        $this->assertNull($alpha['high_rated_outside_agenda']['score']);
        $this->assertEquals(0.0, $beta['high_rated_outside_agenda']['score']); // 7/10 = 70% < 80%

        $this->assertSame(1, $rows['Alpha']['rank']);
        $this->assertSame(2, $rows['Beta']['rank']);
        $this->assertNotNull($rows['Alpha']['score']);
        $this->assertGreaterThan($rows['Beta']['score'], $rows['Alpha']['score']);
    }

    public function test_branch_without_activities_is_not_ranked(): void
    {
        $this->activity($this->alpha);

        $rows = $this->compute();

        $this->assertNull($rows['Beta']['score']);
        $this->assertNull($rows['Beta']['rank']);
        $this->assertSame(1, $rows['Alpha']['rank']);
    }

    public function test_access_and_pages(): void
    {
        $this->activity($this->alpha);
        foreach (['evaluation_officer', 'evaluation_followup_viewer', 'relations_manager'] as $role) {
            $user = User::factory()->create();
            $user->syncRoles([$role]);
            $this->actingAs($user)->get(route('evaluations.scorecard.index', ['period' => 'monthly', 'year' => 2026, 'month' => 11]))
                ->assertOk()->assertSee('التقييم العام للفروع')->assertSee('Alpha');
        }

        $this->actingAs($user)->get(route('evaluations.scorecard.show', ['branch' => $this->alpha->id, 'period' => 'monthly', 'year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('كفاءة الخطط')->assertSee('الفعاليات المحتسبة');

        $followup = User::factory()->create();
        $followup->syncRoles(['followup_officer']);
        $this->actingAs($followup)->get(route('evaluations.scorecard.index'))->assertForbidden();
    }

    public function test_custom_period_requires_both_dates(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['evaluation_officer']);

        $this->actingAs($user)->get(route('evaluations.scorecard.index', ['period' => 'custom', 'from' => '2026-01-01']))
            ->assertSessionHasErrors('to');
    }
}
