@extends('tyro-dashboard::layouts.admin')

@section('title', 'Website Contact Messages')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">Contact Messages</span>
@endsection

@include('pages.website.partials.ui-helpers')

@section('content')
@php
    $deptMeta = \App\Models\Website\WebContactMessage::DEPARTMENT_OPTIONS;
    $statusMeta = \App\Models\Website\WebContactMessage::STATUS_META;

    $statusOptions = collect($statusMeta)->map(static fn (array $meta, string $key): array => [
        'value' => $key,
        'label' => $meta['label'],
    ])->values()->all();

    $filterDeptLabel = $filters['department'] !== '' && isset($deptMeta[$filters['department']])
        ? $deptMeta[$filters['department']]['en']
        : 'All Departments';

    $filterStatusLabel = $filters['status'] !== '' && isset($statusMeta[$filters['status']])
        ? $statusMeta[$filters['status']]['label']
        : 'All Statuses';

    $messagePayloads = $messages->mapWithKeys(static fn (\App\Models\Website\WebContactMessage $m): array => [
        $m->id => [
            'id'                   => $m->id,
            'reference_id'         => $m->reference_id,
            'full_name'            => $m->full_name,
            'mobile'               => $m->mobile,
            'email'                => $m->email,
            'department'           => $m->department,
            'department_label'     => $m->department_label,
            'department_bn'        => $deptMeta[$m->department]['bn'] ?? $m->department_label,
            'preferred_visit_date' => $m->preferred_visit_date?->format('d M Y'),
            'message'              => $m->message,
            'status'               => $m->status,
            'status_label'         => $m->statusLabel(),
            'admin_notes'          => $m->admin_notes ?? '',
            'handled_by_name'      => $m->handler?->name,
            'handled_at_display'   => $m->handled_at?->format('d M Y, h:i A'),
            'submitted_at_display' => $m->created_at?->format('d M Y, h:i A') ?? '—',
            'status_update_url'    => route('website.contact_messages.update_status', $m),
        ],
    ])->all();
@endphp

