<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = collect(config('aaib.roles'))
            ->map(fn (string $name, string $slug) => Role::updateOrCreate(['slug' => $slug], ['name' => $name]));

        foreach (config('permissions') as $module => $permissions) {
            foreach ($permissions as $name => $details) {
                $permission = Permission::updateOrCreate(
                    ['name' => $name],
                    ['label' => $details['label'], 'module' => $module],
                );

                // Defaults apply only to new permissions, so later changes to a role are kept.
                if ($permission->wasRecentlyCreated) {
                    $permission->roles()->sync($roles->only($details['roles'])->pluck('id'));
                }
            }
        }

        $roles['administrator']->permissions()->sync(Permission::pluck('id'));
    }
}
