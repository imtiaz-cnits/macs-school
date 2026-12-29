@extends('tyro-dashboard::layouts.admin')

@section('title', 'Website Notices')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">Notices</span>
@endsection

@include('pages.website.partials.ui-helpers')

@section('content')
@php
    $categoryMeta = \App\Models\Website\WebNotice::CATEGORY_LABELS;
    $categoryOptions = collect($categoryMeta)->map(static fn (array $labels, string $key): array => [
        'value' => $key,
        'label' => $labels['en'] . ' (' . $labels['bn'] . ')',
    ])->values()->all();

    $statusOptions = [
        ['value' => 'draft',     'label' => 'Draft'],
        ['value' => 'published', 'label' => 'Published'],
        ['value' => 'archived',  'label' => 'Archived'],
    ];

    $filterCategoryLabel = $filters['category'] !== '' && isset($categoryMeta[$filters['category']])
        ? $categoryMeta[$filters['category']]['en'] . ' (' . $categoryMeta[$filters['category']]['bn'] . ')'
        : 'All Categories';

    $filterStatusLabel = match ($filters['status']) {
        'published' => 'Published',
        'draft'     => 'Draft',
        'archived'  => 'Archived',
        default     => 'All Statuses',
    };

    $noticePayloads = $notices->mapWithKeys(static fn (\App\Models\Website\WebNotice $n): array => [
        $n->id => [
            'id'                 => $n->id,
            'memo_no'            => $n->memo_no,
            'title_bn'           => $n->title_bn,
            'title_en'           => $n->title_en,
            'category'           => $n->category,
            'notice_date'        => $n->notice_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'issued_by_bn'       => $n->issued_by_bn,
            'issued_by_en'       => $n->issued_by_en,
            'target_audience_bn' => $n->target_audience_bn,
            'target_audience_en' => $n->target_audience_en,
            'summary_bn'         => $n->summary_bn,
            'summary_en'         => $n->summary_en,
            'details'            => is_array($n->details_json) && count($n->details_json) > 0
                ? array_values($n->details_json)
                : [['bn' => '', 'en' => '']],
            'is_pinned'          => (bool) $n->is_pinned,
            'is_urgent'          => (bool) $n->is_urgent,
            'status'             => $n->status,
            'attachment_name'    => $n->attachment_name,
            'attachment_size'    => $n->formattedFileSize(),
            'attachment_url'     => $n->attachment_path ? route('website.notices.attachment', $n) : null,
            'update_url'         => route('website.notices.update', $n),
        ],
    ])->all();
@endphp