<div x-data="webContactConsole({
        messages: @js($messagePayloads),
        statusOptions: @js($statusOptions),
        canManage: @js($canManage),
    })" class="w-full min-h-screen space-y-6">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                    <polyline points="22,6 12,13 2,6"/>
                </svg>
                <span>Website Contact Messages</span>
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Review and follow up on public inquiries submitted from the website Contact page (isolated <code class="text-xs font-mono">web_contact_messages</code> inbox).
            </p>
        </div>
    </div>

    @if(session('success'))
    <div class="rounded-2xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 p-4 text-xs font-bold text-emerald-700 dark:text-emerald-300 flex items-center gap-2.5">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 p-4 text-sm text-rose-700 dark:text-rose-300">
        <div class="text-xs font-black uppercase tracking-wider mb-1">Please fix the following errors:</div>
        <ul class="list-disc pl-5 space-y-0.5 text-xs font-semibold">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Total Messages</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1.5 font-mono">{{ number_format($stats['total']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">All inquiries</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">New / Unread</div>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1.5 font-mono">{{ number_format($stats['new']) }}</div>
                <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Awaiting response</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center text-amber-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">In Progress / Replied</div>
                <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1.5 font-mono">{{ number_format($stats['in_progress']) }}</div>
                <div class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 mt-0.5">Active follow-up</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 flex items-center justify-center text-indigo-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Resolved</div>
                <div class="text-2xl font-black text-themeGreen mt-1.5 font-mono">{{ number_format($stats['resolved']) }}</div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Completed inquiries</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Filter Card (ERP Custom Dropdowns — Zero Native Select) -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 relative z-20">
        <form method="GET" action="{{ route('website.contact_messages.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <!-- Search -->
            <div class="md:col-span-5">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Search Inquiry</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" name="search" value="{{ $filters['search'] }}"
                           placeholder="Reference ID, name, mobile, email, or message..."
                           class="w-full h-11 pl-10 pr-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                </div>
            </div>

            <!-- Department Custom Dropdown -->
            <div class="md:col-span-3" x-data="{ open: false, val: @js($filters['department']), label: @js($filterDeptLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Department</label>
                <input type="hidden" name="department" :value="val">
                <div class="relative">
                    <button type="button" @click="open = !open"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="label"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                        <button type="button" @click="val = ''; label = 'All Departments'; open = false"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="val === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span>All Departments</span>
                            <svg x-show="val === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        @foreach($deptMeta as $deptKey => $labels)
                            <button type="button" @click="val = @js($deptKey); label = @js($labels['en']); open = false"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                    :class="val === @js($deptKey) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                                <span class="truncate">{{ $labels['en'] }}</span>
                                <svg x-show="val === @js($deptKey)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Status Custom Dropdown -->
            <div class="md:col-span-2" x-data="{ open: false, val: @js($filters['status']), label: @js($filterStatusLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Status</label>
                <input type="hidden" name="status" :value="val">
                <div class="relative">
                    <button type="button" @click="open = !open"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="label"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                        <button type="button" @click="val = ''; label = 'All Statuses'; open = false"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="val === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span>All Statuses</span>
                            <svg x-show="val === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        @foreach($statusMeta as $sKey => $meta)
                            <button type="button" @click="val = @js($sKey); label = @js($meta['label']); open = false"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                    :class="val === @js($sKey) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                                <span>{{ $meta['label'] }}</span>
                                <svg x-show="val === @js($sKey)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Filter Actions -->
            <div class="md:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 h-11 px-4 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                    Filter
                </button>
                @if($filters['search'] !== '' || $filters['department'] !== '' || $filters['status'] !== '')
                <a href="{{ route('website.contact_messages.index') }}"
                   class="h-11 px-3.5 rounded-xl bg-gray-100 dark:bg-white/[0.06] hover:bg-gray-200 dark:hover:bg-white/[0.12] text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider inline-flex items-center justify-center transition-colors !no-underline">
                    Reset
                </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Messages Table Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto web-thin-scroll">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40 text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">
                        <th class="py-3.5 px-5">Reference &amp; Date</th>
                        <th class="py-3.5 px-4">Sender &amp; Contact</th>
                        <th class="py-3.5 px-4">Department</th>
                        <th class="py-3.5 px-4">Message Preview</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05] text-sm">
                    @forelse($messages as $msg)
                    @php
                        $badgeColor = $statusMeta[$msg->status]['color'] ?? 'slate';
                        $badgeClasses = match ($badgeColor) {
                            'amber'   => 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30',
                            'sky'     => 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-500/30',
                            'indigo'  => 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30',
                            'emerald' => 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30',
                            default   => 'bg-gray-100 dark:bg-white/10 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-white/10',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50/70 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="py-3.5 px-5 align-top whitespace-nowrap">
                            <div class="font-mono text-xs font-black text-themeBlue">{{ $msg->reference_id }}</div>
                            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">{{ $msg->created_at?->format('d M Y, h:i A') }}</div>
                            @if($msg->preferred_visit_date)
                                <span class="inline-flex mt-1 px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-500/15 text-[10px] font-bold text-amber-700 dark:text-amber-300">
                                    Visit: {{ $msg->preferred_visit_date->format('d M Y') }}
                                </span>
                            @endif
                        </td>

                        <td class="py-3.5 px-4 align-top">
                            <div class="font-bold text-gray-900 dark:text-white">{{ $msg->full_name }}</div>
                            <a href="tel:{{ $msg->mobile }}" class="inline-flex items-center gap-1 mt-0.5 text-xs font-mono font-bold text-themeGreen hover:underline !no-underline">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <span>{{ $msg->mobile }}</span>
                            </a>
                            @if($msg->email)
                                <div class="text-[11px] font-mono text-gray-500 dark:text-gray-400 truncate max-w-[200px]">{{ $msg->email }}</div>
                            @endif
                        </td>

                        <td class="py-3.5 px-4 align-top">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue text-xs font-bold">
                                {{ $msg->department_label }}
                            </span>
                        </td>

                        <td class="py-3.5 px-4 align-top max-w-xs">
                            <p class="text-xs font-medium text-gray-700 dark:text-gray-200 line-clamp-2 leading-relaxed">
                                {{ \Illuminate\Support\Str::limit($msg->message, 120) }}
                            </p>
                        </td>

                        <td class="py-3.5 px-4 align-top whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-black {{ $badgeClasses }}">
                                {{ $msg->statusLabel() }}
                            </span>
                            @if($msg->handler)
                                <div class="text-[10px] font-semibold text-gray-400 mt-1">
                                    By {{ $msg->handler->name }}
                                </div>
                            @endif
                        </td>

                        <td class="py-3.5 px-5 align-top text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-2">
                                <button type="button" @click="openMessage({{ $msg->id }})"
                                        class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-themeBlue/10 hover:bg-themeBlue text-themeBlue hover:text-white text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>{{ $canManage ? 'Open' : 'View' }}</span>
                                </button>

                                @if($canManage)
                                <form method="POST" action="{{ route('website.contact_messages.destroy', $msg) }}"
                                      onsubmit="return confirm('Delete contact message {{ $msg->reference_id }} permanently?');"
                                      class="inline-flex m-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Delete message"
                                            class="w-9 h-9 rounded-xl border border-rose-200/80 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 text-rose-500 hover:bg-rose-500 hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><polyline points="3 6 5 6 21 6"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-14 px-6 text-center">
                            <div class="w-14 h-14 rounded-2xl bg-gray-100 dark:bg-white/[0.06] text-gray-400 flex items-center justify-center mx-auto mb-3">
                                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                            </div>
                            <div class="text-sm font-black text-gray-700 dark:text-gray-200">No contact messages yet</div>
                            <p class="text-xs font-medium text-gray-400 mt-1">Inquiries sent from the public website Contact page will appear here automatically.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($messages->hasPages())
        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06]">
            {{ $messages->links() }}
        </div>
        @endif
    </div>

    <!-- Message Review Modal -->
    <template x-teleport="body">
        <div x-show="modalOpen" x-cloak
             @keydown.escape.window="closeModal()"
             class="fixed inset-0 z-[1050] flex items-center justify-center p-4 bg-gray-950/70 backdrop-blur-sm">
            <div @click.away="closeModal()"
                 id="contactMessageModalCard"
                 class="w-full max-w-2xl max-h-[90vh] bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-3xl shadow-2xl flex flex-col overflow-hidden">

                <!-- Fixed Header -->
                <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/80 dark:bg-themeDark/50 flex items-center justify-between gap-4 shrink-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-black px-2.5 py-0.5 rounded-lg bg-themeBlue/15 text-themeBlue" x-text="selected?.reference_id"></span>
                            <span class="text-[11px] font-bold text-gray-400" x-text="selected?.submitted_at_display"></span>
                        </div>
                        <h2 class="text-lg font-black text-gray-900 dark:text-white truncate mt-1" x-text="selected?.full_name || 'Contact Inquiry'"></h2>
                    </div>
                    <button type="button" @click="closeModal()"
                            class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-white/[0.06] hover:bg-gray-200 dark:hover:bg-white/[0.14] text-gray-500 dark:text-gray-300 flex items-center justify-center transition-colors cursor-pointer shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Form wraps Scrollable Body + Fixed Footer -->
                <form method="POST" :action="selected?.status_update_url || '#'" class="flex-1 min-h-0 flex flex-col">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" :value="reviewForm.status">

                    <div @scroll="statusDropdownOpen = false" class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-5 web-thin-scroll">
                        <!-- Sender Meta -->
                        <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/40 p-4 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Mobile</div>
                                <a :href="'tel:' + (selected?.mobile || '')" class="font-mono font-black text-themeGreen hover:underline !no-underline" x-text="selected?.mobile"></a>
                            </div>
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Email</div>
                                <template x-if="selected?.email">
                                    <a :href="'mailto:' + selected.email" class="font-mono font-bold text-themeBlue hover:underline !no-underline break-all" x-text="selected.email"></a>
                                </template>
                                <template x-if="!selected?.email">
                                    <span class="text-gray-400 font-semibold">—</span>
                                </template>
                            </div>
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Department</div>
                                <div class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.department_label"></div>
                            </div>
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Preferred Visit Date</div>
                                <div class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.preferred_visit_date || 'Not specified'"></div>
                            </div>
                        </div>

                        <!-- Full Message -->
                        <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] p-4 space-y-1.5">
                            <div class="text-[10px] font-black uppercase tracking-widest text-themeBlue">Full Inquiry Message</div>
                            <p class="text-sm font-medium text-gray-800 dark:text-gray-100 whitespace-pre-line leading-relaxed" x-text="selected?.message"></p>
                        </div>

                        <!-- Staff Follow-Up Controls -->
                        <div class="rounded-2xl border border-themeBlue/20 bg-sky-50/40 dark:bg-themeBlue/[0.06] p-4 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-[10px] font-black uppercase tracking-widest text-themeBlue">Staff Triage &amp; Follow-Up</div>
                                <div x-show="selected?.handled_by_name" class="text-[11px] font-semibold text-gray-500 dark:text-gray-400"
                                     x-text="'Updated by ' + (selected?.handled_by_name || '') + ' on ' + (selected?.handled_at_display || '')"></div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                                <div class="md:col-span-5">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Status</label>
                                    <button type="button"
                                            :disabled="!canManage"
                                            @click.stop="toggleStatusDropdown($event.currentTarget)"
                                            class="w-full h-11 px-3.5 bg-white dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left disabled:opacity-60 cursor-pointer">
                                        <span class="truncate" x-text="selectedStatusLabel()"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="statusDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>

                                <div class="md:col-span-7">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Internal Office Notes</label>
                                    <textarea name="admin_notes" x-model="reviewForm.admin_notes" rows="2" :readonly="!canManage"
                                              placeholder="Record call/reply summary or follow-up action..."
                                              class="w-full p-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-white dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Fixed Footer -->
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/80 dark:bg-themeDark/50 flex items-center justify-end gap-3 shrink-0">
                        <button type="button" @click="closeModal()"
                                class="h-11 px-5 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider hover:bg-gray-100 dark:hover:bg-white/[0.06] transition-colors cursor-pointer">
                            Close
                        </button>
                        @if($canManage)
                        <button type="submit"
                                class="h-11 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                            Save Update
                        </button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Viewport-Anchored Status Popover -->
    <template x-teleport="body">
        <div x-show="statusDropdownOpen" x-cloak
             @click.away="statusDropdownOpen = false"
             :style="`top: ${popoverPos.top}px; left: ${popoverPos.left}px; width: ${popoverPos.width}px;`"
             class="fixed z-[1200] bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.1] rounded-2xl shadow-2xl py-1.5 overflow-hidden">
            <template x-for="opt in statusOptions" :key="opt.value">
                <button type="button"
                        @click="reviewForm.status = opt.value; statusDropdownOpen = false"
                        class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                        :class="reviewForm.status === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                    <span x-text="opt.label"></span>
                    <svg x-show="reviewForm.status === opt.value" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </button>
            </template>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
