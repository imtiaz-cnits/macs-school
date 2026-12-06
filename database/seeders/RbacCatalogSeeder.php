<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\AccessControlService;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RbacCatalogSeeder extends Seeder
{
    /**
     * Idempotently seed canonical role tiers, granular permissions catalog,
     * default role-permission presets (non-destructive on re-run), and ensure
     * the protected developer Super Admin holds the `super-admin` role.
     */
    public function run(bool $resetPresets = false): void
    {
        $rolesConfig = config('rbac.roles', []);
        $permissionsConfig = config('rbac.permissions', []);
        $protectedEmail = strtolower(trim((string) config('rbac.protected_super_admin_email', 'imtiaz@macsschool.edu.bd')));

        DB::transaction(function () use ($rolesConfig, $permissionsConfig, $protectedEmail, $resetPresets): void {
            // 1. Upsert canonical roles cleanly using forceFill (Tyro's Role::$fillable only lists name/slug)
            /** @var array<string, Role> $roleModels */
            $roleModels = [];
            foreach ($rolesConfig as $slug => $meta) {
                $role = Role::where('slug', $slug)->first() ?? new Role();
                $role->forceFill([
                    'name'            => (string) $meta['name'],
                    'slug'            => (string) $meta['slug'],
                    'hierarchy_level' => (int) $meta['hierarchy_level'],
                    'is_system'       => (bool) $meta['is_system'],
                    'description'     => $meta['description'] ?? null,
                ])->save();

                $roleModels[$slug] = $role;
            }

            // 2. Upsert the complete granular permission catalog into `privileges`
            /** @var array<string, Privilege> $privilegeModels */
            $privilegeModels = [];
            /** @var array<string, list<int>> $defaultRolePrivIds */
            $defaultRolePrivIds = [];
            foreach (array_keys($rolesConfig) as $roleSlug) {
                if ($roleSlug !== 'super-admin') {
                    $defaultRolePrivIds[$roleSlug] = [];
                }
            }

            foreach ($permissionsConfig as $item) {
                $slug = trim((string) $item['slug']);
                if ($slug === '') {
                    continue;
                }

                $privilege = Privilege::where('slug', $slug)->first() ?? new Privilege();
                $privilege->forceFill([
                    'name'        => (string) $item['name'],
                    'slug'        => $slug,
                    'description' => $item['description'] ?? "{$item['module']} — {$item['submenu']} ({$item['action']})",
                    'module'      => (string) ($item['module'] ?? 'General'),
                    'submenu'     => $item['submenu'] ?? null,
                    'action'      => $item['action'] ?? null,
                    'sort_order'  => (int) ($item['sort_order'] ?? 0),
                ])->save();

                $privilegeModels[$slug] = $privilege;

                foreach ($item['default_roles'] ?? [] as $roleSlug) {
                    if (array_key_exists($roleSlug, $defaultRolePrivIds)) {
                        $defaultRolePrivIds[$roleSlug][] = (int) $privilege->getKey();
                    }
                }
            }

            // 3. Seed default role presets ONLY when role currently has 0 privileges (or $resetPresets === true)
            foreach ($defaultRolePrivIds as $roleSlug => $privIds) {
                if (!isset($roleModels[$roleSlug])) {
                    continue;
                }

                $role = $roleModels[$roleSlug];
                $existingCount = $role->privileges()->count();

                if ($resetPresets || $existingCount === 0) {
                    $role->privileges()->sync(array_values(array_unique($privIds)));
                }
            }

            // 4. Ensure protected default Super Admin holds `super-admin` role if user exists
            if ($protectedEmail !== '' && isset($roleModels['super-admin'])) {
                $protectedUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$protectedEmail])->first();
                if ($protectedUser && !$protectedUser->hasRole('super-admin')) {
                    $protectedUser->roles()->syncWithoutDetaching([$roleModels['super-admin']->getKey()]);
                }
            }
        });

        app(AccessControlService::class)->forgetAllCache();
    }
}
