<?php

namespace Tests\Feature;

use App\Models\ActivityEvaluation;
use App\Models\Branch;
use App\Models\EvaluationForm;
use App\Models\User;
use App\Modules\Evaluation\Models\EventReview;
use App\Modules\Evaluation\Models\ImpactMeasure;
use App\Modules\Evaluation\Models\MonthlySheet;
use App\Modules\Evaluation\Services\EvaluationSheetService;
use App\Modules\Events\Models\AgendaEvent;
use App\Modules\Events\Models\MonthlyActivity;
use Carbon\Carbon;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Monthly branch evaluation sheet (config evaluation.sheet). The expected numbers are the
 * worked example of the specification screen (شاشة تقييم الفعاليات).
 */
class EvaluationSheetTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;
    private EvaluationSheetService $service;

    /** The specification's example event. */
    private const NEEDS = [
        'agenda' => ['req' => '1', 'plan' => '100', 'exec' => '100'],
        'supplies' => ['req' => '1', 'plan' => '100', 'exec' => '50'],
        'letters' => ['req' => '1', 'plan' => '50', 'exec' => '100'],
        'invites' => ['req' => '1', 'plan' => '100', 'exec' => '100'],
        'vol' => ['req' => '1', 'plan' => '100', 'src' => '100', 'need' => '12', 'given' => '9', 'fit' => '50'],
        'certs' => ['req' => '1', 'plan' => '100', 'exec' => '100'],
        'gifts' => ['req' => '1', 'plan' => '50', 'exec' => '50'],
        'programs' => ['req' => '1', 'plan' => '100', 'exec' => '100'],
        'media' => ['req' => '1', 'plan' => '80', 'exec' => '100', 'chan' => 'soc_main'],
        'transport' => ['req' => '1', 'plan' => '0', 'exec' => '0'],
        'patron' => ['req' => '0', 'plan' => '100'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolesSeeder::class);
        $this->seed(EvaluationWorkflowPermissionSeeder::class);
        $this->alpha = Branch::factory()->create(['name' => 'Alpha']);
        $this->service = app(EvaluationSheetService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function activity(array $attributes = []): MonthlyActivity
    {
        return MonthlyActivity::factory()->create(array_merge([
            'branch_id' => $this->alpha->id, 'status' => 'evaluated', 'title' => 'Summer closing',
            'proposed_date' => '2026-11-10', 'actual_date' => '2026-11-10', 'location_type' => 'inside_center',
        ], $attributes));
    }

    private function sheetUrl(string $tab = 'events'): string
    {
        return route('evaluations.sheet.show', ['branch' => $this->alpha->id, 'year' => 2026, 'month' => 11, 'tab' => $tab]);
    }

    public function test_scores_reproduce_the_specification_example(): void
    {
        $review = new EventReview(['needs' => self::NEEDS, 'place' => 100, 'satisfaction' => ['ben' => '100', 'spon' => '75', 'staff' => '75']]);
        $event = $this->service->eventScores($review);
        $this->assertSame(81.25, $event['rows']['vol']);
        $this->assertNull($event['rows']['patron'], 'an unrequested need is left out');
        $this->assertEqualsWithDelta(77.1, $event['needs'], 0.05);
        $this->assertEqualsWithDelta(83.3, $event['sat'], 0.05);
        $this->assertEqualsWithDelta(82.7, $event['event'], 0.05);
        $this->assertSame(10, $event['requested']);

        $plan = $this->service->planScores(
            ['outcount' => '2', 'outtop' => '88', 'taken' => '4', 'required' => '4', 'covered' => '3', 'target' => '4'],
            [['score' => 100.0], ['score' => 50.0], ['score' => 100.0]]
        );
        $this->assertSame([88.0, 100.0, 75.0], [$plan['inno'], $plan['match'], $plan['scope']]);
        $this->assertEqualsWithDelta(87.8, $plan['plan'], 0.05);
        $this->assertSame(0.0, $this->service->planScores(['outcount' => '0'], [])['inno'], 'no activity outside the agenda scores zero');

        $departments = $this->service->departmentScores([
            'd1' => ['75', '100', '75'], 'd2' => ['100', '100', '100'], 'd3' => ['100', '75', '100'], 'd4' => ['50', '75', '50'],
            'd5' => ['75'], 'd6' => ['50', '50', '75'], 'd7' => ['100', '75', '100'], 'd8' => ['75', '50'],
        ]);
        $this->assertEqualsWithDelta(77.6, $departments['dept'], 0.05);

        $accounts = $this->service->accountScores([
            'rel' => ['tasks' => ['t1' => ['dur' => '100', 'late' => '75'], 't2' => ['dur' => '100', 'late' => '100']]],
            'head' => ['tasks' => ['t1' => ['dur' => '75', 'late' => '50'], 't2' => ['dur' => '100', 'late' => '100']]],
            'coord' => ['tasks' => ['t1' => ['dur' => '100', 'late' => '75'], 't2' => ['dur' => '100', 'late' => '100']]],
            'mgr' => ['tasks' => ['t1' => ['dur' => '75', 'late' => '50'], 't2' => ['dur' => '100', 'late' => '100'], 't3' => ['dur' => '100', 'late' => '100']]],
        ]);
        $this->assertSame(93.75, $accounts['roles']['rel']);
        $this->assertEqualsWithDelta(89.06, $accounts['users'], 0.01);

        $axes = ['event' => $event['event'], 'plan' => $plan['plan'], 'dept' => $departments['dept'], 'impact' => 80.92, 'users' => $accounts['users']];
        $this->assertEqualsWithDelta(83.7, $this->service->overall($axes), 0.05);
        $this->assertEqualsWithDelta(
            ($event['event'] * 35 + $plan['plan'] * 20 + $departments['dept'] * 15 + $accounts['users'] * 15) / 85,
            $this->service->overall(['impact' => null] + $axes), 0.01, 'an axis without data drops out instead of counting zero'
        );
        $this->assertNull($this->service->overall(['event' => null, 'plan' => null, 'dept' => null, 'impact' => null, 'users' => null]));
    }

    public function test_agenda_sync_counts_working_days_without_friday_and_saturday(): void
    {
        $this->assertSame(3, $this->service->workingDays(Carbon::parse('2026-11-06'), Carbon::parse('2026-11-10')));
        $this->assertSame(3, $this->service->workingDays(Carbon::parse('2026-11-10'), Carbon::parse('2026-11-06')));
        $this->assertSame(0, $this->service->workingDays(Carbon::parse('2026-11-10'), Carbon::parse('2026-11-10')));
        $this->assertSame([100.0, 75.0, 50.0, 0.0], array_map([$this->service, 'syncBand'], [3, 5, 7, 8]));

        $agenda = AgendaEvent::query()->create(['event_name' => 'Agenda', 'event_date' => '2026-11-06', 'month' => 11, 'day' => 6, 'status' => 'published', 'created_by' => User::factory()->create()->id]);
        $this->activity(['agenda_event_id' => $agenda->id, 'is_in_agenda' => true]);
        $this->activity(['title' => 'Branch idea', 'actual_date' => '2026-11-20']);

        $data = $this->service->branchSheet($this->alpha, $this->service->resolvePeriod(['year' => 2026, 'month' => 11]));
        $this->assertCount(1, $data['sync_rows']);
        $this->assertSame(3, $data['sync_rows'][0]['days']);
        $this->assertSame(100.0, $data['plan_scores']['sync']);
        $this->assertSame(['outcount' => 1, 'outtop' => null, 'taken' => 1], $data['hints']);
    }

    public function test_evaluation_officer_reviews_an_event_and_the_sheet_shows_its_score(): void
    {
        $officer = $this->user('evaluation_officer');
        $activity = $this->activity();

        $this->actingAs($officer)->get(route('evaluations.sheet.events.edit', $activity))->assertOk()->assertSee('احتياجات التنفيذ');
        ActivityEvaluation::create([
            'monthly_activity_id' => $activity->id, 'evaluation_form_id' => EvaluationForm::create(['name_ar' => 'نموذج', 'name_en' => 'Form', 'is_active' => true])->id,
            'branch_id' => $activity->branch_id, 'weighted_points' => 9, 'weight_total' => 1, 'normalized_score' => 9, 'visibility' => 'branch_only',
            'submitted_at' => now(), 'satisfaction_percent' => 86.5,
        ]);
        $this->actingAs($officer)->get(route('evaluations.sheet.events.edit', $activity))->assertOk()->assertSee('تقييم ما بعد التنفيذ لهذه الفعالية')->assertSee('86.5%');

        $this->actingAs($officer)->put(route('evaluations.sheet.events.update', $activity), [
            'needs' => self::NEEDS, 'place' => '100', 'place_reason' => '', 'satisfaction' => ['ben' => '100', 'spon' => '75', 'staff' => '75'],
        ])->assertRedirect($this->sheetUrl())->assertSessionHasNoErrors();

        $review = EventReview::query()->sole();
        $this->assertSame($officer->id, $review->entered_by);
        $this->assertTrue($review->needs['agenda']['req']);
        $this->assertFalse($review->needs['patron']['req']);
        $this->assertSame('soc_main', $review->needs['media']['chan']);

        $this->actingAs($officer)->get($this->sheetUrl())->assertOk()->assertSee('82.7%')->assertSee('Summer closing');
        $this->actingAs($officer)->get(route('evaluations.sheet.index', ['year' => 2026, 'month' => 11]))->assertOk()->assertSee('Alpha');
    }

    public function test_sheet_sections_save_and_reject_invalid_values_in_arabic(): void
    {
        $manager = $this->user('relations_manager');
        $update = fn (string $section, array $data) => $this->actingAs($manager)->from($this->sheetUrl($section))
            ->put(route('evaluations.sheet.update', ['branch' => $this->alpha->id, 'section' => $section]), ['year' => 2026, 'month' => 11] + $data);

        $update('plan', ['plan' => ['outcount' => '2', 'outtop' => '88', 'taken' => '4', 'required' => '4', 'covered' => '3', 'target' => '4']])
            ->assertRedirect($this->sheetUrl('plan'))->assertSessionHasNoErrors();
        $update('departments', ['departments' => ['d1' => ['75', '100', '75'], 'd5' => ['75']]])->assertSessionHasNoErrors();
        $update('accounts', ['accounts' => ['rel' => ['name' => 'Rana', 'tasks' => ['t1' => ['dur' => '100', 'late' => '75']]]]])->assertSessionHasNoErrors();

        $sheet = MonthlySheet::query()->sole();
        $this->assertSame('88', $sheet->plan['outtop']);
        $this->assertSame(['75', '100', '75'], $sheet->departments['d1']);
        $this->assertSame([null, null, null], $sheet->departments['d2']);
        $this->assertSame('Rana', $sheet->accounts['rel']['name']);
        $this->assertSame($manager->id, $sheet->updated_by);
        foreach (['plan', 'departments', 'accounts', 'impact', 'summary'] as $tab) {
            $this->actingAs($manager)->get($this->sheetUrl($tab))->assertOk(); // every tab renders with saved data
        }
        $this->actingAs($manager)->get($this->sheetUrl('departments'))->assertSee('<option value="75" selected>', false)->assertSee('class="btn btn-primary px-4" data-sheet-submit', false);
        $this->actingAs($manager)->get($this->sheetUrl('accounts'))->assertSee('value="Rana"', false);

        $update('plan', ['plan' => ['outtop' => '150', 'taken' => '2.5']])
            ->assertSessionHasErrors(['plan.outtop' => 'لا يمكن أن يتجاوز أعلى تقييم نالته إحداها 100.', 'plan.taken']);
        $update('departments', ['departments' => ['d1' => ['60']]])
            ->assertSessionHasErrors(['departments.d1.0' => 'القيمة المختارة في التغطية الإعلامية (مرئي ومسموع، صحافة) — الوقت غير صحيحة.']);
        $this->assertSame('88', $sheet->fresh()->plan['outtop'], 'a rejected save changes nothing');

        $this->actingAs($manager)->put(route('evaluations.sheet.update', ['branch' => $this->alpha->id, 'section' => 'plan']), ['plan' => []])
            ->assertSessionHasErrors(['year', 'month']);
    }

    public function test_impact_counts_in_the_overall_score_only_once_its_quarter_is_complete(): void
    {
        ImpactMeasure::query()->create(['branch_id' => $this->alpha->id, 'year' => 2026, 'quarter' => 4, 'indicator_code' => 'I-01', 'achieved_value' => 2, 'target_value' => 4]);
        $period = $this->service->resolvePeriod(['year' => 2026, 'month' => 11]);

        $current = $this->service->branchSheet($this->alpha, $period);
        $this->assertSame(50.0, $current['impact']['score']);
        $this->assertFalse($current['impact']['counted']);
        $this->assertNull($current['axes']['impact']);
        $this->assertNull($current['overall']);
        $this->assertContains('درجة الأثر لم تدخل الدرجة الكلية لهذا الشهر.', array_column($this->service->flags($current), 0));

        Carbon::setTestNow('2027-01-05 10:00:00');
        $complete = $this->service->branchSheet($this->alpha, $period);
        $this->assertTrue($complete['impact']['counted']);
        $this->assertSame(50.0, $complete['overall']);
    }

    public function test_viewer_reads_without_entry_and_other_roles_are_refused(): void
    {
        $viewer = $this->user('evaluation_followup_viewer');
        $activity = $this->activity();

        $this->actingAs($viewer)->get(route('evaluations.sheet.index'))->assertOk();
        $this->actingAs($viewer)->get($this->sheetUrl('plan'))->assertOk()->assertSee('عرض فقط')->assertDontSee('class="btn btn-primary px-4" data-sheet-submit', false);
        $this->actingAs($viewer)->get(route('evaluations.sheet.events.edit', $activity))->assertOk()->assertDontSee('class="btn btn-primary px-4" data-sheet-submit', false);
        $this->actingAs($viewer)->put(route('evaluations.sheet.events.update', $activity), ['needs' => []])->assertForbidden();
        $this->actingAs($viewer)->put(route('evaluations.sheet.update', ['branch' => $this->alpha->id, 'section' => 'plan']), ['year' => 2026, 'month' => 11])->assertForbidden();

        $officer = $this->user('relations_officer');
        $this->actingAs($officer)->get(route('evaluations.sheet.index'))->assertForbidden();
        $this->actingAs($officer)->get($this->sheetUrl())->assertForbidden();
        $this->assertSame(0, EventReview::query()->count() + MonthlySheet::query()->count());
    }

    public function test_sidebar_shows_the_link_only_to_permitted_users(): void
    {
        $this->actingAs($this->user('evaluation_officer'))->get(route('evaluations.sheet.index'))->assertOk()->assertSee('صحيفة تقييم الفروع');
        $this->actingAs($this->user('relations_officer'))->get('/dashboard')->assertDontSee(route('evaluations.sheet.index'));
    }
}
