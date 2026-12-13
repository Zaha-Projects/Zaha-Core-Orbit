<?php

namespace Tests\Feature;

use App\Models\EvaluationForm;
use App\Models\User;
use Database\Seeders\ActivityEvaluationFormSeeder;
use Database\Seeders\EvaluationWorkflowPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Release plan §4: the super-admin overview on the main dashboard (AdminOverviewService) shows only to super admins,
 * with every module row and pending item, and warns when a subject type has no active evaluation form.
 */
class AdminOverviewDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolesSeeder::class);
        $this->seed(EvaluationWorkflowPermissionSeeder::class);
        $this->seed(ActivityEvaluationFormSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    public function test_only_super_admins_see_the_overview_with_all_modules_and_pending_items(): void
    {
        $response = $this->actingAs($this->user('super_admin'))->get(route('dashboard'))->assertOk();
        $response->assertSee('data-admin-overview', false);
        foreach (['monthly_activity', 'bazaar', 'ramadan_iftar'] as $type) {
            $response->assertSee('data-admin-module="'.$type.'"', false);
        }
        foreach (['bazaars_submitted', 'bazaars_followup', 'iftars_submitted', 'iftar_monitoring_review', 'movement_requests'] as $key) {
            $response->assertSee('data-admin-pending="'.$key.'"', false);
        }
        $response->assertDontSee(__('app.admin_overview.alerts.no_form', ['type' => __('evaluation.subjects.types.bazaar')]));

        $this->actingAs($this->user('relations_officer'))->get(route('dashboard'))->assertOk()->assertDontSee('data-admin-overview', false);
    }

    public function test_a_subject_type_without_an_active_form_is_flagged(): void
    {
        EvaluationForm::query()->forSubjectType('bazaar')->update(['is_active' => false]);

        $this->actingAs($this->user('super_admin'))->get(route('dashboard'))
            ->assertSee(__('app.admin_overview.alerts.no_form', ['type' => __('evaluation.subjects.types.bazaar')]));
    }
}
