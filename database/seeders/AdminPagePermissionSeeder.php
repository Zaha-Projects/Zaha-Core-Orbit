<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive: the permissions that guard the former super-admin-only pages (release plan 10.25).
 * Creates them and grants them to super_admin only; no other role changes. Safe to re-run in production.
 */
class AdminPagePermissionSeeder extends Seeder
{
    public const DEFINITIONS = [
        'settings.manage' => ['access', 'manage', 'إدارة إعدادات الموقع والكاش', 'Manage site settings and caches'],
        'reference_data.manage' => ['access', 'manage', 'إدارة البيانات المرجعية وإعدادات رمضان', 'Manage reference data and Ramadan settings'],
        'admin_reports.view' => ['reports', 'view', 'عرض تقارير الإدارة', 'View admin reports'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::DEFINITIONS as $name => [$module, $action, $nameAr, $nameEn]) {
            Permission::query()->updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => $module, 'action' => $action, 'name_ar' => $nameAr, 'name_en' => $nameEn]
            );
        }

        $superAdmin = Role::query()->where('guard_name', 'web')->where('name', 'super_admin')->first();
        if ($superAdmin) {
            $superAdmin->givePermissionTo(array_keys(self::DEFINITIONS));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
