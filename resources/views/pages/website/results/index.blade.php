@extends('tyro-dashboard::layouts.admin')

@section('title', 'Published Portal Results')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">Published Results</span>
@endsection

@include('pages.website.partials.ui-helpers')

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
            'resultMode'             => $r['resultMode'] ?? ($defaultResultMode ?? 'single'),
            'publishNote'            => $r['publishNote'] ?? '',
        ],
    ])->all();

    $selectedBranchLabel = $selectedBranch
        ? (string) $selectedBranch->branch_name
        : 'Select Branch';

    $selectedSessionObj = $selectedSessionId
        ? $sessionYears->firstWhere('id', (int) $selectedSessionId)
        : null;
    $selectedSessionLabel = $selectedSessionObj
        ? (string) $selectedSessionObj->session_name
        : 'All Session Years';

    $selectedExamLabel = $selectedExam
        ? $selectedExam->name . ($selectedExam->sessionYear ? ' (' . $selectedExam->sessionYear->session_name . ')' : '')
        : 'No examinations found';
@endphp

<div x-data="webResultPublishConsole({
        rows: @js($rowPayloads),
        examName: @js($selectedExam?->name ?? ''),
        branchId: @js($selectedBranch ? (string) $selectedBranch->id : ''),
        branchLabel: @js($selectedBranchLabel),
        defaultResultMode: @js($defaultResultMode ?? 'single'),
        sessionId: @js($selectedSessionId ? (string) $selectedSessionId : ''),
        sessionLabel: @js($selectedSessionLabel),
        examId: @js($selectedExam ? (string) $selectedExam->id : ''),
        examLabel: @js($selectedExamLabel),
    })" x-init="init()" class="w-full min-h-screen space-y-6">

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
                    class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl text-xs font-black uppercase tracking-[0.14em] shadow-md transition-all {{ $summary['readyUnpublishedCount'] > 0 ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white hover:shadow-lg hover:-translate-y-0.5 cursor-pointer active:scale-95' : 'bg-gray-100 dark:bg-themeDark border-2 border-gray-200 dark:border-gray-800 text-gray-400 dark:text-gray-500 cursor-not-allowed shadow-none' }}">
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
        <div class="text-xs font-black uppercase tracking-wider mb-1">Action could not be completed:</div>
        <ul class="list-disc pl-5 space-y-0.5 text-xs font-semibold">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Filter Card (ERP Rule 7 Custom Alpine Dropdowns — Zero Native <select>) -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 relative z-20">
        <form method="GET" action="{{ route('website.results.index') }}" x-ref="filterForm" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <input type="hidden" name="branch_id" :value="filterBranchId">
            <input type="hidden" name="session_year_id" :value="filterSessionId">
            <input type="hidden" name="exam_id" :value="filterExamId">

            <!-- Branch Custom Dropdown -->
            <div class="md:col-span-3 relative" @click.away="branchDropdownOpen = false" @keydown.escape.window="branchDropdownOpen = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Branch</label>
                <button type="button" @click="branchDropdownOpen = !branchDropdownOpen; sessionDropdownOpen = false; examDropdownOpen = false"
                        :class="branchDropdownOpen ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                        class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                    <span class="truncate" x-text="filterBranchLabel"></span>
                    <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="branchDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div x-show="branchDropdownOpen" x-cloak x-transition
                     class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                    @foreach($branches as $branchOption)
                        <button type="button" @click="selectFilterBranch(@js((string) $branchOption->id), @js((string) $branchOption->branch_name))"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="filterBranchId === @js((string) $branchOption->id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span class="truncate">{{ $branchOption->branch_name }}</span>
                            <svg x-show="filterBranchId === @js((string) $branchOption->id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Session Year Custom Dropdown -->
            <div class="md:col-span-2 relative" @click.away="sessionDropdownOpen = false" @keydown.escape.window="sessionDropdownOpen = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Session Year</label>
                <button type="button" @click="sessionDropdownOpen = !sessionDropdownOpen; branchDropdownOpen = false; examDropdownOpen = false"
                        :class="sessionDropdownOpen ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                        class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                    <span class="truncate" x-text="filterSessionLabel"></span>
                    <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="sessionDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div x-show="sessionDropdownOpen" x-cloak x-transition
                     class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                    <button type="button" @click="selectFilterSession('', 'All Session Years')"
                            class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                            :class="filterSessionId === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                        <span>All Session Years</span>
                        <svg x-show="filterSessionId === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </button>
                    @foreach($sessionYears as $session)
                        <button type="button" @click="selectFilterSession(@js((string) $session->id), @js((string) $session->session_name))"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="filterSessionId === @js((string) $session->id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span class="truncate">{{ $session->session_name }}</span>
                            <svg x-show="filterSessionId === @js((string) $session->id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Examination Custom Dropdown -->
            <div class="md:col-span-5 relative" @click.away="examDropdownOpen = false" @keydown.escape.window="examDropdownOpen = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Examination</label>
                <button type="button" @click="examDropdownOpen = !examDropdownOpen; branchDropdownOpen = false; sessionDropdownOpen = false"
                        @if($exams->isEmpty()) disabled @endif
                        :class="examDropdownOpen ? 'border-themeBlue ring-4 ring-themeBlue/10' : 'border-gray-100 dark:border-gray-800'"
                        class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left {{ $exams->isEmpty() ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer' }}">
                    <span class="truncate" x-text="filterExamLabel"></span>
                    <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="examDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>

                @if($exams->isNotEmpty())
                <div x-show="examDropdownOpen" x-cloak x-transition
                     class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-64 overflow-y-auto web-thin-scroll">
                    @foreach($exams as $examOption)
                        @php
                            $examOptLabel = $examOption->name . ($examOption->sessionYear ? ' (' . $examOption->sessionYear->session_name . ')' : '');
                        @endphp
                        <button type="button" @click="selectFilterExam(@js((string) $examOption->id), @js($examOptLabel))"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="filterExamId === @js((string) $examOption->id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span class="truncate">{{ $examOptLabel }}</span>
                            <svg x-show="filterExamId === @js((string) $examOption->id)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    @endforeach
                </div>
                @endif
            </div>

            <div class="md:col-span-2 flex items-center gap-2">
                <button type="submit"
                        class="flex-1 h-11 px-4 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                    Load Matrix
                </button>
            </div>
        </form>
    </div>

    @if($selectedExam && $matrix !== null)
    @if(!($matrix['hasBranchSchedules'] ?? true) || ($summary['totalClasses'] > 0 && $summary['noMarksCount'] === $summary['totalClasses']))
    <div class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50/90 dark:bg-amber-500/10 px-5 py-3.5 flex items-start gap-3 text-xs text-amber-800 dark:text-amber-200">
        <svg class="w-4 h-4 shrink-0 mt-0.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <div class="font-medium leading-relaxed">
            <strong>{{ $selectedBranch?->branch_name }}</strong>
            @if(!($matrix['hasBranchSchedules'] ?? true))
                currently has no branch-specific exam schedules configured (shared schedules will be used if available)
            @endif
            @if($summary['totalClasses'] > 0 && $summary['noMarksCount'] === $summary['totalClasses'])
                @if(!($matrix['hasBranchSchedules'] ?? true)) and @endif
                currently has <strong>0 marks entered</strong> for {{ $selectedExam->name }}. Classes will become publishable automatically once marks are recorded.
            @endif
        </div>
    </div>
    @endif
    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Published Classes</div>
                <div class="text-2xl font-black text-themeGreen mt-1.5 font-mono">
                    {{ number_format($summary['publishedCount']) }}
                    <span class="text-sm font-bold text-gray-400">/ {{ number_format($summary['totalClasses']) }}</span>
                </div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Live on Student Portal</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Ready to Publish</div>
                <div class="text-2xl font-black text-themeBlue mt-1.5 font-mono">{{ number_format($summary['readyUnpublishedCount']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">{{ number_format($summary['readyCount']) }} ready total</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Incomplete / Draft</div>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1.5 font-mono">{{ number_format($summary['incompleteCount']) }}</div>
                <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Partial marks entered</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center text-amber-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">No Marks</div>
                <div class="text-2xl font-black text-gray-700 dark:text-gray-200 mt-1.5 font-mono">{{ number_format($summary['noMarksCount']) }}</div>
                <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">Cannot be published</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-gray-100 dark:bg-white/10 flex items-center justify-center text-gray-500 dark:text-gray-400 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            </div>
        </div>
    </div>

    <!-- Class-wise Readiness & Publication Matrix (Rule 9 Standardized Borderless Layout) -->
    <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white flex items-center gap-2">
                    <svg class="w-4 h-4 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3">
                        <circle cx="12" cy="8" r="6"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/>
                    </svg>
                    <span>{{ $selectedExam->name }} — {{ $selectedBranch?->branch_name ?? 'Branch' }} Readiness Matrix</span>
                </h2>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5">
                    Ready requires &ge; 80% active student coverage and all scheduled subjects entered inside this branch.
                    @if(($defaultResultMode ?? 'single') === 'combined')
                        Default publish mode for this exam: <strong class="text-indigo-600 dark:text-indigo-300">Combined 3-Terms</strong> (override per class anytime).
                    @else
                        Default publish mode for this exam: <strong class="text-themeGreen">Single Term</strong>.
                    @endif
                </p>
            </div>
            @if(!$canManage)
            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-gray-600 dark:text-gray-300 shrink-0">
                View Only Access
            </span>
            @endif
        </div>

        <div class="px-6 pb-3 pt-1">
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-3 [&>thead>tr>th]:!px-4 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-1 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3.5 [&>tbody>tr>td]:!px-4 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-1 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Class</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Students (Marks / Active)</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Subjects (Entered / Scheduled)</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Mark Rows &amp; Zero/Absent</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Readiness</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Portal Status</th>
                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                        <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                            <td class="py-0 px-0 whitespace-nowrap">
                                <div class="text-sm font-bold text-gray-900 dark:text-white">{{ $row['className'] }}</div>
                            </td>

                            <td class="py-0 px-0 whitespace-nowrap">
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

                            <td class="py-0 px-0 whitespace-nowrap">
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

                            <td class="py-0 px-0 whitespace-nowrap">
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

                            <td class="py-0 px-0 whitespace-nowrap">
                                @if($row['readinessStatus'] === 'ready')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border border-themeGreen/25">
                                        <span class="w-1.5 h-1.5 rounded-full bg-themeGreen"></span>
                                        Ready
                                    </span>
                                @elseif($row['readinessStatus'] === 'incomplete')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Incomplete
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-themeDark text-gray-500 dark:text-gray-400 border border-gray-200/80 dark:border-white/[0.08]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                                        No Marks
                                    </span>
                                @endif
                            </td>

                            <td class="py-0 px-0">
                                @if($row['isPublished'])
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border border-themeGreen/25">
                                            <span class="w-1.5 h-1.5 rounded-full bg-themeGreen"></span>
                                            Published
                                        </span>
                                        @if(($row['resultMode'] ?? 'single') === 'combined')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30">
                                                Combined 3-Terms
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border border-themeBlue/20">
                                                Single Term
                                            </span>
                                        @endif
                                    </div>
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
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-themeDark text-gray-600 dark:text-gray-300 border border-gray-200/80 dark:border-white/[0.08]">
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

                            <td class="py-0 px-0 whitespace-nowrap text-right">
                                @if(!$canManage)
                                    <span class="text-[11px] font-semibold text-gray-400">Read-Only</span>
                                @elseif($row['isPublished'])
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <form method="POST" action="{{ route('website.results.mode') }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="branch_id" value="{{ $selectedBranch?->id }}">
                                            <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                                            <input type="hidden" name="class_id" value="{{ $row['classId'] }}">
                                            <input type="hidden" name="result_mode" value="{{ ($row['resultMode'] ?? 'single') === 'combined' ? 'single' : 'combined' }}">
                                            @if($selectedSessionId)
                                            <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                                            @endif
                                            <button type="submit"
                                                    class="h-8 px-2.5 rounded-xl text-[10px] font-black uppercase tracking-wider border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 transition-all cursor-pointer"
                                                    title="Toggle publish mode between Single Term and Combined 3-Terms">
                                                {{ ($row['resultMode'] ?? 'single') === 'combined' ? 'Use Single' : 'Use Combined' }}
                                            </button>
                                        </form>
                                        <button type="button" @click="openUnpublish({{ $row['classId'] }})"
                                                class="h-8 px-3 rounded-xl text-[10px] font-black uppercase tracking-wider border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 hover:bg-rose-100 dark:hover:bg-rose-500/25 transition-all cursor-pointer">
                                            Unpublish
                                        </button>
                                    </div>
                                @elseif($row['readinessStatus'] === 'no_marks')
                                    <button type="button" disabled
                                            class="h-8 px-3 rounded-xl text-[10px] font-black uppercase tracking-wider border border-gray-200 dark:border-white/[0.06] bg-gray-100 dark:bg-themeDark text-gray-400 dark:text-gray-600 cursor-not-allowed">
                                        Publish
                                    </button>
                                @elseif($row['readinessStatus'] === 'incomplete')
                                    <button type="button" @click="openPublish({{ $row['classId'] }})"
                                            class="h-8 px-3 rounded-xl text-[10px] font-black uppercase tracking-wider border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-500/25 transition-all cursor-pointer">
                                        Publish (Incomplete)
                                    </button>
                                @else
                                    <button type="button" @click="openPublish({{ $row['classId'] }})"
                                            class="h-8 px-3.5 rounded-xl text-[10px] font-black uppercase tracking-wider bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
                                        Publish
                                    </button>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="py-14 px-6 text-center">
                                <div class="text-xs font-black uppercase tracking-[0.2em] text-gray-400 dark:text-gray-500">No classes found</div>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-1.5">Create academic classes first to manage result publications.</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @else
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-12 text-center shadow-sm">
        <div class="text-sm font-black uppercase tracking-wider text-gray-700 dark:text-gray-200">No Examinations Found</div>
        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-1.5">
            Create an examination in Exam Management or clear the session year filter to manage Student Portal result publication.
        </p>
    </div>
    @endif

    @if($canManage && $selectedExam)
    <!-- ERP 3-Zone Teleported Modals (z-[9999], Sticky Header & Footer, Thin Scrollbar) -->
    <template x-teleport="body">
        <div>
            <!-- Modal 1: Single-Class Publish Modal -->
            <div x-show="publishModalOpen"
                 x-cloak
                 @click="closeAllModals()"
                 @keydown.escape.window="if (publishModalOpen) closeAllModals()"
                 class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-themeDark/45 backdrop-blur-md overflow-hidden overscroll-contain"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">

                <div @click.stop
                     class="relative w-full max-w-lg max-h-[90vh] flex flex-col bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl overflow-hidden"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0">

                    <!-- Fixed Header -->
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/30 flex items-center justify-between gap-4 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                                 :class="activeRow && activeRow.readinessStatus === 'incomplete' ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400' : 'bg-themeGreen/15 text-themeGreen'">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-black text-gray-900 dark:text-white tracking-tight truncate">Publish Class Results</h2>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">
                                    <span x-text="examName"></span> · Class <span class="font-bold text-gray-800 dark:text-gray-200" x-text="activeRow?.className"></span>
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="closeAllModals()"
                                class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-themeDark text-gray-500 hover:text-gray-900 dark:hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('website.results.publish') }}" class="flex-1 min-h-0 flex flex-col">
                        @csrf
                        <input type="hidden" name="branch_id" value="{{ $selectedBranch?->id }}">
                        <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                        <input type="hidden" name="class_id" :value="activeRow?.classId ?? ''">
                        <input type="hidden" name="result_mode" :value="publishMode">
                        @if($selectedSessionId)
                        <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                        @endif

                        <!-- Scrollable Body -->
                        <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-4 web-thin-scroll">
                            <div class="grid grid-cols-2 gap-3 rounded-2xl bg-gray-50 dark:bg-themeDark border border-gray-100 dark:border-white/[0.06] p-4 text-xs">
                                <div>
                                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Students w/ Marks</div>
                                    <div class="font-mono font-bold text-gray-900 dark:text-white mt-1">
                                        <span x-text="activeRow?.studentsWithMarksCount"></span> / <span x-text="activeRow?.activeStudentsCount"></span>
                                        (<span x-text="activeRow?.studentCoveragePercent"></span>%)
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Subjects Entered</div>
                                    <div class="font-mono font-bold text-gray-900 dark:text-white mt-1">
                                        <span x-text="activeRow?.subjectsWithMarksCount"></span> / <span x-text="activeRow?.scheduledSubjectsCount"></span>
                                        (<span x-text="activeRow?.subjectCoveragePercent"></span>%)
                                    </div>
                                </div>
                            </div>

                            <!-- Incomplete Warning Banner + Styled Confirmation Checkbox Card -->
                            <template x-if="activeRow && activeRow.readinessStatus === 'incomplete'">
                                <div class="rounded-2xl border-2 border-amber-300/80 dark:border-amber-500/40 bg-amber-50/90 dark:bg-amber-500/10 p-4 space-y-3">
                                    <div class="flex items-start gap-2.5 text-amber-800 dark:text-amber-200">
                                        <svg class="w-5 h-5 shrink-0 mt-0.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                                        </svg>
                                        <div class="text-xs leading-relaxed">
                                            <div class="font-black uppercase tracking-wider text-[11px]">Warning: Incomplete Marks Detected</div>
                                            <p class="mt-1 font-medium">
                                                Only <strong x-text="activeRow.studentsWithMarksCount"></strong> of <strong x-text="activeRow.activeStudentsCount"></strong> active students
                                                and <strong x-text="activeRow.subjectsWithMarksCount"></strong> of <strong x-text="activeRow.scheduledSubjectsCount"></strong> scheduled subjects have marks entered
                                                (<strong x-text="activeRow.zeroOrAbsentCount"></strong> zero/absent row(s)).
                                                Publishing now may show unfinished or failed results on the Student Portal.
                                            </p>
                                        </div>
                                    </div>

                                    <label class="flex items-start gap-3 p-3 rounded-xl border-2 transition-all cursor-pointer select-none"
                                           :class="confirmIncomplete ? 'bg-amber-500/15 border-amber-500 text-amber-950 dark:text-amber-100' : 'bg-white/80 dark:bg-themeNavy/70 border-amber-200 dark:border-amber-500/30 text-amber-900 dark:text-amber-200'">
                                        <input type="checkbox" name="confirm_incomplete" value="1" x-model="confirmIncomplete" class="sr-only">
                                        <span class="w-5 h-5 rounded-md border-2 flex items-center justify-center shrink-0 mt-0.5 transition-all"
                                              :class="confirmIncomplete ? 'bg-amber-600 border-amber-600 text-white' : 'bg-white dark:bg-themeDark border-amber-400'">
                                            <svg x-show="confirmIncomplete" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </span>
                                        <span class="text-xs font-bold leading-snug">
                                            I understand marks are incomplete and still want to publish this class to the Student Portal.
                                        </span>
                                    </label>
                                </div>
                            </template>

                            <div>
                                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                    Public Website Result Format
                                </label>
                                <div class="grid grid-cols-2 gap-2.5">
                                    <button type="button" @click="publishMode = 'single'"
                                            :class="publishMode === 'single' ? 'border-themeBlue bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300' : 'border-gray-200 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-600 dark:text-gray-400'"
                                            class="h-11 px-3 rounded-xl border-2 text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                                        Single Term
                                    </button>
                                    <button type="button" @click="publishMode = 'combined'"
                                            :class="publishMode === 'combined' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300' : 'border-gray-200 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-600 dark:text-gray-400'"
                                            class="h-11 px-3 rounded-xl border-2 text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                                        Combined 3-Terms
                                    </button>
                                </div>
                                <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 mt-1.5">
                                    Annual / Final exams default to Combined 3-Terms (A4 Landscape PDF consolidating 1st, 2nd &amp; Annual Terms).
                                </p>
                            </div>

                            <div>
                                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                    Internal Note (Optional — never shown to students)
                                </label>
                                <input type="text" name="publish_note" x-model="note" maxlength="255"
                                       placeholder="e.g., Verified by Principal & Exam Controller"
                                       class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                            </div>
                        </div>

                        <!-- Fixed Footer -->
                        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/40 flex items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="closeAllModals()"
                                    class="h-11 px-5 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-[0.14em] hover:border-gray-400 transition-all cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                    :disabled="activeRow && activeRow.readinessStatus === 'incomplete' && !confirmIncomplete"
                                    :class="(activeRow && activeRow.readinessStatus === 'incomplete' && !confirmIncomplete) ? 'opacity-50 cursor-not-allowed bg-amber-500' : (activeRow && activeRow.readinessStatus === 'incomplete' ? 'bg-amber-600 hover:bg-amber-700 cursor-pointer' : 'bg-gradient-to-r from-themeBlue to-themeGreen hover:shadow-md hover:-translate-y-0.5 cursor-pointer')"
                                    class="h-11 px-6 rounded-xl text-white text-xs font-black uppercase tracking-[0.16em] shadow-sm transition-all">
                                Confirm Publish
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal 2: Single-Class Unpublish Modal -->
            <div x-show="unpublishModalOpen"
                 x-cloak
                 @click="closeAllModals()"
                 @keydown.escape.window="if (unpublishModalOpen) closeAllModals()"
                 class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-themeDark/45 backdrop-blur-md overflow-hidden overscroll-contain"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">

                <div @click.stop
                     class="relative w-full max-w-md max-h-[90vh] flex flex-col bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl overflow-hidden"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0">

                    <!-- Fixed Header -->
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/30 flex items-center justify-between gap-4 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-black text-rose-600 dark:text-rose-400 tracking-tight truncate">Unpublish Class Results</h2>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">
                                    <span x-text="examName"></span> · Class <span class="font-bold text-gray-800 dark:text-gray-200" x-text="activeRow?.className"></span>
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="closeAllModals()"
                                class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-themeDark text-gray-500 hover:text-gray-900 dark:hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('website.results.unpublish') }}" class="flex-1 min-h-0 flex flex-col">
                        @csrf
                        <input type="hidden" name="branch_id" value="{{ $selectedBranch?->id }}">
                        <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                        <input type="hidden" name="class_id" :value="activeRow?.classId ?? ''">
                        @if($selectedSessionId)
                        <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                        @endif

                        <!-- Scrollable Body -->
                        <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-4 web-thin-scroll">
                            <div class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 p-4 text-xs font-medium text-rose-800 dark:text-rose-200 leading-relaxed">
                                Students in <strong>Class <span x-text="activeRow?.className"></span></strong> will <strong>immediately</strong> stop seeing
                                <strong x-text="examName"></strong> on the Student Portal, and it will be excluded from their Avg GPA KPI. ERP marks remain completely untouched.
                            </div>

                            <div>
                                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                    Reason / Internal Note (Optional)
                                </label>
                                <input type="text" name="publish_note" x-model="note" maxlength="255"
                                       placeholder="e.g., Rechecking Math marks"
                                       class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-rose-500/10 focus:border-rose-500 transition-all">
                            </div>
                        </div>

                        <!-- Fixed Footer -->
                        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/40 flex items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="closeAllModals()"
                                    class="h-11 px-5 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-[0.14em] hover:border-gray-400 transition-all cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="h-11 px-6 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-black uppercase tracking-[0.16em] shadow-sm hover:shadow-md transition-all cursor-pointer">
                                Confirm Unpublish
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal 3: Bulk Publish Ready Classes Modal -->
            <div x-show="bulkModalOpen"
                 x-cloak
                 @click="closeAllModals()"
                 @keydown.escape.window="if (bulkModalOpen) closeAllModals()"
                 class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-themeDark/45 backdrop-blur-md overflow-hidden overscroll-contain"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">

                <div @click.stop
                     class="relative w-full max-w-lg max-h-[90vh] flex flex-col bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl overflow-hidden"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0">

                    <!-- Fixed Header -->
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/30 flex items-center justify-between gap-4 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-black text-gray-900 dark:text-white tracking-tight truncate">Publish All Ready Classes</h2>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">{{ $selectedExam->name }}</p>
                            </div>
                        </div>
                        <button type="button" @click="closeAllModals()"
                                class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-themeDark text-gray-500 hover:text-gray-900 dark:hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('website.results.bulk-publish') }}" class="flex-1 min-h-0 flex flex-col">
                        @csrf
                        <input type="hidden" name="branch_id" value="{{ $selectedBranch?->id }}">
                        <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                        <input type="hidden" name="result_mode" :value="bulkMode">
                        @if($selectedSessionId)
                        <input type="hidden" name="session_year_id" value="{{ $selectedSessionId }}">
                        @endif

                        <!-- Scrollable Body -->
                        <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-4 web-thin-scroll">
                            <div class="text-xs font-medium text-gray-600 dark:text-gray-300 leading-relaxed">
                                The following <strong class="text-gray-900 dark:text-white">{{ count($readyUnpublishedClasses) }}</strong> ready class(es) will be published immediately to the Student Portal:
                            </div>

                            <div class="max-h-52 overflow-y-auto web-thin-scroll rounded-2xl border border-gray-100 dark:border-white/[0.08] divide-y divide-gray-100 dark:divide-white/[0.06] bg-gray-50/70 dark:bg-themeDark">
                                @foreach($readyUnpublishedClasses as $readyCls)
                                <div class="px-4 py-2.5 flex items-center justify-between text-xs">
                                    <span class="font-bold text-gray-900 dark:text-white">{{ $readyCls['className'] }}</span>
                                    <span class="font-mono text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                                        {{ $readyCls['studentsWithMarksCount'] }}/{{ $readyCls['activeStudentsCount'] }} students · {{ $readyCls['subjectsWithMarksCount'] }}/{{ $readyCls['scheduledSubjectsCount'] }} subjects
                                    </span>
                                </div>
                                @endforeach
                            </div>

                            @if($summary['incompleteCount'] > 0 || $summary['noMarksCount'] > 0)
                            <div class="rounded-xl bg-sky-50 dark:bg-themeBlue/10 border border-themeBlue/25 px-3.5 py-2.5 text-[11px] font-semibold text-sky-800 dark:text-sky-200">
                                Safety Guarantee: {{ $summary['incompleteCount'] }} incomplete class(es) and {{ $summary['noMarksCount'] }} no-marks class(es) will NOT be published.
                            </div>
                            @endif

                            <div>
                                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                    Public Website Result Format
                                </label>
                                <div class="grid grid-cols-2 gap-2.5">
                                    <button type="button" @click="bulkMode = 'single'"
                                            :class="bulkMode === 'single' ? 'border-themeBlue bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300' : 'border-gray-200 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-600 dark:text-gray-400'"
                                            class="h-11 px-3 rounded-xl border-2 text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                                        Single Term
                                    </button>
                                    <button type="button" @click="bulkMode = 'combined'"
                                            :class="bulkMode === 'combined' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300' : 'border-gray-200 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-600 dark:text-gray-400'"
                                            class="h-11 px-3 rounded-xl border-2 text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                                        Combined 3-Terms
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">
                                    Internal Note (Optional)
                                </label>
                                <input type="text" name="publish_note" x-model="bulkNote" maxlength="255"
                                       placeholder="e.g., Official term result release"
                                       class="w-full h-11 px-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                            </div>
                        </div>

                        <!-- Fixed Footer -->
                        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.08] bg-gray-50/60 dark:bg-themeDark/40 flex items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="closeAllModals()"
                                    class="h-11 px-5 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-[0.14em] hover:border-gray-400 transition-all cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="h-11 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.16em] shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
                                Publish {{ count($readyUnpublishedClasses) }} Class(es)
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </template>
    @endif
