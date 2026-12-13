<?php

namespace Tests\Feature;

use App\Models\ActivityEvaluation;
use App\Models\Branch;
use App\Models\EvaluationForm;
use App\Models\EvaluationQuestion;
use App\Models\User;
use App\Models\WorkflowActionLog;
use App\Modules\Evaluation\Services\SubjectEvaluationService;
use App\Modules\Evaluation\Support\EventMetrics;
use App\Modules\Events\Models\Bazaar;
use App\Modules\Events\Models\BazaarTable;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\MonitoringMethod;
use App\Modules\Events\Models\MonitoringReport;
use App\Modules\Events\Models\PostExecutionVerification;
use App\Modules\Events\Models\RamadanIftar;
use App\Modules\Events\Services\RamadanIftarClosureService;
use Database\Seeders\ActivityEvaluationFormSeeder;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Release v5 (plan §3.0–3.3): followup verification table by table, post-execution
 * evaluation of bazaars and Ramadan iftars, closure after evaluation.
 */
class EventSubjectEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolesSeeder::class);
        $this->seed(EvaluationWorkflowPermissionSeeder::class);
        $this->seed(ActivityEvaluationFormSeeder::class);
        $this->branch = Branch::factory()->create();
    }

    public function test_seeder_creates_one_active_form_per_subject_and_is_rerunnable(): void
    {
        $this->seed(ActivityEvaluationFormSeeder::class);

        foreach (EventSubjectTypes::reserved() as $type) {
            $this->assertSame(1, EvaluationForm::query()->forSubjectType($type)->count(), $type);
            $this->assertNotNull(EvaluationForm::activeFor($type));
            $this->assertGreaterThan(0, EvaluationForm::activeFor($type)->questions->count());
        }
    }

    public function test_branch_head_note_and_followup_note_are_kept_apart(): void
    {
        [$bazaar] = $this->bazaar(Bazaar::STATUS_SUBMITTED);
        $head = $this->user('supervisor');

        $this->actingAs($head)->post(route('events.bazaars.decision', $bazaar), ['decision' => 'return'])
            ->assertSessionHasErrors('note');
        $this->actingAs($head)->post(route('events.bazaars.decision', $bazaar), ['decision' => 'approve', 'note' => 'موافق مع مراعاة التوقيت'])
            ->assertRedirect(route('events.bazaars.show', $bazaar));

        $bazaar->refresh();
        $this->assertSame(Bazaar::STATUS_APPROVED, $bazaar->status);
        $this->assertSame('موافق مع مراعاة التوقيت', $bazaar->approval_note);
        $this->assertNull($bazaar->verification_note);
        $this->assertTrue(WorkflowActionLog::query()->where('module', 'bazaars')->where('entity_id', $bazaar->id)->where('action_type', 'bazaar_approved')->exists());
        $this->assertDatabaseHas('in_app_notifications', ['user_id' => $bazaar->relations_officer_id, 'type' => 'bazaar_approved']);
    }

    public function test_followup_verifies_each_table_and_a_mismatch_needs_a_note(): void
    {
        [$bazaar, $tables] = $this->bazaar(Bazaar::STATUS_POST_EXECUTION);
        $followup = $this->user('followup_officer');
        $method = $this->method();

        $payload = ['decision' => 'verify', 'monitoring_method_id' => $method->id, 'tables' => [
            $tables[0]->id => ['match_status' => 'matched'],
            $tables[1]->id => ['match_status' => 'mismatched'],
        ]];
        $this->actingAs($followup)->post(route('events.bazaars.verify', $bazaar), $payload)
            ->assertSessionHasErrors("tables.{$tables[1]->id}.note");
        $this->assertSame(Bazaar::STATUS_POST_EXECUTION, $bazaar->fresh()->status);

        $payload['tables'][$tables[1]->id]['note'] = 'المادة المعروضة مختلفة عن الخطة';
        $this->actingAs($followup)->post(route('events.bazaars.verify', $bazaar), $payload)
            ->assertRedirect(route('events.bazaars.show', $bazaar));

        $bazaar->refresh();
        $this->assertSame(Bazaar::STATUS_VERIFIED, $bazaar->status);
        $report = MonitoringReport::query()->forSubject(EventSubjectTypes::BAZAAR, $bazaar->id)->sole();
        $this->assertSame(MonitoringReport::STATUS_APPROVED, $report->status);
        $this->assertSame(2, $report->verifications()->count());
        $row = $report->verifications()->where('detail_id', $tables[1]->id)->sole();
        $this->assertSame(PostExecutionVerification::MISMATCHED, $row->match_status);
        $this->assertSame('bazaar_table', $row->detail_type);
        $this->assertSame('عسل', $row->planned_value['material']);
    }

    public function test_return_from_followup_needs_a_note_and_reuses_the_report(): void
    {
        [$bazaar, $tables] = $this->bazaar(Bazaar::STATUS_POST_EXECUTION);
        $followup = $this->user('followup_officer');
        $rows = collect($tables)->mapWithKeys(fn ($t) => [$t->id => ['match_status' => 'matched']])->all();
        $base = ['decision' => 'return', 'monitoring_method_id' => $this->method()->id, 'tables' => $rows];

        $this->actingAs($followup)->post(route('events.bazaars.verify', $bazaar), $base)->assertSessionHasErrors('verification_note');
        $this->actingAs($followup)->post(route('events.bazaars.verify', $bazaar), $base + ['verification_note' => 'المبالغ المحصلة ناقصة']);
        $this->assertSame(Bazaar::STATUS_EXECUTING, $bazaar->fresh()->status);
        $this->assertDatabaseHas('in_app_notifications', ['user_id' => $bazaar->relations_officer_id, 'type' => 'bazaar_verification_returned']);

        $bazaar->refresh()->update(['status' => Bazaar::STATUS_POST_EXECUTION]); // the relations officer resubmits
        $this->actingAs($followup)->post(route('events.bazaars.verify', $bazaar), ['decision' => 'verify'] + $base)->assertSessionHasNoErrors();
        $this->assertSame(Bazaar::STATUS_VERIFIED, $bazaar->fresh()->status);
        $this->assertSame(1, MonitoringReport::query()->forSubject(EventSubjectTypes::BAZAAR, $bazaar->id)->count());
    }

    public function test_bazaar_is_evaluated_with_computed_indicators_before_closure(): void
    {
        [$bazaar] = $this->bazaar(Bazaar::STATUS_VERIFIED);
        $head = $this->user('supervisor');
        $followup = $this->user('followup_officer');

        $this->actingAs($head)->post(route('events.bazaars.close', $bazaar))->assertSessionHasErrors('closure');
        $this->assertSame(Bazaar::STATUS_VERIFIED, $bazaar->fresh()->status);

        $this->actingAs($followup)->get(route('evaluations.subjects.create', ['bazaar', $bazaar->id]))
            ->assertOk()->assertSee('رضا المستأجرين')->assertSee('1 / 2')->assertDontSee('نسبة الأثر');
        $this->actingAs($followup)->post(route('evaluations.subjects.store', ['bazaar', $bazaar->id]), $this->evaluationPayload(EventSubjectTypes::BAZAAR))
            ->assertRedirect();

        $evaluation = ActivityEvaluation::query()->forSubjectType(EventSubjectTypes::BAZAAR)->where('subject_id', $bazaar->id)->sole();
        $this->assertNull($evaluation->monthly_activity_id);
        $this->assertSame((int) $bazaar->branch_id, (int) $evaluation->branch_id);
        $this->assertEquals(50.0, (float) $evaluation->occupancy_percent);   // 1 of 2 tables booked
        $this->assertEquals(80.0, (float) $evaluation->collection_percent);  // 80 paid of 100 due
        $this->assertEquals(10.0, (float) $evaluation->normalized_score);
        $this->assertNull($evaluation->total_attendance_count);
        $this->assertDatabaseHas('evaluation_satisfaction_scores', ['subject_type' => 'bazaar', 'subject_id' => $bazaar->id, 'stakeholder_type' => 'tenants']);
        $this->assertDatabaseHas('in_app_notifications', ['user_id' => $head->id, 'type' => 'bazaar_evaluated']);

        $this->actingAs($followup)->get(route('evaluations.show', $evaluation))->assertOk()->assertSee('نسبة إشغال الطاولات');
        $this->actingAs($followup)->post(route('evaluations.subjects.store', ['bazaar', $bazaar->id]), $this->evaluationPayload(EventSubjectTypes::BAZAAR))
            ->assertSessionHasErrors('subject');

        $this->actingAs($head)->post(route('events.bazaars.close', $bazaar))->assertRedirect();
        $this->assertSame(Bazaar::STATUS_COMPLETED, $bazaar->fresh()->status);
    }

    public function test_closure_without_evaluation_when_disabled_in_config(): void
    {
        config(['evaluation.subjects.bazaar.required_for_closure' => false]);
        [$bazaar] = $this->bazaar(Bazaar::STATUS_VERIFIED);

        $this->actingAs($this->user('supervisor'))->post(route('events.bazaars.close', $bazaar))->assertRedirect();
        $this->assertSame(Bazaar::STATUS_COMPLETED, $bazaar->fresh()->status);
    }

    public function test_execution_screen_and_save_need_the_same_permission(): void
    {
        [$bazaar] = $this->bazaar(Bazaar::STATUS_APPROVED);
        $user = User::factory()->create(['branch_id' => $this->branch->id, 'status' => 'active']);
        $user->givePermissionTo(['bazaars.view', 'bazaars.post_execution']);

        $this->actingAs($user)->get(route('events.bazaars.execution', $bazaar))->assertOk()->assertSee('organization-picker', false);
    }

    public function test_iftar_closure_waits_for_the_evaluation_after_approved_monitoring(): void
    {
        $iftar = $this->monitoredIftar();
        $supervisor = $this->user('supervisor');
        $this->assertFalse($iftar->closureReadiness()['evaluated']);
        try {
            app(RamadanIftarClosureService::class)->close($iftar, $supervisor);
            $this->fail('Closure must wait for the evaluation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('closure', $exception->errors());
        }

        $followup = $this->user('followup_officer');
        $this->actingAs($followup)->get(route('events.ramadan.iftars.show', $iftar))->assertOk()->assertSee(route('evaluations.subjects.create', ['ramadan_iftar', $iftar->id]), false);
        $this->actingAs($followup)->post(route('evaluations.subjects.store', ['ramadan_iftar', $iftar->id]), $this->evaluationPayload(EventSubjectTypes::RAMADAN_IFTAR, ['attendance' => ['total' => 40, 'suitable' => 30]]))
            ->assertRedirect();

        $evaluation = $iftar->fresh()->evaluation;
        $this->assertEquals(75.0, (float) $evaluation->suitable_attendance_percent);
        $this->assertEquals(80.0, (float) $evaluation->meals_fulfilment_percent); // 40 of 50 meals
        app(RamadanIftarClosureService::class)->close($iftar->fresh(), $supervisor);
        $this->assertNotNull($iftar->fresh()->closed_at);
    }

    public function test_iftar_cannot_be_evaluated_before_monitoring_is_approved(): void
    {
        $iftar = $this->monitoredIftar(MonitoringReport::STATUS_SUBMITTED);
        $this->assertFalse($iftar->isReadyForEvaluation());
        $this->actingAs($this->user('followup_officer'))->get(route('evaluations.subjects.create', ['ramadan_iftar', $iftar->id]))
            ->assertRedirect(route('events.ramadan.iftars.show', $iftar));
    }

    public function test_monthly_screens_and_metrics_keep_their_subjects_apart(): void
    {
        [$bazaar] = $this->bazaar(Bazaar::STATUS_VERIFIED);
        $followup = $this->user('followup_officer');
        $this->actingAs($followup)->post(route('evaluations.subjects.store', ['bazaar', $bazaar->id]), $this->evaluationPayload(EventSubjectTypes::BAZAAR));

        $metrics = app(EventMetrics::class);
        $this->assertSame(1, $metrics->evaluations(EventSubjectTypes::BAZAAR)->count());
        $this->assertSame(0, $metrics->evaluations(EventSubjectTypes::MONTHLY_ACTIVITY)->count());
        $this->assertSame(1, $metrics->executed(EventSubjectTypes::BAZAAR)->count());
        $this->assertSame(0, $metrics->awaitingEvaluation(EventSubjectTypes::BAZAAR)->count());
        $this->assertSame(0, $metrics->closed(EventSubjectTypes::BAZAAR)->count());

        // The monthly evaluation form stays the one used for monthly activities.
        $this->assertSame(EventSubjectTypes::MONTHLY_ACTIVITY, EvaluationForm::activeFor(EventSubjectTypes::MONTHLY_ACTIVITY)->subject_type);
    }

    public function test_status_filter_without_month_lists_every_month(): void
    {
        [$bazaar] = $this->bazaar(Bazaar::STATUS_POST_EXECUTION);
        $bazaar->update(['bazaar_date' => now()->subMonths(3)->toDateString()]);
        $user = $this->user('followup_officer');

        $this->actingAs($user)->get(route('events.bazaars.index', ['status' => Bazaar::STATUS_POST_EXECUTION]))->assertOk()->assertSee($bazaar->name);
        $this->actingAs($user)->get(route('events.bazaars.index', ['month' => now()->format('Y-m'), 'status' => Bazaar::STATUS_POST_EXECUTION]))->assertOk()->assertDontSee($bazaar->name);
    }

    public function test_business_rule_errors_render_a_readable_page(): void
    {
        $this->get('/__never')->assertNotFound();
        $html = view('errors.422', ['exception' => new \Symfony\Component\HttpKernel\Exception\HttpException(422, 'لا يمكن تنفيذ هذه المرحلة قبل اكتمال المرحلة السابقة.')])->render();
        $this->assertStringContainsString('لا يمكن تنفيذ هذه المرحلة قبل اكتمال المرحلة السابقة.', $html);
    }

    public function test_report_tab_lists_results_awaiting_items_and_exports_csv(): void
    {
        [$evaluated] = $this->bazaar(Bazaar::STATUS_VERIFIED);
        [$waiting] = $this->bazaar(Bazaar::STATUS_VERIFIED);
        $followup = $this->user('followup_officer');
        $this->actingAs($followup)->post(route('evaluations.subjects.store', ['bazaar', $evaluated->id]), $this->evaluationPayload(EventSubjectTypes::BAZAAR));
        $viewer = User::factory()->create(['branch_id' => $this->branch->id, 'status' => 'active']);
        $viewer->givePermissionTo('evaluation.view_all');

        $this->actingAs($viewer)->get(route('evaluations.dashboard.subject', 'bazaar'))->assertOk()
            ->assertSee($evaluated->name)->assertSee($waiting->name)->assertSee('متوسط إشغال الطاولات')->assertSee('50%');

        $csv = $this->actingAs($viewer)->get(route('evaluations.dashboard.subject.export', 'bazaar'))->assertOk()->streamedContent();
        $this->assertStringContainsString($evaluated->name, $csv);
        $this->assertStringNotContainsString($waiting->name, $csv);

        $other = Branch::factory()->create();
        $this->actingAs($viewer)->get(route('evaluations.dashboard.subject', ['bazaar', 'branch_id' => $other->id]))->assertOk()->assertDontSee($evaluated->name);
    }

    public function test_report_is_limited_to_the_branches_of_a_branch_viewer(): void
    {
        [$bazaar] = $this->bazaar(Bazaar::STATUS_VERIFIED);
        $viewer = User::factory()->create(['branch_id' => Branch::factory()->create()->id, 'status' => 'active']);
        $viewer->givePermissionTo('evaluation.view_branch');

        $this->actingAs($viewer)->get(route('evaluations.dashboard.subject', 'bazaar'))->assertOk()->assertDontSee($bazaar->name);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id, 'status' => 'active']);
        $user->assignRole($role);

        return $user;
    }

    private function method(): MonitoringMethod
    {
        return MonitoringMethod::query()->create(['code' => 'field-'.MonitoringMethod::query()->count(), 'name_ar' => 'زيارة ميدانية', 'name_en' => 'Field visit', 'is_active' => true]);
    }

    /** @return array{0: Bazaar, 1: list<BazaarTable>} */
    private function bazaar(string $status): array
    {
        $officer = $this->user('relations_officer');
        $bazaar = Bazaar::query()->create([
            'branch_id' => $this->branch->id, 'relations_officer_id' => $officer->id, 'name' => 'بازار الربيع '.uniqid(),
            'bazaar_date' => now()->toDateString(), 'starts_at' => '10:00', 'ends_at' => '16:00', 'location_type' => 'inside',
            'location_name' => 'الساحة', 'day_count' => 1, 'planned_table_count' => 2, 'status' => $status,
        ]);
        $tables = [
            $bazaar->tables()->create(['table_number' => 1, 'rental_type' => 'individual', 'tenant_name' => 'سعاد', 'planned_material_description' => 'تطريز', 'planned_rental_amount' => 100, 'liaison_user_id' => $officer->id,
                'was_booked' => true, 'actual_renter_matches' => true, 'material_matches' => true, 'amount_due' => 100, 'amount_paid' => 80, 'payment_status' => 'partial']),
            $bazaar->tables()->create(['table_number' => 2, 'rental_type' => 'individual', 'tenant_name' => 'ليلى', 'planned_material_description' => 'عسل', 'planned_rental_amount' => 50, 'liaison_user_id' => $officer->id,
                'was_booked' => false]),
        ];

        return [$bazaar, $tables];
    }

    private function monitoredIftar(string $reportStatus = MonitoringReport::STATUS_APPROVED): RamadanIftar
    {
        $officer = $this->user('relations_officer');
        $iftar = RamadanIftar::query()->create([
            'branch_id' => $this->branch->id, 'title' => 'إفطار الحي', 'relations_officer_id' => $officer->id, 'created_by' => $officer->id,
            'planned_date' => '2026-03-01', 'actual_date' => '2026-03-01', 'location_type' => RamadanIftar::LOCATION_INSIDE_CENTER,
            'host_type' => RamadanIftar::HOST_CENTER, 'planned_meals_count' => 50, 'actual_meals_count' => 40,
            'expected_attendance' => 50, 'actual_attendance' => 40, 'status' => RamadanIftar::STATUS_APPROVED,
            'execution_status' => RamadanIftar::EXECUTION_STATUS_COMPLETED, 'approved_at' => now(),
        ]);
        MonitoringReport::query()->create([
            'subject_type' => EventSubjectTypes::RAMADAN_IFTAR, 'subject_id' => $iftar->id, 'monitoring_method_id' => $this->method()->id,
            'monitor_user_id' => $this->user('followup_officer')->id, 'status' => $reportStatus, 'submitted_at' => now(),
        ]);

        return $iftar->fresh();
    }

    private function evaluationPayload(string $type, array $extra = []): array
    {
        $form = EvaluationForm::activeFor($type);
        $service = app(SubjectEvaluationService::class)->postExecution($type);
        $satisfaction = collect($service->stakeholders())->map(fn () => ['percent' => 90])->all();
        $departments = [];
        foreach ($service->departments() as $department) {
            foreach ((array) $department['items'] as $code => $item) $departments[$code] = ['option' => 'not_applicable'];
        }

        return array_replace([
            'evaluation_form_id' => $form->id,
            'answers' => $form->questions->mapWithKeys(fn (EvaluationQuestion $q) => [$q->id => ['score' => 10]])->all(),
            'satisfaction' => $satisfaction,
            'conformity' => ['location' => 'as_planned', 'target_group' => 'as_planned'],
            'departments' => $departments,
        ], $extra);
    }

    public function test_movement_tab_shows_the_movement_indicators_only_with_movement_reports_view(): void
    {
        $this->seed(\Database\Seeders\MovementPermissionSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $viewer = User::factory()->create(['status' => 'active']);
        $viewer->givePermissionTo('evaluation.view_all');
        $this->actingAs($viewer)->get(route('evaluations.dashboard.subject', 'bazaar'))->assertOk()->assertDontSee(route('evaluations.dashboard.movement'), false);
        $this->actingAs($viewer)->get(route('evaluations.dashboard.movement'))->assertForbidden();

        $viewer->givePermissionTo('movement.reports.view');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $viewer = $viewer->fresh();
        $this->actingAs($viewer)->get(route('evaluations.dashboard.subject', 'bazaar'))->assertSee(route('evaluations.dashboard.movement'), false);
        $this->actingAs($viewer)->get(route('evaluations.dashboard.movement', ['date_from' => '2030-01-01', 'date_to' => '2030-01-31']))
            ->assertOk()->assertSee(__('movement.reports.kpi.k1.name'))->assertSee('data-movement-indicator="k10"', false);
        $this->actingAs($viewer)->get(route('evaluations.dashboard.movement', ['date_from' => '2030-01-01', 'date_to' => '2031-06-01']))->assertSessionHasErrors('date_to');
    }
}
