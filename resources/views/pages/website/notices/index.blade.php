@extends('tyro-dashboard::layouts.admin')

@section('title', 'Website Notices')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">Notices</span>
@endsection

@section('content')
@php
    $categoryMeta = \App\Models\Website\WebNotice::CATEGORY_LABELS;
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
        storeUrl: @js(route('website.notices.store')),
        today: @js(now()->format('Y-m-d')),
    })" class="w-full space-y-6">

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
            <form method="POST" action="{{ route('website.revalidate') }}" class="inline">
                @csrf
                <input type="hidden" name="scope" value="notices">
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
                <span>New Notice</span>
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
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Total Notices</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['total']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">All statuses</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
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
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Live Urgent</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($stats['urgent']) }}</div>
                <div class="text-[11px] font-semibold text-rose-500 dark:text-rose-400 mt-0.5">Immediate cache expiry</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-rose-50 dark:bg-rose-500/15 flex items-center justify-center text-rose-500">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
        <form method="GET" action="{{ route('website.notices.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] }}"
                       placeholder="Memo no, Bangla/English title or summary..."
                       class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
            </div>

            <div class="md:col-span-3">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Category</label>
                <select name="category"
                        class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
                    <option value="">All Categories</option>
                    @foreach($categoryMeta as $catKey => $labels)
                        <option value="{{ $catKey }}" {{ $filters['category'] === $catKey ? 'selected' : '' }}>
                            {{ $labels['en'] }} ({{ $labels['bn'] }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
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
                @if($filters['search'] !== '' || $filters['category'] !== '' || $filters['status'] !== '')
                <a href="{{ route('website.notices.index') }}"
                   class="h-10 px-3 rounded-xl border border-gray-200 dark:border-white/10 text-gray-600 dark:text-gray-300 text-xs font-bold flex items-center justify-center hover:bg-gray-50 dark:hover:bg-white/5 !no-underline">
                    Reset
                </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Notices Table -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-white/[0.02] text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">
                        <th class="py-3.5 px-5">Notice &amp; Memo</th>
                        <th class="py-3.5 px-4">Category &amp; Date</th>
                        <th class="py-3.5 px-4">PDF Attachment</th>
                        <th class="py-3.5 px-4">Status</th>
                        @if($canManage)
                        <th class="py-3.5 px-5 text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05] text-sm">
                    @forelse($notices as $notice)
                    <tr class="hover:bg-gray-50/60 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="py-4 px-5 max-w-md">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                <span class="text-[11px] font-mono font-bold px-2 py-0.5 rounded-md bg-gray-100 dark:bg-white/10 text-gray-700 dark:text-gray-200">
                                    {{ $notice->memo_no }}
                                </span>
                                @if($notice->is_pinned)
                                <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300">Pinned</span>
                                @endif
                                @if($notice->is_urgent)
                                <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300">Urgent</span>
                                @endif
                            </div>
                            <div class="font-bold text-gray-900 dark:text-white leading-snug">{{ $notice->title_bn }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $notice->title_en }}</div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            @php $cat = $notice->categoryLabel(); @endphp
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-50 dark:bg-themeBlue/15 text-themeBlue">
                                {{ $cat['en'] }} · {{ $cat['bn'] }}
                            </span>
                            <div class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-1.5 font-mono">
                                {{ $notice->notice_date?->format('d M Y') }}
                            </div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            @if($notice->attachment_path)
                            <a href="{{ route('website.notices.attachment', $notice) }}" target="_blank" rel="noopener noreferrer"
                               class="no-loader inline-flex items-center gap-1.5 text-xs font-bold text-themeBlue hover:underline !no-underline">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                <span class="max-w-[160px] truncate">{{ $notice->attachment_name ?? 'PDF File' }}</span>
                                @if($notice->formattedFileSize())
                                <span class="text-[10px] text-gray-400">({{ $notice->formattedFileSize() }})</span>
                                @endif
                            </a>
                            @else
                            <span class="text-xs text-gray-400">No PDF</span>
                            @endif
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            @php
                                $statusClasses = match ($notice->status) {
                                    'published' => 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300',
                                    'archived'  => 'bg-gray-200 dark:bg-white/10 text-gray-600 dark:text-gray-300',
                                    default     => 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300',
                                };
                            @endphp
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider {{ $statusClasses }}">
                                {{ $notice->status }}
                            </span>
                        </td>

                        @if($canManage)
                        <td class="py-4 px-5 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <form method="POST" action="{{ route('website.notices.toggle_status', $notice) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $notice->status === 'published' ? 'draft' : 'published' }}">
                                    <button type="submit"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold border border-gray-200 dark:border-white/10 hover:border-themeGreen hover:text-themeGreen text-gray-600 dark:text-gray-300 transition cursor-pointer">
                                        {{ $notice->status === 'published' ? 'Unpublish' : 'Publish' }}
                                    </button>
                                </form>

                                <button type="button" @click="openEdit({{ $notice->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-sky-50 dark:bg-themeBlue/15 text-themeBlue hover:opacity-85 transition cursor-pointer">
                                    Edit
                                </button>

                                <form method="POST" action="{{ route('website.notices.destroy', $notice) }}" class="inline"
                                      onsubmit="return confirm('Delete notice {{ addslashes($notice->memo_no) }} permanently?');">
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
                            <div class="font-bold text-gray-600 dark:text-gray-300">No website notices found</div>
                            <p class="text-xs mt-1">Create your first bilingual notice to publish it via the isolated website API.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($notices->hasPages())
        <div class="px-5 py-4 border-t border-gray-100 dark:border-white/[0.06]">
            {{ $notices->links() }}
        </div>
        @endif
    </div>

    <!-- Create / Edit Notice Modal -->
    @if($canManage)
    <div x-show="modalOpen" x-cloak
         class="fixed inset-0 z-[1200] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
         @keydown.escape.window="modalOpen = false">
        <div @click.away="modalOpen = false"
             class="w-full max-w-4xl max-h-[90vh] overflow-y-auto bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 rounded-3xl shadow-2xl">
            <div class="sticky top-0 z-10 flex items-center justify-between px-6 py-4 bg-white dark:bg-themeNavy border-b border-gray-100 dark:border-white/[0.08]">
                <div>
                    <h2 class="text-lg font-black text-gray-900 dark:text-white" x-text="isEditing ? 'Edit Website Notice' : 'Create Website Notice'"></h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Bilingual (Bangla &amp; English) fields synced strictly to the public website.</p>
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
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Memo Number *</label>
                        <input type="text" name="memo_no" x-model="form.memo_no" required placeholder="MACS/ADMIN/2026/001"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Category *</label>
                        <select name="category" x-model="form.category" required
                                class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                            @foreach($categoryMeta as $catKey => $labels)
                                <option value="{{ $catKey }}">{{ $labels['en'] }} ({{ $labels['bn'] }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Notice Date *</label>
                        <input type="date" name="notice_date" x-model="form.notice_date" required
                               class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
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
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Issued By (Bangla) *</label>
                        <input type="text" name="issued_by_bn" x-model="form.issued_by_bn" required placeholder="অধ্যক্ষের কার্যালয়"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Issued By (English) *</label>
                        <input type="text" name="issued_by_en" x-model="form.issued_by_en" required placeholder="Office of the Principal"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Target Audience (Bangla) *</label>
                        <input type="text" name="target_audience_bn" x-model="form.target_audience_bn" required placeholder="সকল শিক্ষার্থী ও অভিভাবক"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Target Audience (English) *</label>
                        <input type="text" name="target_audience_en" x-model="form.target_audience_en" required placeholder="All Students & Guardians"
                               class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Summary (Bangla) *</label>
                        <textarea name="summary_bn" x-model="form.summary_bn" rows="3" required
                                  class="w-full p-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Summary (English) *</label>
                        <textarea name="summary_en" x-model="form.summary_en" rows="3" required
                                  class="w-full p-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none"></textarea>
                    </div>
                </div>

                <!-- Dynamic Bullet Details (BN / EN pairs) -->
                <div class="rounded-2xl border border-gray-200/80 dark:border-white/10 p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs font-black uppercase tracking-wider text-gray-700 dark:text-gray-200">Detailed Points (Optional)</div>
                            <div class="text-[11px] text-gray-400">Rendered as bullet points inside the website notice details modal.</div>
                        </div>
                        <button type="button" @click="addDetailRow()"
                                class="px-3 py-1.5 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue text-xs font-bold hover:opacity-85 cursor-pointer">
                            + Add Point
                        </button>
                    </div>

                    <template x-for="(row, idx) in form.details" :key="idx">
                        <div class="grid grid-cols-1 md:grid-cols-11 gap-2 items-center">
                            <input type="text" name="details_bn[]" x-model="row.bn" placeholder="বাংলা বিবরণ..."
                                   class="md:col-span-5 h-9 px-3 text-xs font-medium rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-themeDark text-gray-900 dark:text-white">
                            <input type="text" name="details_en[]" x-model="row.en" placeholder="English detail..."
                                   class="md:col-span-5 h-9 px-3 text-xs font-medium rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-themeDark text-gray-900 dark:text-white">
                            <button type="button" @click="removeDetailRow(idx)"
                                    class="md:col-span-1 h-9 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-500 text-xs font-black hover:opacity-80 cursor-pointer">
                                &times;
                            </button>
                        </div>
                    </template>
                </div>

                <!-- Attachment, Flags & Status -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                    <div class="md:col-span-6">
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">PDF Attachment (Optional, Max 10 MB)</label>
                        <input type="file" name="attachment" accept="application/pdf,.pdf"
                               class="w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-sky-50 file:text-themeBlue hover:file:bg-sky-100">
                        <template x-if="isEditing && form.attachment_name">
                            <div class="mt-2 flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-gray-50 dark:bg-white/5 text-xs">
                                <a :href="form.attachment_url" target="_blank" rel="noopener noreferrer" class="no-loader text-themeBlue font-bold truncate" x-text="form.attachment_name"></a>
                                <label class="inline-flex items-center gap-1.5 text-rose-500 font-bold cursor-pointer shrink-0">
                                    <input type="checkbox" name="remove_attachment" value="1" x-model="form.remove_attachment" class="rounded">
                                    <span>Remove</span>
                                </label>
                            </div>
                        </template>
                    </div>

                    <div class="md:col-span-3">
                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">Status *</label>
                        <select name="status" x-model="form.status" required
                                class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>

                    <div class="md:col-span-3 pt-5 space-y-2">
                        <label class="flex items-center gap-2 text-xs font-bold text-gray-700 dark:text-gray-200 cursor-pointer">
                            <input type="checkbox" name="is_pinned" value="1" x-model="form.is_pinned" class="rounded text-themeBlue">
                            <span>Pin to Top</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs font-bold text-rose-600 dark:text-rose-400 cursor-pointer">
                            <input type="checkbox" name="is_urgent" value="1" x-model="form.is_urgent" class="rounded text-rose-500">
                            <span>Mark Urgent (Instant Sync)</span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-white/[0.08]">
                    <button type="button" @click="modalOpen = false"
                            class="h-10 px-5 rounded-xl border border-gray-200 dark:border-white/10 text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-white/5 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="h-10 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-wider shadow-md hover:shadow-lg transition cursor-pointer"
                            x-text="isEditing ? 'Update Notice' : 'Save Notice'">
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function webNoticesConsole(config) {
    return {
        notices: config.notices || {},
        storeUrl: config.storeUrl,
        today: config.today,
        modalOpen: false,
        isEditing: false,
        formAction: config.storeUrl,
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
        openCreate() {
            this.isEditing = false;
            this.formAction = this.storeUrl;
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
