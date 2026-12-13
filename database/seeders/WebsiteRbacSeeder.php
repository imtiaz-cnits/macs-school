<?php

namespace Database\Seeders;

use App\Services\AccessControlService;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class WebsiteRbacSeeder extends Seeder
{
    /**
     * Strictly additive, idempotent seeder for `website.*` permissions.
     *
     * Never calls `sync()` on existing roles and never re-attaches permissions
     * that already existed (so live custom revocations are always preserved).
     */
    public function run(): void
    {
        $permissions = array_values(array_filter(
            (array) config('rbac.permissions', []),
            static fn (array $item): bool => str_starts_with(trim((string) ($item['slug'] ?? '')), 'website.')
        ));

        DB::transaction(function () use ($permissions): void {
            /** @var array<string, Role|null> $rolesCache */
            $rolesCache = [];

            foreach ($permissions as $item) {
                $slug = trim((string) ($item['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }

                $existing = Privilege::where('slug', $slug)->first();
                $wasNewlyCreated = $existing === null;

                $privilege = $existing ?? new Privilege();
                $privilege->forceFill([
                    'name'        => (string) $item['name'],
                    'slug'        => $slug,
                    'description' => $item['description'] ?? "{$item['module']} — {$item['submenu']} ({$item['action']})",
                    'module'      => (string) ($item['module'] ?? 'Website Management'),
                    'submenu'     => $item['submenu'] ?? null,
                    'action'      => $item['action'] ?? null,
                    'sort_order'  => (int) ($item['sort_order'] ?? 1400),
                ])->save();

                if (!$wasNewlyCreated) {
                    continue;
                }

                foreach ((array) ($item['default_roles'] ?? []) as $roleSlug) {
                    $roleSlug = trim((string) $roleSlug);
                    if ($roleSlug === '' || $roleSlug === 'super-admin') {
                        continue;
                    }

                    if (!array_key_exists($roleSlug, $rolesCache)) {
                        $rolesCache[$roleSlug] = Role::where('slug', $roleSlug)->first();
                    }

                    $role = $rolesCache[$roleSlug];
                    if ($role !== null) {
                        $role->privileges()->syncWithoutDetaching([$privilege->getKey()]);
                    }
                }
            }
        });

        app(AccessControlService::class)->forgetAllCache();
    }
}