<div x-data="webNoticesConsole({
        notices: @js($noticePayloads),
        categoryOptions: @js($categoryOptions),
        statusOptions: @js($statusOptions),
        storeUrl: @js(route('website.notices.store')),
        today: @js(now()->format('Y-m-d')),
    })" x-init="init()" class="w-full min-h-screen space-y-6">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2z"/>
                    <line x1="7" y1="9" x2="17" y2="9"/>
                    <line x1="7" y1="13" x2="17" y2="13"/>
                    <line x1="7" y1="17" x2="12" y2="17"/>
                </svg>
                <span>Website Notices</span>
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Publish bilingual notices &amp; official PDF circulars to the public MACS website (isolated <code class="text-xs font-mono">web_notices</code> storage).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0">
            @if($canRevalidate)
            <form method="POST" action="{{ route('website.revalidate') }}" class="inline-flex m-0">
                @csrf
                <input type="hidden" name="scope" value="notices">
                <button type="submit"
                        class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 hover:border-themeBlue text-gray-700 dark:text-gray-200 hover:text-themeBlue text-xs font-black uppercase tracking-[0.12em] shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span>Sync Website</span>
                </button>
            </form>
            @endif

            @if($canManage)
            <button type="button" @click="openCreate()"
                    class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                <span>New Notice</span>
            </button>
            @endif
        </div>
    </div>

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
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Total Notices</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1.5 font-mono">{{ number_format($stats['total']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">All statuses</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Published Live</div>
                <div class="text-2xl font-black text-themeGreen mt-1.5 font-mono">{{ number_format($stats['published']) }}</div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Visible on public site</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Drafts</div>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1.5 font-mono">{{ number_format($stats['draft']) }}</div>
                <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Hidden from public API</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center text-amber-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Live Urgent</div>
                <div class="text-2xl font-black text-rose-500 dark:text-rose-400 mt-1.5 font-mono">{{ number_format($stats['urgent']) }}</div>
                <div class="text-[11px] font-semibold text-rose-500 dark:text-rose-400 mt-0.5">Immediate cache expiry</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-rose-50 dark:bg-rose-500/15 flex items-center justify-center text-rose-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Filter Card (ERP Rule 7 Custom Dropdowns) -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 relative z-20">
        <form method="GET" action="{{ route('website.notices.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <!-- Search Input -->
            <div class="md:col-span-5">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Search</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" name="search" value="{{ $filters['search'] }}"
                           placeholder="Memo no, Bangla/English title or summary..."
                           class="w-full h-11 pl-10 pr-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                </div>
            </div>

            <!-- Category Custom Dropdown -->
            <div class="md:col-span-3" x-data="{ open: false, val: @js($filters['category']), label: @js($filterCategoryLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Category</label>
                <input type="hidden" name="category" :value="val">
                <div class="relative">
                    <button type="button" @click="open = !open"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="label"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                        <button type="button" @click="val = ''; label = 'All Categories'; open = false"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="val === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span>All Categories</span>
                            <svg x-show="val === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        @foreach($categoryMeta as $catKey => $labels)
                            @php $catDisplay = $labels['en'] . ' (' . $labels['bn'] . ')'; @endphp
                            <button type="button" @click="val = @js($catKey); label = @js($catDisplay); open = false"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                    :class="val === @js($catKey) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                                <span class="truncate">{{ $catDisplay }}</span>
                                <svg x-show="val === @js($catKey)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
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
                        @foreach(['' => 'All Statuses', 'published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived'] as $sKey => $sLbl)
                            <button type="button" @click="val = @js($sKey); label = @js($sLbl); open = false"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                    :class="val === @js($sKey) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                                <span>{{ $sLbl }}</span>
                                <svg x-show="val === @js($sKey)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Filter Actions -->
            <div class="md:col-span-2 flex items-center gap-1.5 sm:gap-2 min-w-0">
                <button type="submit"
                        class="flex-1 min-w-0 h-11 px-3 sm:px-4 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                    Filter
                </button>
                @if($filters['search'] !== '' || $filters['category'] !== '' || $filters['status'] !== '')
                <a href="{{ route('website.notices.index') }}" title="Reset Filters"
                   class="h-11 w-11 px-0 sm:w-auto sm:px-3.5 shrink-0 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark dark:hover:bg-gray-800 text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider inline-flex items-center justify-center transition-all !no-underline">
                    <svg class="w-4 h-4 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span class="hidden sm:inline">Reset</span>
                </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Notices Table Card (Rule 9 Standardized Borderless Layout) -->
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2z"/>
                    <line x1="7" y1="9" x2="17" y2="9"/>
                    <line x1="7" y1="13" x2="17" y2="13"/>
                </svg>
                <span>Notices Directory</span>
            </h3>
            <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400 whitespace-nowrap">
                {{ number_format($notices->total()) }} notice(s)
            </span>
        </div>

        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Notice &amp; Memo</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Category &amp; Date</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">PDF Attachment</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Status</th>
                            @if($canManage)
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($notices as $notice)
                        <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                            <td class="py-0 px-0 max-w-md">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="text-[11px] font-mono font-bold px-2 py-0.5 rounded-lg bg-gray-100 dark:bg-themeDark border border-gray-200/70 dark:border-white/[0.06] text-gray-700 dark:text-gray-200">
                                        {{ $notice->memo_no }}
                                    </span>
                                    @if($notice->is_pinned)
                                    <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/30">Pinned</span>
                                    @endif
                                    @if($notice->is_urgent)
                                    <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-500/30">Urgent</span>
                                    @endif
                                </div>
                                <div class="text-sm font-bold text-gray-900 dark:text-white leading-snug">{{ $notice->title_bn }}</div>
                                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5">{{ $notice->title_en }}</div>
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
                                @php $cat = $notice->categoryLabel(); @endphp
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-themeBlue/20">
                                    {{ $cat['en'] }} · {{ $cat['bn'] }}
                                </span>
                                <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-1.5 font-mono">
                                    {{ $notice->notice_date?->format('d M Y') }}
                                </div>
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
                                @if($notice->attachment_path)
                                <a href="{{ route('website.notices.attachment', $notice) }}" target="_blank" rel="noopener noreferrer"
                                   class="no-loader inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-sky-50/70 dark:bg-themeBlue/10 border border-themeBlue/20 text-xs font-bold text-themeBlue hover:bg-sky-100/70 dark:hover:bg-themeBlue/20 transition-colors !no-underline">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                    <span class="max-w-[150px] truncate">{{ $notice->attachment_name ?? 'PDF File' }}</span>
                                    @if($notice->formattedFileSize())
                                    <span class="text-[10px] font-mono text-gray-500 dark:text-gray-400">({{ $notice->formattedFileSize() }})</span>
                                    @endif
                                </a>
                                @else
                                <span class="text-xs font-semibold text-gray-400 dark:text-gray-500">No PDF</span>
                                @endif
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
                                @php
                                    $statusBadge = match ($notice->status) {
                                        'published' => ['cls' => 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border-themeGreen/25', 'dot' => 'bg-themeGreen'],
                                        'archived'  => ['cls' => 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 border-gray-200/80 dark:border-white/[0.08]', 'dot' => 'bg-gray-400'],
                                        default     => ['cls' => 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-500/30', 'dot' => 'bg-amber-500'],
                                    };
                                @endphp
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider border {{ $statusBadge['cls'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $statusBadge['dot'] }}"></span>
                                    {{ $notice->status }}
                                </span>
                                @if($notice->published_at)
                                <div class="text-[11px] font-medium text-gray-400 dark:text-gray-500 mt-1 font-mono">
                                    {{ $notice->published_at->format('d M Y, H:i') }}
                                </div>
                                @endif
                            </td>

                            @if($canManage)
                            <td class="py-0 px-0 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <form method="POST" action="{{ route('website.notices.toggle_status', $notice) }}" class="inline-flex m-0">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $notice->status === 'published' ? 'draft' : 'published' }}">
                                        <button type="submit"
                                                class="h-8 px-3 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all cursor-pointer {{ $notice->status === 'published' ? 'border-amber-200 dark:border-amber-500/30 bg-amber-50/70 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-500/20' : 'border-themeGreen/25 bg-emerald-50/70 dark:bg-themeGreen/10 text-themeGreen hover:bg-emerald-100 dark:hover:bg-themeGreen/20' }}">
                                            {{ $notice->status === 'published' ? 'Unpublish' : 'Publish' }}
                                        </button>
                                    </form>

                                    <button type="button" @click="openEdit({{ $notice->id }})"
                                            title="Edit Notice"
                                            class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>

                                    <form method="POST" action="{{ route('website.notices.destroy', $notice) }}" class="inline-flex m-0"
                                          @submit.prevent="if (await showDanger('Delete Notice', 'Delete notice ' + @js($notice->memo_no) + ' permanently? This action cannot be undone.')) $el.submit()">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                title="Delete Notice"
                                                class="action-btn text-red-600 hover:text-red-700 hover:border-red-500">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr>
                            <td colspan="{{ $canManage ? 5 : 4 }}" class="py-14 px-6 text-center">
                                <div class="text-xs font-black uppercase tracking-[0.2em] text-gray-400 dark:text-gray-500">No website notices found</div>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-1.5">Create your first bilingual notice to publish it via the isolated website API.</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($notices->hasPages())
        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/25">
            {{ $notices->onEachSide(1)->links('partials.pagination') }}
        </div>
        @endif
    </div>

    <!-- Create / Edit Notice Modal (ERP 3-Zone Flex Architecture + Viewport-Anchored Popovers) -->
    @if($canManage)
    <template x-teleport="body">
        <div>
            <div x-show="modalOpen"
                 x-cloak
                 @click="if (hasOpenPopover()) { closePopovers(); } else { closeModal(); }"
                 @resize.window="closePopovers()"
                 @keydown.escape.window="if (hasOpenPopover()) { closePopovers(); } else if (modalOpen) { closeModal(); }"
                 class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-themeDark/45 backdrop-blur-md overflow-hidden overscroll-contain"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">

                <div id="noticeModalCard"
                     @click.stop="if (hasOpenPopover()) closePopovers()"
                     class="relative w-full max-w-4xl max-h-[90vh] flex flex-col bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl overflow-hidden"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0">

                    <!-- Zone 1: Fixed Modal Header -->
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/30 flex items-center justify-between gap-4 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2z"/>
                                    <line x1="7" y1="9" x2="17" y2="9"/>
                                    <line x1="7" y1="13" x2="17" y2="13"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-black text-gray-900 dark:text-white tracking-tight truncate" x-text="isEditing ? 'Edit Website Notice' : 'Create Website Notice'"></h2>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">Bilingual (Bangla &amp; English) fields synced strictly to the public website.</p>
                            </div>
                        </div>
                        <button type="button" @click="closeModal()"
                                class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-themeDark text-gray-500 hover:text-gray-900 dark:hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Form wraps Scrollable Body + Fixed Footer -->
                    <form method="POST" :action="formAction" enctype="multipart/form-data" class="flex-1 min-h-0 flex flex-col">
                        @csrf
                        <template x-if="isEditing">
                            <input type="hidden" name="_method" value="PUT">
                        </template>
                        <input type="hidden" name="category" :value="form.category">
                        <input type="hidden" name="notice_date" :value="form.notice_date">
                        <input type="hidden" name="status" :value="form.status">
                        <input type="hidden" name="is_pinned" :value="form.is_pinned ? 1 : 0">
                        <input type="hidden" name="is_urgent" :value="form.is_urgent ? 1 : 0">

                        <!-- Zone 2: Scrollable Modal Body (Thin Scrollbar) -->
                        <div @scroll="closePopovers()" class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-5 web-thin-scroll">

                            <!-- Row 1: Memo, Category Dropdown, Custom Date Picker -->
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                                <div class="md:col-span-5">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Memo Number <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="memo_no" x-model="form.memo_no" required placeholder="MACS/ADMIN/2026/001"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>

                                <div class="md:col-span-4">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Category <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openSelectDropdown('category', $event.currentTarget)"
                                            :class="activeDropdown === 'category' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                        <span class="truncate" x-text="selectedCategoryLabel()"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="activeDropdown === 'category' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>

                                <div class="md:col-span-3">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Notice Date <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openDatePicker($event.currentTarget)"
                                            :class="datePickerOpen ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all cursor-pointer">
                                        <span class="truncate font-mono text-xs font-bold" x-text="formatDateDisplay(form.notice_date)"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Row 2: Titles -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Title (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="title_bn" x-model="form.title_bn" required placeholder="বাংলা শিরোনাম লিখুন..."
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Title (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="title_en" x-model="form.title_en" required placeholder="Enter English title..."
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                            </div>

                            <!-- Row 3: Issued By -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Issued By (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="issued_by_bn" x-model="form.issued_by_bn" required placeholder="অধ্যক্ষের কার্যালয়"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Issued By (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="issued_by_en" x-model="form.issued_by_en" required placeholder="Office of the Principal"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                            </div>

                            <!-- Row 4: Target Audience -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Target Audience (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="target_audience_bn" x-model="form.target_audience_bn" required placeholder="সকল শিক্ষার্থী ও অভিভাবক"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Target Audience (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="target_audience_en" x-model="form.target_audience_en" required placeholder="All Students & Guardians"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                            </div>

                            <!-- Row 5: Summaries -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Summary (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea name="summary_bn" x-model="form.summary_bn" rows="3" required placeholder="নোটিশের সংক্ষিপ্ত বিবরণ..."
                                              class="w-full p-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Summary (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea name="summary_en" x-model="form.summary_en" rows="3" required placeholder="Short English summary..."
                                              class="w-full p-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                </div>
                            </div>

                            <!-- Row 6: Dynamic Bullet Details (BN / EN pairs) -->
                            <div class="rounded-2xl border border-gray-200/80 dark:border-white/[0.08] bg-gray-50/40 dark:bg-themeDark/40 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div class="text-xs font-black uppercase tracking-wider text-gray-800 dark:text-gray-100">Detailed Points (Optional)</div>
                                        <div class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Rendered as bullet points inside the website notice details modal.</div>
                                    </div>
                                    <button type="button" @click="addDetailRow()"
                                            class="inline-flex items-center gap-1.5 h-8 px-3 rounded-xl bg-themeBlue/10 hover:bg-themeBlue/20 text-themeBlue text-[11px] font-black uppercase tracking-wider transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                        <span>Add Point</span>
                                    </button>
                                </div>

                                <div class="space-y-2">
                                    <template x-for="(row, idx) in form.details" :key="idx">
                                        <div class="grid grid-cols-1 md:grid-cols-11 gap-2 items-center">
                                            <input type="text" name="details_bn[]" x-model="row.bn" placeholder="বাংলা বিবরণ..."
                                                   class="md:col-span-5 h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-white dark:bg-themeNavy text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all">
                                            <input type="text" name="details_en[]" x-model="row.en" placeholder="English detail..."
                                                   class="md:col-span-5 h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-white dark:bg-themeNavy text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all">
                                            <button type="button" @click="removeDetailRow(idx)" title="Remove point"
                                                    class="md:col-span-1 h-10 rounded-xl border border-rose-200/80 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 text-rose-500 hover:bg-rose-100 dark:hover:bg-rose-500/20 flex items-center justify-center transition-colors cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Row 7: Styled File Upload, Status Custom Dropdown & Toggle Switches -->
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                                <!-- Styled PDF Upload -->
                                <div class="md:col-span-6 space-y-2.5">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 ml-0.5">
                                        PDF Attachment (Optional, Max 10 MB)
                                    </label>
                                    <label class="flex items-center justify-between gap-3 px-4 py-3 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-700 hover:border-themeBlue dark:hover:border-themeBlue bg-gray-50/50 dark:bg-themeDark transition-all cursor-pointer group">
                                        <input type="file" id="noticeAttachmentFileInput" name="attachment" accept="application/pdf,.pdf" @change="onAttachmentChange($event)" class="sr-only">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div class="w-9 h-9 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center shrink-0">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="text-xs font-bold text-gray-800 dark:text-gray-100 truncate"
                                                     x-text="pickedAttachmentName || 'Choose PDF circular file...'"></div>
                                                <div class="text-[11px] font-medium text-gray-400"
                                                     x-text="pickedAttachmentSize ? ('Selected · ' + pickedAttachmentSize) : 'PDF only · Up to 10 MB'"></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <template x-if="pickedAttachmentName">
                                                <button type="button" @click.prevent.stop="clearPickedAttachment()"
                                                        class="px-2 py-1 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 text-[10px] font-black uppercase tracking-wider hover:bg-rose-100 cursor-pointer">
                                                    Clear
                                                </button>
                                            </template>
                                            <span class="px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue text-[10px] font-black uppercase tracking-wider group-hover:bg-themeBlue group-hover:text-white transition-colors">
                                                Browse
                                            </span>
                                        </div>
                                    </label>

                                    <template x-if="isEditing && form.attachment_name">
                                        <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-gray-50 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] text-xs">
                                            <a :href="form.attachment_url" target="_blank" rel="noopener noreferrer" class="no-loader inline-flex items-center gap-2 text-themeBlue font-bold truncate !no-underline hover:underline">
                                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                                <span class="truncate" x-text="form.attachment_name"></span>
                                            </a>
                                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border cursor-pointer shrink-0 transition-colors"
                                                   :class="form.remove_attachment ? 'bg-rose-500/15 border-rose-500/30 text-rose-600 dark:text-rose-400' : 'bg-white dark:bg-themeNavy border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400'">
                                                <input type="checkbox" name="remove_attachment" value="1" x-model="form.remove_attachment" class="sr-only">
                                                <span class="text-[10px] font-black uppercase tracking-wider" x-text="form.remove_attachment ? 'Will Remove' : 'Remove'"></span>
                                            </label>
                                        </div>
                                    </template>
                                </div>

                                <!-- Status Custom Dropdown -->
                                <div class="md:col-span-3">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Status <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openSelectDropdown('status', $event.currentTarget)"
                                            :class="activeDropdown === 'status' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                        <span class="truncate" x-text="selectedStatusLabel()"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="activeDropdown === 'status' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>

                                <!-- Styled ERP Toggle Switches (Pin & Urgent) -->
                                <div class="md:col-span-3 space-y-2">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Visibility Flags
                                    </label>
                                    <button type="button" @click="form.is_pinned = !form.is_pinned"
                                            class="w-full h-10 px-3 rounded-xl border-2 flex items-center justify-between text-xs font-bold transition-all cursor-pointer"
                                            :class="form.is_pinned ? 'bg-amber-50 dark:bg-amber-500/15 border-amber-300 dark:border-amber-500/40 text-amber-700 dark:text-amber-300' : 'bg-gray-50/50 dark:bg-themeDark border-gray-100 dark:border-gray-800 text-gray-600 dark:text-gray-300'">
                                        <span>Pin to Top</span>
                                        <span class="w-8 h-4 rounded-full relative transition-colors shrink-0" :class="form.is_pinned ? 'bg-amber-500' : 'bg-gray-300 dark:bg-gray-700'">
                                            <span class="absolute top-0.5 w-3 h-3 rounded-full bg-white shadow transition-all" :class="form.is_pinned ? 'left-4' : 'left-0.5'"></span>
                                        </span>
                                    </button>

                                    <button type="button" @click="form.is_urgent = !form.is_urgent"
                                            class="w-full h-10 px-3 rounded-xl border-2 flex items-center justify-between text-xs font-bold transition-all cursor-pointer"
                                            :class="form.is_urgent ? 'bg-rose-50 dark:bg-rose-500/15 border-rose-300 dark:border-rose-500/40 text-rose-600 dark:text-rose-400' : 'bg-gray-50/50 dark:bg-themeDark border-gray-100 dark:border-gray-800 text-gray-600 dark:text-gray-300'">
                                        <span class="truncate pr-1">Urgent Sync</span>
                                        <span class="w-8 h-4 rounded-full relative transition-colors shrink-0" :class="form.is_urgent ? 'bg-rose-500' : 'bg-gray-300 dark:bg-gray-700'">
                                            <span class="absolute top-0.5 w-3 h-3 rounded-full bg-white shadow transition-all" :class="form.is_urgent ? 'left-4' : 'left-0.5'"></span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Zone 3: Fixed Modal Footer (Never Clipped) -->
                        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/40 flex items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="closeModal()"
                                    class="h-11 px-5 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-[0.14em] hover:border-gray-400 transition-all cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.16em] shadow-sm hover:shadow-md hover:-translate-y-0.5 active:scale-95 transition-all cursor-pointer"
                                    x-text="isEditing ? 'Update Notice' : 'Save Notice'">
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Viewport-Anchored Floating Select Dropdown (Category / Status) -->
            <template x-if="modalOpen && activeDropdown !== null">
                <div id="noticeFloatingSelect"
                     @click.stop
                     :style="{ top: popoverTop + 'px', left: popoverLeft + 'px', width: popoverWidth + 'px' }"
                     class="fixed z-[10000] bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl py-1 max-h-60 overflow-y-auto overscroll-contain web-thin-scroll">
                    <template x-for="opt in activeDropdownOptions()" :key="opt.value">
                        <button type="button" @click="selectDropdownOption(opt.value)"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="form[activeDropdown] === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span class="truncate" x-text="opt.label"></span>
                            <svg x-show="form[activeDropdown] === opt.value" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    </template>
                </div>
            </template>

            <!-- Viewport-Anchored Floating Calendar Date Picker (Notice Date) -->
            <template x-if="modalOpen && datePickerOpen">
                <div id="noticeFloatingDatePicker"
                     @click.stop
                     :style="{ top: popoverTop + 'px', left: popoverLeft + 'px' }"
                     class="fixed z-[10000] w-72 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-3.5">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <button type="button" @click="shiftCalMonth(-1)" class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-themeDark text-gray-500 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                        </button>
                        <div class="flex items-center gap-1.5 relative">
                            <button type="button" @click.stop="calMonthOpen = !calMonthOpen" class="px-2.5 py-1 rounded-lg bg-gray-50 dark:bg-themeDark text-xs font-black text-gray-800 dark:text-gray-100 hover:text-themeBlue cursor-pointer">
                                <span x-text="monthNames[calMonth]"></span>
                            </button>
                            <div x-show="calMonthOpen" @click.away="calMonthOpen = false" class="absolute left-0 top-8 z-50 w-36 max-h-48 overflow-y-auto web-thin-scroll bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-xl py-1">
                                <template x-for="(mName, mIdx) in monthNames" :key="mIdx">
                                    <button type="button" @click="calMonth = mIdx; calMonthOpen = false"
                                            class="w-full text-left px-3 py-1.5 text-xs font-semibold hover:bg-gray-50 dark:hover:bg-themeDark/50 cursor-pointer"
                                            :class="calMonth === mIdx ? 'text-themeBlue font-black bg-indigo-50 dark:bg-themeBlue/10' : 'text-gray-700 dark:text-gray-200'"
                                            x-text="mName"></button>
                                </template>
                            </div>
                            <input type="number" x-model.number="calYear" min="2020" max="2099"
                                   class="w-16 px-2 py-1 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-themeDark text-xs font-mono font-black text-center text-gray-800 dark:text-gray-100 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                        </div>
                        <button type="button" @click="shiftCalMonth(1)" class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-themeDark text-gray-500 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                    <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-black text-gray-400 uppercase mb-1">
                        <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                    </div>
                    <div class="grid grid-cols-7 gap-1">
                        <template x-for="(cell, idx) in getCalendarDays()" :key="idx">
                            <button type="button" :disabled="!cell.day" @click="pickCalendarDay(cell.dateStr)"
                                    class="h-8 w-8 rounded-lg text-xs font-bold flex items-center justify-center transition-all"
                                    :class="cell.dateStr && cell.dateStr === form.notice_date ? 'bg-themeBlue text-white font-black shadow-sm cursor-pointer' : (cell.day ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark cursor-pointer' : 'text-transparent cursor-default')"
                                    x-text="cell.day"></button>
                        </template>
                    </div>
                    <div class="flex items-center justify-between pt-2.5 mt-2 border-t border-gray-100 dark:border-white/[0.06]">
                        <button type="button" @click="pickCalendarDay(today)"
                                class="px-2.5 py-1 rounded-lg bg-themeBlue/10 text-themeBlue text-[10px] font-black uppercase tracking-wider hover:bg-themeBlue/20 cursor-pointer">
                            Today
                        </button>
                        <button type="button" @click="closePopovers()"
                                class="px-2.5 py-1 rounded-lg text-gray-500 hover:text-gray-800 dark:hover:text-white text-[10px] font-black uppercase tracking-wider cursor-pointer">
                            Close
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </template>
    @endif
</div>

@push('scripts')
<script>
function webNoticesConsole(config) {
    const ui = window.MACSWebsiteUI;
    const todayParts = (config.today || '2026-01-01').split('-');

    return {
        notices: config.notices || {},
        categoryOptions: config.categoryOptions || [],
        statusOptions: config.statusOptions || [],
        storeUrl: config.storeUrl,
        today: config.today,
        monthNames: ui.monthNames,

        modalOpen: false,
        isEditing: false,
        formAction: config.storeUrl,
        pickedAttachmentName: '',
        pickedAttachmentSize: '',

        activeDropdown: null,
        datePickerOpen: false,
        calMonthOpen: false,
        calYear: parseInt(todayParts[0], 10) || new Date().getFullYear(),
        calMonth: (parseInt(todayParts[1], 10) || 1) - 1,
        popoverTop: 0,
        popoverLeft: 0,
        popoverWidth: 240,

        form: {
            memo_no: '',
            title_bn: '',
            title_en: '',
            category: 'important',
            notice_date: config.today,
            issued_by_bn: 'অধ্যক্ষের কার্যালয়',
            issued_by_en: 'Office of the Principal',
            target_audience_bn: 'সকল শিক্ষার্থী ও অভিভাবক',
            target_audience_en: 'All Students & Guardians',
            summary_bn: '',
            summary_en: '',
            details: [{ bn: '', en: '' }],
            is_pinned: false,
            is_urgent: false,
            status: 'published',
            attachment_name: null,
            attachment_url: null,
            remove_attachment: false,
        },

        init() {
            this.$watch('modalOpen', (isOpen) => {
                ui.setBodyScrollLock(isOpen);
                if (!isOpen) this.closePopovers();
            });
        },

        openCreate() {
            this.isEditing = false;
            this.formAction = this.storeUrl;
            this.closePopovers();
            this.clearPickedAttachment();
            this.form = {
                memo_no: '',
                title_bn: '',
                title_en: '',
                category: 'important',
                notice_date: this.today,
                issued_by_bn: 'অধ্যক্ষের কার্যালয়',
                issued_by_en: 'Office of the Principal',
                target_audience_bn: 'সকল শিক্ষার্থী ও অভিভাবক',
                target_audience_en: 'All Students & Guardians',
                summary_bn: '',
                summary_en: '',
                details: [{ bn: '', en: '' }],
                is_pinned: false,
                is_urgent: false,
                status: 'published',
                attachment_name: null,
                attachment_url: null,
                remove_attachment: false,
            };
            this.modalOpen = true;
        },

        openEdit(id) {
            const n = this.notices[id];
            if (!n) return;
            this.isEditing = true;
            this.formAction = n.update_url;
            this.closePopovers();
            this.clearPickedAttachment();
            this.form = {
                memo_no: n.memo_no,
                title_bn: n.title_bn,
                title_en: n.title_en,
                category: n.category,
                notice_date: n.notice_date,
                issued_by_bn: n.issued_by_bn,
                issued_by_en: n.issued_by_en,
                target_audience_bn: n.target_audience_bn,
                target_audience_en: n.target_audience_en,
                summary_bn: n.summary_bn,
                summary_en: n.summary_en,
                details: (n.details || []).map(r => ({ bn: r.bn || '', en: r.en || '' })),
                is_pinned: !!n.is_pinned,
                is_urgent: !!n.is_urgent,
                status: n.status,
                attachment_name: n.attachment_name,
                attachment_url: n.attachment_url,
                remove_attachment: false,
            };
            if (this.form.details.length === 0) {
                this.form.details.push({ bn: '', en: '' });
            }
            this.modalOpen = true;
        },

        closeModal() {
            this.modalOpen = false;
            this.closePopovers();
            ui.setBodyScrollLock(false);
        },

        closePopovers() {
            this.activeDropdown = null;
            this.datePickerOpen = false;
            this.calMonthOpen = false;
        },

        hasOpenPopover() {
            return Boolean(this.activeDropdown || this.datePickerOpen);
        },

        placePopover(triggerEl, panelId, estWidth, estHeight, matchTriggerWidth = false) {
            const apply = (w, h) => {
                const pos = ui.computePopoverPosition(triggerEl, 'noticeModalCard', w, h, matchTriggerWidth);
                this.popoverTop = pos.top;
                this.popoverLeft = pos.left;
                this.popoverWidth = pos.width;
            };
            apply(estWidth, estHeight);
            this.$nextTick(() => {
                const el = document.getElementById(panelId);
                if (el && el.offsetHeight > 0 && el.offsetWidth > 0) {
                    apply(el.offsetWidth, el.offsetHeight);
                }
            });
        },

        openSelectDropdown(field, triggerEl) {
            if (this.activeDropdown === field) {
                this.closePopovers();
                return;
            }
            this.closePopovers();
            this.activeDropdown = field;
            this.placePopover(triggerEl, 'noticeFloatingSelect', 210, 180, true);
        },

        activeDropdownOptions() {
            return this.activeDropdown === 'category' ? this.categoryOptions : this.statusOptions;
        },

        selectDropdownOption(val) {
            if (this.activeDropdown) {
                this.form[this.activeDropdown] = val;
            }
            this.closePopovers();
        },

        selectedCategoryLabel() {
            const hit = this.categoryOptions.find(o => o.value === this.form.category);
            return hit ? hit.label : 'Select Category';
        },

        selectedStatusLabel() {
            const hit = this.statusOptions.find(o => o.value === this.form.status);
            return hit ? hit.label : 'Select Status';
        },

        openDatePicker(triggerEl) {
            if (this.datePickerOpen) {
                this.closePopovers();
                return;
            }
            this.closePopovers();
            const parts = (this.form.notice_date || this.today).split('-');
            if (parts.length === 3) {
                this.calYear = parseInt(parts[0], 10) || this.calYear;
                this.calMonth = Math.max(0, Math.min(11, (parseInt(parts[1], 10) || 1) - 1));
            }
            this.datePickerOpen = true;
            this.placePopover(triggerEl, 'noticeFloatingDatePicker', 288, 320, false);
        },

        shiftCalMonth(delta) {
            let m = this.calMonth + delta;
            if (m < 0) {
                this.calMonth = 11;
                this.calYear--;
            } else if (m > 11) {
                this.calMonth = 0;
                this.calYear++;
            } else {
                this.calMonth = m;
            }
        },

        getCalendarDays() {
            return ui.getCalendarDays(this.calYear, this.calMonth);
        },

        pickCalendarDay(dateStr) {
            if (!dateStr) return;
            this.form.notice_date = dateStr;
            this.closePopovers();
        },

        formatDateDisplay(iso) {
            return ui.formatDateDisplay(iso);
        },

        onAttachmentChange(event) {
            const file = event?.target?.files?.[0];
            if (file) {
                this.pickedAttachmentName = file.name;
                this.pickedAttachmentSize = ui.formatBytes(file.size);
            } else {
                this.pickedAttachmentName = '';
                this.pickedAttachmentSize = '';
            }
        },

        clearPickedAttachment() {
            this.pickedAttachmentName = '';
            this.pickedAttachmentSize = '';
            const input = document.getElementById('noticeAttachmentFileInput');
            if (input) {
                input.value = '';
            }
        },

        addDetailRow() {
            if (this.form.details.length < 30) {
                this.form.details.push({ bn: '', en: '' });
            }
        },

        removeDetailRow(idx) {
            if (this.form.details.length > 1) {
                this.form.details.splice(idx, 1);
            } else {
                this.form.details[0] = { bn: '', en: '' };
            }
        },
    };
}
</script>
@endpush
@endsection
