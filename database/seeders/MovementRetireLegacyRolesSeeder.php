<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Movement Phase 10 (plan §14.2, D3; Revision 19 item 6): retires the three roles the Movement module superseded.
 * Each is deleted with its role–permission links; the permissions themselves stay (their only one, agenda.view, is
 * shared). Refuses, changing nothing, while any user or model still holds one of them. Idempotent: once the roles are
 * gone it does nothing. RolesSeeder no longer defines them, so they are never recreated.
 *
 * Production: `php artisan db:seed --class=MovementRetireLegacyRolesSeeder --force` (docs/movement-deployment-runbook.md).
 */
class MovementRetireLegacyRolesSeeder extends Seeder
{
    public const RETIRED_ROLES = ['transport_officer', 'movement_editor', 'movement_viewer'];

    public function run(): void
    {
        $roles = Role::query()->where('guard_name', 'web')->whereIn('name', self::RETIRED_ROLES)->get();
        if ($roles->isEmpty()) {
            return;
        }

        $tables = config('permission.table_names');
        $holders = DB::table($tables['model_has_roles'])->whereIn('role_id', $roles->modelKeys())
            ->join($tables['roles'].' as r', 'r.id', '=', $tables['model_has_roles'].'.role_id')
            ->selectRaw('r.name, COUNT(*) as holders')->groupBy('r.name')->pluck('holders', 'r.name');
        if ($holders->isNotEmpty()) {
            throw new RuntimeException('Refusing to retire legacy roles that still have holders: '
                .$holders->map(fn ($count, $name) => "{$name} ({$count})")->implode(', ').'. Reassign them first (plan §14.2).');
        }

        DB::transaction(function () use ($roles) {
            foreach ($roles as $role) {
                $role->permissions()->detach();
                $role->delete();
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
