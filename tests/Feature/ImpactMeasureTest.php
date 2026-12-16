<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Evaluation\Models\ImpactMeasure;
use App\Modules\Evaluation\Services\ImpactMeasureService;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Quarterly impact measurement per branch (config evaluation.impact).
 */
class ImpactMeasureTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;
    private Branch $beta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolesSeeder::class);
        $this->seed(EvaluationWorkflowPermissionSeeder::class);

        $this->alpha = Branch::factory()->create(['name' => 'Alpha']);
        $this->beta = Branch::factory()->create(['name' => 'Beta']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function payload(array $measures, int $year = 2026, int $quarter = 3): array
    {
        return ['year' => $year, 'quarter' => $quarter, 'measures' => $measures];
    }

    public function test_score_is_achieved_over_target_capped_at_100(): void
    {
        $service = app(ImpactMeasureService::class);

        $this->assertSame(50.0, $service->score(50, 100));
        $this->assertSame(100.0, $service->score(150, 100));
        $this->assertSame(92.0, $service->score('1840', '2000'));
        $this->assertNull($service->score(null, 100));
        $this->assertNull($service->score(50, null));
        $this->assertNull($service->score(50, 0));
        $this->assertSame(75.0, $service->average([50.0, null, 100.0]));
        $this->assertNull($service->average([null, null]));
    }

    public function test_evaluation_officer_enters_a_quarter_and_sees_the_branch_score(): void
    {
        $officer = $this->user('evaluation_officer');

        $this->actingAs($officer)->get(route('evaluations.impact.index', ['year' => 2026, 'quarter' => 3]))
            ->assertOk()->assertSee('قياس الأثر الربعي')->assertSee('Alpha')->assertSee('Beta');
        $this->actingAs($officer)->get(route('evaluations.impact.edit', ['branch' => $this->alpha, 'year' => 2026, 'quarter' => 3]))
            ->assertOk()->assertSee('I-02');

        $this->actingAs($officer)->put(route('evaluations.impact.update', $this->alpha), $this->payload([
            'I-01' => ['achieved' => '2', 'target' => '4'],
            'I-02' => ['achieved' => '1840', 'target' => '2000', 'notes' => ' كشوف الحضور '],
            'I-05' => ['achieved' => '', 'target' => '80'],
            'I-08' => ['achieved' => '', 'target' => '', 'notes' => ''],
        ]))->assertRedirect(route('evaluations.impact.index', ['year' => 2026, 'quarter' => 3]))->assertSessionHas('success');

        $this->assertSame(3, ImpactMeasure::query()->count());
        $reach = ImpactMeasure::query()->where('indicator_code', 'I-02')->firstOrFail();
        $this->assertSame($this->alpha->id, (int) $reach->branch_id);
        $this->assertSame('1840.00', $reach->achieved_value);
        $this->assertSame('كشوف الحضور', $reach->notes);
        $this->assertSame($officer->id, (int) $reach->entered_by);

        $matrix = app(ImpactMeasureService::class)->matrix(2026, 3);
        $alpha = collect($matrix['rows'])->firstWhere('branch_id', $this->alpha->id);
        $beta = collect($matrix['rows'])->firstWhere('branch_id', $this->beta->id);
        $this->assertSame(71.0, $alpha['score']); // (50 + 92) / 2; I-05 has no achieved value
        $this->assertSame(2, $alpha['filled']);
        $this->assertTrue($alpha['has_data']);
        $this->assertNull($beta['score']);
        $this->assertFalse($beta['has_data']);
        $this->assertSame(71.0, $matrix['overall']);
        $this->assertSame(1, $matrix['branches_with_data']);

        // Other quarters are untouched.
        $this->assertNull(collect(app(ImpactMeasureService::class)->matrix(2026, 2)['rows'])->firstWhere('branch_id', $this->alpha->id)['score']);
    }

    public function test_saving_again_updates_and_an_emptied_indicator_is_removed(): void
    {
        $officer = $this->user('evaluation_officer');
        $manager = $this->user('relations_manager');

        $this->actingAs($officer)->put(route('evaluations.impact.update', $this->alpha), $this->payload([
            'I-01' => ['achieved' => '2', 'target' => '4'],
            'I-08' => ['achieved' => '60', 'target' => '75'],
        ]))->assertSessionHasNoErrors();

        $this->actingAs($manager)->put(route('evaluations.impact.update', $this->alpha), $this->payload([
            'I-01' => ['achieved' => '3', 'target' => '4'],
            'I-08' => ['achieved' => '', 'target' => '', 'notes' => ''],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, ImpactMeasure::query()->count());
        $conversion = ImpactMeasure::query()->firstOrFail();
        $this->assertSame('3.00', $conversion->achieved_value);
        $this->assertSame($officer->id, (int) $conversion->entered_by);
        $this->assertSame($manager->id, (int) $conversion->updated_by);
    }

    public function test_invalid_values_are_rejected_and_nothing_is_saved(): void
    {
        $officer = $this->user('evaluation_officer');

        $this->actingAs($officer)->from(route('evaluations.impact.edit', $this->alpha))
            ->put(route('evaluations.impact.update', $this->alpha), $this->payload([
                'I-01' => ['achieved' => '120', 'target' => '100'], // percent above 100
                'I-02' => ['achieved' => '10.5', 'target' => '20'], // a count must be whole
                'I-05' => ['achieved' => '10', 'target' => '0'],    // target must be above zero
                'I-08' => ['achieved' => '-1', 'target' => '50'],   // no negatives
            ]))
            ->assertRedirect(route('evaluations.impact.edit', $this->alpha))
            ->assertSessionHasErrors([
                'measures.I-01.achieved' => 'لا يمكن أن يتجاوز المتحقق — نسبة التحويل إلى برامج دائمة 100.',
                'measures.I-02.achieved' => 'يجب أن يكون المتحقق — الوصول الصافي عدداً صحيحاً بلا كسور.',
                'measures.I-05.target' => 'يجب أن يكون المستهدف — مؤشر الشمول أكبر من صفر.',
                'measures.I-08.achieved' => 'لا يمكن أن يكون المتحقق — استدامة الشراكات أقل من 0.',
            ]);

        $this->actingAs($officer)->put(route('evaluations.impact.update', $this->alpha), ['quarter' => 5, 'measures' => []])
            ->assertSessionHasErrors(['year', 'quarter']);

        $this->assertSame(0, ImpactMeasure::query()->count());
    }

    public function test_scorecard_viewer_reads_without_entry_and_other_roles_are_refused(): void
    {
        $viewer = $this->user('evaluation_followup_viewer');
        $this->actingAs($viewer)->get(route('evaluations.impact.index'))->assertOk()
            ->assertDontSee(route('evaluations.impact.edit', ['branch' => $this->alpha]), false);
        $this->actingAs($viewer)->get(route('evaluations.impact.edit', $this->alpha))->assertForbidden();
        $this->actingAs($viewer)->put(route('evaluations.impact.update', $this->alpha), $this->payload([]))->assertForbidden();

        $officer = $this->user('relations_officer');
        $this->actingAs($officer)->get(route('evaluations.impact.index'))->assertForbidden();
        $this->actingAs($officer)->put(route('evaluations.impact.update', $this->alpha), $this->payload([
            'I-01' => ['achieved' => '2', 'target' => '4'],
        ]))->assertForbidden();

        $this->assertSame(0, ImpactMeasure::query()->count());
    }

    public function test_sidebar_shows_the_link_only_to_permitted_users(): void
    {
        $link = 'href="'.route('evaluations.impact.index').'"';

        $this->actingAs($this->user('evaluation_officer'))->get(route('profile.show'))->assertSee($link, false);
        $this->actingAs($this->user('relations_officer'))->get(route('profile.show'))->assertDontSee($link, false);
    }
}
