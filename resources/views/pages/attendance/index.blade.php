@extends('tyro-dashboard::layouts.admin')

@section('title', 'Daily Attendance Management')

@push('meta')
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@push('styles')
<!-- Load Alpine.js to fix dropdown component issues -->
<script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
@endpush

@section('content')
<div x-data="attendancePage()" x-init="init()" class="w-full min-h-screen">
    
    <!-- Header Section -->
    <div class="mb-4 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                </svg>
                Daily Attendance
            </h1>
        </div>
        <div class="flex flex-wrap items-center gap-2 md:gap-3">
             <!-- Device Connection Status (Width-wise inline badge) -->
             <div class="px-4 py-3 rounded-xl border flex items-center gap-2 backdrop-blur-sm transition-all"
                  :class="deviceStatus && deviceStatus.connected ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-500' : 'bg-rose-500/10 border-rose-500/20 text-rose-500'">
                 <span class="relative flex h-2 w-2">
                     <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                           :class="deviceStatus && deviceStatus.connected ? 'bg-emerald-400' : 'bg-rose-400'"></span>
                     <span class="relative inline-flex rounded-full h-2 w-2"
                           :class="deviceStatus && deviceStatus.connected ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                 </span>
                 <span class="text-xs font-black uppercase tracking-wider" x-text="deviceStatus ? (deviceStatus.status + ' (' + deviceStatus.ip + ')') : 'Checking Machine...'"></span>
             </div>

             <div class="bg-themeGreen/10 px-5 py-2 rounded-xl border border-themeGreen/20 backdrop-blur-sm">
                 <span class="text-xs font-black text-themeGreen uppercase tracking-widest">Date: {{ \Carbon\Carbon::now('Asia/Dhaka')->format('d M, Y') }}</span>
             </div>
        </div>
    </div>

    <!-- Filters Panel Card -->
    <div class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.06] p-6 shadow-sm mb-8 no-print">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-3">
            <!-- Branch -->
            <div class="relative" @click.away="activeDropdown === 'branch' && (activeDropdown = null)">
                <label class="block text-[10px] font-black text-gray-550 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Branch</label>
                <button type="button" @click="toggleDropdown('branch')" class="w-full h-10 px-3 bg-gray-55/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-205 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                    <span class="truncate" x-text="branchText"></span>
                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                    <button type="button" @click="selectValue('branch_id', '', 'Select Branch')" class="w-full text-left px-4 py-2 text-xs hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-400 transition-colors">
                        Select Branch
                    </button>
                    <template x-for="item in branches" :key="item.id">
                        <button type="button" @click="selectValue('branch_id', item.id, item.branch_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.branch_id === item.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span x-text="item.branch_name"></span>
                            <template x-if="form.branch_id === item.id">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Session -->
            <div class="relative" @click.away="activeDropdown === 'session' && (activeDropdown = null)">
                <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Session</label>
                <button type="button" @click="toggleDropdown('session')" class="w-full h-10 px-3 bg-gray-55/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-205 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                    <span class="truncate" x-text="sessionText"></span>
                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                    <button type="button" @click="selectValue('session_year_id', '', 'Select Session')" class="w-full text-left px-4 py-2 text-xs hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-400 transition-colors">
                        Select Session
                    </button>
                    <template x-for="item in sessions" :key="item.id">
                        <button type="button" @click="selectValue('session_year_id', item.id, item.session_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.session_year_id === item.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span x-text="item.session_name"></span>
                            <template x-if="form.session_year_id === item.id">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Class -->
            <div class="relative" @click.away="activeDropdown === 'class' && (activeDropdown = null)">
                <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Class</label>
                <button type="button" @click="toggleDropdown('class')" class="w-full h-10 px-3 bg-gray-55/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-205 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                    <span class="truncate" x-text="classText"></span>
                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                    <button type="button" @click="selectValue('class_id', '', 'Select Class')" class="w-full text-left px-4 py-2 text-xs hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-400 transition-colors">
                        Select Class
                    </button>
                    <template x-for="item in classes" :key="item.id">
                        <button type="button" @click="selectValue('class_id', item.id, item.class_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.class_id === item.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span x-text="item.class_name"></span>
                            <template x-if="form.class_id === item.id">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Section -->
            <div class="relative" @click.away="activeDropdown === 'section' && (activeDropdown = null)">
                <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Section</label>
                <button type="button" @click="toggleDropdown('section')" class="w-full h-10 px-3 bg-gray-55/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-205 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                    <span class="truncate" x-text="sectionText"></span>
                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="activeDropdown === 'section'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                    <button type="button" @click="selectValue('section_id', '', 'Select Section')" class="w-full text-left px-4 py-2 text-xs hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-400 transition-colors">
                        Select Section
                    </button>
                    <template x-for="item in sections" :key="item.id">
                        <button type="button" @click="selectValue('section_id', item.id, item.section_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id === item.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span x-text="item.section_name"></span>
                            <template x-if="form.section_id === item.id">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                    </template>
                </div>
            </div>


            <!-- Custom Date Picker Component -->
            <div class="relative" x-data="datePicker(form.attendance_date)" @date-selected.window="if($event.detail) handleDateSelected($event.detail)" @click.away="show = false">
                <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Attendance Date</label>
                <button type="button" @click="show = !show" class="w-full h-10 px-3 bg-gray-55/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                    <span class="truncate" x-text="formatDisplay(value)"></span>
                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </button>
                
                <!-- Calendar Dropdown panel -->
                <div x-show="show" x-cloak class="absolute right-0 z-50 mt-1.5 w-64 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl p-3" x-transition>
                    <div class="flex items-center justify-between mb-2">
                        <button type="button" @click="prevMonth()" class="p-1 hover:bg-gray-50 dark:hover:bg-themeDark/45 rounded-lg transition-colors">
                            <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                        </button>
                        <span class="text-xs font-black text-gray-800 dark:text-gray-200 uppercase tracking-wider" x-text="monthNames[currentMonth] + ' ' + currentYear"></span>
                        <button type="button" @click="nextMonth()" class="p-1 hover:bg-gray-50 dark:hover:bg-themeDark/45 rounded-lg transition-colors">
                            <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                    
                    <!-- Days header -->
                    <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-widest mb-1">
                        <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                    </div>
                    
                    <!-- Days grid -->
                    <div class="grid grid-cols-7 gap-1">
                        <template x-for="(d, i) in days" :key="i">
                            <button type="button" @click="selectDay(d.day)" 
                                    class="h-7 w-7 text-[10px] font-bold rounded-lg flex items-center justify-center transition-all"
                                    :class="d.day === parseInt(value.split('-')[2]) && d.isCurrentMonth ? 'bg-themeBlue text-white font-black shadow-sm' : d.isCurrentMonth ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-themeDark/45' : 'text-transparent cursor-default'"
                                    :disabled="!d.isCurrentMonth">
                                <span x-text="d.day"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Row -->
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-3 md:gap-4">
            <!-- Search Field & Clear Filter -->
            <div class="w-full md:max-w-xl flex items-center gap-2 md:gap-3">
                <input type="text" x-model="form.search" @input="debouncedFetch()" placeholder="Search by Name, ID, Mobile or Roll..." class="flex-1 min-w-0 w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-xs font-bold text-gray-700 dark:text-gray-200 px-3 placeholder-gray-400">
                <button type="button" @click="clearFilters()" title="Clear Filter" class="inline-flex items-center justify-center w-11 px-0 sm:w-auto sm:px-4 h-11 shrink-0 bg-rose-500/10 hover:bg-rose-500/20 text-rose-500 border border-rose-500/20 rounded-xl text-xs font-black uppercase tracking-wider transition-all active:scale-95 whitespace-nowrap">
                    <svg class="w-4 h-4 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>
                    <span class="hidden sm:inline">Clear Filter</span>
                </button>
            </div>

            <!-- Sync Button -->
            <div class="flex items-end justify-start md:justify-end shrink-0 mt-1 md:mt-0">
                <button type="button" @click="syncBiometricLogs()" :disabled="loading" class="inline-flex items-center justify-center px-8 h-11 bg-gray-50/50 dark:bg-themeNavy text-themeBlue border-2 border-gray-100 dark:border-gray-800 hover:border-themeBlue hover:bg-themeBlue/5 text-xs font-black uppercase tracking-[0.2em] rounded-xl shadow-sm transition-all hover:-translate-y-0.5 active:scale-95 disabled:opacity-50">
                    <svg class="w-4 h-4 mr-2 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                    <span>Sync Card Logs</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Statistics counters Section -->
    <div x-show="fetched" x-cloak class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8 no-print" x-transition>
        <!-- Total Strength -->
        <div class="bg-white dark:bg-themeNavy p-6 rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-sm flex items-center gap-5 hover:-translate-y-0.5 transition-all duration-300">
            <div class="w-12 h-12 rounded-2xl flex items-center justify-center bg-themeBlue/10 text-themeBlue shadow-sm shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
            <div>
                <p class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-0.5">Total Strength</p>
                <h3 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight" x-text="liveTotal"></h3>
            </div>
        </div>

        <!-- Present Marked -->
        <div class="bg-white dark:bg-themeNavy p-6 rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-sm flex items-center gap-5 hover:-translate-y-0.5 transition-all duration-300">
            <div class="w-12 h-12 rounded-2xl flex items-center justify-center bg-themeGreen/10 text-themeGreen shadow-sm shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div>
                <p class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-0.5">Marked Present</p>
                <h3 class="text-2xl font-black text-themeGreen tracking-tight" x-text="livePresent"></h3>
            </div>
        </div>

        <!-- Absent Marked -->
        <div class="bg-white dark:bg-themeNavy p-6 rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-sm flex items-center gap-5 hover:-translate-y-0.5 transition-all duration-300">
            <div class="w-12 h-12 rounded-2xl flex items-center justify-center bg-rose-500/10 text-rose-500 shadow-sm shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div>
                <p class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-0.5">Marked Absent</p>
                <h3 class="text-2xl font-black text-rose-500 tracking-tight" x-text="liveAbsent"></h3>
            </div>
        </div>
    </div>

    <!-- Standard RFID / Fingerprint Attendance Time-Table (Initial View before Filtering) -->
    <div x-show="!hasFiltered" x-cloak class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-sm overflow-hidden" x-transition>
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-black text-gray-900 dark:text-white tracking-tight">Standard RFID &amp; Fingerprint Attendance Time-Table</h2>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        Effective punch windows for Students (RFID) and Staff (Fingerprint / RFID) on <span class="font-bold text-gray-700 dark:text-gray-200" x-text="form.attendance_date"></span>. Use any filter above to load attendance records.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 self-start lg:self-auto">
                <!-- Dynamic Active Schedule Mode Badge -->
                <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider border whitespace-nowrap"
                      :class="effectiveMode === 'exam'
                          ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/25'
                          : (effectiveMode === 'mixed'
                              ? 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border-purple-500/25'
                              : 'bg-themeGreen/10 text-themeGreen border-themeGreen/25')"
                      x-text="effectiveModeBadgeText"></span>

                @if(auth()->user()?->hasAccess('attendance.schedules.manage'))
                <a href="{{ route('attendance.schedules.index') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-themeBlue/10 hover:bg-themeBlue/20 text-themeBlue border border-themeBlue/20 transition-colors whitespace-nowrap !no-underline">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.343 3.94c.09-.542.56-.94 1.11-.94h1.093c.55 0 1.02.398 1.11.94l.149.894c.07.424.384.764.78.93.398.164.855.142 1.205-.108l.737-.527a1.125 1.125 0 011.45.12l.773.774c.39.389.44 1.002.12 1.45l-.527.737c-.25.35-.272.806-.107 1.204.165.397.505.71.93.78l.893.15c.543.09.94.56.94 1.109v1.094c0 .55-.397 1.02-.94 1.11l-.893.149c-.425.07-.765.383-.93.78-.165.398-.143.854.107 1.204l.527.738c.32.447.269 1.06-.12 1.45l-.774.773a1.125 1.125 0 01-1.449.12l-.738-.527c-.35-.25-.806-.272-1.203-.107-.397.165-.71.505-.781.929l-.149.894c-.09.542-.56.94-1.11.94h-1.094c-.55 0-1.019-.398-1.11-.94l-.148-.894c-.071-.424-.384-.764-.781-.93-.398-.164-.854-.142-1.204.108l-.738.527c-.447.32-1.06.269-1.45-.12l-.773-.774a1.125 1.125 0 01-.12-1.45l.527-.737c.25-.35.273-.806.108-1.204-.165-.397-.505-.71-.93-.78l-.894-.15c-.542-.09-.94-.56-.94-1.109v-1.094c0-.55.398-1.02.94-1.11l.894-.149c.424-.07.765-.383.93-.78.165-.398.143-.854-.107-1.204l-.527-.738a1.125 1.125 0 01.12-1.45l.773-.773a1.125 1.125 0 011.45-.12l.737.527c.35.25.807.272 1.204.107.397-.165.71-.505.78-.929l.15-.894z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    <span>Manage Schedules</span>
                </a>
                @endif
            </div>
        </div>

        <div class="px-6 pb-4 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="w-16 !bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">SL</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] whitespace-nowrap">Schedule / Shift Name</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] whitespace-nowrap">Group &amp; Classes</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">On-Time In (Present)</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">Late Window</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">Absent From</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">Check-Out Time</th>
                        </tr>
                    </thead>
                    <tbody class="font-medium">
                        <template x-if="!scheduleLoaded">
                            <tr class="animate-pulse">
                                <td class="py-0 px-0"><div class="h-4 w-6 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td class="py-0 px-0"><div class="h-4 w-36 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td class="py-0 px-0"><div class="h-5 w-44 bg-gray-200 dark:bg-gray-700/60 rounded-full"></div></td>
                                <td class="py-0 px-0"><div class="h-5 w-32 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-full"></div></td>
                                <td class="py-0 px-0"><div class="h-5 w-32 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-full"></div></td>
                                <td class="py-0 px-0"><div class="h-5 w-28 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-full"></div></td>
                                <td class="py-0 px-0"><div class="h-5 w-24 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-full"></div></td>
                            </tr>
                        </template>

                        <!-- Dynamic Student Schedule Rows -->
                        <template x-for="(slot, idx) in studentSlots" :key="'stu_' + (slot.slot_id || idx)">
                            <tr class="transition-colors">
                                <td class="py-0 px-0 text-center">
                                    <span class="font-mono font-black text-gray-555 dark:text-gray-400 text-sm" x-text="idx + 1"></span>
                                </td>
                                <td class="py-0 px-0">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-bold text-gray-900 dark:text-gray-100" x-text="slot.slot_name"></span>
                                        <template x-if="slot.mode === 'exam'">
                                            <span class="px-2 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/20">
                                                Exam
                                            </span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-0 px-0 whitespace-nowrap">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-themeBlue/10 text-themeBlue border border-themeBlue/20 inline-block">
                                            Student • RFID
                                        </span>
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-indigo-50 dark:bg-white/[0.06] text-gray-700 dark:text-gray-200 border border-gray-200/80 dark:border-white/[0.08] inline-block"
                                              x-text="slot.class_summary"></span>
                                    </div>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-green-500/10 text-themeGreen border border-themeGreen/20 inline-block"
                                          x-text="formatShiftTime(slot.on_time_start) + ' – ' + formatShiftTime(slot.on_time_end)">
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20 inline-block"
                                          x-text="formatShiftTime(slot.late_start) + ' – ' + formatShiftTime(slot.late_end)">
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-rose-500/10 text-rose-500 border border-rose-500/20 inline-block"
                                          x-text="slot.absent_from ? (formatShiftTime(slot.absent_from) + ' onwards') : '—'">
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-themeBlue/10 text-themeBlue border border-themeBlue/20 inline-block"
                                          x-text="slot.check_out_from ? (formatShiftTime(slot.check_out_from) + (slot.check_out_end ? ' – ' + formatShiftTime(slot.check_out_end) : ' onwards')) : '—'">
                                    </span>
                                </td>
                            </tr>
                        </template>

                        <!-- Existing Staff Shift Rows (Preserved Intact) -->
                        <template x-for="(shift, sIdx) in staffShifts" :key="'staff_' + shift.id">
                            <tr class="transition-colors">
                                <td class="py-0 px-0 text-center">
                                    <span class="font-mono font-black text-gray-555 dark:text-gray-400 text-sm" x-text="studentSlots.length + sIdx + 1"></span>
                                </td>
                                <td class="py-0 px-0">
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100" x-text="shift.name || shift.shift_name"></span>
                                </td>
                                <td class="py-0 px-0 whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-purple-500/10 text-purple-600 dark:text-purple-400 border border-purple-500/20 inline-block">
                                        Staff • Fingerprint / RFID
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-green-500/10 text-themeGreen border border-themeGreen/20 inline-block"
                                          x-text="formatShiftTime(shift.in_time_start) + ' – ' + formatShiftTime(shift.in_time_end)">
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20 inline-block"
                                          x-text="formatLateWindow(shift)">
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-rose-500/10 text-rose-500 border border-rose-500/20 inline-block"
                                          x-text="shift.absent_time ? (formatShiftTime(shift.absent_time) + ' onwards') : '—'">
                                    </span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-themeBlue/10 text-themeBlue border border-themeBlue/20 inline-block"
                                          x-text="formatShiftTime(shift.out_time)">
                                    </span>
                                </td>
                            </tr>
                        </template>

                        <template x-if="scheduleLoaded && studentSlots.length === 0 && staffShifts.length === 0">
                            <tr>
                                <td colspan="7" class="py-12 text-center">
                                    <span class="text-xs font-black uppercase tracking-[0.2em] text-gray-400 dark:text-gray-550">No standard attendance schedule configured</span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Student List Table Panel -->
    <div x-show="hasFiltered && fetched && students.length > 0" x-cloak class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-sm overflow-hidden" x-transition>
        <div class="px-6 pb-4 pt-2">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="w-24 !bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">Roll No</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] whitespace-nowrap">Student Name</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] whitespace-nowrap">Class &amp; Section</th>
                            <th class="w-48 !bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">Swipe Time / Details</th>
                            <th class="w-48 !bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.18em] text-center whitespace-nowrap">Attendance Status</th>
                        </tr>
                    </thead>
                    <tbody class="font-medium">
                        <template x-for="(s, index) in students" :key="s.id">
                            <tr class="transition-colors">
                                <td class="py-0 px-0 text-center">
                                    <span class="font-mono font-black text-gray-555 dark:text-gray-400 text-sm" x-text="s.roll_number"></span>
                                </td>
                                <td class="py-0 px-0">
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100" x-text="s.student_name"></span>
                                </td>
                                <td class="py-0 px-0">
                                    <span class="text-sm font-bold text-gray-600 dark:text-gray-400" x-text="s.class_section_name"></span>
                                </td>
                                <td class="py-0 px-0 text-center">
                                    <div class="flex flex-col items-center justify-center">
                                        <template x-if="formatStudentSwipeTime(s.remarks)">
                                            <div>
                                                <template x-if="!formatStudentSwipeTime(s.remarks).out">
                                                    <span class="text-xs font-mono font-bold text-gray-800 dark:text-gray-200" x-text="formatStudentSwipeTime(s.remarks).in"></span>
                                                </template>
                                                <template x-if="formatStudentSwipeTime(s.remarks).out">
                                                    <div class="flex flex-col items-center gap-0.5 leading-tight">
                                                        <span class="text-themeGreen dark:text-green-400 font-mono font-extrabold text-[10px]" x-text="'IN: ' + formatStudentSwipeTime(s.remarks).in"></span>
                                                        <span class="text-themeBlue dark:text-blue-400 font-mono font-extrabold text-[10px]" x-text="'OUT: ' + formatStudentSwipeTime(s.remarks).out"></span>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="!formatStudentSwipeTime(s.remarks)">
                                            <span class="text-xs font-mono text-gray-400 dark:text-gray-600">-</span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider inline-block whitespace-nowrap"
                                          :class="s.attendance_status === 'Present' || s.attendance_status === 'Late' ? 'bg-green-500/10 text-themeGreen border border-themeGreen/25' : s.attendance_status === 'Absent' ? 'bg-rose-500/10 text-rose-500 border border-rose-500/25' : 'bg-gray-500/10 text-gray-400 border border-gray-500/25'"
                                          x-text="s.attendance_status || 'Not Synced'">
                                    </span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
        <!-- Pagination Controls Footer -->
        <div id="pagination-container" class="px-6 py-4 bg-gray-50/50 dark:bg-themeNavy/30 border-t border-gray-150 dark:border-white/[0.08] flex flex-col md:flex-row items-center justify-between">
            <!-- Dynamic pagination output -->
        </div>
    </div>

    <!-- Skeleton Pulse Loader during load state -->
    <div x-show="hasFiltered && loading && !fetched" x-cloak class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.06] p-6 shadow-sm">
        <div class="space-y-4 animate-pulse">
            <div class="h-6 bg-gray-200 dark:bg-gray-700/60 rounded-md w-1/4"></div>
            <div class="space-y-3">
                <div class="grid grid-cols-3 gap-4">
                    <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl col-span-1"></div>
                    <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl col-span-1"></div>
                    <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl col-span-1"></div>
                </div>
                <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
                <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
                <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
            </div>
        </div>
    </div>

    <!-- No Data Placeholder -->
    <div x-show="hasFiltered && fetched && students.length === 0" x-cloak class="py-20 text-center bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-sm">
        <p class="text-gray-400 dark:text-gray-550 font-black uppercase tracking-[0.2em] text-xs">No students found matching your criteria</p>
    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
    const getAuthHeaders = () => ({ 
        headers: { 
            'Accept': 'application/json', 
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content 
        } 
    });

    // Custom Date Picker component data definition
    function datePicker(initialValue = '') {
        return {
            show: false,
            value: initialValue || new Date().toISOString().split('T')[0],
            currentYear: new Date().getFullYear(),
            currentMonth: new Date().getMonth(),
            days: [],
            monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            
            init() {
                this.generateCalendar();
                // Watch internal value and dispatch back to Alpine form state
                this.$watch('value', val => {
                    if (val) {
                        const d = new Date(val);
                        this.currentYear = d.getFullYear();
                        this.currentMonth = d.getMonth();
                        this.generateCalendar();
                    }
                });
            },
            
            generateCalendar() {
                const firstDayIndex = new Date(this.currentYear, this.currentMonth, 1).getDay();
                const totalDays = new Date(this.currentYear, this.currentMonth + 1, 0).getDate();
                
                const days = [];
                
                // Pad previous month days
                for (let i = 0; i < firstDayIndex; i++) {
                    days.push({ day: '', isCurrentMonth: false });
                }
                
                // Current month days
                for (let i = 1; i <= totalDays; i++) {
                    days.push({ day: i, isCurrentMonth: true });
                }
                
                this.days = days;
            },
            
            prevMonth() {
                if (this.currentMonth === 0) {
                    this.currentMonth = 11;
                    this.currentYear--;
                } else {
                    this.currentMonth--;
                }
                this.generateCalendar();
            },
            
            nextMonth() {
                if (this.currentMonth === 11) {
                    this.currentMonth = 0;
                    this.currentYear++;
                } else {
                    this.currentMonth++;
                }
                this.generateCalendar();
            },
            
            selectDay(day) {
                if (!day) return;
                const formattedMonth = String(this.currentMonth + 1).padStart(2, '0');
                const formattedDay = String(day).padStart(2, '0');
                this.value = `${this.currentYear}-${formattedMonth}-${formattedDay}`;
                this.show = false;
                this.$dispatch('date-selected', this.value);
            },
            
            formatDisplay(val) {
                if (!val) return 'Select Date';
                const d = new Date(val);
                return d.toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' });
            }
        }
    }

    function attendancePage() {
        return {
            // Dropdowns loaded lists
            branches: [],
            sessions: [],
            classes: [],
            sections: [],

            // Form inputs
            form: {
                branch_id: '',
                session_year_id: '',
                class_id: '',
                section_id: '',
                attendance_date: '{{ \Carbon\Carbon::today("Asia/Dhaka")->toDateString() }}',
                search: ''
            },

            // Active Dropdowns trigger
            activeDropdown: null,

            // Dropdowns triggers labels
            branchText: 'Select Branch',
            sessionText: 'Select Session',
            classText: 'Select Class',
            sectionText: 'Select Section',

            // Students attendance lists & dynamic effective schedule state
            students: [],
            studentSlots: [],
            staffShifts: [],
            effectiveMode: 'normal',
            activeCampaigns: [],
            scheduleLoaded: false,
            hasFiltered: false,
            isResettingFilters: false,
            
            // Paginator object
            paginator: {
                total: 0,
                from: 0,
                to: 0,
                current_page: 1,
                last_page: 1
            },

            // Overall stats
            stats: {
                total: 0,
                present: 0,
                absent: 0
            },
            
            deviceStatus: null,
            
            // Loading flags
            loading: false,
            fetched: false,
            typingTimer: null,

            async init() {
                window.attendancePageInstance = this;
                this.loading = true;
                try {
                    const [branches, sessions, classes, sections] = await Promise.all([
                        axios.get('/ajax/branches', getAuthHeaders()),
                        axios.get('/ajax/sessions', getAuthHeaders()),
                        axios.get('/ajax/classes', getAuthHeaders()),
                        axios.get('/ajax/sections', getAuthHeaders())
                    ]);

                    this.branches = branches.data.branchData || [];
                    this.sessions = sessions.data.sessionData || [];
                    this.classes = classes.data.classData || [];
                    this.sections = sections.data.sectionData || [];

                    await this.fetchEffectiveSchedule();

                    // Setup defaults if list items are single or populated
                    if (this.sessions.length > 0) {
                        const firstSession = this.sessions[0];
                        this.form.session_year_id = firstSession.id;
                        this.sessionText = firstSession.session_name;
                    }

                    // Watch date changes to auto-filter & refresh effective schedule
                    this.$watch('form.attendance_date', () => {
                        if (this.isResettingFilters) return;
                        this.fetchEffectiveSchedule();
                        this.hasFiltered = true;
                        this.fetchStudents(1);
                    });

                    // Fetch device status
                    await this.fetchDeviceStatus();

                    // Load initial overview stats silently while keeping Standard Time-Table visible
                    await this.fetchStudents(1, true);

                    // Poll the current page list silently every 4 seconds to make the UI update in real-time
                    setInterval(async () => {
                        this.fetchDeviceStatus();
                        if (this.fetched && !this.loading) {
                            await this.fetchStudents(this.paginator.current_page, true);
                        }
                    }, 4000);

                } catch (err) {
                    console.error("Filter Load Error:", err);
                    showAlert("Failed to initialize dropdown filters.", "Error");
                } finally {
                    this.loading = false;
                }
            },

            async fetchEffectiveSchedule() {
                try {
                    const params = new URLSearchParams({
                        date: this.form.attendance_date || '{{ \Carbon\Carbon::today("Asia/Dhaka")->toDateString() }}'
                    });
                    if (this.form.branch_id) {
                        params.append('branch_id', this.form.branch_id);
                    }
                    const res = await axios.get(`/ajax/attendance/effective-schedule?${params.toString()}`, getAuthHeaders());
                    this.effectiveMode = res.data.mode || 'normal';
                    this.activeCampaigns = res.data.active_campaigns || [];
                    this.studentSlots = res.data.student_slots || [];
                    this.staffShifts = res.data.staff_shifts || [];
                } catch (e) {
                    console.error("Effective Schedule Load Error:", e);
                } finally {
                    this.scheduleLoaded = true;
                }
            },

            get effectiveModeBadgeText() {
                const formatCampaign = (c) => {
                    if (!c || !c.name) return '';
                    return c.branch_name ? `${c.name} (${c.branch_name})` : c.name;
                };
                if (this.effectiveMode === 'exam') {
                    const names = this.activeCampaigns.map(formatCampaign).filter(Boolean).join(', ');
                    return names ? `Exam Time: ${names}` : 'Exam Time';
                }
                if (this.effectiveMode === 'mixed') {
                    const names = this.activeCampaigns.map(formatCampaign).filter(Boolean).join(', ');
                    return names ? `Mixed Schedule (${names})` : 'Mixed Schedule (Exam + Normal)';
                }
                return 'Normal School Time';
            },

            async fetchDeviceStatus() {
                try {
                    let res = await axios.get('/ajax/attendance/device-status', getAuthHeaders());
                    this.deviceStatus = res.data.device || null;
                } catch (e) {
                    console.error("Device Status Error:", e);
                    this.deviceStatus = {
                        status: 'Disconnected',
                        connected: false,
                        ip: 'Unknown',
                        message: 'Error fetching status'
                    };
                }
            },

            debouncedFetch() {
                clearTimeout(this.typingTimer);
                this.typingTimer = setTimeout(() => {
                    this.hasFiltered = true;
                    this.fetchStudents(1);
                }, 400);
            },

            handleDateSelected(dateVal) {
                const changed = this.form.attendance_date !== dateVal;
                this.form.attendance_date = dateVal;
                this.hasFiltered = true;
                if (!changed) {
                    this.fetchStudents(1);
                }
            },

            formatShiftTime(timeStr) {
                if (!timeStr) return '—';
                const parts = String(timeStr).split(':');
                if (parts.length < 2) return timeStr;
                let hr = parseInt(parts[0], 10);
                const min = parts[1].padStart(2, '0');
                const ampm = hr >= 12 ? 'PM' : 'AM';
                hr = hr % 12;
                hr = hr ? hr : 12;
                return `${hr}:${min} ${ampm}`;
            },

            formatLateWindow(shift) {
                if (!shift || !shift.late_time_end) return '—';
                if (shift.in_time_end && shift.late_time_end > shift.in_time_end) {
                    const parts = String(shift.in_time_end).split(':');
                    if (parts.length >= 2) {
                        let totalMins = (parseInt(parts[0], 10) * 60) + parseInt(parts[1], 10) + 1;
                        totalMins = totalMins % (24 * 60);
                        const h = String(Math.floor(totalMins / 60)).padStart(2, '0');
                        const m = String(totalMins % 60).padStart(2, '0');
                        return `${this.formatShiftTime(`${h}:${m}:00`)} – ${this.formatShiftTime(shift.late_time_end)}`;
                    }
                }
                return `Up to ${this.formatShiftTime(shift.late_time_end)}`;
            },

            formatStudentSwipeTime(remarks) {
                if (!remarks) return null;
                if (remarks.includes('Card Swiped')) {
                    const inMatch = remarks.match(/In:\s*(\d{2}):(\d{2})/);
                    const outMatch = remarks.match(/Out:\s*(\d{2}):(\d{2})/);
                    
                    const formatTimeStr = (hourStr, minStr) => {
                        let hr = parseInt(hourStr, 10);
                        const ampm = hr >= 12 ? 'PM' : 'AM';
                        hr = hr % 12;
                        hr = hr ? hr : 12;
                        return `${hr}:${minStr} ${ampm}`;
                    };
                    
                    if (inMatch) {
                        return {
                            in: formatTimeStr(inMatch[1], inMatch[2]),
                            out: outMatch ? formatTimeStr(outMatch[1], outMatch[2]) : null
                        };
                    }
                    
                    const simpleMatch = remarks.match(/\((\d{2}):(\d{2})/);
                    if (simpleMatch) {
                        return {
                            in: formatTimeStr(simpleMatch[1], simpleMatch[2]),
                            out: null
                        };
                    }
                }
                return null;
            },

            toggleDropdown(name) {
                this.activeDropdown = this.activeDropdown === name ? null : name;
            },

            selectValue(field, val, text) {
                this.form[field] = val;
                
                const mapping = {
                    branch_id: 'branchText',
                    session_year_id: 'sessionText',
                    class_id: 'classText',
                    section_id: 'sectionText'
                };
                
                const targetTextVar = mapping[field];
                if (targetTextVar) {
                    this[targetTextVar] = text;
                }
                
                this.activeDropdown = null;
                this.hasFiltered = true;
                if (field === 'branch_id') {
                    this.fetchEffectiveSchedule();
                }
                this.fetchStudents(1);
            },

            async fetchStudents(page = 1, silent = false) {
                if (!silent) {
                    this.loading = true;
                    this.fetched = false;
                    this.students = [];
                }

                let query = new URLSearchParams({ 
                    branch_id: this.form.branch_id, 
                    session_year_id: this.form.session_year_id, 
                    class_id: this.form.class_id, 
                    section_id: this.form.section_id,
                    attendance_date: this.form.attendance_date,
                    search: this.form.search,
                    page: page
                }).toString();

                try {
                    let res = await axios.get(`/ajax/attendance/students?${query}`, getAuthHeaders());
                    
                    const studentPaginator = res.data.students || {};
                    this.students = studentPaginator.data || [];
                    this.paginator = studentPaginator;
                    this.stats = res.data.stats || { total: 0, present: 0, absent: 0 };
                    
                    this.fetched = true;
                    this.$nextTick(() => {
                        this.renderPagination();
                    });
                } catch (e) {
                    console.error(e);
                    if (!silent) {
                        showAlert("Failed to load attendance list.", "Error");
                    }
                } finally {
                    if (!silent) {
                        this.loading = false;
                    }
                }
            },

            async syncBiometricLogs() {
                const confirmed = await showConfirm(
                     "Sync Biometric Logs",
                     "Do you want to sync student attendance logs from the biometric machine for " + this.form.attendance_date + "?"
                );
                
                if (!confirmed) return;

                this.loading = true;
                try {
                    let res = await axios.post('/ajax/attendance/sync-biometric', {
                        branch_id: this.form.branch_id,
                        session_year_id: this.form.session_year_id,
                        class_id: this.form.class_id, 
                        section_id: this.form.section_id,
                        attendance_date: this.form.attendance_date, 
                    }, getAuthHeaders());

                    await showAlert(res.data.message, "Sync Success");
                    this.hasFiltered = true;
                    await this.fetchStudents(1);
                    
                } catch (err) {
                    let errMsg = err.response?.data?.message || "Biometric sync failed.";
                    showAlert(errMsg, "Sync Error");
                } finally {
                    this.loading = false;
                }
            },

            clearFilters() {
                this.isResettingFilters = true;
                this.hasFiltered = false;
                this.form.branch_id = '';
                this.form.class_id = '';
                this.form.section_id = '';
                this.form.search = '';
                this.form.attendance_date = '{{ \Carbon\Carbon::today("Asia/Dhaka")->toDateString() }}';
                
                this.branchText = 'Select Branch';
                this.classText = 'Select Class';
                this.sectionText = 'Select Section';
                
                if (this.sessions.length > 0) {
                    const firstSession = this.sessions[0];
                    this.form.session_year_id = firstSession.id;
                    this.sessionText = firstSession.session_name;
                }

                this.$nextTick(() => {
                    this.isResettingFilters = false;
                });

                this.fetchEffectiveSchedule();
                this.fetchStudents(1, true);
            },

            renderPagination() {
                let container = document.getElementById('pagination-container');
                if (!container) return;

                if (!this.paginator || this.paginator.last_page <= 1) {
                    container.innerHTML = `<div class="text-xs font-semibold text-gray-400 dark:text-gray-550 uppercase tracking-wider">Showing ${this.paginator.total || 0} entries</div>`;
                    return;
                }

                let html = `<div class="text-xs font-semibold text-gray-400 dark:text-gray-550 uppercase tracking-wider mb-4 md:mb-0">
                                Showing <span class="font-black text-gray-750 dark:text-gray-300">${this.paginator.from || 0}</span> to <span class="font-black text-gray-750 dark:text-gray-300">${this.paginator.to || 0}</span> of <span class="font-black text-gray-750 dark:text-gray-300">${this.paginator.total}</span> entries
                            </div>`;
                
                html += `<div class="flex items-center space-x-1.5">`;

                // Prev Button
                if (this.paginator.current_page > 1) {
                    html += `<button type="button" onclick="window.attendancePageInstance.fetchStudents(${this.paginator.current_page - 1})" class="btn-xs btn-secondary !h-9 !py-0 !px-3 !rounded-lg !text-xs">Prev</button>`;
                } else {
                    html += `<button disabled class="btn-xs btn-secondary !h-9 !py-0 !px-3 !rounded-lg !text-xs opacity-50 cursor-not-allowed">Prev</button>`;
                }

                // Page Numbers
                for (let i = 1; i <= this.paginator.last_page; i++) {
                    if (i === 1 || i === this.paginator.last_page || Math.abs(this.paginator.current_page - i) <= 1) {
                        if (i === this.paginator.current_page) {
                            html += `<button class="btn-xs btn-primary !h-9 !w-9 !p-0 !rounded-lg !text-xs shadow-sm">${i}</button>`;
                        } else {
                            html += `<button type="button" onclick="window.attendancePageInstance.fetchStudents(${i})" class="btn-xs btn-secondary !h-9 !w-9 !p-0 !rounded-lg !text-xs">${i}</button>`;
                        }
                    } else if (Math.abs(this.paginator.current_page - i) === 2) {
                        html += `<span class="px-2 text-gray-400 font-bold">...</span>`;
                    }
                }

                // Next Button
                if (this.paginator.current_page < this.paginator.last_page) {
                    html += `<button type="button" onclick="window.attendancePageInstance.fetchStudents(${this.paginator.current_page + 1})" class="btn-xs btn-secondary !h-9 !py-0 !px-3 !rounded-lg !text-xs">Next</button>`;
                } else {
                    html += `<button disabled class="btn-xs btn-secondary !h-9 !py-0 !px-3 !rounded-lg !text-xs opacity-50 cursor-not-allowed">Next</button>`;
                }

                html += `</div>`;
                container.innerHTML = html;
            },

            // Computed counts getters
            get liveTotal() {
                return this.stats.total;
            },

            get livePresent() {
                return this.stats.present;
            },

            get liveAbsent() {
                return this.stats.absent;
            }
        };
    }
</script>
@endpush