@extends('tyro-dashboard::layouts.admin')

@section('title', 'Student Promotion')

@push('meta')
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@push('styles')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush

@section('content')
<div
    class="w-full min-h-screen space-y-6"
    x-data="promotionPage()"
    x-init="init()"
    @click.outside="activeDropdown = null"
    @keydown.escape.window="activeDropdown = null; showConfirmModal = false"
>
    <!-- Header Section -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shadow-sm shrink-0 mt-0.5">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.438 60.438 0 00-.491 6.347A48.62 48.62 0 0112 20.904a48.62 48.62 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.636 50.636 0 00-2.658-.813A59.906 59.906 0 0112 3.493a59.903 59.903 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5" />
                </svg>
            </div>
            <div class="min-w-0">
                <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight leading-tight">
                    Student Promotion
                </h1>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                    Promote students by verified merit order with gapless roll fill-up, collision safety, and graduation support
                </p>
            </div>
        </div>

        <!-- Top-Class Mode Switcher (Promote vs Graduate) -->
        <div
            x-show="isFromTopClass"
            x-cloak
            class="inline-flex items-center p-1 rounded-2xl bg-gray-100 dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] shrink-0 self-start lg:self-auto"
        >
            <button
                type="button"
                @click="setActionMode('promote')"
                :class="actionMode === 'promote'
                    ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm'
                    : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white'"
                class="px-4 py-2 rounded-xl text-[11px] font-black uppercase tracking-[0.12em] transition-all whitespace-nowrap"
            >
                Promote to Next Class
            </button>
            <button
                type="button"
                @click="setActionMode('graduate')"
                :class="actionMode === 'graduate'
                    ? 'bg-gradient-to-r from-amber-500 to-emerald-600 text-white shadow-sm'
                    : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white'"
                class="px-4 py-2 rounded-xl text-[11px] font-black uppercase tracking-[0.12em] transition-all whitespace-nowrap"
            >
                Graduate / Pass Out
            </button>
        </div>
    </div>

    <!-- Two-Card Smart Filter Workspace -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 relative z-20">

        <!-- Card 1: Current Cohort -->
        <div class="xl:col-span-6 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 sm:p-6 shadow-sm hover:shadow-md transition-all duration-300 flex flex-col justify-between gap-5">
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h14.25M3 9h9.75M3 13.5h5.25m5.25-.75L17.25 9m0 0L21 12.75M17.25 9v12" />
                            </svg>
                        </span>
                        <div>
                            <h2 class="text-sm font-black text-gray-900 dark:text-white tracking-tight">Current Cohort</h2>
                            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Source class, session, and ranking basis</p>
                        </div>
                    </div>
                    <span
                        x-show="hasLoaded"
                        x-cloak
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider text-themeBlue whitespace-nowrap"
                        x-text="counts.total_active + ' Active'"
                    ></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                    <!-- Current Branch -->
                    <div class="relative" :class="activeDropdown === 'from_branch' ? 'z-40' : 'z-10'">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Branch *</label>
                        <button
                            type="button"
                            @click.stop="toggleDropdown('from_branch')"
                            class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                            <span class="truncate" :class="filters.from_branch ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="branchLabel(filters.from_branch, 'Select Branch')"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'from_branch' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div
                            x-show="activeDropdown === 'from_branch'"
                            x-cloak
                            x-transition.opacity.duration.150ms
                            class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                        >
                            <template x-for="branch in branches" :key="'fb-' + branch.id">
                                <button
                                    type="button"
                                    @click="selectFromBranch(branch.id)"
                                    :class="String(filters.from_branch) === String(branch.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                >
                                    <span class="truncate" x-text="branch.branch_name"></span>
                                    <svg x-show="String(filters.from_branch) === String(branch.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Current Session -->
                    <div class="relative" :class="activeDropdown === 'from_session' ? 'z-40' : 'z-10'">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Session *</label>
                        <button
                            type="button"
                            @click.stop="toggleDropdown('from_session')"
                            class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                            <span class="truncate" :class="filters.from_session ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="sessionLabel(filters.from_session, 'Select Session')"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'from_session' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div
                            x-show="activeDropdown === 'from_session'"
                            x-cloak
                            x-transition.opacity.duration.150ms
                            class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                        >
                            <template x-for="session in sessions" :key="'fs-' + session.id">
                                <button
                                    type="button"
                                    @click="selectFromSession(session.id)"
                                    :class="String(filters.from_session) === String(session.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                >
                                    <span class="truncate" x-text="session.session_name"></span>
                                    <svg x-show="String(filters.from_session) === String(session.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Current Class -->
                    <div class="relative" :class="activeDropdown === 'from_class' ? 'z-40' : 'z-10'">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Class *</label>
                        <button
                            type="button"
                            @click.stop="toggleDropdown('from_class')"
                            class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                            <span class="truncate" :class="filters.from_class ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="classLabel(filters.from_class, 'Select Class')"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'from_class' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div
                            x-show="activeDropdown === 'from_class'"
                            x-cloak
                            x-transition.opacity.duration.150ms
                            class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                        >
                            <template x-for="cls in classes" :key="'fc-' + cls.id">
                                <button
                                    type="button"
                                    @click="selectFromClass(cls.id)"
                                    :class="String(filters.from_class) === String(cls.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                >
                                    <span class="truncate" x-text="cls.class_name"></span>
                                    <span x-show="cls.is_top_class" class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300">Top</span>
                                    <svg x-show="!cls.is_top_class && String(filters.from_class) === String(cls.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Current Section (Optional) -->
                    <div class="relative" :class="activeDropdown === 'from_section' ? 'z-40' : 'z-10'">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Section</label>
                        <button
                            type="button"
                            @click.stop="toggleDropdown('from_section')"
                            class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                            <span class="truncate text-gray-900 dark:text-white" x-text="filters.from_section ? sectionLabel(filters.from_section, 'All Sections') : 'All Sections'"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'from_section' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div
                            x-show="activeDropdown === 'from_section'"
                            x-cloak
                            x-transition.opacity.duration.150ms
                            class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                        >
                            <button
                                type="button"
                                @click="filters.from_section = ''; activeDropdown = null"
                                :class="!filters.from_section ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                            >
                                <span>All Sections</span>
                                <svg x-show="!filters.from_section" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <template x-for="sec in sections" :key="'fsec-' + sec.id">
                                <button
                                    type="button"
                                    @click="filters.from_section = String(sec.id); activeDropdown = null"
                                    :class="String(filters.from_section) === String(sec.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                >
                                    <span class="truncate" x-text="sec.section_name"></span>
                                    <svg x-show="String(filters.from_section) === String(sec.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Current Shift (Optional) -->
                    <div class="relative" :class="activeDropdown === 'from_shift' ? 'z-40' : 'z-10'">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Shift</label>
                        <button
                            type="button"
                            @click.stop="toggleDropdown('from_shift')"
                            class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                            <span class="truncate text-gray-900 dark:text-white" x-text="filters.from_shift ? shiftLabel(filters.from_shift, 'All Shifts') : 'All Shifts'"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'from_shift' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div
                            x-show="activeDropdown === 'from_shift'"
                            x-cloak
                            x-transition.opacity.duration.150ms
                            class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                        >
                            <button
                                type="button"
                                @click="filters.from_shift = ''; activeDropdown = null"
                                :class="!filters.from_shift ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                            >
                                <span>All Shifts</span>
                                <svg x-show="!filters.from_shift" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <template x-for="shift in shifts" :key="'fsh-' + shift.id">
                                <button
                                    type="button"
                                    @click="filters.from_shift = String(shift.id); activeDropdown = null"
                                    :class="String(filters.from_shift) === String(shift.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                >
                                    <span class="truncate" x-text="shift.shift_name"></span>
                                    <svg x-show="String(filters.from_shift) === String(shift.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Result Basis -->
                    <div class="relative" :class="activeDropdown === 'result_basis' ? 'z-40' : 'z-10'">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Result Basis</label>
                        <button
                            type="button"
                            @click.stop="toggleDropdown('result_basis')"
                            class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                            <span class="truncate text-gray-900 dark:text-white" x-text="currentBasisLabel()"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'result_basis' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div
                            x-show="activeDropdown === 'result_basis'"
                            x-cloak
                            x-transition.opacity.duration.150ms
                            class="absolute z-50 right-0 w-full min-w-[240px] mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-64 overflow-y-auto"
                        >
                            <button
                                type="button"
                                @click="selectResultBasis('auto')"
                                :class="filters.result_basis === 'auto' ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors gap-2"
                            >
                                <div class="min-w-0">
                                    <div class="truncate">Auto (Recommended)</div>
                                    <div class="text-[10px] font-medium text-gray-400 dark:text-gray-500">Smart Combined / Latest Term fallback</div>
                                </div>
                                <svg x-show="filters.result_basis === 'auto'" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <template x-for="basis in availableBases" :key="'rb-' + basis.key">
                                <button
                                    type="button"
                                    @click="selectResultBasis(basis.key)"
                                    :class="filters.result_basis === basis.key ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors gap-2"
                                >
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="truncate" x-text="basis.label"></span>
                                            <span x-show="basis.is_incomplete" class="px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 text-[9px] font-black uppercase shrink-0">Partial</span>
                                        </div>
                                        <div class="text-[10px] font-medium text-gray-400 dark:text-gray-500 truncate" x-text="basis.detail"></div>
                                    </div>
                                    <svg x-show="filters.result_basis === basis.key" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-gray-100 dark:border-white/[0.06]">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400">
                    <template x-if="hasLoaded && resolvedBasisLabel">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-themeGreen"></span>
                            <span>Active basis:</span>
                            <strong class="text-gray-900 dark:text-white font-bold" x-text="resolvedBasisLabel"></strong>
                        </span>
                    </template>
                    <template x-if="!hasLoaded">
                        <span>Choose branch, session, and class to load ranked students.</span>
                    </template>
                </div>

                <button
                    type="button"
                    @click="fetchStudents()"
                    :disabled="!canLoad || isLoading"
                    class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all active:scale-95 disabled:opacity-50 disabled:pointer-events-none whitespace-nowrap"
                >
                    <svg x-show="isLoading" class="w-4 h-4 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                    <svg x-show="!isLoading" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                    <span x-text="isLoading ? 'Loading...' : 'Load Students'"></span>
                </button>
            </div>
        </div>

        <!-- Card 2: Next Cohort / Graduation Info -->
        <div class="xl:col-span-6 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 sm:p-6 shadow-sm hover:shadow-md transition-all duration-300 flex flex-col justify-between gap-4">

            <!-- Promote Mode -->
            <template x-if="actionMode === 'promote'">
                <div class="space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-themeGreen/15 border border-themeGreen/25 flex items-center justify-center text-themeGreen dark:text-emerald-400 shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                                </svg>
                            </span>
                            <div>
                                <h2 class="text-sm font-black text-gray-900 dark:text-white tracking-tight">Next Cohort (Destination)</h2>
                                <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Auto-suggested target with occupied roll protection</p>
                            </div>
                        </div>
                        <span
                            x-show="target.to_class && target.to_session"
                            x-cloak
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-themeGreen/15 border border-themeGreen/25 text-[10px] font-black uppercase tracking-wider text-themeGreen dark:text-emerald-300 whitespace-nowrap"
                            x-text="classLabel(target.to_class, 'Class') + ' · ' + sessionLabel(target.to_session, 'Session')"
                        ></span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                        <!-- Target Branch -->
                        <div class="relative" :class="activeDropdown === 'to_branch' ? 'z-40' : 'z-10'">
                            <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Target Branch *</label>
                            <button
                                type="button"
                                @click.stop="toggleDropdown('to_branch')"
                                class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                            >
                                <span class="truncate" :class="target.to_branch ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="branchLabel(target.to_branch, 'Select Branch')"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'to_branch' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div
                                x-show="activeDropdown === 'to_branch'"
                                x-cloak
                                x-transition.opacity.duration.150ms
                                class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                            >
                                <template x-for="branch in branches" :key="'tb-' + branch.id">
                                    <button
                                        type="button"
                                        @click="selectToBranch(branch.id)"
                                        :class="String(target.to_branch) === String(branch.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                    >
                                        <span class="truncate" x-text="branch.branch_name"></span>
                                        <svg x-show="String(target.to_branch) === String(branch.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Target Session -->
                        <div class="relative" :class="activeDropdown === 'to_session' ? 'z-40' : 'z-10'">
                            <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Target Session *</label>
                            <button
                                type="button"
                                @click.stop="toggleDropdown('to_session')"
                                class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                            >
                                <span class="truncate" :class="target.to_session ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="sessionLabel(target.to_session, 'Select Session')"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'to_session' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div
                                x-show="activeDropdown === 'to_session'"
                                x-cloak
                                x-transition.opacity.duration.150ms
                                class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                            >
                                <template x-for="session in sessions" :key="'ts-' + session.id">
                                    <button
                                        type="button"
                                        @click="target.to_session = String(session.id); activeDropdown = null; fetchTargetOccupancy()"
                                        :class="String(target.to_session) === String(session.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                    >
                                        <span class="truncate" x-text="session.session_name"></span>
                                        <svg x-show="String(target.to_session) === String(session.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Target Class -->
                        <div class="relative" :class="activeDropdown === 'to_class' ? 'z-40' : 'z-10'">
                            <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Target Class *</label>
                            <button
                                type="button"
                                @click.stop="toggleDropdown('to_class')"
                                class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                            >
                                <span class="truncate" :class="target.to_class ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="classLabel(target.to_class, 'Select Class')"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'to_class' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div
                                x-show="activeDropdown === 'to_class'"
                                x-cloak
                                x-transition.opacity.duration.150ms
                                class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                            >
                                <template x-for="cls in classes" :key="'tc-' + cls.id">
                                    <button
                                        type="button"
                                        @click="target.to_class = String(cls.id); activeDropdown = null; fetchTargetOccupancy()"
                                        :class="String(target.to_class) === String(cls.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                    >
                                        <span class="truncate" x-text="cls.class_name"></span>
                                        <svg x-show="String(target.to_class) === String(cls.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Target Section -->
                        <div class="relative" :class="activeDropdown === 'to_section' ? 'z-40' : 'z-10'">
                            <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Target Section *</label>
                            <button
                                type="button"
                                @click.stop="toggleDropdown('to_section')"
                                class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                            >
                                <span class="truncate" :class="target.to_section ? 'text-gray-900 dark:text-white' : 'text-gray-400'" x-text="sectionLabel(target.to_section, 'Select Section')"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'to_section' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div
                                x-show="activeDropdown === 'to_section'"
                                x-cloak
                                x-transition.opacity.duration.150ms
                                class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                            >
                                <template x-for="sec in sections" :key="'tsec-' + sec.id">
                                    <button
                                        type="button"
                                        @click="target.to_section = String(sec.id); activeDropdown = null; fetchTargetOccupancy()"
                                        :class="String(target.to_section) === String(sec.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                    >
                                        <span class="truncate" x-text="sec.section_name"></span>
                                        <svg x-show="String(target.to_section) === String(sec.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Target Shift (Optional) -->
                        <div class="relative sm:col-span-2 lg:col-span-2" :class="activeDropdown === 'to_shift' ? 'z-40' : 'z-10'">
                            <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Target Shift (Optional)</label>
                            <button
                                type="button"
                                @click.stop="toggleDropdown('to_shift')"
                                class="w-full h-11 px-3.5 text-sm font-semibold bg-gray-50/70 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                            >
                                <span class="truncate text-gray-900 dark:text-white" x-text="target.to_shift ? shiftLabel(target.to_shift, 'Keep Current Shift') : 'Keep Current Shift'"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="activeDropdown === 'to_shift' ? 'rotate-180 text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div
                                x-show="activeDropdown === 'to_shift'"
                                x-cloak
                                x-transition.opacity.duration.150ms
                                class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto"
                            >
                                <button
                                    type="button"
                                    @click="target.to_shift = ''; activeDropdown = null"
                                    :class="!target.to_shift ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                >
                                    <span>Keep Current Shift</span>
                                    <svg x-show="!target.to_shift" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                                <template x-for="shift in shifts" :key="'tsh-' + shift.id">
                                    <button
                                        type="button"
                                        @click="target.to_shift = String(shift.id); activeDropdown = null"
                                        :class="String(target.to_shift) === String(shift.id) ? 'bg-sky-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/50 transition-colors"
                                    >
                                        <span class="truncate" x-text="shift.shift_name"></span>
                                        <svg x-show="String(target.to_shift) === String(shift.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Graduate Mode Info Panel -->
            <template x-if="actionMode === 'graduate'">
                <div class="rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 p-5 flex items-start gap-3.5 h-full">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.438 60.438 0 00-.491 6.347A48.62 48.62 0 0112 20.904a48.62 48.62 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.636 50.636 0 00-2.658-.813A59.906 59.906 0 0112 3.493a59.903 59.903 0 0110.399 5.84" />
                        </svg>
                    </div>
                    <div class="space-y-1.5 min-w-0">
                        <h3 class="text-sm font-black text-amber-900 dark:text-amber-200">Graduate / Pass Out Mode</h3>
                        <p class="text-xs font-medium text-amber-800/90 dark:text-amber-200/80 leading-relaxed">
                            Selected Active students will be marked as <strong>Graduated</strong> with a permanent academic history snapshot and audit log entry. They will not be billed for the next academic session.
                        </p>
                        <p class="text-[11px] font-bold text-amber-700 dark:text-amber-300 pt-1">
                            Target branch, session, class, section, and new rolls are not required.
                        </p>
                    </div>
                </div>
            </template>

            <!-- Live Target Occupancy Strip -->
            <template x-if="actionMode === 'promote'">
                <div class="pt-3 border-t border-gray-100 dark:border-white/[0.06]">
                    <div x-show="occupancyLoading" class="flex items-center gap-2 text-xs font-semibold text-gray-500 dark:text-gray-400">
                        <svg class="w-4 h-4 animate-spin text-themeBlue" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span>Checking existing students in target section...</span>
                    </div>

                    <div
                        x-show="!occupancyLoading && !targetReady"
                        class="text-xs font-medium text-gray-500 dark:text-gray-400"
                    >
                        Select target branch, session, class, and section to check occupied rolls.
                    </div>

                    <div
                        x-show="!occupancyLoading && targetReady && targetOccupancy.existing_count === 0"
                        x-cloak
                        class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-2xl bg-emerald-50/80 dark:bg-themeGreen/10 border border-emerald-200/80 dark:border-themeGreen/25 text-xs font-semibold text-emerald-800 dark:text-emerald-300"
                    >
                        <svg class="w-4 h-4 shrink-0 text-themeGreen dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Target section is empty — gapless rolls will start cleanly from <strong>1</strong>.</span>
                    </div>

                    <div
                        x-show="!occupancyLoading && targetReady && targetOccupancy.existing_count > 0"
                        x-cloak
                        class="px-3.5 py-2.5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 space-y-1.5"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-amber-900 dark:text-amber-200">
                                <span class="tabular-nums" x-text="targetOccupancy.existing_count"></span>
                                existing active student(s) in target section
                            </span>
                            <span class="px-2 py-0.5 rounded-full bg-white dark:bg-themeDark border border-amber-200 dark:border-amber-500/30 text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300 tabular-nums">
                                Next Free Roll: <span x-text="targetOccupancy.next_free_roll"></span>
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-amber-700/80 dark:text-amber-300/80">Occupied (auto-skipped):</span>
                            <template x-for="roll in visibleOccupiedRolls()" :key="'occ-' + roll">
                                <span class="px-1.5 py-0.5 rounded-md bg-white dark:bg-themeDark border border-amber-200 dark:border-amber-500/30 text-[10px] font-mono font-bold text-amber-800 dark:text-amber-200" x-text="roll"></span>
                            </template>
                            <span
                                x-show="hiddenOccupiedRollsCount() > 0"
                                class="text-[10px] font-bold text-amber-700 dark:text-amber-300"
                                x-text="'+' + hiddenOccupiedRollsCount() + ' more'"
                            ></span>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Same Cohort Warning -->
    <div
        x-show="hasSameCohortError"
        x-cloak
        class="rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 px-4 py-3 flex items-center gap-3 text-xs font-bold text-red-700 dark:text-red-300"
    >
        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
        <span>Target branch, session, class, and section cannot be identical to the selected source cohort.</span>
    </div>

    <!-- Completeness / Fallback Warning Banner -->
    <div
        x-show="hasLoaded && completenessWarning"
        x-cloak
        class="rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 px-4 py-3.5 flex items-start gap-3 text-xs font-semibold text-amber-900 dark:text-amber-200"
    >
        <svg class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
        </svg>
        <div class="space-y-0.5">
            <div class="font-black uppercase tracking-wider text-[10px] text-amber-700 dark:text-amber-300">Exam Completeness Notice</div>
            <p class="leading-relaxed" x-text="completenessWarning"></p>
        </div>
    </div>

    <!-- Current Roll Fallback Info Banner -->
    <div
        x-show="hasLoaded && !completenessWarning && resolvedBasis === 'current_roll' && students.length > 0"
        x-cloak
        class="rounded-2xl bg-sky-50 dark:bg-themeBlue/10 border border-themeBlue/25 px-4 py-3 flex items-start gap-3 text-xs font-semibold text-sky-900 dark:text-sky-200"
    >
        <svg class="w-5 h-5 shrink-0 text-themeBlue mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
        </svg>
        <span>No exam marks were found for this cohort. Students are ordered by their current roll number and all Active students are checked by default.</span>
    </div>

    <!-- 5 KPI Summary Cards -->
    <div x-show="hasLoaded" x-cloak class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3.5">
        <!-- Total Active -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-black text-gray-400 dark:text-gray-400 uppercase tracking-widest">Total Active</span>
                <span class="w-8 h-8 rounded-xl bg-sky-50 dark:bg-themeBlue/15 text-themeBlue flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0z"/></svg>
                </span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white tabular-nums leading-none" x-text="counts.total_active"></div>
            <div class="text-[11px] font-semibold">
                <span x-show="counts.excluded_inactive > 0" class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30" x-text="counts.excluded_inactive + ' Inactive/TC excluded'"></span>
                <span x-show="counts.excluded_inactive === 0" class="text-gray-400 dark:text-gray-500">0 Inactive excluded</span>
            </div>
        </div>

        <!-- Passed -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-black text-gray-400 dark:text-gray-400 uppercase tracking-widest">Passed</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-themeGreen dark:text-emerald-400 tabular-nums leading-none" x-text="counts.passed"></div>
            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">Auto-checked for promotion</div>
        </div>

        <!-- Failed / No Marks -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-black text-gray-400 dark:text-gray-400 uppercase tracking-widest">Failed / No Marks</span>
                <span class="w-8 h-8 rounded-xl bg-red-50 dark:bg-red-500/15 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                </span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-red-600 dark:text-red-400 tabular-nums leading-none" x-text="counts.failed + counts.no_marks"></div>
            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums" x-text="counts.failed + ' failed · ' + counts.no_marks + ' no marks'"></div>
        </div>

        <!-- Selected -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-black text-gray-400 dark:text-gray-400 uppercase tracking-widest">Selected</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                </span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-themeBlue tabular-nums leading-none" x-text="selectedCount"></div>
            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums" x-text="(students.length - selectedCount) + ' staying behind'"></div>
        </div>

        <!-- Roll Range -->
        <div class="col-span-2 sm:col-span-1 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-black text-gray-400 dark:text-gray-400 uppercase tracking-widest" x-text="actionMode === 'graduate' ? 'Action' : 'New Roll Range'"></span>
                <span class="w-8 h-8 rounded-xl bg-slate-100 dark:bg-white/[0.06] text-gray-600 dark:text-gray-300 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12"/></svg>
                </span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white font-mono tabular-nums leading-none" x-text="actionMode === 'graduate' ? 'Pass Out' : rollRangeText"></div>
            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                <template x-if="actionMode === 'graduate'">
                    <span>Marks selected as Graduated</span>
                </template>
                <template x-if="actionMode === 'promote'">
                    <span x-text="skippedOccupiedCount > 0 ? ('Skips ' + skippedOccupiedCount + ' occupied roll(s)') : 'Gapless sequential fill'"></span>
                </template>
            </div>
        </div>
    </div>

    <!-- Directory / Preview Table Card (Rule 9 Standardized Borderless Layout) -->
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">

        <!-- Card Header Strip (Matches SMS Report & Teachers Directory) -->
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12"/>
                </svg>
                <span>Promotion Preview Directory</span>
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <template x-if="hasLoaded && resolvedBasisLabel">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider whitespace-nowrap" x-text="resolvedBasisLabel"></span>
                </template>
                <template x-if="hasLoaded && counts.excluded_inactive > 0">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30 text-[10px] font-black uppercase tracking-wider tabular-nums whitespace-nowrap" x-text="counts.excluded_inactive + ' Inactive Excluded'"></span>
                </template>
                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.08] text-xs font-mono font-bold text-gray-600 dark:text-gray-300 tabular-nums whitespace-nowrap">
                    <span x-text="hasLoaded ? filteredStudents().length : 0"></span>&nbsp;student(s)
                </span>
            </div>
        </div>

        <!-- Toolbar Seam -->
        <div class="px-6 py-3.5 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/20 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
            <!-- Search + Status Tabs -->
            <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1 min-w-0">
                <div class="relative w-full sm:w-72 shrink-0">
                    <input
                        type="text"
                        x-model="searchQuery"
                        placeholder="Search name, ID, or roll..."
                        class="w-full h-10 pl-9 pr-3.5 text-xs font-semibold bg-white dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all"
                    >
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>

                <div class="flex flex-wrap items-center gap-1.5" x-show="hasLoaded" x-cloak>
                    <template x-for="tab in statusTabs()" :key="tab.key">
                        <button
                            type="button"
                            @click="statusFilter = tab.key"
                            :class="statusFilter === tab.key
                                ? 'bg-themeBlue text-white border-themeBlue shadow-sm'
                                : 'bg-white dark:bg-themeDark text-gray-600 dark:text-gray-300 border-gray-200/80 dark:border-white/[0.08] hover:border-themeBlue/50'"
                            class="px-3 py-1.5 rounded-lg border text-[10px] font-black uppercase tracking-wider transition-all whitespace-nowrap tabular-nums cursor-pointer"
                            x-text="tab.label + ' (' + tab.count + ')'"
                        ></button>
                    </template>
                </div>
            </div>

            <!-- Bulk Selection Controls -->
            <div class="flex flex-wrap items-center gap-2 shrink-0" x-show="hasLoaded && students.length > 0" x-cloak>
                <button
                    type="button"
                    @click="selectAllPassed()"
                    class="h-9 px-3 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 border border-themeGreen/25 text-[10px] font-black uppercase tracking-wider text-themeGreen dark:text-emerald-400 hover:bg-emerald-100 dark:hover:bg-themeGreen/25 transition-colors whitespace-nowrap cursor-pointer"
                >
                    Select Passed
                </button>
                <button
                    type="button"
                    @click="selectAllActive()"
                    class="h-9 px-3 rounded-lg bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider text-themeBlue dark:text-sky-300 hover:bg-sky-100 dark:hover:bg-themeBlue/25 transition-colors whitespace-nowrap cursor-pointer"
                >
                    Select All
                </button>
                <button
                    type="button"
                    @click="clearSelection()"
                    class="h-9 px-3 rounded-lg bg-white dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] text-[10px] font-black uppercase tracking-wider text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/10 transition-colors whitespace-nowrap cursor-pointer"
                >
                    Clear
                </button>
                <button
                    type="button"
                    x-show="manualOverrideCount > 0 && actionMode === 'promote'"
                    @click="resetCustomRolls()"
                    class="h-9 px-3 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-500/25 transition-colors whitespace-nowrap cursor-pointer tabular-nums"
                    x-text="'Reset Custom (' + manualOverrideCount + ')'"
                ></button>
            </div>
        </div>

        <!-- Table Content -->
        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/70 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 w-12 text-center">
                                <input
                                    type="checkbox"
                                    :checked="allFilteredSelected()"
                                    :disabled="!hasLoaded || filteredStudents().length === 0"
                                    @change="toggleAllFiltered($event.target.checked)"
                                    aria-label="Select all visible students"
                                    class="w-4 h-4 rounded-md border-2 border-gray-300 dark:border-gray-600 text-themeBlue focus:ring-4 focus:ring-themeBlue/10 cursor-pointer disabled:opacity-40"
                                >
                            </th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center w-20 whitespace-nowrap">Merit</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] min-w-[260px]">Student Profile</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] min-w-[200px]">Last Result</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center min-w-[220px] whitespace-nowrap" x-text="actionMode === 'graduate' ? 'Roll &amp; Status' : 'Roll Transition (Old → New)'"></th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right w-32 whitespace-nowrap">Action</th>
                        </tr>
                    </thead>

                    <!-- Skeleton Loading Rows (Rule 9) -->
                    <tbody x-show="isLoading" x-cloak>
                        <template x-for="sk in 6" :key="'sk-' + sk">
                            <tr class="animate-pulse">
                                <td class="text-center"><div class="h-4 w-4 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded"></div></td>
                                <td class="text-center"><div class="h-6 w-10 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-lg"></div></td>
                                <td>
                                    <div class="flex items-center gap-3.5">
                                        <div class="w-11 h-11 rounded-xl bg-gray-200 dark:bg-gray-700/60 shrink-0"></div>
                                        <div class="space-y-2">
                                            <div class="h-4 w-36 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                                            <div class="h-3 w-44 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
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
                                    <div class="flex items-center justify-center gap-2">
                                        <div class="h-8 w-10 bg-gray-200 dark:bg-gray-700/60 rounded-lg"></div>
                                        <div class="h-3 w-4 bg-gray-200 dark:bg-gray-700/60 rounded"></div>
                                        <div class="h-9 w-20 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
                                    </div>
                                </td>
                                <td class="text-right"><div class="h-6 w-20 ml-auto bg-gray-200 dark:bg-gray-700/60 rounded-lg"></div></td>
                            </tr>
                        </template>
                    </tbody>

                    <!-- Initial Prompt State -->
                    <tbody x-show="!isLoading && !hasLoaded">
                        <tr>
                            <td colspan="6" class="!py-16 !px-6 text-center">
                                <div class="w-16 h-16 rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.08] flex items-center justify-center mx-auto mb-4 text-themeBlue">
                                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.7">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h14.25M3 9h9.75M3 13.5h5.25m5.25-.75L17.25 9m0 0L21 12.75M17.25 9v12"/>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-black text-gray-900 dark:text-white tracking-tight">Ready to Rank &amp; Promote</h3>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1 max-w-md mx-auto">
                                    Select the current branch, session, and class above, then click <strong class="text-gray-700 dark:text-gray-200">Load Students</strong> to generate the verified merit list.
                                </p>
                            </td>
                        </tr>
                    </tbody>

                    <!-- Empty Result State -->
                    <tbody x-show="!isLoading && hasLoaded && filteredStudents().length === 0" x-cloak>
                        <tr>
                            <td colspan="6" class="!py-16 !px-6 text-center">
                                <div class="w-16 h-16 rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.08] flex items-center justify-center mx-auto mb-4 text-gray-400 dark:text-gray-500">
                                    <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                </div>
                                <h3 class="text-lg font-black text-gray-900 dark:text-white tracking-tight" x-text="students.length === 0 ? 'No Active Students Found' : 'No Matching Students'"></h3>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1 max-w-md mx-auto">
                                    <span x-show="students.length === 0 && counts.excluded_inactive > 0" x-text="counts.excluded_inactive + ' inactive/graduated student(s) in this cohort were automatically excluded.'"></span>
                                    <span x-show="students.length === 0 && counts.excluded_inactive === 0">Try choosing a different branch, session, class, or section.</span>
                                    <span x-show="students.length > 0">Clear the search query or switch the result filter tab.</span>
                                </p>
                            </td>
                        </tr>
                    </tbody>

                    <!-- Student Rows -->
                    <tbody x-show="!isLoading && hasLoaded && filteredStudents().length > 0" x-cloak>
                        <template x-for="student in filteredStudents()" :key="'row-' + student.id">
                            <tr
                                class="hover:bg-gray-50/70 dark:hover:bg-themeDark/35 transition-colors"
                                :class="!student.selected ? 'opacity-75' : ''"
                            >
                                <!-- Checkbox -->
                                <td class="text-center align-middle">
                                    <input
                                        type="checkbox"
                                        :checked="student.selected"
                                        @change="toggleStudent(student, $event.target.checked)"
                                        :aria-label="'Select ' + student.student_name"
                                        class="w-4 h-4 rounded-md border-2 border-gray-300 dark:border-gray-600 text-themeBlue focus:ring-4 focus:ring-themeBlue/10 cursor-pointer"
                                    >
                                </td>

                                <!-- Merit Rank -->
                                <td class="text-center align-middle font-mono font-black text-sm tabular-nums whitespace-nowrap">
                                    <span
                                        x-show="student.merit_rank !== null"
                                        :class="student.merit_rank <= 3
                                            ? 'inline-flex items-center justify-center min-w-[2.5rem] px-2 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-xs font-black'
                                            : 'text-gray-600 dark:text-gray-300 text-sm font-black'"
                                        x-text="'#' + student.merit_rank"
                                    ></span>
                                    <span x-show="student.merit_rank === null" class="text-gray-400 dark:text-gray-500">—</span>
                                </td>

                                <!-- Student Profile (Matches Teachers Directory Avatar & Meta) -->
                                <td class="align-middle">
                                    <div class="flex items-center gap-3.5 min-w-0">
                                        <div class="w-11 h-11 rounded-xl overflow-hidden border border-gray-200/80 dark:border-white/[0.08] bg-sky-50 dark:bg-themeDark shadow-sm shrink-0 flex items-center justify-center text-xs font-black text-themeBlue">
                                            <img
                                                x-show="student.photo && !student._imgError"
                                                :src="photoUrl(student.photo)"
                                                :alt="student.student_name"
                                                x-on:error="student._imgError = true"
                                                class="w-full h-full object-cover"
                                                loading="lazy"
                                            >
                                            <span x-show="!student.photo || student._imgError" x-text="initials(student.student_name)"></span>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-sm font-bold text-gray-900 dark:text-white truncate leading-snug" x-text="student.student_name"></div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <span class="px-2 py-0.5 rounded-md bg-gray-100 dark:bg-themeDark border border-gray-200/70 dark:border-white/[0.06] text-[10px] font-mono font-bold text-gray-700 dark:text-gray-200 tabular-nums" x-text="student.student_identity || 'No ID'"></span>
                                                <span
                                                    x-show="student.current_section_name"
                                                    class="px-2 py-0.5 rounded-md bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider text-themeBlue dark:text-sky-300"
                                                    x-text="student.current_section_name"
                                                ></span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Last Result (Matches SMS Report Semantic Dot Pills) -->
                                <td class="align-middle">
                                    <div class="flex flex-col gap-1.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span
                                                :class="student.result_status === 'Pass'
                                                    ? 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border-themeGreen/25'
                                                    : (student.result_status === 'Fail'
                                                        ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-400 border-rose-200/80 dark:border-rose-500/30'
                                                        : 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 border-gray-200/80 dark:border-white/[0.08]')"
                                                class="px-2.5 py-1 text-[10px] font-black uppercase tracking-wider rounded-lg inline-flex items-center gap-1.5 border whitespace-nowrap"
                                            >
                                                <span
                                                    :class="student.result_status === 'Pass'
                                                        ? 'bg-themeGreen'
                                                        : (student.result_status === 'Fail' ? 'bg-rose-500' : 'bg-gray-400 dark:bg-gray-500')"
                                                    class="w-1.5 h-1.5 rounded-full shrink-0"
                                                ></span>
                                                <span x-text="student.result_status"></span>
                                            </span>
                                            <span
                                                x-show="student.result_status !== 'No Marks' && student.cgpa !== null"
                                                class="text-xs font-black text-gray-800 dark:text-gray-100 tabular-nums whitespace-nowrap"
                                                x-text="'GPA ' + student.cgpa + (student.final_grade ? ' (' + student.final_grade + ')' : '')"
                                            ></span>
                                        </div>
                                        <div
                                            x-show="student.result_status !== 'No Marks' && student.total_marks !== null"
                                            class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums"
                                            x-text="'Total: ' + formatNumber(student.total_marks) + (student.full_marks ? ' / ' + formatNumber(student.full_marks) : '')"
                                        ></div>
                                        <div
                                            x-show="student.result_status === 'No Marks'"
                                            class="text-[11px] font-medium text-gray-400 dark:text-gray-500"
                                            x-text="resolvedBasis === 'current_roll' ? 'Current roll order' : 'No marks recorded'"
                                        ></div>
                                    </div>
                                </td>

                                <!-- Roll Transition (Old Roll → New Roll / Target Status) -->
                                <td class="text-center align-middle">
                                    <div class="inline-flex flex-col items-center gap-1">
                                        <div class="flex items-center justify-center gap-2">
                                            <!-- Old Roll Chip -->
                                            <span
                                                class="inline-flex items-center justify-center min-w-[2.5rem] h-9 px-2.5 rounded-lg bg-gray-100 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] font-mono font-black text-sm text-gray-600 dark:text-gray-300 tabular-nums"
                                                title="Current Roll"
                                                x-text="student.current_roll || '—'"
                                            ></span>

                                            <!-- Transition Arrow -->
                                            <svg class="w-4 h-4 text-gray-400 dark:text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                                            </svg>

                                            <!-- Graduate Target Badge -->
                                            <template x-if="actionMode === 'graduate'">
                                                <span
                                                    :class="student.selected
                                                        ? 'bg-amber-50 dark:bg-amber-500/15 border-amber-200/80 dark:border-amber-500/30 text-amber-700 dark:text-amber-300'
                                                        : 'bg-gray-100 dark:bg-themeDark border-gray-200/80 dark:border-white/[0.08] text-gray-400 dark:text-gray-500'"
                                                    class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border text-[10px] font-black uppercase tracking-wider whitespace-nowrap"
                                                >
                                                    <span :class="student.selected ? 'bg-amber-500' : 'bg-gray-400 dark:bg-gray-500'" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
                                                    <span x-text="student.selected ? 'Graduated' : 'Unchanged'"></span>
                                                </span>
                                            </template>

                                            <!-- Promote New Roll Inline Input -->
                                            <template x-if="actionMode === 'promote'">
                                                <div class="inline-flex items-center gap-1.5">
                                                    <input
                                                        x-show="student.selected"
                                                        type="text"
                                                        inputmode="numeric"
                                                        aria-label="New roll number"
                                                        :value="student.newRoll"
                                                        @input="onManualRollInput(student, $event.target.value)"
                                                        :class="student.rollError
                                                            ? 'border-rose-400 dark:border-rose-500 bg-rose-50/70 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300 focus:border-rose-500 focus:ring-rose-500/15'
                                                            : (student.isManualRoll
                                                                ? 'border-amber-300 dark:border-amber-500/60 bg-amber-50/70 dark:bg-amber-500/10 text-amber-900 dark:text-amber-200 focus:border-amber-500 focus:ring-amber-500/15'
                                                                : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:ring-themeBlue/15')"
                                                        class="w-20 h-9 px-2 rounded-xl border-2 text-center font-mono font-black text-sm tabular-nums focus:outline-none focus:ring-4 transition-all"
                                                    >
                                                    <button
                                                        type="button"
                                                        x-show="student.selected && student.isManualRoll"
                                                        @click="clearManualRoll(student)"
                                                        title="Revert to auto gapless roll"
                                                        aria-label="Revert to auto roll"
                                                        class="w-7 h-7 rounded-lg bg-amber-100 dark:bg-amber-500/20 border border-amber-200/80 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 hover:bg-amber-200 dark:hover:bg-amber-500/30 flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                                                    >
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                                    </button>
                                                    <span
                                                        x-show="!student.selected"
                                                        class="inline-flex items-center justify-center w-20 h-9 rounded-xl border border-dashed border-gray-200 dark:border-white/[0.1] font-mono text-sm font-bold text-gray-400 dark:text-gray-500"
                                                    >—</span>
                                                </div>
                                            </template>
                                        </div>

                                        <span
                                            x-show="actionMode === 'promote' && student.selected && student.isManualRoll && !student.rollError"
                                            class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-[9px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300"
                                        >Custom</span>
                                        <span
                                            x-show="actionMode === 'promote' && student.selected && student.rollError"
                                            class="text-[10px] font-bold text-rose-600 dark:text-rose-400 leading-tight max-w-[160px]"
                                            x-text="student.rollError"
                                        ></span>
                                    </div>
                                </td>

                                <!-- Row Action Status (Matches SMS Report Dot Pills) -->
                                <td class="text-right align-middle whitespace-nowrap">
                                    <span
                                        x-show="student.selected"
                                        :class="actionMode === 'graduate'
                                            ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/80 dark:border-amber-500/30'
                                            : 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/25'"
                                        class="px-2.5 py-1 rounded-lg border text-[10px] font-black uppercase tracking-wider inline-flex items-center gap-1.5 whitespace-nowrap"
                                    >
                                        <span :class="actionMode === 'graduate' ? 'bg-amber-500' : 'bg-themeBlue'" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
                                        <span x-text="actionMode === 'graduate' ? 'Graduate' : 'Promote'"></span>
                                    </span>
                                    <span
                                        x-show="!student.selected"
                                        class="px-2.5 py-1 rounded-lg border bg-gray-100 dark:bg-themeDark text-gray-500 dark:text-gray-400 border-gray-200/80 dark:border-white/[0.08] text-[10px] font-black uppercase tracking-wider inline-flex items-center gap-1.5 whitespace-nowrap"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-gray-400 dark:bg-gray-500 shrink-0"></span>
                                        <span>Stay Back</span>
                                    </span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Summary & Submit Footer Bar (Matches SMS Report Footer Seam) -->
        <div
            x-show="hasLoaded && students.length > 0"
            x-cloak
            class="px-6 py-4 bg-gray-50/40 dark:bg-themeDark/25 border-t border-gray-100 dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
        >
            <div class="space-y-1 min-w-0">
                <div class="text-xs sm:text-sm font-semibold text-gray-600 dark:text-gray-300 flex flex-wrap items-center gap-2">
                    <span>
                        Selected:
                        <span class="font-mono font-black text-gray-900 dark:text-white tabular-nums" x-text="selectedCount"></span>
                        of
                        <span class="font-mono font-black text-gray-900 dark:text-white tabular-nums" x-text="students.length"></span>
                        student(s)
                    </span>
                    <template x-if="actionMode === 'promote' && selectedCount > 0">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-[11px] font-mono font-black text-themeBlue dark:text-sky-300 tabular-nums" x-text="'Rolls ' + rollRangeText"></span>
                    </template>
                    <template x-if="actionMode === 'graduate' && selectedCount > 0">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300">Graduated / Passed Out</span>
                    </template>
                </div>
                <div class="text-xs font-semibold">
                    <span x-show="rollErrorCount > 0 && actionMode === 'promote'" class="text-rose-600 dark:text-rose-400" x-text="rollErrorCount + ' roll conflict(s) / invalid value(s) must be fixed before confirming.'"></span>
                    <span x-show="rollErrorCount === 0 && hasSameCohortError" class="text-rose-600 dark:text-rose-400">Choose a different target cohort before promoting.</span>
                    <span x-show="rollErrorCount === 0 && !hasSameCohortError && selectedCount === 0" class="text-gray-500 dark:text-gray-400">Select at least one student to continue.</span>
                    <span x-show="rollErrorCount === 0 && !hasSameCohortError && selectedCount > 0 && skippedOccupiedCount > 0 && actionMode === 'promote'" class="text-amber-700 dark:text-amber-300" x-text="'Safely skipping ' + skippedOccupiedCount + ' occupied target roll(s).'"></span>
                    <span x-show="rollErrorCount === 0 && !hasSameCohortError && selectedCount > 0 && (skippedOccupiedCount === 0 || actionMode === 'graduate')" class="text-gray-500 dark:text-gray-400">Unchecked students remain untouched in their current class.</span>
                </div>
            </div>

            <button
                type="button"
                @click="openConfirmModal()"
                :disabled="!canSubmit || isSubmitting"
                :class="actionMode === 'graduate'
                    ? 'bg-gradient-to-r from-amber-500 to-emerald-600'
                    : 'bg-gradient-to-r from-themeBlue to-themeGreen'"
                class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all active:scale-95 disabled:opacity-50 disabled:pointer-events-none whitespace-nowrap shrink-0 cursor-pointer"
            >
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span x-text="actionMode === 'graduate' ? 'Review & Graduate' : 'Review & Confirm'"></span>
            </button>
        </div>
    </div>

    <!-- Review & Confirm Modal (Rule 3 & Rule 8: Teleported z-[9999] Full-Viewport Glassmorphic) -->
    <template x-teleport="body">
        <div
            x-show="showConfirmModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            class="!m-0 fixed inset-0 w-screen h-screen z-[9999] flex items-center justify-center p-4 sm:p-6 bg-black/45 backdrop-blur-md overflow-y-auto"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click.self="if (!isSubmitting) showConfirmModal = false"
        >
            <div
                x-show="showConfirmModal"
                class="w-full max-w-xl max-h-[90vh] flex flex-col bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-2xl overflow-hidden"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 translate-y-2 scale-95"
            >
                <!-- Modal Header -->
                <div class="px-5 sm:px-6 py-4 sm:py-5 border-b border-gray-100 dark:border-white/[0.08] flex items-center justify-between gap-4 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div
                            :class="actionMode === 'graduate' ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300 border-amber-200 dark:border-amber-500/30' : 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border-themeBlue/20'"
                            class="w-10 h-10 rounded-2xl border flex items-center justify-center shrink-0"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-lg font-black text-gray-900 dark:text-white tracking-tight leading-tight" x-text="actionMode === 'graduate' ? 'Confirm Student Graduation' : 'Confirm Student Promotion'"></h3>
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5">Verify cohort mapping and counts before saving</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Close modal"
                        @click="if (!isSubmitting) showConfirmModal = false"
                        :disabled="isSubmitting"
                        class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white hover:bg-gray-200/80 dark:hover:bg-white/10 flex items-center justify-center transition-colors shrink-0 disabled:opacity-50"
                    >
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="px-5 sm:px-6 py-5 space-y-4 overflow-y-auto flex-1">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.06] p-3.5">
                            <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">From Cohort</div>
                            <div class="text-xs font-black text-gray-900 dark:text-white" x-text="classLabel(filters.from_class, 'Class') + ' · ' + sessionLabel(filters.from_session, 'Session')"></div>
                            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5" x-text="branchLabel(filters.from_branch, 'Branch') + (filters.from_section ? ' · ' + sectionLabel(filters.from_section, '') : ' · All Sections')"></div>
                        </div>

                        <div
                            :class="actionMode === 'graduate'
                                ? 'bg-amber-50/70 dark:bg-amber-500/10 border-amber-200 dark:border-amber-500/25'
                                : 'bg-emerald-50/70 dark:bg-themeGreen/10 border-emerald-200 dark:border-themeGreen/25'"
                            class="rounded-2xl border p-3.5"
                        >
                            <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1" x-text="actionMode === 'graduate' ? 'New Status' : 'To Cohort'"></div>
                            <template x-if="actionMode === 'promote'">
                                <div>
                                    <div class="text-xs font-black text-gray-900 dark:text-white" x-text="classLabel(target.to_class, 'Class') + ' · ' + sessionLabel(target.to_session, 'Session')"></div>
                                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mt-0.5" x-text="branchLabel(target.to_branch, 'Branch') + ' · ' + sectionLabel(target.to_section, 'Section') + (target.to_shift ? ' · ' + shiftLabel(target.to_shift, '') : ' · Keep Shift')"></div>
                                </div>
                            </template>
                            <template x-if="actionMode === 'graduate'">
                                <div>
                                    <div class="text-xs font-black text-amber-800 dark:text-amber-300">Graduated / Passed Out</div>
                                    <div class="text-[11px] font-semibold text-amber-700/80 dark:text-amber-200/80 mt-0.5">Academic history & status log recorded</div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Summary Stats Grid (Matched Height & Baseline Alignment) -->
                    <div class="grid grid-cols-3 gap-2.5 text-center">
                        <div class="rounded-2xl bg-sky-50/80 dark:bg-themeBlue/10 border border-themeBlue/20 p-3 min-h-[76px] flex flex-col items-center justify-center">
                            <div class="text-xl font-black text-themeBlue tabular-nums leading-none" x-text="selectedCount"></div>
                            <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 mt-1.5 leading-none">Selected</div>
                        </div>
                        <div class="rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.06] p-3 min-h-[76px] flex flex-col items-center justify-center">
                            <div class="text-xl font-black text-gray-700 dark:text-gray-200 tabular-nums leading-none" x-text="students.length - selectedCount"></div>
                            <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 mt-1.5 leading-none">Staying Back</div>
                        </div>
                        <div class="rounded-2xl bg-emerald-50/80 dark:bg-themeGreen/10 border border-themeGreen/20 p-3 min-h-[76px] flex flex-col items-center justify-center">
                            <div class="text-xl font-black text-themeGreen dark:text-emerald-300 font-mono tabular-nums leading-none whitespace-nowrap" x-text="actionMode === 'graduate' ? 'N/A' : rollRangeText"></div>
                            <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 mt-1.5 leading-none" x-text="actionMode === 'graduate' ? 'Rolls' : 'Roll Range'"></div>
                        </div>
                    </div>

                    <div class="text-xs font-semibold text-gray-600 dark:text-gray-300 space-y-1.5 rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.06] p-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-gray-500 dark:text-gray-400">Verified Result Basis:</span>
                            <span class="font-black text-gray-900 dark:text-white" x-text="resolvedBasisLabel"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-gray-500 dark:text-gray-400">Selected Breakdown:</span>
                            <span class="tabular-nums font-bold" x-text="selectedBreakdownText()"></span>
                        </div>
                        <div x-show="actionMode === 'promote' && manualOverrideCount > 0" class="flex items-center justify-between gap-2">
                            <span class="text-gray-500 dark:text-gray-400">Manual Roll Overrides:</span>
                            <span class="font-bold text-amber-600 dark:text-amber-400 tabular-nums" x-text="manualOverrideCount + ' student(s)'"></span>
                        </div>
                        <div x-show="actionMode === 'promote' && skippedOccupiedCount > 0" class="flex items-center justify-between gap-2">
                            <span class="text-gray-500 dark:text-gray-400">Occupied Rolls Skipped:</span>
                            <span class="font-bold text-amber-600 dark:text-amber-400 tabular-nums" x-text="skippedOccupiedCount + ' roll(s)'"></span>
                        </div>
                    </div>

                    <!-- Risk Callout if any Failed / No Marks manually selected or completeness warning -->
                    <div
                        x-show="selectedFailedOrNoMarksCount() > 0 && resolvedBasis !== 'current_roll'"
                        class="rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 px-3.5 py-2.5 text-xs font-semibold text-amber-800 dark:text-amber-200"
                        x-text="selectedFailedOrNoMarksCount() + ' selected student(s) currently have Failed or No Marks status. Verify this override is intentional.'"
                    ></div>

                    <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">
                        Academic history snapshots are computed and verified server-side inside an atomic transaction.
                    </p>
                </div>

                <!-- Modal Footer -->
                <div class="px-5 sm:px-6 py-4 bg-gray-50/80 dark:bg-themeDark/70 border-t border-gray-100 dark:border-white/[0.08] flex items-center justify-end gap-2.5 shrink-0">
                    <button
                        type="button"
                        @click="showConfirmModal = false"
                        :disabled="isSubmitting"
                        class="h-11 px-5 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-gray-700 text-xs font-black uppercase tracking-[0.12em] text-gray-600 dark:text-gray-300 hover:border-gray-300 transition-all disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="executeSubmit()"
                        :disabled="isSubmitting"
                        :class="actionMode === 'graduate'
                            ? 'bg-gradient-to-r from-amber-500 to-emerald-600'
                            : 'bg-gradient-to-r from-themeBlue to-themeGreen'"
                        class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg transition-all active:scale-95 disabled:opacity-80 disabled:cursor-wait"
                    >
                        <svg x-show="isSubmitting" class="w-4 h-4 animate-spin shrink-0 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-30" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-95" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span x-text="isSubmitting ? 'Processing...' : (actionMode === 'graduate' ? 'Confirm Graduation' : 'Confirm Promotion')"></span>
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
    function promotionPage() {
        const initialBranches = @json($branches ?? []);
        const initialSessions = @json($sessions ?? []);
        const initialClasses = @json($classes ?? []);
        const initialShifts = @json($shifts ?? []);
        const initialSections = @json($sections ?? []);
        const defaultBranchId = @json($defaultBranchId ?? null);
        const defaultFromSessionId = @json($defaultFromSessionId ?? null);
        const defaultToSessionId = @json($defaultToSessionId ?? null);
        const defaultSectionId = @json($defaultSectionId ?? null);

        const endpoints = {
            preview: @json(route('students.promotion.list')),
            targetInfo: @json(route('students.promotion.target-info')),
            submit: @json(route('students.promote')),
        };

        const csrfToken = () => {
            const meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.content : '';
        };

        return {
            activeDropdown: null,
            branches: initialBranches,
            sessions: initialSessions,
            classes: initialClasses,
            shifts: initialShifts,
            sections: initialSections,

            filters: {
                from_branch: defaultBranchId ? String(defaultBranchId) : '',
                from_session: defaultFromSessionId ? String(defaultFromSessionId) : '',
                from_class: '',
                from_section: '',
                from_shift: '',
                result_basis: 'auto',
            },

            target: {
                to_branch: defaultBranchId ? String(defaultBranchId) : '',
                to_session: defaultToSessionId ? String(defaultToSessionId) : '',
                to_class: '',
                to_section: defaultSectionId ? String(defaultSectionId) : '',
                to_shift: '',
            },

            targetBranchOverridden: false,
            actionMode: 'promote',
            isFromTopClass: false,

            hasLoaded: false,
            isLoading: false,
            isSubmitting: false,
            occupancyLoading: false,
            showConfirmModal: false,

            students: [],
            availableBases: [],
            resolvedBasis: '',
            resolvedBasisLabel: '',
            completenessWarning: null,
            counts: {
                total_active: 0,
                passed: 0,
                failed: 0,
                no_marks: 0,
                excluded_inactive: 0,
            },
            targetOccupancy: {
                existing_count: 0,
                occupied_rolls: [],
                occupied_roll_strings: [],
                next_free_roll: 1,
                max_existing_roll: 0,
            },

            searchQuery: '',
            statusFilter: 'all',

            selectedCount: 0,
            manualOverrideCount: 0,
            rollErrorCount: 0,
            skippedOccupiedCount: 0,
            rollRangeText: '—',

            init() {
                this.$watch('showConfirmModal', (open) => {
                    document.body.classList.toggle('overflow-hidden', Boolean(open));
                });
                // Default to first class only if user hasn't picked one; leave blank or auto-pick Play for instant readiness
                const playCls = this.classes.find((c) => c.class_name.toLowerCase() === 'play') || this.classes[0];
                if (playCls) {
                    this.filters.from_class = String(playCls.id);
                    this.syncTopClassAndNextClass(playCls.id);
                }
                if (this.targetReady) {
                    this.fetchTargetOccupancy();
                }
            },

            get canLoad() {
                return Boolean(this.filters.from_branch && this.filters.from_session && this.filters.from_class);
            },

            get targetReady() {
                return Boolean(this.target.to_branch && this.target.to_session && this.target.to_class && this.target.to_section);
            },

            get hasSameCohortError() {
                if (this.actionMode !== 'promote' || !this.targetReady) return false;
                if (String(this.filters.from_branch) !== String(this.target.to_branch)) return false;
                if (String(this.filters.from_session) !== String(this.target.to_session)) return false;
                if (String(this.filters.from_class) !== String(this.target.to_class)) return false;
                if (this.filters.from_section && String(this.filters.from_section) === String(this.target.to_section)) {
                    return true;
                }
                if (!this.filters.from_section && this.students.some((s) => s.selected && String(s.current_section_id) === String(this.target.to_section))) {
                    return true;
                }
                return false;
            },

            get canSubmit() {
                if (!this.hasLoaded || this.selectedCount === 0) return false;
                if (this.actionMode === 'graduate') {
                    return this.isFromTopClass;
                }
                return this.targetReady && !this.hasSameCohortError && this.rollErrorCount === 0;
            },

            toggleDropdown(name) {
                this.activeDropdown = this.activeDropdown === name ? null : name;
            },

            branchLabel(id, fallback) {
                const match = this.branches.find((b) => String(b.id) === String(id));
                return match ? match.branch_name : fallback;
            },

            sessionLabel(id, fallback) {
                const match = this.sessions.find((s) => String(s.id) === String(id));
                return match ? match.session_name : fallback;
            },

            classLabel(id, fallback) {
                const match = this.classes.find((c) => String(c.id) === String(id));
                return match ? match.class_name : fallback;
            },

            sectionLabel(id, fallback) {
                const match = this.sections.find((s) => String(s.id) === String(id));
                return match ? match.section_name : fallback;
            },

            shiftLabel(id, fallback) {
                const match = this.shifts.find((s) => String(s.id) === String(id));
                return match ? match.shift_name : fallback;
            },

            currentBasisLabel() {
                if (this.filters.result_basis === 'auto') {
                    return this.hasLoaded && this.resolvedBasisLabel
                        ? 'Auto · ' + this.resolvedBasisLabel
                        : 'Auto (Recommended)';
                }
                const match = this.availableBases.find((b) => b.key === this.filters.result_basis);
                return match ? match.label : 'Auto (Recommended)';
            },

            selectFromBranch(id) {
                this.filters.from_branch = String(id);
                if (!this.targetBranchOverridden) {
                    this.target.to_branch = String(id);
                    this.fetchTargetOccupancy();
                }
                this.activeDropdown = null;
            },

            selectToBranch(id) {
                this.target.to_branch = String(id);
                this.targetBranchOverridden = true;
                this.activeDropdown = null;
                this.fetchTargetOccupancy();
            },

            selectFromSession(id) {
                this.filters.from_session = String(id);
                this.activeDropdown = null;
                // Auto-suggest next session
                const idx = this.sessions.findIndex((s) => String(s.id) === String(id));
                if (idx >= 0 && this.sessions[idx + 1]) {
                    this.target.to_session = String(this.sessions[idx + 1].id);
                    this.fetchTargetOccupancy();
                }
            },

            selectFromClass(id) {
                this.filters.from_class = String(id);
                this.filters.result_basis = 'auto';
                this.activeDropdown = null;
                this.syncTopClassAndNextClass(id);
                this.fetchTargetOccupancy();
            },

            syncTopClassAndNextClass(classId) {
                const cls = this.classes.find((c) => String(c.id) === String(classId));
                this.isFromTopClass = Boolean(cls && cls.is_top_class);
                if (this.isFromTopClass) {
                    this.target.to_class = '';
                    this.actionMode = 'graduate';
                } else {
                    this.actionMode = 'promote';
                    if (cls && cls.next_class_id) {
                        this.target.to_class = String(cls.next_class_id);
                    }
                }
            },

            setActionMode(mode) {
                this.actionMode = mode;
                if (mode === 'promote') {
                    this.recalculateRolls();
                    if (this.targetReady) {
                        this.fetchTargetOccupancy();
                    }
                }
            },

            selectResultBasis(key) {
                this.filters.result_basis = key;
                this.activeDropdown = null;
                if (this.hasLoaded && this.canLoad) {
                    this.fetchStudents();
                }
            },

            visibleOccupiedRolls() {
                return (this.targetOccupancy.occupied_roll_strings || []).slice(0, 12);
            },

            hiddenOccupiedRollsCount() {
                const total = (this.targetOccupancy.occupied_roll_strings || []).length;
                return total > 12 ? total - 12 : 0;
            },

            async fetchTargetOccupancy() {
                if (!this.targetReady) {
                    this.targetOccupancy = {
                        existing_count: 0,
                        occupied_rolls: [],
                        occupied_roll_strings: [],
                        next_free_roll: 1,
                        max_existing_roll: 0,
                    };
                    this.recalculateRolls();
                    return;
                }

                this.occupancyLoading = true;
                try {
                    const params = new URLSearchParams({
                        branch_id: this.target.to_branch,
                        session_year_id: this.target.to_session,
                        class_id: this.target.to_class,
                        section_id: this.target.to_section,
                    });
                    const res = await fetch(endpoints.targetInfo + '?' + params.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    const json = await res.json();
                    if (res.ok && json.status === 'success') {
                        this.targetOccupancy = {
                            existing_count: Number(json.existing_count || 0),
                            occupied_rolls: Array.isArray(json.occupied_rolls) ? json.occupied_rolls : [],
                            occupied_roll_strings: Array.isArray(json.occupied_roll_strings) ? json.occupied_roll_strings : [],
                            next_free_roll: Number(json.next_free_roll || 1),
                            max_existing_roll: Number(json.max_existing_roll || 0),
                        };
                        this.recalculateRolls();
                    }
                } catch (_) {
                    // Fail silently on occupancy preview; server validates authoritatively on submit
                } finally {
                    this.occupancyLoading = false;
                }
            },

            async fetchStudents() {
                if (!this.canLoad) return;

                this.isLoading = true;
                this.activeDropdown = null;
                this.statusFilter = 'all';
                this.searchQuery = '';

                try {
                    const params = new URLSearchParams({
                        branch_id: this.filters.from_branch,
                        session_year_id: this.filters.from_session,
                        class_id: this.filters.from_class,
                        result_basis: this.filters.result_basis || 'auto',
                    });
                    if (this.filters.from_section) params.set('section_id', this.filters.from_section);
                    if (this.filters.from_shift) params.set('shift_id', this.filters.from_shift);
                    if (this.target.to_branch) params.set('to_branch', this.target.to_branch);
                    if (this.target.to_session) params.set('to_session', this.target.to_session);
                    if (this.target.to_class) params.set('to_class', this.target.to_class);
                    if (this.target.to_section) params.set('to_section', this.target.to_section);

                    const res = await fetch(endpoints.preview + '?' + params.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    const json = await res.json();

                    if (!res.ok) {
                        const msg = this.extractErrorMessage(json, 'Could not load students for promotion.');
                        if (typeof showDanger === 'function') {
                            await showDanger('Load Failed', msg);
                        }
                        return;
                    }

                    this.hasLoaded = true;
                    this.isFromTopClass = Boolean(json.is_top_class);
                    if (this.isFromTopClass && !this.target.to_class) {
                        this.actionMode = 'graduate';
                    }

                    this.availableBases = Array.isArray(json.available_bases) ? json.available_bases : [];
                    this.resolvedBasis = json.resolved_basis || '';
                    this.resolvedBasisLabel = json.resolved_basis_label || '';
                    this.completenessWarning = json.completeness_warning || null;

                    if (json.counts) {
                        this.counts = {
                            total_active: Number(json.counts.total_active || 0),
                            passed: Number(json.counts.passed || 0),
                            failed: Number(json.counts.failed || 0),
                            no_marks: Number(json.counts.no_marks || 0),
                            excluded_inactive: Number(json.counts.excluded_inactive || 0),
                        };
                    }

                    if (json.target_occupancy) {
                        this.targetOccupancy = {
                            existing_count: Number(json.target_occupancy.existing_count || 0),
                            occupied_rolls: Array.isArray(json.target_occupancy.occupied_rolls) ? json.target_occupancy.occupied_rolls : [],
                            occupied_roll_strings: Array.isArray(json.target_occupancy.occupied_roll_strings) ? json.target_occupancy.occupied_roll_strings : [],
                            next_free_roll: Number(json.target_occupancy.next_free_roll || 1),
                            max_existing_roll: Number(json.target_occupancy.max_existing_roll || 0),
                        };
                    }

                    const rows = Array.isArray(json.students) ? json.students : [];
                    this.students = rows.map((row) => ({
                        ...row,
                        selected: Boolean(row.default_selected),
                        newRoll: '',
                        isManualRoll: false,
                        rollError: '',
                        _imgError: false,
                    }));

                    this.recalculateRolls();
                } catch (_) {
                    if (typeof showDanger === 'function') {
                        await showDanger('Network Error', 'Failed to communicate with the server. Please try again.');
                    }
                } finally {
                    this.isLoading = false;
                }
            },

            statusTabs() {
                return [
                    { key: 'all', label: 'All', count: this.counts.total_active },
                    { key: 'Pass', label: 'Passed', count: this.counts.passed },
                    { key: 'Fail', label: 'Failed', count: this.counts.failed },
                    { key: 'No Marks', label: 'No Marks', count: this.counts.no_marks },
                ];
            },

            filteredStudents() {
                const q = this.searchQuery.trim().toLowerCase();
                return this.students.filter((s) => {
                    if (this.statusFilter !== 'all' && s.result_status !== this.statusFilter) {
                        return false;
                    }
                    if (!q) return true;
                    return (
                        String(s.student_name || '').toLowerCase().includes(q) ||
                        String(s.student_identity || '').toLowerCase().includes(q) ||
                        String(s.current_roll || '').toLowerCase().includes(q)
                    );
                });
            },

            allFilteredSelected() {
                const list = this.filteredStudents();
                return list.length > 0 && list.every((s) => s.selected);
            },

            toggleAllFiltered(checked) {
                for (const s of this.filteredStudents()) {
                    s.selected = checked;
                    if (!checked) {
                        s.isManualRoll = false;
                        s.newRoll = '';
                        s.rollError = '';
                    }
                }
                this.recalculateRolls();
            },

            toggleStudent(student, checked) {
                student.selected = checked;
                if (!checked) {
                    student.isManualRoll = false;
                    student.newRoll = '';
                    student.rollError = '';
                }
                this.recalculateRolls();
            },

            selectAllPassed() {
                for (const s of this.students) {
                    const shouldSelect = s.result_status === 'Pass';
                    s.selected = shouldSelect;
                    if (!shouldSelect) {
                        s.isManualRoll = false;
                        s.newRoll = '';
                        s.rollError = '';
                    }
                }
                this.recalculateRolls();
            },

            selectAllActive() {
                for (const s of this.students) {
                    s.selected = true;
                }
                this.recalculateRolls();
            },

            clearSelection() {
                for (const s of this.students) {
                    s.selected = false;
                    s.isManualRoll = false;
                    s.newRoll = '';
                    s.rollError = '';
                }
                this.recalculateRolls();
            },

            resetCustomRolls() {
                for (const s of this.students) {
                    s.isManualRoll = false;
                    s.rollError = '';
                }
                this.recalculateRolls();
            },

            onManualRollInput(student, value) {
                const cleaned = String(value || '').trim();
                student.newRoll = cleaned;
                student.isManualRoll = true;
                this.recalculateRolls();
            },

            clearManualRoll(student) {
                student.isManualRoll = false;
                student.rollError = '';
                this.recalculateRolls();
            },

            recalculateRolls() {
                const occupiedSet = new Set(
                    (this.targetOccupancy.occupied_roll_strings || []).map((r) => String(r).trim().toLowerCase())
                );
                const rollPattern = /^(?!0+$)[A-Za-z0-9][A-Za-z0-9-]*$/;

                const reservedSet = new Set();
                let manualCount = 0;
                let selectedTotal = 0;

                // Pass 1: lock valid manual roll overrides so auto-assign never collides with them
                for (const s of this.students) {
                    s.rollError = '';
                    if (!s.selected) {
                        s.newRoll = '';
                        continue;
                    }
                    selectedTotal++;
                    if (s.isManualRoll) {
                        manualCount++;
                        const key = String(s.newRoll || '').trim().toLowerCase();
                        if (key && rollPattern.test(s.newRoll)) {
                            reservedSet.add(key);
                        }
                    }
                }

                // Pass 2: assign sequential gapless rolls skipping occupied + reserved manual rolls
                let cursor = 1;
                let skippedCount = 0;
                const numericAssigned = [];

                for (const s of this.students) {
                    if (!s.selected) continue;

                    if (!s.isManualRoll) {
                        while (occupiedSet.has(String(cursor)) || reservedSet.has(String(cursor))) {
                            if (occupiedSet.has(String(cursor))) {
                                skippedCount++;
                            }
                            cursor++;
                        }
                        const assigned = String(cursor);
                        s.newRoll = assigned;
                        reservedSet.add(assigned);
                        numericAssigned.push(cursor);
                        cursor++;
                    } else if (/^\d+$/.test(s.newRoll) && Number(s.newRoll) > 0) {
                        numericAssigned.push(Number(s.newRoll));
                    }
                }

                // Pass 3: validate every selected roll (format, occupied collision, duplicate inside batch)
                const freqMap = {};
                for (const s of this.students) {
                    if (!s.selected) continue;
                    const key = String(s.newRoll || '').trim().toLowerCase();
                    if (!key) continue;
                    freqMap[key] = (freqMap[key] || 0) + 1;
                }

                let errors = 0;
                for (const s of this.students) {
                    if (!s.selected) continue;
                    const val = String(s.newRoll || '').trim();
                    const key = val.toLowerCase();

                    if (!val) {
                        s.rollError = 'Required';
                        errors++;
                    } else if (!rollPattern.test(val)) {
                        s.rollError = 'Invalid roll';
                        errors++;
                    } else if (this.actionMode === 'promote' && occupiedSet.has(key)) {
                        s.rollError = 'Occupied in target';
                        errors++;
                    } else if (freqMap[key] > 1) {
                        s.rollError = 'Duplicate roll';
                        errors++;
                    }
                }

                this.selectedCount = selectedTotal;
                this.manualOverrideCount = manualCount;
                this.rollErrorCount = errors;
                this.skippedOccupiedCount = skippedCount;

                if (numericAssigned.length > 0) {
                    numericAssigned.sort((a, b) => a - b);
                    this.rollRangeText = numericAssigned[0] + ' → ' + numericAssigned[numericAssigned.length - 1];
                } else if (selectedTotal > 0) {
                    this.rollRangeText = 'Custom';
                } else {
                    this.rollRangeText = '—';
                }
            },

            selectedBreakdownText() {
                let p = 0;
                let f = 0;
                let nm = 0;
                for (const s of this.students) {
                    if (!s.selected) continue;
                    if (s.result_status === 'Pass') p++;
                    else if (s.result_status === 'Fail') f++;
                    else nm++;
                }
                return `${p} Pass · ${f} Fail · ${nm} No Marks`;
            },

            selectedFailedOrNoMarksCount() {
                return this.students.filter((s) => s.selected && s.result_status !== 'Pass').length;
            },

            resultBadgeClass(status) {
                if (status === 'Pass') {
                    return 'bg-emerald-50 dark:bg-themeGreen/15 border-emerald-200 dark:border-themeGreen/30 text-themeGreen dark:text-emerald-300';
                }
                if (status === 'Fail') {
                    return 'bg-red-50 dark:bg-red-500/15 border-red-200 dark:border-red-500/30 text-red-600 dark:text-red-300';
                }
                return 'bg-gray-100 dark:bg-white/[0.06] border-gray-200 dark:border-white/[0.1] text-gray-600 dark:text-gray-300';
            },

            photoUrl(path) {
                if (!path) return '';
                const s = String(path);
                if (s.startsWith('http://') || s.startsWith('https://') || s.startsWith('/')) {
                    return s;
                }
                return '/storage/' + s.replace(/^\/+/, '');
            },

            initials(name) {
                const parts = String(name || 'S').trim().split(/\s+/).filter(Boolean);
                return parts.slice(0, 2).map((p) => p.charAt(0).toUpperCase()).join('');
            },

            formatNumber(val) {
                const num = Number(val);
                if (!Number.isFinite(num)) return String(val ?? '');
                return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
            },

            openConfirmModal() {
                if (!this.canSubmit) return;
                this.showConfirmModal = true;
            },

            extractErrorMessage(json, fallback) {
                if (json && json.errors && typeof json.errors === 'object') {
                    const firstKey = Object.keys(json.errors)[0];
                    if (firstKey && Array.isArray(json.errors[firstKey]) && json.errors[firstKey][0]) {
                        return String(json.errors[firstKey][0]);
                    }
                }
                if (json && json.message) {
                    return String(json.message);
                }
                return fallback;
            },

            async executeSubmit() {
                if (!this.canSubmit || this.isSubmitting) return;

                this.isSubmitting = true;
                const selectedItems = this.students
                    .filter((s) => s.selected)
                    .map((s) => ({
                        student_id: s.id,
                        new_roll: this.actionMode === 'promote' ? String(s.newRoll || '').trim() : null,
                    }));

                const payload = {
                    action: this.actionMode,
                    from_branch: Number(this.filters.from_branch),
                    from_session: Number(this.filters.from_session),
                    from_class: Number(this.filters.from_class),
                    result_basis: this.resolvedBasis || this.filters.result_basis || 'auto',
                    items: selectedItems,
                };

                if (this.actionMode === 'promote') {
                    payload.to_branch = Number(this.target.to_branch);
                    payload.to_session = Number(this.target.to_session);
                    payload.to_class = Number(this.target.to_class);
                    payload.to_section = Number(this.target.to_section);
                    payload.to_shift = this.target.to_shift ? Number(this.target.to_shift) : null;
                }

                try {
                    const res = await fetch(endpoints.submit, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify(payload),
                    });
                    const json = await res.json();

                    if (!res.ok) {
                        this.showConfirmModal = false;
                        const msg = this.extractErrorMessage(json, 'Promotion failed. No records were changed.');
                        if (typeof showDanger === 'function') {
                            await showDanger(res.status === 422 ? 'Validation Error' : 'Promotion Failed', msg);
                        }
                        return;
                    }

                    this.showConfirmModal = false;
                    if (typeof showSuccess === 'function') {
                        await showSuccess(json.message || 'Students processed successfully.', this.actionMode === 'graduate' ? 'Graduated' : 'Promoted');
                    }

                    await Promise.all([
                        this.fetchTargetOccupancy(),
                        this.fetchStudents(),
                    ]);
                } catch (_) {
                    this.showConfirmModal = false;
                    if (typeof showDanger === 'function') {
                        await showDanger('Network Error', 'Could not complete the request. Please refresh and verify.');
                    }
                } finally {
                    this.isSubmitting = false;
                }
            },
        };
    }
</script>
@endpush
