<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserPrivilegeOverride;
use HasinHayder\Tyro\Models\Role;
use HasinHayder\Tyro\Support\TyroCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccessControlService
{
    private const GLOBAL_VERSION_KEY = 'macs:rbac:global_version';

    /**
     * In-request runtime cache keyed by user ID to prevent repeated DB queries.
     *
     * @var array<int, array{
     *     tyro_version: int,
     *     global_version: int,
     *     overrides: array<string, string>,
     *     role_privileges: array<string, true>
     * }>
     */
    protected static array $runtimeUserAccess = [];

    protected static int $runtimeGlobalVersion = 1;

    /**
     * Determine whether the user is authorized for the given granular permission slug.
     *
     * Strict resolution order:
     * 1. Unauthenticated or suspended user -> false
     * 2. Super Admin (holds `super-admin` or is protected developer Super Admin) -> true
     * 3. Seeded `privileges` catalog (production & seeded tests):
     *    a. Explicit per-user `deny` override -> false
     *    b. Explicit per-user `allow` override -> true
     *    c. Any assigned role holding the privilege (or `*`) -> true
     *    d. Otherwise -> false (fail-closed)
     * 4. Unseeded legacy fallback (ONLY when `privileges` table has 0 rows — legacy RefreshDatabase tests)
     */
    public function hasAccess(?User $user, string $permission): bool
    {
        if (!$user || $user->suspended_at !== null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $slug = trim($permission);
        if ($slug === '') {
            return false;
        }

        // User Activity Logs are strictly Super Admin only and never assignable
        if ($this->isSuperAdminOnlyPermission($slug)) {
            return false;
        }

        if ($this->hasSeededCatalog()) {
            $state = $this->resolveUserAccessState($user);

            if (isset($state['overrides'][$slug])) {
                return $state['overrides'][$slug] === UserPrivilegeOverride::EFFECT_ALLOW;
            }

            if (isset($state['role_privileges']['*']) || isset($state['role_privileges'][$slug])) {
                return true;
            }

            return false;
        }

        // Unseeded fallback ONLY when `privileges` table has 0 rows (legacy RefreshDatabase compatibility)
        return $this->evaluateLegacyUnseededFallback($user, $slug);
    }

    /**
     * Determine whether the user holds at least one of the provided permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function hasAnyAccess(?User $user, array $permissions): bool
    {
        if (!$user || $user->suspended_at !== null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        foreach ($permissions as $permission) {
            if (is_string($permission) && $this->hasAccess($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the hierarchy level for a given Role model or role slug.
     */
    public function roleHierarchyLevel(string|Role $role): int
    {
        $slug = $role instanceof Role ? (string) $role->slug : trim($role);
        $configuredLevel = (int) config("rbac.roles.{$slug}.hierarchy_level", 0);

        if ($role instanceof Role) {
            $dbLevel = isset($role->hierarchy_level) ? (int) $role->hierarchy_level : 0;
            if ($configuredLevel > 0) {
                return max($dbLevel, $configuredLevel);
            }

            return $dbLevel > 0 ? $dbLevel : 10;
        }

        if ($configuredLevel > 0) {
            return $configuredLevel;
        }

        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'hierarchy_level')) {
            $dbVal = DB::table('roles')->where('slug', $slug)->value('hierarchy_level');
            if ($dbVal !== null) {
                return (int) $dbVal;
            }
        }

        return 10;
    }

    /**
     * Resolve the highest hierarchy level among all roles assigned to a user.
     */
    public function maxRoleHierarchyLevel(?User $user): int
    {
        if (!$user) {
            return 0;
        }

        if ($user->isProtectedSuperAdmin()) {
            return (int) config('rbac.roles.super-admin.hierarchy_level', 100);
        }

        $roles = $user->relationLoaded('roles')
            ? $user->roles
            : $user->roles()->get();

        if ($roles->isEmpty()) {
            return 0;
        }

        $max = 0;
        foreach ($roles as $role) {
            $level = $this->roleHierarchyLevel($role);
            if ($level > $max) {
                $max = $level;
            }
        }

        return $max;
    }

    /**
     * Whether $actor is permitted to manage (edit/suspend/delete/override) $target user.
     * Enforces strict privilege-escalation prevention and protected Super Admin immunity.
     */
    public function canManageUser(User $actor, User $target): bool
    {
        if ($actor->suspended_at !== null) {
            return false;
        }

        if ($target->isProtectedSuperAdmin()) {
            return false;
        }

        if ((int) $actor->getKey() === (int) $target->getKey()) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $this->maxRoleHierarchyLevel($actor) > $this->maxRoleHierarchyLevel($target);
    }

    /**
     * Whether $actor is permitted to assign the given role to a user.
     * Prevents non-Super-Admins from assigning `super-admin` or any role >= their own tier.
     */
    public function canAssignRole(User $actor, string|Role $role): bool
    {
        if ($actor->suspended_at !== null) {
            return false;
        }

        $slug = $role instanceof Role ? (string) $role->slug : trim($role);
        if ($slug === '') {
            return false;
        }

        if ($slug === 'super-admin') {
            return $actor->isSuperAdmin();
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $this->maxRoleHierarchyLevel($actor) > $this->roleHierarchyLevel($role);
    }

    /**
     * Whether $actor is permitted to grant a specific privilege to a role or user override.
     * Non-Super-Admins may only grant privileges they personally hold.
     */
    public function canGrantPrivilege(User $actor, string $privilegeSlug): bool
    {
        if ($actor->suspended_at !== null) {
            return false;
        }

        $slug = trim($privilegeSlug);
        if ($slug === '' || $this->isSuperAdminOnlyPermission($slug)) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $this->hasAccess($actor, $slug);
    }

    /**
     * Return sorted unique list of all effective permission slugs for the given user.
     *
     * @return list<string>
     */
    public function effectivePermissions(User $user): array
    {
        if ($user->suspended_at !== null) {
            return [];
        }

        if ($user->isSuperAdmin()) {
            if ($this->hasSeededCatalog()) {
                $slugs = DB::table('privileges')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->pluck('slug')
                    ->map(static fn ($s): string => (string) $s)
                    ->all();

                return array_values(array_unique($slugs));
            }

            return array_values(array_map(
                static fn (array $item): string => (string) $item['slug'],
                config('rbac.permissions', [])
            ));
        }

        if (!$this->hasSeededCatalog()) {
            $all = array_map(
                static fn (array $item): string => (string) $item['slug'],
                config('rbac.permissions', [])
            );

            return array_values(array_filter(
                $all,
                fn (string $slug): bool => $this->evaluateLegacyUnseededFallback($user, $slug)
            ));
        }

        $state = $this->resolveUserAccessState($user);
        $effective = array_keys($state['role_privileges']);

        // Remove wildcard marker if present and expand to full catalog
        if (in_array('*', $effective, true)) {
            $effective = DB::table('privileges')->pluck('slug')->map(static fn ($s): string => (string) $s)->all();
        }

        $effectiveMap = array_fill_keys($effective, true);

        foreach ($state['overrides'] as $slug => $effect) {
            if ($this->isSuperAdminOnlyPermission($slug)) {
                unset($effectiveMap[$slug]);
                continue;
            }

            if ($effect === UserPrivilegeOverride::EFFECT_DENY) {
                unset($effectiveMap[$slug]);
            } elseif ($effect === UserPrivilegeOverride::EFFECT_ALLOW) {
                $effectiveMap[$slug] = true;
            }
        }

        $result = array_keys($effectiveMap);
        sort($result);

        return $result;
    }

    /**
     * Invalidate RBAC & Tyro cached access state for a single user.
     */
    public function forgetUserCache(User|int $user): void
    {
        $userId = $user instanceof User ? (int) $user->getKey() : (int) $user;
        if ($userId <= 0) {
            return;
        }

        unset(self::$runtimeUserAccess[$userId]);
        Cache::forget($this->userCacheKey($userId));
        TyroCache::forgetUser($userId);
    }

    /**
     * Invalidate all RBAC & Tyro caches across all users (e.g. after role matrix update or seeding).
     */
    public function forgetAllCache(): void
    {
        self::$runtimeUserAccess = [];
        self::$runtimeGlobalVersion++;

        $nextVersion = ((int) Cache::get(self::GLOBAL_VERSION_KEY, 1)) + 1;
        Cache::forever(self::GLOBAL_VERSION_KEY, $nextVersion);

        if (Schema::hasTable(config('tyro.tables.pivot', 'user_roles'))) {
            TyroCache::forgetAllUsersWithRoles();
        }
    }

    /**
     * Check whether the `privileges` catalog table has at least one seeded record.
     */
    public function hasSeededCatalog(): bool
    {
        if (!Schema::hasTable('privileges')) {
            return false;
        }

        return DB::table('privileges')->exists();
    }

    /**
     * Resolve and cache a user's per-user overrides and role-inherited privileges.
     *
     * @return array{
     *     tyro_version: int,
     *     global_version: int,
     *     overrides: array<string, string>,
     *     role_privileges: array<string, true>
     * }
     */
    protected function resolveUserAccessState(User $user): array
    {
        $userId = (int) $user->getKey();
        $tyroVersion = TyroCache::runtimeVersion($userId);
        $globalVersion = $this->currentGlobalVersion();

        if (
            isset(self::$runtimeUserAccess[$userId])
            && self::$runtimeUserAccess[$userId]['tyro_version'] === $tyroVersion
            && self::$runtimeUserAccess[$userId]['global_version'] === $globalVersion
        ) {
            return self::$runtimeUserAccess[$userId];
        }

        $cacheKey = $this->userCacheKey($userId, $globalVersion);

        $data = Cache::remember($cacheKey, 300, function () use ($userId): array {
            $rolePivot = config('tyro.tables.pivot', 'user_roles');
            $rolePrivPivot = config('tyro.tables.role_privilege', 'privilege_role');
            $privTable = config('tyro.tables.privileges', 'privileges');

            $roleSlugs = DB::table($rolePivot)
                ->join($rolePrivPivot, "{$rolePivot}.role_id", '=', "{$rolePrivPivot}.role_id")
                ->join($privTable, "{$rolePrivPivot}.privilege_id", '=', "{$privTable}.id")
                ->where("{$rolePivot}.user_id", $userId)
                ->pluck("{$privTable}.slug")
                ->filter()
                ->map(static fn ($s): string => (string) $s)
                ->all();

            $rolePrivileges = [];
            foreach ($roleSlugs as $slug) {
                $rolePrivileges[$slug] = true;
            }

            $overrides = [];
            if (Schema::hasTable('user_privilege_overrides')) {
                $overrideRows = DB::table('user_privilege_overrides')
                    ->join($privTable, 'user_privilege_overrides.privilege_id', '=', "{$privTable}.id")
                    ->where('user_privilege_overrides.user_id', $userId)
                    ->select("{$privTable}.slug", 'user_privilege_overrides.effect')
                    ->get();

                foreach ($overrideRows as $row) {
                    $overrides[(string) $row->slug] = (string) $row->effect;
                }
            }

            return [
                'overrides'       => $overrides,
                'role_privileges' => $rolePrivileges,
            ];
        });

        $state = [
            'tyro_version'    => $tyroVersion,
            'global_version'  => $globalVersion,
            'overrides'       => $data['overrides'],
            'role_privileges' => $data['role_privileges'],
        ];

        self::$runtimeUserAccess[$userId] = $state;

        return $state;
    }

    protected function evaluateLegacyUnseededFallback(User $user, string $permission): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('editor')) {
            return in_array($permission, config('rbac.legacy_editor_permissions', []), true);
        }

        return false;
    }

    protected function isSuperAdminOnlyPermission(string $slug): bool
    {
        $normalized = strtolower($slug);

        return str_starts_with($normalized, 'activity_logs')
            || str_starts_with($normalized, 'admin.activity_logs')
            || str_starts_with($normalized, 'audit_logs');
    }

    protected function currentGlobalVersion(): int
    {
        $stored = (int) Cache::get(self::GLOBAL_VERSION_KEY, 1);

        return max($stored, self::$runtimeGlobalVersion);
    }

    protected function userCacheKey(int $userId, ?int $globalVersion = null): string
    {
        $ver = $globalVersion ?? $this->currentGlobalVersion();

        return "macs:rbac:v{$ver}:user:{$userId}";
    }
}
