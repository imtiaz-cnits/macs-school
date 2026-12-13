@extends('tyro-dashboard::layouts.admin')

@section('title', 'Website News & Events')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">News &amp; Events</span>
@endsection

@include('pages.website.partials.ui-helpers')

@section('content')
@php
    $tagToneOptions = collect(\App\Models\Website\WebEvent::TAG_TONES)->map(static fn (string $tone): array => [
        'value' => $tone,
        'label' => ucfirst($tone),
    ])->values()->all();

    $dateBoxToneOptions = collect(\App\Models\Website\WebEvent::DATE_BOX_TONES)->map(static fn (string $tone): array => [
        'value' => $tone,
        'label' => ucfirst($tone),
    ])->values()->all();

    $statusOptions = [
        ['value' => 'draft',     'label' => 'Draft'],
        ['value' => 'published', 'label' => 'Published'],
        ['value' => 'archived',  'label' => 'Archived'],
    ];

    $filterStatusLabel = match ($filters['status']) {
        'published' => 'Published',
        'draft'     => 'Draft',
        'archived'  => 'Archived',
        default     => 'All Statuses',
    };

    $eventPayloads = $events->mapWithKeys(static fn (\App\Models\Website\WebEvent $e): array => [
        $e->id => [
            'id'             => $e->id,
            'slug'           => $e->slug,
            'event_date'     => $e->event_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'tag_bn'         => $e->tag_bn,
            'tag_en'         => $e->tag_en,
            'tag_tone'       => $e->tag_tone,
            'date_box_tone'  => $e->date_box_tone,
            'title_bn'       => $e->title_bn,
            'title_en'       => $e->title_en,
            'subtitle_bn'    => $e->subtitle_bn,
            'subtitle_en'    => $e->subtitle_en,
            'modal_title_bn' => $e->modal_title_bn ?? '',
            'modal_title_en' => $e->modal_title_en ?? '',
            'modal_body_bn'  => $e->modal_body_bn,
            'modal_body_en'  => $e->modal_body_en,
            'sort_order'     => (int) $e->sort_order,
            'status'         => $e->status,
            'banner_url'     => $e->banner_path ? route('website.events.banner', $e) : null,
            'update_url'     => route('website.events.update', $e),
        ],
    ])->all();
@endphp

