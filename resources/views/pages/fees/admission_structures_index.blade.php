@extends('tyro-dashboard::layouts.admin')

@section('title', 'Admission Fee Structures')

@php
    $branchesPayload = $branches->map(fn ($b) => ['id' => (string) $b->id, 'name' => (string) $b->branch_name])->values();
    $classesPayload = $classes->map(fn ($c) => ['id' => (string) $c->id, 'name' => (string) $c->class_name])->values();
    $sessionsPayload = $sessions->map(fn ($s) => ['id' => (string) $s->id, 'name' => (string) $s->session_name])->values();
    $categoriesPayload = $feeCategories->map(fn ($c) => ['id' => (string) $c->id, 'name' => (string) $c->name])->values();
    $monthsPayload = [
        ['id' => '1', 'name' => 'January'],
        ['id' => '2', 'name' => 'February'],
        ['id' => '3', 'name' => 'March'],
        ['id' => '4', 'name' => 'April'],
        ['id' => '5', 'name' => 'May'],
        ['id' => '6', 'name' => 'June'],
        ['id' => '7', 'name' => 'July'],
        ['id' => '8', 'name' => 'August'],
        ['id' => '9', 'name' => 'September'],
        ['id' => '10', 'name' => 'October'],
        ['id' => '11', 'name' => 'November'],
        ['id' => '12', 'name' => 'December'],
    ];
@endphp

