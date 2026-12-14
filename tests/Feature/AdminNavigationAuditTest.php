<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminNavigationAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_grouped_reference_and_ramadan_navigation(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        // Release plan 10.28: one sidebar link to the reference-data hub replaces the per-page reference links.
        $this->actingAs($admin)->get(route('events.ramadan.admin.index'))->assertOk()
            ->assertSee('الإعدادات والبيانات المرجعية')
            ->assertSee('href="'.route('admin.reference_data.hub').'"', false)
            ->assertSee('إعدادات إفطارات رمضان')
            ->assertDontSee('ramadanAdminMenu', false);

        $hub = $this->actingAs($admin)->get(route('admin.reference_data.hub'))->assertOk();
        foreach (['organization', 'events', 'modules'] as $section) {
            $hub->assertSee('data-reference-section="'.$section.'"', false);
        }
        $hub->assertSee('href="'.route('role.super_admin.events_lookups.index').'"', false)
            ->assertSee('href="'.route('role.super_admin.relations_reference_data.index').'"', false)
            ->assertSee('href="'.route('role.super_admin.ramadan_reference_data.index').'"', false)
            ->assertSee('المؤسسات المجتمعية')
            ->assertSee('المجتمعات المحلية');
    }

    public function test_the_hub_shows_only_permitted_items_and_refuses_users_without_any(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.reference_data.hub'))->assertForbidden();

        \Spatie\Permission\Models\Permission::findOrCreate('branches.manage', 'web');
        $user->givePermissionTo('branches.manage');
        $this->actingAs($user->fresh())->get(route('admin.reference_data.hub'))->assertOk()
            ->assertSee('data-reference-item="branches"', false)
            ->assertDontSee('data-reference-item="departments"', false)
            ->assertDontSee('data-reference-section="events"', false);
    }

    public function test_non_admin_is_blocked_from_lookup_management(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('role.super_admin.events_lookups.index'))->assertForbidden();
        $this->actingAs($user)->get(route('role.super_admin.ramadan_reference_data.index'))->assertForbidden();
    }
}