<div x-data="webEventsConsole({
        events: @js($eventPayloads),
        tagToneOptions: @js($tagToneOptions),
        dateBoxToneOptions: @js($dateBoxToneOptions),
        statusOptions: @js($statusOptions),
        storeUrl: @js(route('website.events.store')),
        today: @js(now()->format('Y-m-d')),
    })" x-init="init()" class="w-full min-h-screen space-y-6">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span>Website News &amp; Events</span>
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Manage institutional news &amp; event cards displayed on the public website (isolated <code class="text-xs font-mono">web_events</code> storage).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0">
            @if($canRevalidate)
            <form method="POST" action="{{ route('website.revalidate') }}" class="inline-flex m-0">
                @csrf
                <input type="hidden" name="scope" value="events">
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
                <span>New Event</span>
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
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Total Events</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1.5 font-mono">{{ number_format($stats['total']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">All statuses</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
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
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Archived</div>
                <div class="text-2xl font-black text-gray-700 dark:text-gray-200 mt-1.5 font-mono">{{ number_format($stats['archived']) }}</div>
                <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">Past records</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-gray-100 dark:bg-white/10 flex items-center justify-center text-gray-500 dark:text-gray-300 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            </div>
        </div>
    </div>

    <!-- Filter Card (ERP Rule 7 Custom Dropdown) -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 relative z-20">
        <form method="GET" action="{{ route('website.events.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-7">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Search</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" name="search" value="{{ $filters['search'] }}"
                           placeholder="Title, subtitle, tag or slug..."
                           class="w-full h-11 pl-10 pr-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                </div>
            </div>

            <!-- Status Custom Dropdown -->
            <div class="md:col-span-3" x-data="{ open: false, val: @js($filters['status']), label: @js($filterStatusLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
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

            <div class="md:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 h-11 px-4 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                    Filter
                </button>
                @if($filters['search'] !== '' || $filters['status'] !== '')
                <a href="{{ route('website.events.index') }}"
                   class="h-11 px-3.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark dark:hover:bg-gray-800 text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider inline-flex items-center justify-center transition-all !no-underline">
                    Reset
                </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Events Table Card (Rule 9 Standardized Borderless Layout) -->
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                    <rect x="3" y="4" width="18" height="18" rx="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span>News &amp; Events Directory</span>
            </h3>
            <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400 whitespace-nowrap">
                {{ number_format($events->total()) }} event(s)
            </span>
        </div>

        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Event &amp; Tag</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Date &amp; Order</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Banner</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Status</th>
                            @if($canManage)
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($events as $event)
                        <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                            <td class="py-0 px-0 max-w-md">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen border border-themeGreen/20">
                                        {{ $event->tag_en }} · {{ $event->tag_bn }}
                                    </span>
                                    <span class="text-[11px] font-mono text-gray-400">{{ $event->slug }}</span>
                                </div>
                                <div class="text-sm font-bold text-gray-900 dark:text-white leading-snug">{{ $event->title_bn }}</div>
                                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5">{{ $event->title_en }}</div>
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
                                <div class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono">
                                    {{ $event->event_date?->format('d M Y') }}
                                </div>
                                <div class="text-[11px] font-medium text-gray-400 mt-1">Sort Order: <span class="font-mono font-bold text-gray-600 dark:text-gray-300">{{ $event->sort_order }}</span></div>
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
                                @if($event->banner_path)
                                <a href="{{ route('website.events.banner', $event) }}" target="_blank" rel="noopener noreferrer"
                                   class="no-loader inline-flex items-center gap-2 text-xs font-bold text-themeBlue hover:underline !no-underline">
                                    <img src="{{ route('website.events.banner', $event) }}" alt="" class="w-12 h-8 object-cover rounded-lg border border-gray-200 dark:border-white/10 shadow-xs">
                                    <span>Preview</span>
                                </a>
                                @else
                                <span class="text-xs font-semibold text-gray-400 dark:text-gray-500">No Banner</span>
                                @endif
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
                                @php
                                    $statusBadge = match ($event->status) {
                                        'published' => ['cls' => 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border-themeGreen/25', 'dot' => 'bg-themeGreen'],
                                        'archived'  => ['cls' => 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 border-gray-200/80 dark:border-white/[0.08]', 'dot' => 'bg-gray-400'],
                                        default     => ['cls' => 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-500/30', 'dot' => 'bg-amber-500'],
                                    };
                                @endphp
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider border {{ $statusBadge['cls'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $statusBadge['dot'] }}"></span>
                                    {{ $event->status }}
                                </span>
                            </td>

                            @if($canManage)
                            <td class="py-0 px-0 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <form method="POST" action="{{ route('website.events.toggle_status', $event) }}" class="inline-flex m-0">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $event->status === 'published' ? 'draft' : 'published' }}">
                                        <button type="submit"
                                                class="h-8 px-3 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all cursor-pointer {{ $event->status === 'published' ? 'border-amber-200 dark:border-amber-500/30 bg-amber-50/70 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-500/20' : 'border-themeGreen/25 bg-emerald-50/70 dark:bg-themeGreen/10 text-themeGreen hover:bg-emerald-100 dark:hover:bg-themeGreen/20' }}">
                                            {{ $event->status === 'published' ? 'Unpublish' : 'Publish' }}
                                        </button>
                                    </form>

                                    <button type="button" @click="openEdit({{ $event->id }})"
                                            title="Edit Event"
                                            class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>

                                    <form method="POST" action="{{ route('website.events.destroy', $event) }}" class="inline-flex m-0"
                                          @submit.prevent="if (await showDanger('Delete Event', 'Delete event ' + @js($event->title_en) + ' permanently? This action cannot be undone.')) $el.submit()">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                title="Delete Event"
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
                                <div class="text-xs font-black uppercase tracking-[0.2em] text-gray-400 dark:text-gray-500">No website events found</div>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-1.5">Create your first bilingual news or event card to publish it via the isolated website API.</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($events->hasPages())
        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/25">
            {{ $events->onEachSide(1)->links('partials.pagination') }}
        </div>
        @endif
    </div>

    <!-- Create / Edit Event Modal (ERP 3-Zone Flex Architecture + Viewport-Anchored Popovers) -->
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

                <div id="eventModalCard"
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
                                    <rect x="3" y="4" width="18" height="18" rx="2"/>
                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-black text-gray-900 dark:text-white tracking-tight truncate" x-text="isEditing ? 'Edit Website Event' : 'Create Website Event'"></h2>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">Bilingual (Bangla &amp; English) news/event card rendered on homepage &amp; notice board.</p>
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
                        <input type="hidden" name="event_date" :value="form.event_date">
                        <input type="hidden" name="tag_tone" :value="form.tag_tone">
                        <input type="hidden" name="date_box_tone" :value="form.date_box_tone">
                        <input type="hidden" name="status" :value="form.status">

                        <!-- Zone 2: Scrollable Modal Body (Thin Scrollbar) -->
                        <div @scroll="closePopovers()" class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-5 web-thin-scroll">

                            <!-- Row 1: Event Date Picker, Slug, Sort Order -->
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                                <div class="md:col-span-3">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Event Date <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openDatePicker($event.currentTarget)"
                                            :class="datePickerOpen ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all cursor-pointer">
                                        <span class="truncate font-mono text-xs font-bold" x-text="formatDateDisplay(form.event_date)"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    </button>
                                </div>

                                <div class="md:col-span-6">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Slug (Auto-generated if blank)
                                    </label>
                                    <input type="text" name="slug" x-model="form.slug" placeholder="annual-sports-day-2026"
                                           class="w-full h-11 px-3.5 text-sm font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>

                                <div class="md:col-span-3">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Sort Order <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="number" name="sort_order" x-model="form.sort_order" required
                                           class="w-full h-11 px-3.5 text-sm font-mono font-bold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                            </div>

                            <!-- Row 2: Tags & Tone Custom Dropdowns -->
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Tag (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="tag_bn" x-model="form.tag_bn" required placeholder="অনুষ্ঠান"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Tag (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="tag_en" x-model="form.tag_en" required placeholder="Ceremony"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Tag Tone <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openSelectDropdown('tag_tone', $event.currentTarget)"
                                            :class="activeDropdown === 'tag_tone' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                        <span class="inline-flex items-center gap-2 truncate">
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="toneDotClass(form.tag_tone)"></span>
                                            <span class="truncate" x-text="selectedOptionLabel('tag_tone')"></span>
                                        </span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="activeDropdown === 'tag_tone' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Date Box Tone <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openSelectDropdown('date_box_tone', $event.currentTarget)"
                                            :class="activeDropdown === 'date_box_tone' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                        <span class="inline-flex items-center gap-2 truncate">
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="toneDotClass(form.date_box_tone)"></span>
                                            <span class="truncate" x-text="selectedOptionLabel('date_box_tone')"></span>
                                        </span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="activeDropdown === 'date_box_tone' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Row 3: Titles -->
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

                            <!-- Row 4: Subtitles -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Subtitle (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="subtitle_bn" x-model="form.subtitle_bn" required placeholder="সংক্ষিপ্ত বাংলা উপশিরোনাম..."
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Subtitle (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" name="subtitle_en" x-model="form.subtitle_en" required placeholder="Short English subtitle..."
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                            </div>

                            <!-- Row 5: Modal Headings -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Modal Heading (Bangla, Optional)
                                    </label>
                                    <input type="text" name="modal_title_bn" x-model="form.modal_title_bn" placeholder="Defaults to Title (Bangla)"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Modal Heading (English, Optional)
                                    </label>
                                    <input type="text" name="modal_title_en" x-model="form.modal_title_en" placeholder="Defaults to Title (English)"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                            </div>

                            <!-- Row 6: Full Details -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Full Details / Modal Body (Bangla) <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea name="modal_body_bn" x-model="form.modal_body_bn" rows="4" required placeholder="বিস্তারিত বিবরণ লিখুন..."
                                              class="w-full p-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Full Details / Modal Body (English) <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea name="modal_body_en" x-model="form.modal_body_en" rows="4" required placeholder="Enter full event details..."
                                              class="w-full p-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                </div>
                            </div>

                            <!-- Row 7: Styled Banner Upload & Status Custom Dropdown -->
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                                <div class="md:col-span-8 space-y-2.5">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 ml-0.5">
                                        Event Banner Image (Optional, JPG/PNG/WebP, Max 5 MB)
                                    </label>
                                    <label class="flex items-center justify-between gap-3 px-4 py-3 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-700 hover:border-themeBlue dark:hover:border-themeBlue bg-gray-50/50 dark:bg-themeDark transition-all cursor-pointer group">
                                        <input type="file" id="eventBannerFileInput" name="banner" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" @change="onBannerChange($event)" class="sr-only">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div class="w-9 h-9 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center shrink-0">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="text-xs font-bold text-gray-800 dark:text-gray-100 truncate"
                                                     x-text="pickedBannerName || 'Choose event banner image...'"></div>
                                                <div class="text-[11px] font-medium text-gray-400"
                                                     x-text="pickedBannerSize ? ('Selected · ' + pickedBannerSize) : 'JPG, PNG or WebP · Up to 5 MB'"></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <template x-if="pickedBannerName">
                                                <button type="button" @click.prevent.stop="clearPickedBanner()"
                                                        class="px-2 py-1 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 text-[10px] font-black uppercase tracking-wider hover:bg-rose-100 cursor-pointer">
                                                    Clear
                                                </button>
                                            </template>
                                            <span class="px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue text-[10px] font-black uppercase tracking-wider group-hover:bg-themeBlue group-hover:text-white transition-colors">
                                                Browse
                                            </span>
                                        </div>
                                    </label>

                                    <template x-if="isEditing && form.banner_url">
                                        <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-gray-50 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] text-xs">
                                            <a :href="form.banner_url" target="_blank" rel="noopener noreferrer" class="no-loader inline-flex items-center gap-2.5 text-themeBlue font-bold !no-underline hover:underline">
                                                <img :src="form.banner_url" alt="" class="w-11 h-7 object-cover rounded-lg border border-gray-200 dark:border-white/10">
                                                <span>View Current Banner</span>
                                            </a>
                                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border cursor-pointer shrink-0 transition-colors"
                                                   :class="form.remove_banner ? 'bg-rose-500/15 border-rose-500/30 text-rose-600 dark:text-rose-400' : 'bg-white dark:bg-themeNavy border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400'">
                                                <input type="checkbox" name="remove_banner" value="1" x-model="form.remove_banner" class="sr-only">
                                                <span class="text-[10px] font-black uppercase tracking-wider" x-text="form.remove_banner ? 'Will Remove' : 'Remove'"></span>
                                            </label>
                                        </div>
                                    </template>
                                </div>

                                <div class="md:col-span-4">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Status <span class="text-rose-500">*</span>
                                    </label>
                                    <button type="button" @click.stop="openSelectDropdown('status', $event.currentTarget)"
                                            :class="activeDropdown === 'status' ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                        <span class="truncate" x-text="selectedOptionLabel('status')"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="activeDropdown === 'status' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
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
                                    x-text="isEditing ? 'Update Event' : 'Save Event'">
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Viewport-Anchored Floating Select Dropdown (Tag Tone / Date Box Tone / Status) -->
            <template x-if="modalOpen && activeDropdown !== null">
                <div id="eventFloatingSelect"
                     @click.stop
                     :style="{ top: popoverTop + 'px', left: popoverLeft + 'px', width: popoverWidth + 'px' }"
                     class="fixed z-[10000] bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl py-1 max-h-60 overflow-y-auto overscroll-contain web-thin-scroll">
                    <template x-for="opt in activeDropdownOptions()" :key="opt.value">
                        <button type="button" @click="selectDropdownOption(opt.value)"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="form[activeDropdown] === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span class="inline-flex items-center gap-2 truncate">
                                <template x-if="activeDropdown === 'tag_tone' || activeDropdown === 'date_box_tone'">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="toneDotClass(opt.value)"></span>
                                </template>
                                <span class="truncate" x-text="opt.label"></span>
                            </span>
                            <svg x-show="form[activeDropdown] === opt.value" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    </template>
                </div>
            </template>

            <!-- Viewport-Anchored Floating Calendar Date Picker (Event Date) -->
            <template x-if="modalOpen && datePickerOpen">
                <div id="eventFloatingDatePicker"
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
                                    :class="cell.dateStr && cell.dateStr === form.event_date ? 'bg-themeBlue text-white font-black shadow-sm cursor-pointer' : (cell.day ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark cursor-pointer' : 'text-transparent cursor-default')"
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
function webEventsConsole(config) {
    const ui = window.MACSWebsiteUI;
    const todayParts = (config.today || '2026-01-01').split('-');

    return {
        events: config.events || {},
        tagToneOptions: config.tagToneOptions || [],
        dateBoxToneOptions: config.dateBoxToneOptions || [],
        statusOptions: config.statusOptions || [],
        storeUrl: config.storeUrl,
        today: config.today,
        monthNames: ui.monthNames,

        modalOpen: false,
        isEditing: false,
        formAction: config.storeUrl,
        pickedBannerName: '',
        pickedBannerSize: '',

        activeDropdown: null,
        datePickerOpen: false,
        calMonthOpen: false,
        calYear: parseInt(todayParts[0], 10) || new Date().getFullYear(),
        calMonth: (parseInt(todayParts[1], 10) || 1) - 1,
        popoverTop: 0,
        popoverLeft: 0,
        popoverWidth: 200,

        form: {
            slug: '',
            event_date: config.today,
            tag_bn: 'অনুষ্ঠান',
            tag_en: 'Event',
            tag_tone: 'emerald',
            date_box_tone: 'emerald',
            title_bn: '',
            title_en: '',
            subtitle_bn: '',
            subtitle_en: '',
            modal_title_bn: '',
            modal_title_en: '',
            modal_body_bn: '',
            modal_body_en: '',
            sort_order: 0,
            status: 'published',
            banner_url: null,
            remove_banner: false,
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
            this.clearPickedBanner();
            this.form = {
                slug: '',
                event_date: this.today,
                tag_bn: 'অনুষ্ঠান',
                tag_en: 'Event',
                tag_tone: 'emerald',
                date_box_tone: 'emerald',
                title_bn: '',
                title_en: '',
                subtitle_bn: '',
                subtitle_en: '',
                modal_title_bn: '',
                modal_title_en: '',
                modal_body_bn: '',
                modal_body_en: '',
                sort_order: 0,
                status: 'published',
                banner_url: null,
                remove_banner: false,
            };
            this.modalOpen = true;
        },

        openEdit(id) {
            const e = this.events[id];
            if (!e) return;
            this.isEditing = true;
            this.formAction = e.update_url;
            this.closePopovers();
            this.clearPickedBanner();
            this.form = {
                slug: e.slug,
                event_date: e.event_date,
                tag_bn: e.tag_bn,
                tag_en: e.tag_en,
                tag_tone: e.tag_tone,
                date_box_tone: e.date_box_tone,
                title_bn: e.title_bn,
                title_en: e.title_en,
                subtitle_bn: e.subtitle_bn,
                subtitle_en: e.subtitle_en,
                modal_title_bn: e.modal_title_bn || '',
                modal_title_en: e.modal_title_en || '',
                modal_body_bn: e.modal_body_bn,
                modal_body_en: e.modal_body_en,
                sort_order: e.sort_order,
                status: e.status,
                banner_url: e.banner_url,
                remove_banner: false,
            };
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
                const pos = ui.computePopoverPosition(triggerEl, 'eventModalCard', w, h, matchTriggerWidth);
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
            this.placePopover(triggerEl, 'eventFloatingSelect', 190, 170, true);
        },

        activeDropdownOptions() {
            if (this.activeDropdown === 'tag_tone') return this.tagToneOptions;
            if (this.activeDropdown === 'date_box_tone') return this.dateBoxToneOptions;
            return this.statusOptions;
        },

        selectDropdownOption(val) {
            if (this.activeDropdown) {
                this.form[this.activeDropdown] = val;
            }
            this.closePopovers();
        },

        selectedOptionLabel(field) {
            const list = field === 'tag_tone'
                ? this.tagToneOptions
                : (field === 'date_box_tone' ? this.dateBoxToneOptions : this.statusOptions);
            const hit = list.find(o => o.value === this.form[field]);
            return hit ? hit.label : 'Select';
        },

        toneDotClass(tone) {
            if (tone === 'amber') return 'bg-amber-500';
            if (tone === 'rose' || tone === 'red') return 'bg-rose-500';
            if (tone === 'sky' || tone === 'blue') return 'bg-themeBlue';
            return 'bg-themeGreen';
        },

        openDatePicker(triggerEl) {
            if (this.datePickerOpen) {
                this.closePopovers();
                return;
            }
            this.closePopovers();
            const parts = (this.form.event_date || this.today).split('-');
            if (parts.length === 3) {
                this.calYear = parseInt(parts[0], 10) || this.calYear;
                this.calMonth = Math.max(0, Math.min(11, (parseInt(parts[1], 10) || 1) - 1));
            }
            this.datePickerOpen = true;
            this.placePopover(triggerEl, 'eventFloatingDatePicker', 288, 320, false);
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
            this.form.event_date = dateStr;
            this.closePopovers();
        },

        formatDateDisplay(iso) {
            return ui.formatDateDisplay(iso);
        },

        onBannerChange(event) {
            const file = event?.target?.files?.[0];
            if (file) {
                this.pickedBannerName = file.name;
                this.pickedBannerSize = ui.formatBytes(file.size);
            } else {
                this.pickedBannerName = '';
                this.pickedBannerSize = '';
            }
        },

        clearPickedBanner() {
            this.pickedBannerName = '';
            this.pickedBannerSize = '';
            const input = document.getElementById('eventBannerFileInput');
            if (input) {
                input.value = '';
            }
        },
    };
}
</script>
@endpush
@endsection
