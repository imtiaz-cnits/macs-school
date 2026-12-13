@extends('tyro-dashboard::layouts.admin')

@section('title', 'Online Admission Applications')

@section('breadcrumb')
<span>Website Management</span>
<span class="mx-2 text-gray-400">/</span>
<span class="text-themeBlue font-bold">Online Admissions</span>
@endsection

@include('pages.website.partials.ui-helpers')

@section('content')
@php
    $classMeta = \App\Models\Website\WebAdmissionApplication::CLASS_OPTIONS;
    $statusMeta = \App\Models\Website\WebAdmissionApplication::STATUS_META;
    $shiftMeta = \App\Models\Website\WebAdmissionApplication::SHIFT_OPTIONS;

    $statusOptions = collect($statusMeta)->map(static fn (array $meta, string $key): array => [
        'value' => $key,
        'label' => $meta['label'],
    ])->values()->all();

    $filterClassLabel = $filters['target_class'] !== '' && isset($classMeta[$filters['target_class']])
        ? $classMeta[$filters['target_class']]['en'] . ' (' . $classMeta[$filters['target_class']]['bn'] . ')'
        : 'All Classes';

    $filterStatusLabel = $filters['status'] !== '' && isset($statusMeta[$filters['status']])
        ? $statusMeta[$filters['status']]['label']
        : 'All Statuses';

    $filterSessionLabel = $filters['session_year'] !== ''
        ? $filters['session_year']
        : 'All Sessions';

    $applicationPayloads = $applications->mapWithKeys(static fn (\App\Models\Website\WebAdmissionApplication $a): array => [
        $a->id => [
            'id'                   => $a->id,
            'tracking_id'          => $a->tracking_id,
            'session_year'         => $a->session_year,
            'target_class'         => $a->target_class,
            'target_class_label'   => $a->target_class_label,
            'target_class_bn'      => $classMeta[$a->target_class]['bn'] ?? $a->target_class_label,
            'preferred_shift'      => $a->preferred_shift,
            'preferred_shift_label'=> $a->shiftLabel(),
            'student_name_en'      => $a->student_name_en,
            'student_name_bn'      => $a->student_name_bn,
            'date_of_birth'        => $a->date_of_birth?->format('d M Y') ?? '—',
            'age_years'            => $a->date_of_birth ? $a->date_of_birth->age : null,
            'gender'               => $a->gender,
            'religion'             => $a->religion ?: '—',
            'blood_group'          => $a->blood_group ?: '—',
            'birth_certificate_no' => $a->birth_certificate_no ?: '—',
            'previous_school'      => $a->previous_school ?: '—',
            'previous_class'       => $a->previous_class ?: '—',
            'father_name'          => $a->father_name,
            'father_occupation'    => $a->father_occupation ?: '—',
            'father_mobile'        => $a->father_mobile ?: '—',
            'mother_name'          => $a->mother_name,
            'mother_occupation'    => $a->mother_occupation ?: '—',
            'mother_mobile'        => $a->mother_mobile ?: '—',
            'guardian_mobile'      => $a->guardian_mobile,
            'guardian_email'       => $a->guardian_email ?: '—',
            'present_address'      => $a->present_address,
            'permanent_address'    => $a->permanent_address ?: $a->present_address,
            'applicant_note'       => $a->applicant_note,
            'status'               => $a->status,
            'status_label'         => $a->statusLabel(),
            'admin_notes'          => $a->admin_notes ?? '',
            'reviewed_by_name'     => $a->reviewer?->name,
            'reviewed_at_display'  => $a->reviewed_at?->format('d M Y, h:i A'),
            'submitted_at_display' => $a->created_at?->format('d M Y, h:i A') ?? '—',
            'submitted_locale'     => strtoupper((string) $a->submitted_locale),
            'photo_url'            => $a->photo_path ? route('website.admissions.photo', $a) : null,
            'photo_name'           => $a->photo_name,
            'photo_size'           => $a->formattedPhotoSize(),
            'document_url'         => $a->document_path ? route('website.admissions.document', $a) : null,
            'document_download_url'=> $a->document_path ? route('website.admissions.document', ['webAdmission' => $a, 'download' => 1]) : null,
            'document_name'        => $a->document_name,
            'document_size'        => $a->formattedDocumentSize(),
            'status_update_url'    => route('website.admissions.update_status', $a),
            'delete_url'           => route('website.admissions.destroy', $a),
        ],
    ])->all();
