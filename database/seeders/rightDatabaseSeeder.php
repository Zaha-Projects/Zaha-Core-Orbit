<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class rightDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            EventReferenceDataSeeder::class,
            CanonicalExecutionNeedTypeSeeder::class,
            RamadanReferenceDataSeeder::class,
            CompleteRolePermissionSeeder::class,
            // After CompleteRolePermissionSeeder so every role (incl. movement_driver) exists.
            MovementPermissionSeeder::class,
            // Movement Phase 10: removes the retired legacy roles if an older seeding left them (a no-op otherwise).
            MovementRetireLegacyRolesSeeder::class,
            MovementReferenceDataSeeder::class,
        ]);
    }
}
