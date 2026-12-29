@extends('tyro-dashboard::layouts.admin')

@section('title', 'Roles & Permission Matrix')

@section('content')
<div class="w-full min-h-screen" x-data="rolesPermissionMatrix()">
    <!-- Page Header -->
    <div class="mb-8 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
        <div>
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                </svg>
                Roles &amp; Permission Matrix
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">Manually configure Menu, Submenu, and Feature-level access permissions for each role tier</p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0">
            @if(auth()->user()?->hasAnyAccess(['admin.users.view', 'admin.users.manage']))
                <a href="{{ route('tyro-dashboard.users.index') }}" class="h-11 px-5 bg-white dark:bg-themeNavy border-2 border-themeBlue/30 hover:border-themeBlue text-themeBlue font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center gap-2 !no-underline">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    Manage Users
                </a>
            @endif
        </div>
    </div>

    @php
        $roleCardCount = count($rolesPayload);
        $roleGridCols = match (true) {
            $roleCardCount >= 6 => 'grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-6',
            $roleCardCount === 5 => 'grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5',
            default => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
        };
    @endphp
    <!-- Role Tier Selector Cards -->
    <div class="grid {{ $roleGridCols }} gap-3 mb-6">
        <template x-for="role in roles" :key="role.id">
            <button type="button"
                    @click="selectRole(role.id)"
                    class="text-left p-4 rounded-3xl border-2 transition-all duration-200 hover:-translate-y-0.5"
                    :class="activeRoleId === role.id ? 'border-themeBlue bg-white dark:bg-themeNavy shadow-md ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-white/[0.06] bg-white/80 dark:bg-themeNavy/70 hover:border-gray-200 dark:hover:border-white/15 shadow-sm'">
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <span class="px-2 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase"
                          :class="role.is_super_admin ? 'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300' : 'bg-blue-50 dark:bg-themeBlue/15 text-themeBlue'"
                          x-text="'Tier ' + role.hierarchy_level"></span>
                    <span class="text-[11px] font-bold text-gray-400 font-mono" x-text="role.users_count + ' user(s)'"></span>
                </div>
                <div class="text-sm font-black text-gray-900 dark:text-white truncate" x-text="role.name"></div>
                <div class="mt-2 flex items-center justify-between text-[11px] font-bold">
                    <span class="text-gray-500 dark:text-gray-400" x-text="role.is_super_admin ? 'Full Unrestricted' : (role.privilege_ids.length + ' / ' + totalPermissions + ' active')"></span>
                    <span x-show="!role.can_edit && !role.is_super_admin" class="text-[10px] font-black uppercase text-amber-600 dark:text-amber-400">Read-Only</span>
                </div>
            </button>
        </template>
    </div>

    <!-- Active Role Permission Workspace -->
    <template x-if="activeRole">
        <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl shadow-sm overflow-hidden">
            @if($actorIsSuper)
            <!-- Super Admin Read-Only Banner -->
            <template x-if="activeRole.is_super_admin">
                <div class="p-8 md:p-10 text-center">
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-gradient-to-br from-themeBlue to-themeGreen text-white flex items-center justify-center shadow-lg mb-4">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    </div>
                    <h2 class="text-xl font-black text-gray-900 dark:text-white">Super Admin (Developer) &mdash; Unrestricted System Authority</h2>
                    <p class="mt-2 max-w-2xl mx-auto text-sm font-medium text-gray-500 dark:text-gray-400">
                        Super Admin automatically holds full access across every Menu, Submenu, and Feature in the application plus exclusive access to immutable User Activity Logs. The default developer account (<span class="font-mono font-bold text-themeBlue">{{ config('rbac.protected_super_admin_email') }}</span>) is protected against deletion, suspension, and demotion at every security layer.
                    </p>
                </div>
            </template>
            @endif

            <!-- Editable / Inspectable Role Permission Matrix -->
            <template x-if="!activeRole.is_super_admin">
                <div>
                    <!-- Toolbar -->
                    <div class="p-3 sm:p-6 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/50 dark:bg-themeDark/30 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-3 lg:gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2.5">
                                <h2 class="text-lg font-black text-gray-900 dark:text-white" x-text="activeRole.name + ' Permissions'"></h2>
                                <span class="px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-themeBlue/15 text-themeBlue font-mono text-xs font-black" x-text="selectedIds.length + ' / ' + totalPermissions + ' Selected'"></span>
                                <span x-show="hasUnsavedChanges" x-cloak class="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-black uppercase tracking-wider">Unsaved Changes</span>
                            </div>
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-1" x-text="activeRole.description || 'Toggle individual menu, submenu, and action permissions below.'"></p>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 sm:gap-3 w-full lg:w-auto">
                            <div class="relative w-full sm:flex-1 lg:w-64">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </div>
                                <input type="text" x-model="searchQuery" placeholder="Search module or permission..." class="w-full h-10 pl-9 pr-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue text-xs font-semibold text-gray-800 dark:text-gray-100">
                            </div>

                            <button type="button"
                                    x-show="activeRole.can_edit"
                                    @click="savePermissions()"
                                    :disabled="saving"
                                    class="w-full sm:w-auto h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest active:scale-95 disabled:opacity-50 shrink-0">
                                <span x-show="!saving">Save Role Permissions</span>
                                <span x-show="saving">Saving...</span>
                            </button>
                        </div>
                    </div>

                    <!-- Read-Only Warning if Actor Cannot Edit This Role -->
                    <div x-show="!activeRole.can_edit" x-cloak class="mx-3 sm:mx-6 mt-3 sm:mt-5 p-3 sm:p-3.5 rounded-2xl bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200/80 dark:border-amber-500/25 text-xs font-bold text-amber-800 dark:text-amber-300">
                        Read-Only View: Your current role tier can inspect this matrix but cannot modify permissions for a role equal to or higher than your own tier.
                    </div>

                    <!-- Module -> Submenu -> Feature Grid -->
                    <div class="p-3 sm:p-6 space-y-3 sm:space-y-5">
                        <template x-for="[moduleName, submenus] in Object.entries(filteredModules)" :key="moduleName">
                            <div class="w-full min-w-0 rounded-3xl border border-gray-200/80 dark:border-white/[0.08] overflow-hidden">
                                <!-- Module Header -->
                                <div class="px-3 py-3 sm:px-5 sm:py-3.5 bg-gray-50/90 dark:bg-themeDark/60 border-b border-gray-200/70 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-2.5 sm:gap-3">
                                    <div class="flex items-center gap-2.5">
                                        <span class="text-xs font-black text-gray-900 dark:text-white uppercase tracking-wider" x-text="moduleName"></span>
                                        <span class="px-2 py-0.5 rounded-lg bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] font-mono text-[10px] font-black text-themeBlue" x-text="moduleSelectedCount(moduleName) + ' / ' + moduleTotalCount(moduleName)"></span>
                                    </div>

                                    <div x-show="activeRole.can_edit" class="flex items-center gap-2">
                                        <button type="button" @click="toggleModule(moduleName, true)" class="px-3 py-1 rounded-lg bg-white dark:bg-themeNavy border border-themeBlue/30 hover:border-themeBlue text-themeBlue text-[10px] font-black uppercase tracking-wider transition-all">Select All</button>
                                        <button type="button" @click="toggleModule(moduleName, false)" class="px-3 py-1 rounded-lg bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 hover:border-red-400 text-gray-500 hover:text-red-500 text-[10px] font-black uppercase tracking-wider transition-all">Clear</button>
                                    </div>
                                </div>

                                <!-- Submenus -->
                                <div class="divide-y divide-gray-100 dark:divide-white/[0.05] p-3 sm:p-5 space-y-3 sm:space-y-4">
                                    <template x-for="[submenuName, perms] in Object.entries(submenus)" :key="submenuName">
                                        <div class="pt-3 first:pt-0">
                                            <div class="flex items-center justify-between mb-2.5">
                                                <span class="text-[11px] font-black uppercase tracking-widest text-themeBlue" x-text="submenuName"></span>
                                                <button type="button" x-show="activeRole.can_edit" @click="toggleSubmenu(moduleName, submenuName)" class="text-[10px] font-black text-gray-400 hover:text-themeBlue uppercase tracking-wider">Toggle Group</button>
                                            </div>

                                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5">
                                                <template x-for="perm in perms" :key="perm.id">
                                                    <label class="w-full min-w-0 flex items-start gap-2.5 p-3 rounded-2xl border-2 transition-all select-none"
                                                           :class="[
                                                               isChecked(perm.id) ? 'border-themeBlue/40 bg-blue-50/50 dark:bg-themeBlue/10' : 'border-gray-100 dark:border-gray-800 bg-gray-50/30 dark:bg-themeDark/30',
                                                               (!activeRole.can_edit || !perm.actor_can_grant) ? 'opacity-65 cursor-not-allowed' : 'cursor-pointer hover:border-themeBlue/60'
                                                           ]">
                                                        <input type="checkbox"
                                                               class="sr-only"
                                                               :checked="isChecked(perm.id)"
                                                               :disabled="!activeRole.can_edit || !perm.actor_can_grant"
                                                               @change="togglePermission(perm)">
                                                        <span class="mt-0.5 w-4 h-4 rounded-md border-2 flex items-center justify-center shrink-0 transition-all"
                                                              :class="isChecked(perm.id) ? 'bg-themeBlue border-themeBlue text-white' : 'bg-white dark:bg-themeDark border-gray-300 dark:border-gray-600 text-transparent'">
                                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                        </span>
                                                        <div class="min-w-0 flex-1">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <span class="text-xs font-bold text-gray-900 dark:text-gray-100 leading-snug" x-text="perm.name"></span>
                                                                <span x-show="!perm.actor_can_grant" title="Locked: you cannot grant a permission you do not hold" class="text-amber-500 shrink-0">
                                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                                                </span>
                                                            </div>
                                                            <div class="mt-0.5 flex items-center gap-1.5">
                                                                <span class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-white/[0.06] text-[9px] font-black uppercase text-gray-500 dark:text-gray-400" x-text="perm.action || 'Access'"></span>
                                                                <span class="text-[10px] font-mono text-gray-400 truncate" x-text="perm.slug"></span>
                                                            </div>
                                                        </div>
                                                    </label>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Sticky Bottom Save Bar -->
                    <div x-show="activeRole.can_edit" class="px-3 py-3 sm:px-6 sm:py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                        <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">
                            Changes apply live across all menus, submenus, web routes, and AJAX endpoints for <span class="font-black text-gray-800 dark:text-white" x-text="activeRole.name"></span>.
                        </span>
                        <button type="button" @click="savePermissions()" :disabled="saving" class="w-full sm:w-auto h-11 px-7 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest active:scale-95 disabled:opacity-50 shrink-0">
                            <span x-show="!saving">Save Role Permissions</span>
                            <span x-show="saving">Saving...</span>
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
    function rolesPermissionMatrix() {
        const rolesInit = @js($rolesPayload);
        const modulesInit = @js($modulesPayload);
        const totalPermissions = @js($totalPermissions);
        const csrfToken = '{{ csrf_token() }}';

        const firstEditable = rolesInit.find(r => r.can_edit) || rolesInit[0] || null;

        return {
            roles: rolesInit,
            modules: modulesInit,
            totalPermissions: totalPermissions,
            activeRoleId: firstEditable ? firstEditable.id : null,
            selectedIds: firstEditable ? [...firstEditable.privilege_ids] : [],
            searchQuery: '',
            saving: false,

            get activeRole() {
                return this.roles.find(r => r.id === this.activeRoleId) || null;
            },

            get hasUnsavedChanges() {
                if (!this.activeRole || this.activeRole.is_super_admin) return false;
                const a = [...this.selectedIds].sort((x, y) => x - y).join(',');
                const b = [...this.activeRole.privilege_ids].sort((x, y) => x - y).join(',');
                return a !== b;
            },

            get filteredModules() {
                const q = this.searchQuery.trim().toLowerCase();
                if (!q) return this.modules;
                const out = {};
                for (const [mod, submenus] of Object.entries(this.modules)) {
                    for (const [sub, perms] of Object.entries(submenus)) {
                        const matched = perms.filter(p =>
                            mod.toLowerCase().includes(q)
                            || sub.toLowerCase().includes(q)
                            || p.name.toLowerCase().includes(q)
                            || p.slug.toLowerCase().includes(q)
                            || (p.action || '').toLowerCase().includes(q)
                        );
                        if (matched.length > 0) {
                            if (!out[mod]) out[mod] = {};
                            out[mod][sub] = matched;
                        }
                    }
                }
                return out;
            },

            selectRole(roleId) {
                this.activeRoleId = roleId;
                const found = this.roles.find(r => r.id === roleId);
                this.selectedIds = found ? [...found.privilege_ids] : [];
            },

            isChecked(privId) {
                return this.selectedIds.includes(Number(privId));
            },

            togglePermission(perm) {
                if (!this.activeRole || !this.activeRole.can_edit || !perm.actor_can_grant) return;
                const id = Number(perm.id);
                const idx = this.selectedIds.indexOf(id);
                if (idx >= 0) {
                    this.selectedIds.splice(idx, 1);
                } else {
                    this.selectedIds.push(id);
                }
            },

            modulePermissions(moduleName) {
                const submenus = this.modules[moduleName] || {};
                return Object.values(submenus).flat();
            },

            moduleTotalCount(moduleName) {
                return this.modulePermissions(moduleName).length;
            },

            moduleSelectedCount(moduleName) {
                return this.modulePermissions(moduleName).filter(p => this.isChecked(p.id)).length;
            },

            toggleModule(moduleName, shouldSelect) {
                if (!this.activeRole || !this.activeRole.can_edit) return;
                this.modulePermissions(moduleName).forEach(perm => {
                    if (!perm.actor_can_grant) return;
                    const id = Number(perm.id);
                    const idx = this.selectedIds.indexOf(id);
                    if (shouldSelect && idx === -1) {
                        this.selectedIds.push(id);
                    } else if (!shouldSelect && idx >= 0) {
                        this.selectedIds.splice(idx, 1);
                    }
                });
            },

            toggleSubmenu(moduleName, submenuName) {
                if (!this.activeRole || !this.activeRole.can_edit) return;
                const perms = ((this.modules[moduleName] || {})[submenuName] || []).filter(p => p.actor_can_grant);
                if (!perms.length) return;
                const allSelected = perms.every(p => this.isChecked(p.id));
                perms.forEach(perm => {
                    const id = Number(perm.id);
                    const idx = this.selectedIds.indexOf(id);
                    if (allSelected && idx >= 0) {
                        this.selectedIds.splice(idx, 1);
                    } else if (!allSelected && idx === -1) {
                        this.selectedIds.push(id);
                    }
                });
            },

            async savePermissions() {
                if (!this.activeRole || !this.activeRole.can_edit || this.saving) return;
                this.saving = true;

                try {
                    const res = await fetch(`/admin/roles/${this.activeRole.id}/permissions`, {
                        method: 'PUT',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ privilege_ids: this.selectedIds })
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.activeRole.privilege_ids = [...data.privilege_ids];
                        this.selectedIds = [...data.privilege_ids];
                        await showSuccess(data.message || 'Role permissions updated.');
                    } else {
                        await showAlert(data.message || 'Failed to update role permissions.', 'Save Failed');
                    }
                } catch (err) {
                    await showAlert('Network error while saving role permissions.', 'Connection Error');
                } finally {
                    this.saving = false;
                }
            }
        };
    }
</script>
@endpush
