@extends('tyro-dashboard::layouts.admin')

@section('title', 'Staff Attendance')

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
    $mode = $report['mode'] ?? 'daily';
    $view = $report['view'] ?? 'daily';
    $kpi  = $report['kpi'] ?? [];
    $printQuery = array_filter([
        'mode'        => $filters['mode'],
        'view'        => $filters['view'],
        'date'        => $filters['mode'] === 'daily' ? $filters['date'] : null,
        'from_date'   => $filters['mode'] === 'range' ? $filters['from_date'] : null,
        'to_date'     => $filters['mode'] === 'range' ? $filters['to_date'] : null,
        'search'      => $filters['search'] !== '' ? $filters['search'] : null,
        'status'      => $filters['status'] !== '' ? $filters['status'] : null,
        'shift'       => $filters['shift'] !== '' ? $filters['shift'] : null,
        'designation' => $filters['designation'] !== '' ? $filters['designation'] : null,
        'teacher_id'  => $filters['teacher_id'] ?: null,
    ], static fn ($v) => $v !== null && $v !== '');
@endphp

<div class="w-full min-h-screen space-y-6"
     x-data="staffAttendancePage({
        indexUrl: @js(route('staff-attendance.index')),
        printUrl: @js(route('staff-attendance.print')),
        exportUrl: @js(route('staff-attendance.export')),
        syncUrl: @js(route('staff-attendance.sync')),
        simulateUrl: @js(route('staff-attendance.simulate')),
        dailyDataUrl: @js(route('staff-attendance.daily-data')),
        deviceStatusUrl: @js(route('attendance.device-status')),
        csrfToken: @js(csrf_token()),
        filters: @js($filters),
        initialConnection: @js($connection),
        initialLastSyncedAt: @js($lastSyncedAt ?? null),
        initialKpi: @js($kpi),
        today: @js($today),
        thisMonthFrom: @js($thisMonthFrom),
        thisMonthTo: @js($thisMonthTo),
        lastMonthFrom: @js($lastMonthFrom),
        lastMonthTo: @js($lastMonthTo),
        designations: @js($options['designations'] ?? []),
        shifts: @js($options['shifts'] ?? []),
        staffList: @js($options['staff'] ?? []),
     })"
     x-init="init()">

    <!-- Page Header -->
    <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 no-print">
        <div class="flex items-start gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 flex items-center justify-center text-themeBlue shadow-sm shrink-0 mt-0.5">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div class="min-w-0">
                <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight leading-tight">
                    Staff Attendance
                </h1>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                    Daily biometric logs, custom schedule monitoring, monthly summaries, and A4 reporting
                </p>
            </div>
        </div>

        <!-- Primary Action Bar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Print A4 -->
            <a :href="buildUrl(printUrl)"
               target="_blank"
               rel="noopener"
               class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-white/[0.1] hover:border-themeBlue text-gray-700 dark:text-gray-100 text-xs font-black uppercase tracking-wider shadow-sm hover:-translate-y-0.5 transition-all whitespace-nowrap !no-underline">
                <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <rect x="6" y="14" width="12" height="8"></rect>
                </svg>
                <span>Print A4</span>
            </a>

            <!-- Export Dropdown (XLSX default + CSV UTF-8 BOM) -->
            <div class="relative" @click.away="if (openDropdown === 'export') openDropdown = null">
                <button type="button"
                        @click="openDropdown = openDropdown === 'export' ? null : 'export'"
                        class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-white/[0.1] hover:border-themeGreen text-gray-700 dark:text-gray-100 text-xs font-black uppercase tracking-wider shadow-sm hover:-translate-y-0.5 transition-all whitespace-nowrap cursor-pointer">
                    <svg class="w-4 h-4 text-themeGreen dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <span>Export</span>
                    <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>
                <div x-show="openDropdown === 'export'" x-cloak x-transition
                     class="absolute right-0 z-50 mt-1.5 w-52 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1.5 overflow-hidden">
                    <a :href="buildUrl(exportUrl, { format: 'xlsx' })"
                       @click="openDropdown = null"
                       class="flex items-center justify-between px-4 py-2.5 text-xs font-bold text-gray-700 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-themeDark/60 transition-colors !no-underline">
                        <span>Excel Workbook (.xlsx)</span>
                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[9px] font-black uppercase">Default</span>
                    </a>
                    <a :href="buildUrl(exportUrl, { format: 'csv' })"
                       @click="openDropdown = null"
                       class="flex items-center justify-between px-4 py-2.5 text-xs font-bold text-gray-700 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-themeDark/60 transition-colors !no-underline">
                        <span>CSV (UTF-8 BOM)</span>
                        <span class="text-[9px] font-black uppercase text-gray-400">Light</span>
                    </a>
                </div>
            </div>

            @if($canSync)
            <button type="button"
                    @click="triggerSync()"
                    :disabled="syncing"
                    class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.12em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all active:scale-95 whitespace-nowrap cursor-pointer disabled:opacity-60">
                <svg class="w-4 h-4 shrink-0" :class="syncing ? 'animate-spin' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                <span x-text="syncing ? 'Syncing...' : 'Sync Logs'"></span>
            </button>
            @endif

            @if($canSimulate)
            <button type="button"
                    @click="triggerSimulation()"
                    :disabled="simulating"
                    class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-amber-50 dark:bg-amber-500/15 border-2 border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-xs font-black uppercase tracking-wider hover:bg-amber-100 dark:hover:bg-amber-500/25 transition-all whitespace-nowrap cursor-pointer disabled:opacity-60">
                <span x-text="simulating ? 'Simulating...' : 'Simulate Logs'"></span>
            </button>
            @endif
        </div>
    </div>

    <!-- Mode Switcher & Live Device Strip -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 no-print">
        <div class="inline-flex p-1 rounded-2xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] shadow-sm w-fit">
            <button type="button"
                    @click="switchMode('daily')"
                    :class="form.mode === 'daily' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark'"
                    class="px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                Daily Logs
            </button>
            <button type="button"
                    @click="switchMode('range')"
                    :class="form.mode === 'range' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-themeDark'"
                    class="px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                Monthly / Date-Range Report
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <!-- Last Synced Indicator (Daily Logs auto-refresh) -->
            <div x-show="form.mode === 'daily'" x-cloak
                 class="inline-flex items-center gap-2 px-3.5 py-2 rounded-2xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] shadow-sm w-fit max-w-full">
                <span class="relative flex h-2 w-2 shrink-0">
                    <span x-show="refreshingDaily" x-cloak class="animate-ping absolute inline-flex h-full w-full rounded-full bg-themeBlue opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2"
                          :class="lastSyncedAt ? 'bg-themeBlue' : 'bg-gray-400 dark:bg-gray-600'"></span>
                </span>
                <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 whitespace-nowrap">
                    <span x-text="lastSyncedAt ? ('Last synced ' + lastSyncedAt) : 'Not synced yet'"></span>
                    <span x-show="form.date === today" class="text-gray-400 dark:text-gray-500"> • Auto 30s</span>
                </div>
            </div>

            <div class="inline-flex items-center gap-3 px-4 py-2 rounded-2xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] shadow-sm w-fit max-w-full">
            <span class="relative flex h-2.5 w-2.5 shrink-0">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                      :class="device.connected ? 'bg-emerald-400' : (device.error ? 'bg-amber-400' : 'bg-rose-400')"></span>
                <span class="relative inline-flex rounded-full h-2.5 w-2.5"
                      :class="device.connected ? 'bg-emerald-500' : (device.error ? 'bg-amber-500' : 'bg-rose-500')"></span>
            </span>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400" x-text="device.label || 'Biometric Device'"></span>
                    <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase tracking-wider"
                          :class="device.connected ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : (device.error ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300')"
                          x-text="device.status || 'Checking'"></span>
                </div>
                <div class="text-[11px] font-mono font-semibold text-gray-600 dark:text-gray-300 truncate">
                    <span x-text="device.ip || 'Status Unavailable'"></span>
                    <span x-show="device.checked_at" class="text-gray-400 dark:text-gray-500"> • Checked <span x-text="device.checked_at"></span></span>
                </div>
            </div>
            <button type="button"
                    @click="refreshDeviceStatus()"
                    title="Refresh Device Status"
                    class="p-1.5 rounded-lg text-gray-400 hover:text-themeBlue hover:bg-gray-100 dark:hover:bg-themeDark transition-colors cursor-pointer">
                <svg class="w-4 h-4" :class="refreshingDevice ? 'animate-spin text-themeBlue' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
            </button>
        </div>
        </div>
    </div>

    @if(!empty($rangeError))
    <div class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 px-4 py-3 text-xs font-bold text-amber-800 dark:text-amber-200">
        {{ $rangeError }}
    </div>
    @endif

    <!-- KPI Cards -->
    @if($mode === 'daily')
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 no-print">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Present</div>
            <div class="mt-2 text-3xl font-black text-themeGreen dark:text-emerald-400 tabular-nums leading-none" x-text="dailyKpi.present_count ?? 0">{{ $kpi['present_count'] ?? 0 }}</div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">
                <span x-text="(dailyKpi.logged_count ?? 0) + ' / ' + (dailyKpi.total_staff ?? 0) + ' logged'">{{ $kpi['logged_count'] ?? 0 }} / {{ $kpi['total_staff'] ?? 0 }} logged</span>
            </div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Late</div>
            <div class="mt-2 text-3xl font-black text-amber-500 tabular-nums leading-none" x-text="dailyKpi.late_count ?? 0">{{ $kpi['late_count'] ?? 0 }}</div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">
                <span x-text="(dailyKpi.avg_late_minutes ?? 0) > 0 ? ('Avg +' + dailyKpi.avg_late_minutes + 'm late') : 'On-time pace'">@if(($kpi['avg_late_minutes'] ?? 0) > 0) Avg +{{ $kpi['avg_late_minutes'] }}m late @else On-time pace @endif</span>
            </div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Absent</div>
            <div class="mt-2 text-3xl font-black text-rose-500 tabular-nums leading-none" x-text="dailyKpi.absent_count ?? 0">{{ $kpi['absent_count'] ?? 0 }}</div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Marked absent</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Pending / Missing Out</div>
            <div class="mt-2 text-3xl font-black text-indigo-600 dark:text-indigo-400 tabular-nums leading-none">
                <span x-text="dailyKpi.pending_count ?? 0">{{ $kpi['pending_count'] ?? 0 }}</span>
                <span class="text-lg text-sky-600 dark:text-sky-400" x-text="'/ ' + (dailyKpi.missing_out_count ?? 0)">/ {{ $kpi['missing_out_count'] ?? 0 }}</span>
            </div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Pending status / open punch</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Not Punched</div>
            <div class="mt-2 text-3xl font-black text-gray-700 dark:text-gray-200 tabular-nums leading-none" x-text="dailyKpi.not_punched_count ?? 0">{{ $kpi['not_punched_count'] ?? 0 }}</div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">No biometric log yet</div>
        </div>
    </div>
    @else
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 no-print">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Tracked Staff</div>
            <div class="mt-2 text-3xl font-black text-themeBlue tabular-nums leading-none">{{ $kpi['tracked_staff'] ?? 0 }}</div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">{{ $kpi['total_logged_days'] ?? 0 }} logged entries ({{ $kpi['day_span'] ?? 0 }} days)</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Avg Attendance % (Logged)</div>
            <div class="mt-2 text-3xl font-black text-themeGreen dark:text-emerald-400 tabular-nums leading-none">{{ number_format((float) ($kpi['attendance_pct'] ?? 0), 1) }}%</div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Present {{ $kpi['present_count'] ?? 0 }} + Late {{ $kpi['late_count'] ?? 0 }}</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Absent / Pending</div>
            <div class="mt-2 text-3xl font-black text-rose-500 tabular-nums leading-none">
                {{ $kpi['absent_count'] ?? 0 }}
                <span class="text-lg text-indigo-600 dark:text-indigo-400">/ {{ $kpi['pending_count'] ?? 0 }}</span>
            </div>
            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-2">Absent &amp; Pending log rows</div>
        </div>
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
            <div class="text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Total Hours / Missing Out</div>
            <div class="mt-2 text-3xl font-black text-gray-900 dark:text-white tabular-nums leading-none">{{ $kpi['total_hours_display'] ?? '—' }}</div>
            <div class="text-xs font-semibold text-sky-600 dark:text-sky-400 mt-2">{{ $kpi['missing_out_count'] ?? 0 }} missing checkout punch(es)</div>
        </div>
    </div>
    @endif

    <!-- Filter Toolbar -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 md:p-6 shadow-sm no-print">
        <form method="GET" action="{{ route('staff-attendance.index') }}" @submit.prevent="applyFilters()" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-12 gap-4 items-end">
                <!-- Search -->
                <div :class="form.mode === 'daily' ? 'xl:col-span-3' : 'xl:col-span-3'">
                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">
                        Search Staff
                    </label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <input type="text"
                               x-model="form.search"
                               @keydown.enter.prevent="applyFilters()"
                               placeholder="Name, Emp ID, Bio ID..."
                               class="w-full h-11 pl-10 pr-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark text-sm font-semibold text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                    </div>
                </div>

                <!-- Status Custom Dropdown -->
                <div class="relative xl:col-span-2" :class="openDropdown === 'status' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'status') openDropdown = null">
                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Status</label>
                    <button type="button"
                            @click="openDropdown = openDropdown === 'status' ? null : 'status'"
                            :class="openDropdown === 'status' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                        <span class="truncate" x-text="selectedStatusLabel"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="openDropdown === 'status' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'status'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-64 overflow-y-auto">
                        <template x-for="opt in statusOptions" :key="opt.value">
                            <button type="button"
                                    @click="form.status = opt.value; openDropdown = null"
                                    :class="form.status === opt.value ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">
                                <span x-text="opt.label"></span>
                                <svg x-show="form.status === opt.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Schedule / Shift Custom Dropdown -->
                <div class="relative xl:col-span-2" :class="openDropdown === 'shift' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'shift') openDropdown = null">
                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Schedule / Shift</label>
                    <button type="button"
                            @click="openDropdown = openDropdown === 'shift' ? null : 'shift'"
                            :class="openDropdown === 'shift' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                        <span class="truncate" x-text="selectedShiftLabel"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="openDropdown === 'shift' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'shift'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-64 overflow-y-auto">
                        <button type="button" @click="form.shift = ''; openDropdown = null"
                                :class="form.shift === '' ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">All Schedules</button>
                        <button type="button" @click="form.shift = 'custom'; openDropdown = null"
                                :class="form.shift === 'custom' ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">Custom Override</button>
                        <button type="button" @click="form.shift = 'default'; openDropdown = null"
                                :class="form.shift === 'default' ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">Default Staff Shift</button>
                        <template x-for="sh in shifts" :key="sh.id">
                            <button type="button" @click="form.shift = String(sh.id); openDropdown = null"
                                    :class="String(form.shift) === String(sh.id) ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer truncate"
                                    x-text="sh.label"></button>
                        </template>
                    </div>
                </div>

                <!-- Designation Custom Dropdown -->
                <div class="relative xl:col-span-2" :class="openDropdown === 'designation' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'designation') openDropdown = null">
                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Designation</label>
                    <button type="button"
                            @click="openDropdown = openDropdown === 'designation' ? null : 'designation'"
                            :class="openDropdown === 'designation' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                        <span class="truncate" x-text="form.designation || 'All Designations'"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="openDropdown === 'designation' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'designation'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <button type="button" @click="form.designation = ''; openDropdown = null"
                                :class="form.designation === '' ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">All Designations</button>
                        <template x-for="d in designations" :key="d">
                            <button type="button" @click="form.designation = d; openDropdown = null"
                                    :class="form.designation === d ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer truncate"
                                    x-text="d"></button>
                        </template>
                    </div>
                </div>

                <!-- Daily Single Date Picker + Prev / Today / Next -->
                <div x-show="form.mode === 'daily'" class="relative col-span-full sm:col-span-2 xl:col-span-3 w-full" :class="openDropdown === 'cal_date' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'cal_date') { openDropdown = null; cal.monthMenu = false; }">
                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Attendance Date</label>
                    <div class="flex items-center gap-1.5 w-full">
                        <button type="button" @click="shiftDailyDate(-1)" title="Previous Day"
                                class="h-11 w-9 shrink-0 rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:border-themeBlue flex items-center justify-center cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                        </button>
                        <button type="button" @click="openCalendar('date')"
                                :class="openDropdown === 'cal_date' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="flex-1 min-w-0 h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between gap-2 text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                            <span class="truncate" x-text="formatDisplayDate(form.date)"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </button>
                        <button type="button" @click="shiftDailyDate(1)" title="Next Day"
                                class="h-11 w-9 shrink-0 rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:border-themeBlue flex items-center justify-center cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>

                    <!-- Reusable Calendar Popover for Daily Date -->
                    <div x-show="openDropdown === 'cal_date'" x-cloak x-transition
                         class="absolute right-0 z-50 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-3">
                        <div class="flex items-center justify-between gap-1 mb-2 pb-2 border-b border-gray-100 dark:border-white/[0.06]">
                            <div class="relative">
                                <button type="button" @click="cal.monthMenu = !cal.monthMenu"
                                        class="text-xs font-black text-gray-800 dark:text-gray-200 uppercase tracking-wider flex items-center gap-1 hover:text-themeBlue cursor-pointer">
                                    <span x-text="monthNames[cal.month]"></span>
                                    <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="cal.monthMenu" x-cloak
                                     class="absolute left-0 z-50 mt-1 w-32 bg-white dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-lg py-1 max-h-48 overflow-y-auto">
                                    <template x-for="(mName, mIdx) in monthNames" :key="mName">
                                        <button type="button" @click="cal.month = mIdx; cal.monthMenu = false; buildCalendar()"
                                                class="w-full text-left px-3 py-1.5 text-xs hover:bg-gray-50 dark:hover:bg-themeNavy font-semibold cursor-pointer"
                                                :class="cal.month === mIdx ? 'text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'"
                                                x-text="mName"></button>
                                    </template>
                                </div>
                            </div>
                            <input type="number" x-model.number="cal.year" @input="buildCalendar()"
                                   class="w-16 h-7 text-xs font-mono font-black text-center bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-200 focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                            <div class="flex items-center gap-0.5">
                                <button type="button" @click="calPrevMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                </button>
                                <button type="button" @click="calNextMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-1">
                            <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            <template x-for="(cell, idx) in cal.days" :key="idx">
                                <button type="button" @click="selectCalendarDay(cell.day)" :disabled="!cell.valid"
                                        class="h-7 w-7 text-[11px] font-mono font-bold rounded-lg flex items-center justify-center transition-all"
                                        :class="isSelectedCalendarDay(cell) ? 'bg-themeBlue text-white font-black shadow-sm cursor-pointer' : (cell.valid ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark cursor-pointer' : 'text-transparent cursor-default')">
                                    <span x-text="cell.day"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Range Mode Staff Selector -->
                <div x-show="form.mode === 'range'" x-cloak class="relative xl:col-span-3" :class="openDropdown === 'staff' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'staff') openDropdown = null">
                    <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 ml-0.5">Staff Member (Optional)</label>
                    <button type="button"
                            @click="openDropdown = openDropdown === 'staff' ? null : 'staff'; staffSearch = ''"
                            :class="openDropdown === 'staff' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                        <span class="truncate" x-text="selectedStaffLabel"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform" :class="openDropdown === 'staff' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'staff'" x-cloak x-transition
                         class="absolute right-0 z-50 w-72 mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl p-2 space-y-1.5">
                        <input type="text" x-model="staffSearch" placeholder="Search staff name or ID..."
                               class="w-full h-9 px-3 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-themeDark text-xs font-semibold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
                        <div class="max-h-56 overflow-y-auto space-y-0.5">
                            <button type="button" @click="form.teacher_id = ''; form.view = 'summary'; openDropdown = null"
                                    :class="!form.teacher_id ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full px-3 py-2 rounded-xl text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">
                                All Staff (Summary Matrix)
                            </button>
                            <template x-for="st in filteredStaffOptions" :key="st.id">
                                <button type="button" @click="form.teacher_id = String(st.id); form.view = 'detail'; openDropdown = null"
                                        :class="String(form.teacher_id) === String(st.id) ? 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                        class="w-full px-3 py-2 rounded-xl text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/60 cursor-pointer">
                                    <div class="truncate" x-text="st.display_name"></div>
                                    <div class="text-[10px] font-mono text-gray-400" x-text="(st.employee_id || 'N/A') + (st.designation ? ' • ' + st.designation : '')"></div>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Second Row: Daily Today Shortcut OR Range Date Pickers + Presets + Sub-View Toggle + Apply/Reset -->
            <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pt-3 border-t border-gray-100 dark:border-white/[0.06]">
                <div x-show="form.mode === 'daily'" class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="form.date = today; applyFilters()"
                            class="h-9 px-3.5 rounded-xl border border-gray-200 dark:border-white/[0.1] bg-gray-50 dark:bg-themeDark text-[11px] font-black uppercase tracking-wider text-gray-700 dark:text-gray-200 hover:border-themeBlue cursor-pointer">
                        Today
                    </button>
                    <span class="text-xs font-semibold text-gray-500 dark:text-gray-400 ml-1">
                        Showing: <strong class="text-gray-800 dark:text-gray-100">{{ $report['period_label'] }}</strong>
                    </span>
                </div>

                <div x-show="form.mode === 'range'" x-cloak class="flex flex-wrap items-end gap-3 w-full lg:w-auto">
                    <!-- From Date Picker -->
                    <div class="relative w-full sm:flex-none sm:w-44" :class="openDropdown === 'cal_from' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'cal_from') { openDropdown = null; cal.monthMenu = false; }">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 ml-0.5">From Date</label>
                        <button type="button" @click="openCalendar('from_date')"
                                :class="openDropdown === 'cal_from' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="w-full h-10 px-2.5 sm:px-3 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between gap-1.5 text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                            <span class="whitespace-nowrap" x-text="formatDisplayDate(form.from_date)"></span>
                            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </button>
                        <div x-show="openDropdown === 'cal_from'" x-cloak x-transition
                             class="absolute left-0 z-50 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-3">
                            <div class="flex items-center justify-between gap-1 mb-2 pb-2 border-b border-gray-100 dark:border-white/[0.06]">
                                <div class="relative">
                                    <button type="button" @click="cal.monthMenu = !cal.monthMenu"
                                            class="text-xs font-black text-gray-800 dark:text-gray-200 uppercase tracking-wider flex items-center gap-1 hover:text-themeBlue cursor-pointer">
                                        <span x-text="monthNames[cal.month]"></span>
                                        <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="cal.monthMenu" x-cloak class="absolute left-0 z-50 mt-1 w-32 bg-white dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-lg py-1 max-h-48 overflow-y-auto">
                                        <template x-for="(mName, mIdx) in monthNames" :key="mName">
                                            <button type="button" @click="cal.month = mIdx; cal.monthMenu = false; buildCalendar()"
                                                    class="w-full text-left px-3 py-1.5 text-xs hover:bg-gray-50 dark:hover:bg-themeNavy font-semibold cursor-pointer"
                                                    :class="cal.month === mIdx ? 'text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'"
                                                    x-text="mName"></button>
                                        </template>
                                    </div>
                                </div>
                                <input type="number" x-model.number="cal.year" @input="buildCalendar()"
                                       class="w-16 h-7 text-xs font-mono font-black text-center bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-200 focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                <div class="flex items-center gap-0.5">
                                    <button type="button" @click="calPrevMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg cursor-pointer"><svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg></button>
                                    <button type="button" @click="calNextMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg cursor-pointer"><svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></button>
                                </div>
                            </div>
                            <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-1"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                            <div class="grid grid-cols-7 gap-1">
                                <template x-for="(cell, idx) in cal.days" :key="idx">
                                    <button type="button" @click="selectCalendarDay(cell.day)" :disabled="!cell.valid"
                                            class="h-7 w-7 text-[11px] font-mono font-bold rounded-lg flex items-center justify-center transition-all"
                                            :class="isSelectedCalendarDay(cell) ? 'bg-themeBlue text-white font-black shadow-sm cursor-pointer' : (cell.valid ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark cursor-pointer' : 'text-transparent cursor-default')">
                                        <span x-text="cell.day"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- To Date Picker -->
                    <div class="relative w-full sm:flex-none sm:w-44" :class="openDropdown === 'cal_to' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'cal_to') { openDropdown = null; cal.monthMenu = false; }">
                        <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 ml-0.5">To Date</label>
                        <button type="button" @click="openCalendar('to_date')"
                                :class="openDropdown === 'cal_to' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                class="w-full h-10 px-2.5 sm:px-3 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between gap-1.5 text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer">
                            <span class="whitespace-nowrap" x-text="formatDisplayDate(form.to_date)"></span>
                            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </button>
                        <div x-show="openDropdown === 'cal_to'" x-cloak x-transition
                             class="absolute left-0 z-50 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-3">
                            <div class="flex items-center justify-between gap-1 mb-2 pb-2 border-b border-gray-100 dark:border-white/[0.06]">
                                <div class="relative">
                                    <button type="button" @click="cal.monthMenu = !cal.monthMenu"
                                            class="text-xs font-black text-gray-800 dark:text-gray-200 uppercase tracking-wider flex items-center gap-1 hover:text-themeBlue cursor-pointer">
                                        <span x-text="monthNames[cal.month]"></span>
                                        <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="cal.monthMenu" x-cloak class="absolute left-0 z-50 mt-1 w-32 bg-white dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-lg py-1 max-h-48 overflow-y-auto">
                                        <template x-for="(mName, mIdx) in monthNames" :key="mName">
                                            <button type="button" @click="cal.month = mIdx; cal.monthMenu = false; buildCalendar()"
                                                    class="w-full text-left px-3 py-1.5 text-xs hover:bg-gray-50 dark:hover:bg-themeNavy font-semibold cursor-pointer"
                                                    :class="cal.month === mIdx ? 'text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'"
                                                    x-text="mName"></button>
                                        </template>
                                    </div>
                                </div>
                                <input type="number" x-model.number="cal.year" @input="buildCalendar()"
                                       class="w-16 h-7 text-xs font-mono font-black text-center bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg text-gray-800 dark:text-gray-200 focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                <div class="flex items-center gap-0.5">
                                    <button type="button" @click="calPrevMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg cursor-pointer"><svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg></button>
                                    <button type="button" @click="calNextMonth()" class="p-1 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg cursor-pointer"><svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></button>
                                </div>
                            </div>
                            <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-1"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                            <div class="grid grid-cols-7 gap-1">
                                <template x-for="(cell, idx) in cal.days" :key="idx">
                                    <button type="button" @click="selectCalendarDay(cell.day)" :disabled="!cell.valid"
                                            class="h-7 w-7 text-[11px] font-mono font-bold rounded-lg flex items-center justify-center transition-all"
                                            :class="isSelectedCalendarDay(cell) ? 'bg-themeBlue text-white font-black shadow-sm cursor-pointer' : (cell.valid ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark cursor-pointer' : 'text-transparent cursor-default')">
                                        <span x-text="cell.day"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Range Presets -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" @click="applyPreset('this_month')"
                                :class="form.preset === 'this_month' ? 'bg-themeBlue text-white border-themeBlue' : 'bg-gray-50 dark:bg-themeDark text-gray-600 dark:text-gray-300 border-gray-200 dark:border-white/[0.1]'"
                                class="h-10 px-3 rounded-xl border text-[10px] font-black uppercase tracking-wider cursor-pointer">This Month</button>
                        <button type="button" @click="applyPreset('last_month')"
                                :class="form.preset === 'last_month' ? 'bg-themeBlue text-white border-themeBlue' : 'bg-gray-50 dark:bg-themeDark text-gray-600 dark:text-gray-300 border-gray-200 dark:border-white/[0.1]'"
                                class="h-10 px-3 rounded-xl border text-[10px] font-black uppercase tracking-wider cursor-pointer">Last Month</button>
                    </div>

                    <!-- Sub-view Toggle -->
                    <div class="inline-flex flex-wrap max-w-full p-1 rounded-xl bg-gray-100 dark:bg-themeDark border border-gray-200/70 dark:border-white/[0.06]">
                        <button type="button" @click="form.view = 'summary'; applyFilters()"
                                :class="form.view === 'summary' ? 'bg-white dark:bg-themeNavy text-themeBlue shadow-sm' : 'text-gray-500 dark:text-gray-400'"
                                class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-wider cursor-pointer">Staff Summary</button>
                        <button type="button" @click="form.view = 'detail'; applyFilters()"
                                :class="form.view === 'detail' ? 'bg-white dark:bg-themeNavy text-themeBlue shadow-sm' : 'text-gray-500 dark:text-gray-400'"
                                class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-wider cursor-pointer">Detailed Logs</button>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="resetFilters()"
                            class="h-10 px-4 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeDark text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer">
                        Reset
                    </button>
                    <button type="submit"
                            class="h-10 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg transition-all cursor-pointer">
                        Apply Filters
                    </button>
                </div>
            </div>
        </form>
    </div>

    @if(!empty($report['detail_truncated']))
    <div class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 px-4 py-3 text-xs font-bold text-amber-800 dark:text-amber-200">
        Displaying first {{ count($report['detail_rows']) }} of {{ $report['detail_total'] }} chronological records. Filter by a specific staff member or narrower date window to see all rows.
    </div>
    @endif

    <!-- Data Table Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            @if($mode === 'daily')
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50/70 dark:bg-themeDark/60 border-b border-gray-100 dark:border-white/[0.08]">
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center w-14">SL</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em]">Staff Profile</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Schedule (In–Out)</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Check-In</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Check-Out</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Duration</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Status</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right">Remarks</th>
                    </tr>
                </thead>
                <tbody x-show="!hasLiveDailyData" class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                    @forelse($report['rows'] as $idx => $row)
                    @php
                        $statusClasses = match ($row['status']) {
                            'Present'     => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
                            'Late'        => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
                            'Absent'      => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
                            'Pending'     => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
                            default       => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/[0.06] dark:text-gray-300 dark:border-white/[0.1]',
                        };
                        $schedClasses = match ($row['schedule']['source']) {
                            'custom'  => 'bg-sky-50 text-themeBlue border-themeBlue/25 dark:bg-themeBlue/15 dark:text-sky-300',
                            'shift'   => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
                            default   => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/[0.06] dark:text-gray-300 dark:border-white/[0.1]',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50/70 dark:hover:bg-themeDark/40 transition-colors">
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-gray-500 dark:text-gray-400">{{ $idx + 1 }}</td>
                        <td class="py-3.5 px-4">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl overflow-hidden bg-sky-50 dark:bg-themeBlue/20 border border-gray-100 dark:border-white/[0.08] flex items-center justify-center shrink-0">
                                    @if($row['photo'])
                                        <img src="/storage/{{ ltrim($row['photo'], '/') }}" alt="{{ $row['display_name'] }}" class="w-full h-full object-cover">
                                    @else
                                        <span class="text-xs font-black text-themeBlue dark:text-sky-300">{{ $row['initials'] }}</span>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-sm font-bold text-gray-900 dark:text-white truncate">{{ $row['display_name'] }}</span>
                                        @if(!$row['has_login'])
                                            <span class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-white/[0.08] text-gray-500 dark:text-gray-300 text-[9px] font-black uppercase tracking-wider">No Login</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">
                                        <span class="font-mono">ID: {{ $row['employee_id'] ?: 'N/A' }}</span>
                                        @if($row['designation'])<span>•</span><span>{{ $row['designation'] }}</span>@endif
                                        @if($row['department'])<span>•</span><span>{{ $row['department'] }}</span>@endif
                                        @if($row['biometric_id'])<span>•</span><span class="font-mono text-themeBlue dark:text-sky-400">Bio: {{ $row['biometric_id'] }}</span>@endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-800 dark:text-gray-100">{{ $row['schedule']['display_range'] }}</div>
                            <span class="mt-1 inline-block px-2 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider {{ $schedClasses }}">
                                {{ $row['schedule']['source_label'] }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-900 dark:text-white">{{ $row['check_in_display'] }}</div>
                            @if($row['late_label'])
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[9px] font-black">{{ $row['late_label'] }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-900 dark:text-white">{{ $row['check_out_display'] }}</div>
                            @if($row['missing_out'])
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 text-[9px] font-black">Missing Out</span>
                            @elseif($row['early_out_label'])
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[9px] font-black">{{ $row['early_out_label'] }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center font-mono text-xs font-bold text-gray-700 dark:text-gray-200 whitespace-nowrap">{{ $row['duration_display'] }}</td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <span class="px-3 py-1 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $statusClasses }}">{{ $row['status'] }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-right text-xs font-semibold text-gray-500 dark:text-gray-400">{{ $row['remarks'] ?: '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-12 text-center text-sm font-bold text-gray-400 dark:text-gray-500 uppercase tracking-widest">
                            No staff attendance records match the current filters for {{ $report['period_label'] }}.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
                <tbody x-show="hasLiveDailyData" x-cloak class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                    <template x-for="(row, idx) in liveRows" :key="row.teacher_id">
                        <tr class="hover:bg-gray-50/70 dark:hover:bg-themeDark/40 transition-colors">
                            <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-gray-500 dark:text-gray-400" x-text="idx + 1"></td>
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 rounded-xl overflow-hidden bg-sky-50 dark:bg-themeBlue/20 border border-gray-100 dark:border-white/[0.08] flex items-center justify-center shrink-0">
                                        <img x-show="row.photo" :src="row.photo ? ('/storage/' + String(row.photo).replace(/^\/+/, '')) : ''" :alt="row.display_name || ''" class="w-full h-full object-cover">
                                        <span x-show="!row.photo" class="text-xs font-black text-themeBlue dark:text-sky-300" x-text="row.initials || 'ST'"></span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-sm font-bold text-gray-900 dark:text-white truncate" x-text="row.display_name"></span>
                                            <span x-show="!row.has_login" class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-white/[0.08] text-gray-500 dark:text-gray-300 text-[9px] font-black uppercase tracking-wider">No Login</span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">
                                            <span class="font-mono" x-text="'ID: ' + (row.employee_id || 'N/A')"></span>
                                            <span x-show="row.designation" x-text="'• ' + row.designation"></span>
                                            <span x-show="row.department" x-text="'• ' + row.department"></span>
                                            <span x-show="row.biometric_id" class="font-mono text-themeBlue dark:text-sky-400" x-text="'• Bio: ' + row.biometric_id"></span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <div class="text-xs font-mono font-bold text-gray-800 dark:text-gray-100" x-text="row.schedule ? row.schedule.display_range : 'Not Set'"></div>
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider"
                                      :class="scheduleBadgeClass(row.schedule ? row.schedule.source : 'default')"
                                      x-text="row.schedule ? row.schedule.source_label : 'Default'"></span>
                            </td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <div class="text-xs font-mono font-bold text-gray-900 dark:text-white" x-text="row.check_in_display || '—'"></div>
                                <span x-show="row.late_label" class="mt-1 inline-block px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[9px] font-black" x-text="row.late_label"></span>
                            </td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <div class="text-xs font-mono font-bold text-gray-900 dark:text-white" x-text="row.check_out_display || '—'"></div>
                                <span x-show="row.missing_out" class="mt-1 inline-block px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 text-[9px] font-black">Missing Out</span>
                                <span x-show="!row.missing_out && row.early_out_label" class="mt-1 inline-block px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[9px] font-black" x-text="row.early_out_label"></span>
                            </td>
                            <td class="py-3.5 px-4 text-center font-mono text-xs font-bold text-gray-700 dark:text-gray-200 whitespace-nowrap" x-text="row.duration_display || '—'"></td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <span class="px-3 py-1 rounded-full border text-[10px] font-black uppercase tracking-wider"
                                      :class="statusBadgeClass(row.status)"
                                      x-text="row.status"></span>
                            </td>
                            <td class="py-3.5 px-4 text-right text-xs font-semibold text-gray-500 dark:text-gray-400" x-text="row.remarks || '—'"></td>
                        </tr>
                    </template>
                    <tr x-show="liveRows.length === 0">
                        <td colspan="8" class="py-12 text-center text-sm font-bold text-gray-400 dark:text-gray-500 uppercase tracking-widest"
                            x-text="'No staff attendance records match the current filters for ' + (livePeriodLabel || 'today') + '.'"></td>
                    </tr>
                </tbody>
            </table>
            @elseif($view === 'summary')
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50/70 dark:bg-themeDark/60 border-b border-gray-100 dark:border-white/[0.08]">
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center w-14">SL</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em]">Staff Profile</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Schedule</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Logged Days</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Present</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Late</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Absent</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Pending</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Missing Out</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Total Hours</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Attendance %</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                    @forelse($report['summary_rows'] as $idx => $row)
                    <tr class="hover:bg-gray-50/70 dark:hover:bg-themeDark/40 transition-colors">
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-gray-500 dark:text-gray-400">{{ $idx + 1 }}</td>
                        <td class="py-3.5 px-4">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl overflow-hidden bg-sky-50 dark:bg-themeBlue/20 border border-gray-100 dark:border-white/[0.08] flex items-center justify-center shrink-0">
                                    @if($row['photo'])
                                        <img src="/storage/{{ ltrim($row['photo'], '/') }}" alt="{{ $row['display_name'] }}" class="w-full h-full object-cover">
                                    @else
                                        <span class="text-xs font-black text-themeBlue dark:text-sky-300">{{ $row['initials'] }}</span>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-sm font-bold text-gray-900 dark:text-white truncate">{{ $row['display_name'] }}</span>
                                        @if(!$row['has_login'])
                                            <span class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-white/[0.08] text-gray-500 dark:text-gray-300 text-[9px] font-black uppercase tracking-wider">No Login</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 font-mono">
                                        ID: {{ $row['employee_id'] ?: 'N/A' }}@if($row['designation']) • {{ $row['designation'] }}@endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-800 dark:text-gray-100">{{ $row['schedule']['display_range'] }}</div>
                            <span class="text-[9px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $row['schedule']['source_label'] }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-gray-800 dark:text-gray-100">{{ $row['logged_days'] }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-emerald-600 dark:text-emerald-400">{{ $row['present'] }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-amber-600 dark:text-amber-400">{{ $row['late'] }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-rose-600 dark:text-rose-400">{{ $row['absent'] }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-indigo-600 dark:text-indigo-400">{{ $row['pending'] }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-sky-600 dark:text-sky-400">{{ $row['missing_out'] }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-gray-700 dark:text-gray-200 whitespace-nowrap">{{ $row['total_hours_display'] }}</td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            @if($row['attendance_pct'] !== null)
                                <span class="px-2.5 py-1 rounded-full font-mono text-[11px] font-black {{ $row['attendance_pct'] >= 80 ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : ($row['attendance_pct'] >= 50 ? 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300') }}">
                                    {{ number_format((float) $row['attendance_pct'], 1) }}%
                                </span>
                            @else
                                <span class="text-xs font-mono text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                            <button type="button"
                                    @click="openStaffDetail({{ $row['teacher_id'] }})"
                                    class="px-3 py-1.5 rounded-xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/25 text-themeBlue dark:text-sky-300 text-[10px] font-black uppercase tracking-wider hover:bg-sky-100 dark:hover:bg-themeBlue/25 transition-colors cursor-pointer">
                                View Logs
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="12" class="py-12 text-center text-sm font-bold text-gray-400 dark:text-gray-500 uppercase tracking-widest">
                            No staff summary rows match the selected filters for {{ $report['period_label'] }}.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-5 py-3 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/30 text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                Attendance % Formula: <span class="font-mono font-bold text-gray-700 dark:text-gray-200">(Present + Late) / Logged Days &times; 100</span>
            </div>
            @else
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50/70 dark:bg-themeDark/60 border-b border-gray-100 dark:border-white/[0.08]">
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center w-14">SL</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Date</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em]">Staff Profile</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Schedule</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Check-In</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Check-Out</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Duration</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center">Status</th>
                        <th class="py-3.5 px-4 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right">Remarks</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                    @forelse($report['detail_rows'] as $idx => $row)
                    @php
                        $statusClasses = match ($row['status']) {
                            'Present' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
                            'Late'    => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
                            'Absent'  => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
                            'Pending' => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
                            default   => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/[0.06] dark:text-gray-300 dark:border-white/[0.1]',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50/70 dark:hover:bg-themeDark/40 transition-colors">
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-xs text-gray-500 dark:text-gray-400">{{ $idx + 1 }}</td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-900 dark:text-white">{{ $row['date_display'] }}</div>
                            <div class="text-[9px] font-black uppercase text-gray-400 dark:text-gray-500">{{ $row['day_name'] }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="text-sm font-bold text-gray-900 dark:text-white">{{ $row['display_name'] }}</div>
                            <div class="text-[10px] font-mono text-gray-500 dark:text-gray-400">ID: {{ $row['employee_id'] ?: 'N/A' }}@if($row['designation']) • {{ $row['designation'] }}@endif</div>
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-800 dark:text-gray-100">{{ $row['schedule']['display_range'] }}</div>
                            <span class="text-[9px] font-black uppercase text-gray-500 dark:text-gray-400">{{ $row['schedule']['source_label'] }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-900 dark:text-white">{{ $row['check_in_display'] }}</div>
                            @if($row['late_label'])
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[9px] font-black">{{ $row['late_label'] }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <div class="text-xs font-mono font-bold text-gray-900 dark:text-white">{{ $row['check_out_display'] }}</div>
                            @if($row['missing_out'])
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 text-[9px] font-black">Missing Out</span>
                            @elseif($row['early_out_label'])
                                <span class="mt-1 inline-block px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[9px] font-black">{{ $row['early_out_label'] }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center font-mono text-xs font-bold text-gray-700 dark:text-gray-200 whitespace-nowrap">{{ $row['duration_display'] }}</td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <span class="px-3 py-1 rounded-full border text-[10px] font-black uppercase tracking-wider {{ $statusClasses }}">{{ $row['status'] }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-right text-xs font-semibold text-gray-500 dark:text-gray-400">{{ $row['remarks'] ?: '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="py-12 text-center text-sm font-bold text-gray-400 dark:text-gray-500 uppercase tracking-widest">
                            No chronological attendance records found for {{ $report['period_label'] }}.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-5 py-3 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/30 text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                Showing all {{ count($report['detail_rows']) }} chronological record(s) (sorted <span class="font-mono font-bold text-gray-700 dark:text-gray-200">date ASC</span>, no 30-row pagination limit).
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function staffAttendancePage(config) {
    return {
        indexUrl: config.indexUrl,
        printUrl: config.printUrl,
        exportUrl: config.exportUrl,
        syncUrl: config.syncUrl,
        simulateUrl: config.simulateUrl,
        dailyDataUrl: config.dailyDataUrl,
        deviceStatusUrl: config.deviceStatusUrl,
        csrfToken: config.csrfToken,
        today: config.today,
        thisMonthFrom: config.thisMonthFrom,
        thisMonthTo: config.thisMonthTo,
        lastMonthFrom: config.lastMonthFrom,
        lastMonthTo: config.lastMonthTo,
        designations: Array.isArray(config.designations) ? config.designations : [],
        shifts: Array.isArray(config.shifts) ? config.shifts : [],
        staffList: Array.isArray(config.staffList) ? config.staffList : [],

        device: config.initialConnection || { label: 'Biometric Device', status: 'Checking', connected: false, ip: 'Status Unavailable', checked_at: '' },
        lastSyncedAt: config.initialLastSyncedAt || '',
        dailyKpi: config.initialKpi || {},
        liveRows: [],
        livePeriodLabel: '',
        hasLiveDailyData: false,
        refreshingDaily: false,
        dailyPollTimer: null,
        visibilityHandler: null,
        refreshingDevice: false,
        syncing: false,
        simulating: false,
        openDropdown: null,
        staffSearch: '',
        monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        shortMonths: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],

        statusOptions: [
            { value: '', label: 'All Statuses' },
            { value: 'logged', label: 'Logged Only' },
            { value: 'Present', label: 'Present' },
            { value: 'Late', label: 'Late' },
            { value: 'Absent', label: 'Absent' },
            { value: 'Pending', label: 'Pending' },
            { value: 'Missing Out', label: 'Missing Out' },
            { value: 'Not Punched', label: 'Not Punched' },
        ],

        form: {
            mode: config.filters.mode || 'daily',
            view: config.filters.view || 'daily',
            date: config.filters.date || config.today,
            from_date: config.filters.from_date || config.thisMonthFrom,
            to_date: config.filters.to_date || config.thisMonthTo,
            search: config.filters.search || '',
            status: config.filters.status || '',
            shift: config.filters.shift || '',
            designation: config.filters.designation || '',
            teacher_id: config.filters.teacher_id ? String(config.filters.teacher_id) : '',
            preset: config.filters.preset || 'this_month',
        },

        cal: {
            field: 'date',
            year: parseInt(String(config.filters.date || config.today).split('-')[0], 10) || 2026,
            month: Math.max(0, (parseInt(String(config.filters.date || config.today).split('-')[1], 10) || 1) - 1),
            monthMenu: false,
            days: [],
        },

        get selectedStatusLabel() {
            const match = this.statusOptions.find((o) => o.value === this.form.status);
            return match ? match.label : 'All Statuses';
        },

        get selectedShiftLabel() {
            if (!this.form.shift) return 'All Schedules';
            if (this.form.shift === 'custom') return 'Custom Override';
            if (this.form.shift === 'default') return 'Default Staff Shift';
            const match = this.shifts.find((s) => String(s.id) === String(this.form.shift));
            return match ? match.label : 'All Schedules';
        },

        get selectedStaffLabel() {
            if (!this.form.teacher_id) return 'All Staff (Summary)';
            const match = this.staffList.find((s) => String(s.id) === String(this.form.teacher_id));
            return match ? match.display_name : 'All Staff (Summary)';
        },

        get filteredStaffOptions() {
            const q = this.staffSearch.trim().toLowerCase();
            if (!q) return this.staffList;
            return this.staffList.filter((s) =>
                String(s.display_name || '').toLowerCase().includes(q)
                || String(s.employee_id || '').toLowerCase().includes(q)
                || String(s.biometric_id || '').toLowerCase().includes(q)
            );
        },

        init() {
            this.buildCalendar();
            this.startDailyAutoRefresh();
        },

        destroy() {
            if (this.dailyPollTimer) {
                clearInterval(this.dailyPollTimer);
                this.dailyPollTimer = null;
            }
            if (this.visibilityHandler) {
                document.removeEventListener('visibilitychange', this.visibilityHandler);
                this.visibilityHandler = null;
            }
        },

        startDailyAutoRefresh() {
            if (this.form.mode !== 'daily' || this.form.date !== this.today || !this.dailyDataUrl) {
                return;
            }

            if (this.dailyPollTimer) {
                clearInterval(this.dailyPollTimer);
            }

            this.dailyPollTimer = setInterval(() => {
                if (!document.hidden && this.form.mode === 'daily' && this.form.date === this.today) {
                    this.fetchDailyData();
                }
            }, 30000);

            this.visibilityHandler = () => {
                if (!document.hidden && this.form.mode === 'daily' && this.form.date === this.today) {
                    this.fetchDailyData();
                }
            };
            document.addEventListener('visibilitychange', this.visibilityHandler);
        },

        statusBadgeClass(status) {
            if (status === 'Present') {
                return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30';
            }
            if (status === 'Late') {
                return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30';
            }
            if (status === 'Absent') {
                return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30';
            }
            if (status === 'Pending') {
                return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30';
            }
            return 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/[0.06] dark:text-gray-300 dark:border-white/[0.1]';
        },

        scheduleBadgeClass(source) {
            if (source === 'custom') {
                return 'bg-sky-50 text-themeBlue border-themeBlue/25 dark:bg-themeBlue/15 dark:text-sky-300';
            }
            if (source === 'shift') {
                return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30';
            }
            return 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/[0.06] dark:text-gray-300 dark:border-white/[0.1]';
        },

        async fetchDailyData() {
            if (this.refreshingDaily || this.form.mode !== 'daily') {
                return;
            }
            this.refreshingDaily = true;
            try {
                const res = await fetch(this.buildUrl(this.dailyDataUrl, { mode: 'daily', date: this.form.date }), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) {
                    return;
                }
                const payload = await res.json();
                if (payload && payload.success) {
                    this.dailyKpi = payload.kpi || {};
                    this.liveRows = Array.isArray(payload.rows) ? payload.rows : [];
                    this.livePeriodLabel = payload.period_label || '';
                    if (payload.last_synced_at) {
                        this.lastSyncedAt = payload.last_synced_at;
                    }
                    this.hasLiveDailyData = true;
                }
            } catch (e) {
                // Silent failure on passive background poll; next interval retries cleanly
            } finally {
                this.refreshingDaily = false;
            }
        },

        parseYmd(val) {
            const parts = String(val || '').split('-');
            if (parts.length !== 3) return null;
            const y = parseInt(parts[0], 10);
            const m = parseInt(parts[1], 10);
            const d = parseInt(parts[2], 10);
            if (!y || !m || !d) return null;
            return { y, m, d };
        },

        formatDisplayDate(val) {
            const parsed = this.parseYmd(val);
            if (!parsed) return 'Select Date';
            return `${String(parsed.d).padStart(2, '0')} ${this.shortMonths[parsed.m - 1] || ''}, ${parsed.y}`;
        },

        openCalendar(field) {
            const target = field === 'date' ? 'cal_date' : (field === 'from_date' ? 'cal_from' : 'cal_to');
            if (this.openDropdown === target) {
                this.openDropdown = null;
                this.cal.monthMenu = false;
                return;
            }
            const parsed = this.parseYmd(this.form[field] || this.today);
            if (parsed) {
                this.cal.year = parsed.y;
                this.cal.month = parsed.m - 1;
            }
            this.cal.field = field;
            this.cal.monthMenu = false;
            this.buildCalendar();
            this.openDropdown = target;
        },

        buildCalendar() {
            const y = parseInt(this.cal.year, 10) || 2026;
            const m = Math.max(0, Math.min(11, parseInt(this.cal.month, 10) || 0));
            const firstDay = new Date(y, m, 1).getDay();
            const totalDays = new Date(y, m + 1, 0).getDate();
            const cells = [];
            for (let i = 0; i < firstDay; i++) {
                cells.push({ day: '', valid: false });
            }
            for (let d = 1; d <= totalDays; d++) {
                cells.push({ day: d, valid: true });
            }
            this.cal.days = cells;
        },

        calPrevMonth() {
            if (this.cal.month === 0) {
                this.cal.month = 11;
                this.cal.year = (parseInt(this.cal.year, 10) || 2026) - 1;
            } else {
                this.cal.month--;
            }
            this.buildCalendar();
        },

        calNextMonth() {
            if (this.cal.month === 11) {
                this.cal.month = 0;
                this.cal.year = (parseInt(this.cal.year, 10) || 2026) + 1;
            } else {
                this.cal.month++;
            }
            this.buildCalendar();
        },

        selectCalendarDay(day) {
            if (!day) return;
            const y = parseInt(this.cal.year, 10) || 2026;
            const m = String(this.cal.month + 1).padStart(2, '0');
            const d = String(day).padStart(2, '0');
            this.form[this.cal.field] = `${y}-${m}-${d}`;
            if (this.cal.field === 'from_date' || this.cal.field === 'to_date') {
                this.form.preset = 'custom';
            }
            this.openDropdown = null;
            this.cal.monthMenu = false;
            if (this.cal.field === 'date') {
                this.applyFilters();
            }
        },

        isSelectedCalendarDay(cell) {
            if (!cell.valid) return false;
            const parsed = this.parseYmd(this.form[this.cal.field]);
            if (!parsed) return false;
            return parsed.y === parseInt(this.cal.year, 10)
                && (parsed.m - 1) === this.cal.month
                && parsed.d === cell.day;
        },

        shiftDailyDate(deltaDays) {
            const parsed = this.parseYmd(this.form.date || this.today);
            if (!parsed) return;
            const dt = new Date(Date.UTC(parsed.y, parsed.m - 1, parsed.d));
            dt.setUTCDate(dt.getUTCDate() + deltaDays);
            const y = dt.getUTCFullYear();
            const m = String(dt.getUTCMonth() + 1).padStart(2, '0');
            const d = String(dt.getUTCDate()).padStart(2, '0');
            this.form.date = `${y}-${m}-${d}`;
            this.applyFilters();
        },

        switchMode(targetMode) {
            this.form.mode = targetMode;
            this.form.view = targetMode === 'daily' ? 'daily' : (this.form.teacher_id ? 'detail' : 'summary');
            if (targetMode === 'range' && !this.form.from_date) {
                this.form.from_date = this.thisMonthFrom;
                this.form.to_date = this.thisMonthTo;
                this.form.preset = 'this_month';
            }
            this.applyFilters();
        },

        applyPreset(presetName) {
            this.form.preset = presetName;
            if (presetName === 'this_month') {
                this.form.from_date = this.thisMonthFrom;
                this.form.to_date = this.thisMonthTo;
            } else if (presetName === 'last_month') {
                this.form.from_date = this.lastMonthFrom;
                this.form.to_date = this.lastMonthTo;
            }
            this.applyFilters();
        },

        openStaffDetail(teacherId) {
            this.form.mode = 'range';
            this.form.view = 'detail';
            this.form.teacher_id = String(teacherId);
            this.applyFilters();
        },

        buildUrl(baseUrl, extra = {}) {
            const params = new URLSearchParams();
            params.set('mode', this.form.mode);
            if (this.form.mode === 'daily') {
                params.set('date', this.form.date);
            } else {
                params.set('view', this.form.view || (this.form.teacher_id ? 'detail' : 'summary'));
                params.set('from_date', this.form.from_date);
                params.set('to_date', this.form.to_date);
                params.set('preset', this.form.preset || 'custom');
                if (this.form.teacher_id) params.set('teacher_id', this.form.teacher_id);
            }
            if (this.form.search.trim()) params.set('search', this.form.search.trim());
            if (this.form.status) params.set('status', this.form.status);
            if (this.form.shift) params.set('shift', this.form.shift);
            if (this.form.designation) params.set('designation', this.form.designation);
            Object.entries(extra).forEach(([k, v]) => {
                if (v !== null && v !== undefined && v !== '') params.set(k, v);
            });
            return `${baseUrl}?${params.toString()}`;
        },

        applyFilters() {
            window.location.href = this.buildUrl(this.indexUrl);
        },

        resetFilters() {
            this.form.search = '';
            this.form.status = '';
            this.form.shift = '';
            this.form.designation = '';
            this.form.teacher_id = '';
            if (this.form.mode === 'daily') {
                this.form.date = this.today;
            } else {
                this.form.from_date = this.thisMonthFrom;
                this.form.to_date = this.thisMonthTo;
                this.form.preset = 'this_month';
                this.form.view = 'summary';
            }
            this.applyFilters();
        },

        async refreshDeviceStatus() {
            this.refreshingDevice = true;
            try {
                const res = await fetch(this.deviceStatusUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const payload = await res.json();
                if (payload && payload.device) {
                    this.device = { ...payload.device, error: false };
                } else {
                    throw new Error('Invalid status response');
                }
            } catch (e) {
                this.device = {
                    ...this.device,
                    status: 'Check Failed',
                    connected: false,
                    ip: this.device?.ip || 'Status Unavailable',
                    error: true,
                };
            } finally {
                this.refreshingDevice = false;
            }
        },

        async triggerSync() {
            this.syncing = true;
            try {
                const res = await fetch(this.syncUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ date: this.form.date || this.today }),
                });
                const payload = await res.json();
                if (res.status === 409 && payload && payload.busy) {
                    showAlert(payload.message || 'Biometric device is busy. Please retry in a few seconds.', 'Device Busy');
                    return;
                }
                if (!res.ok || !payload.success) {
                    throw new Error(payload.message || 'Failed to sync biometric device.');
                }
                if (payload.last_synced_at) {
                    this.lastSyncedAt = payload.last_synced_at;
                }
                await showSuccess(payload.message || 'Attendance logs synced successfully.');
                if (this.form.mode === 'daily') {
                    await this.fetchDailyData();
                } else {
                    window.location.reload();
                }
            } catch (err) {
                showAlert(err.message || 'Failed to establish biometric socket handshake.', 'Biometric Machine Offline');
            } finally {
                this.syncing = false;
            }
        },

        async triggerSimulation() {
            this.simulating = true;
            try {
                const res = await fetch(this.simulateUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ date: this.form.date || this.today }),
                });
                const payload = await res.json();
                if (!res.ok || !payload.success) {
                    throw new Error(payload.message || 'Simulation is disabled or failed.');
                }
                await showSuccess(payload.message || 'Simulated staff check-in/out records generated.');
                window.location.reload();
            } catch (err) {
                showAlert(err.message || 'Failed to run biometric simulator.', 'Simulation Error');
            } finally {
                this.simulating = false;
            }
        },
    };
}
</script>
@endpush
