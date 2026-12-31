@extends('tyro-dashboard::layouts.admin')

@section('title', 'Edit Teacher & Staff')

@push('meta')
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@push('styles')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush

@section('back_button')
<a href="{{ route('teachers.index') }}"
   class="inline-flex items-center gap-2 text-sm font-extrabold text-themeBlue bg-themeBlue/5 dark:bg-themeBlue/10 hover:bg-themeBlue/10 dark:hover:bg-themeBlue/15 px-3.5 py-1.5 rounded-xl border border-themeBlue/25 transition-all hover:scale-105 active:scale-95 shadow-sm shadow-themeBlue/5 !no-underline">
    <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Back to Teachers &amp; Staffs
</a>
@endsection

@section('content')
<div class="w-full min-h-screen relative space-y-6"
     x-data="teacherEditForm({
        teacherId: @js((int) $id),
        showUrl: @js(route('teachers.show', ['teacher' => $id])),
        updateUrl: @js(route('teachers.update', ['teacher' => $id])),
        viewUrl: @js(route('teacher.view', ['id' => $id])),
        indexUrl: @js(route('teachers.index')),
        designationOptions: @js($designationOptions ?? []),
        departmentOptions: @js($departmentOptions ?? []),
        staffShifts: @js($staffShifts ?? []),
        defaultTiming: @js($defaultTiming ?? null),
     })"
     x-init="init()">

    <!-- Loading Overlay -->
    <div x-show="loading" x-cloak
         class="fixed inset-0 bg-white/75 dark:bg-themeDark/75 z-[9999] flex items-center justify-center backdrop-blur-md">
        <div class="text-center p-8 bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-xl">
            <div class="inline-block w-10 h-10 border-4 border-gray-200 dark:border-gray-700 border-t-themeBlue rounded-full animate-spin mb-4"></div>
            <p class="text-xs font-black text-themeBlue uppercase tracking-widest">Loading Profile Data...</p>
        </div>
    </div>

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 no-print">
        <div class="flex items-start gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shadow-sm shrink-0 mt-0.5">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/>
                </svg>
            </div>
            <div class="min-w-0">
                <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight leading-tight">
                    Edit Teacher &amp; Staff
                </h1>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                    Modify profile details, login access status, custom in-out timing, shift, and biometric mapping
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('teacher.view', ['id' => $id]) }}"
               class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-sky-50/70 dark:bg-themeBlue/10 border-2 border-themeBlue/20 hover:border-themeBlue text-themeBlue dark:text-sky-300 text-xs font-black uppercase tracking-[0.12em] shadow-sm hover:-translate-y-0.5 transition-all whitespace-nowrap !no-underline">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
                <span>View Profile</span>
            </a>
        </div>
    </div>

    <!-- Form Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 md:p-8 shadow-sm hover:shadow-md transition-all duration-300">
        <form @submit.prevent="submitForm()" autocomplete="off" class="space-y-10">

            <!-- Section 1: Dashboard Account & Login Access -->
            <div class="space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-gray-100 dark:border-white/[0.06]">
                    <div class="flex items-center gap-3">
                        <span class="w-7 h-7 rounded-lg bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-themeBlue font-mono font-black text-xs flex items-center justify-center shrink-0">1</span>
                        <div>
                            <h2 class="text-sm font-black tracking-wide text-gray-900 dark:text-white uppercase">Dashboard Account &amp; Login Access</h2>
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Manage dashboard credentials or safely suspend login while preserving audit history</p>
                        </div>
                    </div>

                    <span class="px-3 py-1 rounded-full border text-[10px] font-black uppercase tracking-wider shrink-0 w-fit"
                          :class="loginBadgeClass"
                          x-text="loginBadgeLabel"></span>
                </div>

                <!-- Login Access Lifecycle Panel -->
                <div class="rounded-2xl border p-4 flex flex-col md:flex-row md:items-center justify-between gap-3"
                     :class="loginPanelClass">
                    <div class="min-w-0">
                        <p class="text-xs font-black uppercase tracking-wider" :class="loginPanelTitleClass" x-text="loginPanelTitle"></p>
                        <p class="text-xs font-medium mt-0.5 text-gray-600 dark:text-gray-300" x-text="loginPanelDesc"></p>
                        <p x-show="loginStatus === 'suspended' && savedSuspensionReason && loginAction !== 'reactivate'"
                           x-cloak
                           class="mt-1.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300">
                            Reason: <span x-text="savedSuspensionReason"></span>
                        </p>
                    </div>

                    <div class="shrink-0">
                        <!-- None -> Enable -->
                        <button type="button"
                                x-show="loginStatus === 'none'"
                                x-cloak
                                @click="toggleEditLoginAction('enable')"
                                :class="loginAction === 'enable' ? 'bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-100 border-gray-300 dark:border-gray-600' : 'bg-themeBlue text-white border-themeBlue hover:opacity-95'"
                                class="h-10 px-4 rounded-xl border text-[11px] font-black uppercase tracking-wider transition-all cursor-pointer">
                            <span x-text="loginAction === 'enable' ? 'Keep Without Login' : 'Create Login Account Now'"></span>
                        </button>

                        <!-- Active -> Suspend -->
                        <button type="button"
                                x-show="loginStatus === 'active'"
                                x-cloak
                                @click="toggleEditLoginAction('suspend')"
                                :class="loginAction === 'suspend' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30 hover:bg-amber-100 dark:hover:bg-amber-500/25'"
                                class="h-10 px-4 rounded-xl border text-[11px] font-black uppercase tracking-wider transition-all cursor-pointer">
                            <span x-text="loginAction === 'suspend' ? 'Cancel Suspension' : 'Suspend / Disable Login'"></span>
                        </button>

                        <!-- Suspended -> Reactivate -->
                        <button type="button"
                                x-show="loginStatus === 'suspended'"
                                x-cloak
                                @click="toggleEditLoginAction('reactivate')"
                                :class="loginAction === 'reactivate' ? 'bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-100 border-gray-300 dark:border-gray-600' : 'bg-themeGreen text-white border-themeGreen hover:opacity-95'"
                                class="h-10 px-4 rounded-xl border text-[11px] font-black uppercase tracking-wider transition-all cursor-pointer">
                            <span x-text="loginAction === 'reactivate' ? 'Keep Suspended' : 'Reactivate Login Access'"></span>
                        </button>
                    </div>
                </div>

                <!-- Optional Suspension Reason Input -->
                <div x-show="loginStatus === 'active' && loginAction === 'suspend'" x-cloak>
                    <label class="block text-[10px] font-black tracking-widest text-amber-700 dark:text-amber-300 uppercase mb-1.5 ml-0.5">
                        Suspension Reason (Optional)
                    </label>
                    <input type="text" x-model="form.suspension_reason" maxlength="255"
                           placeholder="e.g. Left institution, login no longer required..."
                           class="w-full h-11 px-3.5 border-2 border-amber-200 dark:border-amber-500/30 rounded-xl bg-amber-50/40 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-amber-500/10 focus:border-amber-400 transition-all">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Full Name <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="text" x-model="form.name" required placeholder="Enter full name"
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            <span x-text="requiresLoginCredentials ? 'Email Address (Login ID)' : 'Contact Email (Optional)'"></span>
                            <span x-show="requiresLoginCredentials" class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="email"
                               x-model="form.email"
                               :required="requiresLoginCredentials"
                               :placeholder="requiresLoginCredentials ? 'Used for account login' : 'Optional contact email (no login)'"
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <!-- Password Input (Shown when linked user exists or enabling login) -->
                    <div x-show="requiresLoginCredentials">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            <span x-text="isEnablingNewLogin ? 'Password' : 'New Password (Optional)'"></span>
                            <span x-show="isEnablingNewLogin" x-cloak class="text-red-500 ml-0.5">*</span>
                        </label>
                        <div class="relative">
                            <input :type="showPassword ? 'text' : 'password'"
                                   x-model="form.password"
                                   autocomplete="new-password"
                                   :required="isEnablingNewLogin"
                                   :minlength="isEnablingNewLogin ? 6 : null"
                                   :placeholder="isEnablingNewLogin ? 'Min 6 characters' : 'Leave blank to keep unchanged'"
                                   class="w-full h-11 pl-3.5 pr-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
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

                    <div x-show="!requiresLoginCredentials" x-cloak class="flex items-end">
                        <div class="w-full h-11 px-3.5 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-themeDark/60 flex items-center gap-2 text-xs font-semibold text-gray-500 dark:text-gray-400">
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="truncate">No login account linked to this profile.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Professional & Institutional Details -->
            <div>
                <div class="flex items-center gap-3 pb-3 mb-6 border-b border-gray-100 dark:border-white/[0.06]">
                    <span class="w-7 h-7 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 border border-themeGreen/25 text-themeGreen dark:text-emerald-400 font-mono font-black text-xs flex items-center justify-center shrink-0">2</span>
                    <div>
                        <h2 class="text-sm font-black tracking-wide text-gray-900 dark:text-white uppercase">Professional &amp; Institutional Details</h2>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Role, department, biometric device ID, shift, and personal information</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    <!-- Employee ID -->
                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Employee ID <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="text" x-model="form.employee_id" required placeholder="e.g. TEA-2026-01"
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-mono font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <!-- Searchable Designation Dropdown + Inline + Button -->
                    <div class="relative" :class="openDropdown === 'designation' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'designation') openDropdown = null" @keydown.escape.window="if (openDropdown === 'designation') openDropdown = null; desig.adding = false">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Designation <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="hidden" name="designation" :value="form.designation">
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    @click="toggleDropdown('designation'); desig.search = ''"
                                    :class="openDropdown === 'designation' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                    class="flex-1 min-w-0 h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between gap-2 text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                <span class="truncate" :class="!form.designation ? 'text-gray-400 font-medium' : ''" x-text="form.designation || 'Select Designation'"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'designation' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <button type="button"
                                    @click="toggleInlineAdd('desig')"
                                    title="Add New Designation"
                                    aria-label="Add New Designation"
                                    class="h-11 w-11 shrink-0 rounded-xl border-2 border-themeBlue/25 bg-sky-50/70 dark:bg-themeBlue/10 text-themeBlue dark:text-sky-300 hover:border-themeBlue hover:bg-sky-100 dark:hover:bg-themeBlue/20 flex items-center justify-center transition-all cursor-pointer active:scale-95">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5"/></svg>
                            </button>
                        </div>

                        <div x-show="openDropdown === 'designation'" x-cloak x-transition
                             class="absolute z-50 left-0 w-[calc(100%-3.25rem)] mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl overflow-hidden">
                            <div class="p-2 border-b border-gray-100 dark:border-white/[0.06]">
                                <input type="text" x-model="desig.search" x-ref="desigSearchInput" placeholder="Search designation..."
                                       class="w-full h-9 px-3 text-xs font-semibold bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue">
                            </div>
                            <div class="py-1 max-h-56 overflow-y-auto">
                                <template x-for="opt in filteredDesigOptions" :key="'des-opt-' + opt">
                                    <button type="button" @click="selectDesig(opt)"
                                            :class="form.designation === opt ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                            class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                        <span class="truncate" x-text="opt"></span>
                                        <svg x-show="form.designation === opt" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                                <div x-show="filteredDesigOptions.length === 0" class="px-4 py-3 text-xs text-gray-400 text-center font-medium">
                                    No matching option — click + to add
                                </div>
                                <template x-if="desig.search.trim() && !hasExactOption(desig.options, desig.search)">
                                    <button type="button" @click="addAndSelect('desig', desig.search)"
                                            class="w-full px-4 py-2.5 text-xs font-black text-themeBlue bg-sky-50/70 dark:bg-themeBlue/10 hover:bg-sky-100 dark:hover:bg-themeBlue/20 border-t border-gray-100 dark:border-white/[0.06] text-left flex items-center gap-1.5 transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5"/></svg>
                                        <span>Add "<span x-text="desig.search.trim()"></span>"</span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div x-show="desig.adding" x-cloak x-transition
                             class="mt-2 p-2.5 rounded-2xl bg-sky-50/70 dark:bg-themeDark border border-themeBlue/25 flex items-center gap-2">
                            <input type="text" x-model="desig.newValue" x-ref="desigNewInput"
                                   @keydown.enter.prevent="addAndSelect('desig', desig.newValue)"
                                   @keydown.escape.prevent="desig.adding = false"
                                   placeholder="New designation name..."
                                   class="flex-1 min-w-0 h-9 px-3 text-xs font-semibold bg-white dark:bg-themeNavy border border-gray-200 dark:border-gray-700 rounded-xl text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue">
                            <button type="button" @click="addAndSelect('desig', desig.newValue)"
                                    class="h-9 px-3 rounded-xl bg-themeBlue text-white text-[10px] font-black uppercase tracking-wider hover:bg-themeBlue/90 transition-colors cursor-pointer shrink-0">
                                Add
                            </button>
                            <button type="button" @click="desig.adding = false; desig.newValue = ''"
                                    class="h-9 px-2.5 rounded-xl bg-white dark:bg-themeNavy border border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-300 text-[10px] font-black uppercase tracking-wider hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors cursor-pointer shrink-0">
                                Cancel
                            </button>
                        </div>
                    </div>

                    <!-- Searchable Department Dropdown + Inline + Button -->
                    <div class="relative" :class="openDropdown === 'department' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'department') openDropdown = null" @keydown.escape.window="if (openDropdown === 'department') openDropdown = null; dept.adding = false">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Department
                        </label>
                        <input type="hidden" name="department" :value="form.department">
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    @click="toggleDropdown('department'); dept.search = ''"
                                    :class="openDropdown === 'department' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                    class="flex-1 min-w-0 h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between gap-2 text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                <span class="truncate" :class="!form.department ? 'text-gray-400 font-medium' : ''" x-text="form.department || 'Select Department (Optional)'"></span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'department' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <button type="button"
                                    @click="toggleInlineAdd('dept')"
                                    title="Add New Department"
                                    aria-label="Add New Department"
                                    class="h-11 w-11 shrink-0 rounded-xl border-2 border-themeBlue/25 bg-sky-50/70 dark:bg-themeBlue/10 text-themeBlue dark:text-sky-300 hover:border-themeBlue hover:bg-sky-100 dark:hover:bg-themeBlue/20 flex items-center justify-center transition-all cursor-pointer active:scale-95">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5"/></svg>
                            </button>
                        </div>

                        <div x-show="openDropdown === 'department'" x-cloak x-transition
                             class="absolute z-50 left-0 w-[calc(100%-3.25rem)] mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl overflow-hidden">
                            <div class="p-2 border-b border-gray-100 dark:border-white/[0.06]">
                                <input type="text" x-model="dept.search" x-ref="deptSearchInput" placeholder="Search department..."
                                       class="w-full h-9 px-3 text-xs font-semibold bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue">
                            </div>
                            <div class="py-1 max-h-56 overflow-y-auto">
                                <button type="button" x-show="form.department" @click="selectDept('')"
                                        class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs font-bold text-rose-600 dark:text-rose-400 text-left hover:bg-rose-50 dark:hover:bg-rose-950/30 border-b border-gray-100 dark:border-white/[0.06] transition-colors cursor-pointer">
                                    <span>Clear Selection</span>
                                </button>
                                <template x-for="opt in filteredDeptOptions" :key="'dep-opt-' + opt">
                                    <button type="button" @click="selectDept(opt)"
                                            :class="form.department === opt ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                            class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                        <span class="truncate" x-text="opt"></span>
                                        <svg x-show="form.department === opt" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                                <div x-show="filteredDeptOptions.length === 0" class="px-4 py-3 text-xs text-gray-400 text-center font-medium">
                                    No matching option — click + to add
                                </div>
                                <template x-if="dept.search.trim() && !hasExactOption(dept.options, dept.search)">
                                    <button type="button" @click="addAndSelect('dept', dept.search)"
                                            class="w-full px-4 py-2.5 text-xs font-black text-themeBlue bg-sky-50/70 dark:bg-themeBlue/10 hover:bg-sky-100 dark:hover:bg-themeBlue/20 border-t border-gray-100 dark:border-white/[0.06] text-left flex items-center gap-1.5 transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5"/></svg>
                                        <span>Add "<span x-text="dept.search.trim()"></span>"</span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div x-show="dept.adding" x-cloak x-transition
                             class="mt-2 p-2.5 rounded-2xl bg-sky-50/70 dark:bg-themeDark border border-themeBlue/25 flex items-center gap-2">
                            <input type="text" x-model="dept.newValue" x-ref="deptNewInput"
                                   @keydown.enter.prevent="addAndSelect('dept', dept.newValue)"
                                   @keydown.escape.prevent="dept.adding = false"
                                   placeholder="New department name..."
                                   class="flex-1 min-w-0 h-9 px-3 text-xs font-semibold bg-white dark:bg-themeNavy border border-gray-200 dark:border-gray-700 rounded-xl text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue">
                            <button type="button" @click="addAndSelect('dept', dept.newValue)"
                                    class="h-9 px-3 rounded-xl bg-themeBlue text-white text-[10px] font-black uppercase tracking-wider hover:bg-themeBlue/90 transition-colors cursor-pointer shrink-0">
                                Add
                            </button>
                            <button type="button" @click="dept.adding = false; dept.newValue = ''"
                                    class="h-9 px-2.5 rounded-xl bg-white dark:bg-themeNavy border border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-300 text-[10px] font-black uppercase tracking-wider hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors cursor-pointer shrink-0">
                                Cancel
                            </button>
                        </div>
                    </div>

                    <!-- Mobile Phone -->
                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Mobile Phone <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="text" x-model="form.phone" required placeholder="Enter mobile number"
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-mono font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <!-- Joining Date (Rule 10 Custom Alpine Date Picker) -->
                    <div class="relative" :class="openDropdown === 'date' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'date') { openDropdown = null; picker.mOpen = false; }">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Joining Date <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="hidden" name="joining_date" :value="form.joining_date">
                        <button type="button" @click="toggleDropdown('date')"
                                :class="openDropdown === 'date' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                            <span class="truncate" :class="!form.joining_date ? 'text-gray-400 font-medium' : ''" x-text="formatDisplayDate(form.joining_date)"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </button>

                        <div x-show="openDropdown === 'date'" x-cloak x-transition
                             class="absolute left-0 sm:right-0 sm:left-auto z-50 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl p-3">
                            <div class="flex items-center justify-between gap-1 mb-2 pb-2 border-b border-gray-100 dark:border-white/[0.06]">
                                <div class="relative">
                                    <button type="button" @click="picker.mOpen = !picker.mOpen"
                                            class="text-xs font-black text-gray-800 dark:text-gray-200 uppercase tracking-wider flex items-center gap-1 hover:text-themeBlue cursor-pointer">
                                        <span x-text="monthNames[picker.month]"></span>
                                        <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="picker.mOpen" x-cloak
                                         class="absolute left-0 z-50 mt-1 w-32 bg-white dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-lg py-1 max-h-48 overflow-y-auto">
                                        <template x-for="(mName, mIdx) in monthNames" :key="mName">
                                            <button type="button" @click="picker.month = mIdx; picker.mOpen = false; buildCalendar()"
                                                    class="w-full text-left px-3 py-1.5 text-xs hover:bg-gray-50 dark:hover:bg-themeNavy font-semibold cursor-pointer"
                                                    :class="picker.month === mIdx ? 'text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'"
                                                    x-text="mName"></button>
                                        </template>
                                    </div>
                                </div>

                                <input type="number" x-model.number="picker.year" @input="buildCalendar()"
                                       class="w-16 h-7 text-xs font-mono font-black text-center bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-200 focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">

                                <div class="flex items-center gap-1">
                                    <button type="button" @click="prevMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                    </button>
                                    <button type="button" @click="nextMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-1">
                                <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                            </div>

                            <div class="grid grid-cols-7 gap-1">
                                <template x-for="(cell, idx) in picker.days" :key="idx">
                                    <button type="button" @click="selectDay(cell.day)" :disabled="!cell.valid"
                                            class="h-7 w-7 text-[11px] font-mono font-bold rounded-lg flex items-center justify-center transition-all"
                                            :class="isSelectedDate(cell) ? 'bg-themeBlue text-white font-black shadow-sm cursor-pointer' : (cell.valid ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark cursor-pointer' : 'text-transparent cursor-default')">
                                        <span x-text="cell.day"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Gender (Rule 7 Custom Alpine Dropdown) -->
                    <div class="relative" :class="openDropdown === 'gender' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'gender') openDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Gender <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="hidden" name="gender" :value="form.gender">
                        <button type="button" @click="toggleDropdown('gender')"
                                :class="openDropdown === 'gender' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                            <span class="truncate" x-text="form.gender || 'Select Gender'"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'gender' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="openDropdown === 'gender'" x-cloak x-transition
                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 overflow-hidden">
                            <template x-for="g in genders" :key="g">
                                <button type="button" @click="form.gender = g; openDropdown = null"
                                        :class="form.gender === g ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                    <span x-text="g"></span>
                                    <svg x-show="form.gender === g" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Blood Group (Rule 7 Custom Alpine Dropdown) -->
                    <div class="relative" :class="openDropdown === 'blood' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'blood') openDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Blood Group
                        </label>
                        <input type="hidden" name="blood_group" :value="form.blood_group">
                        <button type="button" @click="toggleDropdown('blood')"
                                :class="openDropdown === 'blood' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                            <span class="truncate" :class="!form.blood_group ? 'text-gray-400 font-medium' : ''" x-text="form.blood_group || 'Select Blood Group (Optional)'"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'blood' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="openDropdown === 'blood'" x-cloak x-transition
                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-56 overflow-y-auto">
                            <button type="button" x-show="form.blood_group" @click="form.blood_group = ''; openDropdown = null"
                                    class="w-full px-4 py-2 text-xs font-bold text-rose-600 dark:text-rose-400 text-left hover:bg-rose-50 dark:hover:bg-rose-950/30 border-b border-gray-100 dark:border-white/[0.06] transition-colors cursor-pointer">
                                Clear Selection
                            </button>
                            <template x-for="bg in bloodGroups" :key="bg">
                                <button type="button" @click="form.blood_group = bg; openDropdown = null"
                                        :class="form.blood_group === bg ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                    <span x-text="bg"></span>
                                    <svg x-show="form.blood_group === bg" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Biometric ID -->
                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Biometric Device ID
                        </label>
                        <input type="text" x-model="form.biometric_id" placeholder="e.g. 10006"
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-mono font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <!-- Attendance Shift (Rule 7 Custom Alpine Dropdown) -->
                    <div class="relative" :class="openDropdown === 'shift' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'shift') openDropdown = null">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Attendance Shift (Optional)
                        </label>
                        <input type="hidden" name="shift_id" :value="form.shift_id">
                        <button type="button" @click="toggleDropdown('shift')"
                                :class="openDropdown === 'shift' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                            <span class="truncate" :class="!form.shift_id ? 'text-gray-400 font-medium' : ''" x-text="selectedShiftLabel"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'shift' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="openDropdown === 'shift'" x-cloak x-transition
                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-56 overflow-y-auto">
                            <button type="button" x-show="form.shift_id" @click="form.shift_id = ''; openDropdown = null"
                                    class="w-full px-4 py-2 text-xs font-bold text-rose-600 dark:text-rose-400 text-left hover:bg-rose-50 dark:hover:bg-rose-950/30 border-b border-gray-100 dark:border-white/[0.06] transition-colors cursor-pointer">
                                Clear Selection
                            </button>
                            <template x-for="shift in shifts" :key="shift.id">
                                <button type="button" @click="form.shift_id = String(shift.id); openDropdown = null"
                                        :class="String(form.shift_id) === String(shift.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full flex items-center justify-between gap-2 px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                    <span class="truncate" x-text="shift.label"></span>
                                    <svg x-show="String(form.shift_id) === String(shift.id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                            <div x-show="shifts.length === 0" class="px-4 py-3 text-xs text-gray-400 text-center font-medium">
                                No staff shifts configured
                            </div>
                        </div>
                    </div>

                    <!-- Custom In-Out Timing Override (Optional) -->
                    <div class="relative md:col-span-2 lg:col-span-3 rounded-2xl border border-gray-200/80 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/50 p-4 space-y-3.5"
                         :class="isTimePickerOpen ? 'z-30' : 'z-10'">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="w-7 h-7 rounded-lg bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-themeBlue flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </span>
                                <div>
                                    <h3 class="text-xs font-black tracking-wide text-gray-900 dark:text-white uppercase">Attendance Timing Override (Optional)</h3>
                                    <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Override this profile's check-in/out times, or leave blank to inherit shift / default staff timing</p>
                                </div>
                            </div>
                            <button type="button"
                                    x-show="hasAnyCustomTiming"
                                    x-cloak
                                    @click="clearCustomTiming()"
                                    class="px-3 py-1.5 rounded-lg border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400 text-[10px] font-black uppercase tracking-wider hover:bg-rose-100 dark:hover:bg-rose-500/20 transition-colors cursor-pointer">
                                Clear Custom Time
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <template x-for="tf in timeFields" :key="tf.key">
                                <div class="relative"
                                     :class="openDropdown === tf.dropdown ? 'z-40' : 'z-10'"
                                     @click.away="if (openDropdown === tf.dropdown) openDropdown = null"
                                     @keydown.escape.window="if (openDropdown === tf.dropdown) openDropdown = null">
                                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5"
                                           x-text="tf.label"></label>
                                    <input type="hidden" :name="tf.key" :value="form[tf.key]">
                                    <button type="button"
                                            @click.stop="openTimePicker(tf.key)"
                                            :aria-expanded="openDropdown === tf.dropdown ? 'true' : 'false'"
                                            :class="openDropdown === tf.dropdown ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-white dark:bg-themeNavy border-2 rounded-xl flex items-center justify-between gap-2 text-sm font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                        <span class="truncate"
                                              :class="!form[tf.key] ? 'text-gray-400 dark:text-gray-500 font-medium' : 'font-mono'"
                                              x-text="form[tf.key] ? formatTime12h(form[tf.key]) : tf.placeholder"></span>
                                        <svg class="w-4 h-4 shrink-0 transition-colors"
                                             :class="openDropdown === tf.dropdown || form[tf.key] ? 'text-themeBlue' : 'text-gray-400'"
                                             fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    </button>
                                    <p x-show="tf.hint" class="mt-1 text-[10px] font-medium text-gray-400 dark:text-gray-500" x-text="tf.hint"></p>

                                    <!-- Custom Time Picker Popover -->
                                    <div x-show="openDropdown === tf.dropdown"
                                         x-cloak
                                         x-transition
                                         @click.stop
                                         :id="'time-picker-' + tf.key"
                                         :class="tf.alignRight ? 'left-0 sm:right-0 sm:left-auto' : 'left-0'"
                                         class="absolute z-50 mt-1.5 w-64 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-3 space-y-3">
                                        <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-white/[0.06]">
                                            <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400" x-text="tf.label"></span>
                                            <span class="px-2 py-0.5 rounded-md bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 text-[10px] font-mono font-black"
                                                  x-text="form[tf.key] ? formatTime12h(form[tf.key]) : '--:-- --'"></span>
                                        </div>

                                        <div class="grid grid-cols-3 gap-2">
                                            <!-- Hour (01-12) -->
                                            <div>
                                                <span class="block text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 text-center mb-1">Hour</span>
                                                <div class="max-h-40 overflow-y-auto overscroll-contain space-y-0.5 pr-0.5">
                                                    <template x-for="h in hours12" :key="h">
                                                        <button type="button"
                                                                @click="setTimePart(tf.key, 'hour', h)"
                                                                :data-active-hour="form[tf.key] && parseTimeParts(form[tf.key]).hour === h ? '1' : '0'"
                                                                class="w-full py-1 rounded-lg text-xs font-mono font-bold text-center transition-colors cursor-pointer"
                                                                :class="form[tf.key] && parseTimeParts(form[tf.key]).hour === h ? 'bg-themeBlue text-white font-black shadow-sm' : 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark'"
                                                                x-text="String(h).padStart(2, '0')"></button>
                                                    </template>
                                                </div>
                                            </div>

                                            <!-- Minute (00-59) -->
                                            <div>
                                                <span class="block text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 text-center mb-1">Min</span>
                                                <div class="max-h-40 overflow-y-auto overscroll-contain space-y-0.5 pr-0.5">
                                                    <template x-for="m in minutes60" :key="m">
                                                        <button type="button"
                                                                @click="setTimePart(tf.key, 'minute', m)"
                                                                :data-active-min="form[tf.key] && parseTimeParts(form[tf.key]).minute === m ? '1' : '0'"
                                                                class="w-full py-1 rounded-lg text-xs font-mono font-bold text-center transition-colors cursor-pointer"
                                                                :class="form[tf.key] && parseTimeParts(form[tf.key]).minute === m ? 'bg-themeBlue text-white font-black shadow-sm' : 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark'"
                                                                x-text="String(m).padStart(2, '0')"></button>
                                                    </template>
                                                </div>
                                            </div>

                                            <!-- AM / PM -->
                                            <div>
                                                <span class="block text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 text-center mb-1">AM/PM</span>
                                                <div class="space-y-1.5">
                                                    <button type="button"
                                                            @click="setTimePart(tf.key, 'period', 'AM')"
                                                            class="w-full py-2 rounded-lg text-xs font-black uppercase transition-colors cursor-pointer"
                                                            :class="form[tf.key] && parseTimeParts(form[tf.key]).period === 'AM' ? 'bg-themeGreen text-white shadow-sm' : 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-800'">AM</button>
                                                    <button type="button"
                                                            @click="setTimePart(tf.key, 'period', 'PM')"
                                                            class="w-full py-2 rounded-lg text-xs font-black uppercase transition-colors cursor-pointer"
                                                            :class="form[tf.key] && parseTimeParts(form[tf.key]).period === 'PM' ? 'bg-themeGreen text-white shadow-sm' : 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-800'">PM</button>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2 pt-2 border-t border-gray-100 dark:border-white/[0.06]">
                                            <button type="button"
                                                    x-show="form[tf.key]"
                                                    @click="clearTimeField(tf.key)"
                                                    class="flex-1 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400 text-[10px] font-black uppercase tracking-wider hover:bg-rose-100 dark:hover:bg-rose-500/20 transition-colors cursor-pointer">
                                                Clear
                                            </button>
                                            <button type="button"
                                                    @click="openDropdown = null"
                                                    class="flex-1 py-1.5 rounded-lg bg-gradient-to-r from-themeBlue to-themeGreen text-white text-[10px] font-black uppercase tracking-wider hover:opacity-95 transition-opacity cursor-pointer">
                                                Done
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider border"
                                  :class="timingPreviewBadgeClass"
                                  x-text="timingPreviewBadgeText"></span>
                            <span class="text-xs font-semibold text-gray-600 dark:text-gray-300" x-text="timingPreviewMessage"></span>
                        </div>
                    </div>

                    <!-- Address -->
                    <div class="md:col-span-2 lg:col-span-2">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Present / Permanent Address <span class="text-red-500 ml-0.5">*</span>
                        </label>
                        <input type="text" x-model="form.address" required placeholder="Enter residential address"
                               class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>

                    <!-- Profile Photo -->
                    <div>
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                            Profile Photo
                        </label>
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 shrink-0 rounded-xl overflow-hidden bg-gray-50 dark:bg-themeDark border-2 border-dashed border-gray-200 dark:border-gray-700 flex items-center justify-center">
                                <img x-show="photoPreview" x-cloak :src="photoPreview" alt="Preview" class="w-full h-full object-cover">
                                <svg x-show="!photoPreview" class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <label class="flex-1 h-11 px-3.5 rounded-xl bg-sky-50/70 dark:bg-themeBlue/10 border-2 border-themeBlue/20 hover:border-themeBlue text-themeBlue dark:text-sky-300 text-xs font-black uppercase tracking-wider flex items-center justify-center gap-1.5 cursor-pointer transition-all truncate">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                <span>Change Photo</span>
                                <input type="file" x-ref="photoInput" @change="onPhotoSelected($event)" accept="image/jpeg,image/png,image/webp" class="sr-only">
                            </label>
                        </div>
                        <div class="mt-1.5 flex items-center justify-between gap-2 text-[11px] font-medium text-gray-400 dark:text-gray-500">
                            <span class="truncate" x-text="photoName || 'JPG, PNG or WebP • Max 5 MB (auto-optimized)'"></span>
                            <span x-show="photoSizeLabel" x-cloak class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 text-[10px] font-mono font-bold shrink-0" x-text="photoSizeLabel"></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Form Footer Actions -->
            <div class="pt-6 border-t border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center gap-3">
                <a href="{{ route('teachers.index') }}"
                   class="h-11 px-6 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeDark hover:bg-gray-50 dark:hover:bg-gray-800 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider inline-flex items-center justify-center transition-all !no-underline">
                    Cancel
                </a>
                <div class="flex-1"></div>
                <button type="submit" :disabled="submitting || loading"
                        class="h-11 px-8 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all active:scale-95 inline-flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                    <svg x-show="submitting" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span x-text="submitting ? 'Updating...' : 'Update Changes'"></span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
