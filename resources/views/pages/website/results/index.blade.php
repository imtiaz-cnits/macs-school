@extends('tyro-dashboard::layouts.admin')

@section('title', 'Published Portal Results')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">Published Results</span>
@endsection

@section('content')
@php
    $summary = $matrix['summary'] ?? [
        'totalClasses'          => 0,
        'publishedCount'        => 0,
        'readyCount'            => 0,
        'readyUnpublishedCount' => 0,
        'incompleteCount'       => 0,
        'noMarksCount'          => 0,
    ];
    $rows = $matrix['rows'] ?? [];
    $readyUnpublishedClasses = $matrix['readyUnpublishedClasses'] ?? [];
    $rowPayloads = collect($rows)->mapWithKeys(static fn (array $r): array => [
        $r['classId'] => [
            'classId'                => $r['classId'],
            'className'              => $r['className'],
            'activeStudentsCount'    => $r['activeStudentsCount'],
            'studentsWithMarksCount' => $r['studentsWithMarksCount'],
            'scheduledSubjectsCount' => $r['scheduledSubjectsCount'],
            'subjectsWithMarksCount' => $r['subjectsWithMarksCount'],
            'totalMarkRows'          => $r['totalMarkRows'],
            'zeroOrAbsentCount'      => $r['zeroOrAbsentCount'],
            'studentCoveragePercent' => $r['studentCoveragePercent'],
            'subjectCoveragePercent' => $r['subjectCoveragePercent'],
            'readinessStatus'        => $r['readinessStatus'],
            'isPublished'            => $r['isPublished'],
            'publishNote'            => $r['publishNote'] ?? '',
        ],
    ])->all();
@endphp

