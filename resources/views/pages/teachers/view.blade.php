@extends('tyro-dashboard::layouts.admin')

@section('title', 'Teacher & Staff Profile')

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
@php
    $canEdit = auth()->user()?->hasAccess('teachers.edit') ?? false;
@endphp

<div class="w-full min-h-screen relative space-y-6 text-gray-900 dark:text-gray-100"
     x-data="teacherProfileView({
        teacherId: @js((int) $id),
        showUrl: @js(route('teachers.show', ['teacher' => $id])),
        pushUrl: @js(route('teachers.push-to-device', ['id' => $id])),
        indexUrl: @js(route('teachers.index')),
     })"
     x-init="init()">

    <!-- Loading Overlay -->
    <div x-show="loading" x-cloak
         class="fixed inset-0 bg-white/75 dark:bg-themeDark/75 z-[9999] flex items-center justify-center backdrop-blur-md">
        <div class="text-center p-8 bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-xl">
            <div class="inline-block w-10 h-10 border-4 border-gray-200 dark:border-gray-700 border-t-themeBlue rounded-full animate-spin mb-4"></div>
            <p class="text-xs font-black text-themeBlue uppercase tracking-widest">Loading Profile...</p>
        </div>
    </div>

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 no-print">
        <div class="flex items-start gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shadow-sm shrink-0 mt-0.5">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342"/>
                </svg>
            </div>
            <div class="min-w-0">
                <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white leading-tight">
                    Teacher &amp; Staff Profile
                </h1>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                    Official institutional record, biometric device linkage, and employment summary
                </p>
            </div>
        </div>

        @if($canEdit)
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <button type="button" @click="pushToDevice()" :disabled="pushing"
                    class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-sky-50/70 dark:bg-themeBlue/10 border-2 border-themeBlue/20 hover:border-themeBlue text-themeBlue dark:text-sky-300 text-xs font-black uppercase tracking-[0.12em] shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95 disabled:opacity-60 whitespace-nowrap">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z"/>
                </svg>
                <span x-text="pushing ? 'Syncing...' : 'Push to Machine'"></span>
            </button>

            <a href="{{ route('teacher.edit', ['id' => $id]) }}"
               class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all active:scale-95 whitespace-nowrap !no-underline">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/>
                </svg>
                <span>Edit Profile</span>
            </a>
        </div>
        @endif
    </div>

    <!-- Main Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

        <!-- Left Column: Profile Summary + Biometric Card -->
        <div class="lg:col-span-1 space-y-6">
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 relative overflow-hidden">
                <div class="flex flex-col items-center text-center relative z-10">
                    <div class="relative mb-4">
                        <img :src="avatarUrl" :alt="teacher.name || 'Staff'"
                             class="w-28 h-28 rounded-2xl object-cover border-2 border-gray-100 dark:border-gray-800 shadow-md bg-gray-50 dark:bg-themeDark">
                        <span class="absolute -bottom-2 -right-2 px-2.5 py-1 bg-themeGreen text-white text-[9px] font-black rounded-full border-2 border-white dark:border-themeNavy uppercase tracking-wider shadow-sm inline-flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            Active
                        </span>
                    </div>

                    <h2 class="text-xl font-black text-gray-900 dark:text-white tracking-tight" x-text="teacher.name"></h2>
                    <p class="text-xs font-black uppercase tracking-wider text-themeBlue mt-1" x-text="teacher.designation"></p>

                    <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
                        <span class="px-3 py-1 bg-gray-100 dark:bg-themeDark text-gray-700 dark:text-gray-200 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider border border-gray-200/70 dark:border-white/[0.08]">
                            ID: <span x-text="teacher.employee_id"></span>
                        </span>
                        <span class="px-3 py-1 bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 rounded-lg text-[10px] font-black uppercase tracking-wider border border-themeBlue/20">
                            Dept: <span x-text="teacher.department"></span>
                        </span>
                    </div>

                    <div class="w-full border-t border-gray-100 dark:border-white/[0.06] my-6"></div>

                    <div class="w-full space-y-3 text-left">
                        <div class="flex items-center gap-3 p-3 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                            <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-themeBlue/15 text-themeBlue flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Email Address</p>
                                <p class="text-xs font-bold text-gray-900 dark:text-gray-200 truncate" x-text="teacher.email"></p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 p-3 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                            <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Mobile Phone</p>
                                <p class="text-xs font-mono font-bold text-gray-900 dark:text-gray-200 tabular-nums" x-text="teacher.phone"></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Biometric Attendance Card (no hardcoded raw IP) -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-themeBlue flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-xs font-black uppercase tracking-wider text-gray-900 dark:text-white">Attendance Machine</h3>
                            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Biometric device mapping</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span x-text="teacher.biometric_linked ? 'Linked' : 'Ready'"></span>
                    </span>
                </div>

                <div class="bg-gray-50/70 dark:bg-themeDark/70 rounded-2xl p-4 border border-gray-100 dark:border-white/[0.06] mb-4 flex items-center justify-between gap-4">
                    <div>
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Biometric Device ID</span>
                        <div class="text-2xl font-black font-mono text-themeBlue mt-0.5 tabular-nums tracking-tight" x-text="teacher.device_id"></div>
                    </div>
                    <div class="text-right">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Sync Mode</span>
                        <div class="text-xs font-bold text-gray-700 dark:text-gray-300 mt-0.5">Configured Device</div>
                    </div>
                </div>

                @if($canEdit)
                <button type="button" @click="pushToDevice()" :disabled="pushing"
                        class="w-full h-10 px-4 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl uppercase tracking-wider transition-all flex items-center justify-center gap-2 shadow-sm hover:shadow-md active:scale-95 cursor-pointer disabled:opacity-60">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z"/></svg>
                    <span x-text="pushing ? 'Syncing...' : 'Sync User to Device'"></span>
                </button>
                @endif
            </div>
        </div>

        <!-- Right Column: Detailed Credential Cards -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Employment Credentials -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 md:p-8 shadow-sm hover:shadow-md transition-all duration-300">
                <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100 dark:border-white/[0.06]">
                    <div class="w-10 h-10 rounded-xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-themeBlue flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 00.75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 00-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0112 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 01-.673-.38m0 0A2.18 2.18 0 013 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 013.413-.387m7.5 0V5.25A2.25 2.25 0 0013.5 3h-3a2.25 2.25 0 00-2.25 2.25v.894m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                    </div>
                    <div>
                        <h3 class="text-base font-black text-gray-900 dark:text-white tracking-tight">Employment &amp; Professional Credentials</h3>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Official institutional position, department, and service record</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Employee Code</span>
                        <span class="text-sm font-black font-mono text-gray-900 dark:text-white" x-text="teacher.employee_id"></span>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Designation</span>
                        <span class="text-sm font-bold text-themeBlue" x-text="teacher.designation"></span>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Department</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="teacher.department"></span>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Joining Date</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white tabular-nums" x-text="teacher.joining_date"></span>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Assigned Shift</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="teacher.shift_name"></span>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">In–Out Timing</span>
                        <span class="text-sm font-mono font-bold text-gray-900 dark:text-white tabular-nums block" x-text="teacher.timing_range"></span>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider"
                                  :class="teacher.timing_source === 'custom'
                                      ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/25'
                                      : (teacher.timing_source === 'shift'
                                          ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200/70 dark:border-indigo-500/30'
                                          : 'bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border-gray-200 dark:border-gray-700')"
                                  x-text="teacher.timing_source_label"></span>
                            <span x-show="teacher.timing_late !== '--'" x-cloak class="text-[10px] font-semibold text-gray-500 dark:text-gray-400" x-text="'Grace: ' + teacher.timing_late"></span>
                        </div>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Dashboard Login</span>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg border text-[10px] font-black uppercase tracking-wider"
                              :class="teacher.login_status === 'active'
                                  ? 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-700/60'
                                  : (teacher.login_status === 'suspended'
                                      ? 'bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-700/60'
                                      : 'bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 border-gray-200 dark:border-gray-700')"
                              x-text="teacher.login_status === 'active' ? 'Active' : (teacher.login_status === 'suspended' ? 'Suspended' : 'No Login Account')"></span>
                    </div>
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Created By</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white truncate block" x-text="teacher.created_by"></span>
                    </div>
                </div>
            </div>

            <!-- Personal & Demographic Details -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 md:p-8 shadow-sm hover:shadow-md transition-all duration-300">
                <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100 dark:border-white/[0.06]">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-themeGreen/15 border border-themeGreen/25 text-themeGreen dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z"/></svg>
                    </div>
                    <div>
                        <h3 class="text-base font-black text-gray-900 dark:text-white tracking-tight">Personal &amp; Demographic Details</h3>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Identity, blood group, and residential contact address</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Gender</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="teacher.gender"></span>
                    </div>

                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Blood Group</span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 rounded-lg text-xs font-black uppercase border border-rose-200/80 dark:border-rose-500/30" x-text="teacher.blood_group"></span>
                    </div>

                    <div class="p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">System Account</span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 rounded-lg text-[10px] font-black uppercase border border-themeGreen/25">
                            <span class="w-1.5 h-1.5 rounded-full bg-themeGreen"></span>
                            Verified Staff
                        </span>
                    </div>

                    <div class="sm:col-span-2 md:col-span-3 p-4 bg-gray-50/70 dark:bg-themeDark/60 rounded-2xl border border-gray-100 dark:border-white/[0.06]">
                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-1">Residential Full Address</span>
                        <span class="text-sm font-semibold text-gray-800 dark:text-gray-200 leading-relaxed" x-text="teacher.address"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