function teacherEditForm(config) {
    const now = new Date();
    return {
        teacherId: config.teacherId,
        showUrl: config.showUrl,
        updateUrl: config.updateUrl,
        viewUrl: config.viewUrl,
        indexUrl: config.indexUrl,
        shifts: Array.isArray(config.staffShifts) ? config.staffShifts : [],
        defaultTiming: config.defaultTiming || null,
        genders: ['Male', 'Female', 'Other'],
        bloodGroups: ['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'],
        monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        hours12: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
        minutes60: Array.from({ length: 60 }, (_, i) => i),
        timeFields: [
            { key: 'custom_in_time', dropdown: 'time_custom_in_time', label: 'Custom In Time', placeholder: 'Select In Time', hint: '', alignRight: false },
            { key: 'custom_out_time', dropdown: 'time_custom_out_time', label: 'Custom Out Time', placeholder: 'Select Out Time', hint: '', alignRight: false },
            { key: 'custom_late_time_end', dropdown: 'time_custom_late_time_end', label: 'Late Grace End (Optional)', placeholder: '1-min rule active', hint: 'Late starts strictly 1 minute after In Time (e.g., 09:01 for 09:00).', alignRight: true },
        ],

        loading: true,
        submitting: false,
        openDropdown: null,
        showPassword: false,
        loginStatus: 'none',
        loginAction: 'keep',
        savedSuspensionReason: '',
        photoFile: null,
        photoPreview: '',
        photoObjectUrl: '',
        photoName: '',
        photoSizeLabel: '',

        form: {
            name: '',
            email: '',
            password: '',
            suspension_reason: '',
            employee_id: '',
            designation: '',
            department: '',
            phone: '',
            joining_date: '',
            gender: 'Male',
            blood_group: '',
            biometric_id: '',
            shift_id: '',
            custom_in_time: '',
            custom_out_time: '',
            custom_late_time_end: '',
            address: '',
        },

        desig: {
            options: Array.isArray(config.designationOptions) ? [...config.designationOptions] : [],
            search: '',
            adding: false,
            newValue: '',
        },

        dept: {
            options: Array.isArray(config.departmentOptions) ? [...config.departmentOptions] : [],
            search: '',
            adding: false,
            newValue: '',
        },

        picker: {
            year: now.getFullYear(),
            month: now.getMonth(),
            mOpen: false,
            days: [],
        },

        get filteredDesigOptions() {
            const q = this.desig.search.trim().toLowerCase();
            if (!q) return this.desig.options;
            return this.desig.options.filter((opt) => opt.toLowerCase().includes(q));
        },

        get filteredDeptOptions() {
            const q = this.dept.search.trim().toLowerCase();
            if (!q) return this.dept.options;
            return this.dept.options.filter((opt) => opt.toLowerCase().includes(q));
        },

        get selectedShiftLabel() {
            const found = this.shifts.find((s) => String(s.id) === String(this.form.shift_id));
            return found ? found.label : 'Select Staff Shift (Optional)';
        },

        get isEnablingNewLogin() {
            return this.loginStatus === 'none' && this.loginAction === 'enable';
        },

        get requiresLoginCredentials() {
            return this.loginStatus !== 'none' || this.loginAction === 'enable';
        },

        get loginBadgeLabel() {
            if (this.loginAction === 'enable') return 'Enabling Login on Save';
            if (this.loginAction === 'suspend') return 'Suspending on Save';
            if (this.loginAction === 'reactivate') return 'Reactivating on Save';
            if (this.loginStatus === 'active') return 'Login Active';
            if (this.loginStatus === 'suspended') return 'Login Suspended';
            return 'No Login Account';
        },

        get loginBadgeClass() {
            if (this.loginAction === 'suspend' || (this.loginStatus === 'suspended' && this.loginAction !== 'reactivate')) {
                return 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30';
            }
            if (this.loginAction === 'enable' || this.loginAction === 'reactivate' || this.loginStatus === 'active') {
                return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30';
            }
            return 'bg-gray-100 dark:bg-white/[0.06] text-gray-600 dark:text-gray-300 border-gray-200 dark:border-white/[0.1]';
        },

        get loginPanelClass() {
            if (this.loginAction === 'suspend' || (this.loginStatus === 'suspended' && this.loginAction !== 'reactivate')) {
                return 'border-amber-200 dark:border-amber-500/30 bg-amber-50/60 dark:bg-amber-500/10';
            }
            if (this.loginAction === 'enable' || this.loginAction === 'reactivate') {
                return 'border-emerald-200 dark:border-emerald-500/30 bg-emerald-50/60 dark:bg-emerald-500/10';
            }
            return 'border-gray-200/80 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/50';
        },

        get loginPanelTitleClass() {
            if (this.loginAction === 'suspend' || (this.loginStatus === 'suspended' && this.loginAction !== 'reactivate')) {
                return 'text-amber-800 dark:text-amber-300';
            }
            if (this.loginAction === 'enable' || this.loginAction === 'reactivate') {
                return 'text-emerald-800 dark:text-emerald-300';
            }
            return 'text-gray-800 dark:text-gray-100';
        },

        get loginPanelTitle() {
            if (this.loginStatus === 'none') {
                return this.loginAction === 'enable'
                    ? 'A dashboard login account will be created when you save'
                    : 'Profile-Only Staff (No Dashboard Login)';
            }
            if (this.loginStatus === 'active') {
                return this.loginAction === 'suspend'
                    ? 'Dashboard login will be suspended when you save'
                    : 'Dashboard Login Is Currently Active';
            }
            return this.loginAction === 'reactivate'
                ? 'Dashboard login will be reactivated when you save'
                : 'Dashboard Login Is Currently Suspended';
        },

        get loginPanelDesc() {
            if (this.loginStatus === 'none') {
                return this.loginAction === 'enable'
                    ? 'Provide a unique email address and password below to assign the teacher role.'
                    : 'Biometric attendance works without a login account. You can enable dashboard login anytime.';
            }
            if (this.loginStatus === 'active') {
                return this.loginAction === 'suspend'
                    ? 'Access is revoked immediately on save while keeping the linked user_id intact for historical records.'
                    : 'Leave password blank to keep the existing password unchanged, or suspend access safely.';
            }
            return this.loginAction === 'reactivate'
                ? 'Existing linked account and historical permissions will be restored immediately on save.'
                : 'This user cannot sign in to the dashboard until reactivated. Attendance tracking continues normally.';
        },

        get hasAnyCustomTiming() {
            return Boolean(this.form.custom_in_time || this.form.custom_out_time || this.form.custom_late_time_end);
        },

        get isTimePickerOpen() {
            return typeof this.openDropdown === 'string' && this.openDropdown.startsWith('time_');
        },

        get timingPreviewBadgeText() {
            if (this.form.custom_in_time && this.form.custom_out_time) return 'Custom';
            if (this.form.custom_in_time || this.form.custom_out_time || this.form.custom_late_time_end) return 'Incomplete';
            if (this.form.shift_id) return 'Shift';
            return this.defaultTiming?.source_label || 'Default';
        },

        get timingPreviewBadgeClass() {
            if (this.form.custom_in_time && this.form.custom_out_time) {
                return 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/25';
            }
            if (this.form.custom_in_time || this.form.custom_out_time || this.form.custom_late_time_end) {
                return 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30';
            }
            if (this.form.shift_id) {
                return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30';
            }
            return 'bg-gray-100 dark:bg-white/[0.06] text-gray-600 dark:text-gray-300 border-gray-200 dark:border-white/[0.1]';
        },

        get timingPreviewMessage() {
            const cIn = this.form.custom_in_time;
            const cOut = this.form.custom_out_time;
            const cLate = this.form.custom_late_time_end;
            if (cIn && cOut) {
                if (cOut <= cIn) return 'Custom Out Time must be later than Custom In Time.';
                const lateLabel = cLate ? this.formatTime12h(cLate) : this.formatTime12h(this.addMinutesToTime(cIn, 30));
                return `Effective schedule: ${this.formatTime12h(cIn)} – ${this.formatTime12h(cOut)} (late after ${lateLabel})`;
            }
            if (cIn || cOut || cLate) {
                return 'Enter both Custom In Time and Custom Out Time to activate the override.';
            }
            if (this.form.shift_id) {
                const found = this.shifts.find((s) => String(s.id) === String(this.form.shift_id));
                return found ? `Uses assigned shift: ${found.label}` : 'Uses assigned staff shift.';
            }
            const range = this.defaultTiming?.display_range;
            const shiftName = this.defaultTiming?.shift_name;
            if (range && range !== 'Not Set') {
                return `Fallback: ${range}${shiftName ? ' (' + shiftName + ')' : ''}`;
            }
            return 'No default staff shift is currently configured.';
        },

        formatTime12h(timeStr) {
            if (!timeStr || !/^\d{2}:\d{2}$/.test(timeStr)) return '--';
            const [hStr, mStr] = timeStr.split(':');
            const h = parseInt(hStr, 10);
            const suffix = h >= 12 ? 'PM' : 'AM';
            const h12 = h % 12 || 12;
            return `${String(h12).padStart(2, '0')}:${mStr} ${suffix}`;
        },

        addMinutesToTime(timeStr, mins) {
            if (!timeStr || !/^\d{2}:\d{2}$/.test(timeStr)) return '';
            const [hStr, mStr] = timeStr.split(':');
            const total = Math.min(23 * 60 + 59, parseInt(hStr, 10) * 60 + parseInt(mStr, 10) + mins);
            return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
        },

        toggleEditLoginAction(targetAction) {
            this.loginAction = this.loginAction === targetAction ? 'keep' : targetAction;
            if (this.loginAction !== 'enable' && this.loginStatus === 'none') {
                this.form.password = '';
                this.showPassword = false;
            }
        },

        clearCustomTiming() {
            this.form.custom_in_time = '';
            this.form.custom_out_time = '';
            this.form.custom_late_time_end = '';
            if (this.isTimePickerOpen) {
                this.openDropdown = null;
            }
        },

        clearTimeField(fieldKey) {
            this.form[fieldKey] = '';
            this.openDropdown = null;
        },

        openTimePicker(fieldKey) {
            const targetDropdown = 'time_' + fieldKey;
            if (this.openDropdown === targetDropdown) {
                this.openDropdown = null;
                return;
            }
            this.openDropdown = targetDropdown;
            this.$nextTick(() => {
                const container = document.getElementById('time-picker-' + fieldKey);
                if (!container) return;
                const scrollCenter = (btn) => {
                    if (!btn || !btn.parentElement) return;
                    const list = btn.parentElement;
                    list.scrollTop = Math.max(0, btn.offsetTop - list.offsetTop - (list.clientHeight / 2) + (btn.offsetHeight / 2));
                };
                scrollCenter(container.querySelector('[data-active-hour="1"]'));
                scrollCenter(container.querySelector('[data-active-min="1"]'));
            });
        },

        parseTimeParts(timeStr) {
            const parts = String(timeStr || '08:00').split(':');
            const h24 = parseInt(parts[0], 10);
            const safeH24 = isNaN(h24) ? 8 : h24;
            const minute = Math.max(0, Math.min(59, parseInt(parts[1], 10) || 0));
            const period = safeH24 >= 12 ? 'PM' : 'AM';
            let hour = safeH24 % 12;
            if (hour === 0) hour = 12;
            return { hour, minute, period };
        },

        setTimePart(fieldKey, part, val) {
            let fallback = '08:00';
            if (fieldKey === 'custom_out_time') {
                fallback = '16:00';
            } else if (fieldKey === 'custom_late_time_end') {
                fallback = this.form.custom_in_time ? this.addMinutesToTime(this.form.custom_in_time, 30) : '08:30';
            }
            const cur = this.parseTimeParts(this.form[fieldKey] || fallback);
            cur[part] = val;
            let h24 = cur.hour % 12;
            if (cur.period === 'PM') h24 += 12;
            this.form[fieldKey] = `${String(h24).padStart(2, '0')}:${String(cur.minute).padStart(2, '0')}`;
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

        async init() {
            this.buildCalendar();
            try {
                const res = await axios.get(this.showUrl, this.authHeaders());
                const teacher = res.data?.data;
                if (!teacher) throw new Error('Missing data');

                this.form.name = teacher.display_name || teacher.name || teacher.user?.name || '';
                this.form.email = teacher.email || teacher.user?.email || '';
                this.loginStatus = teacher.login_status || (teacher.user_id ? (teacher.login_suspended ? 'suspended' : 'active') : 'none');
                this.loginAction = 'keep';
                this.savedSuspensionReason = teacher.suspension_reason || '';
                this.form.suspension_reason = teacher.suspension_reason || '';
                this.form.employee_id = teacher.employee_id || '';
                this.form.phone = teacher.phone || '';
                this.form.gender = teacher.gender || 'Male';
                this.form.blood_group = teacher.blood_group || '';
                this.form.biometric_id = teacher.biometric_id || '';
                this.form.shift_id = teacher.shift_id ? String(teacher.shift_id) : '';
                this.form.custom_in_time = teacher.custom_in_time ? String(teacher.custom_in_time).slice(0, 5) : '';
                this.form.custom_out_time = teacher.custom_out_time ? String(teacher.custom_out_time).slice(0, 5) : '';
                this.form.custom_late_time_end = teacher.custom_late_time_end ? String(teacher.custom_late_time_end).slice(0, 5) : '';
                this.form.address = teacher.address || '';

                if (teacher.designation) {
                    this.addAndSelect('desig', teacher.designation);
                }
                if (teacher.department) {
                    this.addAndSelect('dept', teacher.department);
                }

                if (teacher.joining_date) {
                    this.form.joining_date = String(teacher.joining_date).slice(0, 10);
                    const parts = this.form.joining_date.split('-');
                    if (parts.length === 3) {
                        this.picker.year = parseInt(parts[0], 10) || now.getFullYear();
                        this.picker.month = Math.max(0, Math.min(11, (parseInt(parts[1], 10) || 1) - 1));
                        this.buildCalendar();
                    }
                }

                if (teacher.photo) {
                    this.photoPreview = '/storage/' + encodeURI(String(teacher.photo).replace(/^\/+/, ''));
                }
            } catch (err) {
                console.error(err);
                await showAlert('Failed to load teacher / staff information!', 'Error');
                window.location.href = this.indexUrl;
            } finally {
                this.loading = false;
            }
        },

        toggleDropdown(name) {
            this.openDropdown = this.openDropdown === name ? null : name;
            if (this.openDropdown === 'designation') {
                this.desig.adding = false;
                this.$nextTick(() => this.$refs.desigSearchInput?.focus());
            } else if (this.openDropdown === 'department') {
                this.dept.adding = false;
                this.$nextTick(() => this.$refs.deptSearchInput?.focus());
            }
        },

        toggleInlineAdd(key) {
            const target = this[key];
            const willOpen = !target.adding;
            this.openDropdown = null;
            target.adding = willOpen;
            if (willOpen) {
                target.newValue = '';
                this.$nextTick(() => {
                    const refName = key === 'desig' ? 'desigNewInput' : 'deptNewInput';
                    this.$refs[refName]?.focus();
                });
            }
        },

        normalizeOption(raw) {
            return String(raw || '').replace(/\s+/g, ' ').trim();
        },

        hasExactOption(list, raw) {
            const needle = this.normalizeOption(raw).toLowerCase();
            if (!needle) return true;
            return list.some((opt) => opt.toLowerCase() === needle);
        },

        addAndSelect(key, rawValue) {
            const cleaned = this.normalizeOption(rawValue);
            if (!cleaned) return;

            const bucket = this[key];
            const existing = bucket.options.find((opt) => opt.toLowerCase() === cleaned.toLowerCase());
            const chosen = existing || cleaned;

            if (!existing) {
                bucket.options.push(cleaned);
                bucket.options.sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));
            }

            if (key === 'desig') {
                this.form.designation = chosen;
            } else {
                this.form.department = chosen;
            }

            bucket.search = '';
            bucket.newValue = '';
            bucket.adding = false;
            this.openDropdown = null;
        },

        selectDesig(val) {
            this.form.designation = val;
            this.openDropdown = null;
        },

        selectDept(val) {
            this.form.department = val;
            this.openDropdown = null;
        },

        buildCalendar() {
            const y = parseInt(this.picker.year, 10) || new Date().getFullYear();
            const m = Math.max(0, Math.min(11, parseInt(this.picker.month, 10) || 0));
            const firstDay = new Date(y, m, 1).getDay();
            const totalDays = new Date(y, m + 1, 0).getDate();
            const cells = [];

            for (let i = 0; i < firstDay; i++) {
                cells.push({ day: '', valid: false });
            }
            for (let d = 1; d <= totalDays; d++) {
                cells.push({ day: d, valid: true });
            }
            this.picker.days = cells;
        },

        prevMonth() {
            if (this.picker.month === 0) {
                this.picker.month = 11;
                this.picker.year = (parseInt(this.picker.year, 10) || new Date().getFullYear()) - 1;
            } else {
                this.picker.month--;
            }
            this.buildCalendar();
        },

        nextMonth() {
            if (this.picker.month === 11) {
                this.picker.month = 0;
                this.picker.year = (parseInt(this.picker.year, 10) || new Date().getFullYear()) + 1;
            } else {
                this.picker.month++;
            }
            this.buildCalendar();
        },

        selectDay(day) {
            if (!day) return;
            const y = parseInt(this.picker.year, 10) || new Date().getFullYear();
            const m = String(this.picker.month + 1).padStart(2, '0');
            const d = String(day).padStart(2, '0');
            this.form.joining_date = `${y}-${m}-${d}`;
            this.openDropdown = null;
            this.picker.mOpen = false;
        },

        isSelectedDate(cell) {
            if (!cell.valid || !this.form.joining_date) return false;
            const parts = this.form.joining_date.split('-');
            if (parts.length !== 3) return false;
            return parseInt(parts[0], 10) === parseInt(this.picker.year, 10)
                && parseInt(parts[1], 10) - 1 === this.picker.month
                && parseInt(parts[2], 10) === cell.day;
        },

        formatDisplayDate(val) {
            if (!val) return 'Select Joining Date';
            const parts = String(val).split('-');
            if (parts.length !== 3) return val;
            const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
            return isNaN(d.getTime()) ? val : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        },

        onPhotoSelected(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) {
                showAlert('File is too large! Maximum file size is 5 MB.', 'File Too Large');
                if (this.$refs.photoInput) this.$refs.photoInput.value = '';
                return;
            }
            if (this.photoObjectUrl) URL.revokeObjectURL(this.photoObjectUrl);
            this.photoFile = file;
            this.photoName = file.name;
            this.photoSizeLabel = file.size < 1024 * 1024
                ? (file.size / 1024).toFixed(1) + ' KB'
                : (file.size / (1024 * 1024)).toFixed(2) + ' MB';
            this.photoObjectUrl = URL.createObjectURL(file);
            this.photoPreview = this.photoObjectUrl;
        },

        async submitForm() {
            if (!this.form.designation.trim()) {
                await showAlert('Please select or add a Designation before updating.', 'Validation Required');
                return;
            }
            if (!this.form.joining_date) {
                await showAlert('Please choose a Joining Date before updating.', 'Validation Required');
                return;
            }
            if (this.isEnablingNewLogin) {
                if (!this.form.email.trim()) {
                    await showAlert('Email Address is required to create a login account.', 'Validation Required');
                    return;
                }
                if (!this.form.password || this.form.password.length < 6) {
                    await showAlert('Password must be at least 6 characters to create a login account.', 'Validation Required');
                    return;
                }
            }
            const cIn = this.form.custom_in_time;
            const cOut = this.form.custom_out_time;
            const cLate = this.form.custom_late_time_end;
            if ((cIn && !cOut) || (!cIn && cOut)) {
                await showAlert('Please provide both Custom In Time and Custom Out Time (or leave both blank).', 'Validation Required');
                return;
            }
            if (cIn && cOut && cOut <= cIn) {
                await showAlert('Custom Out Time must be later than Custom In Time.', 'Validation Required');
                return;
            }
            if (cLate && (!cIn || !cOut || cLate < cIn || cLate >= cOut)) {
                await showAlert('Late Grace End must be between Custom In Time and Custom Out Time.', 'Validation Required');
                return;
            }

            const formData = new FormData();
            formData.append('_method', 'PUT');
            formData.append('login_action', this.loginAction);

            Object.entries(this.form).forEach(([k, v]) => {
                if (k === 'password' && !v) return;
                if (k === 'suspension_reason' && this.loginAction !== 'suspend') return;
                formData.append(k, v ?? '');
            });

            if (this.photoFile) {
                formData.append('photo', this.photoFile);
            }

            this.submitting = true;
            try {
                const res = await axios.post(this.updateUrl, formData, {
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'multipart/form-data',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    },
                });

                if (res.status === 200) {
                    await showAlert('Teacher / staff information updated successfully!', 'Success');
                    window.location.href = this.viewUrl;
                }
            } catch (error) {
                let errMsg = error.response?.data?.message || 'Update failed! Please check the input fields.';
                const errors = error.response?.data?.errors;
                if (errors && typeof errors === 'object') {
                    const firstErr = Object.values(errors).flat()[0];
                    if (firstErr) errMsg = firstErr;
                }
                await showAlert(errMsg, 'Update Error');
            } finally {
                this.submitting = false;
            }
        },
    };
}
</script>
@endpush
