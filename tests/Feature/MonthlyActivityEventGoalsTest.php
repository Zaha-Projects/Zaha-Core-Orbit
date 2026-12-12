<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Events\Models\EventGoal;
use App\Modules\Events\Models\EventGoalSelection;
use App\Modules\Events\Models\MonthlyActivity;
use App\Support\HijriDateFormatter;
use Database\Seeders\EventGoalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MonthlyActivityEventGoalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The layout's header renders a Hijri date that needs ext-intl; stub it
        // so page assertions do not depend on the PHP build running the tests.
        $this->app->instance(HijriDateFormatter::class, new class extends HijriDateFormatter {
            public function format(\Carbon\CarbonInterface $date): string
            {
                return '';
            }
        });
    }

    private function planner(): User
    {
        foreach (['branch_coordinator', 'relations_officer', 'relations_manager', 'programs_manager', 'programs_officer', 'executive_manager', 'followup_officer', 'supervisor', 'volunteer_coordinator', 'liaison_officer', 'super_admin', 'communication_head'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->seed(EventGoalSeeder::class);
        $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
        $user->assignRole('relations_officer');
        $this->actingAs($user);

        return $user;
    }

    private function goal(string $code): EventGoal
    {
        return EventGoal::query()->where('code', $code)->sole();
    }

    private function payload(User $user, array $overrides = []): array
    {
        return array_replace([
            'title' => 'Goal plan', 'description' => 'Planning details', 'activity_date' => '2026-10-05', 'proposed_date' => '2026-10-05',
            'branch_id' => $user->branch_id, 'location_type' => 'inside_center', 'internal_location' => 'Hall',
            'execution_status' => 'planned', 'submit_action' => 'draft',
            'event_goal_ids' => [$this->goal('raise_wellbeing')->id],
        ], $overrides);
    }

    public function test_seeder_creates_the_five_goals_with_their_links_and_does_not_overwrite_admin_changes(): void
    {
        $this->seed(EventGoalSeeder::class);

        $this->assertSame(['promote_services', 'increase_partners', 'raise_revenue', 'raise_wellbeing', 'other'], EventGoal::query()->ordered()->pluck('code')->all());
        $this->assertSame('media_coverage', $this->goal('promote_services')->required_execution_need_code);
        $this->assertTrue($this->goal('raise_revenue')->requires_amount);
        $this->assertTrue($this->goal('other')->is_other);
        $this->assertFalse($this->goal('other')->is_ramadan_iftar);

        $this->goal('raise_wellbeing')->update(['name' => 'Renamed by admin', 'is_active' => false]);
        $this->seed(EventGoalSeeder::class);
        $this->assertSame('Renamed by admin', $this->goal('raise_wellbeing')->name);
        $this->assertFalse($this->goal('raise_wellbeing')->is_active);
    }

    public function test_at_least_one_goal_is_required(): void
    {
        $user = $this->planner();

        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => []]))
            ->assertSessionHasErrors('event_goal_ids');
        $this->assertSame(0, MonthlyActivity::count());
    }

    public function test_multiple_goals_with_other_text_and_revenue_amount_are_saved_and_reopened(): void
    {
        $user = $this->planner();
        $payload = $this->payload($user, [
            'event_goal_ids' => [$this->goal('raise_revenue')->id, $this->goal('other')->id, $this->goal('increase_partners')->id],
            'event_goal_other' => 'هدف خاص',
            'event_goal_amount' => '1500.5',
            'is_national_occasion' => '1',
        ]);

        $this->post(route('role.relations.activities.store'), $payload)->assertSessionHasNoErrors();

        $activity = MonthlyActivity::sole();
        $this->assertTrue($activity->is_national_occasion);
        $goals = $activity->eventGoals()->get()->keyBy('code');
        $this->assertEqualsCanonicalizing(['raise_revenue', 'other', 'increase_partners'], $goals->keys()->all());
        $this->assertSame('هدف خاص', $goals['other']->pivot->custom_text);
        $this->assertSame('1500.50', (string) $goals['raise_revenue']->pivot->amount);
        $this->assertNull($goals['increase_partners']->pivot->amount);
        $this->assertSame(3, EventGoalSelection::query()->where('subject_type', 'monthly_activity')->where('subject_id', $activity->id)->count());

        $this->get(route('role.relations.activities.edit', [$activity, 'form' => 1]))->assertOk()->assertSee('هدف خاص')->assertSee('1500.50');
        $this->get(route('role.relations.activities.show', $activity))->assertOk()->assertSee('هدف خاص')->assertSee('1,500.50');
    }

    public function test_other_and_revenue_goals_require_their_extra_fields(): void
    {
        $user = $this->planner();

        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$this->goal('other')->id]]))
            ->assertSessionHasErrors('event_goal_other');
        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$this->goal('raise_revenue')->id]]))
            ->assertSessionHasErrors('event_goal_amount');
        $this->assertSame(0, MonthlyActivity::count());
    }

    public function test_promotion_goal_makes_media_coverage_mandatory_with_a_coverage_type(): void
    {
        $user = $this->planner();
        $promote = $this->goal('promote_services')->id;

        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$promote]]))
            ->assertSessionHasErrors('needs_media_coverage');
        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$promote], 'needs_media_coverage' => '1']))
            ->assertSessionHasErrors('media_coverage_types');
        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$promote], 'needs_media_coverage' => '1', 'media_coverage_types' => ['other']]))
            ->assertSessionHasErrors('media_coverage_other');
        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$promote], 'needs_media_coverage' => '1', 'media_coverage_types' => ['forged']]))
            ->assertSessionHasErrors('media_coverage_types.0');
        $this->assertSame(0, MonthlyActivity::count());

        $this->post(route('role.relations.activities.store'), $this->payload($user, [
            'event_goal_ids' => [$promote], 'needs_media_coverage' => '1',
            'media_coverage_types' => ['social_official_pages', 'press', 'other'], 'media_coverage_other' => 'إذاعة محلية',
        ]))->assertSessionHasNoErrors();

        $activity = MonthlyActivity::sole();
        $this->assertTrue($activity->needs_media_coverage);
        $this->assertSame(['social_official_pages', 'press', 'other'], data_get($activity->execution_needs_payload, 'media_coverage.types'));
        $this->assertSame('إذاعة محلية', data_get($activity->execution_needs_payload, 'media_coverage.other'));
        $this->get(route('role.relations.activities.show', $activity))->assertOk()->assertSee('صحافة')->assertSee('إذاعة محلية');
    }

    public function test_admin_can_link_any_goal_to_another_need(): void
    {
        $user = $this->planner();
        $this->goal('increase_partners')->update(['required_execution_need_code' => 'external_partners']);

        $this->post(route('role.relations.activities.store'), $this->payload($user, ['event_goal_ids' => [$this->goal('increase_partners')->id]]))
            ->assertSessionHasErrors('has_partners');
    }

    public function test_inactive_goals_are_rejected_for_new_plans_but_kept_on_existing_ones(): void
    {
        $user = $this->planner();
        $goal = $this->goal('raise_wellbeing');
        $this->post(route('role.relations.activities.store'), $this->payload($user))->assertSessionHasNoErrors();
        $activity = MonthlyActivity::sole();

        $goal->update(['is_active' => false]);
        $this->get(route('role.relations.activities.create'))->assertOk()->assertDontSee($goal->name);
        $this->post(route('role.relations.activities.store'), $this->payload($user))->assertSessionHasErrors('event_goal_ids');
        $this->get(route('role.relations.activities.edit', [$activity, 'form' => 1]))->assertOk()->assertSee($goal->name);
        $this->put(route('role.relations.activities.update', $activity), $this->payload($user, ['title' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame([$goal->id], $activity->fresh()->eventGoals()->pluck('event_goals.id')->all());
    }

    public function test_updating_goals_replaces_the_previous_selection(): void
    {
        $user = $this->planner();
        $this->post(route('role.relations.activities.store'), $this->payload($user))->assertSessionHasNoErrors();
        $activity = MonthlyActivity::sole();

        $this->put(route('role.relations.activities.update', $activity), $this->payload($user, [
            'event_goal_ids' => [$this->goal('increase_partners')->id],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['increase_partners'], $activity->fresh()->eventGoals()->pluck('code')->all());
    }

    public function test_super_admin_manages_goals_and_cannot_delete_a_used_goal(): void
    {
        $user = $this->planner();
        $this->post(route('role.relations.activities.store'), $this->payload($user))->assertSessionHasNoErrors();
        $user->syncRoles(['super_admin']);

        $this->get(route('role.super_admin.relations_reference_data.index'))->assertOk()->assertSee('أهداف إقامة الفعالية');

        $this->post(route('role.super_admin.relations_reference_data.store', 'event_goals'), [
            'code' => 'community_awareness', 'name' => 'رفع الوعي المجتمعي', 'is_other' => '0', 'requires_amount' => '0',
            'required_execution_need_code' => '', 'is_active' => '1', 'is_monthly_activity' => '1', 'is_ramadan_iftar' => '0', 'is_bazaar' => '0', 'sort_order' => '60',
        ])->assertSessionHasNoErrors();
        $created = $this->goal('community_awareness');

        $this->delete(route('role.super_admin.relations_reference_data.destroy', ['event_goals', $created->id]))->assertSessionHasNoErrors();
        $this->assertNull(EventGoal::query()->find($created->id));

        $used = $this->goal('raise_wellbeing');
        $this->delete(route('role.super_admin.relations_reference_data.destroy', ['event_goals', $used->id]))->assertSessionHasErrors('delete');
        $this->assertNotNull($used->fresh());
    }
}