<div x-data="webResultPublishConsole({
        rows: @js($rowPayloads),
        examName: @js($selectedExam?->name ?? ''),
    })" class="w-full space-y-6">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <circle cx="12" cy="8" r="6"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/>
                </svg>
                <span>Published Portal Results</span>
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Controls which completed exam results are visible on the Student Portal (changes apply immediately; isolated <code class="text-xs font-mono">web_published_results</code> registry).
            </p>
        </div>

        @if($canManage && $selectedExam)
        <div class="flex flex-wrap items-center gap-3 shrink-0">
            <button type="button"
                    @click="openBulkPublish()"
                    @if($summary['readyUnpublishedCount'] === 0) disabled @endif
                    class="inline-flex items-center gap-2 h-11 px-5 rounded-xl text-xs font-black uppercase tracking-[0.14em] shadow-md transition-all {{ $summary['readyUnpublishedCount'] > 0 ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white hover:shadow-lg hover:-translate-y-0.5 cursor-pointer active:scale-95' : 'bg-gray-200 dark:bg-white/10 text-gray-400 dark:text-gray-500 cursor-not-allowed shadow-none' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Publish All Ready Classes ({{ $summary['readyUnpublishedCount'] }})</span>
            </button>
        </div>
        @endif
    </div>

    @if($errors->any())
    <div class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 p-4 text-sm text-rose-700 dark:text-rose-300">
        <div class="font-bold mb-1">Action could not be completed:</div>
        <ul class="list-disc pl-5 space-y-0.5 text-xs">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Filter Bar -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm">
        <form method="GET" action="{{ route('website.results.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-4">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Session Year</label>
                <select name="session_year_id" onchange="this.form.submit()"
                        class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
                    <option value="">All Session Years</option>
                    @foreach($sessionYears as $session)
                        <option value="{{ $session->id }}" {{ (int) $selectedSessionId === (int) $session->id ? 'selected' : '' }}>
                            {{ $session->session_name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-6">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5">Examination</label>
                <select name="exam_id" onchange="this.form.submit()"
                        class="w-full h-10 px-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-900 dark:text-gray-100 focus:outline-none focus:border-themeBlue">
                    @forelse($exams as $examOption)
                        <option value="{{ $examOption->id }}" {{ $selectedExam && (int) $selectedExam->id === (int) $examOption->id ? 'selected' : '' }}>
                            {{ $examOption->name }}@if($examOption->sessionYear) ({{ $examOption->sessionYear->session_name }})@endif
                        </option>
                    @empty
                        <option value="">No examinations found</option>
                    @endforelse
                </select>
            </div>

            <div class="md:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 h-10 px-4 rounded-xl bg-themeBlue text-white text-xs font-black uppercase tracking-wider hover:opacity-90 transition cursor-pointer">
                    Load Matrix
                </button>
            </div>
        </form>
    </div>

    @if($selectedExam && $matrix !== null)
    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Published Classes</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">
                    {{ number_format($summary['publishedCount']) }}
                    <span class="text-sm font-bold text-gray-400">/ {{ number_format($summary['totalClasses']) }}</span>
                </div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Live on Student Portal</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Ready to Publish</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($summary['readyUnpublishedCount']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">{{ number_format($summary['readyCount']) }} ready total</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Incomplete / Draft</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($summary['incompleteCount']) }}</div>
                <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Partial marks entered</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center text-amber-500">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">No Marks</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1 font-mono">{{ number_format($summary['noMarksCount']) }}</div>
                <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">Cannot be published</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-gray-100 dark:bg-white/10 flex items-center justify-center text-gray-500 dark:text-gray-400">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            </div>
        </div>
    </div>

    <!-- Class-wise Readiness & Publication Matrix -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-sm font-black text-gray-900 dark:text-white">
                    {{ $selectedExam->name }} — Class-Wise Readiness Matrix
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Ready requires &ge; 80% active student coverage and all scheduled subjects entered. Unpublished classes remain strictly hidden from both Exam Results and Avg GPA on <code class="font-mono text-[11px]">/portal</code>.
                </p>
            </div>
            @if(!$canManage)
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-white/10 text-gray-600 dark:text-gray-300 shrink-0">
                View Only Access
            </span>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-white/[0.02] text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">
                        <th class="py-3.5 px-5">Class</th>
                        <th class="py-3.5 px-4">Students (Marks / Active)</th>
                        <th class="py-3.5 px-4">Subjects (Entered / Scheduled)</th>
                        <th class="py-3.5 px-4">Mark Rows &amp; Zero/Absent</th>
                        <th class="py-3.5 px-4">Readiness</th>
                        <th class="py-3.5 px-4">Portal Status</th>
                        <th class="py-3.5 px-5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05] text-sm">
                    @forelse($rows as $row)
                    <tr class="hover:bg-gray-50/60 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="py-4 px-5 whitespace-nowrap">
                            <div class="font-bold text-gray-900 dark:text-white">{{ $row['className'] }}</div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            <div class="flex items-center gap-2 font-mono text-xs font-bold text-gray-900 dark:text-white">
                                <span>{{ number_format($row['studentsWithMarksCount']) }} / {{ number_format($row['activeStudentsCount']) }}</span>
                                <span class="text-[11px] font-semibold {{ $row['studentCoveragePercent'] >= 80 ? 'text-themeGreen' : ($row['studentsWithMarksCount'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400') }}">
                                    ({{ number_format($row['studentCoveragePercent'], 1) }}%)
                                </span>
                            </div>
                            <div class="w-28 h-1.5 rounded-full bg-gray-100 dark:bg-white/10 mt-1.5 overflow-hidden">
                                <div class="h-full rounded-full {{ $row['studentCoveragePercent'] >= 80 ? 'bg-themeGreen' : ($row['studentsWithMarksCount'] > 0 ? 'bg-amber-500' : 'bg-gray-300 dark:bg-gray-700') }}"
                                     style="width: {{ min(100, max(0, $row['studentCoveragePercent'])) }}%"></div>
                            </div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            <div class="font-mono text-xs font-bold text-gray-900 dark:text-white">
                                {{ number_format($row['subjectsWithMarksCount']) }}
                                @if($row['scheduledSubjectsCount'] > 0)
                                    / {{ number_format($row['scheduledSubjectsCount']) }}
                                    <span class="text-[11px] font-semibold {{ $row['subjectsWithMarksCount'] >= $row['scheduledSubjectsCount'] ? 'text-themeGreen' : 'text-amber-600 dark:text-amber-400' }}">
                                        ({{ number_format($row['subjectCoveragePercent'], 1) }}%)
                                    </span>
                                @else
                                    <span class="text-[11px] font-medium text-gray-400">(no schedule)</span>
                                @endif
                            </div>
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            <div class="font-mono text-xs font-bold text-gray-800 dark:text-gray-200">
                                {{ number_format($row['totalMarkRows']) }} rows
                            </div>
                            @if($row['zeroOrAbsentCount'] > 0)
                            <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">
                                {{ number_format($row['zeroOrAbsentCount']) }} zero / absent
                            </div>
                            @elseif($row['totalMarkRows'] > 0)
                            <div class="text-[11px] font-medium text-gray-400 mt-0.5">0 zero / absent</div>
                            @endif
                        </td>

                        <td class="py-4 px-4 whitespace-nowrap">
                            @if($row['readinessStatus'] === 'ready')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Ready
                                </span>
                            @elseif($row['readinessStatus'] === 'incomplete')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    Incomplete
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                                    No Marks
                                </span>
                            @endif
                        </td>

                        <td class="py-4 px-4">
                            @if($row['isPublished'])
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300">
                                    Published
                                </span>
                                <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">
                                    @if($row['publishedAtFormatted'])
                                        {{ $row['publishedAtFormatted'] }}
                                    @endif
                                    @if($row['publishedByName'])
                                        · by <span class="font-semibold">{{ $row['publishedByName'] }}</span>
                                    @endif
                                </div>
                                @if(!empty($row['publishNote']))
                                <div class="text-[11px] text-gray-400 dark:text-gray-500 mt-0.5 max-w-xs truncate" title="{{ $row['publishNote'] }}">
                                    Note: {{ $row['publishNote'] }}
                                </div>
                                @endif
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider bg-gray-100 dark:bg-white/10 text-gray-600 dark:text-gray-300">
                                    Hidden
                                </span>
                                @if($row['unpublishedAtFormatted'])
                                <div class="text-[11px] text-gray-400 dark:text-gray-500 mt-1">
                                    Unpublished {{ $row['unpublishedAtFormatted'] }}
                                    @if($row['unpublishedByName'])
                                        · {{ $row['unpublishedByName'] }}
                                    @endif
                                </div>
                                @endif
                            @endif
                        </td>

                        <td class="py-4 px-5 whitespace-nowrap text-right">
                            @if(!$canManage)
                                <span class="text-[11px] font-semibold text-gray-400">Read-Only</span>
                            @elseif($row['isPublished'])
                                <button type="button" @click="openUnpublish({{ $row['classId'] }})"
                                        class="px-3 py-1.5 rounded-lg text-[11px] font-black uppercase tracking-wider bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 hover:bg-rose-100 dark:hover:bg-rose-500/25 transition cursor-pointer">
                                    Unpublish
                                </button>
                            @elseif($row['readinessStatus'] === 'no_marks')
                                <button type="button" disabled
                                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold uppercase tracking-wider bg-gray-100 dark:bg-white/5 text-gray-400 dark:text-gray-600 cursor-not-allowed">
                                    Publish
                                </button>
                            @elseif($row['readinessStatus'] === 'incomplete')
                                <button type="button" @click="openPublish({{ $row['classId'] }})"
                                        class="px-3 py-1.5 rounded-lg text-[11px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 hover:bg-amber-100 dark:hover:bg-amber-500/25 transition cursor-pointer">
                                    Publish (Incomplete)
                                </button>
                            @else
                                <button type="button" @click="openPublish({{ $row['classId'] }})"
                                        class="px-3.5 py-1.5 rounded-lg text-[11px] font-black uppercase tracking-wider bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition cursor-pointer">
                                    Publish
                                </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-14 px-6 text-center text-gray-400">
                            <div class="font-bold text-gray-600 dark:text-gray-300">No classes found</div>
                            <p class="text-xs mt-1">Create academic classes first to manage result publications.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @else
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-12 text-center shadow-sm">
        <div class="text-base font-black text-gray-700 dark:text-gray-200">No Examinations Found</div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
            Create an examination in Exam Management or clear the session year filter to manage Student Portal result publication.
        </p>
    </div>
    @endif

    @if($canManage && $selectedExam)
    <!-- Single-Class Publish Modal -->
    <div x-show="publishModalOpen" x-cloak
         class="fixed inset-0 z-[1200] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
         @keydown.escape.window="publishModalOpen = false">
        <div @click.away="publishModalOpen = false"
             class="w-full max-w-lg bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 rounded-3xl shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.08]">
                <div>
                    <h2 class="text-lg font-black text-gray-900 dark:text-white">Publish Class Results</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        <span x-text="examName"></span> · Class <span class="font-bold" x-text="activeRow?.className"></span>
                    </p>
                </div>
                <button type="button" @click="publishModalOpen = false"
                        class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-300 flex items-center justify-center hover:bg-gray-200 dark:hover:bg-white/20 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('website.results.publish') }}" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                <input type="hidden" name="class_id" :value="activeRow?.classId ?? ''">
                @if($selectedSessionId)
                <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                @endif

                <div class="grid grid-cols-2 gap-3 rounded-2xl bg-gray-50 dark:bg-themeDark p-3.5 text-xs">
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-wider text-gray-400">Students w/ Marks</div>
                        <div class="font-mono font-bold text-gray-900 dark:text-white mt-0.5">
                            <span x-text="activeRow?.studentsWithMarksCount"></span> / <span x-text="activeRow?.activeStudentsCount"></span>
                            (<span x-text="activeRow?.studentCoveragePercent"></span>%)
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-wider text-gray-400">Subjects Entered</div>
                        <div class="font-mono font-bold text-gray-900 dark:text-white mt-0.5">
                            <span x-text="activeRow?.subjectsWithMarksCount"></span> / <span x-text="activeRow?.scheduledSubjectsCount"></span>
                            (<span x-text="activeRow?.subjectCoveragePercent"></span>%)
                        </div>
                    </div>
                </div>

                <!-- Incomplete Warning Banner -->
                <template x-if="activeRow && activeRow.readinessStatus === 'incomplete'">
                    <div class="rounded-2xl border border-amber-300 dark:border-amber-500/40 bg-amber-50 dark:bg-amber-500/10 p-4 space-y-3">
                        <div class="flex items-start gap-2.5 text-amber-800 dark:text-amber-200">
                            <svg class="w-5 h-5 shrink-0 mt-0.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                            </svg>
                            <div class="text-xs leading-relaxed">
                                <div class="font-black uppercase tracking-wider text-[11px]">Warning: Incomplete Marks Detected</div>
                                <p class="mt-1">
                                    Only <strong x-text="activeRow.studentsWithMarksCount"></strong> of <strong x-text="activeRow.activeStudentsCount"></strong> active students
                                    and <strong x-text="activeRow.subjectsWithMarksCount"></strong> of <strong x-text="activeRow.scheduledSubjectsCount"></strong> scheduled subjects have marks entered
                                    (<strong x-text="activeRow.zeroOrAbsentCount"></strong> zero/absent row(s)).
                                    Publishing now may show unfinished or failed results on the Student Portal.
                                </p>
                            </div>
                        </div>

                        <label class="flex items-start gap-2.5 cursor-pointer text-xs font-bold text-amber-900 dark:text-amber-100">
                            <input type="checkbox" name="confirm_incomplete" value="1" x-model="confirmIncomplete"
                                   class="mt-0.5 rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                            <span>I understand marks are incomplete and still want to publish this class to the Student Portal.</span>
                        </label>
                    </div>
                </template>

                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                        Internal Note (Optional — never shown to students)
                    </label>
                    <input type="text" name="publish_note" x-model="note" maxlength="255"
                           placeholder="e.g., Verified by Principal & Exam Controller"
                           class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button type="button" @click="publishModalOpen = false"
                            class="h-10 px-4 rounded-xl border border-gray-200 dark:border-white/10 text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-white/5 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            :disabled="activeRow && activeRow.readinessStatus === 'incomplete' && !confirmIncomplete"
                            :class="(activeRow && activeRow.readinessStatus === 'incomplete' && !confirmIncomplete) ? 'opacity-50 cursor-not-allowed bg-amber-500' : (activeRow && activeRow.readinessStatus === 'incomplete' ? 'bg-amber-600 hover:bg-amber-700 cursor-pointer' : 'bg-emerald-600 hover:bg-emerald-700 cursor-pointer')"
                            class="h-10 px-5 rounded-xl text-white text-xs font-black uppercase tracking-wider shadow-sm transition">
                        Confirm Publish
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Single-Class Unpublish Modal -->
    <div x-show="unpublishModalOpen" x-cloak
         class="fixed inset-0 z-[1200] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
         @keydown.escape.window="unpublishModalOpen = false">
        <div @click.away="unpublishModalOpen = false"
             class="w-full max-w-md bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 rounded-3xl shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.08]">
                <div>
                    <h2 class="text-lg font-black text-rose-600 dark:text-rose-400">Unpublish Class Results</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        <span x-text="examName"></span> · Class <span class="font-bold" x-text="activeRow?.className"></span>
                    </p>
                </div>
                <button type="button" @click="unpublishModalOpen = false"
                        class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-300 flex items-center justify-center hover:bg-gray-200 dark:hover:bg-white/20 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('website.results.unpublish') }}" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                <input type="hidden" name="class_id" :value="activeRow?.classId ?? ''">
                @if($selectedSessionId)
                <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                @endif

                <div class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 p-4 text-xs text-rose-800 dark:text-rose-200 leading-relaxed">
                    Students in <strong>Class <span x-text="activeRow?.className"></span></strong> will <strong>immediately</strong> stop seeing
                    <strong x-text="examName"></strong> on the Student Portal, and it will be excluded from their Avg GPA KPI. ERP marks remain completely untouched.
                </div>

                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                        Reason / Internal Note (Optional)
                    </label>
                    <input type="text" name="publish_note" x-model="note" maxlength="255"
                           placeholder="e.g., Rechecking Math marks"
                           class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-rose-500 focus:outline-none">
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button type="button" @click="unpublishModalOpen = false"
                            class="h-10 px-4 rounded-xl border border-gray-200 dark:border-white/10 text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-white/5 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="h-10 px-5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-black uppercase tracking-wider shadow-sm transition cursor-pointer">
                        Confirm Unpublish
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Publish Ready Classes Modal -->
    <div x-show="bulkModalOpen" x-cloak
         class="fixed inset-0 z-[1200] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
         @keydown.escape.window="bulkModalOpen = false">
        <div @click.away="bulkModalOpen = false"
             class="w-full max-w-lg bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 rounded-3xl shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.08]">
                <div>
                    <h2 class="text-lg font-black text-gray-900 dark:text-white">Publish All Ready Classes</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $selectedExam->name }}</p>
                </div>
                <button type="button" @click="bulkModalOpen = false"
                        class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-300 flex items-center justify-center hover:bg-gray-200 dark:hover:bg-white/20 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('website.results.bulk-publish') }}" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                @if($selectedSessionId)
                <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                @endif

                <div class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                    The following <strong>{{ count($readyUnpublishedClasses) }}</strong> ready class(es) will be published immediately to the Student Portal:
                </div>

                <div class="max-h-48 overflow-y-auto rounded-2xl border border-gray-100 dark:border-white/10 divide-y divide-gray-100 dark:divide-white/[0.06] bg-gray-50/70 dark:bg-themeDark">
                    @foreach($readyUnpublishedClasses as $readyCls)
                    <div class="px-3.5 py-2 flex items-center justify-between text-xs">
                        <span class="font-bold text-gray-900 dark:text-white">{{ $readyCls['className'] }}</span>
                        <span class="font-mono text-[11px] text-gray-500 dark:text-gray-400">
                            {{ $readyCls['studentsWithMarksCount'] }}/{{ $readyCls['activeStudentsCount'] }} students · {{ $readyCls['subjectsWithMarksCount'] }}/{{ $readyCls['scheduledSubjectsCount'] }} subjects
                        </span>
                    </div>
                    @endforeach
                </div>

                @if($summary['incompleteCount'] > 0 || $summary['noMarksCount'] > 0)
                <div class="rounded-xl bg-sky-50 dark:bg-themeBlue/10 border border-sky-200 dark:border-themeBlue/30 px-3.5 py-2.5 text-[11px] font-semibold text-sky-800 dark:text-sky-200">
                    Safety Guarantee: {{ $summary['incompleteCount'] }} incomplete class(es) and {{ $summary['noMarksCount'] }} no-marks class(es) will NOT be published.
                </div>
                @endif

                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1">
                        Internal Note (Optional)
                    </label>
                    <input type="text" name="publish_note" x-model="bulkNote" maxlength="255"
                           placeholder="e.g., Official term result release"
                           class="w-full h-10 px-3.5 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-themeDark text-gray-900 dark:text-white focus:border-themeBlue focus:outline-none">
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button type="button" @click="bulkModalOpen = false"
                            class="h-10 px-4 rounded-xl border border-gray-200 dark:border-white/10 text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-white/5 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="h-10 px-5 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-wider shadow-sm hover:opacity-95 transition cursor-pointer">
                        Publish {{ count($readyUnpublishedClasses) }} Class(es)
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function webResultPublishConsole(config) {
    return {
        rows: config.rows || {},
        examName: config.examName || '',
        publishModalOpen: false,
        unpublishModalOpen: false,
        bulkModalOpen: false,
        activeRow: null,
        confirmIncomplete: false,
        note: '',
        bulkNote: '',
        openPublish(classId) {
            const row = this.rows[classId];
            if (!row || row.readinessStatus === 'no_marks') return;
            this.activeRow = row;
            this.confirmIncomplete = false;
            this.note = '';
            this.publishModalOpen = true;
        },
        openUnpublish(classId) {
            const row = this.rows[classId];
            if (!row) return;
            this.activeRow = row;
            this.note = '';
            this.unpublishModalOpen = true;
        },
        openBulkPublish() {
            this.bulkNote = '';
            this.bulkModalOpen = true;
        },
    };
}
</script>
@endpush
@endsection
