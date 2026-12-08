<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Support\MovementPermission;
use Database\Seeders\MovementPermissionSeeder;
use Database\Seeders\MovementRetireLegacyRolesSeeder;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Movement Phase 10 (D3, D23; Revision 19): every legacy transport URL returns 404, the retired roles are gone after
 * MovementRetireLegacyRolesSeeder (twice changes nothing; holders make it refuse) and the Movement roles and
 * permissions are intact. Also the module entry, the sidebar and the admin overview counts that replaced the legacy
 * items. Database test — disposable database only.
 */
class MovementLegacyRemovalTest extends TestCase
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

    /** @return array<string, list<string>> role => sorted permission names, for every role */
    private function grants(): array
    {
        return Role::query()->with('permissions')->orderBy('name')->get()
            ->mapWithKeys(fn (Role $r) => [$r->name => $r->permissions->pluck('name')->sort()->values()->all()])->all();
    }

    /** Recreate the retired roles as a pre-Phase-10 database had them (each with agenda.view). */
    private function legacyRoles(): void
    {
        foreach (MovementRetireLegacyRolesSeeder::RETIRED_ROLES as $name) {
            Role::query()->create(['name' => $name, 'guard_name' => 'web'])->givePermissionTo('agenda.view');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_every_legacy_transport_url_returns_404(): void
    {
        $manager = $this->user('movement_manager');
        foreach ([
            ['get', '/dashboard/transport'],
            ['get', '/dashboard/transport/requests'],
            ['post', '/dashboard/transport/requests'],
            ['get', '/dashboard/transport/requests/5/feedback'],
            ['patch', '/dashboard/transport/requests/5/process'],
            ['get', '/dashboard/transport/vehicles'],
            ['post', '/dashboard/transport/vehicles'],
            ['put', '/dashboard/transport/drivers/9'],
            ['get', '/dashboard/transport/trips'],
            ['get', '/dashboard/transport/movement-days'],
            ['get', '/dashboard/reports/transport'],
            ['get', '/dashboard/movement/fleet-overview'],
            ['get', '/dashboard/movement/published-trips'],
        ] as [$method, $uri]) {
            $this->actingAs($manager)->{$method}($uri)->assertNotFound();
        }

        // Redirects between current Movement routes stay: the module entry opens the Overview.
        $this->assertSame(url('/dashboard/movement'), route('movement.home'));
        $this->actingAs($manager)->get('/dashboard/movement')->assertRedirect('/dashboard/movement/overview');

        // Guests: the old URL is gone too; the module entry still asks them to log in.
        $this->app['auth']->forgetGuards();
        $this->get('/dashboard/transport/vehicles')->assertNotFound();
        $this->get('/dashboard/movement')->assertRedirect(route('login'));
    }

    public function test_the_retired_roles_are_not_seeded_and_movement_roles_are_intact(): void
    {
        $this->assertSame(0, Role::query()->whereIn('name', MovementRetireLegacyRolesSeeder::RETIRED_ROLES)->count());
        foreach (['movement_manager', 'movement_driver', 'executive_manager', 'relations_officer', 'supervisor', 'super_admin'] as $role) {
            $this->assertTrue(Role::query()->where('name', $role)->exists(), $role);
        }
        $this->assertSame(MovementPermission::all(), DB::table('permissions')->whereIn('name', MovementPermission::all())->orderByRaw('FIELD(name, "'.implode('","', MovementPermission::all()).'")')->pluck('name')->all());
        $this->assertTrue(Role::findByName('movement_manager', 'web')->hasPermissionTo(MovementPermission::SETTINGS_MANAGE));
        $this->assertTrue(Role::findByName('movement_driver', 'web')->hasPermissionTo(MovementPermission::DRIVER_WORKSPACE));
    }

    public function test_retiring_removes_the_legacy_roles_once_and_twice_changes_nothing(): void
    {
        $before = $this->grants();
        $this->legacyRoles();
        $agendaHolders = DB::table('role_has_permissions')->count();

        $this->seed(MovementRetireLegacyRolesSeeder::class);
        $this->assertSame(0, Role::query()->whereIn('name', MovementRetireLegacyRolesSeeder::RETIRED_ROLES)->count());
        $this->assertSame($agendaHolders - 3, DB::table('role_has_permissions')->count(), 'only the three role–permission links go');
        $this->assertTrue(DB::table('permissions')->where('name', 'agenda.view')->exists(), 'the shared permission stays');
        $this->assertSame($before, $this->grants());

        $this->seed(MovementRetireLegacyRolesSeeder::class);
        $this->seed(MovementPermissionSeeder::class);
        $this->assertSame($before, $this->grants(), 'running it again changes nothing');
    }

    public function test_retiring_refuses_while_a_user_holds_a_legacy_role(): void
    {
        $this->legacyRoles();
        $holder = $this->user('transport_officer');
        $before = $this->grants();

        try {
            $this->seed(MovementRetireLegacyRolesSeeder::class);
            $this->fail('Expected the retirement to refuse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('transport_officer (1)', $e->getMessage());
        }
        $this->assertSame($before, $this->grants(), 'nothing changed');

        $holder->removeRole('transport_officer');
        $this->seed(MovementRetireLegacyRolesSeeder::class);
        $this->assertSame(0, Role::query()->whereIn('name', MovementRetireLegacyRolesSeeder::RETIRED_ROLES)->count());
    }

    public function test_admin_overview_counts_the_movement_fleet_and_trips(): void
    {
        $type = VehicleType::query()->firstOrCreate(['code' => 'bus'], ['name_ar' => 'حافلة', 'name_en' => 'Bus', 'size_class' => 'large']);
        foreach (['FLT-1', 'FLT-2', 'FLT-3'] as $fleet) {
            Vehicle::create(['fleet_number' => $fleet, 'vehicle_type_id' => $type->id, 'passenger_capacity' => 20, 'operational_status' => Vehicle::STATUS_OPERATIONAL]);
        }
        Vehicle::query()->where('fleet_number', 'FLT-3')->first()->delete(); // soft-deleted: not counted

        $response = $this->actingAs($this->user('super_admin'))->get(route('role.super_admin.reports'))->assertOk();

        $this->assertSame(2, $response->viewData('reportData')['overview']['vehicles']);
        $this->assertSame(['branches', 'users', 'vehicles', 'trips'], array_keys($response->viewData('reportData')['overview']));
    }

    public function test_sidebar_shows_only_the_movement_group(): void
    {
        foreach (['movement_manager', 'super_admin', 'relations_officer'] as $role) {
            $page = $this->actingAs($this->user($role))->get(route('movement.overview'))->assertOk();
            $page->assertDontSee('/dashboard/transport', false);
            $page->assertSee('id="movementMenu"', false);
        }

        $page = $this->actingAs($this->user('movement_manager'))->get(route('movement.overview'))->assertOk();
        $page->assertSee('href="'.route('movement.vehicles.index').'"', false);
        $page->assertSee('href="'.route('movement.drivers.index').'"', false);
        $page->assertSee('href="'.route('movement.trips.index').'"', false);
    }
}
