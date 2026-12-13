@extends('tyro-dashboard::layouts.admin')

@section('title', 'Website News & Events')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">News &amp; Events</span>
@endsection

@section('content')
@php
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
        storeUrl: @js(route('website.events.store')),
        today: @js(now()->format('Y-m-d')),
    })" class="w-full space-y-6">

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
            <form method="POST" action="{{ route('website.revalidate') }}" class="inline">
                @csrf
                <input type="hidden" name="scope" value="events">
                <button type="submit"
                        class="inline-flex items-center gap-2 h-11 px-4 rounded-xl bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 hover:border-themeBlue hover:text-themeBlue text-xs font-black uppercase tracking-[0.12em] shadow-sm transition-all cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span>Sync Website</span>
                </button>
            </form>
            @endif

            @if($canManage)
            <button type="button" @click="openCreate()"
                    class="inline-flex items-center gap-2 h-11 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                <span>New Event</span>
            </button>
            @endif
        </div>
    </div>

    @if($errors->any())
    <div class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 p-4 text-sm text-rose-700 dark:text-rose-300">
        <div class="font-bold mb-1">Please fix the following errors:</div>
        <ul class="list-disc pl-5 space-y-0.5 text-xs">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Total Events</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['total']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">All statuses</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Published Live</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['published']) }}</div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Visible on public site</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Drafts</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['draft']) }}</div>
                <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Hidden from public API</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center text-amber-500">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Archived</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['archived']) }}</div>
                <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">Past records</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-gray-100 dark:bg-white/10 flex items-center justify-center text-gray-500 dark:text-gray-300">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
        <form method="GET" action="{{ route('website.events.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-7">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] }}"
                       placeholder="Title, subtitle, tag or slug..."
                       class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
            </div>

            <div class="md:col-span-3">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Status</label>
                <select name="status"
                        class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
                    <option value="">All Statuses</option>
                    <option value="published" {{ $filters['status'] === 'published' ? 'selected' : '' }}>Published</option>
                    <option value="draft" {{ $filters['status'] === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="archived" {{ $filters['status'] === 'archived' ? 'selected' : '' }}>Archived</option>
                </select>
            </div>

            <div class="md:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 h-10 px-4 rounded-xl bg-themeBlue text-white text-xs font-black uppercase tracking-wider hover:opacity-90 transition cursor-pointer">
                    Filter
                </button>
                @if($filters['search'] !== '' || $filters['status'] !== '')
                <a href="{{ route('website.events.index') }}"
                   class="h-10 px-3 rounded-xl border border-gray-200 dark:border-white/10 text-gray-600 dark:text-gray-300 text-xs font-bold flex items-center justify-center hover:bg-gray-50 dark:hover:bg-white/5 !no-underline">
                    Reset
                </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Events Table -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-white/[0.02] text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">
                        <th class="py-3.5 px-5">Event &amp; Tag</th>
                        <th class="py-3.5 px-4">Date &amp; Order</th>
                        <th class="py-3.5 px-4">Banner</th>
                        <th class="py-3.5 px-4">Status</th>
                        @if($canManage)
                        <th class="py-3.5 px-5 text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05] text-sm">
                    @forelse($events as $event)
                    <tr class="hover:bg-gray-50/60 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="py-4 px-5 max-w-md">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300">
                                    {{ $event->tag_en }} · {{ $event->tag_bn }}
                                </span>
                                <span class="text-[11px] font-mono text-gray-400">{{ $event->slug }}</span>
                            </div>
                            <div class="font-bold text-gray-900 dark:text-white leading-snug">{{ $event->title_bn }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $event->title_en }}</div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            <div class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono">
                                {{ $event->event_date?->format('d M Y') }}
                            </div>
                            <div class="text-[11px] text-gray-400 mt-1">Sort Order: <span class="font-mono font-bold">{{ $event->sort_order }}</span></div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            @if($event->banner_path)
                            <a href="{{ route('website.events.banner', $event) }}" target="_blank" rel="noopener noreferrer"
                               class="no-loader inline-flex items-center gap-2 text-xs font-bold text-themeBlue hover:underline !no-underline">
                                <img src="{{ route('website.events.banner', $event) }}" alt="" class="w-12 h-8 object-cover rounded-lg border border-gray-200 dark:border-white/10">
                                <span>Preview</span>
                            </a>
                            @else
                            <span class="text-xs text-gray-400">No Banner</span>
                            @endif
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            @php
                                $statusClasses = match ($event->status) {
                                    'published' => 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300',
                                    'archived'  => 'bg-gray-200 dark:bg-white/10 text-gray-600 dark:text-gray-300',
                                    default     => 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300',
                                };
                            @endphp
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider {{ $statusClasses }}">
                                {{ $event->status }}
                            </span>
                        </td>

                        @if($canManage)
                        <td class="py-4 px-5 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <form method="POST" action="{{ route('website.events.toggle_status', $event) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $event->status === 'published' ? 'draft' : 'published' }}">
                                    <button type="submit"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold border border-gray-200 dark:border-white/10 hover:border-themeGreen hover:text-themeGreen text-gray-600 dark:text-gray-300 transition cursor-pointer">
                                        {{ $event->status === 'published' ? 'Unpublish' : 'Publish' }}
                                    </button>
                                </form>

                                <button type="button" @click="openEdit({{ $event->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-sky-50 dark:bg-themeBlue/15 text-themeBlue hover:opacity-85 transition cursor-pointer">
                                    Edit
                                </button>

                                <form method="POST" action="{{ route('website.events.destroy', $event) }}" class="inline"
                                      onsubmit="return confirm('Delete event {{ addslashes($event->title_en) }} permanently?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 hover:opacity-85 transition cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $canManage ? 5 : 4 }}" class="py-14 px-6 text-center text-gray-400">
                            <div class="font-bold text-gray-600 dark:text-gray-300">No website events found</div>
                            <p class="text-xs mt-1">Create your first bilingual news or event card to publish it via the isolated website API.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($events->hasPages())
        <div class="px-5 py-4 border-t border-gray-100 dark:border-white/[0.06]">
            {{ $events->links() }}
        </div>
        @endif
    </div>

    <!-- Create / Edit Event Modal -->
    @if($canManage)
    <div x-show="modalOpen" x-cloak
         class="fixed inset-0 z-[1200] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
         @keydown.escape.window="modalOpen = false">
        <div @click.away="modalOpen = false"
             class="w-full max-w-4xl max-h-[90vh] overflow-y-auto bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 rounded-3xl shadow-2xl">
            <div class="sticky top-0 z-10 flex items-center justify-between px-6 py-4 bg-white dark:bg-themeNavy border-b border-gray-100 dark:border-white/[0.08]">
                <div>
                    <h2 class="text-lg font-black text-gray-900 dark:text-white" x-text="isEditing ? 'Edit Website Event' : 'Create Website Event'"></h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Bilingual (Bangla &amp; English) news/event card rendered on homepage &amp; notice board.</p>
                </div>
                <button type="button" @click="modalOpen = false"
                        class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-300 flex items-center justify-center hover:bg-gray-200 dark:hover:bg-white/20 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" :action="formAction" enctype="multipart/form-data" class="p-6 space-y-5">
                @csrf
                <template x-if="isEditing">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Event Date *</label>
                        <input type="date" name="event_date" x-model="form.event_date" required
                               class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Slug (Auto-generated if blank)</label>
                        <input type="text" name="slug" x-model="form.slug" placeholder="annual-sports-day-2026"
                               class="w-full h-10 px-3.5 text-xs font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Sort Order *</label>
                        <input type="number" name="sort_order" x-model="form.sort_order" required
                               class="w-full h-10 px-3 text-xs font-mono font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Tag (Bangla) *</label>
                        <input type="text" name="tag_bn" x-model="form.tag_bn" required placeholder="অনুষ্ঠান"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Tag (English) *</label>
                        <input type="text" name="tag_en" x-model="form.tag_en" required placeholder="Ceremony"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Tag Tone *</label>
                        <select name="tag_tone" x-model="form.tag_tone" required
                                class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                            @foreach(\App\Models\Website\WebEvent::TAG_TONES as $tone)
                                <option value="{{ $tone }}">{{ ucfirst($tone) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Date Box Tone *</label>
                        <select name="date_box_tone" x-model="form.date_box_tone" required
                                class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                            @foreach(\App\Models\Website\WebEvent::DATE_BOX_TONES as $tone)
                                <option value="{{ $tone }}">{{ ucfirst($tone) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Title (Bangla) *</label>
                        <input type="text" name="title_bn" x-model="form.title_bn" required
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Title (English) *</label>
                        <input type="text" name="title_en" x-model="form.title_en" required
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Subtitle (Bangla) *</label>
                        <input type="text" name="subtitle_bn" x-model="form.subtitle_bn" required
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Subtitle (English) *</label>
                        <input type="text" name="subtitle_en" x-model="form.subtitle_en" required
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Modal Heading (Bangla, Optional)</label>
                        <input type="text" name="modal_title_bn" x-model="form.modal_title_bn" placeholder="Defaults to Title (Bangla)"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Modal Heading (English, Optional)</label>
                        <input type="text" name="modal_title_en" x-model="form.modal_title_en" placeholder="Defaults to Title (English)"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Full Details / Modal Body (Bangla) *</label>
                        <textarea name="modal_body_bn" x-model="form.modal_body_bn" rows="4" required
                                  class="w-full p-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Full Details / Modal Body (English) *</label>
                        <textarea name="modal_body_en" x-model="form.modal_body_en" rows="4" required
                                  class="w-full p-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none"></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                    <div class="md:col-span-8">
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Event Banner Image (Optional, JPG/PNG/WebP, Max 5 MB)</label>
                        <input type="file" name="banner" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                               class="w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-sky-50 file:text-themeBlue hover:file:bg-sky-100">
                        <template x-if="isEditing && form.banner_url">
                            <div class="mt-2 flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-gray-50 dark:bg-white/5 text-xs">
                                <a :href="form.banner_url" target="_blank" rel="noopener noreferrer" class="no-loader inline-flex items-center gap-2 text-themeBlue font-bold">
                                    <img :src="form.banner_url" alt="" class="w-10 h-7 object-cover rounded">
                                    <span>View Current Banner</span>
                                </a>
                                <label class="inline-flex items-center gap-1.5 text-rose-500 font-bold cursor-pointer shrink-0">
                                    <input type="checkbox" name="remove_banner" value="1" x-model="form.remove_banner" class="rounded">
                                    <span>Remove</span>
                                </label>
                            </div>
                        </template>
                    </div>

                    <div class="md:col-span-4">
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Status *</label>
                        <select name="status" x-model="form.status" required
                                class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-white/[0.08]">
                    <button type="button" @click="modalOpen = false"
                            class="h-10 px-5 rounded-xl border border-gray-200 dark:border-white/10 text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-white/5 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="h-10 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-wider shadow-md hover:shadow-lg transition cursor-pointer"
                            x-text="isEditing ? 'Update Event' : 'Save Event'">
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function webEventsConsole(config) {
    return {
        events: config.events || {},
        storeUrl: config.storeUrl,
        today: config.today,
        modalOpen: false,
        isEditing: false,
        formAction: config.storeUrl,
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
        openCreate() {
            this.isEditing = false;
            this.formAction = this.storeUrl;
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
    };
}
</script>
@endpush
@endsection
