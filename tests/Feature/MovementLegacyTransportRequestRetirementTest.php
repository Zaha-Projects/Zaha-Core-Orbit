<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Movement Phase 4B (plan §18.3, Revision 5): legacy B (transport requests) is retired.
 * DB-free: checks code, views, lang and routes without touching any database. The HTTP redirects
 * are in MovementLegacyTransportRequestRedirectTest (web requests write audit rows).
 */
class MovementLegacyTransportRequestRetirementTest extends TestCase
{
    public function test_b_classes_views_and_lang_are_gone(): void
    {
        foreach ([
            'App\\Models\\TransportRequest',
            'App\\Models\\TransportRequestTrip',
            'App\\Models\\TransportRequestAction',
            'App\\Models\\TransportRequestFeedback',
            'App\\Http\\Controllers\\Roles\\Transport\\TransportRequestsController',
        ] as $class) {
            $this->assertFileDoesNotExist(base_path(str_replace(['App\\', '\\'], ['app/', '/'], $class).'.php'), "{$class} must be removed.");
        }

        $this->assertFileDoesNotExist(resource_path('views/roles/transport/requests/index.blade.php'));

        foreach (['ar', 'en'] as $locale) {
            $lang = require resource_path("lang/{$locale}/app.php");
            $this->assertArrayNotHasKey('requests', $lang['roles']['transport'] ?? [], "{$locale}: roles.transport.requests must be removed.");
            $this->assertArrayNotHasKey('transport_requests', $lang['roles']['transport_officer']['actions'] ?? []);
        }

        // The officer dashboard that carried the B card is deleted since 5B (MovementLegacyFleetMasterRetirementTest).
        $this->assertFalse(view()->exists('roles.transport_officer.dashboard'));
    }

    public function test_no_code_references_b_any_more(): void
    {
        $hits = [];
        foreach (['app', 'routes', 'resources/views', 'database/seeders'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')
                    && preg_match('/TransportRequest|transport_request/', file_get_contents($file->getPathname()))) {
                    $hits[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $hits);
    }
}