</div>

@push('scripts')
<script>
function webResultPublishConsole(config) {
    const ui = window.MACSWebsiteUI;

    return {
        rows: config.rows || {},
        examName: config.examName || '',
        defaultResultMode: config.defaultResultMode || 'single',

        filterBranchId: config.branchId || '',
        filterBranchLabel: config.branchLabel || 'Select Branch',
        filterSessionId: config.sessionId || '',
        filterSessionLabel: config.sessionLabel || 'All Session Years',
        filterExamId: config.examId || '',
        filterExamLabel: config.examLabel || 'No examinations found',
        branchDropdownOpen: false,
        sessionDropdownOpen: false,
        examDropdownOpen: false,

        publishModalOpen: false,
        unpublishModalOpen: false,
        bulkModalOpen: false,
        activeRow: null,
        publishMode: config.defaultResultMode || 'single',
        bulkMode: config.defaultResultMode || 'single',
        confirmIncomplete: false,
        note: '',
        bulkNote: '',

        init() {
            const syncLock = () => {
                ui.setBodyScrollLock(this.publishModalOpen || this.unpublishModalOpen || this.bulkModalOpen);
            };
            this.$watch('publishModalOpen', syncLock);
            this.$watch('unpublishModalOpen', syncLock);
            this.$watch('bulkModalOpen', syncLock);
        },

        selectFilterBranch(id, label) {
            this.filterBranchId = id;
            this.filterBranchLabel = label;
            this.branchDropdownOpen = false;
            this.$nextTick(() => {
                this.$refs.filterForm?.submit();
            });
        },

        selectFilterSession(id, label) {
            this.filterSessionId = id;
            this.filterSessionLabel = label;
            this.sessionDropdownOpen = false;
            this.$nextTick(() => {
                this.$refs.filterForm?.submit();
            });
        },

        selectFilterExam(id, label) {
            this.filterExamId = id;
            this.filterExamLabel = label;
            this.examDropdownOpen = false;
            this.$nextTick(() => {
                this.$refs.filterForm?.submit();
            });
        },

        closeAllModals() {
            this.publishModalOpen = false;
            this.unpublishModalOpen = false;
            this.bulkModalOpen = false;
            ui.setBodyScrollLock(false);
        },

        openPublish(classId) {
            const row = this.rows[classId];
            if (!row || row.readinessStatus === 'no_marks') return;
            this.activeRow = row;
            this.publishMode = row.resultMode || this.defaultResultMode || 'single';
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
            this.bulkMode = this.defaultResultMode || 'single';
            this.bulkNote = '';
            this.bulkModalOpen = true;
        },
    };
}
</script>
@endpush
@endsection
