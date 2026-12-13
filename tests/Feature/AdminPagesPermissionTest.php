<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Release plan §4 (10.25): the super-admin-only pages are guarded by role_or_permission:super_admin|<permission>.
 * Super admin keeps every page; another role reaches a page only after it is granted that page's permission,
 * and sees only the sidebar links it can open.
 */
class AdminPagesPermissionTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'branches.manage' => ['role.super_admin.branches'],
        'workflows.manage' => ['role.super_admin.approvals'],
        'settings.manage' => ['role.super_admin.site_settings.index'],
        'admin_reports.view' => ['role.super_admin.reports', 'role.super_admin.monthly_activities.change_requests.reports'],
        'reference_data.manage' => [
            'role.super_admin.events_lookups.index',
            'role.super_admin.relations_reference_data.index',
            'role.super_admin.ramadan_reference_data.index',
            'events.ramadan.admin.index',
            'events.ramadan.admin.mobilization-methods.index',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolesSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->fresh();
    }

    public function test_super_admin_opens_every_admin_page(): void
    {
        $admin = $this->user('super_admin');
        foreach (self::PAGES as $routes) {
            foreach ($routes as $route) {
                $this->actingAs($admin)->get(route($route))->assertOk();
            }
        }
    }

    public function test_another_role_needs_the_page_permission_and_sees_only_its_links(): void
    {
        foreach (self::PAGES as $permission => $routes) {
            $user = $this->user('relations_officer');
            foreach ($routes as $route) {
                $this->actingAs($user)->get(route($route))->assertForbidden();
            }

            $user->givePermissionTo($permission);
            $user = $user->fresh();
            foreach ($routes as $route) {
                $this->actingAs($user)->get(route($route))->assertOk();
            }

            $sidebar = $this->actingAs($user)->get(route($routes[0]))->getContent();
            foreach (self::PAGES as $other => $otherRoutes) {
                if ($other === $permission || $user->can($other)) {
                    continue;
                }
                $this->assertStringNotContainsString('href="'.route($otherRoutes[0]).'"', $sidebar, "{$permission} holder sees the {$other} link");
            }
        }
    }

    public function test_guidance_editing_follows_reference_data_manage(): void
    {
        $officer = $this->user('relations_officer');
        $this->actingAs($officer)->post(route('events.ramadan.guidance.update'), [])->assertForbidden();

        $officer->givePermissionTo('reference_data.manage');
        $this->actingAs($officer->fresh())->post(route('events.ramadan.guidance.update'), [])->assertSessionHasErrors('title');
    }

    public function test_site_settings_no_longer_offer_the_unread_score_weights(): void
    {
        $this->actingAs($this->user('super_admin'))->get(route('role.super_admin.site_settings.index'))
            ->assertOk()
            ->assertDontSee('branch_monthly_score_weight_satisfaction', false)
            ->assertSee('monthly_plan_lock_days', false);
    }
}
