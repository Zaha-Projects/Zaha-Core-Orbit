<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Models\VehicleType;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Movement Phase 5B over HTTP (plan §18.3, §16, Revisions 6 and 8): /dashboard/transport* redirects to the Movement
 * entry point, the admin overview counts the Movement fleet under the same key, and the rendered sidebar has no
 * legacy transport items. Database test — disposable database only.
 */
class MovementLegacyFleetMasterRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function user(?string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        if ($role) {
            $user->assignRole($role);
        }

        return $user->fresh();
    }

    public function test_old_transport_urls_redirect_to_the_movement_entry_point(): void
    {
        $officer = $this->user('transport_officer');

        foreach ([
            ['get', '/dashboard/transport'],
            ['get', '/dashboard/transport/vehicles'],
            ['get', '/dashboard/transport/vehicles/create'],
            ['post', '/dashboard/transport/vehicles'],
            ['get', '/dashboard/transport/vehicles/3/edit'],
            ['put', '/dashboard/transport/vehicles/3'],
            ['get', '/dashboard/transport/drivers'],
            ['get', '/dashboard/transport/drivers/9/edit'],
            ['put', '/dashboard/transport/drivers/9'],
        ] as [$method, $uri]) {
            $this->actingAs($officer)->{$method}($uri)->assertRedirect('/dashboard/movement');
        }

        // The 4B request redirects keep their own target (registered before the catch-all).
        $this->actingAs($officer)->get('/dashboard/transport/requests')->assertRedirect('/dashboard/movement/requests');
        $this->actingAs($officer)->get('/dashboard/transport/requests/5/feedback')->assertRedirect('/dashboard/movement/requests');

        // The entry point exists (Revision 8) and opens the Overview since Phase 7 (Revision 12 item 5).
        $this->assertSame(url('/dashboard/movement'), route('movement.home'));
        $this->actingAs($officer)->get('/dashboard/movement')->assertRedirect('/dashboard/movement/overview');
        $this->actingAs($officer)->get('/dashboard/movement/overview')->assertOk();
    }

    public function test_guests_are_still_sent_to_login(): void
    {
        $this->get('/dashboard/transport/vehicles')->assertRedirect(route('login'));
        $this->get('/dashboard/movement')->assertRedirect(route('login'));
    }

    public function test_admin_overview_counts_the_movement_fleet_under_the_vehicles_key(): void
    {
        $type = VehicleType::query()->firstOrCreate(['code' => 'bus'], ['name_ar' => 'حافلة', 'name_en' => 'Bus', 'size_class' => 'large']);
        foreach (['FLT-1', 'FLT-2', 'FLT-3'] as $fleet) {
            Vehicle::create(['fleet_number' => $fleet, 'vehicle_type_id' => $type->id, 'passenger_capacity' => 20, 'operational_status' => Vehicle::STATUS_OPERATIONAL]);
        }
        Vehicle::query()->where('fleet_number', 'FLT-3')->first()->delete(); // soft-deleted: not counted

        $response = $this->actingAs($this->user('super_admin'))->get(route('role.super_admin.reports'))->assertOk();

        $this->assertSame(2, $response->viewData('reportData')['overview']['vehicles']);
        // Phase 9C (plan §17.1, Revision 16 item 10) adds the Movement trips count.
        $this->assertSame(['branches', 'users', 'vehicles', 'trips'], array_keys($response->viewData('reportData')['overview']));
    }

    public function test_sidebar_shows_only_the_movement_group(): void
    {
        foreach (['transport_officer', 'movement_manager', 'super_admin'] as $role) {
            $page = $this->actingAs($this->user($role))->get(route('movement.overview'))->assertOk();
            $page->assertDontSee('/dashboard/transport/vehicles', false);
            $page->assertDontSee('/dashboard/transport/drivers', false);
            $page->assertDontSee('href="'.url('/dashboard/transport').'"', false);
            $page->assertSee('id="movementMenu"', false);
        }

        // A manager sees the Movement fleet items that replaced the legacy ones.
        $page = $this->actingAs($this->user('movement_manager'))->get(route('movement.overview'))->assertOk();
        $page->assertSee('href="'.route('movement.vehicles.index').'"', false);
        $page->assertSee('href="'.route('movement.drivers.index').'"', false);
        $page->assertSee('href="'.route('movement.trips.index').'"', false);
    }
}
