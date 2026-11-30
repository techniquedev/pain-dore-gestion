<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Permissions et rôles par défaut. Idempotent : peut être relancé. */
final class IdentitySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $now = now('UTC');
            $permissionIds = [];

            foreach (Permissions::all() as $name => $label) {
                $existing = DB::table('permissions')->where('name', $name)->value('id');
                $permissionIds[$name] = $existing ?? Id::toBytes(Id::generate());
                DB::table('permissions')->upsert(
                    [['id' => $permissionIds[$name], 'name' => $name, 'label' => $label, 'created_at' => $now, 'updated_at' => $now]],
                    ['name'], ['label', 'updated_at'],
                );
            }

            foreach (Permissions::defaultRoles() as $code => $role) {
                $roleId = DB::table('roles')->where('code', $code)->value('id') ?? Id::toBytes(Id::generate());
                DB::table('roles')->upsert(
                    [['id' => $roleId, 'code' => $code, 'label' => $role['label'], 'created_at' => $now, 'updated_at' => $now]],
                    ['code'], ['label', 'updated_at'],
                );
                DB::table('role_permission')->where('role_id', $roleId)->delete();
                DB::table('role_permission')->insert(array_map(
                    fn (string $p) => ['role_id' => $roleId, 'permission_id' => $permissionIds[$p]],
                    $role['permissions'],
                ));
            }
        });
    }
}
