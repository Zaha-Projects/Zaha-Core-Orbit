<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Movement Phase 5B (plan §18.3, §16, Revision 6): the old fleet masters (vehicles, drivers), their screens, the
 * transport-officer dashboard, $canAccessTransportSidebar, Branch::vehicles() and movement:import-legacy-fleet are
 * retired. DB-free: checks code, views, lang and routes only. The redirects, the admin overview and the rendered
 * sidebar are in MovementLegacyFleetMasterRedirectTest; the drop migration in MovementDropLegacyFleetMasterTablesMigrationTest.
 */
class MovementLegacyFleetMasterRetirementTest extends TestCase
{
    /** @dataProvider retiredRouteNames */
    public function test_old_master_and_dashboard_routes_are_removed(string $name): void
    {
        $this->assertNull(app('router')->getRoutes()->getByName($name), "Retired route [{$name}] is still registered.");
    }

    public function retiredRouteNames(): array
    {
        return array_map(fn (string $name) => [$name], [
            'role.transport.vehicles.index',
            'role.transport.vehicles.create',
            'role.transport.vehicles.store',
            'role.transport.vehicles.edit',
            'role.transport.vehicles.update',
            'role.transport.drivers.index',
            'role.transport.drivers.create',
            'role.transport.drivers.store',
            'role.transport.drivers.edit',
            'role.transport.drivers.update',
            'role.transport_officer.dashboard',
        ]);
    }

    public function test_classes_views_command_and_lang_are_gone(): void
    {
        foreach ([
            'app/Models/Vehicle.php',
            'app/Models/Driver.php',
            'app/Http/Controllers/Web/Transport/VehiclesController.php',
            'app/Http/Controllers/Web/Transport/DriversController.php',
            'app/Http/Controllers/Roles/TransportOfficer/DashboardController.php',
            'app/Console/Commands/MovementImportLegacyFleet.php',
        ] as $file) {
            $this->assertFileDoesNotExist(base_path($file));
        }
        foreach (['pages.transport.vehicles.index', 'pages.transport.vehicles.create', 'pages.transport.vehicles.edit',
            'pages.transport.drivers.index', 'pages.transport.drivers.create', 'pages.transport.drivers.edit',
            'roles.transport_officer.dashboard'] as $view) {
            $this->assertFalse(view()->exists($view), "Retired view [{$view}] still exists.");
        }
        $this->assertArrayNotHasKey('movement:import-legacy-fleet', Artisan::all());

        foreach (['ar', 'en'] as $locale) {
            $lang = require resource_path("lang/{$locale}/app.php");
            $this->assertArrayNotHasKey('transport', $lang['roles'], "{$locale}: roles.transport (vehicles, drivers) must be removed.");
            $this->assertArrayNotHasKey('transport_officer', $lang['roles'], "{$locale}: the officer dashboard lang must be removed.");
        }

        $this->assertStringNotContainsString('function vehicles(', file_get_contents(app_path('Models/Branch.php')));
    }

    public function test_sidebar_has_no_legacy_transport_items(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        foreach (['canAccessTransportSidebar', 'role.transport.', 'app.roles.transport.'] as $needle) {
            $this->assertStringNotContainsString($needle, $layout);
        }
        $this->assertStringContainsString("@include('layouts.app.partials.movement-navigation')", $layout);
    }

    public function test_no_code_references_the_retired_old_masters(): void
    {
        $pattern = '/App\\\\Models\\\\(Vehicle|Driver)\b|use App\\\\Models\\\\(Vehicle|Driver);|TransportOfficer\\\\|Web\\\\Transport\\\\|VehiclesController|DriversController'
            .'|role\.transport\.(vehicles|drivers)|role\.transport_officer\.|canAccessTransportSidebar|import-legacy-fleet|MovementImportLegacyFleet'
            .'|app\.roles\.transport\.(vehicles|drivers)|app\.roles\.transport_officer\.|pages\.transport\.(vehicles|drivers)/';
        $hits = [];
        foreach (['app', 'routes', 'config', 'resources/views', 'database/seeders', 'tests'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = $file->getPathname();
                if ($file->isFile() && str_ends_with($path, '.php') && ! str_contains($path, 'MovementLegacyFleetMasterRetirementTest')
                    && preg_match($pattern, file_get_contents($path))) {
                    $hits[] = str_replace(base_path().'/', '', $path);
                }
            }
        }

        $this->assertSame([], $hits);
    }
}
