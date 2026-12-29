@extends('tyro-dashboard::layouts.admin')

@section('title', 'Teachers & Staffs')

@push('meta')
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@push('styles')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush

@section('content')
@php
    $canCreate = auth()->user()?->hasAccess('teachers.create') ?? false;
    $canEdit   = auth()->user()?->hasAccess('teachers.edit') ?? false;
    $canDelete = auth()->user()?->hasAccess('teachers.delete') ?? false;
@endphp

<div class="w-full min-h-screen space-y-6"
     x-data="teachersStaffsDirectory({
        apiUrl: @js(route('ajax.teachers.index')),
        viewUrlTemplate: @js(route('teacher.view', ['id' => '__ID__'])),
        editUrlTemplate: @js(route('teacher.edit', ['id' => '__ID__'])),
        pushUrlTemplate: @js(route('teachers.push-to-device', ['id' => '__ID__'])),
        deleteUrlTemplate: @js(route('teachers.destroy', ['teacher' => '__ID__'])),
        designationOptions: @js($designationOptions ?? []),
        departmentOptions: @js($departmentOptions ?? []),
        canEdit: @js($canEdit),
        canDelete: @js($canDelete),
     })"
     x-init="init()">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 no-print">
        <div class="flex items-start gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shadow-sm shrink-0 mt-0.5">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            </div>
            <div class="min-w-0">
                <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight leading-tight">
                    Teachers &amp; Staffs
                </h1>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                    Search, filter, view, and manage all institutional teaching personnel and staff members
                </p>
            </div>
        </div>

        @if($canCreate)
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('teacher.add') }}"
               class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all active:scale-95 whitespace-nowrap !no-underline">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                <span>Add New</span>
            </a>
        </div>
        @endif
    </div>

    <!-- 4 KPI Stat Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 no-print">
        <!-- Total Personnel -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Total Personnel</div>
                <div class="mt-2 text-3xl font-black text-themeBlue tracking-tight tabular-nums leading-none" x-text="stats.total">0</div>
                <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Active directory records</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
            </div>
        </div>

        <!-- Teaching Staff -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Teaching Staff</div>
                <div class="mt-2 text-3xl font-black text-themeGreen dark:text-emerald-400 tracking-tight tabular-nums leading-none" x-text="stats.teachers">0</div>
                <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Faculty &amp; academic leads</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 border border-themeGreen/25 flex items-center justify-center text-themeGreen dark:text-emerald-400 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/>
                </svg>
            </div>
        </div>

        <!-- Departments -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Departments</div>
                <div class="mt-2 text-3xl font-black text-indigo-600 dark:text-indigo-400 tracking-tight tabular-nums leading-none" x-text="stats.departments">0</div>
                <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Active subject groups</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200/70 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
            </div>
        </div>

        <!-- Biometric Linked -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Biometric Linked</div>
                <div class="mt-2 text-3xl font-black text-emerald-600 dark:text-emerald-400 tracking-tight tabular-nums leading-none" x-text="stats.biometric">0</div>
                <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Mapped to device ID</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200/80 dark:border-emerald-500/30 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- Unified Filter Bar Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 sm:p-6 shadow-sm hover:shadow-md transition-all duration-300 relative z-20 no-print">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3.5 items-end">
            <!-- Search Input -->
            <div class="sm:col-span-2 lg:col-span-5">
                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Search Directory</label>
                <div class="relative">
                    <input type="text"
                           x-model="filters.search"
                           @input="debouncedFetch()"
                           @keydown.enter.prevent="fetchList()"
                           placeholder="Name, email, employee ID, phone, device ID..."
                           class="w-full h-11 pl-10 pr-3.5 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all">
                    <svg class="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
            </div>

            <!-- Designation Filter (Rule 7 Searchable Alpine Dropdown) -->
            <div class="relative lg:col-span-3" :class="openFilter === 'designation' ? 'z-40' : 'z-10'" @click.away="if (openFilter === 'designation') openFilter = null" @keydown.escape.window="openFilter = null">
                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Designation</label>
                <button type="button"
                        @click="openFilter = openFilter === 'designation' ? null : 'designation'; desigSearch = ''"
                        :class="openFilter === 'designation' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                        class="w-full h-11 px-3.5 flex items-center justify-between gap-2 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all text-left cursor-pointer">
                    <span class="truncate" x-text="filters.designation || 'All Designations'"></span>
                    <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openFilter === 'designation' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="openFilter === 'designation'" x-cloak x-transition
                     class="absolute z-50 w-full min-w-[210px] mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl overflow-hidden">
                    <div class="p-2 border-b border-gray-100 dark:border-white/[0.06]">
                        <input type="text" x-model="desigSearch" placeholder="Search designation..."
                               class="w-full h-9 px-3 text-xs font-semibold bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue">
                    </div>
                    <div class="py-1 max-h-56 overflow-y-auto">
                        <button type="button" @click="selectDesignation('')"
                                :class="filters.designation === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                            <span>All Designations</span>
                            <svg x-show="filters.designation === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        <template x-for="item in filteredDesignations" :key="'des-' + item">
                            <button type="button" @click="selectDesignation(item)"
                                    :class="filters.designation === item ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span class="truncate" x-text="item"></span>
                                <svg x-show="filters.designation === item" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        </template>
                        <div x-show="filteredDesignations.length === 0" class="px-4 py-3 text-xs text-gray-400 text-center font-medium">
                            No matching designations
                        </div>
                    </div>
                </div>
            </div>

            <!-- Department Filter (Rule 7 Searchable Alpine Dropdown) -->
            <div class="relative lg:col-span-2" :class="openFilter === 'department' ? 'z-40' : 'z-10'" @click.away="if (openFilter === 'department') openFilter = null" @keydown.escape.window="openFilter = null">
                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Department</label>
                <button type="button"
                        @click="openFilter = openFilter === 'department' ? null : 'department'; deptSearch = ''"
                        :class="openFilter === 'department' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                        class="w-full h-11 px-3.5 flex items-center justify-between gap-2 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all text-left cursor-pointer">
                    <span class="truncate" x-text="filters.department || 'All Departments'"></span>
                    <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openFilter === 'department' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="openFilter === 'department'" x-cloak x-transition
                     class="absolute z-50 w-full min-w-[210px] mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl overflow-hidden">
                    <div class="p-2 border-b border-gray-100 dark:border-white/[0.06]">
                        <input type="text" x-model="deptSearch" placeholder="Search department..."
                               class="w-full h-9 px-3 text-xs font-semibold bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue">
                    </div>
                    <div class="py-1 max-h-56 overflow-y-auto">
                        <button type="button" @click="selectDepartment('')"
                                :class="filters.department === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                            <span>All Departments</span>
                            <svg x-show="filters.department === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        <template x-for="item in filteredDepartments" :key="'dep-' + item">
                            <button type="button" @click="selectDepartment(item)"
                                    :class="filters.department === item ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span class="truncate" x-text="item"></span>
                                <svg x-show="filters.department === item" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        </template>
                        <div x-show="filteredDepartments.length === 0" class="px-4 py-3 text-xs text-gray-400 text-center font-medium">
                            No matching departments
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-1.5 sm:gap-2 min-w-0">
                <button type="button" @click="fetchList()"
                        class="flex-1 min-w-0 h-11 px-2.5 sm:px-4 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all uppercase tracking-[0.12em] flex items-center justify-center gap-1.5 cursor-pointer active:scale-95 whitespace-nowrap">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <span>Search</span>
                </button>
                <button type="button" @click="resetFilters()" title="Reset All Filters"
                        class="h-11 w-11 px-0 sm:w-auto sm:px-3.5 shrink-0 bg-gray-50/70 hover:bg-rose-50 dark:bg-themeDark dark:hover:bg-rose-950/30 text-gray-600 hover:text-rose-600 dark:text-gray-300 dark:hover:text-rose-400 border-2 border-gray-100 hover:border-rose-200 dark:border-gray-800 dark:hover:border-rose-500/30 rounded-xl transition-all inline-flex items-center justify-center gap-1.5 text-xs font-black uppercase tracking-wider shadow-sm hover:-translate-y-0.5 cursor-pointer whitespace-nowrap">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/>
                    </svg>
                    <span class="hidden sm:inline">Reset</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Directory Table Card (Rule 9 Standardized Borderless Layout) -->
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
                <span>Teachers &amp; Staffs Directory</span>
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <template x-if="filters.designation">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-300 border border-themeGreen/25 text-[10px] font-black uppercase tracking-wider" x-text="filters.designation"></span>
                </template>
                <template x-if="filters.department">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider" x-text="filters.department"></span>
                </template>
                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.08] text-xs font-mono font-bold text-gray-600 dark:text-gray-300 tabular-nums whitespace-nowrap">
                    <span x-text="rows.length"></span>&nbsp;member(s)
                </span>
            </div>
        </div>

        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center w-16">SL</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] min-w-[280px]">Personnel Profile</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] min-w-[200px]">Role &amp; Department</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] min-w-[175px] whitespace-nowrap">In–Out Timing</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] w-40 whitespace-nowrap">Contact</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right w-44">Actions</th>
                        </tr>
                    </thead>

                    <!-- Skeleton Loading Rows (Rule 9) -->
                    <tbody x-show="loading" x-cloak>
                        <template x-for="n in 5" :key="'skel-' + n">
                            <tr class="animate-pulse">
                                <td class="text-center"><div class="h-4 w-6 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="w-11 h-11 rounded-xl bg-gray-200 dark:bg-gray-700/60 shrink-0"></div>
                                        <div class="space-y-2">
                                            <div class="h-4 w-36 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                                            <div class="h-3 w-48 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="space-y-2">
                                        <div class="h-5 w-28 bg-gray-200 dark:bg-gray-700/60 rounded-lg"></div>
                                        <div class="h-3 w-24 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                                    </div>
                                </td>
                                <td>
                                    <div class="space-y-2">
                                        <div class="h-4 w-32 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                                        <div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                                    </div>
                                </td>
                                <td><div class="h-4 w-24 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td><div class="h-8 w-28 ml-auto bg-gray-200 dark:bg-gray-700/60 rounded-lg"></div></td>
                            </tr>
                        </template>
                    </tbody>

                    <!-- Error State -->
                    <tbody x-show="!loading && loadError" x-cloak>
                        <tr>
                            <td colspan="6" class="py-16 px-6 text-center">
                                <div class="w-14 h-14 rounded-2xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 flex items-center justify-center mx-auto mb-3 text-rose-500">
                                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                </div>
                                <div class="text-sm font-black text-rose-600 dark:text-rose-400">Could not load Teachers &amp; Staffs directory</div>
                                <button type="button" @click="fetchList()" class="mt-3 h-9 px-4 rounded-xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/25 text-themeBlue text-xs font-black uppercase tracking-wider cursor-pointer hover:bg-sky-100 transition-colors">
                                    Try Again
                                </button>
                            </td>
                        </tr>
                    </tbody>

                    <!-- Empty State -->
                    <tbody x-show="!loading && !loadError && rows.length === 0" x-cloak>
                        <tr>
                            <td colspan="6" class="py-16 px-6 text-center">
                                <div class="w-16 h-16 rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.08] flex items-center justify-center mx-auto mb-4 text-gray-400 dark:text-gray-500">
                                    <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-black text-gray-900 dark:text-white tracking-tight">No Personnel Found</h3>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">No teachers or staff members match your current filters.</p>
                                <button type="button" @click="resetFilters()" class="mt-4 h-10 px-4 rounded-xl bg-sky-50/70 dark:bg-themeBlue/10 border border-themeBlue/20 text-themeBlue dark:text-sky-300 font-black text-xs uppercase tracking-wider inline-flex items-center gap-1.5 hover:bg-sky-100 dark:hover:bg-themeBlue/20 transition-all cursor-pointer">
                                    Clear All Filters
                                </button>
                            </td>
                        </tr>
                    </tbody>

                    <!-- Data Rows (100% XSS-safe via Alpine x-text / safe attribute bindings) -->
                    <tbody x-show="!loading && !loadError && rows.length > 0" x-cloak>
                        <template x-for="(item, index) in rows" :key="'row-' + item.id">
                            <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                                <!-- SL -->
                                <td class="text-center font-mono font-black text-gray-500 dark:text-gray-400 text-sm tabular-nums" x-text="index + 1"></td>

                                <!-- Personnel Profile -->
                                <td>
                                    <div class="flex items-center gap-3.5 min-w-0">
                                        <div class="w-11 h-11 rounded-xl overflow-hidden border border-gray-200/80 dark:border-white/[0.08] bg-sky-50 dark:bg-themeDark shadow-sm shrink-0 flex items-center justify-center">
                                            <img :src="avatarUrl(item)" :alt="item.name || 'Staff'"
                                                 class="w-full h-full object-cover"
                                                 loading="lazy">
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-sm font-bold text-gray-900 dark:text-white truncate" x-text="item.name || 'Unknown User'"></div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <span class="px-2 py-0.5 rounded-md bg-gray-100 dark:bg-themeDark border border-gray-200/70 dark:border-white/[0.06] text-[10px] font-mono font-bold text-gray-700 dark:text-gray-200" x-text="displayEmployeeId(item)"></span>
                                                <span class="px-2 py-0.5 rounded-md bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-[10px] font-mono font-bold text-themeBlue dark:text-sky-300" x-text="'ID: ' + (item.biometric_id || (10000 + Number(item.id)))"></span>
                                            </div>
                                            <div class="text-[11px] font-medium text-gray-500 dark:text-gray-400 mt-1 flex flex-wrap items-center gap-1.5">
                                                <template x-if="item.login_status === 'none'">
                                                    <span class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-[9px] font-black uppercase tracking-wider text-gray-600 dark:text-gray-300">No Login</span>
                                                </template>
                                                <template x-if="item.login_status === 'suspended'">
                                                    <span class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-700/60 text-[9px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300">Login Suspended</span>
                                                </template>
                                                <span class="truncate" x-text="item.email || (item.login_status === 'none' ? 'Attendance Only' : 'No Email')"></span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Department -->
                                <td>
                                    <span class="px-2.5 py-1 rounded-lg inline-flex items-center gap-1.5 bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border border-themeGreen/25 text-[10px] font-black uppercase tracking-wider"
                                          x-text="item.designation || 'Staff'"></span>
                                    <div class="text-xs font-semibold text-gray-600 dark:text-gray-300 mt-1.5">
                                        <span class="text-gray-400 dark:text-gray-500">Dept:</span>
                                        <span x-text="item.department || 'General'"></span>
                                    </div>
                                    <template x-if="item.shift_name">
                                        <div class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[10px] font-bold"
                                             x-text="item.shift_name"></div>
                                    </template>
                                </td>

                                <!-- In-Out Timing (D5=A: Custom > Shift > Default) -->
                                <td class="whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 text-xs font-mono font-bold text-gray-800 dark:text-gray-200 tabular-nums">
                                        <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/>
                                        </svg>
                                        <span x-text="item.timing?.display_range || 'Not Set'"></span>
                                    </div>
                                    <div class="mt-1">
                                        <span class="px-2 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider inline-flex items-center"
                                              :class="item.timing?.source === 'custom'
                                                  ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/25'
                                                  : (item.timing?.source === 'shift'
                                                      ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200/70 dark:border-indigo-500/30'
                                                      : 'bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border-gray-200 dark:border-gray-700')"
                                              x-text="item.timing?.source_label || 'Default'"></span>
                                    </div>
                                </td>

                                <!-- Contact -->
                                <td class="whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 text-sm font-mono font-bold text-gray-800 dark:text-gray-200 tabular-nums">
                                        <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                        </svg>
                                        <span x-text="item.phone || 'N/A'"></span>
                                    </div>
                                </td>

                                <!-- Actions -->
                                <td class="text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-2">
                                        <template x-if="canEdit">
                                            <button type="button"
                                                    @click="pushToDevice(item.id)"
                                                    title="Push to Biometric Device"
                                                    class="action-btn text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 hover:border-indigo-500">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z"/>
                                                </svg>
                                            </button>
                                        </template>
                                        <a :href="viewUrl(item.id)"
                                           title="View Profile"
                                           class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </a>
                                        <template x-if="canEdit">
                                            <a :href="editUrl(item.id)"
                                               title="Edit Member"
                                               class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                            </a>
                                        </template>
                                        <template x-if="canDelete">
                                            <button type="button"
                                                    @click="deleteMember(item.id, item.name)"
                                                    title="Delete Member"
                                                    class="action-btn text-red-600 dark:text-rose-400 hover:text-red-700 hover:border-red-500">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
function teachersStaffsDirectory(config) {
    return {
        apiUrl: config.apiUrl,
        viewUrlTemplate: config.viewUrlTemplate,
        editUrlTemplate: config.editUrlTemplate,
        pushUrlTemplate: config.pushUrlTemplate,
        deleteUrlTemplate: config.deleteUrlTemplate,
        designationOptions: Array.isArray(config.designationOptions) ? config.designationOptions : [],
        departmentOptions: Array.isArray(config.departmentOptions) ? config.departmentOptions : [],
        canEdit: Boolean(config.canEdit),
        canDelete: Boolean(config.canDelete),

        rows: [],
        loading: true,
        loadError: false,
        openFilter: null,
        desigSearch: '',
        deptSearch: '',
        typingTimer: null,

        filters: {
            search: '',
            designation: '',
            department: '',
        },

        get filteredDesignations() {
            const q = this.desigSearch.trim().toLowerCase();
            if (!q) return this.designationOptions;
            return this.designationOptions.filter((opt) => opt.toLowerCase().includes(q));
        },

        get filteredDepartments() {
            const q = this.deptSearch.trim().toLowerCase();
            if (!q) return this.departmentOptions;
            return this.departmentOptions.filter((opt) => opt.toLowerCase().includes(q));
        },

        get stats() {
            const total = this.rows.length;
            const teachers = this.rows.filter((r) => {
                const d = String(r.designation || '').toLowerCase();
                return d.includes('teacher') || d.includes('princip') || d.includes('head') || d.includes('lecturer');
            }).length;
            const deptSet = new Set(
                this.rows
                    .map((r) => String(r.department || '').trim().toLowerCase())
                    .filter((v) => v.length > 0)
            );
            const biometric = this.rows.filter((r) => String(r.biometric_id || '').trim().length > 0).length;

            return {
                total,
                teachers,
                departments: deptSet.size,
                biometric,
            };
        },

        authHeaders() {
            return {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                },
            };
        },

        init() {
            this.fetchList();
        },

        debouncedFetch() {
            clearTimeout(this.typingTimer);
            this.typingTimer = setTimeout(() => this.fetchList(), 350);
        },

        selectDesignation(val) {
            this.filters.designation = val;
            this.openFilter = null;
            this.fetchList();
        },

        selectDepartment(val) {
            this.filters.department = val;
            this.openFilter = null;
            this.fetchList();
        },

        resetFilters() {
            this.filters.search = '';
            this.filters.designation = '';
            this.filters.department = '';
            this.desigSearch = '';
            this.deptSearch = '';
            this.openFilter = null;
            this.fetchList();
        },

        displayEmployeeId(item) {
            return item.employee_id ? String(item.employee_id) : ('MACS-T-' + item.id);
        },

        avatarUrl(item) {
            if (item.photo) {
                return '/storage/' + encodeURI(String(item.photo).replace(/^\/+/, ''));
            }
            const name = encodeURIComponent(item.name || 'Staff');
            return `https://ui-avatars.com/api/?name=${name}&background=008ED6&color=fff&bold=true`;
        },

        viewUrl(id) {
            return this.viewUrlTemplate.replace('__ID__', encodeURIComponent(id));
        },

        editUrl(id) {
            return this.editUrlTemplate.replace('__ID__', encodeURIComponent(id));
        },

        async fetchList() {
            this.loading = true;
            this.loadError = false;

            const params = new URLSearchParams();
            if (this.filters.search.trim()) params.set('search', this.filters.search.trim());
            if (this.filters.designation) params.set('designation', this.filters.designation);
            if (this.filters.department) params.set('department', this.filters.department);

            try {
                const url = params.toString() ? `${this.apiUrl}?${params.toString()}` : this.apiUrl;
                const res = await axios.get(url, this.authHeaders());
                this.rows = Array.isArray(res.data?.teacherData) ? res.data.teacherData : [];
            } catch (err) {
                console.error(err);
                this.loadError = true;
                this.rows = [];
            } finally {
                this.loading = false;
            }
        },

        async pushToDevice(id) {
            const confirmed = await showConfirm(
                'Push to Biometric Device',
                'Do you want to push this member to the biometric attendance machine?'
            );
            if (!confirmed) return;

            try {
                const url = this.pushUrlTemplate.replace('__ID__', encodeURIComponent(id));
                const res = await axios.post(url, {}, this.authHeaders());
                if (res.data?.status === 'success') {
                    await showAlert(res.data.message, 'Sync Success');
                    this.fetchList();
                } else {
                    await showAlert(res.data?.message || 'Failed to push member to device.', 'Error');
                }
            } catch (err) {
                const errMsg = err.response?.data?.message || 'Device sync failed.';
                await showAlert(errMsg, 'Sync Error');
            }
        },

        async deleteMember(id, name) {
            const safeLabel = name ? `"${name}"` : 'this member';
            const confirmed = await showDanger(
                'Delete Teacher / Staff',
                `Are you sure you want to delete ${safeLabel} and their associated user account? This action cannot be undone.`
            );
            if (!confirmed) return;

            try {
                const url = this.deleteUrlTemplate.replace('__ID__', encodeURIComponent(id));
                const res = await axios.delete(url, this.authHeaders());
                if (res.status === 200) {
                    showSuccess('Teacher / staff member deleted successfully.');
                    this.fetchList();
                }
            } catch (err) {
                const msg = err.response?.data?.message || 'Authorization Error: Delete Failed!';
                showAlert(msg, 'Delete Failed');
            }
        },
    };
}
</script>
@endpush
