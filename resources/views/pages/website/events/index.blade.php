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
            'id'              => $e->id,
            'slug'            => $e->slug,
            'event_date'      => $e->event_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'event_time'      => $e->event_time ?? '',
            'tag_bn'          => $e->tag_bn,
            'tag_en'          => $e->tag_en,
            'tag_tone'        => $e->tag_tone,
            'date_box_tone'   => $e->date_box_tone,
            'title_bn'        => $e->title_bn,
            'title_en'        => $e->title_en,
            'subtitle_bn'     => $e->subtitle_bn,
            'subtitle_en'     => $e->subtitle_en,
            'location_bn'     => $e->location_bn ?? '',
            'location_en'     => $e->location_en ?? '',
            'modal_title_bn'  => $e->modal_title_bn ?? '',
            'modal_title_en'  => $e->modal_title_en ?? '',
            'modal_body_bn'   => $e->modal_body_bn,
            'modal_body_en'   => $e->modal_body_en,
            'sort_order'      => (int) $e->sort_order,
            'status'          => $e->status,
            'show_in_gallery' => (bool) ($e->show_in_gallery ?? true),
            'banner_url'      => $e->banner_path ? route('website.events.banner', $e) : null,
            'update_url'      => route('website.events.update', $e),
            'gallery_items'   => $e->media->map(static fn (\App\Models\Website\WebEventMedia $m): array => [
                'id'             => $m->id,
                'media_type'     => $m->media_type,
                'file_url'       => $m->file_path ? route('website.events.media', [$e, $m, 'file']) : null,
                'thumbnail_url'  => $m->thumbnail_path ? route('website.events.media', [$e, $m, 'thumbnail']) : null,
                'video_url'      => $m->video_url ?? '',
                'title_bn'       => $m->title_bn ?? '',
                'title_en'       => $m->title_en ?? '',
                'description_bn' => $m->description_bn ?? '',
                'description_en' => $m->description_en ?? '',
                'event_tag_bn'   => $m->event_tag_bn ?? '',
                'event_tag_en'   => $m->event_tag_en ?? '',
                'slide_date'     => $m->slide_date?->format('Y-m-d') ?? '',
                'slide_time'     => $m->slide_time ?? '',
                'duration'       => $m->duration ?? '',
                'sort_order'     => (int) $m->sort_order,
            ])->values()->all(),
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

            <div class="md:col-span-2 flex items-center gap-1.5 sm:gap-2 min-w-0">
                <button type="submit"
                        class="flex-1 min-w-0 h-11 px-3 sm:px-4 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                    Filter
                </button>
                @if($filters['search'] !== '' || $filters['status'] !== '')
                <a href="{{ route('website.events.index') }}" title="Reset Filters"
                   class="h-11 w-11 px-0 sm:w-auto sm:px-3.5 shrink-0 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark dark:hover:bg-gray-800 text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider inline-flex items-center justify-center transition-all !no-underline">
                    <svg class="w-4 h-4 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span class="hidden sm:inline">Reset</span>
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
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Media &amp; Gallery</th>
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
                                @php
                                    $photoCount = $event->media->where('media_type', 'photo')->count();
                                    $videoCount = $event->media->where('media_type', 'video')->count();
                                    $totalSlides = $photoCount + $videoCount;
                                @endphp
                                <div class="space-y-1.5">
                                    @if($event->banner_path)
                                    <a href="{{ route('website.events.banner', $event) }}" target="_blank" rel="noopener noreferrer"
                                       class="no-loader inline-flex items-center gap-2 text-xs font-bold text-themeBlue hover:underline !no-underline">
                                        <img src="{{ route('website.events.banner', $event) }}" alt="" class="w-12 h-8 object-cover rounded-lg border border-gray-200 dark:border-white/10 shadow-xs">
                                        <span>Banner</span>
                                    </a>
                                    @elseif($totalSlides === 0)
                                    <span class="text-xs font-semibold text-gray-400 dark:text-gray-500">No Media</span>
                                    @endif

                                    @if($totalSlides > 0)
                                    <div class="flex flex-wrap items-center gap-1">
                                        @if($photoCount > 0)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-themeBlue/20">
                                            {{ $photoCount }} {{ $photoCount === 1 ? 'Photo' : 'Photos' }}
                                        </span>
                                        @endif
                                        @if($videoCount > 0)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30">
                                            {{ $videoCount }} {{ $videoCount === 1 ? 'Video' : 'Videos' }}
                                        </span>
                                        @endif
                                        @if(!$event->show_in_gallery)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-bold uppercase tracking-wider bg-gray-100 dark:bg-themeDark text-gray-500 dark:text-gray-400">
                                            Gallery Off
                                        </span>
                                        @endif
                                    </div>
                                    @endif
                                </div>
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
                 class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-themeDark/45 backdrop-blur-md overflow-clip overscroll-contain"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">

                <form id="eventModalCard"
                      method="POST" :action="formAction" enctype="multipart/form-data"
                      @submit="prepareFormSubmit($event)"
                      @click.stop="if (hasOpenPopover()) closePopovers()"
                      @scroll="$el.scrollTop = 0"
                      class="relative w-full max-w-4xl max-h-[90vh] flex flex-col bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl overflow-clip"
                      x-transition:enter="transition ease-out duration-200"
                      x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                      x-transition:enter-end="opacity-100 scale-100 translate-y-0">
                    @csrf
                    <template x-if="isEditing">
                        <input type="hidden" name="_method" value="PUT">
                    </template>
                    <input type="hidden" name="event_date" :value="form.event_date">
                    <input type="hidden" name="event_time" :value="form.event_time">
                    <input type="hidden" name="tag_tone" :value="form.tag_tone">
                    <input type="hidden" name="date_box_tone" :value="form.date_box_tone">
                    <input type="hidden" name="status" :value="form.status">
                    <input type="hidden" name="show_in_gallery" :value="form.show_in_gallery ? 1 : 0">
                    <input type="hidden" name="gallery_items_submitted" value="1">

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

                    <!-- Zone 2: Scrollable Modal Body (Thin Scrollbar) -->
                    <div id="eventModalBody" @scroll="closePopovers()" class="relative flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-5 web-thin-scroll">

                            <!-- Row 1: Event Date Picker, Event Time Picker, Slug, Sort Order -->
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

                                <div class="md:col-span-3">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Event Time (Optional)
                                    </label>
                                    <button type="button" @click.stop="openTimePicker($event.currentTarget)"
                                            :class="timePickerOpen ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all cursor-pointer">
                                        <span class="truncate font-mono text-xs font-bold"
                                              :class="form.event_time ? 'text-gray-800 dark:text-gray-100' : 'text-gray-400 font-normal'"
                                              x-text="form.event_time || 'Set time...'"></span>
                                        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </button>
                                </div>

                                <div class="md:col-span-4">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Slug (Auto-generated if blank)
                                    </label>
                                    <input type="text" name="slug" x-model="form.slug" placeholder="annual-sports-day-2026"
                                           class="w-full h-11 px-3.5 text-sm font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>

                                <div class="md:col-span-2">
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

                            <!-- Row 4B: Event Location (Displayed in Gallery Lightbox) -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Location (Bangla, Optional)
                                    </label>
                                    <input type="text" name="location_bn" x-model="form.location_bn" placeholder="ম্যাকস অডিটোরিয়াম, জালালপুর, পাবনা"
                                           class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                        Location (English, Optional)
                                    </label>
                                    <input type="text" name="location_en" x-model="form.location_en" placeholder="MACS Auditorium, Jalalpur, Pabna"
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
                                        Event Banner Image (Single Image Only · Optional · JPG/PNG/WebP · Max 5 MB)
                                    </label>
                                    <label class="relative flex items-center justify-between gap-3 px-4 py-3 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-700 hover:border-themeBlue dark:hover:border-themeBlue bg-gray-50/50 dark:bg-themeDark transition-all cursor-pointer group">
                                        <input type="file" id="eventBannerFileInput" name="banner" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" @change="onBannerChange($event)" class="hidden">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <template x-if="pickedBannerPreview">
                                                <img :src="pickedBannerPreview" alt="" class="w-11 h-9 object-cover rounded-xl border border-gray-200 dark:border-white/10 shrink-0">
                                            </template>
                                            <template x-if="!pickedBannerPreview">
                                                <div class="w-9 h-9 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center shrink-0">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                                </div>
                                            </template>
                                            <div class="min-w-0">
                                                <div class="text-xs font-bold text-gray-800 dark:text-gray-100 truncate"
                                                     x-text="pickedBannerName || 'Choose single event banner image...'"></div>
                                                <div class="text-[11px] font-medium text-gray-400"
                                                     x-text="pickedBannerSize ? ('Single image selected · ' + pickedBannerSize) : 'Single image only · JPG, PNG or WebP · Up to 5 MB'"></div>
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
                                            <label class="relative inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border cursor-pointer shrink-0 transition-colors"
                                                   :class="form.remove_banner ? 'bg-rose-500/15 border-rose-500/30 text-rose-600 dark:text-rose-400' : 'bg-white dark:bg-themeNavy border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400'">
                                                <input type="checkbox" name="remove_banner" value="1" x-model="form.remove_banner" class="hidden">
                                                <span class="text-[10px] font-black uppercase tracking-wider" x-text="form.remove_banner ? 'Will Remove' : 'Remove'"></span>
                                            </label>
                                        </div>
                                    </template>
                                </div>

                                <div class="md:col-span-4 space-y-3">
                                    <div>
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

                                    <button type="button" @click="form.show_in_gallery = !form.show_in_gallery"
                                            class="w-full px-3.5 py-2.5 rounded-xl border-2 flex items-center justify-between gap-2 transition-all cursor-pointer"
                                            :class="form.show_in_gallery ? 'border-themeGreen/30 bg-emerald-50/70 dark:bg-themeGreen/10 text-themeGreen' : 'border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-500 dark:text-gray-400'">
                                        <span class="text-[11px] font-black uppercase tracking-wider">Publish to Gallery</span>
                                        <span class="w-9 h-5 rounded-full relative transition-colors shrink-0"
                                              :class="form.show_in_gallery ? 'bg-themeGreen' : 'bg-gray-300 dark:bg-gray-700'">
                                            <span class="absolute top-0.5 left-0.5 w-4 h-4 rounded-full bg-white shadow-xs transition-transform"
                                                  :class="form.show_in_gallery ? 'translate-x-4' : 'translate-x-0'"></span>
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <!-- Row 8: Multi-Image & Video Gallery Slides Manager -->
                            <div class="rounded-2xl border border-gray-200/80 dark:border-white/[0.08] bg-gray-50/50 dark:bg-themeDark/40 p-4 sm:p-5 space-y-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-xs font-black uppercase tracking-widest text-gray-800 dark:text-white flex items-center gap-2">
                                                <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                                    <circle cx="8.5" cy="8.5" r="1.5"/>
                                                    <polyline points="21 15 16 10 5 21"/>
                                                </svg>
                                                <span>Gallery Media Slides (Photos &amp; Videos)</span>
                                            </h3>
                                            <span class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-themeBlue/10 text-themeBlue font-mono"
                                                  x-text="gallerySummaryLabel()"></span>
                                        </div>
                                        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 mt-1">
                                            Upload multiple images (JPG/PNG/WebP, max 5 MB) and videos (MP4/WebM, max 200 MB) or add HTTPS/YouTube video links for this card's slide deck.
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        <label class="relative inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-[10px] font-black uppercase tracking-widest shadow-xs hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
                                            <input type="file" id="eventGalleryMultiInput" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,.jpg,.jpeg,.png,.webp,.mp4,.webm"
                                                   @change="onGalleryFilesAdded($event)" class="hidden">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                            <span>Add Photos / Videos</span>
                                        </label>

                                        <button type="button" @click="addExternalVideoSlide()"
                                                class="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-gray-700 hover:border-themeBlue text-gray-700 dark:text-gray-200 hover:text-themeBlue text-[10px] font-black uppercase tracking-wider transition-all cursor-pointer">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                            <span>Add Video URL</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Empty Dropzone Prompt when No Slides Yet -->
                                <template x-if="form.gallery_items.length === 0">
                                    <label class="relative flex flex-col items-center justify-center gap-2 py-6 px-4 rounded-2xl border-2 border-dashed border-gray-200 dark:border-gray-700 hover:border-themeBlue bg-white/70 dark:bg-themeNavy/50 text-center cursor-pointer transition-all group">
                                        <input type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,.jpg,.jpeg,.png,.webp,.mp4,.webm"
                                               @change="onGalleryFilesAdded($event)" class="hidden">
                                        <div class="w-11 h-11 rounded-2xl bg-themeBlue/10 text-themeBlue flex items-center justify-center group-hover:scale-105 transition-transform">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                        </div>
                                        <div class="text-xs font-bold text-gray-700 dark:text-gray-200">
                                            Click to select multiple photos or videos for this event card
                                        </div>
                                        <div class="text-[11px] font-medium text-gray-400">
                                            Supports mixed photo &amp; video slides (up to 30 slides per event card)
                                        </div>
                                    </label>
                                </template>

                                <!-- Ordered Slides List -->
                                <div class="space-y-3" x-show="form.gallery_items.length > 0">
                                    <template x-for="(slide, idx) in form.gallery_items" :key="slide.uid">
                                        <div class="rounded-2xl bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] p-3.5 shadow-xs space-y-3">
                                            <!-- Hidden binding fields submitted with form -->
                                            <template x-if="slide.id">
                                                <input type="hidden" :name="`gallery_items[${idx}][id]`" :value="slide.id">
                                            </template>
                                            <input type="hidden" :name="`gallery_items[${idx}][media_type]`" :value="slide.media_type">
                                            <input type="hidden" :name="`gallery_items[${idx}][sort_order]`" :value="idx">
                                            <input type="hidden" :name="`gallery_items[${idx}][remove_thumbnail]`" :value="slide.remove_thumbnail ? 1 : 0">
                                            <input type="file" :data-slide-file-uid="slide.uid" :name="`gallery_items[${idx}][file]`" class="hidden">
                                            <input type="file" :data-slide-thumb-uid="slide.uid" :name="`gallery_items[${idx}][thumbnail]`" class="hidden">

                                            <!-- Slide Summary Row -->
                                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                                <div class="flex items-center gap-3 min-w-0">
                                                    <!-- Thumbnail / Preview Box -->
                                                    <div class="relative w-16 h-12 rounded-xl overflow-hidden border border-gray-200 dark:border-white/10 bg-gray-100 dark:bg-themeDark flex items-center justify-center shrink-0">
                                                        <template x-if="slide.media_type === 'photo' && (slide.preview_url || slide.file_url)">
                                                            <img :src="slide.preview_url || slide.file_url" alt="" class="w-full h-full object-cover">
                                                        </template>
                                                        <template x-if="slide.media_type === 'video' && (slide.thumb_preview_url || (!slide.remove_thumbnail && slide.thumbnail_url))">
                                                            <img :src="slide.thumb_preview_url || slide.thumbnail_url" alt="" class="w-full h-full object-cover">
                                                        </template>
                                                        <template x-if="slide.media_type === 'video' && !(slide.thumb_preview_url || (!slide.remove_thumbnail && slide.thumbnail_url))">
                                                            <div class="w-full h-full bg-gradient-to-br from-slate-800 to-themeDark flex items-center justify-center text-amber-400">
                                                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                                            </div>
                                                        </template>
                                                        <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded-md bg-black/65 text-white text-[9px] font-mono font-black leading-none"
                                                              x-text="'#' + (idx + 1)"></span>
                                                    </div>

                                                    <!-- Slide Meta -->
                                                    <div class="min-w-0">
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider"
                                                                  :class="slide.media_type === 'video' ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30' : 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue border border-themeBlue/20'"
                                                                  x-text="slide.media_type === 'video' ? 'Video' : 'Photo'"></span>
                                                            <span class="text-xs font-bold text-gray-800 dark:text-gray-100 truncate max-w-[240px]"
                                                                  x-text="slide.title_en || slide.title_bn || slide.file_name || (slide.video_url ? 'External Video Link' : ('Slide ' + (idx + 1)))"></span>
                                                            <template x-if="slide.file_size">
                                                                <span class="text-[10px] font-mono text-gray-400" x-text="slide.file_size"></span>
                                                            </template>
                                                        </div>
                                                        <div class="flex flex-wrap items-center gap-2 mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                                                            <template x-if="slide.file_url && !slide.file_name">
                                                                <a :href="slide.file_url" target="_blank" rel="noopener noreferrer"
                                                                   class="no-loader text-themeBlue font-bold hover:underline !no-underline">
                                                                    Preview Uploaded File
                                                                </a>
                                                            </template>
                                                            <template x-if="slide.file_name">
                                                                <span class="text-themeGreen font-semibold truncate max-w-[220px]" x-text="'Ready to upload: ' + slide.file_name"></span>
                                                            </template>
                                                            <template x-if="slide.media_type === 'video' && slide.video_url">
                                                                <span class="font-mono text-[10px] text-gray-400 truncate max-w-[220px]" x-text="slide.video_url"></span>
                                                            </template>
                                                            <label class="relative text-themeBlue font-bold hover:underline cursor-pointer">
                                                                <input type="file"
                                                                       :accept="slide.media_type === 'video' ? 'video/mp4,video/webm,.mp4,.webm' : 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp'"
                                                                       @change="onReplaceSlideFile(idx, $event)" class="hidden">
                                                                <span x-text="(slide.file_url || slide.file_name) ? 'Replace File' : 'Upload File'"></span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Reorder / Expand / Delete Buttons -->
                                                <div class="flex items-center gap-1.5 shrink-0">
                                                    <button type="button" @click="moveSlide(idx, -1)" :disabled="idx === 0"
                                                            title="Move Up"
                                                            class="w-8 h-8 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:border-themeBlue hover:text-themeBlue disabled:opacity-35 disabled:cursor-not-allowed flex items-center justify-center transition-colors cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
                                                    </button>
                                                    <button type="button" @click="moveSlide(idx, 1)" :disabled="idx === form.gallery_items.length - 1"
                                                            title="Move Down"
                                                            class="w-8 h-8 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:border-themeBlue hover:text-themeBlue disabled:opacity-35 disabled:cursor-not-allowed flex items-center justify-center transition-colors cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                                    </button>
                                                    <button type="button" @click="slide.expanded = !slide.expanded"
                                                            class="h-8 px-2.5 rounded-lg border text-[10px] font-black uppercase tracking-wider transition-colors cursor-pointer"
                                                            :class="slide.expanded ? 'border-themeBlue bg-themeBlue/10 text-themeBlue' : 'border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-themeDark text-gray-600 dark:text-gray-300 hover:border-themeBlue'">
                                                        <span x-text="slide.expanded ? 'Hide Details' : 'Slide Details'"></span>
                                                    </button>
                                                    <button type="button" @click="removeSlide(idx)"
                                                            title="Remove Slide"
                                                            class="w-8 h-8 rounded-lg border border-rose-200/80 dark:border-rose-500/30 bg-rose-50/70 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400 hover:bg-rose-100 flex items-center justify-center transition-colors cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                </div>
                                            </div>

                                            <!-- Video URL + Poster Row (always visible for video slides, or when expanded) -->
                                            <div x-show="slide.media_type === 'video' || slide.expanded" class="pt-3 border-t border-gray-100 dark:border-white/[0.06] space-y-3">
                                                <template x-if="slide.media_type === 'video'">
                                                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                                                        <div class="md:col-span-6">
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Video URL (Optional HTTPS / YouTube — or upload MP4/WebM above)
                                                            </label>
                                                            <input type="url" :name="`gallery_items[${idx}][video_url]`" x-model="slide.video_url"
                                                                   placeholder="https://www.youtube.com/watch?v=... or https://.../video.mp4"
                                                                   class="w-full h-10 px-3 text-xs font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                        <div class="md:col-span-2">
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Duration
                                                            </label>
                                                            <input type="text" :name="`gallery_items[${idx}][duration]`" x-model="slide.duration"
                                                                   placeholder="02:45"
                                                                   class="w-full h-10 px-3 text-xs font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                        <div class="md:col-span-4">
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Video Poster Thumbnail (Optional)
                                                            </label>
                                                            <div class="flex items-center gap-2">
                                                                <label class="relative flex-1 h-10 px-3 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-700 hover:border-themeBlue bg-gray-50/50 dark:bg-themeDark flex items-center justify-between text-xs font-semibold text-gray-600 dark:text-gray-300 cursor-pointer truncate">
                                                                    <input type="file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                                                                           @change="onSlideThumbnailChange(idx, $event)" class="hidden">
                                                                    <span class="truncate" x-text="slide.thumb_name || (slide.thumbnail_url && !slide.remove_thumbnail ? 'Thumbnail Set' : 'Choose Cover...')"></span>
                                                                    <span class="text-[10px] font-black uppercase text-themeBlue shrink-0 ml-2">Browse</span>
                                                                </label>
                                                                <template x-if="(slide.thumbnail_url && !slide.remove_thumbnail) || slide.thumb_name">
                                                                    <button type="button" @click="clearSlideThumbnail(idx)"
                                                                            class="h-10 px-2.5 rounded-xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400 text-[10px] font-black uppercase cursor-pointer">
                                                                        Clear
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </template>

                                                <!-- Optional Per-Slide Overrides (Title, Tag, Time, Description) -->
                                                <div x-show="slide.expanded" class="space-y-3">
                                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Title (Bangla, Optional — defaults to Event Title)
                                                            </label>
                                                            <input type="text" :name="`gallery_items[${idx}][title_bn]`" x-model="slide.title_bn" placeholder="Defaults to Event Title (Bangla)"
                                                                   class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Title (English, Optional — defaults to Event Title)
                                                            </label>
                                                            <input type="text" :name="`gallery_items[${idx}][title_en]`" x-model="slide.title_en" placeholder="Defaults to Event Title (English)"
                                                                   class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                    </div>

                                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Tag (Bangla, Optional)
                                                            </label>
                                                            <input type="text" :name="`gallery_items[${idx}][event_tag_bn]`" x-model="slide.event_tag_bn" placeholder="Defaults to Event Tag"
                                                                   class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Tag (English, Optional)
                                                            </label>
                                                            <input type="text" :name="`gallery_items[${idx}][event_tag_en]`" x-model="slide.event_tag_en" placeholder="Defaults to Event Tag"
                                                                   class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Time (Optional)
                                                            </label>
                                                            <input type="text" :name="`gallery_items[${idx}][slide_time]`" x-model="slide.slide_time" placeholder="e.g. 11:15 AM"
                                                                   class="w-full h-10 px-3 text-xs font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                                        </div>
                                                    </div>

                                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Caption / Description (Bangla, Optional)
                                                            </label>
                                                            <textarea :name="`gallery_items[${idx}][description_bn]`" x-model="slide.description_bn" rows="2" placeholder="Defaults to Event Full Details (Bangla)"
                                                                      class="w-full p-2.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                                        </div>
                                                        <div>
                                                            <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                                                                Slide Caption / Description (English, Optional)
                                                            </label>
                                                            <textarea :name="`gallery_items[${idx}][description_en]`" x-model="slide.description_en" rows="2" placeholder="Defaults to Event Full Details (English)"
                                                                      class="w-full p-2.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                    <!-- Zone 3: Fixed Modal Footer (Always Pinned Flush to Bottom) -->
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/40 flex items-center justify-end gap-3 shrink-0">
                        <button type="button" @click="closeModal()"
                                class="h-11 px-5 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-[0.14em] hover:border-gray-400 transition-all cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" :disabled="submitting"
                                class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.16em] shadow-sm hover:shadow-md hover:-translate-y-0.5 active:scale-95 disabled:opacity-60 disabled:cursor-wait transition-all cursor-pointer"
                                x-text="submitting ? 'Saving & Uploading...' : (isEditing ? 'Update Event' : 'Save Event')">
                        </button>
                    </div>
                </form>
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

            <!-- Viewport-Anchored Floating Custom Time Picker (Event Time) -->
            <template x-if="modalOpen && timePickerOpen">
                <div id="eventFloatingTimePicker"
                     @click.stop
                     :style="{ top: popoverTop + 'px', left: popoverLeft + 'px' }"
                     class="fixed z-[10000] w-64 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-4 space-y-3">
                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Select Event Time</div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[9px] font-black uppercase tracking-wider text-gray-400 mb-1 text-center">Hour</label>
                            <input type="number" min="1" max="12" x-model.number="tpHour"
                                   class="w-full h-10 rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50 dark:bg-themeDark text-center font-mono text-sm font-black text-gray-800 dark:text-gray-100 focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                        </div>
                        <div>
                            <label class="block text-[9px] font-black uppercase tracking-wider text-gray-400 mb-1 text-center">Min</label>
                            <input type="number" min="0" max="59" x-model.number="tpMinute"
                                   class="w-full h-10 rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50 dark:bg-themeDark text-center font-mono text-sm font-black text-gray-800 dark:text-gray-100 focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                        </div>
                        <div>
                            <label class="block text-[9px] font-black uppercase tracking-wider text-gray-400 mb-1 text-center">AM/PM</label>
                            <div class="grid grid-cols-2 gap-1 h-10">
                                <button type="button" @click="tpPeriod = 'AM'"
                                        class="rounded-lg text-[10px] font-black transition-colors cursor-pointer"
                                        :class="tpPeriod === 'AM' ? 'bg-themeBlue text-white' : 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300'">AM</button>
                                <button type="button" @click="tpPeriod = 'PM'"
                                        class="rounded-lg text-[10px] font-black transition-colors cursor-pointer"
                                        :class="tpPeriod === 'PM' ? 'bg-themeBlue text-white' : 'bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300'">PM</button>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-gray-100 dark:border-white/[0.06]">
                        <button type="button" @click="clearEventTime()"
                                class="px-2.5 py-1 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/10 text-[10px] font-black uppercase tracking-wider cursor-pointer">
                            Clear
                        </button>
                        <button type="button" @click="applyEventTime()"
                                class="px-3 py-1.5 rounded-lg bg-gradient-to-r from-themeBlue to-themeGreen text-white text-[10px] font-black uppercase tracking-wider cursor-pointer">
                            Apply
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
    let slideUidSeq = 1;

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
        submitting: false,
        formAction: config.storeUrl,
        pickedBannerName: '',
        pickedBannerSize: '',
        pickedBannerPreview: null,

        activeDropdown: null,
        datePickerOpen: false,
        timePickerOpen: false,
        calMonthOpen: false,
        calYear: parseInt(todayParts[0], 10) || new Date().getFullYear(),
        calMonth: (parseInt(todayParts[1], 10) || 1) - 1,
        tpHour: 10,
        tpMinute: 0,
        tpPeriod: 'AM',
        popoverTop: 0,
        popoverLeft: 0,
        popoverWidth: 200,

        form: {
            slug: '',
            event_date: config.today,
            event_time: '',
            tag_bn: 'অনুষ্ঠান',
            tag_en: 'Event',
            tag_tone: 'emerald',
            date_box_tone: 'emerald',
            title_bn: '',
            title_en: '',
            subtitle_bn: '',
            subtitle_en: '',
            location_bn: '',
            location_en: '',
            modal_title_bn: '',
            modal_title_en: '',
            modal_body_bn: '',
            modal_body_en: '',
            sort_order: 0,
            status: 'published',
            show_in_gallery: true,
            banner_url: null,
            remove_banner: false,
            gallery_items: [],
        },

        init() {
            this.$watch('modalOpen', (isOpen) => {
                ui.setBodyScrollLock(isOpen);
                if (!isOpen) {
                    this.closePopovers();
                    this.revokeAllSlidePreviews();
                }
            });
        },

        makeEmptySlide(overrides = {}) {
            return {
                uid: 'slide-' + (slideUidSeq++),
                id: null,
                media_type: 'photo',
                file_url: null,
                thumbnail_url: null,
                preview_url: null,
                thumb_preview_url: null,
                file_name: '',
                file_size: '',
                thumb_name: '',
                remove_thumbnail: false,
                video_url: '',
                title_bn: '',
                title_en: '',
                description_bn: '',
                description_en: '',
                event_tag_bn: '',
                event_tag_en: '',
                slide_date: '',
                slide_time: '',
                duration: '',
                expanded: false,
                _file: null,
                _thumbFile: null,
                ...overrides,
            };
        },

        revokeAllSlidePreviews() {
            for (const s of (this.form.gallery_items || [])) {
                if (s.preview_url) URL.revokeObjectURL(s.preview_url);
                if (s.thumb_preview_url) URL.revokeObjectURL(s.thumb_preview_url);
            }
        },

        openCreate() {
            this.revokeAllSlidePreviews();
            this.isEditing = false;
            this.submitting = false;
            this.formAction = this.storeUrl;
            this.closePopovers();
            this.clearPickedBanner();
            this.form = {
                slug: '',
                event_date: this.today,
                event_time: '',
                tag_bn: 'অনুষ্ঠান',
                tag_en: 'Event',
                tag_tone: 'emerald',
                date_box_tone: 'emerald',
                title_bn: '',
                title_en: '',
                subtitle_bn: '',
                subtitle_en: '',
                location_bn: '',
                location_en: '',
                modal_title_bn: '',
                modal_title_en: '',
                modal_body_bn: '',
                modal_body_en: '',
                sort_order: 0,
                status: 'published',
                show_in_gallery: true,
                banner_url: null,
                remove_banner: false,
                gallery_items: [],
            };
            this.modalOpen = true;
            this.$nextTick(() => {
                const body = document.getElementById('eventModalBody');
                if (body) body.scrollTop = 0;
            });
        },

        openEdit(id) {
            const e = this.events[id];
            if (!e) return;
            this.revokeAllSlidePreviews();
            this.isEditing = true;
            this.submitting = false;
            this.formAction = e.update_url;
            this.closePopovers();
            this.clearPickedBanner();
            this.form = {
                slug: e.slug,
                event_date: e.event_date,
                event_time: e.event_time || '',
                tag_bn: e.tag_bn,
                tag_en: e.tag_en,
                tag_tone: e.tag_tone,
                date_box_tone: e.date_box_tone,
                title_bn: e.title_bn,
                title_en: e.title_en,
                subtitle_bn: e.subtitle_bn,
                subtitle_en: e.subtitle_en,
                location_bn: e.location_bn || '',
                location_en: e.location_en || '',
                modal_title_bn: e.modal_title_bn || '',
                modal_title_en: e.modal_title_en || '',
                modal_body_bn: e.modal_body_bn,
                modal_body_en: e.modal_body_en,
                sort_order: e.sort_order,
                status: e.status,
                show_in_gallery: e.show_in_gallery !== false,
                banner_url: e.banner_url,
                remove_banner: false,
                gallery_items: (e.gallery_items || []).map((m) => this.makeEmptySlide({
                    id: m.id,
                    media_type: m.media_type === 'video' ? 'video' : 'photo',
                    file_url: m.file_url || null,
                    thumbnail_url: m.thumbnail_url || null,
                    video_url: m.video_url || '',
                    title_bn: m.title_bn || '',
                    title_en: m.title_en || '',
                    description_bn: m.description_bn || '',
                    description_en: m.description_en || '',
                    event_tag_bn: m.event_tag_bn || '',
                    event_tag_en: m.event_tag_en || '',
                    slide_date: m.slide_date || '',
                    slide_time: m.slide_time || '',
                    duration: m.duration || '',
                })),
            };
            this.modalOpen = true;
            this.$nextTick(() => {
                const body = document.getElementById('eventModalBody');
                if (body) body.scrollTop = 0;
            });
        },

        closeModal() {
            this.modalOpen = false;
            this.closePopovers();
            ui.setBodyScrollLock(false);
        },

        closePopovers() {
            this.activeDropdown = null;
            this.datePickerOpen = false;
            this.timePickerOpen = false;
            this.calMonthOpen = false;
        },

        hasOpenPopover() {
            return Boolean(this.activeDropdown || this.datePickerOpen || this.timePickerOpen);
        },

        gallerySummaryLabel() {
            const items = this.form.gallery_items || [];
            if (items.length === 0) return '0 Slides';
            const photos = items.filter(i => i.media_type === 'photo').length;
            const videos = items.filter(i => i.media_type === 'video').length;
            const parts = [];
            if (photos > 0) parts.push(photos + (photos === 1 ? ' Photo' : ' Photos'));
            if (videos > 0) parts.push(videos + (videos === 1 ? ' Video' : ' Videos'));
            return parts.join(' · ');
        },

        onGalleryFilesAdded(event) {
            const files = Array.from(event?.target?.files || []);
            if (files.length === 0) return;

            const remaining = Math.max(0, 30 - this.form.gallery_items.length);
            const accepted = files.slice(0, remaining);

            for (const file of accepted) {
                const isVideo = (file.type || '').startsWith('video/') || /\.(mp4|webm)$/i.test(file.name);
                const previewUrl = isVideo ? null : URL.createObjectURL(file);
                this.form.gallery_items.push(this.makeEmptySlide({
                    media_type: isVideo ? 'video' : 'photo',
                    preview_url: previewUrl,
                    file_name: file.name,
                    file_size: ui.formatBytes(file.size),
                    _file: file,
                }));
            }

            if (event?.target) {
                event.target.value = '';
            }
            this.$nextTick(() => this.syncAllSlideFileInputs());
        },

        addExternalVideoSlide() {
            if (this.form.gallery_items.length >= 30) return;
            this.form.gallery_items.push(this.makeEmptySlide({
                media_type: 'video',
                expanded: false,
            }));
        },

        onReplaceSlideFile(idx, event) {
            const file = event?.target?.files?.[0];
            const slide = this.form.gallery_items[idx];
            if (!file || !slide) return;

            if (slide.preview_url) {
                URL.revokeObjectURL(slide.preview_url);
            }
            slide._file = file;
            slide.file_name = file.name;
            slide.file_size = ui.formatBytes(file.size);
            slide.preview_url = slide.media_type === 'photo' ? URL.createObjectURL(file) : null;

            if (event?.target) {
                event.target.value = '';
            }
            this.$nextTick(() => this.syncAllSlideFileInputs());
        },

        onSlideThumbnailChange(idx, event) {
            const file = event?.target?.files?.[0];
            const slide = this.form.gallery_items[idx];
            if (!file || !slide) return;

            if (slide.thumb_preview_url) {
                URL.revokeObjectURL(slide.thumb_preview_url);
            }
            slide._thumbFile = file;
            slide.thumb_name = file.name;
            slide.remove_thumbnail = false;
            slide.thumb_preview_url = URL.createObjectURL(file);

            if (event?.target) {
                event.target.value = '';
            }
            this.$nextTick(() => this.syncAllSlideFileInputs());
        },

        clearSlideThumbnail(idx) {
            const slide = this.form.gallery_items[idx];
            if (!slide) return;
            if (slide.thumb_preview_url) {
                URL.revokeObjectURL(slide.thumb_preview_url);
            }
            slide._thumbFile = null;
            slide.thumb_preview_url = null;
            slide.thumb_name = '';
            if (slide.thumbnail_url) {
                slide.remove_thumbnail = true;
            }
            this.$nextTick(() => this.syncAllSlideFileInputs());
        },

        moveSlide(idx, delta) {
            const target = idx + delta;
            if (target < 0 || target >= this.form.gallery_items.length) return;
            const copy = [...this.form.gallery_items];
            const [moved] = copy.splice(idx, 1);
            copy.splice(target, 0, moved);
            this.form.gallery_items = copy;
            this.$nextTick(() => this.syncAllSlideFileInputs());
        },

        removeSlide(idx) {
            const slide = this.form.gallery_items[idx];
            if (!slide) return;
            if (slide.preview_url) URL.revokeObjectURL(slide.preview_url);
            if (slide.thumb_preview_url) URL.revokeObjectURL(slide.thumb_preview_url);
            this.form.gallery_items.splice(idx, 1);
            this.$nextTick(() => this.syncAllSlideFileInputs());
        },

        syncAllSlideFileInputs() {
            if (typeof DataTransfer === 'undefined') return;
            for (const slide of this.form.gallery_items) {
                const fileInput = document.querySelector(`[data-slide-file-uid="${slide.uid}"]`);
                if (fileInput) {
                    const dt = new DataTransfer();
                    if (slide._file) dt.items.add(slide._file);
                    fileInput.files = dt.files;
                }
                const thumbInput = document.querySelector(`[data-slide-thumb-uid="${slide.uid}"]`);
                if (thumbInput) {
                    const dtThumb = new DataTransfer();
                    if (slide._thumbFile) dtThumb.items.add(slide._thumbFile);
                    thumbInput.files = dtThumb.files;
                }
            }
        },

        prepareFormSubmit() {
            this.syncAllSlideFileInputs();
            this.submitting = true;
        },

        openTimePicker(triggerEl) {
            if (this.timePickerOpen) {
                this.closePopovers();
                return;
            }
            this.closePopovers();
            const match = (this.form.event_time || '').match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i);
            if (match) {
                this.tpHour = Math.max(1, Math.min(12, parseInt(match[1], 10) || 10));
                this.tpMinute = Math.max(0, Math.min(59, parseInt(match[2], 10) || 0));
                this.tpPeriod = match[3].toUpperCase();
            } else {
                this.tpHour = 10;
                this.tpMinute = 0;
                this.tpPeriod = 'AM';
            }
            this.timePickerOpen = true;
            this.placePopover(triggerEl, 'eventFloatingTimePicker', 256, 170, false);
        },

        applyEventTime() {
            const h = Math.max(1, Math.min(12, parseInt(this.tpHour, 10) || 10));
            const m = Math.max(0, Math.min(59, parseInt(this.tpMinute, 10) || 0));
            this.form.event_time = String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ' ' + this.tpPeriod;
            this.closePopovers();
        },

        clearEventTime() {
            this.form.event_time = '';
            this.closePopovers();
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
            if (this.pickedBannerPreview) {
                URL.revokeObjectURL(this.pickedBannerPreview);
                this.pickedBannerPreview = null;
            }
            const file = event?.target?.files?.[0];
            if (file) {
                this.pickedBannerName = file.name;
                this.pickedBannerSize = ui.formatBytes(file.size);
                this.pickedBannerPreview = URL.createObjectURL(file);
            } else {
                this.pickedBannerName = '';
                this.pickedBannerSize = '';
            }
        },

        clearPickedBanner() {
            if (this.pickedBannerPreview) {
                URL.revokeObjectURL(this.pickedBannerPreview);
                this.pickedBannerPreview = null;
            }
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