@section('content')
<div class="w-full min-w-0 min-h-screen"
     x-data="admissionStructureConsole({
         schemaReady: @js((bool) $schemaReady),
         canGeneratePromotedInvoices: @js((bool) ($canGeneratePromotedInvoices ?? false)),
         schemaWarning: @js($schemaWarning ?? ''),
         structures: @js($structuresPayload),
         initialFilters: {
             tab: @js((string) ($filters['tab'] ?? 'all')),
             branch_id: @js((string) ($filters['branch_id'] ?? '')),
             class_id: @js((string) ($filters['class_id'] ?? '')),
             session_year_id: @js((string) ($filters['session_year_id'] ?? '')),
             structure_type: @js((string) ($filters['structure_type'] ?? '')),
             status: @js((string) ($filters['status'] ?? '')),
             search: @js((string) ($filters['search'] ?? ''))
         },
         urls: {
             index: @js(route('fees.admission.structures.index')),
             store: @js(route('fees.admission.structures.store')),
             base: @js(url('/fees/admission-structures')),
             promotedPreviewAll: @js(route('fees.admission.structures.promoted_invoices.preview_all')),
             promotedGenerateAll: @js(route('fees.admission.structures.promoted_invoices.generate_all'))
         },
         options: {
             branches: @js($branchesPayload),
             classes: @js($classesPayload),
             sessions: @js($sessionsPayload),
             categories: @js($categoriesPayload),
             months: @js($monthsPayload),
             statuses: [
                 { id: 'Active', name: 'Active' },
                 { id: 'Inactive', name: 'Inactive' }
             ],
             formStatuses: [
                 { id: 'Active', name: 'Active' },
                 { id: 'Inactive', name: 'Inactive' }
             ],
             structureTypes: [
                 { id: 'new_admission', name: 'New Admission' },
                 { id: 'promoted', name: 'Promoted / Session Fee' }
             ]
         }
     })">

    <!-- Page Header (AGENTS.md Rule 4) -->
    <div class="mb-6 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
        <div>
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                Admission Fee Structures
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Configure versioned multi-head New Admission and Promoted / Session Fee packages by branch, class, and session.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto justify-start lg:justify-end">
            <a href="{{ route('fees.admission.reports.index') }}"
               class="h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm hover:shadow-md hover:-translate-y-0.5 active:scale-95">
                Admission Reports
            </a>
            @if(!empty($canGeneratePromotedInvoices))
                <button type="button"
                        @click="openPromotedInvoiceModal('all', null)"
                        :disabled="!schemaReady"
                        :class="!schemaReady ? 'opacity-50 cursor-not-allowed' : ''"
                        class="h-11 px-4 border-2 border-emerald-200 dark:border-themeGreen/40 rounded-xl bg-emerald-50 dark:bg-themeGreen/15 hover:bg-themeGreen hover:text-white hover:border-themeGreen text-themeGreen text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm hover:shadow-md hover:-translate-y-0.5 active:scale-95">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Generate All Pending
                </button>
            @endif
            <button type="button"
                    @click="openCreateModal()"
                    :disabled="!schemaReady"
                    :class="!schemaReady ? 'opacity-50 cursor-not-allowed' : ''"
                    class="h-11 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center gap-2 active:scale-95">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Create Structure
            </button>
        </div>
    </div>

    <!-- Pre-migration Schema Guard Warning -->
    @if(!$schemaReady)
        <div class="mb-6 rounded-3xl border-2 border-amber-200 dark:border-amber-500/30 bg-amber-50/90 dark:bg-amber-950/25 p-5 shadow-sm flex items-start gap-4">
            <div class="w-10 h-10 rounded-2xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                </svg>
            </div>
            <div>
                <h2 class="text-sm font-black uppercase tracking-wider text-amber-900 dark:text-amber-200">Schema Migration Required</h2>
                <p class="text-sm font-semibold text-amber-800 dark:text-amber-300 mt-1">{{ $schemaWarning }}</p>
            </div>
        </div>
    @endif

    <!-- Structure Segmented Tabs (Option 1A, 4B) -->
    <div class="mb-4 inline-flex flex-wrap items-center gap-1.5 rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-white dark:bg-themeNavy p-1.5 shadow-sm">
        <button type="button"
                @click="setTab('all')"
                :class="filters.tab === 'all' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark/50'"
                class="h-9 px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all">
            All Packages
        </button>
        <button type="button"
                @click="setTab('new_admission')"
                :class="filters.tab === 'new_admission' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark/50'"
                class="h-9 px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all">
            New Admission
        </button>
        <button type="button"
                @click="setTab('promoted')"
                :class="filters.tab === 'promoted' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark/50'"
                class="h-9 px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all">
            Promoted / Session Fee
        </button>
        <button type="button"
                @click="setTab('archived')"
                :class="filters.tab === 'archived' ? 'bg-gray-700 dark:bg-gray-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark/50'"
                class="h-9 px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all">
            Archived
        </button>
    </div>

    <!-- Filter Card (AGENTS.md Rule 7 Custom Alpine Dropdowns) -->
    <div class="mb-6 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm">
        <form @submit.prevent="fetchStructures()" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">

                <!-- Branch Filter -->
                <div class="relative" @click.away="if (activeFilterDropdown === 'branch') activeFilterDropdown = null">
                    <div class="flex items-center justify-between mb-1.5 px-1">
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Branch</label>
                        <button type="button" x-show="filters.branch_id !== ''" x-cloak @click="clearFilter('branch_id')" class="text-[10px] font-black text-themeBlue hover:underline uppercase tracking-wider">Clear</button>
                    </div>
                    <button type="button" @click="toggleFilterDropdown('branch')" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="optionLabel('branches', filters.branch_id, 'All Branches')"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeFilterDropdown === 'branch'" x-cloak x-transition class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="opt in options.branches" :key="opt.id">
                            <button type="button" @click="chooseFilter('branch_id', opt.id)" :class="filters.branch_id == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                <span x-text="opt.name"></span>
                                <template x-if="filters.branch_id == opt.id">
                                    <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Class Filter (Play..Ten) -->
                <div class="relative" @click.away="if (activeFilterDropdown === 'class') activeFilterDropdown = null">
                    <div class="flex items-center justify-between mb-1.5 px-1">
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Class</label>
                        <button type="button" x-show="filters.class_id !== ''" x-cloak @click="clearFilter('class_id')" class="text-[10px] font-black text-themeBlue hover:underline uppercase tracking-wider">Clear</button>
                    </div>
                    <button type="button" @click="toggleFilterDropdown('class')" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="optionLabel('classes', filters.class_id, 'All Classes')"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeFilterDropdown === 'class'" x-cloak x-transition class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="opt in options.classes" :key="opt.id">
                            <button type="button" @click="chooseFilter('class_id', opt.id)" :class="filters.class_id == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                <span x-text="opt.name"></span>
                                <template x-if="filters.class_id == opt.id">
                                    <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Session Scope Filter -->
                <div class="relative" @click.away="if (activeFilterDropdown === 'session') activeFilterDropdown = null">
                    <div class="flex items-center justify-between mb-1.5 px-1">
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Session Scope</label>
                        <button type="button" x-show="filters.session_year_id !== ''" x-cloak @click="clearFilter('session_year_id')" class="text-[10px] font-black text-themeBlue hover:underline uppercase tracking-wider">Clear</button>
                    </div>
                    <button type="button" @click="toggleFilterDropdown('session')" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="filters.session_year_id === 'all_time' ? 'All-Time Default Packages' : optionLabel('sessions', filters.session_year_id, 'All Scopes')"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeFilterDropdown === 'session'" x-cloak x-transition class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <button type="button" @click="chooseFilter('session_year_id', 'all_time')" :class="filters.session_year_id === 'all_time' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                            <span>All-Time (Applies Every Year)</span>
                            <template x-if="filters.session_year_id === 'all_time'">
                                <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <template x-for="opt in options.sessions" :key="opt.id">
                            <button type="button" @click="chooseFilter('session_year_id', opt.id)" :class="filters.session_year_id == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                <span x-text="opt.name"></span>
                                <template x-if="filters.session_year_id == opt.id">
                                    <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Status Filter (Option 2A Synced with Archived Tab) -->
                <div class="relative" @click.away="if (activeFilterDropdown === 'status') activeFilterDropdown = null">
                    <div class="flex items-center justify-between mb-1.5 px-1">
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Status</label>
                        <button type="button" x-show="filters.tab !== 'archived' && filters.status !== ''" x-cloak @click="clearFilter('status')" class="text-[10px] font-black text-themeBlue hover:underline uppercase tracking-wider">Clear</button>
                    </div>
                    <template x-if="filters.tab === 'archived'">
                        <button type="button" disabled aria-disabled="true" class="w-full h-11 px-3.5 bg-gray-100 dark:bg-themeDark/60 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-black text-gray-600 dark:text-gray-300 cursor-not-allowed opacity-80 text-left">
                            <span class="truncate">Archived</span>
                            <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                            </svg>
                        </button>
                    </template>
                    <template x-if="filters.tab !== 'archived'">
                        <div>
                            <button type="button" @click="toggleFilterDropdown('status')" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="optionLabel('statuses', filters.status, 'Active & Inactive (Default)')"></span>
                                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeFilterDropdown === 'status'" x-cloak x-transition class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                                <button type="button" @click="chooseFilter('status', '')" :class="filters.status === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span>Active &amp; Inactive (Default)</span>
                                    <template x-if="filters.status === ''">
                                        <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </template>
                                </button>
                                <template x-for="opt in options.statuses" :key="opt.id">
                                    <button type="button" @click="chooseFilter('status', opt.id)" :class="filters.status === opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                        <span x-text="opt.name"></span>
                                        <template x-if="filters.status === opt.id">
                                            <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </template>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center pt-1">
                <input type="text"
                       x-model.trim="filters.search"
                       placeholder="Search structure package name..."
                       class="w-full sm:flex-1 h-11 px-3.5 py-2.5 sm:px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-xs font-semibold text-gray-800 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                <div class="flex gap-2 w-full sm:w-auto">
                    <button type="submit"
                            :disabled="!schemaReady || isLoading"
                            class="flex-1 sm:flex-none h-11 px-5 sm:px-7 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-widest disabled:opacity-60">
                        Filter Structures
                    </button>
                    <button type="button"
                            @click="resetFilters()"
                            :disabled="!schemaReady || isLoading"
                            class="h-11 px-4 sm:px-5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider transition-all shrink-0">
                        Reset
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Directory Table Card (AGENTS.md Rule 9 Borderless) -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm overflow-hidden">
        <div class="flex items-center justify-between pb-3 mb-2 border-b border-gray-100 dark:border-white/[0.06]">
            <h2 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white"
                x-text="filters.tab === 'archived' ? 'Archived Fee Packages' : 'Configured Admission Packages'"></h2>
            <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400" x-text="structures.length + ' structure(s)'"></span>
        </div>

        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
            <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                <thead>
                    <tr class="!bg-transparent">
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] whitespace-nowrap">Structure &amp; Scope</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] text-center whitespace-nowrap">Version</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] whitespace-nowrap">First-Month Tuition</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] text-center whitespace-nowrap">Heads / Usage</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] text-right whitespace-nowrap">Total Gross</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] text-center whitespace-nowrap">Status</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.16em] text-right whitespace-nowrap">Action</th>
                    </tr>
                </thead>

                <!-- Skeleton Loading State (Rule 9) -->
                <tbody x-show="isLoading" x-cloak class="divide-y divide-gray-100 dark:divide-white/[0.06]">
                    @for($s = 0; $s < 4; $s++)
                        <tr class="animate-pulse">
                            <td class="py-0 px-0"><div class="h-4 w-52 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                            <td class="py-0 px-0"><div class="h-4 w-10 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                            <td class="py-0 px-0"><div class="h-4 w-28 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                            <td class="py-0 px-0"><div class="h-4 w-20 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                            <td class="py-0 px-0"><div class="h-4 w-20 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                            <td class="py-0 px-0"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                            <td class="py-0 px-0"><div class="h-4 w-28 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                        </tr>
                    @endfor
                </tbody>

                <!-- Data Rows -->
                <tbody x-show="!isLoading" class="divide-y divide-gray-100 dark:divide-white/[0.06]">
                    <template x-if="structures.length === 0">
                        <tr>
                            <td colspan="7" class="py-12 text-center">
                                <p class="text-sm font-bold text-gray-500 dark:text-gray-400"
                                   x-text="!schemaReady ? 'No admission structures available while schema migrations are pending.' : (filters.tab === 'archived' ? 'No archived fee structures matched the current filter criteria.' : 'No admission fee structures matched the current filter criteria.')"></p>
                            </td>
                        </tr>
                    </template>

                    <template x-for="st in structures" :key="'st-' + st.id">
                        <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                            <td class="py-0 px-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100 whitespace-nowrap" x-text="st.structure_name"></span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider whitespace-nowrap"
                                          :class="st.structure_type === 'promoted' ? 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen border border-emerald-200/70 dark:border-themeGreen/30' : 'bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue border border-indigo-200/70 dark:border-themeBlue/30'"
                                          x-text="st.structure_type === 'promoted' ? 'Promoted / Session' : 'New Admission'"></span>
                                </div>
                                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5 whitespace-nowrap">
                                    <span x-text="st.branch_name"></span>
                                    <span class="mx-1 text-gray-300 dark:text-gray-600">&middot;</span>
                                    <span x-text="'Class ' + st.class_name"></span>
                                    <span class="mx-1 text-gray-300 dark:text-gray-600">&middot;</span>
                                    <span :class="st.session_year_id ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-themeBlue font-semibold'"
                                          x-text="st.session_year_id ? ('Session ' + st.session_name + ' Override') : 'All Sessions (Default)'"></span>
                                </div>
                            </td>
                            <td class="py-0 px-0 text-center whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue font-mono font-black text-xs whitespace-nowrap" x-text="'v' + st.version"></span>
                            </td>
                            <td class="py-0 px-0 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider whitespace-nowrap"
                                      :class="st.includes_monthly_tuition ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-sky-200/60 dark:border-themeBlue/30' : 'bg-gray-100 dark:bg-themeDark text-gray-500 dark:text-gray-400'"
                                      x-text="st.includes_monthly_tuition ? ('Includes ' + st.tuition_month_name) : 'Excluded'"></span>
                            </td>
                            <td class="py-0 px-0 text-center text-xs font-mono font-bold text-gray-600 dark:text-gray-300 whitespace-nowrap">
                                <span x-text="st.items_count + ' heads'"></span>
                                <div class="text-[10px] text-gray-400 font-normal mt-0.5 whitespace-nowrap" x-text="st.invoices_count + ' invoice(s)'"></div>
                            </td>
                            <td class="py-0 px-0 text-right font-mono font-black text-sm text-themeGreen whitespace-nowrap" x-text="'৳ ' + st.total_amount"></td>
                            <td class="py-0 px-0 text-center whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider whitespace-nowrap"
                                      :class="statusBadgeClass(st.status)"
                                      x-text="st.status"></span>
                            </td>
                            <td class="py-0 px-0 whitespace-nowrap">
                                <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                    <!-- Quick View Modal -->
                                    <button type="button"
                                            @click="openQuickViewModal(st)"
                                            class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue flex items-center justify-center h-8 w-8 border border-gray-200 dark:border-white/[0.08] rounded-lg transition-all"
                                            title="Quick View Package">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </button>

                                    <!-- Versioned Edit (Creates vN+1) -->
                                    <button type="button"
                                            @click="openEditVersionModal(st)"
                                            class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue flex items-center justify-center h-8 w-8 border border-gray-200 dark:border-white/[0.08] rounded-lg transition-all"
                                            title="Edit as New Version">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                        </svg>
                                    </button>

                                    <!-- Clone to Promoted / Session Fee (1-click Option 1A, guarded Option 3A) -->
                                    <template x-if="st.structure_type !== 'promoted' && st.status !== 'Archived'">
                                        <button type="button"
                                                @click="openCloneModal(st)"
                                                class="px-2.5 h-8 rounded-lg bg-sky-50 hover:bg-themeBlue text-themeBlue hover:text-white border border-sky-200 dark:bg-themeBlue/15 dark:border-themeBlue/30 text-[10px] font-black uppercase tracking-wider transition-all whitespace-nowrap"
                                                title="Clone to Promoted / Session Fee (excludes Admission Fee)">
                                            Clone to Promoted
                                        </button>
                                    </template>

                                    @if(!empty($canGeneratePromotedInvoices))
                                        <!-- Generate Promoted Session Fee Invoices (Options 1B, 3A; Super Admin & Admin only) -->
                                        <template x-if="st.structure_type === 'promoted' && st.status === 'Active'">
                                            <button type="button"
                                                    @click="openPromotedInvoiceModal('single', st)"
                                                    class="px-2.5 h-8 rounded-lg bg-emerald-50 hover:bg-themeGreen text-themeGreen hover:text-white border border-emerald-200 dark:bg-themeGreen/15 dark:border-themeGreen/30 text-[10px] font-black uppercase tracking-wider transition-all whitespace-nowrap"
                                                    title="Preview and generate Promoted / Session Fee invoices">
                                                Generate Invoices
                                            </button>
                                        </template>
                                    @endif

                                    <!-- Activate -->
                                    <template x-if="st.status !== 'Active'">
                                        <button type="button"
                                                @click="activateStructure(st)"
                                                class="px-2.5 h-8 rounded-lg bg-emerald-50 hover:bg-themeGreen text-themeGreen hover:text-white border border-emerald-200 text-[10px] font-black uppercase tracking-wider transition-all">
                                            Activate
                                        </button>
                                    </template>

                                    <!-- Deactivate -->
                                    <template x-if="st.status === 'Active'">
                                        <button type="button"
                                                @click="deactivateStructure(st)"
                                                class="px-2.5 h-8 rounded-lg bg-amber-50 hover:bg-amber-500 text-amber-700 hover:text-white border border-amber-200 text-[10px] font-black uppercase tracking-wider transition-all">
                                            Deactivate
                                        </button>
                                    </template>

                                    <!-- Delete Unused Draft Only -->
                                    <template x-if="st.status === 'Inactive' && Number(st.invoices_count) === 0">
                                        <button type="button"
                                                @click="deleteDraftStructure(st)"
                                                class="action-btn text-red-600 hover:text-red-800 hover:border-red-600 flex items-center justify-center h-8 w-8 border border-gray-200 dark:border-white/[0.08] rounded-lg transition-all"
                                                title="Delete Unused Draft">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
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

    <!-- Create / Versioned-Edit Structure Modal (AGENTS.md Rule 3 & Rule 8 z-[9999]) -->
    <div x-show="modalOpen"
         x-cloak
         class="fixed inset-0 z-[9999] flex items-center justify-center bg-themeDark/40 backdrop-blur-md p-4 overflow-y-auto">
        <div @click.away="closeModal()"
             class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl w-full max-w-4xl my-6 overflow-hidden">

            <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-gray-900 dark:text-white uppercase tracking-wider"
                        x-text="isEditMode ? ('Edit Admission Structure (Creates v' + nextVersionNumber + ')') : 'Create Admission Fee Structure'"></h3>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5"
                       x-text="isEditMode ? 'Branch, Class, and Session scope remain locked; saving creates a new immutable version.' : 'Define scoped package details and head breakdown matching exact BCMath total.'"></p>
                </div>
                <button type="button" @click="closeModal()" class="text-gray-400 hover:text-rose-500 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form @submit.prevent="submitModal()" class="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
                <div x-show="modalError !== ''" x-cloak class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-950/30 px-4 py-3 text-xs font-bold text-rose-700 dark:text-rose-300" x-text="modalError"></div>

                <!-- Scope Selectors (Rule 7 Dropdowns without placeholder repetition) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- Modal Branch -->
                    <div class="relative" @click.away="if (activeModalDropdown === 'branch') activeModalDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-550 dark:text-gray-400 uppercase mb-1.5">Branch *</label>
                        <button type="button"
                                :disabled="isEditMode"
                                @click="if (!isEditMode) activeModalDropdown = (activeModalDropdown === 'branch' ? null : 'branch')"
                                :class="isEditMode ? 'opacity-60 cursor-not-allowed' : ''"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="optionLabel('branches', form.branch_id, 'Choose Branch')"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeModalDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-56 overflow-y-auto">
                            <template x-for="opt in options.branches" :key="'mb-' + opt.id">
                                <button type="button" @click="form.branch_id = opt.id; activeModalDropdown = null" :class="form.branch_id == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span x-text="opt.name"></span>
                                    <template x-if="form.branch_id == opt.id"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Modal Class (Play..Ten) -->
                    <div class="relative" @click.away="if (activeModalDropdown === 'class') activeModalDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-550 dark:text-gray-400 uppercase mb-1.5">Class *</label>
                        <button type="button"
                                :disabled="isEditMode"
                                @click="if (!isEditMode) activeModalDropdown = (activeModalDropdown === 'class' ? null : 'class')"
                                :class="isEditMode ? 'opacity-60 cursor-not-allowed' : ''"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="optionLabel('classes', form.class_id, 'Choose Class')"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeModalDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-56 overflow-y-auto">
                            <template x-for="opt in options.classes" :key="'mc-' + opt.id">
                                <button type="button" @click="form.class_id = opt.id; activeModalDropdown = null" :class="form.class_id == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span x-text="opt.name"></span>
                                    <template x-if="form.class_id == opt.id"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Modal Session Scope -->
                    <div class="relative" @click.away="if (activeModalDropdown === 'session') activeModalDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-550 dark:text-gray-400 uppercase mb-1.5">Session Scope</label>
                        <button type="button"
                                :disabled="isEditMode"
                                @click="if (!isEditMode) activeModalDropdown = (activeModalDropdown === 'session' ? null : 'session')"
                                :class="isEditMode ? 'opacity-60 cursor-not-allowed' : ''"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="form.session_year_id ? ('Session ' + optionLabel('sessions', form.session_year_id, '')) : 'All Sessions (Default)'"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeModalDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-56 overflow-y-auto">
                            <button type="button" @click="form.session_year_id = ''; activeModalDropdown = null" :class="form.session_year_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                <span>All-Time Package (No Specific Year)</span>
                                <template x-if="form.session_year_id === ''"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                            </button>
                            <template x-for="opt in options.sessions" :key="'ms-' + opt.id">
                                <button type="button" @click="form.session_year_id = opt.id; activeModalDropdown = null" :class="form.session_year_id == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span x-text="'Session ' + opt.name + ' Override'"></span>
                                    <template x-if="form.session_year_id == opt.id"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Scope & Immutability Note -->
                <div class="rounded-2xl border border-sky-100 dark:border-themeBlue/20 bg-sky-50/70 dark:bg-themeBlue/10 px-4 py-2.5 text-[11px] font-semibold text-gray-600 dark:text-gray-300">
                    <span x-show="!isEditMode">Keep scope as <strong class="text-themeBlue">All Sessions (Default)</strong> so this structure applies automatically across 2026 and future sessions. Select a specific session only to override a single year.</span>
                    <span x-show="isEditMode" x-cloak x-text="'Editing publishes immutable Version v' + nextVersionNumber + ' for future admissions only. Past invoices and receipts remain unaffected.'"></span>
                </div>

                <!-- Package Type, Title, Status -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                    <div class="sm:col-span-4 relative" @click.away="if (activeModalDropdown === 'type') activeModalDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5">Package Type *</label>
                        <button type="button"
                                :disabled="isEditMode"
                                @click="if (!isEditMode) activeModalDropdown = (activeModalDropdown === 'type' ? null : 'type')"
                                :class="isEditMode ? 'opacity-60 cursor-not-allowed' : ''"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="optionLabel('structureTypes', form.structure_type, 'New Admission')"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeModalDropdown === 'type'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1">
                            <template x-for="opt in options.structureTypes" :key="'mtp-' + opt.id">
                                <button type="button" @click="form.structure_type = opt.id; activeModalDropdown = null" :class="form.structure_type === opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span x-text="opt.name"></span>
                                    <template x-if="form.structure_type === opt.id"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                </button>
                            </template>
                        </div>
                    </div>

                    <div class="sm:col-span-5">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5">Structure Package Name *</label>
                        <input type="text" x-model.trim="form.structure_name" placeholder="e.g. Play Admission Fee or Play Session Fee" class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-white focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all" required>
                    </div>

                    <div class="sm:col-span-3 relative" @click.away="if (activeModalDropdown === 'status') activeModalDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5">Status *</label>
                        <button type="button" @click="activeModalDropdown = (activeModalDropdown === 'status' ? null : 'status')" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span x-text="form.status"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeModalDropdown === 'status'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1">
                            <template x-for="opt in options.formStatuses" :key="'mst-' + opt.id">
                                <button type="button" @click="form.status = opt.id; activeModalDropdown = null" :class="form.status === opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span x-text="opt.name"></span>
                                    <template x-if="form.status === opt.id"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- First-Month Tuition + Replace Active -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-center p-4 rounded-2xl bg-gray-50/70 dark:bg-themeDark/50 border border-gray-100 dark:border-white/[0.06]">
                    <label class="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-gray-800 dark:text-gray-200">
                        <input type="checkbox" x-model="form.includes_monthly_tuition" class="w-4 h-4 rounded border-gray-300 text-themeBlue focus:ring-themeBlue">
                        <span>Includes First-Month Tuition</span>
                    </label>

                    <div class="relative" x-show="form.includes_monthly_tuition" x-cloak @click.away="if (activeModalDropdown === 'month') activeModalDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-550 dark:text-gray-400 uppercase mb-1">Tuition Month *</label>
                        <button type="button" @click="activeModalDropdown = (activeModalDropdown === 'month' ? null : 'month')" class="w-full h-10 px-3 bg-white dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span x-text="optionLabel('months', form.tuition_month_number, 'Choose Month')"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeModalDropdown === 'month'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto">
                            <template x-for="opt in options.months" :key="'mmo-' + opt.id">
                                <button type="button" @click="form.tuition_month_number = opt.id; activeModalDropdown = null" :class="form.tuition_month_number == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                    <span x-text="opt.name"></span>
                                    <template x-if="form.tuition_month_number == opt.id"><svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                </button>
                            </template>
                        </div>
                    </div>

                    <label class="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-gray-700 dark:text-gray-300" x-show="form.status === 'Active'">
                        <input type="checkbox" x-model="form.replace_active" class="w-4 h-4 rounded border-gray-300 text-themeGreen focus:ring-themeGreen">
                        <span>Replace any existing Active structure in this scope</span>
                    </label>
                </div>

                <!-- Dynamic Fee Head Repeater -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h4 class="text-xs font-black uppercase tracking-wider text-gray-800 dark:text-white">Fee Heads Breakdown</h4>
                            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Exact sum of all heads equals the Structure Total Gross.</p>
                        </div>
                        <button type="button" @click="addHead()" class="h-9 px-4 bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue hover:bg-themeBlue hover:text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">
                            + Add Fee Head
                        </button>
                    </div>

                    <template x-for="(item, idx) in form.items" :key="'head-row-' + idx">
                        <div class="p-3.5 rounded-2xl border border-gray-150 dark:border-white/[0.08] bg-gray-50/40 dark:bg-themeDark/30 grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <!-- Fee Category Dropdown (Rule 7) -->
                            <div class="md:col-span-3 relative" @click.away="if (activeHeadDropdown === idx) activeHeadDropdown = null">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 uppercase mb-1">Category *</label>
                                <button type="button" @click="activeHeadDropdown = (activeHeadDropdown === idx ? null : idx)" class="w-full h-10 px-3 bg-white dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 text-left">
                                    <span class="truncate" x-text="optionLabel('categories', item.fee_category_id, 'Choose Category')"></span>
                                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="activeHeadDropdown === idx" x-cloak class="absolute z-50 w-full mt-1 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto">
                                    <template x-for="cat in options.categories" :key="'cat-' + idx + '-' + cat.id">
                                        <button type="button" @click="item.fee_category_id = cat.id; activeHeadDropdown = null" :class="item.fee_category_id == cat.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45">
                                            <span x-text="cat.name"></span>
                                            <template x-if="item.fee_category_id == cat.id"><svg class="w-3 h-3 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></template>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <!-- Head Name -->
                            <div class="md:col-span-3">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 uppercase mb-1">Head Name *</label>
                                <input type="text" x-model.trim="item.head_name" placeholder="e.g. Admission Registration" class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy text-xs font-semibold text-gray-800 dark:text-white focus:outline-none focus:border-themeBlue" required>
                            </div>

                            <!-- Amount -->
                            <div class="md:col-span-2">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 uppercase mb-1">Amount (৳) *</label>
                                <input type="text" inputmode="decimal" x-model="item.amount" placeholder="0.00" class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy text-xs font-mono font-bold text-gray-900 dark:text-white text-right focus:outline-none focus:border-themeBlue" required>
                            </div>

                            <!-- Flags -->
                            <div class="md:col-span-3 flex flex-wrap items-center gap-3 pb-1.5">
                                <label class="flex items-center gap-1.5 text-[11px] font-bold text-gray-700 dark:text-gray-300 cursor-pointer">
                                    <input type="checkbox" x-model="item.is_discountable" class="w-3.5 h-3.5 rounded text-themeBlue">
                                    <span>Discountable</span>
                                </label>
                                <label class="flex items-center gap-1.5 text-[11px] font-bold text-themeBlue cursor-pointer">
                                    <input type="checkbox" x-model="item.is_tuition_head" class="w-3.5 h-3.5 rounded text-themeBlue">
                                    <span>Tuition Head</span>
                                </label>
                            </div>

                            <!-- Remove -->
                            <div class="md:col-span-1 flex justify-end pb-1">
                                <button type="button"
                                        @click="removeHead(idx)"
                                        :disabled="form.items.length <= 1"
                                        class="h-8 w-8 rounded-lg border border-rose-200 dark:border-rose-500/30 text-rose-600 hover:bg-rose-50 flex items-center justify-center disabled:opacity-40">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Live Total Preview & Notes -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-3 border-t border-gray-100 dark:border-white/[0.06]">
                    <div class="flex-1">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 uppercase mb-1">Optional Notes</label>
                        <input type="text" x-model.trim="form.notes" placeholder="Optional internal remarks" class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-xs font-semibold text-gray-800 dark:text-white focus:outline-none focus:border-themeBlue">
                    </div>
                    <div class="px-4 py-2.5 rounded-2xl bg-indigo-50/70 dark:bg-themeBlue/10 border border-indigo-100 dark:border-themeBlue/20 text-right">
                        <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Computed Total Gross</div>
                        <div class="text-lg font-black font-mono text-themeGreen" x-text="'৳ ' + computedTotalString()"></div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-white/[0.06]">
                    <button type="button" @click="closeModal()" class="h-11 px-5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 text-xs font-black uppercase tracking-wider transition-all">Cancel</button>
                    <button type="submit"
                            :disabled="isSubmitting"
                            class="h-11 px-8 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all disabled:opacity-60">
                        <span x-show="!isSubmitting" x-text="isEditMode ? 'Save as Version v' + nextVersionNumber : 'Create Structure'"></span>
                        <span x-show="isSubmitting" x-cloak>Saving...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Quick View Structure Modal (Compact Popover, AGENTS.md Rule 3 & Rule 8 z-[9999]) -->
    <div id="quickViewModal"
         x-show="quickViewModalOpen"
         x-cloak
         @keydown.escape.window="if (quickViewModalOpen) closeQuickViewModal()"
         class="fixed inset-0 z-[9999] flex items-center justify-center bg-themeDark/40 backdrop-blur-md p-4 overflow-y-auto">
        <div @click.away="closeQuickViewModal()"
             class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl w-full max-w-xl my-6 overflow-hidden">

            <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-lg font-black text-gray-900 dark:text-white tracking-tight" x-text="quickViewItem ? quickViewItem.structure_name : ''"></h3>
                        <span class="px-2 py-0.5 rounded-lg bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue font-mono font-black text-[10px]"
                              x-text="quickViewItem ? ('v' + quickViewItem.version) : ''"></span>
                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider"
                              :class="quickViewItem ? statusBadgeClass(quickViewItem.status) : ''"
                              x-text="quickViewItem ? quickViewItem.status : ''"></span>
                    </div>
                    <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-1"
                       x-text="quickViewItem ? (quickViewItem.branch_name + ' · Class ' + quickViewItem.class_name + ' · ' + (quickViewItem.session_year_id ? ('Session ' + quickViewItem.session_name + ' Override') : 'All Sessions (Default)')) : ''"></p>
                </div>
                <button type="button" @click="closeQuickViewModal()" class="h-8 w-8 rounded-xl border border-gray-200 dark:border-white/[0.08] flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white flex-shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="p-6 space-y-4">
                <div class="grid grid-cols-3 gap-3">
                    <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2.5">
                        <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Scope</div>
                        <div class="text-xs font-bold mt-0.5 truncate"
                             :class="quickViewItem && quickViewItem.session_year_id ? 'text-amber-600 dark:text-amber-400' : 'text-themeBlue'"
                             x-text="quickViewItem ? (quickViewItem.session_year_id ? ('Session ' + quickViewItem.session_name) : 'All Sessions') : ''"></div>
                    </div>
                    <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2.5">
                        <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">First Tuition</div>
                        <div class="text-xs font-bold text-gray-800 dark:text-gray-100 mt-0.5 truncate"
                             x-text="quickViewItem ? (quickViewItem.includes_monthly_tuition ? quickViewItem.tuition_month_name : 'Excluded') : ''"></div>
                    </div>
                    <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2.5 text-right">
                        <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Total Gross</div>
                        <div class="text-sm font-mono font-black text-themeGreen mt-0.5"
                             x-text="quickViewItem ? ('৳ ' + quickViewItem.total_amount) : ''"></div>
                    </div>
                </div>

                <template x-if="quickViewItem && quickViewItem.notes">
                    <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-gray-50/50 dark:bg-themeDark/40 px-3.5 py-2 text-xs font-medium text-gray-600 dark:text-gray-300" x-text="quickViewItem.notes"></div>
                </template>

                <div class="rounded-2xl border border-gray-100 dark:border-white/[0.08] overflow-hidden">
                    <div class="max-h-72 overflow-y-auto">
                        <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-gray-50/80 dark:[&>thead>tr>th]:!bg-themeDark/70 [&>thead>tr>th]:!py-2 [&>thead>tr>th]:!px-3 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-100 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-2 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.05] [&>tbody>tr:last-child>td]:!border-b-0">
                            <thead>
                                <tr class="!bg-transparent">
                                    <th class="!bg-transparent text-[9px] font-black text-gray-400 uppercase tracking-widest text-center w-10">#</th>
                                    <th class="!bg-transparent text-[9px] font-black text-gray-400 uppercase tracking-widest">Fee Head</th>
                                    <th class="!bg-transparent text-[9px] font-black text-gray-400 uppercase tracking-widest">Category</th>
                                    <th class="!bg-transparent text-[9px] font-black text-gray-400 uppercase tracking-widest text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, idx) in (quickViewItem ? quickViewItem.items : [])" :key="'qvi-' + item.id">
                                    <tr class="hover:bg-gray-50/60 dark:hover:bg-themeDark/30">
                                        <td class="text-center font-mono font-bold text-xs text-gray-400" x-text="idx + 1"></td>
                                        <td>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-xs font-bold text-gray-900 dark:text-gray-100" x-text="item.head_name"></span>
                                                <template x-if="item.is_tuition_head">
                                                    <span class="px-1.5 py-0.5 rounded bg-sky-100 dark:bg-themeBlue/20 text-[9px] font-black uppercase text-themeBlue">Tuition</span>
                                                </template>
                                                <template x-if="!item.is_discountable">
                                                    <span class="px-1.5 py-0.5 rounded bg-gray-150 dark:bg-gray-800 text-[9px] font-black uppercase text-gray-500">Locked</span>
                                                </template>
                                            </div>
                                        </td>
                                        <td class="text-xs font-semibold text-gray-500 dark:text-gray-400 whitespace-nowrap" x-text="item.category_name"></td>
                                        <td class="text-right font-mono font-bold text-xs text-gray-900 dark:text-white whitespace-nowrap" x-text="'৳ ' + item.amount"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-gray-100 dark:border-white/[0.06]">
                    <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400"
                          x-text="quickViewItem ? (quickViewItem.items_count + ' head(s) · ' + quickViewItem.invoices_count + ' invoice(s)') : ''"></span>
                    <div class="flex items-center gap-2.5">
                        <button type="button"
                                @click="editFromQuickView()"
                                class="h-10 px-4 rounded-xl bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-sky-200 dark:border-themeBlue/30 text-[10px] font-black uppercase tracking-widest hover:bg-themeBlue hover:text-white transition-all"
                                x-text="quickViewItem ? ('Edit as v' + (Number(quickViewItem.version) + 1)) : 'Edit'"></button>
                        <button type="button"
                                @click="closeQuickViewModal()"
                                class="h-10 px-5 rounded-xl border-2 border-gray-100 dark:border-gray-800 text-xs font-black uppercase tracking-widest text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark transition-all">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Clone to Promoted / Session Fee Modal (Teleported Glassmorphic Modal, Option 1A) -->
    <template x-teleport="body">
        <div x-show="cloneModalOpen"
             x-cloak
             @keydown.escape.window="if (cloneModalOpen && !isCloning) closeCloneModal()"
             class="!m-0 fixed inset-0 w-screen h-screen z-[9999] flex items-center justify-center bg-themeDark/50 backdrop-blur-md p-4">
            <div @click.away="if (!isCloning) closeCloneModal()"
                 class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-start justify-between gap-4 flex-shrink-0">
                    <div>
                        <h3 class="text-base font-black text-gray-900 dark:text-white uppercase tracking-wider">Clone to Promoted / Session Fee</h3>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5"
                           x-text="cloneSource ? ('From ' + cloneSource.structure_name + ' (v' + cloneSource.version + ') · Admission Fee excluded automatically') : ''"></p>
                    </div>
                    <button type="button" @click="closeCloneModal()" :disabled="isCloning" class="h-8 w-8 rounded-xl border border-gray-200 dark:border-white/[0.08] flex items-center justify-center text-gray-400 hover:text-rose-500 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form @submit.prevent="submitCloneModal()" class="p-6 space-y-4 overflow-y-auto">
                    <input type="hidden" name="discountable_item_ids_present" value="1">
                    <div x-show="cloneError !== ''" x-cloak class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-950/30 px-4 py-3 text-xs font-bold text-rose-700 dark:text-rose-300" x-text="cloneError"></div>

                    <div class="rounded-2xl border border-emerald-200/70 dark:border-themeGreen/25 bg-emerald-50/60 dark:bg-themeGreen/10 px-4 py-3 text-xs font-semibold text-gray-700 dark:text-gray-200">
                        All non-admission heads are copied in exact <span class="font-mono font-black">sort_order</span> sequence. Any <strong class="text-themeGreen">Admission Fee</strong> head is excluded automatically.
                    </div>

                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5">Promoted Package Name *</label>
                        <input type="text" x-model.trim="cloneForm.structure_name" maxlength="150" required
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <!-- Option 1C: Discountable Heads Checklist -->
                    <div class="rounded-2xl border border-amber-200/80 dark:border-amber-500/25 bg-amber-50/40 dark:bg-amber-950/15 overflow-hidden">
                        <div class="px-4 py-2.5 border-b border-amber-200/60 dark:border-amber-500/20 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[10px] font-black uppercase tracking-widest text-amber-800 dark:text-amber-300">Discountable Heads on Promoted Package</span>
                            <span class="px-2 py-0.5 rounded-lg bg-amber-100 dark:bg-amber-900/40 text-amber-900 dark:text-amber-200 font-mono text-[10px] font-black"
                                  x-text="'Max Discountable: ৳' + cloneMaxDiscountableFormatted()"></span>
                        </div>
                        <div class="max-h-52 overflow-y-auto divide-y divide-amber-100/80 dark:divide-white/[0.06]">
                            <template x-for="item in cloneEligibleHeads()" :key="'clh-' + item.id">
                                <label class="px-4 py-2 flex items-center justify-between gap-3 text-xs transition-colors"
                                       :class="item.is_tuition_head ? 'opacity-65 cursor-not-allowed bg-gray-50/60 dark:bg-themeDark/30' : 'cursor-pointer hover:bg-amber-100/40 dark:hover:bg-themeDark/40'">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <input type="checkbox"
                                               :value="item.id"
                                               :checked="!item.is_tuition_head && cloneForm.discountable_item_ids.includes(Number(item.id))"
                                               :disabled="item.is_tuition_head"
                                               @change="toggleCloneDiscountHead(item.id, $event.target.checked)"
                                               class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-themeBlue focus:ring-themeBlue disabled:cursor-not-allowed">
                                        <span class="font-mono text-[10px] font-bold text-gray-400 w-6 flex-shrink-0" x-text="'#' + item.sort_order"></span>
                                        <span class="font-bold text-gray-800 dark:text-gray-100 truncate" x-text="item.head_name"></span>
                                        <span x-show="item.is_tuition_head" class="px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-800 text-[9px] font-black uppercase tracking-wider text-gray-600 dark:text-gray-300 flex-shrink-0">Tuition locked</span>
                                    </div>
                                    <span class="font-mono font-bold text-gray-700 dark:text-gray-200 flex-shrink-0" x-text="'৳ ' + item.amount"></span>
                                </label>
                            </template>
                        </div>
                    </div>

                    <div class="space-y-2.5 pt-1">
                        <label class="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-gray-700 dark:text-gray-200">
                            <input type="checkbox" x-model="cloneForm.activate_now" class="w-4 h-4 rounded border-gray-300 text-themeGreen focus:ring-themeGreen">
                            <span>Activate immediately for promoted students</span>
                        </label>
                        <label x-show="cloneForm.activate_now" class="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-gray-700 dark:text-gray-300">
                            <input type="checkbox" x-model="cloneForm.replace_active" class="w-4 h-4 rounded border-gray-300 text-themeBlue focus:ring-themeBlue">
                            <span>Replace any existing Active Promoted structure in this scope</span>
                        </label>
                        @if(!empty($canGeneratePromotedInvoices))
                            <label x-show="cloneForm.activate_now" class="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-gray-700 dark:text-gray-300">
                                <input type="checkbox" x-model="cloneForm.open_invoice_preview" class="w-4 h-4 rounded border-gray-300 text-themeGreen focus:ring-themeGreen">
                                <span>Open invoice preview right after Clone</span>
                            </label>
                        @endif
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100 dark:border-white/[0.06]">
                        <button type="button" @click="closeCloneModal()" :disabled="isCloning"
                                class="h-11 px-5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 text-xs font-black uppercase tracking-wider transition-all">
                            Cancel
                        </button>
                        <button type="submit" :disabled="isCloning"
                                class="h-11 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg transition-all disabled:opacity-60">
                            <span x-show="!isCloning">Clone Package</span>
                            <span x-show="isCloning" x-cloak>Cloning...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    @if(!empty($canGeneratePromotedInvoices))
        <!-- Promoted Session Fee Invoice Preview & Generate Modal (Teleported Glassmorphic, Options 1B, 2B, 3A) -->
        <template x-teleport="body">
            <div x-show="promoGenModalOpen"
                 x-cloak
                 @keydown.escape.window="if (promoGenModalOpen && !isPromoGenRunning) closePromotedInvoiceModal()"
                 class="!m-0 fixed inset-0 w-screen h-screen z-[9999] flex items-center justify-center bg-themeDark/50 backdrop-blur-md p-4">
                <div @click.away="if (!isPromoGenRunning) closePromotedInvoiceModal()"
                     class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden">
                    <!-- Sticky Header -->
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-start justify-between gap-4 flex-shrink-0">
                        <div class="min-w-0">
                            <h3 class="text-base font-black text-gray-900 dark:text-white uppercase tracking-wider"
                                x-text="promoGenMode === 'all' ? 'Generate All Pending Promoted Invoices' : 'Generate Promoted / Session Fee Invoices'"></h3>
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5 truncate"
                               x-text="promoGenMode === 'single' && promoGenStructure ? (promoGenStructure.structure_name + ' (v' + promoGenStructure.version + ') · ' + promoGenStructure.branch_name + ' · Class ' + promoGenStructure.class_name) : 'Dry-run preview across all active Promoted / Session Fee packages before committing invoices.'"></p>
                        </div>
                        <button type="button" @click="closePromotedInvoiceModal()" :disabled="isPromoGenRunning"
                                class="h-8 w-8 rounded-xl border border-gray-200 dark:border-white/[0.08] flex items-center justify-center text-gray-400 hover:text-rose-500 transition-colors flex-shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Scrollable Body -->
                    <div class="p-6 space-y-5 overflow-y-auto flex-1">
                        <!-- Scope Controls (Rule-7 Custom Alpine Dropdowns) -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                            <!-- Session Scope -->
                            <div class="relative" @click.away="if (activePromoDropdown === 'session') activePromoDropdown = null">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 px-1">Target Session</label>
                                <template x-if="promoGenMode === 'single' && promoGenStructure && promoGenStructure.session_year_id">
                                    <button type="button" disabled aria-disabled="true"
                                            class="w-full h-11 px-3.5 bg-gray-100 dark:bg-themeDark/60 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-black text-gray-600 dark:text-gray-300 cursor-not-allowed opacity-80 text-left">
                                        <span class="truncate" x-text="'Session ' + promoGenStructure.session_name"></span>
                                        <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                        </svg>
                                    </button>
                                </template>
                                <template x-if="!(promoGenMode === 'single' && promoGenStructure && promoGenStructure.session_year_id)">
                                    <div>
                                        <button type="button" @click="activePromoDropdown = activePromoDropdown === 'session' ? null : 'session'" :disabled="isPromoGenRunning"
                                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark/40 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                            <span class="truncate" x-text="optionLabel('sessions', promoGenFilters.session_year_id, 'Latest Session')"></span>
                                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                        </button>
                                        <div x-show="activePromoDropdown === 'session'" x-cloak x-transition
                                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto">
                                            <template x-for="opt in options.sessions" :key="'pg-s-' + opt.id">
                                                <button type="button" @click="choosePromoFilter('session_year_id', opt.id)"
                                                        :class="String(promoGenFilters.session_year_id) === String(opt.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                                    <span x-text="'Session ' + opt.name"></span>
                                                    <template x-if="String(promoGenFilters.session_year_id) === String(opt.id)">
                                                        <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                    </template>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- Branch Filter (All Mode only) -->
                            <template x-if="promoGenMode === 'all'">
                                <div class="relative" @click.away="if (activePromoDropdown === 'branch') activePromoDropdown = null">
                                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 px-1">Branch Scope</label>
                                    <button type="button" @click="activePromoDropdown = activePromoDropdown === 'branch' ? null : 'branch'" :disabled="isPromoGenRunning"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark/40 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                        <span class="truncate" x-text="optionLabel('branches', promoGenFilters.branch_id, 'All Branches')"></span>
                                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="activePromoDropdown === 'branch'" x-cloak x-transition
                                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto">
                                        <button type="button" @click="choosePromoFilter('branch_id', '')"
                                                :class="promoGenFilters.branch_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                            <span>All Branches</span>
                                        </button>
                                        <template x-for="opt in options.branches" :key="'pg-b-' + opt.id">
                                            <button type="button" @click="choosePromoFilter('branch_id', opt.id)"
                                                    :class="String(promoGenFilters.branch_id) === String(opt.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                                <span x-text="opt.name"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <!-- Class Filter (All Mode only) -->
                            <template x-if="promoGenMode === 'all'">
                                <div class="relative" @click.away="if (activePromoDropdown === 'class') activePromoDropdown = null">
                                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 px-1">Class Scope</label>
                                    <button type="button" @click="activePromoDropdown = activePromoDropdown === 'class' ? null : 'class'" :disabled="isPromoGenRunning"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark/40 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                        <span class="truncate" x-text="optionLabel('classes', promoGenFilters.class_id, 'All Classes')"></span>
                                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="activePromoDropdown === 'class'" x-cloak x-transition
                                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto">
                                        <button type="button" @click="choosePromoFilter('class_id', '')"
                                                :class="promoGenFilters.class_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                            <span>All Classes</span>
                                        </button>
                                        <template x-for="opt in options.classes" :key="'pg-c-' + opt.id">
                                            <button type="button" @click="choosePromoFilter('class_id', opt.id)"
                                                    :class="String(promoGenFilters.class_id) === String(opt.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                                <span x-text="opt.name"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <!-- Fixed Info Pill (Single Mode) -->
                            <template x-if="promoGenMode === 'single' && promoGenStructure">
                                <div class="sm:col-span-2 flex items-end">
                                    <div class="w-full h-11 px-4 rounded-xl border border-emerald-200/70 dark:border-themeGreen/25 bg-emerald-50/60 dark:bg-themeGreen/10 flex items-center justify-between gap-2 text-xs font-semibold text-gray-700 dark:text-gray-200">
                                        <span class="truncate" x-text="'Scope: ' + promoGenStructure.branch_name + ' · Class ' + promoGenStructure.class_name"></span>
                                        <span class="font-mono font-black text-themeGreen whitespace-nowrap" x-text="'৳ ' + promoGenStructure.total_amount"></span>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Error Alert -->
                        <div x-show="promoGenError !== ''" x-cloak
                             class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-950/30 px-4 py-3 text-xs font-bold text-rose-700 dark:text-rose-300"
                             x-text="promoGenError"></div>

                        <!-- Post-Run Commit Result -->
                        <div x-show="promoGenResult !== null" x-cloak
                             class="rounded-2xl border border-emerald-200 dark:border-themeGreen/30 bg-emerald-50/80 dark:bg-themeGreen/15 px-4 py-3.5 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-black text-themeGreen uppercase tracking-wider"
                                   x-text="promoGenResult ? promoGenResult.message : ''"></p>
                                <span class="font-mono text-xs font-black text-gray-700 dark:text-gray-200"
                                      x-text="promoGenResult ? ('Committed: ' + promoGenResult.committed + ' · Failed: ' + promoGenResult.failed) : ''"></span>
                            </div>
                            <template x-if="promoGenResult && Array.isArray(promoGenResult.errors) && promoGenResult.errors.length > 0">
                                <div class="rounded-xl bg-white/80 dark:bg-themeDark/50 border border-rose-200/70 dark:border-rose-500/30 p-3 space-y-1 max-h-28 overflow-y-auto">
                                    <template x-for="errItem in promoGenResult.errors" :key="'pg-err-' + errItem.student_id">
                                        <p class="text-[11px] font-semibold text-rose-700 dark:text-rose-300"
                                           x-text="'Student #' + errItem.student_id + ': ' + errItem.message"></p>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <!-- Override Warning Banner -->
                        <div x-show="promoGenPreview && promoGenPreview.override_warning" x-cloak
                             class="rounded-2xl border border-amber-300 dark:border-amber-500/35 bg-amber-50 dark:bg-amber-950/30 px-4 py-3 text-xs font-bold text-amber-800 dark:text-amber-300"
                             x-text="promoGenPreview ? promoGenPreview.override_warning : ''"></div>

                        <!-- Skeleton Loading -->
                        <div x-show="isPromoGenLoading" x-cloak class="space-y-4 animate-pulse">
                            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                            </div>
                            <div class="h-32 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                        </div>

                        <!-- Dry-Run KPI Summary Cards & Breakdown -->
                        <div x-show="!isPromoGenLoading && promoGenPreview" x-cloak class="space-y-4">
                            <p x-show="promoGenResult !== null" x-cloak
                               class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 px-1">
                                Preview snapshot before run &mdash; parent table invoice counts have been refreshed.
                            </p>
                            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                                <div class="rounded-2xl border border-gray-200 dark:border-white/[0.08] bg-gray-50/70 dark:bg-themeDark/40 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">Eligible</div>
                                    <div class="text-xl font-black font-mono text-gray-900 dark:text-white mt-1" x-text="promoGenPreview ? promoGenPreview.totals.eligible : 0"></div>
                                    <div class="text-[10px] font-semibold text-gray-400 mt-0.5" x-text="promoGenPreview ? ('Has pkg: ' + promoGenPreview.totals.skipped_existing_package) : ''"></div>
                                </div>
                                <div class="rounded-2xl border border-indigo-200/70 dark:border-themeBlue/30 bg-indigo-50/60 dark:bg-themeBlue/10 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-themeBlue">Full Issue</div>
                                    <div class="text-xl font-black font-mono text-themeBlue mt-1" x-text="promoGenPreview ? promoGenPreview.totals.will_issue_full : 0"></div>
                                    <div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5" x-text="promoGenPreview ? ('No struct: ' + promoGenPreview.totals.skipped_no_promoted_structure) : ''"></div>
                                </div>
                                <div class="rounded-2xl border border-amber-200/80 dark:border-amber-500/30 bg-amber-50/60 dark:bg-amber-950/20 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300">Cancel Unpaid Jan</div>
                                    <div class="text-xl font-black font-mono text-amber-700 dark:text-amber-300 mt-1" x-text="promoGenPreview ? promoGenPreview.totals.will_cancel_unpaid_monthly : 0"></div>
                                    <div class="text-[10px] font-mono font-semibold text-amber-600 dark:text-amber-400 mt-0.5" x-text="promoGenPreview ? ('৳ ' + promoGenPreview.totals.cancelled_monthly_total) : '৳ 0.00'"></div>
                                </div>
                                <div class="rounded-2xl border border-sky-200/80 dark:border-sky-500/30 bg-sky-50/60 dark:bg-sky-950/20 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-sky-700 dark:text-sky-300">Excl. Paid Tuition</div>
                                    <div class="text-xl font-black font-mono text-sky-700 dark:text-sky-300 mt-1" x-text="promoGenPreview ? promoGenPreview.totals.will_exclude_paid_tuition : 0"></div>
                                    <div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">Tuition skipped</div>
                                </div>
                                <div class="rounded-2xl border border-emerald-200/80 dark:border-themeGreen/30 bg-emerald-50/70 dark:bg-themeGreen/10 p-3.5 col-span-2 lg:col-span-1">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-themeGreen">Projected Total</div>
                                    <div class="text-lg font-black font-mono text-themeGreen mt-1 whitespace-nowrap" x-text="promoGenPreview ? ('৳ ' + promoGenPreview.totals.expected_gross_total) : '৳ 0.00'"></div>
                                    <div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5" x-text="promoGenPreview ? ('Pending: ' + promoGenPreview.totals.pending_count) : ''"></div>
                                </div>
                            </div>

                            <!-- Per-Class Breakdown Table -->
                            <div class="rounded-2xl border border-gray-200 dark:border-white/[0.08] overflow-x-auto">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-gray-50 dark:bg-themeDark/70 border-b border-gray-200 dark:border-white/[0.08]">
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 whitespace-nowrap">Branch | Class</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Promoted</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Has Pkg</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Full</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Cancel Jan</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Excl. Paid</th>
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-right whitespace-nowrap">Projected</th>
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 whitespace-nowrap">Effective Structure</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-white/[0.06]">
                                        <template x-if="!promoGenPreview || promoGenPreview.rows.length === 0">
                                            <tr>
                                                <td colspan="8" class="py-8 text-center text-xs font-bold text-gray-500 dark:text-gray-400">
                                                    No active promoted students matched this scope and session.
                                                </td>
                                            </tr>
                                        </template>
                                        <template x-for="row in (promoGenPreview ? promoGenPreview.rows : [])" :key="'pg-row-' + row.branch_id + '-' + row.class_id">
                                            <tr class="hover:bg-gray-50/70 dark:hover:bg-themeDark/30">
                                                <td class="py-2.5 px-3 text-xs font-bold text-gray-800 dark:text-gray-100 whitespace-nowrap" x-text="row.scope"></td>
                                                <td class="py-2.5 px-2 text-xs font-mono font-bold text-gray-700 dark:text-gray-200 text-center" x-text="row.students"></td>
                                                <td class="py-2.5 px-2 text-xs font-mono text-gray-500 dark:text-gray-400 text-center" x-text="row.existing_pkg"></td>
                                                <td class="py-2.5 px-2 text-xs font-mono font-bold text-themeBlue text-center" x-text="row.full"></td>
                                                <td class="py-2.5 px-2 text-xs font-mono font-bold text-amber-600 dark:text-amber-400 text-center" x-text="row.cancel_jan"></td>
                                                <td class="py-2.5 px-2 text-xs font-mono font-bold text-sky-600 dark:text-sky-400 text-center" x-text="row.excl_jan"></td>
                                                <td class="py-2.5 px-3 text-xs font-mono font-black text-themeGreen text-right whitespace-nowrap" x-text="'৳ ' + row.expected"></td>
                                                <td class="py-2.5 px-3 text-[11px] font-semibold text-gray-600 dark:text-gray-300 whitespace-nowrap" x-text="row.status"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Sticky Footer -->
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3 flex-shrink-0 bg-gray-50/60 dark:bg-themeDark/30">
                        <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                            Dry-run makes zero changes until you confirm. Re-running skips students who already have an active package.
                        </span>
                        <div class="flex items-center gap-2.5">
                            <button type="button" @click="closePromotedInvoiceModal()" :disabled="isPromoGenRunning"
                                    class="h-11 px-5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 text-xs font-black uppercase tracking-wider transition-all">
                                Close
                            </button>
                            <button type="button"
                                    @click="confirmGeneratePromotedInvoices()"
                                    :disabled="isPromoGenLoading || isPromoGenRunning || !promoGenPreview || Number((promoGenPreview.totals || {}).pending_count || 0) === 0 || Boolean(promoGenPreview.has_override_mismatch) || (promoGenResult !== null && Number(promoGenResult.failed || 0) === 0)"
                                    :class="(!isPromoGenRunning && isPromoGenCompleted()) ? 'bg-emerald-600 dark:bg-themeGreen/80 text-white cursor-not-allowed opacity-90 shadow-sm' : 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-md hover:shadow-lg disabled:opacity-50 disabled:cursor-not-allowed'"
                                    class="h-11 px-6 rounded-xl text-xs font-black uppercase tracking-widest transition-all whitespace-nowrap inline-flex items-center justify-center gap-1.5">
                                <span x-show="!isPromoGenRunning && !isPromoGenCompleted()">Confirm &amp; Generate Invoices</span>
                                <span x-show="!isPromoGenRunning && isPromoGenCompleted()" x-cloak class="inline-flex items-center gap-1.5">
                                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    <span>Generated</span>
                                </span>
                                <span x-show="isPromoGenRunning" x-cloak>Generating...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    @endif

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
    window.admissionStructureConsole = function(config) {
        return {
            schemaReady: Boolean(config.schemaReady),
            canGeneratePromotedInvoices: Boolean(config.canGeneratePromotedInvoices),
            structures: config.structures || [],
            options: config.options,
            filters: { ...config.initialFilters },
            activeFilterDropdown: null,
            activeModalDropdown: null,
            activeHeadDropdown: null,
            activePromoDropdown: null,
            quickViewModalOpen: false,
            quickViewItem: null,
            cloneModalOpen: false,
            cloneSource: null,
            isCloning: false,
            cloneError: '',
            cloneForm: {
                structure_name: '',
                activate_now: true,
                replace_active: false,
                open_invoice_preview: false,
                discountable_item_ids: []
            },
            promoGenModalOpen: false,
            promoGenMode: 'single',
            promoGenStructure: null,
            promoGenFilters: {
                session_year_id: '',
                branch_id: '',
                class_id: ''
            },
            promoGenPreview: null,
            promoGenResult: null,
            promoGenError: '',
            isPromoGenLoading: false,
            isPromoGenRunning: false,
            isLoading: false,
            modalOpen: false,
            isEditMode: false,
            editingId: null,
            nextVersionNumber: 1,
            isSubmitting: false,
            modalError: '',
            form: {
                branch_id: '',
                class_id: '',
                session_year_id: '',
                structure_type: 'new_admission',
                structure_name: '',
                status: 'Active',
                replace_active: true,
                includes_monthly_tuition: false,
                tuition_month_number: '1',
                notes: '',
                items: []
            },

            setTab(tab) {
                const normalized = String(tab || 'all');
                this.filters.tab = normalized;
                this.activeFilterDropdown = null;
                if (normalized === 'archived') {
                    this.filters.structure_type = '';
                    this.filters.status = 'Archived';
                } else {
                    this.filters.structure_type = normalized === 'all' ? '' : normalized;
                    if (this.filters.status === 'Archived') {
                        this.filters.status = '';
                    }
                }
                this.fetchStructures();
            },

            cloneEligibleHeads() {
                if (!this.cloneSource || !Array.isArray(this.cloneSource.items)) return [];
                return this.cloneSource.items.filter((it) => {
                    const cat = String(it.category_name || '').trim().toLowerCase();
                    const head = String(it.head_name || '').trim().toLowerCase();
                    return cat !== 'admission fee' && head !== 'admission fee';
                });
            },

            toggleCloneDiscountHead(itemId, checked) {
                const numId = Number(itemId);
                if (checked) {
                    if (!this.cloneForm.discountable_item_ids.includes(numId)) {
                        this.cloneForm.discountable_item_ids.push(numId);
                    }
                } else {
                    this.cloneForm.discountable_item_ids = this.cloneForm.discountable_item_ids.filter((id) => Number(id) !== numId);
                }
            },

            cloneMaxDiscountableFormatted() {
                let totalPaisa = 0;
                for (const it of this.cloneEligibleHeads()) {
                    if (it.is_tuition_head) continue;
                    if (this.cloneForm.discountable_item_ids.includes(Number(it.id))) {
                        const p = this.parseToPaisa(it.amount);
                        if (p !== null) totalPaisa += p;
                    }
                }
                const whole = Math.floor(totalPaisa / 100);
                const frac = String(totalPaisa % 100).padStart(2, '0');
                return `${whole}.${frac}`;
            },

            openCloneModal(st) {
                if (!this.schemaReady || !st || st.status === 'Archived' || st.structure_type === 'promoted') return;
                this.cloneSource = st;
                this.cloneError = '';
                let suggested = String(st.structure_name || '').trim();
                if (/admission fee/i.test(suggested)) {
                    suggested = suggested.replace(/admission fee/i, 'Session Fee');
                } else if (/admission/i.test(suggested)) {
                    suggested = suggested.replace(/admission/i, 'Session Fee');
                } else {
                    suggested = `${suggested} (Promoted / Session Fee)`;
                }
                const defaultDiscountIds = this.cloneEligibleHeads()
                    .filter((it) => {
                        if (it.is_tuition_head) return false;
                        const cat = String(it.category_name || '').trim().toLowerCase();
                        const head = String(it.head_name || '').trim().toLowerCase();
                        return cat === 'session fee' || head === 'session fee';
                    })
                    .map((it) => Number(it.id));

                this.cloneForm = {
                    structure_name: suggested.slice(0, 150),
                    activate_now: true,
                    replace_active: false,
                    open_invoice_preview: false,
                    discountable_item_ids: defaultDiscountIds
                };
                this.cloneModalOpen = true;
                document.body.classList.add('overflow-hidden');
            },

            closeCloneModal() {
                this.cloneModalOpen = false;
                this.cloneSource = null;
                this.cloneError = '';
                document.body.classList.remove('overflow-hidden');
            },

            async submitCloneModal() {
                if (this.isCloning || !this.cloneSource) return;
                this.cloneError = '';
                this.isCloning = true;
                const shouldOpenPreview = Boolean(
                    this.canGeneratePromotedInvoices
                    && this.cloneForm.activate_now
                    && this.cloneForm.open_invoice_preview
                );
                try {
                    const res = await axios.post(`${config.urls.base}/${this.cloneSource.id}/clone-promoted`, {
                        structure_name: this.cloneForm.structure_name,
                        status: this.cloneForm.activate_now ? 'Active' : 'Inactive',
                        replace_active: Boolean(this.cloneForm.replace_active),
                        discountable_item_ids_present: true,
                        discountable_item_ids: this.cloneForm.discountable_item_ids.map((id) => Number(id))
                    }, { headers: { 'Accept': 'application/json' } });

                    const clonedStructure = res.data.structure || null;
                    this.closeCloneModal();
                    if (!shouldOpenPreview) {
                        if (typeof showSuccess === 'function') {
                            await showSuccess(res.data.message || 'Promoted / Session Fee package cloned successfully.');
                        } else if (typeof showAlert === 'function') {
                            await showAlert(res.data.message || 'Promoted / Session Fee package cloned successfully.', 'Success');
                        }
                    }
                    await this.fetchStructures();
                    if (shouldOpenPreview && clonedStructure && clonedStructure.status === 'Active') {
                        await this.openPromotedInvoiceModal('single', clonedStructure);
                    }
                } catch (err) {
                    this.cloneError = err?.response?.data?.message || 'Unable to clone structure to Promoted / Session Fee.';
                } finally {
                    this.isCloning = false;
                }
            },

            async openPromotedInvoiceModal(mode, st = null) {
                if (!this.schemaReady || !this.canGeneratePromotedInvoices) return;
                this.promoGenMode = mode === 'all' ? 'all' : 'single';
                this.promoGenStructure = this.promoGenMode === 'single' ? st : null;
                this.promoGenPreview = null;
                this.promoGenResult = null;
                this.promoGenError = '';
                this.activePromoDropdown = null;

                const latestSessionId = (Array.isArray(this.options.sessions) && this.options.sessions.length > 0)
                    ? String(this.options.sessions[0].id)
                    : '';

                this.promoGenFilters = {
                    session_year_id: (this.promoGenMode === 'single' && st && st.session_year_id)
                        ? String(st.session_year_id)
                        : latestSessionId,
                    branch_id: '',
                    class_id: ''
                };

                this.promoGenModalOpen = true;
                document.body.classList.add('overflow-hidden');
                await this.fetchPromotedInvoicePreview();
            },

            closePromotedInvoiceModal() {
                if (this.isPromoGenRunning) return;
                this.promoGenModalOpen = false;
                this.promoGenStructure = null;
                this.promoGenPreview = null;
                this.promoGenResult = null;
                this.promoGenError = '';
                this.activePromoDropdown = null;
                document.body.classList.remove('overflow-hidden');
            },

            async choosePromoFilter(field, val) {
                this.promoGenFilters[field] = String(val);
                this.activePromoDropdown = null;
                this.promoGenResult = null;
                await this.fetchPromotedInvoicePreview();
            },

            async fetchPromotedInvoicePreview() {
                if (!this.canGeneratePromotedInvoices || this.isPromoGenLoading) return;
                this.isPromoGenLoading = true;
                this.promoGenError = '';
                try {
                    const params = new URLSearchParams();
                    if (this.promoGenFilters.session_year_id) {
                        params.set('session_year_id', String(this.promoGenFilters.session_year_id));
                    }
                    let url = config.urls.promotedPreviewAll;
                    if (this.promoGenMode === 'all') {
                        if (this.promoGenFilters.branch_id) params.set('branch_id', String(this.promoGenFilters.branch_id));
                        if (this.promoGenFilters.class_id) params.set('class_id', String(this.promoGenFilters.class_id));
                    } else if (this.promoGenStructure) {
                        url = `${config.urls.base}/${this.promoGenStructure.id}/promoted-invoices/preview`;
                    }
                    const qs = params.toString();
                    const res = await axios.get(qs ? `${url}?${qs}` : url, {
                        headers: { 'Accept': 'application/json' }
                    });
                    this.promoGenPreview = res.data;
                } catch (err) {
                    this.promoGenPreview = null;
                    this.promoGenError = err?.response?.data?.message || 'Unable to load promoted invoice preview.';
                } finally {
                    this.isPromoGenLoading = false;
                }
            },

            isPromoGenCompleted() {
                return Boolean(
                    this.promoGenResult
                    && Number(this.promoGenResult.committed || 0) > 0
                    && Number(this.promoGenResult.failed || 0) === 0
                );
            },

            async confirmGeneratePromotedInvoices() {
                if (this.isPromoGenRunning || this.isPromoGenLoading || !this.promoGenPreview) return;
                if (this.promoGenPreview.has_override_mismatch) return;
                if (this.promoGenResult !== null && Number(this.promoGenResult.failed || 0) === 0) return;
                const pending = Number((this.promoGenPreview.totals || {}).pending_count || 0);
                if (pending === 0) return;

                this.isPromoGenRunning = true;
                this.promoGenError = '';
                try {
                    const payload = {};
                    if (this.promoGenFilters.session_year_id) {
                        payload.session_year_id = parseInt(this.promoGenFilters.session_year_id, 10);
                    }
                    let url = config.urls.promotedGenerateAll;
                    if (this.promoGenMode === 'all') {
                        if (this.promoGenFilters.branch_id) payload.branch_id = parseInt(this.promoGenFilters.branch_id, 10);
                        if (this.promoGenFilters.class_id) payload.class_id = parseInt(this.promoGenFilters.class_id, 10);
                    } else if (this.promoGenStructure) {
                        url = `${config.urls.base}/${this.promoGenStructure.id}/promoted-invoices/generate`;
                    }

                    const res = await axios.post(url, payload, { headers: { 'Accept': 'application/json' } });
                    this.promoGenResult = res.data;
                    this.promoGenPreview = {
                        ...this.promoGenPreview,
                        totals: res.data.totals || this.promoGenPreview.totals,
                        rows: res.data.rows || this.promoGenPreview.rows
                    };
                } catch (err) {
                    this.promoGenError = err?.response?.data?.message || 'Unable to generate Promoted / Session Fee invoices.';
                } finally {
                    this.isPromoGenRunning = false;
                }

                // Refresh parent table invoice counts cleanly without ever blocking or re-locking the action button.
                if (this.promoGenResult) {
                    try {
                        await this.fetchStructures();
                    } catch (_) {
                        // Non-fatal refresh error; committed invoices remain persisted on server.
                    }
                }
            },

            toggleFilterDropdown(name) {
                this.activeFilterDropdown = this.activeFilterDropdown === name ? null : name;
            },

            chooseFilter(field, val) {
                this.filters[field] = String(val);
                this.activeFilterDropdown = null;
            },

            clearFilter(field) {
                this.filters[field] = '';
                this.activeFilterDropdown = null;
            },

            optionLabel(group, idVal, fallback) {
                if (!idVal && idVal !== 0) return fallback;
                const match = (this.options[group] || []).find(o => String(o.id) === String(idVal));
                return match ? match.name : fallback;
            },

            statusBadgeClass(status) {
                if (status === 'Active') return 'bg-green-100 text-themeGreen dark:bg-themeGreen/20 dark:text-themeGreen';
                if (status === 'Archived') return 'bg-gray-150 text-gray-600 dark:bg-gray-800 dark:text-gray-400';
                return 'bg-amber-100 text-amber-700 dark:bg-amber-950/30 dark:text-amber-300';
            },

            openQuickViewModal(st) {
                this.quickViewItem = st;
                this.quickViewModalOpen = true;
            },

            closeQuickViewModal() {
                this.quickViewModalOpen = false;
                this.quickViewItem = null;
            },

            editFromQuickView() {
                if (!this.quickViewItem) return;
                const target = this.quickViewItem;
                this.closeQuickViewModal();
                this.openEditVersionModal(target);
            },

            makeEmptyItem(sortOrder = 10) {
                return {
                    fee_category_id: '',
                    head_name: '',
                    amount: '0.00',
                    is_discountable: true,
                    is_tuition_head: false,
                    sort_order: sortOrder
                };
            },

            parseToPaisa(val) {
                const raw = String(val ?? '').trim();
                if (!/^(0|[1-9]\d*)(\.\d{1,2})?$/.test(raw)) return null;
                const parts = raw.split('.');
                const whole = parseInt(parts[0], 10);
                const frac = parseInt((parts[1] || '').padEnd(2, '0'), 10);
                return (whole * 100) + frac;
            },

            computedTotalString() {
                let totalPaisa = 0;
                for (const item of this.form.items) {
                    const p = this.parseToPaisa(item.amount);
                    if (p !== null) totalPaisa += p;
                }
                const whole = Math.floor(totalPaisa / 100);
                const frac = String(totalPaisa % 100).padStart(2, '0');
                return `${whole}.${frac}`;
            },

            openCreateModal() {
                if (!this.schemaReady) return;
                this.isEditMode = false;
                this.editingId = null;
                this.nextVersionNumber = 1;
                this.modalError = '';
                this.activeModalDropdown = null;
                this.activeHeadDropdown = null;
                this.form = {
                    branch_id: this.filters.branch_id || '',
                    class_id: this.filters.class_id || '',
                    session_year_id: this.filters.session_year_id && this.filters.session_year_id !== 'all_time' ? this.filters.session_year_id : '',
                    structure_type: this.filters.structure_type || 'new_admission',
                    structure_name: '',
                    status: 'Active',
                    replace_active: true,
                    includes_monthly_tuition: false,
                    tuition_month_number: '1',
                    notes: '',
                    items: [this.makeEmptyItem(10)]
                };
                this.modalOpen = true;
            },

            openEditVersionModal(st) {
                if (!this.schemaReady) return;
                this.isEditMode = true;
                this.editingId = st.id;
                this.nextVersionNumber = (parseInt(st.version, 10) || 1) + 1;
                this.modalError = '';
                this.activeModalDropdown = null;
                this.activeHeadDropdown = null;
                this.form = {
                    branch_id: String(st.branch_id),
                    class_id: String(st.class_id),
                    session_year_id: st.session_year_id ? String(st.session_year_id) : '',
                    structure_type: st.structure_type || 'new_admission',
                    structure_name: st.structure_name,
                    status: st.status === 'Archived' ? 'Active' : st.status,
                    replace_active: true,
                    includes_monthly_tuition: Boolean(st.includes_monthly_tuition),
                    tuition_month_number: st.tuition_month_number ? String(st.tuition_month_number) : '1',
                    notes: st.notes || '',
                    items: (st.items || []).map((it, idx) => ({
                        fee_category_id: String(it.fee_category_id),
                        head_name: it.head_name,
                        amount: it.amount,
                        is_discountable: Boolean(it.is_discountable),
                        is_tuition_head: Boolean(it.is_tuition_head),
                        sort_order: (idx + 1) * 10
                    }))
                };
                if (this.form.items.length === 0) this.form.items.push(this.makeEmptyItem(10));
                this.modalOpen = true;
            },

            closeModal() {
                this.modalOpen = false;
                this.activeModalDropdown = null;
                this.activeHeadDropdown = null;
            },

            addHead() {
                this.form.items.push(this.makeEmptyItem((this.form.items.length + 1) * 10));
            },

            removeHead(idx) {
                if (this.form.items.length <= 1) return;
                this.form.items.splice(idx, 1);
            },

            async fetchStructures() {
                if (!this.schemaReady || this.isLoading) return;
                this.isLoading = true;
                try {
                    const params = new URLSearchParams();
                    const activeTab = String(this.filters.tab || 'all');
                    params.set('tab', activeTab);
                    Object.entries(this.filters).forEach(([k, v]) => {
                        if (k === 'tab') return;
                        if (activeTab === 'archived' && (k === 'status' || k === 'structure_type')) return;
                        if (v !== null && v !== undefined && String(v).trim() !== '') {
                            params.set(k, String(v).trim());
                        }
                    });
                    if (activeTab === 'archived') {
                        params.set('status', 'Archived');
                    }
                    const qs = params.toString();
                    const res = await axios.get(qs ? `${config.urls.index}?${qs}` : config.urls.index, {
                        headers: { 'Accept': 'application/json' }
                    });
                    this.structures = res.data.structures || [];
                } catch (err) {
                    if (typeof showAlert === 'function') {
                        showAlert(err?.response?.data?.message || 'Unable to load admission structures.', 'Error');
                    }
                } finally {
                    this.isLoading = false;
                }
            },

            resetFilters() {
                this.filters = { tab: 'all', branch_id: '', class_id: '', session_year_id: '', structure_type: '', status: '', search: '' };
                this.activeFilterDropdown = null;
                this.fetchStructures();
            },

            async submitModal() {
                if (this.isSubmitting) return;
                this.modalError = '';

                if (!this.form.branch_id || !this.form.class_id) {
                    this.modalError = 'Please select Branch and Class.';
                    return;
                }

                for (let i = 0; i < this.form.items.length; i++) {
                    const p = this.parseToPaisa(this.form.items[i].amount);
                    if (p === null) {
                        this.modalError = `Invalid amount at fee head #${i + 1}. Enter a valid decimal up to 2 decimal places.`;
                        return;
                    }
                }

                this.isSubmitting = true;
                try {
                    const payload = {
                        branch_id: parseInt(this.form.branch_id, 10),
                        class_id: parseInt(this.form.class_id, 10),
                        session_year_id: this.form.session_year_id ? parseInt(this.form.session_year_id, 10) : null,
                        structure_type: this.form.structure_type || 'new_admission',
                        structure_name: this.form.structure_name,
                        status: this.form.status,
                        replace_active: Boolean(this.form.replace_active),
                        total_amount: this.computedTotalString(),
                        includes_monthly_tuition: Boolean(this.form.includes_monthly_tuition),
                        tuition_month_number: this.form.includes_monthly_tuition ? parseInt(this.form.tuition_month_number, 10) : null,
                        notes: this.form.notes || null,
                        items: this.form.items.map((it, idx) => ({
                            fee_category_id: parseInt(it.fee_category_id, 10),
                            head_name: it.head_name,
                            amount: String(it.amount).trim(),
                            is_discountable: Boolean(it.is_discountable),
                            is_tuition_head: Boolean(it.is_tuition_head),
                            sort_order: (idx + 1) * 10
                        }))
                    };

                    const url = this.isEditMode ? `${config.urls.base}/${this.editingId}` : config.urls.store;
                    const method = this.isEditMode ? 'put' : 'post';
                    const res = await axios[method](url, payload, { headers: { 'Accept': 'application/json' } });

                    this.closeModal();
                    if (typeof showSuccess === 'function') {
                        await showSuccess(res.data.message || 'Saved successfully.');
                    } else if (typeof showAlert === 'function') {
                        await showAlert(res.data.message || 'Saved successfully.', 'Success');
                    }
                    await this.fetchStructures();
                } catch (err) {
                    this.modalError = err?.response?.data?.message || 'Unable to save Admission Fee Structure.';
                } finally {
                    this.isSubmitting = false;
                }
            },

            async activateStructure(st) {
                const confirmed = typeof showConfirm === 'function'
                    ? await showConfirm('Activate Structure', `Activate '${st.structure_name}' (v${st.version})? Any active structure in this scope will be archived cleanly.`)
                    : true;
                if (!confirmed) return;

                try {
                    const res = await axios.post(`${config.urls.base}/${st.id}/activate`, { deactivate_existing: true }, { headers: { 'Accept': 'application/json' } });
                    if (typeof showSuccess === 'function') await showSuccess(res.data.message);
                    await this.fetchStructures();
                } catch (err) {
                    if (typeof showAlert === 'function') showAlert(err?.response?.data?.message || 'Activation failed.', 'Error');
                }
            },

            async deactivateStructure(st) {
                const confirmed = typeof showConfirm === 'function'
                    ? await showConfirm('Deactivate Structure', `Deactivate '${st.structure_name}' (v${st.version})? New student admissions in this scope will not use it unless activated again.`)
                    : true;
                if (!confirmed) return;

                try {
                    const res = await axios.post(`${config.urls.base}/${st.id}/deactivate`, { archive: false }, { headers: { 'Accept': 'application/json' } });
                    if (typeof showSuccess === 'function') await showSuccess(res.data.message);
                    await this.fetchStructures();
                } catch (err) {
                    if (typeof showAlert === 'function') showAlert(err?.response?.data?.message || 'Deactivation failed.', 'Error');
                }
            },

            async deleteDraftStructure(st) {
                const confirmed = typeof showDanger === 'function'
                    ? await showDanger('Delete Draft Structure', `Delete unused draft '${st.structure_name}' (v${st.version}) permanently?`)
                    : (typeof showConfirm === 'function' ? await showConfirm('Delete Draft Structure', `Delete '${st.structure_name}'?`) : true);
                if (!confirmed) return;

                try {
                    const res = await axios.delete(`${config.urls.base}/${st.id}`, { headers: { 'Accept': 'application/json' } });
                    if (typeof showSuccess === 'function') await showSuccess(res.data.message);
                    await this.fetchStructures();
                } catch (err) {
                    if (typeof showAlert === 'function') showAlert(err?.response?.data?.message || 'Delete failed.', 'Error');
                }
            }
        };
    };
</script>
@endpush
