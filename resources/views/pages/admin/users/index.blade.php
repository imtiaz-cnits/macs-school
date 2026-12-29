@extends('tyro-dashboard::layouts.admin')

@section('title', 'Users & Access Control')

@section('content')
<div class="w-full min-h-screen" x-data="usersAccessManager()">
    <!-- Page Header -->
    <div class="mb-8 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
        <div>
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                Users &amp; Access Control
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">Manage user accounts, role hierarchy assignments, and fine-grained per-user permission overrides</p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0">
            @if(auth()->user()?->hasAnyAccess(['admin.roles.view', 'admin.roles.manage']))
                <a href="{{ route('tyro-dashboard.roles.index') }}" class="h-11 px-5 bg-white dark:bg-themeNavy border-2 border-themeBlue/30 hover:border-themeBlue text-themeBlue font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center gap-2 !no-underline">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Roles &amp; Matrix
                </a>
            @endif

            @if($canCreateUsers)
                <button type="button" @click="openCreateModal()" class="h-11 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center gap-2 active:scale-95">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6"/></svg>
                    Add New User
                </button>
            @endif
        </div>
    </div>

    <!-- Stats Overview Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300">
            <div class="text-[10px] font-black tracking-widest text-gray-400 uppercase">Total Accounts</div>
            <div class="mt-2 text-2xl font-black font-mono text-gray-900 dark:text-white">{{ $stats['total'] }}</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300">
            <div class="text-[10px] font-black tracking-widest text-gray-400 uppercase">Active Users</div>
            <div class="mt-2 text-2xl font-black font-mono text-themeGreen">{{ $stats['active'] }}</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300">
            <div class="text-[10px] font-black tracking-widest text-gray-400 uppercase">Suspended</div>
            <div class="mt-2 text-2xl font-black font-mono text-red-500">{{ $stats['suspended'] }}</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300">
            <div class="text-[10px] font-black tracking-widest text-gray-400 uppercase">Users with Overrides</div>
            <div class="mt-2 text-2xl font-black font-mono text-themeBlue">{{ $stats['overrides'] }}</div>
        </div>
    </div>

    <!-- Filters Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 mb-6">
        <form method="GET" action="{{ route('tyro-dashboard.users.index') }}">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-5">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Search Users</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search by name or email..." class="w-full h-10 pl-10 pr-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-xs font-semibold text-gray-800 dark:text-gray-100">
                    </div>
                </div>

                <!-- Role Filter (Rule 7 Custom Alpine Dropdown) -->
                <div class="md:col-span-3" x-data="{ open: false, val: @js($filters['role']), label: @js($filters['role'] === 'all' ? 'All Roles' : ($filters['role'] === '__none__' ? 'Unassigned' : ($allRoles->firstWhere('slug', $filters['role'])?->name ?? 'All Roles'))) }" @click.away="open = false">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Role</label>
                    <input type="hidden" name="role" :value="val">
                    <div class="relative">
                        <button type="button" @click="open = !open" class="w-full h-10 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <button type="button" @click="val = 'all'; label = 'All Roles'; open = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="val === 'all' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Roles</span>
                                <svg x-show="val === 'all'" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            @foreach($allRoles as $r)
                                <button type="button" @click="val = '{{ $r->slug }}'; label = '{{ addslashes($r->name) }}'; open = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="val === '{{ $r->slug }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>{{ $r->name }}</span>
                                    <svg x-show="val === '{{ $r->slug }}'" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            @endforeach
                            <button type="button" @click="val = '__none__'; label = 'Unassigned'; open = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="val === '__none__' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>Unassigned</span>
                                <svg x-show="val === '__none__'" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Status Filter (Rule 7 Custom Alpine Dropdown) -->
                <div class="md:col-span-2" x-data="{ open: false, val: @js($filters['status']), label: @js($filters['status'] === 'active' ? 'Active' : ($filters['status'] === 'suspended' ? 'Suspended' : 'All Status')) }" @click.away="open = false">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Status</label>
                    <input type="hidden" name="status" :value="val">
                    <div class="relative">
                        <button type="button" @click="open = !open" class="w-full h-10 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            @foreach(['all' => 'All Status', 'active' => 'Active', 'suspended' => 'Suspended'] as $sVal => $sLbl)
                                <button type="button" @click="val = '{{ $sVal }}'; label = '{{ $sLbl }}'; open = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="val === '{{ $sVal }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>{{ $sLbl }}</span>
                                    <svg x-show="val === '{{ $sVal }}'" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="md:col-span-2 flex items-center gap-1.5 sm:gap-2 min-w-0">
                    <button type="submit" class="flex-1 min-w-0 h-10 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl text-[11px] uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">Filter</button>
                    <a href="{{ route('tyro-dashboard.users.index') }}" class="h-10 w-10 px-0 sm:w-auto sm:px-3.5 shrink-0 bg-gray-100 hover:bg-gray-200 dark:bg-themeDark dark:hover:bg-gray-800 text-gray-600 dark:text-gray-300 font-black rounded-xl text-[11px] uppercase tracking-wider inline-flex items-center justify-center transition-all !no-underline" title="Reset Filters">
                        <svg class="w-3.5 h-3.5 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                        <span class="hidden sm:inline">Reset</span>
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Main Users Directory Card (Rule 9 Standardized Borderless Layout) -->
    @php
        $actorIsSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;
    @endphp
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden mb-6">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656-.126-1.283-.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                User Accounts Directory
            </h3>
            <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400 whitespace-nowrap">
                {{ number_format($users->total()) }} account(s)
            </span>
        </div>

        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center w-14 whitespace-nowrap">SL</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">User Account</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Role Tier</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center whitespace-nowrap">Overrides</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Status</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap w-52">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $index => $u)
                            @php
                                $primaryRole = $u->getAttribute('primary_role');
                                $isProtected = (bool) $u->getAttribute('is_protected_super');
                                $canLoginAs = $actorIsSuperAdmin
                                    && !$u->isSuperAdmin()
                                    && !$isProtected
                                    && $u->suspended_at === null
                                    && (int) $u->id !== (int) auth()->id();

                                $roleBadgeClass = match ($primaryRole?->slug) {
                                    'super-admin'      => 'bg-purple-50 dark:bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-200/70 dark:border-purple-500/30',
                                    'admin'            => 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border-themeBlue/25',
                                    'principal'        => 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200/70 dark:border-indigo-500/30',
                                    'account-manager'  => 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen border-themeGreen/25',
                                    'office-assistant' => 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-500/30',
                                    'teacher'          => 'bg-gray-50 dark:bg-themeDark/50 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-white/[0.08]',
                                    default            => 'bg-gray-50 dark:bg-themeDark/50 text-gray-500 dark:text-gray-400 border-gray-200 dark:border-white/[0.08]',
                                };

                                $avatarGradient = match ($primaryRole?->slug) {
                                    'super-admin'      => 'from-indigo-600 to-purple-600',
                                    'admin'            => 'from-themeBlue to-sky-500',
                                    'principal'        => 'from-indigo-500 to-themeBlue',
                                    'account-manager'  => 'from-themeGreen to-teal-500',
                                    'office-assistant' => 'from-amber-500 to-orange-500',
                                    default            => 'from-themeBlue to-themeGreen',
                                };

                                $hasAnyRowAction = $canLoginAs
                                    || (bool) $u->getAttribute('can_edit_target')
                                    || (bool) $u->getAttribute('can_override_target')
                                    || (bool) $u->getAttribute('can_suspend_target')
                                    || (bool) $u->getAttribute('can_delete_target');
                            @endphp
                            <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                                <td class="py-0 px-0 text-center font-mono font-black text-gray-500 dark:text-gray-400 text-sm whitespace-nowrap">
                                    {{ $users->firstItem() + $index }}
                                </td>

                                <td class="py-0 px-0">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br {{ $avatarGradient }} text-white font-black text-xs flex items-center justify-center shrink-0 border border-gray-100 dark:border-white/[0.08] shadow-sm">
                                            {{ strtoupper(substr($u->name, 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-sm font-bold text-gray-900 dark:text-gray-100 leading-tight">{{ $u->name }}</span>
                                                @if($isProtected)
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen border border-themeGreen/25">
                                                        <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                                        Protected Developer
                                                    </span>
                                                @endif
                                                @if((int) $u->id === (int) auth()->id())
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-themeBlue/25">You</span>
                                                @endif
                                            </div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs font-semibold text-gray-500 dark:text-gray-400">
                                                <span class="truncate">{{ $u->email }}</span>
                                                @if($u->teacherProfile && $u->teacherProfile->designation)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-themeDark border border-gray-200/70 dark:border-white/[0.06] text-gray-600 dark:text-gray-300">
                                                        {{ $u->teacherProfile->designation }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-0 px-0 whitespace-nowrap">
                                    @if($primaryRole)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider border {{ $roleBadgeClass }}">
                                            {{ $primaryRole->name }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/30">Unassigned</span>
                                    @endif
                                </td>

                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    @if($u->isSuperAdmin())
                                        <span class="text-[10px] font-black uppercase tracking-wider text-gray-400 dark:text-gray-500">Unrestricted</span>
                                    @elseif($u->privilege_overrides_count > 0)
                                        @if($u->getAttribute('can_override_target'))
                                            <button type="button"
                                                    @click="openOverridesModal({{ $u->id }})"
                                                    title="View &amp; Edit Custom Overrides"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-sky-50 hover:bg-sky-100 dark:bg-themeBlue/15 dark:hover:bg-themeBlue/25 text-themeBlue border border-themeBlue/25 transition-all cursor-pointer">
                                                {{ $u->privilege_overrides_count }} Custom
                                            </button>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-themeBlue/25">
                                                {{ $u->privilege_overrides_count }} Custom
                                            </span>
                                        @endif
                                    @else
                                        <span class="text-[10px] font-black uppercase tracking-wider text-gray-400 dark:text-gray-500">Inherited</span>
                                    @endif
                                </td>

                                <td class="py-0 px-0 whitespace-nowrap">
                                    @if($u->suspended_at)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-500/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                            Suspended
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border border-themeGreen/25">
                                            <span class="w-1.5 h-1.5 rounded-full bg-themeGreen"></span>
                                            Active
                                        </span>
                                    @endif
                                </td>

                                <td class="py-0 px-0 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-2">
                                        @if($canLoginAs)
                                            <form id="login-as-form-{{ $u->id }}" action="{{ route('tyro-dashboard.users.login-as', $u->id) }}" method="POST" class="inline-flex m-0">
                                                @csrf
                                                <button type="button"
                                                        @click="confirmLoginAs({{ $u->id }}, @js($u->name), @js($primaryRole?->name ?? 'User'))"
                                                        class="action-btn text-indigo-600 hover:text-indigo-700 hover:border-indigo-500"
                                                        title="Login As User"
                                                        aria-label="Login As {{ $u->name }}">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                                                    </svg>
                                                </button>
                                            </form>
                                        @endif

                                        @if($u->getAttribute('can_edit_target'))
                                            <button type="button"
                                                    @click="openEditModal({
                                                        id: {{ $u->id }},
                                                        name: @js($u->name),
                                                        email: @js($u->email),
                                                        role_id: '{{ $primaryRole?->id ?? '' }}',
                                                        role_name: @js($primaryRole?->name ?? 'Select Role')
                                                    })"
                                                    class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue"
                                                    title="Edit User & Role">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endif

                                        @if($u->getAttribute('can_override_target'))
                                            <button type="button"
                                                    @click="openOverridesModal({{ $u->id }})"
                                                    class="action-btn text-themeGreen hover:text-themeGreen hover:border-themeGreen"
                                                    title="Per-User Permission Overrides">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                                            </button>
                                        @endif

                                        @if($u->getAttribute('can_suspend_target'))
                                            @if($u->suspended_at)
                                                <button type="button"
                                                        @click="toggleSuspend({{ $u->id }}, @js($u->name), false)"
                                                        class="action-btn text-themeGreen hover:text-themeGreen hover:border-themeGreen"
                                                        title="Unsuspend / Reactivate User">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                                                </button>
                                            @else
                                                <button type="button"
                                                        @click="toggleSuspend({{ $u->id }}, @js($u->name), true)"
                                                        class="action-btn text-amber-600 hover:text-amber-700 hover:border-amber-500"
                                                        title="Suspend User">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                                </button>
                                            @endif
                                        @endif

                                        @if($u->getAttribute('can_delete_target'))
                                            <button type="button"
                                                    @click="deleteUser({{ $u->id }}, @js($u->name))"
                                                    class="action-btn text-red-600 hover:text-red-800 hover:border-red-600"
                                                    title="Delete User">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif

                                        @if(!$hasAnyRowAction)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-themeDark text-gray-400 dark:text-gray-500 border border-gray-200/70 dark:border-white/[0.06]">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                                Locked
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center text-xs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">No user accounts match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MACS School Styled Pagination Footer -->
        @if($users->hasPages())
            <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/25">
                {{ $users->onEachSide(1)->links('partials.pagination') }}
            </div>
        @endif
    </div>

    <!-- Create / Edit User Modal -->
    <div x-show="userModalOpen" @keydown.escape.window="if (userModalOpen) closeUserModal()" class="fixed inset-0 z-[9999] flex items-center justify-center p-4 overflow-y-auto" x-cloak>
        <div class="fixed inset-0 bg-themeDark/40 backdrop-blur-md transition-opacity" @click="closeUserModal()"></div>

        <div class="relative bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] rounded-3xl w-full max-w-lg my-auto flex flex-col shadow-2xl overflow-visible" x-show="userModalOpen" x-transition>
            <div class="flex-shrink-0 flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/30 rounded-t-3xl">
                <h3 class="text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider" x-text="userForm.id ? 'Edit User & Role' : 'Create New User'"></h3>
                <button type="button" @click="closeUserModal()" class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/[0.06] transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="px-6 py-5 space-y-4">
                <div x-show="userFormError" x-cloak class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-500/30 text-xs font-bold text-red-700 dark:text-red-300" x-text="userFormError"></div>

                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Full Name <span class="text-red-500">*</span></label>
                    <input type="text" x-model="userForm.name" placeholder="Enter full name" class="w-full h-11 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue text-sm font-semibold text-gray-900 dark:text-white">
                </div>

                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Email Address <span class="text-red-500">*</span></label>
                    <input type="email" x-model="userForm.email" placeholder="user@macsschool.edu.bd" class="w-full h-11 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue text-sm font-semibold text-gray-900 dark:text-white">
                </div>

                <!-- Assignable Role Dropdown (Rule 7) -->
                <div @click.away="roleDropdownOpen = false">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Assigned Role <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <button type="button" @click="roleDropdownOpen = !roleDropdownOpen" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left" :class="userForm.role_id ? 'text-gray-800 dark:text-gray-100' : 'text-gray-400 dark:text-gray-500'">
                            <span class="truncate" x-text="selectedAssignableRoleLabel"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="roleDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="roleDropdownOpen" x-cloak class="absolute left-0 right-0 z-[100] mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-64 overflow-y-auto" x-transition>
                            <template x-for="r in assignableRoles" :key="r.id">
                                <button type="button" @click="userForm.role_id = String(r.id); roleDropdownOpen = false" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(userForm.role_id) === String(r.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="r.name"></span>
                                    <svg x-show="String(userForm.role_id) === String(r.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Password Section with Show/Hide Toggles & Generator -->
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Account Credentials</span>
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                    x-show="userForm.password && userForm.password.length > 0"
                                    x-cloak
                                    @click="copyPassword()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border text-[10px] font-black uppercase tracking-wider transition-all cursor-pointer"
                                    :class="passwordCopied ? 'bg-emerald-50 dark:bg-themeGreen/15 border-themeGreen/30 text-themeGreen' : 'bg-gray-50 dark:bg-themeDark border-gray-200 dark:border-white/[0.08] text-gray-600 dark:text-gray-300 hover:border-themeBlue hover:text-themeBlue'">
                                <svg x-show="!passwordCopied" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                </svg>
                                <svg x-show="passwordCopied" x-cloak class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                                <span x-text="passwordCopied ? 'Copied' : 'Copy'"></span>
                            </button>
                            <button type="button"
                                    @click="generateStrongPassword()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 dark:bg-themeBlue/15 dark:hover:bg-themeBlue/25 border border-themeBlue/25 text-themeBlue text-[10px] font-black uppercase tracking-wider transition-all cursor-pointer">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                </svg>
                                <span>Generate</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">
                                <span x-text="userForm.id ? 'New Password (Optional)' : 'Password'"></span>
                                <span x-show="!userForm.id" class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input :type="showPassword ? 'text' : 'password'"
                                       x-model="userForm.password"
                                       @input="passwordCopied = false"
                                       autocomplete="new-password"
                                       placeholder="Min 6 characters"
                                       class="w-full h-11 pl-3 pr-10 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-semibold text-gray-900 dark:text-white">
                                <button type="button"
                                        @click="showPassword = !showPassword"
                                        :title="showPassword ? 'Hide password' : 'Show password'"
                                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                        class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-themeBlue transition-colors cursor-pointer">
                                    <svg x-show="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg x-show="showPassword" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">
                                Confirm Password
                                <span x-show="!userForm.id || (userForm.password && userForm.password.length > 0)" class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input :type="showConfirmPassword ? 'text' : 'password'"
                                       x-model="userForm.password_confirmation"
                                       autocomplete="new-password"
                                       placeholder="Repeat password"
                                       class="w-full h-11 pl-3 pr-10 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-semibold text-gray-900 dark:text-white">
                                <button type="button"
                                        @click="showConfirmPassword = !showConfirmPassword"
                                        :title="showConfirmPassword ? 'Hide confirm password' : 'Show confirm password'"
                                        :aria-label="showConfirmPassword ? 'Hide confirm password' : 'Show confirm password'"
                                        class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-themeBlue transition-colors cursor-pointer">
                                    <svg x-show="!showConfirmPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg x-show="showConfirmPassword" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div x-show="userForm.password_confirmation && userForm.password_confirmation.length > 0" x-cloak class="flex items-center gap-1.5 text-[11px] font-bold">
                        <template x-if="userForm.password === userForm.password_confirmation">
                            <span class="inline-flex items-center gap-1 text-themeGreen">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                Passwords match
                            </span>
                        </template>
                        <template x-if="userForm.password !== userForm.password_confirmation">
                            <span class="inline-flex items-center gap-1 text-rose-500">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                Passwords do not match
                            </span>
                        </template>
                    </div>
                </div>
            </div>

            <div class="flex-shrink-0 flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40 rounded-b-3xl">
                <button type="button" @click="closeUserModal()" class="h-10 px-5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-widest transition-all">Cancel</button>
                <button type="button" @click="saveUser()" :disabled="userSubmitting" class="h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest disabled:opacity-50">
                    <span x-show="!userSubmitting" x-text="userForm.id ? 'Save Changes' : 'Create User'"></span>
                    <span x-show="userSubmitting">Saving...</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Per-User Permission Overrides Modal -->
    <div x-show="overridesModalOpen" @keydown.escape.window="if (overridesModalOpen) closeOverridesModal()" class="fixed inset-0 z-[9999] flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-themeDark/40 backdrop-blur-md transition-opacity" @click="closeOverridesModal()"></div>

        <div class="relative bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] rounded-3xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden" x-show="overridesModalOpen" x-transition>
            <div class="flex-shrink-0 flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/30">
                <div>
                    <h3 class="text-sm font-black text-gray-900 dark:text-white tracking-tight">
                        Per-User Permission Overrides &mdash; <span class="text-themeBlue" x-text="overrideTargetUser ? overrideTargetUser.name : ''"></span>
                    </h3>
                    <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 mt-0.5">
                        Force Allow or Force Deny individual features for this user on top of their assigned role (<span class="font-bold" x-text="overrideTargetUser ? overrideTargetUser.roles.join(', ') : ''"></span>).
                    </p>
                </div>
                <button type="button" @click="closeOverridesModal()" class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/[0.06] transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Override Search & Counters Bar -->
            <div class="flex-shrink-0 px-6 py-3 border-b border-gray-100 dark:border-white/[0.06] flex flex-col sm:flex-row items-center justify-between gap-3 bg-white dark:bg-themeNavy">
                <input type="text" x-model="overrideSearch" placeholder="Filter permissions by module, submenu, or action..." class="w-full sm:w-80 h-9 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/60 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue text-xs font-semibold text-gray-800 dark:text-gray-100">
                <div class="flex items-center gap-2 text-xs font-bold">
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen font-mono" x-text="'Force Allow: ' + countOverrides('allow')"></span>
                    <span class="px-2.5 py-1 rounded-lg bg-red-50 dark:bg-red-500/15 text-red-600 dark:text-red-400 font-mono" x-text="'Force Deny: ' + countOverrides('deny')"></span>
                    <button type="button" @click="resetAllOverridesToInherit()" class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-themeDark text-gray-600 dark:text-gray-300 text-[10px] font-black uppercase tracking-wider">Reset All</button>
                </div>
            </div>

            <!-- Scrollable Overrides Grid -->
            <div class="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                <div x-show="overridesError" x-cloak class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-500/30 text-xs font-bold text-red-700 dark:text-red-300" x-text="overridesError"></div>

                <template x-if="overridesLoading">
                    <div class="space-y-3 animate-pulse py-4">
                        <div class="h-10 w-full bg-gray-200 dark:bg-gray-700/60 rounded-2xl"></div>
                        <div class="h-10 w-full bg-gray-200 dark:bg-gray-700/60 rounded-2xl"></div>
                        <div class="h-10 w-3/4 bg-gray-200 dark:bg-gray-700/60 rounded-2xl"></div>
                    </div>
                </template>

                <template x-if="!overridesLoading">
                    <div class="space-y-4">
                        <template x-for="[moduleName, submenus] in Object.entries(filteredOverrideModules)" :key="moduleName">
                            <div class="rounded-2xl border border-gray-200/80 dark:border-white/[0.08] overflow-hidden">
                                <div class="px-4 py-2.5 bg-gray-50 dark:bg-themeDark/60 border-b border-gray-200/70 dark:border-white/[0.06] text-xs font-black text-gray-800 dark:text-white uppercase tracking-wider" x-text="moduleName"></div>
                                <div class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                                    <template x-for="[submenuName, items] in Object.entries(submenus)" :key="submenuName">
                                        <div class="p-3.5 space-y-2">
                                            <div class="text-[10px] font-black tracking-widest text-themeBlue uppercase" x-text="submenuName"></div>
                                            <div class="space-y-1.5">
                                                <template x-for="perm in items" :key="perm.id">
                                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 py-1.5 px-3 rounded-xl bg-gray-50/50 dark:bg-themeDark/30">
                                                        <div class="min-w-0">
                                                            <div class="flex items-center gap-2 flex-wrap">
                                                                <span class="text-xs font-bold text-gray-800 dark:text-gray-100" x-text="perm.name"></span>
                                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase"
                                                                      :class="perm.inherited_from_role ? 'bg-green-50 dark:bg-themeGreen/15 text-themeGreen' : 'bg-gray-100 dark:bg-white/[0.06] text-gray-400'"
                                                                      x-text="perm.inherited_from_role ? 'Role: Allowed' : 'Role: None'"></span>
                                                                <span x-show="!perm.can_grant" class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300">Locked</span>
                                                            </div>
                                                            <div class="text-[10px] font-mono text-gray-400" x-text="perm.slug"></div>
                                                        </div>

                                                        <div class="inline-flex rounded-xl p-0.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] shrink-0">
                                                            <button type="button" :disabled="!perm.can_grant" @click="overrideState[perm.id] = 'inherit'" class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider transition-all disabled:opacity-40" :class="overrideState[perm.id] === 'inherit' ? 'bg-gray-800 dark:bg-gray-200 text-white dark:text-gray-900' : 'text-gray-500 hover:text-gray-800 dark:text-gray-400'">Inherit</button>
                                                            <button type="button" :disabled="!perm.can_grant" @click="overrideState[perm.id] = 'allow'" class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider transition-all disabled:opacity-40" :class="overrideState[perm.id] === 'allow' ? 'bg-themeGreen text-white' : 'text-gray-500 hover:text-themeGreen dark:text-gray-400'">Allow</button>
                                                            <button type="button" :disabled="!perm.can_grant" @click="overrideState[perm.id] = 'deny'" class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider transition-all disabled:opacity-40" :class="overrideState[perm.id] === 'deny' ? 'bg-red-600 text-white' : 'text-gray-500 hover:text-red-600 dark:text-gray-400'">Deny</button>
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="flex-shrink-0 flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40 rounded-b-3xl">
                <button type="button" @click="closeOverridesModal()" class="h-10 px-5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-widest transition-all">Cancel</button>
                <button type="button" @click="saveOverrides()" :disabled="overridesSaving || overridesLoading" class="h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest disabled:opacity-50">
                    <span x-show="!overridesSaving">Save User Overrides</span>
                    <span x-show="overridesSaving">Saving...</span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function usersAccessManager() {
        const assignableRolesData = @js($assignableRoles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'slug' => $r->slug])->values()->all());
        const csrfToken = '{{ csrf_token() }}';

        return {
            assignableRoles: assignableRolesData,
            userModalOpen: false,
            roleDropdownOpen: false,
            showPassword: false,
            showConfirmPassword: false,
            passwordCopied: false,
            userSubmitting: false,
            userFormError: '',
            userForm: {
                id: null,
                name: '',
                email: '',
                role_id: '',
                password: '',
                password_confirmation: ''
            },

            overridesModalOpen: false,
            overridesLoading: false,
            overridesSaving: false,
            overridesError: '',
            overrideSearch: '',
            overrideTargetUser: null,
            overrideModules: {},
            overrideState: {},

            get selectedAssignableRoleLabel() {
                const found = this.assignableRoles.find(r => String(r.id) === String(this.userForm.role_id));
                return found ? found.name : 'Select Role';
            },

            get filteredOverrideModules() {
                const q = this.overrideSearch.trim().toLowerCase();
                if (!q) return this.overrideModules;
                const filtered = {};
                for (const [mod, submenus] of Object.entries(this.overrideModules)) {
                    for (const [sub, items] of Object.entries(submenus)) {
                        const matched = items.filter(p =>
                            mod.toLowerCase().includes(q)
                            || sub.toLowerCase().includes(q)
                            || p.name.toLowerCase().includes(q)
                            || p.slug.toLowerCase().includes(q)
                        );
                        if (matched.length > 0) {
                            if (!filtered[mod]) filtered[mod] = {};
                            filtered[mod][sub] = matched;
                        }
                    }
                }
                return filtered;
            },

            openCreateModal() {
                this.userForm = {
                    id: null,
                    name: '',
                    email: '',
                    role_id: '',
                    password: '',
                    password_confirmation: ''
                };
                this.userFormError = '';
                this.roleDropdownOpen = false;
                this.showPassword = false;
                this.showConfirmPassword = false;
                this.passwordCopied = false;
                this.userModalOpen = true;
                document.body.classList.add('overflow-hidden');
            },

            openEditModal(data) {
                this.userForm = {
                    id: data.id,
                    name: data.name,
                    email: data.email,
                    role_id: data.role_id ? String(data.role_id) : '',
                    password: '',
                    password_confirmation: ''
                };
                this.userFormError = '';
                this.roleDropdownOpen = false;
                this.showPassword = false;
                this.showConfirmPassword = false;
                this.passwordCopied = false;
                this.userModalOpen = true;
                document.body.classList.add('overflow-hidden');
            },

            closeUserModal() {
                this.userModalOpen = false;
                this.roleDropdownOpen = false;
                this.showPassword = false;
                this.showConfirmPassword = false;
                this.passwordCopied = false;
                document.body.classList.remove('overflow-hidden');
            },

            generateStrongPassword() {
                const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
                const lower = 'abcdefghijkmnopqrstuvwxyz';
                const digits = '23456789';
                const symbols = '@#$%!&*';
                const all = upper + lower + digits + symbols;

                const pick = (pool) => {
                    const arr = new Uint32Array(1);
                    window.crypto.getRandomValues(arr);
                    return pool[arr[0] % pool.length];
                };

                const chars = [
                    pick(upper),
                    pick(upper),
                    pick(lower),
                    pick(lower),
                    pick(digits),
                    pick(digits),
                    pick(symbols),
                ];

                while (chars.length < 12) {
                    chars.push(pick(all));
                }

                for (let i = chars.length - 1; i > 0; i--) {
                    const arr = new Uint32Array(1);
                    window.crypto.getRandomValues(arr);
                    const j = arr[0] % (i + 1);
                    [chars[i], chars[j]] = [chars[j], chars[i]];
                }

                const generated = chars.join('');
                this.userForm.password = generated;
                this.userForm.password_confirmation = generated;
                this.showPassword = true;
                this.showConfirmPassword = true;
                this.passwordCopied = false;
            },

            async copyPassword() {
                if (!this.userForm.password) return;
                try {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        await navigator.clipboard.writeText(this.userForm.password);
                    } else {
                        const tmp = document.createElement('textarea');
                        tmp.value = this.userForm.password;
                        tmp.style.position = 'fixed';
                        tmp.style.opacity = '0';
                        document.body.appendChild(tmp);
                        tmp.select();
                        document.execCommand('copy');
                        document.body.removeChild(tmp);
                    }
                    this.passwordCopied = true;
                    setTimeout(() => { this.passwordCopied = false; }, 2000);
                } catch (e) {
                    this.passwordCopied = false;
                }
            },

            async saveUser() {
                if (this.userSubmitting) return;
                this.userFormError = '';

                const isEdit = Boolean(this.userForm.id);
                if (!this.userForm.role_id) {
                    this.userFormError = 'Please select a role for this user.';
                    return;
                }
                if ((!isEdit || this.userForm.password) && this.userForm.password !== this.userForm.password_confirmation) {
                    this.userFormError = 'Password and Confirm Password do not match.';
                    return;
                }

                this.userSubmitting = true;
                const url = isEdit ? `/admin/users/${this.userForm.id}` : `/admin/users`;
                const method = isEdit ? 'PUT' : 'POST';

                try {
                    const res = await fetch(url, {
                        method,
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            name: this.userForm.name,
                            email: this.userForm.email,
                            role_id: this.userForm.role_id ? Number(this.userForm.role_id) : null,
                            password: this.userForm.password || null,
                            password_confirmation: this.userForm.password_confirmation || null
                        })
                    });
                    const data = await res.json();

                    if (res.ok && data.success) {
                        this.closeUserModal();
                        await showSuccess(data.message || 'User saved successfully.');
                        window.location.reload();
                    } else {
                        const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                        this.userFormError = firstErr || data.message || 'Unable to save user.';
                    }
                } catch (err) {
                    this.userFormError = 'Network error while saving user.';
                } finally {
                    this.userSubmitting = false;
                }
            },

            @if(auth()->user()?->isSuperAdmin())
            async confirmLoginAs(userId, userName, roleName) {
                const form = document.getElementById(`login-as-form-${userId}`);
                if (!form) return;

                if (typeof showConfirm === 'function') {
                    const confirmed = await showConfirm(
                        'Sign In As User',
                        `Sign in as '${userName}' (${roleName})? You can return to your Super Admin account anytime from the top banner.`
                    );
                    if (!confirmed) return;
                }

                form.submit();
            },
            @endif

            async toggleSuspend(userId, userName, shouldSuspend) {
                const confirmed = shouldSuspend
                    ? await showDanger('Suspend User Account', `Suspend '${userName}'? They will immediately lose access to all modules.`)
                    : await showConfirm('Reactivate User Account', `Restore active access for '${userName}'?`);
                if (!confirmed) return;

                const url = shouldSuspend ? `/admin/users/${userId}/suspend` : `/admin/users/${userId}/unsuspend`;
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({})
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        await showSuccess(data.message);
                        window.location.reload();
                    } else {
                        await showAlert(data.message || 'Action could not be completed.', 'Access Denied');
                    }
                } catch (err) {
                    await showAlert('Network error while updating account status.', 'Connection Error');
                }
            },

            async deleteUser(userId, userName) {
                const confirmed = await showDanger('Delete User Account', `Permanently delete '${userName}'? This action cannot be undone.`);
                if (!confirmed) return;

                try {
                    const res = await fetch(`/admin/users/${userId}`, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        }
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        await showSuccess(data.message);
                        window.location.reload();
                    } else {
                        await showAlert(data.message || 'Unable to delete user.', 'Action Blocked');
                    }
                } catch (err) {
                    await showAlert('Network error while deleting user.', 'Connection Error');
                }
            },

            async openOverridesModal(userId) {
                this.overridesModalOpen = true;
                this.overridesLoading = true;
                this.overridesError = '';
                this.overrideSearch = '';
                this.overrideModules = {};
                this.overrideState = {};
                this.overrideTargetUser = null;
                document.body.classList.add('overflow-hidden');

                try {
                    const res = await fetch(`/admin/users/${userId}/overrides`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.overrideTargetUser = data.user;
                        this.overrideModules = data.modules || {};
                        const state = {};
                        for (const submenus of Object.values(this.overrideModules)) {
                            for (const items of Object.values(submenus)) {
                                items.forEach(p => { state[p.id] = p.effect || 'inherit'; });
                            }
                        }
                        this.overrideState = state;
                    } else {
                        this.overridesError = data.message || 'Unable to load user overrides.';
                    }
                } catch (err) {
                    this.overridesError = 'Network error while loading permission overrides.';
                } finally {
                    this.overridesLoading = false;
                }
            },

            closeOverridesModal() {
                this.overridesModalOpen = false;
                document.body.classList.remove('overflow-hidden');
            },

            countOverrides(type) {
                return Object.values(this.overrideState).filter(v => v === type).length;
            },

            resetAllOverridesToInherit() {
                for (const submenus of Object.values(this.overrideModules)) {
                    for (const items of Object.values(submenus)) {
                        items.forEach(p => {
                            if (p.can_grant) {
                                this.overrideState[p.id] = 'inherit';
                            }
                        });
                    }
                }
            },

            async saveOverrides() {
                if (this.overridesSaving || !this.overrideTargetUser) return;
                this.overridesSaving = true;
                this.overridesError = '';

                try {
                    const res = await fetch(`/admin/users/${this.overrideTargetUser.id}/overrides`, {
                        method: 'PUT',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ overrides: this.overrideState })
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.closeOverridesModal();
                        await showSuccess(data.message || 'Permission overrides saved.');
                        window.location.reload();
                    } else {
                        this.overridesError = data.message || 'Failed to save permission overrides.';
                    }
                } catch (err) {
                    this.overridesError = 'Network error while saving permission overrides.';
                } finally {
                    this.overridesSaving = false;
                }
            }
        };
    }
</script>
@endpush