function webContactConsole(config) {
    return {
        messages: config.messages || {},
        statusOptions: config.statusOptions || [],
        canManage: Boolean(config.canManage),
        modalOpen: false,
        selected: null,
        reviewForm: {
            status: 'new',
            admin_notes: '',
        },
        statusDropdownOpen: false,
        popoverPos: { top: 0, left: 0, width: 220 },

        openMessage(id) {
            const msg = this.messages[id];
            if (!msg) return;
            this.selected = msg;
            this.reviewForm.status = msg.status || 'new';
            this.reviewForm.admin_notes = msg.admin_notes || '';
            this.statusDropdownOpen = false;
            this.modalOpen = true;
            window.MACSWebsiteUI?.setBodyScrollLock(true);
        },

        closeModal() {
            this.statusDropdownOpen = false;
            this.modalOpen = false;
            window.MACSWebsiteUI?.setBodyScrollLock(false);
        },

        selectedStatusLabel() {
            const found = this.statusOptions.find((o) => o.value === this.reviewForm.status);
            return found ? found.label : this.reviewForm.status;
        },

        toggleStatusDropdown(triggerEl) {
            if (!this.canManage) return;
            if (this.statusDropdownOpen) {
                this.statusDropdownOpen = false;
                return;
            }
            this.popoverPos = window.MACSWebsiteUI.computePopoverPosition(
                triggerEl,
                'contactMessageModalCard',
                220,
                220,
                true
            );
            this.statusDropdownOpen = true;
        },
    };
}
</script>
@endpush
