<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceSessionSecurity;
use App\Models\User;
use App\Models\UserPrivilegeOverride;
use App\Services\AccessControlService;
use App\Services\ActivityLogger;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use HasinHayder\Tyro\Support\TyroCache;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserAccessController extends Controller
{
    public function __construct(
        protected AccessControlService $accessControl
    ) {
    }

    /**
     * Users Management Directory (MACS-styled UI + JSON endpoint).
     */
    public function usersIndex(Request $request): View|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $baseVisibleQuery = $this->applyVisibleUsersScope(User::query(), $actor);

        $query = (clone $baseVisibleQuery)
            ->with(['roles', 'teacherProfile'])
            ->withCount('privilegeOverrides');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $requestedRole = (string) $request->input('role', 'all');
        if ($request->filled('role') && $requestedRole !== 'all') {
            $roleSlug = trim($requestedRole);
            if ($roleSlug === '__none__') {
                $query->whereDoesntHave('roles');
            } else {
                $query->whereHas('roles', fn ($rq) => $rq->where('slug', $roleSlug));
            }
        }

        $status = (string) $request->input('status', 'all');
        if ($status === 'active') {
            $query->whereNull('suspended_at');
        } elseif ($status === 'suspended') {
            $query->whereNotNull('suspended_at');
        }

        $users = $query->orderBy('id', 'asc')->paginate(15)->withQueryString();

        $allRolesQuery = Role::orderByDesc('hierarchy_level')->orderBy('id');
        if (!$actor->isSuperAdmin()) {
            $allRolesQuery->where('slug', '!=', 'super-admin');
        }
        $allRoles = $allRolesQuery->get();

        $assignableRoles = $allRoles
            ->filter(fn (Role $role): bool => $this->accessControl->canAssignRole($actor, $role))
            ->values();

        $canCreateUsers = $actor->hasAccess('admin.users.manage') && $assignableRoles->isNotEmpty();
        $canManageUsers = $actor->hasAccess('admin.users.manage');
        $canSuspendUsers = $actor->hasAccess('admin.users.suspend');
        $canDeleteUsers = $actor->hasAccess('admin.users.delete');

        $users->getCollection()->transform(function (User $u) use ($actor, $canManageUsers, $canSuspendUsers, $canDeleteUsers): User {
            $canManageTarget = $this->accessControl->canManageUser($actor, $u);
            $u->setAttribute('is_protected_super', $u->isProtectedSuperAdmin());
            $u->setAttribute('primary_role', $u->roles->sortByDesc(fn (Role $r) => $this->accessControl->roleHierarchyLevel($r))->first());
            $u->setAttribute('can_edit_target', $canManageUsers && $canManageTarget);
            $u->setAttribute('can_override_target', $canManageUsers && $canManageTarget && !$u->isSuperAdmin());
            $u->setAttribute('can_suspend_target', $canSuspendUsers && $canManageTarget);
            $u->setAttribute('can_delete_target', $canDeleteUsers && $canManageTarget);

            return $u;
        });

        $stats = [
            'total'     => (clone $baseVisibleQuery)->count(),
            'active'    => (clone $baseVisibleQuery)->whereNull('suspended_at')->count(),
            'suspended' => (clone $baseVisibleQuery)->whereNotNull('suspended_at')->count(),
            'overrides' => (clone $baseVisibleQuery)->whereHas('privilegeOverrides')->count(),
        ];

        $viewRoleFilter = (!$actor->isSuperAdmin() && trim($requestedRole) === 'super-admin')
            ? 'all'
            : $requestedRole;

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'           => 'success',
                'users'            => $users,
                'assignable_roles' => $assignableRoles,
                'stats'            => $stats,
            ]);
        }

        return view('pages.admin.users.index', [
            'users'           => $users,
            'allRoles'        => $allRoles,
            'assignableRoles' => $assignableRoles,
            'stats'           => $stats,
            'canCreateUsers'  => $canCreateUsers,
            'filters'         => [
                'search' => (string) $request->input('search', ''),
                'role'   => $viewRoleFilter,
                'status' => $status,
            ],
        ]);
    }

    /**
     * Create a new user with strict role-assignment hierarchy checks.
     */
    public function userStore(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'role_id'  => ['nullable', 'integer', 'exists:roles,id'],
            'roles'    => ['nullable', 'array'],
            'roles.*'  => ['integer', 'exists:roles,id'],
        ]);

        $requestedRoleIds = $this->extractRequestedRoleIds($validated);
        if (empty($requestedRoleIds)) {
            return $this->errorResponse($request, 'Please select at least one role for the new user.', 422);
        }

        $roles = Role::whereIn('id', $requestedRoleIds)->get();
        foreach ($roles as $role) {
            if (!$this->accessControl->canAssignRole($actor, $role)) {
                return $this->errorResponse(
                    $request,
                    "You are not authorized to assign the '{$role->name}' role.",
                    403
                );
            }
        }

        $user = DB::transaction(function () use ($validated, $requestedRoleIds): User {
            $created = User::create([
                'name'     => trim((string) $validated['name']),
                'email'    => strtolower(trim((string) $validated['email'])),
                'password' => Hash::make((string) $validated['password']),
            ]);

            $created->roles()->sync($requestedRoleIds);

            return $created;
        });

        $this->accessControl->forgetUserCache($user);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => "User '{$user->name}' created successfully.",
                'user'    => $user->load('roles'),
            ], 201);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', "User '{$user->name}' created successfully.");
    }

    /**
     * Update an existing user with strict hierarchy & protected Super Admin guards.
     */
    public function userUpdate(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with('roles')->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target)) {
            return $this->errorResponse(
                $request,
                'You are not authorized to modify this user account.',
                403
            );
        }

        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'role_id'  => ['nullable', 'integer', 'exists:roles,id'],
            'roles'    => ['nullable', 'array'],
            'roles.*'  => ['integer', 'exists:roles,id'],
        ]);

        $hasRoleInput = array_key_exists('role_id', $validated) || array_key_exists('roles', $validated);
        $requestedRoleIds = $this->extractRequestedRoleIds($validated);

        if ($hasRoleInput) {
            if (empty($requestedRoleIds)) {
                return $this->errorResponse($request, 'A user must retain at least one assigned role.', 422);
            }

            $roles = Role::whereIn('id', $requestedRoleIds)->get();
            foreach ($roles as $role) {
                if (!$this->accessControl->canAssignRole($actor, $role)) {
                    return $this->errorResponse(
                        $request,
                        "You are not authorized to assign the '{$role->name}' role.",
                        403
                    );
                }
            }
        }

        try {
            DB::transaction(function () use ($target, $validated, $hasRoleInput, $requestedRoleIds): void {
                $target->name = trim((string) $validated['name']);
                $target->email = strtolower(trim((string) $validated['email']));
                if (!empty($validated['password'])) {
                    $target->password = Hash::make((string) $validated['password']);
                }
                $target->save();

                if ($hasRoleInput) {
                    $target->syncRoles($requestedRoleIds);
                }
            });
        } catch (AuthorizationException $e) {
            return $this->errorResponse($request, $e->getMessage(), 403);
        }

        $this->accessControl->forgetUserCache($target);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => "User '{$target->name}' updated successfully.",
                'user'    => $target->fresh('roles'),
            ], 200);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', "User '{$target->name}' updated successfully.");
    }

    /**
     * Suspend a manageable user account.
     */
    public function userSuspend(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with('roles')->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target)) {
            return $this->errorResponse($request, 'You are not authorized to suspend this user account.', 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = $validated['reason'] ?? 'Suspended by administrator.';

        try {
            $target->suspend($reason);
        } catch (AuthorizationException $e) {
            return $this->errorResponse($request, $e->getMessage(), 403);
        }

        $this->accessControl->forgetUserCache($target);

        app(ActivityLogger::class)->logAction(
            'action.user_suspended',
            'RBAC',
            "Suspended user {$target->name} ({$target->email})",
            $target,
            ['status' => 'Active'],
            ['status' => 'Suspended', 'reason' => $reason],
            ['status', 'reason'],
            $actor
        );

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => "User '{$target->name}' has been suspended.",
            ]);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', "User '{$target->name}' has been suspended.");
    }

    /**
     * Unsuspend a manageable user account.
     */
    public function userUnsuspend(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with('roles')->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target)) {
            return $this->errorResponse($request, 'You are not authorized to unsuspend this user account.', 403);
        }

        $target->unsuspend();
        $this->accessControl->forgetUserCache($target);

        app(ActivityLogger::class)->logAction(
            'action.user_unsuspended',
            'RBAC',
            "Reactivated user {$target->name} ({$target->email})",
            $target,
            ['status' => 'Suspended'],
            ['status' => 'Active'],
            ['status'],
            $actor
        );

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => "User '{$target->name}' has been reactivated.",
            ]);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', "User '{$target->name}' has been reactivated.");
    }

    /**
     * Delete a lower-tier user account (protected Super Admin always immune).
     */
    public function userDestroy(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with('roles')->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target)) {
            return $this->errorResponse($request, 'You are not authorized to delete this user account.', 403);
        }

        $name = $target->name;

        try {
            $target->delete();
        } catch (AuthorizationException $e) {
            return $this->errorResponse($request, $e->getMessage(), 403);
        }

        $this->accessControl->forgetUserCache($id);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => "User '{$name}' deleted successfully.",
            ]);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', "User '{$name}' deleted successfully.");
    }

    /**
     * Reset 2FA for a manageable lower-tier user.
     */
    public function userReset2FA(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with('roles')->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target)) {
            return $this->errorResponse($request, 'You are not authorized to reset 2FA for this user.', 403);
        }

        $target->forceFill([
            'two_factor_secret'         => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at'   => null,
        ])->save();

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'success' => true, 'message' => '2FA reset successfully.']);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', 'Two-factor authentication reset successfully.');
    }

    /**
     * Delete profile photo for a manageable lower-tier user.
     */
    public function userDeletePhoto(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with('roles')->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target)) {
            return $this->errorResponse($request, 'You are not authorized to modify this user profile photo.', 403);
        }

        $target->forceFill(['profile_photo_path' => null])->save();

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'success' => true, 'message' => 'Profile photo removed.']);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', 'User profile photo removed.');
    }

    /**
     * Load a manageable user's full Menu -> Submenu -> Feature permission override matrix.
     */
    public function userOverridesShow(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with(['roles.privileges', 'privilegeOverrides'])->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target) || $target->isSuperAdmin()) {
            return $this->errorResponse(
                $request,
                'You are not authorized to manage permission overrides for this user.',
                403
            );
        }

        $rolePrivSlugs = $target->roles
            ->flatMap(fn (Role $r) => $r->privileges)
            ->pluck('slug')
            ->unique()
            ->flip()
            ->all();

        $existingOverrides = $target->privilegeOverrides
            ->pluck('effect', 'privilege_id')
            ->all();

        $privileges = Privilege::orderBy('sort_order')->orderBy('id')->get();
        $grouped = [];

        foreach ($privileges as $priv) {
            $module = (string) ($priv->module ?: 'General');
            $submenu = (string) ($priv->submenu ?: 'General');
            $inherited = isset($rolePrivSlugs[$priv->slug]);
            $effect = $existingOverrides[$priv->id] ?? 'inherit';
            $canGrant = $this->accessControl->canGrantPrivilege($actor, (string) $priv->slug);

            $grouped[$module][$submenu][] = [
                'id'                  => (int) $priv->id,
                'slug'                => (string) $priv->slug,
                'name'                => (string) $priv->name,
                'action'              => (string) ($priv->action ?? ''),
                'inherited_from_role' => $inherited,
                'effect'              => $effect,
                'can_grant'           => $canGrant,
            ];
        }

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'user'    => [
                'id'    => $target->id,
                'name'  => $target->name,
                'email' => $target->email,
                'roles' => $target->roles->pluck('name')->values()->all(),
            ],
            'modules' => $grouped,
        ]);
    }

    /**
     * Save per-user Allow / Deny / Inherit permission overrides atomically.
     */
    public function userOverridesUpdate(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::with(['roles', 'privilegeOverrides'])->findOrFail($id);

        if ($this->isTargetHiddenFromActor($actor, $target) || !$this->accessControl->canManageUser($actor, $target) || $target->isSuperAdmin()) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'You are not authorized to modify permission overrides for this user.',
            ], 403);
        }

        $validated = $request->validate([
            'overrides'   => ['required', 'array'],
            'overrides.*' => ['required', 'string', 'in:inherit,allow,deny'],
        ]);

        $submitted = $validated['overrides'];
        $existingByPrivId = $target->privilegeOverrides->pluck('effect', 'privilege_id')->all();

        $allPrivileges = Privilege::whereIn('id', array_map('intval', array_keys($submitted)))
            ->get()
            ->keyBy('id');

        foreach ($submitted as $rawPrivId => $effect) {
            $privId = (int) $rawPrivId;
            /** @var Privilege|null $priv */
            $priv = $allPrivileges->get($privId);
            if (!$priv) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => "Invalid privilege ID {$privId}.",
                ], 422);
            }

            $previousEffect = $existingByPrivId[$privId] ?? 'inherit';
            if ($effect !== $previousEffect && !$this->accessControl->canGrantPrivilege($actor, (string) $priv->slug)) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => "You cannot grant or modify permission '{$priv->slug}' because you do not hold it.",
                ], 403);
            }
        }

        $oldOverrideMap = [];
        $newOverrideMap = [];
        $changedSlugs = [];

        foreach ($submitted as $rawPrivId => $effect) {
            $privId = (int) $rawPrivId;
            $priv = $allPrivileges->get($privId);
            $slug = (string) ($priv?->slug ?? "privilege_{$privId}");
            $prevEffect = (string) ($existingByPrivId[$privId] ?? 'inherit');
            if ($prevEffect !== $effect) {
                $oldOverrideMap[$slug] = $prevEffect;
                $newOverrideMap[$slug] = $effect;
                $changedSlugs[] = $slug;
            }
        }

        $counts = DB::transaction(function () use ($target, $actor, $submitted): array {
            $allows = 0;
            $denies = 0;

            foreach ($submitted as $rawPrivId => $effect) {
                $privId = (int) $rawPrivId;

                if ($effect === 'inherit') {
                    UserPrivilegeOverride::where('user_id', $target->id)
                        ->where('privilege_id', $privId)
                        ->delete();
                } else {
                    UserPrivilegeOverride::updateOrCreate(
                        [
                            'user_id'      => $target->id,
                            'privilege_id' => $privId,
                        ],
                        [
                            'effect'     => $effect,
                            'granted_by' => $actor->id,
                        ]
                    );

                    if ($effect === UserPrivilegeOverride::EFFECT_ALLOW) {
                        $allows++;
                    } else {
                        $denies++;
                    }
                }
            }

            return ['allow' => $allows, 'deny' => $denies];
        });

        $this->accessControl->forgetUserCache($target);

        if (!empty($changedSlugs)) {
            app(ActivityLogger::class)->logAction(
                'action.user_overrides_updated',
                'RBAC',
                "Updated manual permission overrides for {$target->name} ({$counts['allow']} Allow, {$counts['deny']} Deny)",
                $target,
                $oldOverrideMap,
                $newOverrideMap,
                $changedSlugs,
                $actor
            );
        }

        return response()->json([
            'status'          => 'success',
            'success'         => true,
            'message'         => "Saved overrides for '{$target->name}' ({$counts['allow']} Allow, {$counts['deny']} Deny).",
            'overrides_count' => $counts['allow'] + $counts['deny'],
        ]);
    }

    /**
     * Roles & Manual Menu -> Submenu -> Feature Permission Matrix Console.
     */
    public function rolesIndex(Request $request): View|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $rolesQuery = Role::with('privileges:id,slug')
            ->withCount(['users' => function (Builder $q) use ($actor): void {
                $this->applyVisibleUsersScope($q, $actor);
            }])
            ->orderByDesc('hierarchy_level')
            ->orderBy('id');

        if (!$actor->isSuperAdmin()) {
            $rolesQuery->where('slug', '!=', 'super-admin');
        }

        $roles = $rolesQuery->get();

        // Keep canonical 5 tiers prominent, followed by any legacy roles that have assigned users
        $canonicalSlugs = array_keys(config('rbac.roles', []));
        $displayRoles = $roles->filter(function (Role $role) use ($canonicalSlugs): bool {
            return in_array((string) $role->slug, $canonicalSlugs, true) || (int) $role->users_count > 0;
        })->values();

        $actorMaxLevel = $this->accessControl->maxRoleHierarchyLevel($actor);
        $canManageRoles = $actor->hasAccess('admin.roles.manage');

        $rolesPayload = $displayRoles->map(function (Role $role) use ($actor, $actorMaxLevel, $canManageRoles): array {
            $level = $this->accessControl->roleHierarchyLevel($role);
            $isSuper = (string) $role->slug === 'super-admin';
            $canEdit = $canManageRoles && !$isSuper && ($actor->isSuperAdmin() || $actorMaxLevel > $level);

            return [
                'id'              => (int) $role->id,
                'name'            => (string) $role->name,
                'slug'            => (string) $role->slug,
                'hierarchy_level' => $level,
                'is_system'       => (bool) ($role->is_system ?? false),
                'is_super_admin'  => $isSuper,
                'description'     => (string) ($role->description ?? ''),
                'users_count'     => (int) $role->users_count,
                'can_edit'        => $canEdit,
                'privilege_ids'   => $role->privileges->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
            ];
        })->values()->all();

        $privileges = Privilege::orderBy('sort_order')->orderBy('id')->get();
        $modules = [];
        foreach ($privileges as $priv) {
            $moduleName = (string) ($priv->module ?: 'General');
            $submenuName = (string) ($priv->submenu ?: 'General');

            $modules[$moduleName][$submenuName][] = [
                'id'              => (int) $priv->id,
                'slug'            => (string) $priv->slug,
                'name'            => (string) $priv->name,
                'action'          => (string) ($priv->action ?? ''),
                'actor_can_grant' => $this->accessControl->canGrantPrivilege($actor, (string) $priv->slug),
            ];
        }

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'roles'   => $rolesPayload,
                'modules' => $modules,
            ]);
        }

        return view('pages.admin.roles.matrix', [
            'rolesPayload'     => $rolesPayload,
            'modulesPayload'   => $modules,
            'totalPermissions' => $privileges->count(),
            'canManageRoles'   => $canManageRoles,
            'actorIsSuper'     => $actor->isSuperAdmin(),
        ]);
    }

    /**
     * Save manual permission checkboxes for a role atomically with strict privilege-escalation guards.
     */
    public function rolePermissionsUpdate(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $role = Role::with('privileges:id,slug')->findOrFail($id);

        if ((string) $role->slug === 'super-admin') {
            return $this->errorResponse(
                $request,
                'Super Admin holds unrestricted system authority and cannot be modified.',
                403
            );
        }

        $actorLevel = $this->accessControl->maxRoleHierarchyLevel($actor);
        $roleLevel = $this->accessControl->roleHierarchyLevel($role);

        if (!$actor->isSuperAdmin() && $actorLevel <= $roleLevel) {
            return $this->errorResponse(
                $request,
                "You cannot modify permissions for the '{$role->name}' role.",
                403
            );
        }

        $validated = $request->validate([
            'privilege_ids'   => ['nullable', 'array'],
            'privilege_ids.*' => ['integer', 'exists:privileges,id'],
        ]);

        $submittedIds = array_values(array_unique(array_map('intval', $validated['privilege_ids'] ?? [])));
        $existingIds = $role->privileges->pluck('id')->map(static fn ($pid): int => (int) $pid)->values()->all();

        $addedIds = array_values(array_diff($submittedIds, $existingIds));
        $removedIds = array_values(array_diff($existingIds, $submittedIds));
        $changedIds = array_values(array_unique(array_merge($addedIds, $removedIds)));

        if (!empty($changedIds)) {
            $changedPrivileges = Privilege::whereIn('id', $changedIds)->get();
            foreach ($changedPrivileges as $priv) {
                if (!$this->accessControl->canGrantPrivilege($actor, (string) $priv->slug)) {
                    return $this->errorResponse(
                        $request,
                        "You cannot grant or revoke '{$priv->slug}' because you do not hold that permission.",
                        403
                    );
                }
            }
        }

        $oldSlugs = $role->privileges->pluck('slug')->map(static fn ($s): string => (string) $s)->sort()->values()->all();

        DB::transaction(function () use ($role, $submittedIds): void {
            $role->privileges()->sync($submittedIds);
        });

        TyroCache::forgetUsersByRole($role);
        $this->accessControl->forgetAllCache();

        $newSlugs = Privilege::whereIn('id', $submittedIds)->pluck('slug')->map(static fn ($s): string => (string) $s)->sort()->values()->all();
        $addedSlugs = array_values(array_diff($newSlugs, $oldSlugs));
        $removedSlugs = array_values(array_diff($oldSlugs, $newSlugs));

        if (!empty($addedSlugs) || !empty($removedSlugs)) {
            app(ActivityLogger::class)->logAction(
                'action.role_permissions_updated',
                'RBAC',
                "Updated permissions matrix for role '{$role->name}' (+" . count($addedSlugs) . ' / -' . count($removedSlugs) . ')',
                $role,
                ['permissions' => $oldSlugs],
                [
                    'permissions' => $newSlugs,
                    'added'       => $addedSlugs,
                    'removed'     => $removedSlugs,
                ],
                array_values(array_unique(array_merge($addedSlugs, $removedSlugs))),
                $actor
            );
        }

        $count = count($submittedIds);
        $msg = "Updated '{$role->name}' permissions ({$count} active permission(s)). Changes are live immediately.";

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'        => 'success',
                'success'       => true,
                'message'       => $msg,
                'role_id'       => (int) $role->id,
                'privilege_ids' => $submittedIds,
                'count'         => $count,
            ]);
        }

        return redirect()->route('tyro-dashboard.roles.index')->with('success', $msg);
    }

    /**
     * Redirect legacy Tyro role/privilege pages safely to our MACS Roles Matrix.
     * Blocks non-Super-Admin direct URL probes targeting the `super-admin` role ID with 403.
     */
    public function redirectToRolesMatrix(Request $request, ?string $id = null): JsonResponse|RedirectResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        if ($id !== null && is_numeric($id) && $actor && !$actor->isSuperAdmin()) {
            $role = Role::find((int) $id);
            if ($role && (string) $role->slug === 'super-admin') {
                return $this->errorResponse($request, 'You are not authorized to access this role.', 403);
            }
        }

        return redirect()->route('tyro-dashboard.roles.index');
    }

    /**
     * Redirect legacy Tyro user create/edit/show pages safely to our MACS Users directory.
     * Blocks non-Super-Admin direct URL probes targeting any Super Admin account with 403.
     */
    public function redirectToUsersIndex(Request $request, ?string $id = null): JsonResponse|RedirectResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        if ($id !== null && is_numeric($id) && $actor && !$actor->isSuperAdmin()) {
            $target = User::with('roles')->find((int) $id);
            if ($target && $this->isTargetHiddenFromActor($actor, $target)) {
                return $this->errorResponse($request, 'You are not authorized to access this user account.', 403);
            }
        }

        return redirect()->route('tyro-dashboard.users.index');
    }

    /**
     * Block unsafe legacy Tyro mutation endpoints cleanly with 403.
     */
    public function blockLegacyMutation(Request $request): JsonResponse
    {
        abort(403, 'Direct modification via legacy endpoint is disabled. Use the MACS Access Control interface.');
    }

    /**
     * Super-Admin-only user impersonation (`POST /admin/users/{id}/login-as`).
     * Blocks self-impersonation, suspended targets, and any Super Admin / protected developer account.
     */
    public function loginAs(Request $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        if (!$actor || !$actor->isSuperAdmin() || $actor->suspended_at !== null) {
            return $this->errorResponse($request, 'Only an active Super Admin may impersonate users.', 403);
        }

        $target = User::with('roles')->findOrFail($id);

        if ((int) $actor->id === (int) $target->id) {
            return $this->errorResponse($request, 'You cannot impersonate your own account.', 403);
        }

        if ($target->isSuperAdmin() || $target->isProtectedSuperAdmin()) {
            return $this->errorResponse($request, 'Super Admin accounts cannot be impersonated.', 403);
        }

        if ($target->suspended_at !== null) {
            return $this->errorResponse($request, 'Suspended user accounts cannot be impersonated.', 403);
        }

        $impersonatorId = (int) $actor->id;

        ActivityLogger::withoutLogging(static function () use ($target): void {
            Auth::guard('web')->login($target, false);
        });

        $nowTs = now()->timestamp;
        $request->session()->put([
            'impersonator_id'                               => $impersonatorId,
            EnforceSessionSecurity::SESSION_STARTED_KEY     => $nowTs,
            EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY => $nowTs,
        ]);

        app(ActivityLogger::class)->logAction(
            'auth.impersonation_started',
            'Auth',
            "Super Admin {$actor->name} started impersonating {$target->name} ({$target->email})",
            $target,
            null,
            [
                'target_user_id' => (int) $target->id,
                'target_email'   => (string) $target->email,
                'target_roles'   => $target->roles->pluck('name')->values()->all(),
            ],
            ['impersonated_user'],
            $actor
        );

        $msg = "You are now logged in as {$target->name}.";
        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => $msg,
            ]);
        }

        return redirect()->route('tyro-dashboard.index')->with('success', $msg);
    }

    /**
     * Exit active impersonation session and return to the original Super Admin account.
     * Rejects requests with 403 whenever no valid impersonation session is active.
     */
    public function leaveImpersonation(Request $request): JsonResponse|RedirectResponse
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        if (empty($impersonatorId) || !is_numeric($impersonatorId)) {
            return $this->errorResponse($request, 'No active impersonation session found.', 403);
        }

        $originalUser = User::with('roles')->find((int) $impersonatorId);
        if (!$originalUser || !$originalUser->isSuperAdmin() || $originalUser->suspended_at !== null) {
            $request->session()->forget('impersonator_id');

            return $this->errorResponse($request, 'Original Super Admin session could not be verified.', 403);
        }

        $impersonatedUser = $request->user() instanceof User ? $request->user() : null;

        $request->session()->forget('impersonator_id');
        ActivityLogger::withoutLogging(static function () use ($originalUser): void {
            Auth::guard('web')->login($originalUser, false);
        });

        $nowTs = now()->timestamp;
        $request->session()->put([
            EnforceSessionSecurity::SESSION_STARTED_KEY     => $nowTs,
            EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY => $nowTs,
        ]);

        app(ActivityLogger::class)->logAction(
            'auth.impersonation_stopped',
            'Auth',
            "Super Admin {$originalUser->name} exited impersonation" . ($impersonatedUser ? " of {$impersonatedUser->name} ({$impersonatedUser->email})" : ''),
            $impersonatedUser,
            null,
            $impersonatedUser ? [
                'impersonated_user_id' => (int) $impersonatedUser->id,
                'impersonated_email'   => (string) $impersonatedUser->email,
            ] : null,
            ['impersonation_ended'],
            $originalUser
        );

        $msg = 'You have stopped impersonating and returned to your Super Admin account.';
        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'success' => true,
                'message' => $msg,
            ]);
        }

        return redirect()->route('tyro-dashboard.users.index')->with('success', $msg);
    }

    /**
     * Permanently block all legacy Tyro audit log deletion/flush requests for EVERY role (including Super Admin).
     */
    public function blockAuditDeletion(Request $request): JsonResponse
    {
        abort(403, 'Audit logs are immutable and cannot be deleted.');
    }

    /**
     * Explicitly block public registration when disabled.
     */
    public function registrationDisabled(Request $request): JsonResponse
    {
        abort(403, 'Public registration is disabled.');
    }

    /**
     * Enforce Super Admin visibility isolation on every user listing, search, and KPI count query.
     * Super Admin sees every account; all non-Super-Admin actors never see any Super Admin account.
     */
    private function applyVisibleUsersScope(Builder $query, User $actor): Builder
    {
        if ($actor->isSuperAdmin()) {
            return $query;
        }

        $query->whereDoesntHave('roles', static function (Builder $roleQuery): void {
            $roleQuery->where('slug', 'super-admin');
        });

        $protectedEmail = strtolower(trim((string) config('rbac.protected_super_admin_email', 'imtiaz@macsschool.edu.bd')));
        if ($protectedEmail !== '') {
            $query->where(static function (Builder $emailQuery) use ($protectedEmail): void {
                $emailQuery->whereNull('email')
                    ->orWhereRaw('LOWER(email) != ?', [$protectedEmail]);
            });
        }

        return $query;
    }

    /**
     * Whether a target user account must remain strictly hidden/inaccessible to the current actor.
     */
    private function isTargetHiddenFromActor(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return false;
        }

        return $target->isSuperAdmin()
            || $target->isProtectedSuperAdmin()
            || $target->hasRole('super-admin');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<int>
     */
    protected function extractRequestedRoleIds(array $validated): array
    {
        $ids = [];
        if (!empty($validated['roles']) && is_array($validated['roles'])) {
            foreach ($validated['roles'] as $rid) {
                if (is_numeric($rid) && (int) $rid > 0) {
                    $ids[] = (int) $rid;
                }
            }
        } elseif (!empty($validated['role_id']) && is_numeric($validated['role_id'])) {
            $ids[] = (int) $validated['role_id'];
        }

        return array_values(array_unique($ids));
    }

    protected function errorResponse(Request $request, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => $message,
            ], $status);
        }

        if ($status === 403) {
            abort(403, $message);
        }

        return back()->withInput()->with('error', $message);
    }
}
