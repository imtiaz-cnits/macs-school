@extends('tyro-dashboard::layouts.admin')

@section('title', 'User Activity Logs')

@section('breadcrumb')
<span>Administration</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">User Activity Logs</span>
@endsection

@section('content')
@php
    $userOptions = $users->map(static fn ($u) => [
        'value' => (string) $u->id,
        'label' => $u->name . ' (' . $u->email . ')',
    ])->values()->all();

    $moduleOptions = collect($modules)->map(static fn ($m) => [
        'value' => (string) $m,
        'label' => (string) $m,
    ])->values()->all();

    $eventOptions = collect($eventTypeOptions)
        ->filter(static fn ($opt) => ($opt['value'] ?? '') !== '')
        ->values()
        ->all();

    $exportUrl = route('admin.activity_logs.export', array_filter($filters, static fn ($v) => $v !== ''));
@endphp

<div x-data="activityLogsConsole({
        users: @js($userOptions),
        modules: @js($moduleOptions),
        eventOptions: @js($eventOptions),
        initialFilters: @js($filters),
        showUrlTemplate: @js(route('admin.activity_logs.show', ['id' => '__ID__'])),
    })" class="w-full space-y-6">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>User Activity Logs</span>
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Complete append-only audit trail of sign-ins, session expirations, RBAC updates, and data changes across MACS School.
            </p>
        </div>

        <div class="flex flex-wrap sm:flex-nowrap items-center gap-2.5 sm:gap-3 w-full sm:w-auto sm:shrink-0">
            <span class="inline-flex items-center gap-2 h-auto min-h-[38px] sm:h-11 px-3 sm:px-4 py-1.5 sm:py-0 rounded-xl bg-themeBlue/10 dark:bg-themeBlue/15 border border-themeBlue/20 text-[10px] font-black uppercase tracking-[0.12em] sm:tracking-[0.14em] text-themeBlue whitespace-normal sm:whitespace-nowrap max-w-full">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <span>Immutable Audit Trail &mdash; Super Admin Only</span>
            </span>

            <a href="{{ $exportUrl }}"
               class="inline-flex items-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.15em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all whitespace-nowrap shrink-0 active:scale-95 !no-underline">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV</span>
            </a>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Matching Events</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['total_events']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">Append-only ledger</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Auth &amp; Session Events</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['auth_events']) }}</div>
                <div class="text-[11px] font-semibold text-indigo-500 dark:text-indigo-400 mt-0.5">Sign-in, failures &amp; expiry</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 flex items-center justify-center text-indigo-500">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Data Creations &amp; Edits</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['data_mutations']) }}</div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Tracked old vs new diffs</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Deletes &amp; Reversals</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['deletes_and_reversals']) }}</div>
                <div class="text-[11px] font-semibold text-rose-500 dark:text-rose-400 mt-0.5">High-sensitivity alerts</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-rose-50 dark:bg-rose-500/15 flex items-center justify-center text-rose-500">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Filters Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm">
        <form method="GET" action="{{ route('admin.activity_logs.index') }}" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-4">
                <!-- Search -->
                <div class="xl:col-span-2">
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Search</label>
                    <input type="text"
                           name="search"
                           value="{{ $filters['search'] }}"
                           placeholder="Actor, email, description, subject, IP..."
                           class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeNavy text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all">
                </div>

                <!-- Actor Filter (Rule 7 Custom Dropdown) -->
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">User</label>
                    <input type="hidden" name="actor_user_id" :value="selectedUser">
                    <div class="relative" @click.away="userOpen = false">
                        <button type="button" @click="userOpen = !userOpen"
                                class="w-full h-10 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="selectedUserLabel"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="userOpen" x-cloak x-transition
                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                            <button type="button" @click="selectedUser = ''; userOpen = false"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors"
                                    :class="selectedUser === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Users</span>
                                <svg x-show="selectedUser === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <template x-for="opt in users" :key="opt.value">
                                <button type="button" @click="selectedUser = opt.value; userOpen = false"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors"
                                        :class="selectedUser === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span class="truncate pr-2" x-text="opt.label"></span>
                                    <svg x-show="selectedUser === opt.value" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Module Filter (Rule 7 Custom Dropdown) -->
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Module</label>
                    <input type="hidden" name="module" :value="selectedModule">
                    <div class="relative" @click.away="moduleOpen = false">
                        <button type="button" @click="moduleOpen = !moduleOpen"
                                class="w-full h-10 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="selectedModule || 'All Modules'"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="moduleOpen" x-cloak x-transition
                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                            <button type="button" @click="selectedModule = ''; moduleOpen = false"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors"
                                    :class="selectedModule === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Modules</span>
                                <svg x-show="selectedModule === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <template x-for="opt in modules" :key="opt.value">
                                <button type="button" @click="selectedModule = opt.value; moduleOpen = false"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors"
                                        :class="selectedModule === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="opt.label"></span>
                                    <svg x-show="selectedModule === opt.value" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Event Type Filter (Rule 7 Custom Dropdown) -->
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Event Type</label>
                    <input type="hidden" name="event_type" :value="selectedEvent">
                    <div class="relative" @click.away="eventOpen = false">
                        <button type="button" @click="eventOpen = !eventOpen"
                                class="w-full h-10 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="selectedEventLabel"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="eventOpen" x-cloak x-transition
                             class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                            <button type="button" @click="selectedEvent = ''; eventOpen = false"
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors"
                                    :class="selectedEvent === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Event Types</span>
                                <svg x-show="selectedEvent === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <template x-for="opt in eventOptions" :key="opt.value">
                                <button type="button" @click="selectedEvent = opt.value; eventOpen = false"
                                        class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors"
                                        :class="selectedEvent === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span class="truncate pr-2" x-text="opt.label"></span>
                                    <svg x-show="selectedEvent === opt.value" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Date From (Rule 10 Custom Date Picker) -->
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Date From</label>
                    <input type="hidden" name="date_from" :value="dateFrom">
                    <div class="relative" x-data="activityDatePicker(dateFrom)" @click.away="show = false" @date-selected="if($event.detail !== undefined) dateFrom = $event.detail">
                        <button type="button" @click="show = !show"
                                class="w-full h-10 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                            <span x-text="dateFrom || 'Any Date'" class="truncate"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </button>
                        <div x-show="show" x-cloak class="absolute z-50 right-0 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-2xl p-4">
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <div class="relative" @click.away="mOpen = false">
                                    <button type="button" @click="mOpen = !mOpen" class="px-2.5 py-1.5 rounded-lg bg-gray-50 dark:bg-themeDark border border-gray-150 dark:border-white/[0.08] text-xs font-black text-gray-800 dark:text-gray-200 flex items-center gap-1">
                                        <span x-text="months[month]"></span>
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="mOpen" x-cloak class="absolute z-50 left-0 mt-1 w-36 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-xl shadow-xl py-1 max-h-48 overflow-y-auto">
                                        <template x-for="(mName, mIdx) in months" :key="mIdx">
                                            <button type="button" @click="month = mIdx; mOpen = false; calculateDays()" class="w-full flex items-center justify-between px-3 py-1.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45" :class="month === mIdx ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                                <span x-text="mName"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                                <input type="number" x-model.number="year" @input="calculateDays()" class="w-20 h-8 px-2 text-center text-xs font-black rounded-lg border border-gray-150 dark:border-white/[0.08] bg-gray-50 dark:bg-themeDark text-gray-800 dark:text-gray-200 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                            </div>
                            <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-black text-gray-400 uppercase mb-1">
                                <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                            </div>
                            <div class="grid grid-cols-7 gap-1 text-center text-xs">
                                <template x-for="(blank, bi) in blankDays" :key="'dfb'+bi"><div></div></template>
                                <template x-for="day in daysInMonth" :key="day">
                                    <button type="button" @click="selectDay(day); $dispatch('date-selected', formatted)" class="h-8 w-8 rounded-lg font-bold transition-colors flex items-center justify-center" :class="isSelected(day) ? 'bg-themeBlue text-white font-black' : 'hover:bg-gray-100 dark:hover:bg-themeDark/50 text-gray-700 dark:text-gray-200'" x-text="day"></button>
                                </template>
                            </div>
                            <div class="mt-2 pt-2 border-t border-gray-100 dark:border-white/[0.06] flex justify-end">
                                <button type="button" @click="clear(); $dispatch('date-selected', '')" class="text-[10px] font-black uppercase tracking-wider text-rose-500 hover:underline">Clear Date</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Second Filter Row: Date To + Actions -->
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pt-1">
                <div class="w-full sm:w-56">
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Date To</label>
                    <input type="hidden" name="date_to" :value="dateTo">
                    <div class="relative" x-data="activityDatePicker(dateTo)" @click.away="show = false" @date-selected="if($event.detail !== undefined) dateTo = $event.detail">
                        <button type="button" @click="show = !show"
                                class="w-full h-10 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                            <span x-text="dateTo || 'Any Date'" class="truncate"></span>
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </button>
                        <div x-show="show" x-cloak class="absolute z-50 left-0 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-2xl p-4">
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <div class="relative" @click.away="mOpen = false">
                                    <button type="button" @click="mOpen = !mOpen" class="px-2.5 py-1.5 rounded-lg bg-gray-50 dark:bg-themeDark border border-gray-150 dark:border-white/[0.08] text-xs font-black text-gray-800 dark:text-gray-200 flex items-center gap-1">
                                        <span x-text="months[month]"></span>
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="mOpen" x-cloak class="absolute z-50 left-0 mt-1 w-36 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-xl shadow-xl py-1 max-h-48 overflow-y-auto">
                                        <template x-for="(mName, mIdx) in months" :key="mIdx">
                                            <button type="button" @click="month = mIdx; mOpen = false; calculateDays()" class="w-full flex items-center justify-between px-3 py-1.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45" :class="month === mIdx ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                                <span x-text="mName"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                                <input type="number" x-model.number="year" @input="calculateDays()" class="w-20 h-8 px-2 text-center text-xs font-black rounded-lg border border-gray-150 dark:border-white/[0.08] bg-gray-50 dark:bg-themeDark text-gray-800 dark:text-gray-200 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                            </div>
                            <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-black text-gray-400 uppercase mb-1">
                                <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                            </div>
                            <div class="grid grid-cols-7 gap-1 text-center text-xs">
                                <template x-for="(blank, bi) in blankDays" :key="'dtb'+bi"><div></div></template>
                                <template x-for="day in daysInMonth" :key="day">
                                    <button type="button" @click="selectDay(day); $dispatch('date-selected', formatted)" class="h-8 w-8 rounded-lg font-bold transition-colors flex items-center justify-center" :class="isSelected(day) ? 'bg-themeBlue text-white font-black' : 'hover:bg-gray-100 dark:hover:bg-themeDark/50 text-gray-700 dark:text-gray-200'" x-text="day"></button>
                                </template>
                            </div>
                            <div class="mt-2 pt-2 border-t border-gray-100 dark:border-white/[0.06] flex justify-end">
                                <button type="button" @click="clear(); $dispatch('date-selected', '')" class="text-[10px] font-black uppercase tracking-wider text-rose-500 hover:underline">Clear Date</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3 w-full sm:w-auto">
                    <a href="{{ route('admin.activity_logs.index') }}"
                       class="h-10 px-4 sm:px-5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark/60 dark:hover:bg-themeDark text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-[0.15em] inline-flex items-center justify-center transition-all !no-underline shrink-0">
                        Reset
                    </a>
                    <button type="submit"
                            class="flex-1 sm:flex-none h-10 px-5 sm:px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.15em] shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
                        Apply Filters
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Activity Logs Table (Rule 9 Standardized Borderless Layout) -->
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Audit Events Directory
            </h3>
            <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400 whitespace-nowrap">
                {{ number_format($logs->total()) }} event(s)
            </span>
        </div>

        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Timestamp</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Actor</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Event</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Module &amp; Subject</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Description</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">IP Address</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            @php
                                $etype = (string) $log->event_type;
                                $badgeClass = match (true) {
                                    $etype === 'auth.login' => 'bg-emerald-500/10 text-themeGreen border-themeGreen/25',
                                    in_array($etype, ['auth.login_failed', 'auth.lockout', 'auth.login_blocked_suspended', 'auth.session_suspended', 'model.deleted', 'action.payment_reversed', 'action.user_suspended'], true) => 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/25',
                                    in_array($etype, ['auth.logout', 'auth.session_expired'], true) => 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/25',
                                    in_array($etype, ['auth.impersonation_started', 'auth.impersonation_stopped'], true) => 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border-purple-500/25',
                                    $etype === 'model.created' => 'bg-sky-500/10 text-themeBlue border-themeBlue/25',
                                    $etype === 'model.updated' => 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border-indigo-500/25',
                                    default => 'bg-gray-500/10 text-gray-600 dark:text-gray-300 border-gray-500/20',
                                };
                                $changedList = is_array($log->changed_fields) ? $log->changed_fields : [];
                            @endphp
                            <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                                <td class="py-0 px-0 whitespace-nowrap">
                                    <div class="text-xs font-mono font-black text-gray-800 dark:text-gray-200">{{ $log->created_at?->format('d M Y') }}</div>
                                    <div class="text-[11px] font-mono font-semibold text-gray-500 dark:text-gray-400">{{ $log->created_at?->format('h:i:s A') }}</div>
                                </td>

                                <td class="py-0 px-0">
                                    <div class="text-sm font-bold text-gray-900 dark:text-gray-100">
                                        {{ $log->actor_name_snapshot ?: 'System' }}
                                    </div>
                                    @if($log->actor_email_snapshot)
                                        <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">{{ $log->actor_email_snapshot }}</div>
                                    @endif
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                        @if($log->actor_role_snapshot)
                                            <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-themeBlue/10 text-themeBlue">
                                                {{ $log->actor_role_snapshot }}
                                            </span>
                                        @endif
                                        @if($log->impersonator_user_id)
                                            <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25">
                                                Impersonated by {{ $log->impersonator?->name ?? ('User #' . $log->impersonator_user_id) }}
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                <td class="py-0 px-0 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg border text-[10px] font-black uppercase tracking-wider {{ $badgeClass }}">
                                        {{ $etype }}
                                    </span>
                                </td>

                                <td class="py-0 px-0">
                                    <div class="text-xs font-black uppercase tracking-wider text-themeBlue">{{ $log->module }}</div>
                                    @if($log->subject_label)
                                        <div class="text-xs font-bold text-gray-600 dark:text-gray-300 mt-0.5">{{ $log->subject_label }}</div>
                                    @endif
                                </td>

                                <td class="py-0 px-0 max-w-sm">
                                    <div class="text-sm font-bold text-gray-800 dark:text-gray-200 leading-snug">
                                        {{ $log->description }}
                                    </div>
                                    @if(!empty($changedList))
                                        <div class="flex flex-wrap gap-1 mt-1.5">
                                            @foreach(array_slice($changedList, 0, 4) as $cf)
                                                <span class="px-1.5 py-0.5 rounded-md bg-gray-100 dark:bg-themeDark text-[10px] font-mono font-bold text-gray-600 dark:text-gray-300">
                                                    {{ $cf }}
                                                </span>
                                            @endforeach
                                            @if(count($changedList) > 4)
                                                <span class="px-1.5 py-0.5 rounded-md bg-themeBlue/10 text-[10px] font-mono font-black text-themeBlue">
                                                    +{{ count($changedList) - 4 }} more
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                <td class="py-0 px-0 whitespace-nowrap">
                                    <span class="text-xs font-mono font-bold text-gray-600 dark:text-gray-400">
                                        {{ $log->ip_address ?: 'CLI / Internal' }}
                                    </span>
                                </td>

                                <td class="py-0 px-0 whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button"
                                                @click="inspectDiff({{ (int) $log->id }})"
                                                title="Inspect Diff"
                                                aria-label="Inspect Diff"
                                                class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 text-center text-xs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">
                                    No activity logs match your current filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MACS School Styled Pagination Footer -->
        @if($logs->hasPages())
            <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/25">
                {{ $logs->onEachSide(1)->links('partials.pagination') }}
            </div>
        @endif
    </div>

    <!-- Diff Inspection Modal (Rule 3 & Rule 8: z-[9999], rounded-3xl, backdrop-blur-md) -->
    <div x-show="diffModalOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-[9999] flex items-center justify-center bg-themeDark/50 backdrop-blur-md p-4"
         @keydown.escape.window="closeDiffModal()">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden"
             @click.away="closeDiffModal()">

            <!-- Modal Header -->
            <div class="px-6 py-5 border-b border-gray-100 dark:border-white/[0.08] flex items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-lg bg-themeBlue/10 text-themeBlue text-[10px] font-black uppercase tracking-widest"
                              x-text="activeLog ? activeLog.module : 'Audit'"></span>
                        <span class="px-2.5 py-0.5 rounded-lg bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 text-[10px] font-mono font-bold"
                              x-text="activeLog ? activeLog.event_type : ''"></span>
                    </div>
                    <h3 class="text-lg font-black text-gray-900 dark:text-white mt-1"
                        x-text="activeLog ? activeLog.description : 'Loading Activity Details...'"></h3>
                </div>
                <button type="button" @click="closeDiffModal()"
                        class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-themeDark/70 text-gray-500 hover:text-rose-500 flex items-center justify-center transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto space-y-5 flex-1">
                <!-- Skeleton Loader -->
                <template x-if="diffLoading">
                    <div class="animate-pulse space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div class="h-16 rounded-2xl bg-gray-200 dark:bg-gray-700/60"></div>
                            <div class="h-16 rounded-2xl bg-gray-200 dark:bg-gray-700/60"></div>
                            <div class="h-16 rounded-2xl bg-gray-200 dark:bg-gray-700/60"></div>
                        </div>
                        <div class="h-32 rounded-2xl bg-gray-200 dark:bg-gray-700/60"></div>
                    </div>
                </template>

                <template x-if="!diffLoading && activeLog">
                    <div class="space-y-5">
                        <!-- Metadata Grid -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div class="p-3.5 rounded-2xl bg-gray-50 dark:bg-themeDark/50 border border-gray-100 dark:border-white/[0.06]">
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Actor</div>
                                <div class="text-sm font-bold text-gray-900 dark:text-white mt-0.5" x-text="activeLog.actor_name"></div>
                                <div class="text-xs font-medium text-gray-500 dark:text-gray-400" x-text="activeLog.actor_email || 'System Process'"></div>
                                <template x-if="activeLog.actor_role">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-themeBlue mt-1" x-text="activeLog.actor_role"></div>
                                </template>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-gray-50 dark:bg-themeDark/50 border border-gray-100 dark:border-white/[0.06]">
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Timestamp &amp; Subject</div>
                                <div class="text-xs font-mono font-black text-gray-900 dark:text-white mt-0.5" x-text="activeLog.created_at_human || activeLog.created_at"></div>
                                <div class="text-xs font-bold text-gray-600 dark:text-gray-300 mt-1" x-text="activeLog.subject_label || 'N/A'"></div>
                                <template x-if="activeLog.impersonator_user_id">
                                    <div class="mt-1.5 inline-flex px-2 py-0.5 rounded-md bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-black uppercase">
                                        Impersonated by <span class="ml-1" x-text="activeLog.impersonator_name || ('User #' + activeLog.impersonator_user_id)"></span>
                                    </div>
                                </template>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-gray-50 dark:bg-themeDark/50 border border-gray-100 dark:border-white/[0.06]">
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Request Context</div>
                                <div class="text-xs font-mono font-bold text-gray-800 dark:text-gray-200 mt-0.5">
                                    <span x-text="activeLog.request_method || 'CLI'"></span>
                                    <span class="mx-1 text-gray-400">•</span>
                                    <span x-text="activeLog.ip_address || 'Internal'"></span>
                                </div>
                                <div class="text-[11px] font-mono text-gray-500 dark:text-gray-400 break-all mt-1" x-text="activeLog.request_url || 'Console / Internal Event'"></div>
                                <template x-if="activeLog.user_agent">
                                    <div class="text-[10px] text-gray-400 truncate mt-1" :title="activeLog.user_agent" x-text="activeLog.user_agent"></div>
                                </template>
                            </div>
                        </div>

                        <!-- Side-by-side Old vs New Comparison Table -->
                        <div>
                            <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-2">
                                Field-Level Comparison (Previous vs New)
                            </div>

                            <template x-if="activeLog.diff_rows && activeLog.diff_rows.length > 0">
                                <div class="overflow-x-auto rounded-2xl border border-gray-100 dark:border-white/[0.08]">
                                    <table class="w-full text-left border-collapse">
                                        <thead>
                                            <tr class="bg-gray-50 dark:bg-themeDark/60 border-b border-gray-200 dark:border-white/[0.08]">
                                                <th class="px-4 py-2.5 text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 w-1/4">Field</th>
                                                <th class="px-4 py-2.5 text-[10px] font-black uppercase tracking-widest text-rose-500 w-[37.5%]">Previous Value (Old)</th>
                                                <th class="px-4 py-2.5 text-[10px] font-black uppercase tracking-widest text-themeGreen w-[37.5%]">New Value</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-white/[0.06]">
                                            <template x-for="row in activeLog.diff_rows" :key="row.field">
                                                <tr :class="row.changed ? 'bg-sky-50/40 dark:bg-themeBlue/[0.05]' : ''">
                                                    <td class="px-4 py-2.5 align-top">
                                                        <span class="font-mono text-xs font-black text-gray-800 dark:text-gray-200" x-text="row.field"></span>
                                                    </td>
                                                    <td class="px-4 py-2.5 align-top">
                                                        <template x-if="row.old !== null">
                                                            <pre class="whitespace-pre-wrap break-words font-mono text-xs text-rose-700 dark:text-rose-300 bg-rose-50/70 dark:bg-rose-950/25 rounded-lg px-2.5 py-1.5 m-0" x-text="row.old"></pre>
                                                        </template>
                                                        <template x-if="row.old === null">
                                                            <span class="text-xs italic text-gray-400">—</span>
                                                        </template>
                                                    </td>
                                                    <td class="px-4 py-2.5 align-top">
                                                        <template x-if="row.new !== null">
                                                            <pre class="whitespace-pre-wrap break-words font-mono text-xs text-emerald-700 dark:text-emerald-300 bg-emerald-50/70 dark:bg-emerald-950/25 rounded-lg px-2.5 py-1.5 m-0" x-text="row.new"></pre>
                                                        </template>
                                                        <template x-if="row.new === null">
                                                            <span class="text-xs italic text-gray-400">—</span>
                                                        </template>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </template>

                            <template x-if="!activeLog.diff_rows || activeLog.diff_rows.length === 0">
                                <div class="rounded-2xl border border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/40 p-5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400">
                                    No field-level diff payload recorded for this event.
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.08] flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-widest text-gray-400">
                    Read-Only Immutable Record
                </span>
                <button type="button" @click="closeDiffModal()"
                        class="h-10 px-6 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark/70 dark:hover:bg-themeDark text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-[0.15em] transition-all cursor-pointer">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function activityDatePicker(initialValue) {
        const pad = (n) => String(n).padStart(2, '0');
        const today = new Date();
        let initYear = today.getFullYear();
        let initMonth = today.getMonth();

        if (initialValue && /^\d{4}-\d{2}-\d{2}$/.test(initialValue)) {
            const parts = initialValue.split('-').map(Number);
            initYear = parts[0];
            initMonth = parts[1] - 1;
        }

        return {
            show: false,
            mOpen: false,
            month: initMonth,
            year: initYear,
            formatted: initialValue || '',
            months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            blankDays: [],
            daysInMonth: [],
            init() {
                this.calculateDays();
            },
            calculateDays() {
                const y = parseInt(this.year, 10) || today.getFullYear();
                const firstDay = new Date(y, this.month, 1).getDay();
                const totalDays = new Date(y, this.month + 1, 0).getDate();
                this.blankDays = Array.from({ length: firstDay }, (_, i) => i);
                this.daysInMonth = Array.from({ length: totalDays }, (_, i) => i + 1);
            },
            selectDay(day) {
                const y = parseInt(this.year, 10) || today.getFullYear();
                this.formatted = `${y}-${pad(this.month + 1)}-${pad(day)}`;
                this.show = false;
            },
            clear() {
                this.formatted = '';
                this.show = false;
            },
            isSelected(day) {
                const y = parseInt(this.year, 10) || today.getFullYear();
                return this.formatted === `${y}-${pad(this.month + 1)}-${pad(day)}`;
            },
        };
    }

    function activityLogsConsole(config) {
        return {
            users: config.users || [],
            modules: config.modules || [],
            eventOptions: config.eventOptions || [],
            selectedUser: config.initialFilters?.actor_user_id || '',
            selectedModule: config.initialFilters?.module || '',
            selectedEvent: config.initialFilters?.event_type || '',
            dateFrom: config.initialFilters?.date_from || '',
            dateTo: config.initialFilters?.date_to || '',
            userOpen: false,
            moduleOpen: false,
            eventOpen: false,
            diffModalOpen: false,
            diffLoading: false,
            activeLog: null,

            get selectedUserLabel() {
                if (!this.selectedUser) return 'All Users';
                const found = this.users.find((u) => u.value === this.selectedUser);
                return found ? found.label : 'All Users';
            },

            get selectedEventLabel() {
                if (!this.selectedEvent) return 'All Event Types';
                const found = this.eventOptions.find((e) => e.value === this.selectedEvent);
                return found ? found.label : this.selectedEvent;
            },

            async inspectDiff(id) {
                this.diffModalOpen = true;
                this.diffLoading = true;
                this.activeLog = null;

                try {
                    const url = config.showUrlTemplate.replace('__ID__', String(id));
                    const res = await axios.get(url, { headers: { Accept: 'application/json' } });
                    this.activeLog = res.data.log || null;
                } catch (err) {
                    this.diffModalOpen = false;
                    const msg = err?.response?.data?.message || 'Unable to load activity log details.';
                    if (typeof showAlert === 'function') {
                        showAlert(msg, 'Inspection Error');
                    }
                } finally {
                    this.diffLoading = false;
                }
            },

            closeDiffModal() {
                this.diffModalOpen = false;
                this.activeLog = null;
            },
        };
    }
</script>
@endpush
