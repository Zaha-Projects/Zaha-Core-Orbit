<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MovementDemoSeeder;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Plan Revision 20: the user-guide demo seeder refuses outside local/testing, before touching the database, and no
 * other seeder calls it. DB-free on purpose.
 */
class MovementDemoSeederTest extends TestCase
{
    /** @dataProvider refusedEnvironments */
    public function test_it_refuses_outside_local_and_testing(string $environment): void
    {
        $original = $this->app['env'];
        $this->app['env'] = $environment;
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        try {
            (new MovementDemoSeeder())->run();
            $this->fail('The demo seeder must refuse under APP_ENV='.$environment);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('only when APP_ENV is local or testing', $e->getMessage());
            $this->assertSame(0, $queries, 'The refusal must come before any database access.');
        } finally {
            $this->app['env'] = $original;
        }
    }

    public static function refusedEnvironments(): array
    {
        return [['production'], ['staging']];
    }

    public function test_no_other_seeder_calls_it(): void
    {
        foreach (glob(database_path('seeders/*.php')) as $file) {
            if (basename($file) === 'MovementDemoSeeder.php') {
                continue;
            }
            $this->assertStringNotContainsString('MovementDemoSeeder', (string) file_get_contents($file), basename($file).' must not call the demo seeder.');
        }
        $this->assertTrue(class_exists(DatabaseSeeder::class) && class_exists(rightDatabaseSeeder::class));
    }
}