@endphp

<div x-data="webAdmissionsConsole({
        applications: @js($applicationPayloads),
        statusOptions: @js($statusOptions),
        canManage: @js($canManage),
    })" x-init="init()" class="w-full min-h-screen space-y-6">

    <!-- Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="8.5" cy="7" r="4"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 11l2 2 4-4"/>
                </svg>
                <span>Online Admission Applications</span>
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Review incoming online admission requests from the public MACS website (isolated <code class="text-xs font-mono">web_admission_applications</code> queue).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0">
            @if(auth()->user()?->hasAccess('students.create'))
            <a href="{{ route('student.admission') }}"
               class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 hover:border-themeBlue text-gray-700 dark:text-gray-200 hover:text-themeBlue text-xs font-black uppercase tracking-[0.12em] shadow-sm hover:-translate-y-0.5 transition-all !no-underline">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                <span>ERP Student Admission</span>
            </a>
            @endif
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
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Total Applications</div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1.5 font-mono">{{ number_format($stats['total']) }}</div>
                <div class="text-[11px] font-semibold text-themeBlue mt-0.5">All submitted forms</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 flex items-center justify-center text-themeBlue shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Pending Review</div>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1.5 font-mono">{{ number_format($stats['pending']) }}</div>
                <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Awaiting office follow-up</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center text-amber-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Contacted / Shortlisted</div>
                <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1.5 font-mono">{{ number_format($stats['in_progress']) }}</div>
                <div class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 mt-0.5">Active admission pipeline</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 flex items-center justify-center text-indigo-500 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-black uppercase tracking-widest text-gray-400">Admitted</div>
                <div class="text-2xl font-black text-themeGreen mt-1.5 font-mono">{{ number_format($stats['admitted']) }}</div>
                <div class="text-[11px] font-semibold text-themeGreen mt-0.5">Completed admission</div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 dark:bg-themeGreen/15 flex items-center justify-center text-themeGreen shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Filter Card (ERP Custom Dropdowns — Zero Native Select) -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 relative z-20">
        <form method="GET" action="{{ route('website.admissions.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <!-- Search -->
            <div class="md:col-span-4">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Search Applicant</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" name="search" value="{{ $filters['search'] }}"
                           placeholder="Tracking ID, student, parent, mobile..."
                           class="w-full h-11 pl-10 pr-3.5 text-sm font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                </div>
            </div>

            <!-- Target Class Custom Dropdown -->
            <div class="md:col-span-2" x-data="{ open: false, val: @js($filters['target_class']), label: @js($filterClassLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Target Class</label>
                <input type="hidden" name="target_class" :value="val">
                <div class="relative">
                    <button type="button" @click="open = !open"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="label"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                        <button type="button" @click="val = ''; label = 'All Classes'; open = false"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="val === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span>All Classes</span>
                            <svg x-show="val === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        @foreach($classMeta as $classKey => $labels)
                            @php $classDisplay = $labels['en'] . ' (' . $labels['bn'] . ')'; @endphp
                            <button type="button" @click="val = @js($classKey); label = @js($classDisplay); open = false"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                    :class="val === @js($classKey) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                                <span class="truncate">{{ $classDisplay }}</span>
                                <svg x-show="val === @js($classKey)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Status Custom Dropdown -->
            <div class="md:col-span-2" x-data="{ open: false, val: @js($filters['status']), label: @js($filterStatusLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Review Status</label>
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

            <!-- Session Custom Dropdown -->
            <div class="md:col-span-2" x-data="{ open: false, val: @js($filters['session_year']), label: @js($filterSessionLabel) }" @click.away="open = false" @keydown.escape.window="open = false">
                <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Session</label>
                <input type="hidden" name="session_year" :value="val">
                <div class="relative">
                    <button type="button" @click="open = !open"
                            class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="label"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto web-thin-scroll">
                        <button type="button" @click="val = ''; label = 'All Sessions'; open = false"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                :class="val === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                            <span>All Sessions</span>
                            <svg x-show="val === ''" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </button>
                        @foreach($sessions as $sess)
                            <button type="button" @click="val = @js($sess); label = @js($sess); open = false"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer"
                                    :class="val === @js($sess) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'">
                                <span>{{ $sess }}</span>
                                <svg x-show="val === @js($sess)" class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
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
                @if($filters['search'] !== '' || $filters['target_class'] !== '' || $filters['status'] !== '' || $filters['session_year'] !== '')
                <a href="{{ route('website.admissions.index') }}"
                   class="h-11 px-3.5 rounded-xl bg-gray-100 dark:bg-white/[0.06] hover:bg-gray-200 dark:hover:bg-white/[0.12] text-gray-600 dark:text-gray-300 text-xs font-black uppercase tracking-wider inline-flex items-center justify-center transition-colors !no-underline">
                    Reset
                </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Applications Table Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto web-thin-scroll">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40 text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">
                        <th class="py-3.5 px-5">Tracking ID &amp; Date</th>
                        <th class="py-3.5 px-4">Applicant</th>
                        <th class="py-3.5 px-4">Class &amp; Shift</th>
                        <th class="py-3.5 px-4">Parents &amp; Mobile</th>
                        <th class="py-3.5 px-4">Attachments</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05] text-sm">
                    @forelse($applications as $app)
                    @php
                        $badgeColor = $statusMeta[$app->status]['color'] ?? 'slate';
                        $badgeClasses = match ($badgeColor) {
                            'amber'   => 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30',
                            'sky'     => 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-500/30',
                            'indigo'  => 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30',
                            'emerald' => 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30',
                            'rose'    => 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30',
                            default   => 'bg-gray-100 dark:bg-white/10 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-white/10',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50/70 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="py-3.5 px-5 align-top whitespace-nowrap">
                            <div class="font-mono text-xs font-black text-themeBlue">{{ $app->tracking_id }}</div>
                            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">{{ $app->created_at?->format('d M Y, h:i A') }}</div>
                            <span class="inline-flex mt-1 px-2 py-0.5 rounded-md bg-gray-100 dark:bg-white/[0.06] text-[10px] font-bold text-gray-600 dark:text-gray-300 font-mono">
                                Session {{ $app->session_year }}
                            </span>
                        </td>

                        <td class="py-3.5 px-4 align-top">
                            <div class="flex items-center gap-3">
                                @if($app->photo_path)
                                    <img src="{{ route('website.admissions.photo', $app) }}"
                                         alt="{{ $app->student_name_en }}"
                                         class="w-10 h-10 rounded-xl object-cover border border-gray-200 dark:border-white/10 shrink-0 bg-gray-100">
                                @else
                                    <div class="w-10 h-10 rounded-xl bg-themeBlue/10 text-themeBlue font-black text-xs flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($app->student_name_en, 0, 2)) }}
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <div class="font-bold text-gray-900 dark:text-white truncate max-w-[200px]">{{ $app->student_name_en }}</div>
                                    @if($app->student_name_bn)
                                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 truncate max-w-[200px]">{{ $app->student_name_bn }}</div>
                                    @endif
                                    <div class="text-[11px] text-gray-400 font-semibold mt-0.5">
                                        {{ $app->gender }} · DOB: {{ $app->date_of_birth?->format('d M Y') }}
                                    </div>
                                </div>
                            </div>
                        </td>

                        <td class="py-3.5 px-4 align-top whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-themeBlue/15 text-themeBlue text-xs font-black">
                                {{ $app->target_class_label }}
                            </span>
                            <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-1">
                                {{ $app->shiftLabel() }}
                            </div>
                        </td>

                        <td class="py-3.5 px-4 align-top">
                            <div class="text-xs font-bold text-gray-800 dark:text-gray-100">F: {{ $app->father_name }}</div>
                            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">M: {{ $app->mother_name }}</div>
                            <a href="tel:{{ $app->guardian_mobile }}" class="inline-flex items-center gap-1 mt-1 text-xs font-mono font-bold text-themeGreen hover:underline !no-underline">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <span>{{ $app->guardian_mobile }}</span>
                            </a>
                        </td>

                        <td class="py-3.5 px-4 align-top whitespace-nowrap">
                            <div class="flex flex-col gap-1.5">
                                @if($app->photo_path)
                                    <a href="{{ route('website.admissions.photo', $app) }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-1 text-[11px] font-bold text-themeBlue hover:underline !no-underline">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                                        <span>Photo ({{ $app->formattedPhotoSize() }})</span>
                                    </a>
                                @endif
                                @if($app->document_path)
                                    <a href="{{ route('website.admissions.document', $app) }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-1 text-[11px] font-bold text-themeGreen hover:underline !no-underline">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                        <span>Document ({{ $app->formattedDocumentSize() }})</span>
                                    </a>
                                @endif
                                @if(!$app->photo_path && !$app->document_path)
                                    <span class="text-[11px] font-medium text-gray-400">None attached</span>
                                @endif
                            </div>
                        </td>

                        <td class="py-3.5 px-4 align-top whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-black {{ $badgeClasses }}">
                                {{ $app->statusLabel() }}
                            </span>
                            @if($app->reviewer)
                                <div class="text-[10px] font-semibold text-gray-400 mt-1">
                                    By {{ $app->reviewer->name }}
                                </div>
                            @endif
                        </td>

                        <td class="py-3.5 px-5 align-top text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-2">
                                <button type="button" @click="openReview({{ $app->id }})"
                                        class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-themeBlue/10 hover:bg-themeBlue text-themeBlue hover:text-white text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>{{ $canManage ? 'Review' : 'View' }}</span>
                                </button>

                                @if($canManage)
                                <form method="POST" action="{{ route('website.admissions.destroy', $app) }}"
                                      onsubmit="return confirm('Delete application {{ $app->tracking_id }} permanently?');"
                                      class="inline-flex m-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Delete application"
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
                        <td colspan="7" class="py-14 px-6 text-center">
                            <div class="w-14 h-14 rounded-2xl bg-gray-100 dark:bg-white/[0.06] text-gray-400 flex items-center justify-center mx-auto mb-3">
                                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <div class="text-sm font-black text-gray-700 dark:text-gray-200">No online admission applications found</div>
                            <p class="text-xs font-medium text-gray-400 mt-1">New submissions from the public website Online Admission Form will appear here automatically.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($applications->hasPages())
        <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06]">
            {{ $applications->links() }}
        </div>
        @endif
    </div>

    <!-- Review / Details Modal (Sticky Header + Thin-Scroll Body + Sticky Footer) -->
    <template x-teleport="body">
        <div x-show="modalOpen" x-cloak
             @keydown.escape.window="closeModal()"
             class="fixed inset-0 z-[1050] flex items-center justify-center p-4 bg-gray-950/70 backdrop-blur-sm">
            <div @click.away="closeModal()"
                 id="admissionReviewModalCard"
                 class="w-full max-w-3xl max-h-[90vh] bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-3xl shadow-2xl flex flex-col overflow-hidden">

                <!-- Zone 1: Fixed Modal Header -->
                <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/80 dark:bg-themeDark/50 flex items-center justify-between gap-4 shrink-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2.5">
                            <span class="font-mono text-xs font-black px-2.5 py-0.5 rounded-lg bg-themeBlue/15 text-themeBlue" x-text="selected?.tracking_id"></span>
                            <span class="text-[11px] font-bold text-gray-400" x-text="'Session ' + (selected?.session_year || '')"></span>
                        </div>
                        <h2 class="text-lg font-black text-gray-900 dark:text-white truncate mt-1" x-text="selected?.student_name_en || 'Application Details'"></h2>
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

                    <!-- Zone 2: Scrollable Modal Body -->
                    <div @scroll="statusDropdownOpen = false" class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-5 web-thin-scroll">

                        <!-- Top Applicant Profile Banner -->
                        <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/40 p-4 flex flex-col sm:flex-row items-start sm:items-center gap-4">
                            <template x-if="selected?.photo_url">
                                <a :href="selected.photo_url" target="_blank" rel="noopener" class="shrink-0">
                                    <img :src="selected.photo_url" :alt="selected.student_name_en"
                                         class="w-20 h-20 rounded-2xl object-cover border-2 border-white dark:border-white/10 shadow-md">
                                </a>
                            </template>
                            <template x-if="!selected?.photo_url">
                                <div class="w-20 h-20 rounded-2xl bg-themeBlue/10 text-themeBlue font-black text-xl flex items-center justify-center shrink-0"
                                     x-text="(selected?.student_name_en || 'ST').slice(0, 2).toUpperCase()"></div>
                            </template>

                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-base font-black text-gray-900 dark:text-white" x-text="selected?.student_name_en"></span>
                                    <span x-show="selected?.student_name_bn" class="text-sm font-semibold text-gray-500 dark:text-gray-400" x-text="'(' + (selected?.student_name_bn || '') + ')'"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                                    <span class="px-2.5 py-0.5 rounded-lg bg-themeBlue/15 text-themeBlue" x-text="'Applying for: ' + (selected?.target_class_label || '')"></span>
                                    <span class="px-2.5 py-0.5 rounded-lg bg-emerald-500/15 text-themeGreen" x-text="selected?.preferred_shift_label"></span>
                                    <span class="text-gray-400 font-semibold" x-text="'Submitted: ' + (selected?.submitted_at_display || '')"></span>
                                </div>
                                <div class="pt-1 flex flex-wrap items-center gap-3 text-xs">
                                    <a :href="'tel:' + (selected?.guardian_mobile || '')"
                                       class="inline-flex items-center gap-1.5 font-mono font-black text-themeGreen hover:underline !no-underline">
                                        <span>Guardian SMS/Call:</span>
                                        <span x-text="selected?.guardian_mobile"></span>
                                    </a>
                                    <template x-if="selected?.document_url">
                                        <span class="inline-flex items-center gap-2">
                                            <a :href="selected.document_url" target="_blank" rel="noopener"
                                               class="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 font-bold hover:underline !no-underline">
                                                View Document (<span x-text="selected.document_size"></span>)
                                            </a>
                                            <a :href="selected.document_download_url"
                                               class="px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-white/[0.06] text-gray-600 dark:text-gray-300 font-bold hover:bg-gray-200 !no-underline">
                                                Download
                                            </a>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Student & Previous Academic Details -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] p-4 space-y-2">
                                <div class="text-[10px] font-black uppercase tracking-widest text-themeBlue">Student Details</div>
                                <dl class="space-y-1.5 text-xs">
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Date of Birth:</dt><dd class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.date_of_birth + (selected?.age_years !== null ? ' (' + selected.age_years + ' yrs)' : '')"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Gender:</dt><dd class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.gender"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Religion:</dt><dd class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.religion"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Blood Group:</dt><dd class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.blood_group"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Birth Cert. No:</dt><dd class="font-mono font-bold text-gray-800 dark:text-gray-100" x-text="selected?.birth_certificate_no"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Previous School:</dt><dd class="font-bold text-gray-800 dark:text-gray-100 text-right" x-text="selected?.previous_school"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Previous Class:</dt><dd class="font-bold text-gray-800 dark:text-gray-100" x-text="selected?.previous_class"></dd></div>
                                </dl>
                            </div>

                            <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] p-4 space-y-2">
                                <div class="text-[10px] font-black uppercase tracking-widest text-themeGreen">Parents &amp; Guardian</div>
                                <dl class="space-y-1.5 text-xs">
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Father:</dt><dd class="font-bold text-gray-800 dark:text-gray-100 text-right" x-text="selected?.father_name"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Father Occupation:</dt><dd class="font-semibold text-gray-700 dark:text-gray-200 text-right" x-text="selected?.father_occupation"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Father Mobile:</dt><dd class="font-mono font-semibold text-gray-700 dark:text-gray-200" x-text="selected?.father_mobile"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Mother:</dt><dd class="font-bold text-gray-800 dark:text-gray-100 text-right" x-text="selected?.mother_name"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Mother Occupation:</dt><dd class="font-semibold text-gray-700 dark:text-gray-200 text-right" x-text="selected?.mother_occupation"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Mother Mobile:</dt><dd class="font-mono font-semibold text-gray-700 dark:text-gray-200" x-text="selected?.mother_mobile"></dd></div>
                                    <div class="flex justify-between gap-2"><dt class="text-gray-400 font-semibold">Guardian Email:</dt><dd class="font-mono font-semibold text-gray-700 dark:text-gray-200 text-right truncate" x-text="selected?.guardian_email"></dd></div>
                                </dl>
                            </div>
                        </div>

                        <!-- Addresses & Applicant Note -->
                        <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] p-4 space-y-2.5 text-xs">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Present Address</div>
                                    <div class="font-semibold text-gray-800 dark:text-gray-100" x-text="selected?.present_address"></div>
                                </div>
                                <div>
                                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Permanent Address</div>
                                    <div class="font-semibold text-gray-800 dark:text-gray-100" x-text="selected?.permanent_address"></div>
                                </div>
                            </div>
                            <template x-if="selected?.applicant_note">
                                <div class="pt-2 border-t border-gray-100 dark:border-white/[0.06]">
                                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Applicant / Guardian Note</div>
                                    <div class="font-medium text-gray-700 dark:text-gray-200 whitespace-pre-line" x-text="selected.applicant_note"></div>
                                </div>
                            </template>
                        </div>

                        <!-- Office Review Controls -->
                        <div class="rounded-2xl border border-themeBlue/20 bg-sky-50/40 dark:bg-themeBlue/[0.06] p-4 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-[10px] font-black uppercase tracking-widest text-themeBlue">Office Review &amp; Follow-Up</div>
                                <div x-show="selected?.reviewed_by_name" class="text-[11px] font-semibold text-gray-500 dark:text-gray-400"
                                     x-text="'Last updated by ' + (selected?.reviewed_by_name || '') + ' on ' + (selected?.reviewed_at_display || '')"></div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                                <div class="md:col-span-5">
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 mb-1.5 ml-0.5">Application Status</label>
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
                                              placeholder="Call feedback, interview date, verification remarks..."
                                              class="w-full p-3 text-xs font-semibold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-white dark:bg-themeDark text-gray-800 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Zone 3: Fixed Modal Footer -->
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/80 dark:bg-themeDark/50 flex items-center justify-end gap-3 shrink-0">
                        <button type="button" @click="closeModal()"
                                class="h-11 px-5 rounded-xl bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider hover:bg-gray-100 dark:hover:bg-white/[0.06] transition-colors cursor-pointer">
                            Close
                        </button>
                        @if($canManage)
                        <button type="submit"
                                class="h-11 px-6 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-[0.14em] shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all cursor-pointer active:scale-95">
                            Save Review
                        </button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Viewport-Anchored Floating Status Popover (Never Clipped Inside Modal) -->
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
function webAdmissionsConsole(config) {
    return {
        applications: config.applications || {},
        statusOptions: config.statusOptions || [],
        canManage: Boolean(config.canManage),
        modalOpen: false,
        selected: null,
        reviewForm: {
            status: 'pending',
            admin_notes: '',
        },
        statusDropdownOpen: false,
        popoverPos: { top: 0, left: 0, width: 220 },

        init() {},

        openReview(id) {
            const app = this.applications[id];
            if (!app) return;
            this.selected = app;
            this.reviewForm.status = app.status || 'pending';
            this.reviewForm.admin_notes = app.admin_notes || '';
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
                'admissionReviewModalCard',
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