function teacherProfileView(config) {
    return {
        teacherId: config.teacherId,
        showUrl: config.showUrl,
        pushUrl: config.pushUrl,
        indexUrl: config.indexUrl,
        loading: true,
        pushing: false,
        photoPath: '',

        teacher: {
            name: 'Loading...',
            email: '...',
            employee_id: '...',
            designation: '...',
            department: '...',
            phone: '...',
            joining_date: '...',
            shift_name: '...',
            timing_range: '...',
            timing_source: 'default',
            timing_source_label: 'Default',
            timing_late: '--',
            login_status: 'active',
            created_by: '...',
            gender: '...',
            blood_group: '...',
            address: '...',
            device_id: '...',
            biometric_linked: false,
        },

        get avatarUrl() {
            if (this.photoPath) {
                return '/storage/' + encodeURI(String(this.photoPath).replace(/^\/+/, ''));
            }
            const name = encodeURIComponent(this.teacher.name && this.teacher.name !== 'Loading...' ? this.teacher.name : 'Staff');
            return `https://ui-avatars.com/api/?name=${name}&background=008ED6&color=fff&bold=true&size=256`;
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

        formatDate(dateStr) {
            if (!dateStr) return 'N/A';
            const parts = String(dateStr).slice(0, 10).split('-');
            if (parts.length !== 3) return dateStr;
            const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
            return isNaN(d.getTime()) ? dateStr : d.toLocaleDateString('en-GB', { year: 'numeric', month: 'short', day: '2-digit' });
        },

        async init() {
            try {
                const res = await axios.get(this.showUrl, this.authHeaders());
                const t = res.data?.data;
                if (!t) throw new Error('Missing record');

                this.photoPath = t.photo || '';
                this.teacher = {
                    name: t.display_name || t.name || t.user?.name || 'Staff Member',
                    email: t.email || t.user?.email || (t.has_login === false ? 'No Login Account' : 'No Email'),
                    employee_id: t.employee_id || ('MACS-T-' + t.id),
                    designation: t.designation || 'Staff',
                    department: t.department || 'General',
                    phone: t.phone || 'N/A',
                    joining_date: this.formatDate(t.joining_date),
                    shift_name: t.shift?.name || t.shift?.shift_name || 'Default Shift',
                    timing_range: t.timing?.display_range || 'Not Set',
                    timing_source: t.timing?.source || 'default',
                    timing_source_label: t.timing?.source_label || 'Default',
                    timing_late: t.timing?.late_display || '--',
                    login_status: t.login_status || (t.user_id ? 'active' : 'none'),
                    created_by: t.creator?.name || 'Administrator',
                    gender: t.gender || 'N/A',
                    blood_group: t.blood_group || 'N/A',
                    address: t.address || 'N/A',
                    device_id: t.biometric_id || String(10000 + Number(t.id)),
                    biometric_linked: Boolean(t.biometric_id),
                };
            } catch (error) {
                console.error(error);
                await showAlert('Failed to load teacher / staff profile record!', 'Error');
                window.location.href = this.indexUrl;
            } finally {
                this.loading = false;
            }
        },

        async pushToDevice() {
            const confirmed = await showConfirm(
                'Push to Biometric Device',
                'Do you want to push this member directly to the biometric attendance machine?'
            );
            if (!confirmed) return;

            this.pushing = true;
            try {
                const res = await axios.post(this.pushUrl, {}, this.authHeaders());
                if (res.data?.status === 'success') {
                    await showAlert(res.data.message, 'Sync Success');
                } else {
                    await showAlert(res.data?.message || 'Failed to push member to device.', 'Error');
                }
            } catch (err) {
                const errMsg = err.response?.data?.message || 'Biometric device synchronization failed.';
                await showAlert(errMsg, 'Sync Error');
            } finally {
                this.pushing = false;
            }
        },
    };
}
</script>
@endpush
