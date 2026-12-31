@extends('tyro-dashboard::layouts.admin')

@section('title', 'Student Profile')

@push('meta')
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('back_button')
<a href="{{ route('students.index') }}" class="inline-flex items-center gap-2 text-sm font-extrabold text-themeBlue bg-themeBlue/5 dark:bg-themeBlue/10 hover:bg-themeBlue/10 dark:hover:bg-themeBlue/15 px-3.5 py-1.5 rounded-xl border border-themeBlue/25 transition-all hover:scale-105 active:scale-95 shadow-sm shadow-themeBlue/5">
    <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Back to Student List
</a>
@endsection

@section('content')
<div class="w-full min-w-0 min-h-screen relative text-gray-900 dark:text-gray-100">
    
    <!-- Loading Overlay -->
    <div id="loadingOverlay" class="fixed inset-0 bg-white/70 dark:bg-themeDark/70 z-50 flex items-center justify-center backdrop-blur-md transition-all duration-300">
        <div class="text-center p-8 bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.06] shadow-xl">
            <div class="inline-block w-10 h-10 border-4 border-gray-200 border-t-themeBlue rounded-full animate-spin mb-4"></div>
            <p class="text-xs font-black text-themeBlue dark:text-indigo-400 uppercase tracking-widest">Loading Record...</p>
        </div>
    </div>

    <!-- Page Header (Rule 4: Title Case, Preceded with Icon) -->
    <div class="mb-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black tracking-tight text-gray-900 dark:text-white flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                Student Profile &amp; Academic Summary
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">Complete student profile, attendance analytics, exam results, and billing history</p>
        </div>
        
        <div class="flex flex-wrap gap-3 w-full md:w-auto justify-start md:justify-end">
            <button type="button" onclick="pushToDevice()" class="h-11 px-5 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/30 dark:hover:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 text-xs font-black rounded-xl uppercase tracking-wider transition-all flex items-center justify-center gap-2 border border-indigo-200 dark:border-indigo-900/60 shadow-sm hover:shadow-md hover:-translate-y-0.5 whitespace-nowrap active:scale-95">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z" /></svg>
                Push to Machine
            </button>

            <a href="/student/edit/{{ $id }}" class="h-11 px-6 bg-gradient-to-r from-themeBlue to-themeGreen hover:opacity-95 text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center gap-2 whitespace-nowrap active:scale-95">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" /></svg>
                Edit Profile
            </a>
        </div>
    </div>

    <!-- Dynamic Academic Session Tabs (Options 1A, 2A) -->
    @php
        $profileSessionModels = \App\Models\SessionYear::orderBy('session_name', 'asc')->get();
        $initialProfileTabs = [];
        foreach ($profileSessionModels as $pSess) {
            $initialProfileTabs[] = [
                'key' => (string) $pSess->id,
                'label' => (string) $pSess->session_name,
                'meta' => ' ',
                'badge' => null,
            ];
        }
        $initialProfileTabs[] = [
            'key' => 'all',
            'label' => 'All Sessions',
            'meta' => ' ',
            'badge' => null,
        ];
    @endphp
    <div id="profile_session_tabs_card"
         x-data="{ activeSessionTab: 'all' }"
         @profile-set-session-tab.window="activeSessionTab = String($event.detail || 'all')"
         class="mb-6 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl px-5 py-4 shadow-sm no-print">
        <x-session-tabs
            mode="alpine"
            :tabs="$initialProfileTabs"
            activeModel="activeSessionTab"
            onSelect="window.applyProfileSessionTab(KEY)"
            label="Academic Session"
            ariaLabel="Student profile session tabs"
        />
    </div>

    <!-- ================= TOP HERO ROW: IDENTITY + ATTENDANCE + ACADEMIC INDEX ================= -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6 items-stretch">

        <!-- Hero Identity Card -->
        <div class="lg:col-span-5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md transition-all duration-300 relative overflow-hidden flex items-center">
            <div class="absolute top-0 right-0 w-36 h-36 bg-themeBlue/[0.03] rounded-full -mr-16 -mt-16 pointer-events-none"></div>
            <div class="flex items-center gap-4 relative z-10 w-full min-w-0">
                <div class="relative shrink-0">
                    <img id="profile_photo" src="" alt="Student" class="w-20 h-20 rounded-2xl object-cover border-2 border-gray-100 dark:border-themeDark shadow-sm bg-gray-50">
                    <div id="view_status_badge" class="absolute -bottom-1 -right-1 px-2 py-0.5 bg-themeGreen text-white text-[8px] font-black rounded-full border border-white dark:border-themeNavy uppercase tracking-wider">Active</div>
                </div>
                <div class="min-w-0 flex-1">
                    <h2 id="view_student_name" class="text-xl font-black text-gray-900 dark:text-white truncate">Student Name</h2>
                    <p id="view_name_in_bangla" class="text-xs text-themeBlue dark:text-blue-400 font-bold truncate mt-0.5">Name in Bangla</p>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 bg-sky-50 dark:bg-themeBlue/15 border border-sky-200/60 dark:border-themeBlue/30 rounded-lg text-[10px] font-black text-themeBlue dark:text-blue-300 font-mono uppercase tracking-wider" id="badge_identity">PIS-0000</span>
                        <span class="px-2.5 py-1 bg-gray-50 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] rounded-lg text-[10px] font-bold text-gray-700 dark:text-gray-300">
                            Class <span id="badge_class" class="font-black text-themeBlue">...</span> &bull; Roll <span id="badge_roll" class="font-black text-themeGreen">...</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Circular Attendance Widget -->
        <div class="lg:col-span-4 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md transition-all duration-300 flex items-center gap-5">
            <div class="shrink-0">
                <div class="relative w-24 h-24 flex items-center justify-center">
                    <svg class="w-full h-full transform -rotate-90" viewBox="0 0 100 100">
                        <circle class="text-gray-100 dark:text-gray-800" stroke-width="8" stroke="currentColor" fill="transparent" r="38" cx="50" cy="50"/>
                        <circle id="attendance_circle" class="text-themeBlue transition-all duration-500" stroke-width="8" stroke-dasharray="238.76" stroke-dashoffset="238.76" stroke-linecap="round" stroke="currentColor" fill="transparent" r="38" cx="50" cy="50"/>
                    </svg>
                    <div class="absolute text-center">
                        <span class="text-lg font-black text-gray-900 dark:text-white" id="attendance_percentage_val">100%</span>
                        <span class="block text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest">Rate</span>
                    </div>
                </div>
            </div>

            <div class="flex-1 min-w-0">
                <h4 class="text-[11px] font-black text-gray-800 dark:text-white uppercase tracking-widest border-b border-gray-100 dark:border-white/[0.06] pb-2 mb-3">Attendance Stats</h4>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Present</span>
                        <span class="text-base font-black font-mono text-themeGreen" id="attendance_present_days">0</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Absent</span>
                        <span class="text-base font-black font-mono text-rose-500" id="attendance_absent_days">0</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Late</span>
                        <span class="text-base font-black font-mono text-amber-500" id="attendance_late_days">0</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Academic Evaluation / Progress Summary -->
        <div class="lg:col-span-3 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 shadow-sm hover:shadow-md transition-all duration-300 flex flex-col justify-between">
            <div>
                <h4 class="text-[11px] font-black text-gray-800 dark:text-white uppercase tracking-widest border-b border-gray-100 dark:border-white/[0.06] pb-2 mb-3">Academic Index</h4>
                <div class="flex items-baseline gap-2">
                    <span class="text-3xl font-black font-mono text-themeGreen" id="gpa_aggregate">0.00</span>
                    <span class="text-[10px] font-black text-gray-400 uppercase tracking-wider">Average GPA</span>
                </div>
            </div>
            <div class="mt-3">
                <div class="w-full bg-gray-100 dark:bg-gray-800 h-2 rounded-full overflow-hidden">
                    <div class="bg-gradient-to-r from-themeBlue to-themeGreen h-full rounded-full transition-all duration-500" id="gpa_bar" style="width: 0%"></div>
                </div>
                <div class="flex justify-between items-center mt-2">
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest" id="evaluation_label">Needs Review</span>
                    <span class="text-[9px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-wider font-mono">Max: 5.0</span>
                </div>
            </div>
        </div>

    </div>

    <!-- ================= STUDENT DETAILS, FAMILY & ADDRESS BENTO ROW ================= -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 mb-6 items-stretch">

        <!-- Left (5 cols): Student Details -->
        <div class="xl:col-span-5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 flex flex-col">
            <h3 class="flex items-center gap-2 text-xs font-black text-gray-900 dark:text-white uppercase tracking-wider border-b border-gray-100 dark:border-white/[0.06] pb-3 mb-4">
                <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm-1.2 6.375a3.375 3.375 0 00-5.1 0v.125h5.1v-.125z" /></svg>
                Student Details
            </h3>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-3.5">
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Branch</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200" id="view_branch">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Session</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono" id="view_session">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Section</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200" id="view_section">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Shift</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200" id="view_shift">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Status</span>
                    <span class="text-xs font-bold" id="view_status_text">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Date of Birth</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono" id="view_dob">...</span>
                </div>

                <div class="col-span-2 sm:col-span-3 h-[1px] bg-gray-100 dark:bg-white/[0.06]"></div>

                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Gender</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200" id="view_gender">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Blood Group</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono" id="view_blood_group">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Religion</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200" id="view_religion">...</span>
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">Birth Cert No</span>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono break-all" id="view_birth_certificate">...</span>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-0.5 block">RFID Card No</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-xs font-bold text-gray-800 dark:text-gray-200 font-mono" id="view_card_number">...</span>
                        <button type="button" onclick="syncRfidCardSingle({{ $id }})" class="p-1 bg-themeBlue/10 hover:bg-themeBlue/20 text-themeBlue rounded-lg transition-colors" title="Sync Card from Machine">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div>
                    <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-1 block">Document</span>
                    <div id="document_wrapper"></div>
                </div>
            </div>
        </div>

        <!-- Right (7 cols): Family Details + Residential Address -->
        <div class="xl:col-span-7 flex flex-col gap-6">

            <!-- Family Details Card -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
                <h3 class="flex items-center gap-2 text-xs font-black text-gray-900 dark:text-white uppercase tracking-wider border-b border-gray-100 dark:border-white/[0.06] pb-3 mb-4">
                    <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" /></svg>
                    Family &amp; Guardian Details
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- Father's Info -->
                    <div class="p-3.5 bg-sky-50/40 dark:bg-themeBlue/[0.04] border border-themeBlue/15 rounded-2xl">
                        <span class="text-[9px] font-black text-themeBlue uppercase tracking-widest block mb-2.5">Father's Info</span>
                        <div class="space-y-2 text-[11px]">
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Name</span><span class="font-bold text-gray-900 dark:text-gray-100 truncate block" id="view_father_name">...</span></div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Name (Bangla)</span><span class="font-bold text-gray-700 dark:text-gray-300 truncate block" id="view_father_name_bn">...</span></div>
                            <div class="grid grid-cols-2 gap-2">
                                <div class="min-w-0"><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Occupation</span><span class="font-bold text-gray-700 dark:text-gray-300 truncate block" id="view_father_occupation">...</span></div>
                                <div class="min-w-0"><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Mobile</span><span class="font-bold font-mono text-gray-800 dark:text-gray-200 truncate block" id="view_father_mobile">...</span></div>
                            </div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">NID</span><span class="font-mono text-gray-700 dark:text-gray-300 block" id="view_father_nid">...</span></div>
                        </div>
                    </div>

                    <!-- Mother's Info -->
                    <div class="p-3.5 bg-emerald-50/40 dark:bg-themeGreen/[0.04] border border-themeGreen/15 rounded-2xl">
                        <span class="text-[9px] font-black text-themeGreen uppercase tracking-widest block mb-2.5">Mother's Info</span>
                        <div class="space-y-2 text-[11px]">
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Name</span><span class="font-bold text-gray-900 dark:text-gray-100 truncate block" id="view_mother_name">...</span></div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Name (Bangla)</span><span class="font-bold text-gray-700 dark:text-gray-300 truncate block" id="view_mother_name_bn">...</span></div>
                            <div class="grid grid-cols-2 gap-2">
                                <div class="min-w-0"><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Occupation</span><span class="font-bold text-gray-700 dark:text-gray-300 truncate block" id="view_mother_occupation">...</span></div>
                                <div class="min-w-0"><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Mobile</span><span class="font-bold font-mono text-gray-800 dark:text-gray-200 truncate block" id="view_mother_mobile">...</span></div>
                            </div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">NID</span><span class="font-mono text-gray-700 dark:text-gray-300 block" id="view_mother_nid">...</span></div>
                        </div>
                    </div>

                    <!-- Local Guardian -->
                    <div class="p-3.5 bg-gray-50/70 dark:bg-themeDark/50 border border-gray-200/70 dark:border-white/[0.06] rounded-2xl">
                        <span class="text-[9px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest block mb-2.5">Local Guardian</span>
                        <div class="space-y-2 text-[11px]">
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Name</span><span class="font-bold text-gray-900 dark:text-gray-100 truncate block" id="view_guardian_name">...</span></div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Occupation</span><span class="font-bold text-gray-700 dark:text-gray-300 truncate block" id="view_guardian_occupation">...</span></div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Mobile</span><span class="font-bold font-mono text-gray-800 dark:text-gray-200 block" id="view_guardian_mobile">...</span></div>
                            <div><span class="text-[8px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-wider block">Email</span><span class="font-medium text-themeBlue block lowercase truncate" id="view_email">...</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Residential Address Card -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 flex-1">
                <h3 class="flex items-center gap-2 text-xs font-black text-gray-900 dark:text-white uppercase tracking-wider border-b border-gray-100 dark:border-white/[0.06] pb-3 mb-4">
                    <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" /></svg>
                    Residential Address
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 text-xs">
                    <div>
                        <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest block mb-1">Present Address</span>
                        <p class="font-semibold text-gray-600 dark:text-gray-300 leading-relaxed" id="view_present_address">...</p>
                    </div>
                    <div class="md:border-l md:border-gray-100 dark:md:border-white/[0.06] md:pl-5">
                        <span class="text-[9px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest block mb-1">Permanent Address</span>
                        <p class="font-semibold text-gray-600 dark:text-gray-300 leading-relaxed" id="view_permanent_address">...</p>
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- ================= FULL-WIDTH DATA TABLES & ANALYTICS (AGENTS.md Rule 9) ================= -->
    <div class="space-y-6">

        <!-- 0. Academic & Promotion History Timeline Card -->
        <div id="academic_history_card" class="hidden w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
                <h3 class="flex items-center gap-2 text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider">
                    <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.438 60.438 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342"/></svg>
                    Academic &amp; Promotion History
                </h3>
                <span id="academic_history_count" class="inline-flex items-center px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider">0 record(s)</span>
            </div>
            <div class="p-6">
                <div id="academic_history_list" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4"></div>
            </div>
        </div>

        <!-- 1. Fees & Invoices History Table (Full Width, Rule 9) -->
        <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
                <h3 class="flex items-center gap-2 text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider">
                    <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-1.958-.59a2.502 2.502 0 010-3.236c1.117-.837 2.8-.837 3.917 0l.44.33M12 3v3m0 12v3" /></svg>
                    Fees &amp; Invoices History
                </h3>
                @if(auth()->user()?->hasAccess('fees.invoices.generate'))
                    <button type="button"
                            id="btn_generate_admission_invoice"
                            onclick="window.openGenerateAdmissionInvoiceModal()"
                            class="hidden h-9 px-4 bg-gradient-to-r from-themeBlue to-themeGreen hover:opacity-95 text-white text-[10px] font-black uppercase tracking-widest rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all items-center gap-1.5 whitespace-nowrap active:scale-95">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                        <span id="btn_generate_admission_invoice_label">Generate Admission Invoice</span>
                    </button>
                @endif
            </div>

            <div class="px-6 pt-4">
                <div id="admission_schema_warning_banner" class="hidden mb-3 rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50/90 dark:bg-amber-950/30 px-4 py-2.5 text-xs font-bold text-amber-800 dark:text-amber-300"></div>

                <!-- Summary Panel inside Fees Card (4-Card Grid: Billed, Discount, Paid, Due) -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-2">
                    <div class="p-3.5 bg-sky-50/40 dark:bg-themeBlue/[0.04] border border-themeBlue/15 rounded-2xl flex flex-col justify-between gap-1">
                        <span class="text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest">Total Billed (Net)</span>
                        <span class="text-base font-black text-gray-900 dark:text-white font-mono tabular-nums" id="summary_total_billed">৳0.00</span>
                        <span class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 font-mono tabular-nums hidden" id="summary_total_gross_hint">Gross: ৳0.00</span>
                    </div>
                    <div class="p-3.5 bg-amber-50/50 dark:bg-amber-950/20 border border-amber-200/70 dark:border-amber-500/25 rounded-2xl flex flex-col justify-between gap-1">
                        <span class="text-[10px] font-black text-amber-600 dark:text-amber-400 uppercase tracking-widest">Total Discount</span>
                        <span class="text-base font-black text-amber-600 dark:text-amber-400 font-mono tabular-nums" id="summary_total_discount">৳0.00</span>
                        <span class="text-[10px] font-semibold text-amber-700/80 dark:text-amber-300/80 tabular-nums" id="summary_discount_count_hint">0 discounted</span>
                    </div>
                    <div class="p-3.5 bg-emerald-50/40 dark:bg-themeGreen/[0.04] border border-themeGreen/15 rounded-2xl flex flex-col justify-between gap-1">
                        <span class="text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest">Total Paid</span>
                        <span class="text-base font-black text-themeGreen dark:text-emerald-400 font-mono tabular-nums" id="summary_total_paid">৳0.00</span>
                    </div>
                    <div class="p-3.5 bg-rose-50/40 dark:bg-rose-500/[0.04] border border-rose-500/15 rounded-2xl flex flex-col justify-between gap-1">
                        <span class="text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest">Total Due</span>
                        <span class="text-base font-black text-rose-600 dark:text-rose-400 font-mono tabular-nums" id="summary_total_due">৳0.00</span>
                    </div>
                </div>
            </div>

            <div class="px-6 pb-4 pt-1">
                <div class="table-container bg-transparent !border-none !shadow-none !rounded-none !mt-2 !mb-0 overflow-x-auto">
                    <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                        <thead>
                            <tr class="!bg-transparent">
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center whitespace-nowrap w-10">SL</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Invoice No</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] whitespace-nowrap">Fee Type / Month</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-amber-600 dark:text-amber-400 uppercase tracking-[0.2em] text-right whitespace-nowrap">Discount</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Net Amt</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Paid</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Due</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-center whitespace-nowrap">Status</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Action</th>
                            </tr>
                        </thead>
                        <tbody id="fees_table_body">
                            <!-- Pulsing Loading Row Skeletons (Rule 9) -->
                            <tr class="animate-pulse">
                                <td class="py-0 px-0 text-center"><div class="h-4 w-5 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                                <td class="py-0 px-0"><div class="h-4 w-28 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td class="py-0 px-0"><div class="h-4 w-40 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td class="py-0 px-0 text-right"><div class="h-4 w-14 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                                <td class="py-0 px-0 text-right"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                                <td class="py-0 px-0 text-right"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                                <td class="py-0 px-0 text-right"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                                <td class="py-0 px-0 text-center"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                                <td class="py-0 px-0 text-right"><div class="h-4 w-20 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination Controls -->
            <div id="fees_pagination_container" class="px-6 py-3.5 border-t border-gray-100 dark:border-white/[0.06] flex flex-col sm:flex-row items-center justify-between gap-3 no-print hidden">
                <span class="text-xs font-semibold text-gray-500 dark:text-gray-400" id="fees_pagination_info">Showing 1 to 10 of 12 entries</span>
                <div class="inline-flex items-center gap-1.5">
                    <button type="button" id="fees_prev_btn" class="h-9 px-3.5 bg-white dark:bg-themeDark/60 border border-gray-200 dark:border-white/[0.08] hover:border-themeBlue hover:text-themeBlue text-gray-600 dark:text-gray-300 text-[11px] font-black uppercase tracking-wider rounded-xl transition-all disabled:opacity-40 disabled:cursor-not-allowed inline-flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                        Prev
                    </button>
                    <div id="fees_page_numbers" class="inline-flex items-center gap-1"></div>
                    <button type="button" id="fees_next_btn" class="h-9 px-3.5 bg-white dark:bg-themeDark/60 border border-gray-200 dark:border-white/[0.08] hover:border-themeBlue hover:text-themeBlue text-gray-600 dark:text-gray-300 text-[11px] font-black uppercase tracking-wider rounded-xl transition-all disabled:opacity-40 disabled:cursor-not-allowed inline-flex items-center gap-1">
                        Next
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- 2. Customized Fees Configuration Table (Full Width, Rule 9) -->
        <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap justify-between items-center gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h3 class="flex items-center gap-2 text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider">
                        <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122A3 3 0 0010.5 21.75h2.9m3.07-5.628a3 3 0 01-1.07 5.628H12.5m2.77-10.874A3 3 0 0012 3m0 0a3 3 0 00-3.27 2.25M12 3v18.75m0-18.75a3 3 0 005.27 2.25M12 21.75a3 3 0 01-3.07-5.628M12 21.75a3 3 0 00-2.9-5.628" /></svg>
                        Customized Fees Configuration
                    </h3>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-gray-100 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-[10px] font-black text-gray-600 dark:text-gray-300 uppercase tracking-wider whitespace-nowrap">Profile-Level Recurring Configuration</span>
                </div>
                <button type="button" onclick="openCustomFeeModal()" class="h-9 px-4 bg-gradient-to-r from-themeBlue to-themeGreen hover:opacity-95 text-white text-[10px] font-black rounded-xl uppercase tracking-widest transition-all shadow-sm hover:shadow-md hover:-translate-y-0.5 flex items-center justify-center gap-1.5 whitespace-nowrap active:scale-95">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    Set Custom Fee
                </button>
            </div>

            <div class="px-6 pb-4 pt-1">
                <div class="table-container bg-transparent !border-none !shadow-none !rounded-none !mt-2 !mb-0 overflow-x-auto">
                    <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                        <thead>
                            <tr class="!bg-transparent">
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em] whitespace-nowrap">Fee Category</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em] text-right whitespace-nowrap">Custom Amount</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em] text-right whitespace-nowrap w-24">Action</th>
                            </tr>
                        </thead>
                        <tbody id="custom_fees_table_body">
                            <tr>
                                <td colspan="3">
                                    <div class="py-6 text-center text-xs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-widest">No customized fees configured</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 3. Exam Marks & Results History Table (Full Width, Rule 9) -->
        <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-center justify-between gap-2">
                <h3 class="flex items-center gap-2 text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider">
                    <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    Exam Marks &amp; Results History
                </h3>
            </div>

            <div class="px-6 pb-4 pt-1">
                <div class="table-container bg-transparent !border-none !shadow-none !rounded-none !mt-2 !mb-0 overflow-x-auto">
                    <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                        <thead>
                            <tr class="!bg-transparent">
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] whitespace-nowrap">Exam</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] whitespace-nowrap">Subject</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] text-center whitespace-nowrap">Marks</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] text-center whitespace-nowrap">Grade</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] text-center whitespace-nowrap">GPA</th>
                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] text-center whitespace-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody id="results_table_body">
                            <!-- Pulsing Loading Row Skeletons (Rule 9) -->
                            <tr class="animate-pulse">
                                <td class="py-0 px-0"><div class="h-4 w-32 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td class="py-0 px-0"><div class="h-4 w-28 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                <td class="py-0 px-0 text-center"><div class="h-4 w-12 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                                <td class="py-0 px-0 text-center"><div class="h-4 w-8 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                                <td class="py-0 px-0 text-center"><div class="h-4 w-10 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                                <td class="py-0 px-0 text-center"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md mx-auto"></div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 4. Subject-Wise Evaluation Stats (Full Width 2-Column Grid) -->
        <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
            <h3 class="flex items-center gap-2 text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider border-b border-gray-100 dark:border-white/[0.06] pb-3 mb-5">
                <svg class="w-4 h-4 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 01-2.25 2.25M16.5 7.5V18a2.25 2.25 0 002.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 002.25 2.25h13.5M6 7.5h3v3H6v-3z" /></svg>
                Subject Performance Distribution
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4" id="subjects_distribution_container">
                <div class="animate-pulse space-y-3">
                    <div class="h-4 w-full bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                    <div class="h-4 w-4/5 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                </div>
                <div class="animate-pulse space-y-3">
                    <div class="h-4 w-full bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                    <div class="h-4 w-3/4 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                </div>
            </div>
        </div>

    </div>

    <!-- Customized Fee Modal -->
    <div id="customFeeModal" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/40 backdrop-blur-md hidden no-print">
        <div x-data="{ 
            open: false, 
            selectedValue: '', 
            selectedLabel: 'Choose Category', 
            options: [],
            init() {
                window.addEventListener('populate-categories', (e) => {
                    this.options = e.detail;
                });
                window.addEventListener('reset-category-dropdown', () => {
                    this.selectedValue = '';
                    this.selectedLabel = 'Choose Category';
                    document.getElementById('custom_fee_category_id').value = '';
                });
            },
            select(opt) {
                this.selectedValue = opt.id;
                this.selectedLabel = opt.name;
                this.open = false;
                document.getElementById('custom_fee_category_id').value = opt.id;
            }
        }" class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] p-6 w-full max-w-md shadow-2xl relative mx-4">
            <h3 class="text-base font-black text-gray-900 dark:text-white uppercase tracking-wider border-b border-gray-100 dark:border-white/[0.06] pb-3 mb-4">Set Customized Fee</h3>
            
            <div class="space-y-4">
                <div class="relative">
                    <label class="text-[10px] font-black tracking-widest text-gray-550 dark:text-gray-400 uppercase mb-1.5 block">Fee Category</label>
                    <button @click="open = !open" type="button" class="w-full flex items-center justify-between px-4 h-11 text-xs font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span x-text="selectedLabel">Choose Category</span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <input type="hidden" id="custom_fee_category_id" value="">
                    
                    <div x-show="open" x-cloak @click.away="open = false" x-transition class="absolute z-[9999] w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="opt in options" :key="opt.id">
                            <button type="button" @click="select(opt)" :class="selectedValue == opt.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors">
                                <span x-text="opt.name"></span>
                                <template x-if="selectedValue == opt.id">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-550 dark:text-gray-400 uppercase mb-1.5 block">Customized Monthly Fee (৳)</label>
                    <input type="number" id="custom_fee_amount" placeholder="e.g. 800" min="0" step="any" class="w-full h-11 px-4 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-gray-800 dark:text-white">
                </div>
            </div>

            <div class="flex justify-end gap-3 mt-6 border-t border-gray-100 dark:border-white/[0.06] pt-4">
                <button type="button" onclick="closeCustomFeeModal()" class="h-10 px-5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-750 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all">Cancel</button>
                <button type="button" onclick="saveCustomFee()" class="h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-widest active:scale-95">Save Fee</button>
            </div>
        </div>
    </div>

    <!-- Developer Footer -->
    <div class="mt-12 text-center border-t border-gray-100 dark:border-gray-800/80 pt-6 pb-4">
        <p class="text-[10px] font-black text-gray-450 dark:text-gray-555 uppercase tracking-[0.3em]">
            Developed by <a href="https://www.codenextit.com" target="_blank" class="text-themeGreen font-black hover:underline">Code Next IT</a>
        </p>
    </div>

    <!-- Restore Cancelled Invoice Modal -->
    <div id="restoreInvoiceModal" class="fixed inset-0 z-[9999] bg-themeDark/60 backdrop-blur-md flex items-center justify-center p-4 transition-all duration-300 hidden opacity-0">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 sm:p-7 max-w-md w-full shadow-2xl relative transform transition-all scale-95 duration-300" id="restoreInvoiceModalCard">
            <!-- Close button -->
            <button type="button" onclick="closeRestoreInvoiceModal()" class="absolute top-5 right-5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>

            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-2xl bg-themeBlue/10 dark:bg-themeBlue/20 text-themeBlue flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-black text-gray-900 dark:text-white">Restore Cancelled Invoice</h3>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5">Recalculate dues & reinstate invoice</p>
                </div>
            </div>

            <!-- Invoice info pill -->
            <div class="bg-gray-50/70 dark:bg-themeDark/40 border border-gray-150 dark:border-white/[0.06] rounded-2xl p-3.5 mb-4 space-y-1.5">
                <div class="flex justify-between items-center text-xs">
                    <span class="text-gray-500 dark:text-gray-400 font-semibold">Invoice No:</span>
                    <span class="font-mono font-black text-gray-900 dark:text-white" id="modal_restore_inv_no">INV-XXXX</span>
                </div>
                <div class="flex justify-between items-center text-xs">
                    <span class="text-gray-500 dark:text-gray-400 font-semibold">Fee Details:</span>
                    <span class="font-bold text-gray-700 dark:text-gray-300" id="modal_restore_details">Tuition Fee</span>
                </div>
                <div class="flex justify-between items-center text-xs">
                    <span class="text-gray-500 dark:text-gray-400 font-semibold">Net Amount:</span>
                    <span class="font-mono font-black text-themeBlue text-sm" id="modal_restore_net">৳0.00</span>
                </div>
            </div>

            <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-relaxed mb-4">
                This will reinstate the cancelled invoice and recalculate genuine outstanding balance based on verified payment records. If another active invoice exists for the same billing period, restoration will be safely prevented.
            </p>

            <!-- Reason Input -->
            <div class="mb-5">
                <label for="restore_reason_input" class="block text-[10px] font-black uppercase tracking-widest text-gray-555 dark:text-gray-400 mb-1.5">
                    Restoration Reason <span class="text-red-500">*</span>
                </label>
                <textarea id="restore_reason_input" rows="3"
                    placeholder="e.g. Student mistakenly marked inactive; reactivated for current session"
                    class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeNavy focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-gray-900 dark:text-gray-100 transition-all"></textarea>
            </div>

            <!-- Buttons -->
            <div class="flex items-center justify-end gap-3">
                <button type="button" onclick="closeRestoreInvoiceModal()"
                    class="h-10 px-5 text-xs font-black uppercase tracking-wider text-gray-600 dark:text-gray-400 bg-gray-100 hover:bg-gray-200 dark:bg-themeDark/60 dark:hover:bg-themeDark rounded-xl transition-all">
                    Cancel
                </button>
                <button type="button" id="confirm_restore_btn" onclick="submitRestoreInvoice()"
                    class="h-10 px-6 text-xs font-black uppercase tracking-widest text-white bg-gradient-to-r from-themeBlue to-themeGreen rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all flex items-center gap-2">
                    <span>Restore Invoice</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Generate / Regenerate Admission Invoice Modal (RBAC: fees.invoices.generate) -->
    @if(auth()->user()?->hasAccess('fees.invoices.generate'))
    <div id="generateAdmissionInvoiceModal"
         x-data="generateAdmissionInvoiceModalComponent()"
         x-show="isOpen"
         x-cloak
         @open-generate-admission-invoice-modal.window="open($event.detail)"
         class="fixed inset-0 z-[9999] flex items-center justify-center bg-themeDark/60 backdrop-blur-md p-4">
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-6 sm:p-7 max-w-md w-full shadow-2xl relative" @click.away="!isSubmitting && close()">
            <button type="button" @click="!isSubmitting && close()" class="absolute top-5 right-5 text-gray-400 hover:text-red-500 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>

            <div class="mb-5">
                <h3 class="text-base font-black text-gray-900 dark:text-white" x-text="modalTitle">Generate Admission Invoice</h3>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5" x-text="studentSummary"></p>
            </div>

            <form @submit.prevent="submit()" class="space-y-4">
                <!-- Discount Type Dropdown (Rule 7) -->
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-555 dark:text-gray-400 mb-1.5">Admission Discount Type</label>
                    <div class="relative w-full" @click.away="discOpen = false">
                        <button type="button" @click="discOpen = !discOpen" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="discountLabel"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="discOpen" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <template x-for="opt in discountOptions" :key="opt.value">
                                <button type="button" @click="discountType = opt.value; discountLabel = opt.label; if(opt.value === 'none') discountValue = '0.00'; discOpen = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="discountType === opt.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="opt.label"></span>
                                    <svg x-show="discountType === opt.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Discount Value -->
                <div x-show="discountType !== 'none'">
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-555 dark:text-gray-400 mb-1.5">
                        <span x-text="discountType === 'percentage' ? 'Discount Percentage (%)' : 'Fixed Discount Amount (৳)'"></span>
                    </label>
                    <input type="number" step="0.01" min="0" x-model="discountValue"
                           class="w-full h-11 px-3.5 text-sm font-mono font-bold rounded-xl border-2 border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-themeNavy focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-gray-900 dark:text-gray-100 transition-all">
                </div>

                <!-- Due Date (Rule 10 Custom Date Picker) -->
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-widest text-gray-555 dark:text-gray-400 mb-1.5">Invoice Due Date (Optional)</label>
                    <div class="relative" x-data="datePicker(dueDate)" @click.away="show = false" @date-selected="if($event.detail) dueDate = $event.detail">
                        <button type="button" @click="show = !show" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                            <span x-text="dueDate || 'Default (Today)'" class="truncate"></span>
                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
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
                                <template x-for="(blank, bi) in blankDays" :key="'vb'+bi">
                                    <div></div>
                                </template>
                                <template x-for="day in daysInMonth" :key="day">
                                    <button type="button" @click="selectDay(day); $dispatch('date-selected', formatted)" class="h-8 w-8 rounded-lg font-bold transition-colors flex items-center justify-center" :class="isSelected(day) ? 'bg-themeBlue text-white font-black' : 'hover:bg-gray-100 dark:hover:bg-themeDark/50 text-gray-700 dark:text-gray-200'" x-text="day"></button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" @click="!isSubmitting && close()" class="h-10 px-5 text-xs font-black uppercase tracking-wider text-gray-600 dark:text-gray-400 bg-gray-100 hover:bg-gray-200 dark:bg-themeDark/60 dark:hover:bg-themeDark rounded-xl transition-all">Cancel</button>
                    <button type="submit" :disabled="isSubmitting" class="h-10 px-6 text-xs font-black uppercase tracking-widest text-white bg-gradient-to-r from-themeBlue to-themeGreen rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all disabled:opacity-60">
                        <span x-text="isSubmitting ? 'Generating...' : 'Confirm & Generate'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
    const studentId = "{{ $id }}";
    window.canRestoreInvoices = {{ auth()->user()?->hasAccess('fees.invoice.restore') ? 'true' : 'false' }};
    let activeRestoreInvoiceId = null;
    window.studentInvoices = [];

    const getAuthHeaders = () => ({ 
        headers: { 
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        } 
    });

    async function loadStudentData() {
        try {
            let res = await axios.get(`/ajax/students/${studentId}`, getAuthHeaders());
            
            // Extract the dynamic datasets added to controller response
            let s = res.data.data;
            let attendance = res.data.attendance || { total: 0, present: 0, absent: 0, late: 0, percentage: 100 };
            let marks = res.data.marks || [];

            // Profile Photo Path
            let finalPhotoUrl = '/img/default-student.png'; 
            if (s.photo) {
                if (s.photo.startsWith('img/')) {
                    finalPhotoUrl = '/' + s.photo;
                } else {
                    finalPhotoUrl = '/storage/' + s.photo;
                }
            }
            document.getElementById('profile_photo').src = finalPhotoUrl;

            // Student header info
            document.getElementById('view_student_name').innerText = s.student_name || 'N/A';
            document.getElementById('view_name_in_bangla').innerText = s.name_in_bangla || '';
            document.getElementById('badge_identity').innerText = s.student_identity || 'PIS-0000-00-0000';
            document.getElementById('badge_class').innerText = s.school_class ? s.school_class.class_name : 'N/A';
            document.getElementById('badge_roll').innerText = s.roll_number || 'N/A';

            // Academic info
            document.getElementById('view_branch').innerText = s.branch ? s.branch.branch_name : 'N/A';
            document.getElementById('view_session').innerText = s.session_year ? s.session_year.session_name : 'N/A';
            document.getElementById('view_section').innerText = s.section ? s.section.section_name : 'N/A';
            document.getElementById('view_shift').innerText = s.shift ? s.shift.shift_name : 'N/A';

            // Academic & Promotion History Timeline Card
            const histCard = document.getElementById('academic_history_card');
            const histList = document.getElementById('academic_history_list');
            const histCount = document.getElementById('academic_history_count');
            const histories = Array.isArray(res.data.academicHistories) ? res.data.academicHistories : [];
            if (histCard && histList && histories.length > 0) {
                histList.replaceChildren();
                histories.forEach((h) => {
                    const card = document.createElement('div');
                    card.className = 'rounded-2xl bg-gray-50/70 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] p-4 space-y-2';

                    const top = document.createElement('div');
                    top.className = 'flex items-center justify-between gap-2';

                    const title = document.createElement('div');
                    title.className = 'text-sm font-black text-gray-900 dark:text-white';
                    title.textContent = `${h.class_name || 'N/A'} · ${h.session_name || 'N/A'}`;

                    const badge = document.createElement('span');
                    const isGrad = String(h.status || '') === 'Graduated';
                    badge.className = isGrad
                        ? 'px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 text-[10px] font-black uppercase tracking-wider'
                        : 'px-2 py-0.5 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider';
                    badge.textContent = h.status || 'Promoted';

                    top.appendChild(title);
                    top.appendChild(badge);
                    card.appendChild(top);

                    const meta = document.createElement('div');
                    meta.className = 'text-xs font-semibold text-gray-600 dark:text-gray-300 flex flex-wrap items-center gap-x-2 gap-y-1';
                    meta.textContent = `${h.section_name || 'N/A'} • Roll: ${h.roll_number || 'N/A'} • ${h.branch_name || 'N/A'}`;
                    card.appendChild(meta);

                    if (h.total_marks || h.cgpa_or_grade) {
                        const resultLine = document.createElement('div');
                        resultLine.className = 'text-[11px] font-mono font-bold text-themeGreen dark:text-emerald-400';
                        const parts = [];
                        if (h.total_marks) parts.push(`Total: ${h.total_marks}`);
                        if (h.cgpa_or_grade) parts.push(`GPA/Grade: ${h.cgpa_or_grade}`);
                        resultLine.textContent = parts.join(' • ');
                        card.appendChild(resultLine);
                    }

                    histList.appendChild(card);
                });
                if (histCount) {
                    histCount.textContent = `${histories.length} record(s)`;
                }
                histCard.classList.remove('hidden');
            } else if (histCard) {
                histCard.classList.add('hidden');
            }

            // Student Status
            let statusBadge = document.getElementById('view_status_badge');
            let statusText = document.getElementById('view_status_text');
            let isStudentActive = (s.status ?? 'Active') === 'Active';

            if (statusBadge) {
                if (isStudentActive) {
                    statusBadge.innerText = 'Active';
                    statusBadge.className = 'absolute -bottom-1 -right-1 px-2 py-0.5 bg-themeGreen text-white text-[8px] font-black rounded-full border border-white dark:border-themeNavy uppercase tracking-wider';
                } else {
                    statusBadge.innerText = 'Inactive';
                    statusBadge.className = 'absolute -bottom-1 -right-1 px-2 py-0.5 bg-rose-500 text-white text-[8px] font-black rounded-full border border-white dark:border-themeNavy uppercase tracking-wider';
                }
            }

            if (statusText) {
                if (isStudentActive) {
                    statusText.innerText = 'Active';
                    statusText.className = 'text-xs font-black text-themeGreen';
                } else {
                    statusText.innerText = 'Inactive';
                    statusText.className = 'text-xs font-black text-rose-500';
                }
            }

            // Personal info
            document.getElementById('view_dob').innerText = s.dob || 'N/A';
            document.getElementById('view_gender').innerText = s.gender || 'N/A';
            document.getElementById('view_blood_group').innerText = s.blood_group || 'N/A';
            document.getElementById('view_religion').innerText = s.religion || 'N/A';
            document.getElementById('view_birth_certificate').innerText = s.birth_certificate || 'N/A';
            document.getElementById('view_card_number').innerText = s.card_number || 'N/A';

            // Document file attachment handler
            let docWrapper = document.getElementById('document_wrapper');
            if (s.document_file) {
                docWrapper.innerHTML = `
                    <a href="/storage/${s.document_file}" target="_blank" class="inline-flex items-center gap-2 px-3.5 py-2 bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue dark:text-indigo-400 font-bold text-[10px] rounded-xl hover:bg-indigo-100 dark:hover:bg-themeBlue/20 transition border border-indigo-100 dark:border-white/[0.05] uppercase tracking-wider">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                        View Attachment
                    </a>
                `;
            } else {
                docWrapper.innerHTML = `<span class="text-[9px] font-black text-gray-400 dark:text-gray-500 bg-gray-50/50 dark:bg-themeDark px-3 py-1.5 rounded-lg border border-gray-150 dark:border-white/[0.04] inline-block uppercase tracking-wider">No Document</span>`;
            }

            // Parents and Guardians
            document.getElementById('view_father_name').innerText = s.father_name || 'N/A';
            document.getElementById('view_father_name_bn').innerText = s.father_name_bn || 'N/A';
            document.getElementById('view_father_occupation').innerText = s.father_occupation || 'N/A';
            document.getElementById('view_father_mobile').innerText = s.father_mobile || 'N/A';
            document.getElementById('view_father_nid').innerText = s.father_nid || 'N/A';
            
            document.getElementById('view_mother_name').innerText = s.mother_name || 'N/A';
            document.getElementById('view_mother_name_bn').innerText = s.mother_name_bn || 'N/A';
            document.getElementById('view_mother_occupation').innerText = s.mother_occupation || 'N/A';
            document.getElementById('view_mother_mobile').innerText = s.mother_mobile || 'N/A';
            document.getElementById('view_mother_nid').innerText = s.mother_nid || 'N/A';
            
            document.getElementById('view_guardian_name').innerText = s.guardian_name || 'N/A';
            document.getElementById('view_guardian_occupation').innerText = s.guardian_occupation || 'N/A';
            document.getElementById('view_guardian_mobile').innerText = s.guardian_mobile || 'N/A';
            document.getElementById('view_email').innerText = s.email || 'N/A';

            // Addresses
            const formatAddress = (village, postOffice, postCode, district, division) => {
                let parts = [];
                if (village) parts.push(village);
                if (postOffice) parts.push(`PO: ${postOffice}`);
                if (postCode) parts.push(`Code: ${postCode}`);
                if (district) parts.push(`Dist: ${district}`);
                if (division) parts.push(`Div: ${division}`);
                return parts.length > 0 ? parts.join(', ') : 'N/A';
            };

            document.getElementById('view_present_address').innerText = formatAddress(
                s.present_village, s.present_post_office, s.present_post_code, s.present_district, s.present_division
            );
            document.getElementById('view_permanent_address').innerText = formatAddress(
                s.permanent_village, s.permanent_post_office, s.permanent_post_code, s.permanent_district, s.permanent_division
            );

            // ==========================================
            // STORE FULL DATASETS FOR DYNAMIC SESSION TABS
            // ==========================================
            window.studentProfileData = s;
            window.studentAllInvoices = res.data.invoices || [];
            window.studentInvoices = window.studentAllInvoices;
            window.studentAllMarks = marks;
            window.studentAttendanceBySession = res.data.attendanceBySession || { all: attendance };
            window.studentSessionTabsMeta = Array.isArray(res.data.sessionTabs) ? res.data.sessionTabs : [];
            const defaultProfileTab = String(res.data.defaultSessionTab || 'all');

            const admWarnEl = document.getElementById('admission_schema_warning_banner');
            if (admWarnEl) {
                if (res.data.admission_schema_ready === false && res.data.admission_schema_warning) {
                    admWarnEl.innerText = res.data.admission_schema_warning;
                    admWarnEl.classList.remove('hidden');
                } else {
                    admWarnEl.classList.add('hidden');
                }
            }

            const genAdmBtn = document.getElementById('btn_generate_admission_invoice');
            const genAdmLabel = document.getElementById('btn_generate_admission_invoice_label');
            const hasPreviousCancelledAdmission = window.studentAllInvoices.some((inv) => inv.is_admission_invoice && inv.status === 'Cancelled');
            window.hasCancelledAdmissionInvoice = hasPreviousCancelledAdmission;
            if (genAdmBtn) {
                if (res.data.admission_schema_ready && res.data.can_manage_admission_invoices && !res.data.has_active_admission_invoice) {
                    if (genAdmLabel) {
                        genAdmLabel.innerText = hasPreviousCancelledAdmission
                            ? 'Regenerate Admission Invoice'
                            : 'Generate Admission Invoice';
                    }
                    genAdmBtn.classList.remove('hidden');
                    genAdmBtn.classList.add('inline-flex');
                } else {
                    genAdmBtn.classList.add('hidden');
                    genAdmBtn.classList.remove('inline-flex');
                }
            }

            // Sync session-tabs buttons to only the student's relevant sessions with live meta counts & badges
            const tabsCard = document.getElementById('profile_session_tabs_card');
            if (tabsCard && window.studentSessionTabsMeta.length > 0) {
                const tabMetaMap = new Map(window.studentSessionTabsMeta.map((t) => [String(t.key), t]));
                tabsCard.querySelectorAll('[data-session-tab]').forEach((btn) => {
                    const key = String(btn.getAttribute('data-session-tab') || '');
                    const meta = tabMetaMap.get(key);
                    if (!meta) {
                        btn.classList.add('hidden');
                        return;
                    }
                    btn.classList.remove('hidden');
                    btn.replaceChildren();

                    const labelSpan = document.createElement('span');
                    labelSpan.className = 'tabular-nums';
                    labelSpan.textContent = String(meta.label || key);
                    btn.appendChild(labelSpan);

                    if (meta.badge) {
                        const badgeSpan = document.createElement('span');
                        badgeSpan.className = 'px-1.5 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider leading-none bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/20';
                        badgeSpan.dataset.tabBadge = '1';
                        badgeSpan.textContent = String(meta.badge);
                        btn.appendChild(badgeSpan);
                    }

                    if (meta.meta) {
                        const metaSpan = document.createElement('span');
                        metaSpan.className = 'text-[10px] font-bold font-mono tabular-nums opacity-85';
                        metaSpan.textContent = String(meta.meta);
                        btn.appendChild(metaSpan);
                    }
                });
            }

            let feesBody = document.getElementById('fees_table_body');
            let feesCurrentPage = 1;
            const feesItemsPerPage = 10;

            function renderFeesPage(page) {
                const invoices = window.studentInvoices || [];
                feesBody.innerHTML = '';

                if (invoices.length > 0) {
                    let start = (page - 1) * feesItemsPerPage;
                    let end = Math.min(start + feesItemsPerPage, invoices.length);
                    let pageItems = invoices.slice(start, end);

                    pageItems.forEach((inv, idx) => {
                        const rowSl = start + idx + 1;
                        const esc = (str) => String(str ?? '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;');

                        let invoiceNo = inv.invoice_no || 'N/A';
                        let isAdmInv = Boolean(inv.is_admission_invoice);
                        let preparedHeads = Array.isArray(inv.prepared_heads) ? inv.prepared_heads : [];
                        let feeDetails = '';
                        let headsBreakdownRow = '';

                        if (isAdmInv) {
                            const isPromotedPkg = inv.structure_type === 'promoted';
                            const defaultPkgLabel = isPromotedPkg ? 'Session & Annual Fee Package' : 'Admission Fee Package';
                            const admTitle = esc(inv.display_title || (defaultPkgLabel + ' — ' + (inv.structure_name || 'Fee Package')));
                            const badgeCls = isPromotedPkg
                                ? 'bg-emerald-50 dark:bg-themeGreen/20 text-themeGreen'
                                : 'bg-indigo-50 dark:bg-themeBlue/20 text-themeBlue';
                            const badgeText = isPromotedPkg ? 'Session Fee' : 'Admission';
                            const toggleBtn = preparedHeads.length > 0
                                ? `<button type="button" onclick="window.toggleAdmissionHeadsRow(${inv.id})" class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider rounded-md bg-themeBlue/10 text-themeBlue hover:bg-themeBlue hover:text-white transition-colors">Head Breakdown (${preparedHeads.length})</button>`
                                : '';
                            feeDetails = `
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span>${admTitle}</span>
                                    <span class="px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wider rounded-md ${badgeCls}">${badgeText}</span>
                                </div>
                                ${toggleBtn}
                            `;

                            if (preparedHeads.length > 0) {
                                const headRowsHtml = preparedHeads.map((h) => `
                                    <tr class="border-b border-gray-100 dark:border-white/[0.04] last:border-b-0">
                                        <td class="py-1.5 pr-3 text-xs font-bold text-gray-800 dark:text-gray-200">${esc(h.head_name)}${h.is_tuition_head ? ' <span class="ml-1 px-1.5 py-0.5 text-[9px] font-black uppercase rounded bg-themeBlue/10 text-themeBlue">Tuition</span>' : ''}</td>
                                        <td class="py-1.5 px-2 text-xs font-mono text-right text-gray-600 dark:text-gray-400">৳${esc(h.amount)}</td>
                                        <td class="py-1.5 px-2 text-xs font-mono text-right text-amber-600 dark:text-amber-400">৳${esc(h.discount)}</td>
                                        <td class="py-1.5 px-2 text-xs font-mono font-bold text-right text-gray-900 dark:text-gray-100">৳${esc(h.net_amount)}</td>
                                        <td class="py-1.5 px-2 text-xs font-mono font-bold text-right text-themeGreen">৳${esc(h.allocated_paid_amount)}</td>
                                        <td class="py-1.5 pl-2 text-xs font-mono font-black text-right text-red-500">৳${esc(h.due_amount)}</td>
                                    </tr>
                                `).join('');

                                headsBreakdownRow = `
                                    <tr id="adm-heads-row-${inv.id}" class="hidden bg-gray-50/70 dark:bg-themeDark/30">
                                        <td colspan="9" class="!py-3 !px-2">
                                            <div class="rounded-2xl border border-gray-200/70 dark:border-white/[0.08] bg-white dark:bg-themeNavy/70 p-3.5 overflow-x-auto">
                                                <table class="w-full text-left border-collapse tabular-nums">
                                                    <thead>
                                                        <tr class="border-b border-gray-200 dark:border-white/[0.08]">
                                                            <th class="pb-2 pr-3 text-[10px] font-black uppercase tracking-wider text-gray-400 whitespace-nowrap">Fee Head</th>
                                                            <th class="pb-2 px-2 text-[10px] font-black uppercase tracking-wider text-gray-400 text-right whitespace-nowrap">Gross</th>
                                                            <th class="pb-2 px-2 text-[10px] font-black uppercase tracking-wider text-gray-400 text-right whitespace-nowrap">Discount</th>
                                                            <th class="pb-2 px-2 text-[10px] font-black uppercase tracking-wider text-gray-400 text-right whitespace-nowrap">Net</th>
                                                            <th class="pb-2 px-2 text-[10px] font-black uppercase tracking-wider text-gray-400 text-right whitespace-nowrap">Paid</th>
                                                            <th class="pb-2 pl-2 text-[10px] font-black uppercase tracking-wider text-gray-400 text-right whitespace-nowrap">Due</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>${headRowsHtml}</tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                `;
                            }
                        } else {
                            let categoryName = inv.fee_setup && inv.fee_setup.category ? inv.fee_setup.category.name : 'Fee Payment';
                            let feeMonthLabel = '';
                            if (inv.due_date) {
                                try {
                                    const parts = inv.due_date.split('-');
                                    if (parts.length === 3) {
                                        const monthIndex = parseInt(parts[1], 10) - 1;
                                        const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
                                        if (monthIndex >= 0 && monthIndex < 12) {
                                            feeMonthLabel = monthNames[monthIndex];
                                        }
                                    }
                                } catch (e) {
                                    console.error(e);
                                }
                            }
                            if (!feeMonthLabel && inv.fee_setup && inv.fee_setup.fee_month) {
                                feeMonthLabel = inv.fee_setup.fee_month;
                            }
                            let fineAmtVal = inv.fine_amount !== null && inv.fine_amount !== undefined ? parseFloat(inv.fine_amount) : 0;
                            const monthPill = feeMonthLabel
                                ? `<span class="inline-flex items-center px-2 py-0.5 rounded-md bg-sky-50 dark:bg-themeBlue/15 border border-sky-200/60 dark:border-themeBlue/30 text-[10px] font-black uppercase tracking-wider text-themeBlue dark:text-blue-300 whitespace-nowrap">${esc(feeMonthLabel)}</span>`
                                : '';
                            const finePill = fineAmtVal > 0
                                ? `<span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-[9px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300 whitespace-nowrap">+ ৳${fineAmtVal.toFixed(2)} Late Fine</span>`
                                : '';
                            feeDetails = `
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100 whitespace-nowrap">${esc(categoryName)}</span>
                                    ${monthPill}
                                    ${finePill}
                                </div>
                            `;
                        }

                        let grossAmt = inv.gross_amount !== undefined && inv.gross_amount !== null
                            ? parseFloat(inv.gross_amount)
                            : (inv.amount !== null && inv.amount !== undefined ? parseFloat(inv.amount) : 0);
                        let discAmt = inv.discount !== null && inv.discount !== undefined ? parseFloat(inv.discount) : 0;
                        let netAmt = inv.net_amount !== null ? parseFloat(inv.net_amount) : 0;
                        let fineAmt = inv.fine_amount !== null && inv.fine_amount !== undefined ? parseFloat(inv.fine_amount) : 0;
                        let totalBillAmt = netAmt + fineAmt;
                        let paidAmt = inv.paid_amount !== null ? parseFloat(inv.paid_amount) : 0;
                        let dueAmt = inv.due_amount !== null ? parseFloat(inv.due_amount) : 0;
                        let collectorLabel = (inv.collector_names && inv.collector_names !== '—') ? String(inv.collector_names) : '';
                        
                        let status = inv.status || 'Unpaid';
                        let displayStatus = inv.display_status || (dueAmt === 0 && paidAmt === 0 && status !== 'Cancelled' ? 'Waived' : status);
                        let statusClass = 'bg-rose-50 text-rose-600 border border-rose-200/70 dark:bg-rose-950/35 dark:border-rose-500/25 dark:text-rose-400';
                        if (displayStatus === 'Paid') {
                            statusClass = 'bg-emerald-50 text-themeGreen border border-emerald-200/70 dark:bg-themeGreen/15 dark:border-themeGreen/30 dark:text-emerald-400';
                        } else if (displayStatus === 'Waived') {
                            statusClass = 'bg-sky-50 text-themeBlue border border-sky-200/70 dark:bg-themeBlue/15 dark:border-themeBlue/30 dark:text-blue-300';
                        } else if (displayStatus === 'Partially Paid' || displayStatus === 'Partial') {
                            statusClass = 'bg-amber-50 text-amber-600 border border-amber-200/70 dark:bg-amber-950/35 dark:border-amber-500/25 dark:text-amber-400';
                        } else if (displayStatus === 'Cancelled') {
                            statusClass = 'bg-gray-100 text-gray-600 border border-gray-200/80 dark:bg-gray-800/80 dark:border-white/[0.08] dark:text-gray-400';
                        }

                        let actionButtons = [];
                        if (inv.pos_print_url && status !== 'Cancelled') {
                            actionButtons.push(`
                                <a href="${esc(inv.pos_print_url)}" target="_blank"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider rounded-lg bg-gray-50 hover:bg-themeBlue hover:text-white dark:bg-themeDark/70 dark:hover:bg-themeBlue text-gray-700 dark:text-gray-200 transition-all border border-gray-200 dark:border-white/[0.08] whitespace-nowrap"
                                    title="Print Receipt">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                    Receipt
                                </a>
                            `);
                        }
                        if (status === 'Cancelled' && window.canRestoreInvoices) {
                            actionButtons.push(`
                                <button type="button"
                                    onclick="openRestoreInvoiceModal(${inv.id})"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider rounded-lg bg-sky-50 text-themeBlue hover:bg-themeBlue hover:text-white dark:bg-themeBlue/20 dark:hover:bg-themeBlue dark:text-blue-300 dark:hover:text-white transition-all border border-themeBlue/30 hover:shadow-sm whitespace-nowrap"
                                    title="Restore Cancelled Invoice">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                    Restore
                                </button>
                            `);
                        }
                        let actionHtml = actionButtons.length > 0
                            ? `<div class="inline-flex items-center justify-end gap-1.5 flex-nowrap">${actionButtons.join('')}</div>`
                            : `<span class="text-xs text-gray-300 dark:text-gray-600 font-mono">—</span>`;

                        feesBody.innerHTML += `
                            <tr class="transition-colors">
                                <td class="py-0 px-0 text-center font-mono font-black text-gray-500 dark:text-gray-400 text-xs whitespace-nowrap">${rowSl}</td>
                                <td class="py-0 px-0 whitespace-nowrap">
                                    <span class="font-mono font-black text-xs text-themeBlue dark:text-blue-400 whitespace-nowrap">${esc(invoiceNo)}</span>
                                </td>
                                <td class="py-0 px-0">${feeDetails}</td>
                                <td class="py-0 px-0 text-right whitespace-nowrap">
                                    ${discAmt > 0
                                        ? `<span class="text-xs font-black text-amber-600 dark:text-amber-400 font-mono">- ৳${discAmt.toFixed(2)}</span>`
                                        : `<span class="text-xs font-mono text-gray-400 dark:text-gray-500">—</span>`}
                                </td>
                                <td class="py-0 px-0 text-right whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900 dark:text-gray-100 font-mono">৳${totalBillAmt.toFixed(2)}</div>
                                    ${discAmt > 0 ? `<div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 font-mono">Gross: ৳${grossAmt.toFixed(2)}</div>` : ''}
                                    ${fineAmt > 0 ? `<div class="text-[10px] font-bold text-amber-600 dark:text-amber-400 font-mono">৳${netAmt.toFixed(2)} + ৳${fineAmt.toFixed(2)} fine</div>` : ''}
                                </td>
                                <td class="py-0 px-0 text-right whitespace-nowrap">
                                    <div class="text-sm font-bold ${paidAmt > 0 ? 'text-themeGreen dark:text-emerald-400' : 'text-gray-400 dark:text-gray-500'} font-mono">৳${paidAmt.toFixed(2)}</div>
                                    ${collectorLabel ? `<div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 max-w-[140px] truncate ml-auto" title="${esc(collectorLabel)}">By ${esc(collectorLabel)}</div>` : ''}
                                </td>
                                <td class="py-0 px-0 text-right whitespace-nowrap">
                                    <span class="text-sm font-black ${dueAmt > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-400 dark:text-gray-500'} font-mono">৳${dueAmt.toFixed(2)}</span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap ${statusClass}">${esc(displayStatus)}</span>
                                </td>
                                <td class="py-0 px-0 text-right whitespace-nowrap">
                                    ${actionHtml}
                                </td>
                            </tr>
                            ${headsBreakdownRow}
                        `;
                    });

                    // Update controls with MACS numbered pagination pills
                    const totalPages = Math.ceil(invoices.length / feesItemsPerPage);
                    if (invoices.length > feesItemsPerPage) {
                        document.getElementById('fees_pagination_container').classList.remove('hidden');
                        document.getElementById('fees_pagination_info').innerText = `Showing ${start + 1} to ${end} of ${invoices.length} entries`;
                        document.getElementById('fees_prev_btn').disabled = (page === 1);
                        document.getElementById('fees_next_btn').disabled = (end >= invoices.length);

                        const pageNumbersEl = document.getElementById('fees_page_numbers');
                        if (pageNumbersEl) {
                            let numsHtml = '';
                            for (let p = 1; p <= totalPages; p++) {
                                const isCurrent = p === page;
                                numsHtml += `
                                    <button type="button" data-fees-page="${p}" class="h-9 min-w-[2.25rem] px-2.5 rounded-xl text-xs font-mono font-black transition-all ${isCurrent ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'bg-white dark:bg-themeDark/60 border border-gray-200 dark:border-white/[0.08] text-gray-600 dark:text-gray-300 hover:border-themeBlue hover:text-themeBlue'}">${p}</button>
                                `;
                            }
                            pageNumbersEl.innerHTML = numsHtml;
                            pageNumbersEl.querySelectorAll('[data-fees-page]').forEach(btn => {
                                btn.onclick = () => {
                                    feesCurrentPage = parseInt(btn.getAttribute('data-fees-page'), 10);
                                    renderFeesPage(feesCurrentPage);
                                };
                            });
                        }
                    } else {
                        document.getElementById('fees_pagination_container').classList.add('hidden');
                    }
                } else {
                    feesBody.innerHTML = `
                        <tr>
                            <td colspan="9"><div class="py-8 text-center text-xs font-semibold text-gray-400 dark:text-gray-500">No Fee Invoices Found.</div></td>
                        </tr>
                    `;
                    document.getElementById('fees_pagination_container').classList.add('hidden');
                }
            }

            document.getElementById('fees_prev_btn').onclick = () => {
                if (feesCurrentPage > 1) {
                    feesCurrentPage--;
                    renderFeesPage(feesCurrentPage);
                }
            };

            document.getElementById('fees_next_btn').onclick = () => {
                if (feesCurrentPage * feesItemsPerPage < (window.studentInvoices || []).length) {
                    feesCurrentPage++;
                    renderFeesPage(feesCurrentPage);
                }
            };

            function renderScopedMarks(scopedMarks) {
                const resultsBody = document.getElementById('results_table_body');
                resultsBody.innerHTML = '';

                let totalGPA = 0;
                let validGpaCount = 0;
                let subjectMarksMap = {};

                if (scopedMarks.length > 0) {
                    scopedMarks.forEach(m => {
                        let examName = m.exam ? (m.exam.name || m.exam.exam_name) : 'N/A';
                        let subjectName = m.subject ? m.subject.subject_name : 'N/A';
                        let totalVal = m.total_mark !== null ? parseFloat(m.total_mark) : 0;
                        let letterGrade = m.letter_grade || 'N/A';
                        let gradePoint = m.grade_point !== null ? parseFloat(m.grade_point) : 0.0;
                        let status = m.is_absent ? 'Absent' : (gradePoint > 0 ? 'Passed' : 'Failed');

                        if (!subjectMarksMap[subjectName]) {
                            subjectMarksMap[subjectName] = [];
                        }
                        subjectMarksMap[subjectName].push(totalVal);

                        if (!m.is_absent) {
                            totalGPA += gradePoint;
                            validGpaCount++;
                        }

                        let statusClass = status === 'Passed'
                            ? 'bg-emerald-50 text-themeGreen border border-emerald-200/70 dark:bg-themeGreen/15 dark:border-themeGreen/30 dark:text-emerald-400'
                            : (status === 'Absent'
                                ? 'bg-amber-50 text-amber-600 border border-amber-200/70 dark:bg-amber-950/35 dark:border-amber-500/25 dark:text-amber-400'
                                : 'bg-rose-50 text-rose-600 border border-rose-200/70 dark:bg-rose-950/35 dark:border-rose-500/25 dark:text-rose-400');

                        resultsBody.innerHTML += `
                            <tr class="transition-colors">
                                <td class="py-0 px-0 whitespace-nowrap">
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100">${examName}</span>
                                </td>
                                <td class="py-0 px-0 whitespace-nowrap">
                                    <span class="text-sm font-bold text-gray-600 dark:text-gray-300">${subjectName}</span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="text-sm font-bold text-gray-900 dark:text-white font-mono">${totalVal.toFixed(1)}</span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center justify-center min-w-[2rem] px-2 py-0.5 rounded-lg bg-gray-100/80 dark:bg-themeDark/60 text-xs font-black font-mono text-gray-800 dark:text-gray-200">${letterGrade}</span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="text-sm font-black text-themeBlue dark:text-blue-400 font-mono">${gradePoint.toFixed(2)}</span>
                                </td>
                                <td class="py-0 px-0 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider rounded-lg ${statusClass}">${status}</span>
                                </td>
                            </tr>
                        `;
                    });
                } else {
                    resultsBody.innerHTML = `
                        <tr>
                            <td colspan="6"><div class="py-8 text-center text-xs font-semibold text-gray-400 dark:text-gray-500">No Exam Marks Recorded For This Session.</div></td>
                        </tr>
                    `;
                }

                let avgGpa = validGpaCount > 0 ? (totalGPA / validGpaCount) : 0.0;
                document.getElementById('gpa_aggregate').innerText = avgGpa.toFixed(2);
                document.getElementById('gpa_bar').style.width = ((avgGpa / 5.0) * 100) + '%';

                let evalLabel = 'Needs Review';
                if (avgGpa >= 4.0) evalLabel = 'Excellent';
                else if (avgGpa >= 3.0) evalLabel = 'Good';
                else if (avgGpa >= 2.0) evalLabel = 'Average';
                document.getElementById('evaluation_label').innerText = evalLabel;

                let distContainer = document.getElementById('subjects_distribution_container');
                distContainer.innerHTML = '';
                let subjectsList = Object.keys(subjectMarksMap);
                if (subjectsList.length > 0) {
                    subjectsList.forEach(subjectName => {
                        let values = subjectMarksMap[subjectName];
                        let avgMark = values.reduce((a, b) => a + b, 0) / values.length;
                        let barWidth = Math.min(avgMark, 100);
                        let colorClass = avgMark >= 80 ? 'bg-themeGreen' : (avgMark >= 50 ? 'bg-themeBlue' : 'bg-red-500');
                        distContainer.innerHTML += `
                            <div>
                                <div class="flex justify-between items-center text-xs font-semibold mb-1">
                                    <span class="text-gray-700 dark:text-gray-300 font-bold">${subjectName}</span>
                                    <span class="font-mono text-gray-500 dark:text-gray-400">${avgMark.toFixed(1)} Avg</span>
                                </div>
                                <div class="w-full bg-gray-50 dark:bg-themeDark h-1.5 rounded-full overflow-hidden border border-gray-100/50 dark:border-white/[0.04]">
                                    <div class="${colorClass} h-full rounded-full transition-all duration-500" style="width: ${barWidth}%"></div>
                                </div>
                            </div>
                        `;
                    });
                } else {
                    distContainer.innerHTML = `<span class="text-xs font-semibold text-gray-400 dark:text-gray-500">No Subject Distribution Stats Available.</span>`;
                }
            }

            window.applyProfileSessionTab = function (sessionKey) {
                const key = String(sessionKey || 'all');

                // 1. Attendance Ring & Breakdown
                const attData = (window.studentAttendanceBySession && window.studentAttendanceBySession[key])
                    || { total: 0, present: 0, absent: 0, late: 0, percentage: 100 };
                document.getElementById('attendance_percentage_val').innerText = attData.percentage + '%';
                document.getElementById('attendance_present_days').innerText = attData.present;
                document.getElementById('attendance_absent_days').innerText = attData.absent;
                document.getElementById('attendance_late_days').innerText = attData.late;
                const circumference = 238.76;
                document.getElementById('attendance_circle').setAttribute('stroke-dashoffset', circumference - (attData.percentage / 100) * circumference);

                // 2. Fees & Invoices + Accurate Summary KPIs
                window.studentInvoices = (key === 'all')
                    ? window.studentAllInvoices
                    : window.studentAllInvoices.filter((inv) => String(inv.resolved_session_year_id ?? inv.session_year_id ?? '') === key);

                let totalGross = 0;
                let totalDiscount = 0;
                let discountedInvCount = 0;
                let totalBilled = 0;
                let totalPaid = 0;
                let totalDue = 0;
                window.studentInvoices.forEach((inv) => {
                    if (inv.status === 'Cancelled') return;
                    let grossAmt = inv.gross_amount !== undefined && inv.gross_amount !== null
                        ? parseFloat(inv.gross_amount)
                        : (inv.amount !== null && inv.amount !== undefined ? parseFloat(inv.amount) : 0);
                    let discAmt = inv.discount !== null && inv.discount !== undefined ? parseFloat(inv.discount) : 0;
                    let netAmt = inv.net_amount !== null ? parseFloat(inv.net_amount) : 0;
                    let fineAmt = inv.fine_amount !== null && inv.fine_amount !== undefined ? parseFloat(inv.fine_amount) : 0;
                    let paidAmt = inv.paid_amount !== null ? parseFloat(inv.paid_amount) : 0;
                    let dueAmt = inv.due_amount !== null ? parseFloat(inv.due_amount) : 0;
                    totalGross += grossAmt;
                    totalDiscount += discAmt;
                    if (discAmt > 0) discountedInvCount++;
                    totalBilled += (netAmt + fineAmt);
                    totalPaid += paidAmt;
                    totalDue += dueAmt;
                });
                document.getElementById('summary_total_billed').innerText = '৳' + totalBilled.toFixed(2);
                const discEl = document.getElementById('summary_total_discount');
                if (discEl) discEl.innerText = '৳' + totalDiscount.toFixed(2);
                const discCountEl = document.getElementById('summary_discount_count_hint');
                if (discCountEl) discCountEl.innerText = discountedInvCount + ' discounted';
                const grossHintEl = document.getElementById('summary_total_gross_hint');
                if (grossHintEl) {
                    if (totalDiscount > 0) {
                        grossHintEl.innerText = 'Gross: ৳' + totalGross.toFixed(2);
                        grossHintEl.classList.remove('hidden');
                    } else {
                        grossHintEl.classList.add('hidden');
                    }
                }
                document.getElementById('summary_total_paid').innerText = '৳' + totalPaid.toFixed(2);
                document.getElementById('summary_total_due').innerText = '৳' + totalDue.toFixed(2);

                feesCurrentPage = 1;
                renderFeesPage(feesCurrentPage);

                // 3. Exam Marks, GPA & Subject Performance Distribution
                const scopedMarks = (key === 'all')
                    ? window.studentAllMarks
                    : window.studentAllMarks.filter((m) => String(m.resolved_session_year_id ?? m.session_year_id ?? '') === key);
                renderScopedMarks(scopedMarks);
            };

            // Initialize active tab to student's current/default session (Option 1A)
            window.dispatchEvent(new CustomEvent('profile-set-session-tab', { detail: defaultProfileTab }));
            window.applyProfileSessionTab(defaultProfileTab);

            // ==========================================
            // DYNAMIC CUSTOMIZED FEES PROCESSING
            // ==========================================
            let customFees = res.data.customFees || [];
            let feeCategories = res.data.feeCategories || [];
            
            // Populate category dropdown via Alpine.js event
            window.dispatchEvent(new CustomEvent('populate-categories', { detail: feeCategories }));

            renderCustomFees(customFees);

            // Hide Loading Overlay
            document.getElementById('loadingOverlay').classList.add('opacity-0', 'pointer-events-none');
            setTimeout(() => document.getElementById('loadingOverlay').classList.add('hidden'), 300);

        } catch (err) {
            console.error(err);
            await showAlert("Critical Error: Failed to fetch student profile details.", "Error");
            window.location.href = '/students';
        }
    }

    document.addEventListener('DOMContentLoaded', loadStudentData);

    function openRestoreInvoiceModal(id, invoiceNo, netAmount, feeDetails) {
        activeRestoreInvoiceId = id;
        let inv = (window.studentInvoices || []).find(i => Number(i.id) === Number(id));

        if (inv) {
            invoiceNo = inv.invoice_no || 'N/A';
            let categoryName = inv.fee_setup && inv.fee_setup.category ? inv.fee_setup.category.name : 'Fee Payment';
            let feeMonth = '';
            if (inv.due_date) {
                try {
                    const parts = inv.due_date.split('-');
                    if (parts.length === 3) {
                        const monthIndex = parseInt(parts[1], 10) - 1;
                        const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
                        if (monthIndex >= 0 && monthIndex < 12) {
                            feeMonth = ` (${monthNames[monthIndex]})`;
                        }
                    }
                } catch (e) {
                    console.error(e);
                }
            }
            if (!feeMonth && inv.fee_setup && inv.fee_setup.fee_month) {
                feeMonth = ` (${inv.fee_setup.fee_month})`;
            }
            feeDetails = categoryName + feeMonth;
            netAmount = inv.net_amount !== null ? parseFloat(inv.net_amount) : 0;
        }

        const invNoEl = document.getElementById('modal_restore_inv_no');
        const detailsEl = document.getElementById('modal_restore_details');
        const netEl = document.getElementById('modal_restore_net');
        const reasonInput = document.getElementById('restore_reason_input');

        if (invNoEl) invNoEl.innerText = invoiceNo || 'INV-XXXX';
        if (detailsEl) detailsEl.innerText = feeDetails || 'Tuition Fee';
        if (netEl) netEl.innerText = '৳' + (parseFloat(netAmount) || 0).toFixed(2);
        if (reasonInput) reasonInput.value = '';

        const modal = document.getElementById('restoreInvoiceModal');
        const card = document.getElementById('restoreInvoiceModalCard');
        if (!modal) return;
        modal.classList.remove('hidden');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            if (card) {
                card.classList.remove('scale-95');
                card.classList.add('scale-100');
            }
            if (reasonInput) reasonInput.focus();
        }, 20);
    }

    function closeRestoreInvoiceModal() {
        activeRestoreInvoiceId = null;
        const modal = document.getElementById('restoreInvoiceModal');
        const card = document.getElementById('restoreInvoiceModalCard');
        if (!modal) return;
        modal.classList.add('opacity-0');
        if (card) {
            card.classList.remove('scale-100');
            card.classList.add('scale-95');
        }
        setTimeout(() => {
            modal.classList.add('hidden');
        }, 300);
    }

    // Close restore modal on backdrop click
    document.addEventListener('click', function(e) {
        const modal = document.getElementById('restoreInvoiceModal');
        if (modal && !modal.classList.contains('hidden') && e.target === modal) {
            closeRestoreInvoiceModal();
        }
    });

    async function submitRestoreInvoice() {
        if (!activeRestoreInvoiceId) return;

        const reasonInput = document.getElementById('restore_reason_input');
        const reason = reasonInput ? reasonInput.value.trim() : '';
        if (!reason || reason.length < 3) {
            await showAlert("Please enter a valid restoration reason (minimum 3 characters).", "Reason Required");
            if (reasonInput) reasonInput.focus();
            return;
        }

        const confirmBtn = document.getElementById('confirm_restore_btn');
        const originalBtnHtml = confirmBtn ? confirmBtn.innerHTML : '<span>Restore Invoice</span>';

        try {
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.innerHTML = `
                    <svg class="w-4 h-4 animate-spin inline-block mr-1.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Restoring...</span>
                `;
            }

            const invoiceIdToRestore = activeRestoreInvoiceId;

            let res = await axios.post(`/fees/invoice/${invoiceIdToRestore}/restore`, {
                reason: reason,
                confirm: true,
                student_id: studentId
            }, getAuthHeaders());

            closeRestoreInvoiceModal();

            if (res.data.success || res.data.status === 'success') {
                await loadStudentData();
                await showAlert(res.data.message || "Invoice restored successfully.", "Invoice Restored");
            } else {
                await showAlert(res.data.message || "Failed to restore invoice.", "Restoration Failed");
            }
        } catch (err) {
            let errMsg = err.response?.data?.message || (err.message ? err.message : "Restoration request failed.");
            await showAlert(errMsg, "Restoration Blocked");
        } finally {
            if (confirmBtn) {
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = originalBtnHtml;
            }
        }
    }
    async function syncRfidCardSingle(studentId) {
        try {
            document.getElementById('loadingOverlay').classList.remove('hidden', 'opacity-0', 'pointer-events-none');
            
            let res = await axios.post(`/ajax/students/${studentId}/sync-card`, {}, getAuthHeaders());
            if (res.data.status === 'success') {
                document.getElementById('view_card_number').innerText = res.data.card_number;
                await showAlert(res.data.message, "Sync Success");
            } else {
                await showAlert(res.data.message || "Failed to sync card.", "Error");
            }
        } catch (err) {
            let errMsg = err.response?.data?.message || "Card sync failed.";
            await showAlert(errMsg, "Error");
        } finally {
            document.getElementById('loadingOverlay').classList.add('opacity-0', 'pointer-events-none');
            setTimeout(() => document.getElementById('loadingOverlay').classList.add('hidden'), 300);
        }
    }

    function renderCustomFees(fees) {
        let customFeesBody = document.getElementById('custom_fees_table_body');
        customFeesBody.innerHTML = '';
        if (fees.length > 0) {
            fees.forEach(f => {
                let catName = f.category ? f.category.name : 'Unknown';
                let sessionBadge = f.session_year && f.session_year.session_name
                    ? ` <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded-md bg-blue-50 dark:bg-themeBlue/15 text-[10px] font-black text-themeBlue">${f.session_year.session_name}</span>`
                    : '';
                let amount = parseFloat(f.amount);
                customFeesBody.innerHTML += `
                    <tr class="transition-colors">
                        <td class="py-0 px-0 whitespace-nowrap">
                            <span class="text-sm font-bold text-gray-900 dark:text-gray-100">${catName}</span>${sessionBadge}
                        </td>
                        <td class="py-0 px-0 text-right whitespace-nowrap">
                            <span class="text-sm font-black text-themeGreen dark:text-emerald-400 font-mono">৳${amount.toFixed(2)}</span>
                        </td>
                        <td class="py-0 px-0 text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" onclick="deleteCustomFee(${f.id})" class="action-btn text-red-600 hover:text-red-800 hover:border-red-600" title="Delete">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                    </svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            });
        } else {
            customFeesBody.innerHTML = `
                <tr>
                    <td colspan="3"><div class="py-6 text-center text-xs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-widest">No customized fees configured</div></td>
                </tr>
            `;
        }
    }

    function openCustomFeeModal() {
        document.getElementById('customFeeModal').classList.remove('hidden');
        window.dispatchEvent(new CustomEvent('reset-category-dropdown'));
        document.getElementById('custom_fee_amount').value = '';
    }

    function closeCustomFeeModal() {
        document.getElementById('customFeeModal').classList.add('hidden');
    }

    async function saveCustomFee() {
        let catId = document.getElementById('custom_fee_category_id').value;
        let amount = document.getElementById('custom_fee_amount').value;
        if (!catId || !amount) {
            await showAlert("Please select a category and enter an amount.", "Validation Error");
            return;
        }
        
        try {
            document.getElementById('loadingOverlay').classList.remove('hidden', 'opacity-0', 'pointer-events-none');
            closeCustomFeeModal();

            let res = await axios.post(`/ajax/students/${studentId}/custom-fees`, {
                fee_category_id: catId,
                amount: amount
            }, getAuthHeaders());

            if (res.data.status === 'success') {
                let reloadRes = await axios.get(`/ajax/students/${studentId}/custom-fees`, getAuthHeaders());
                renderCustomFees(reloadRes.data.data);
                await showAlert(res.data.message, "Success");
            }
        } catch (err) {
            let errMsg = err.response?.data?.message || "Failed to save customized fee.";
            await showAlert(errMsg, "Error");
        } finally {
            document.getElementById('loadingOverlay').classList.add('opacity-0', 'pointer-events-none');
            setTimeout(() => document.getElementById('loadingOverlay').classList.add('hidden'), 300);
        }
    }

    async function deleteCustomFee(feeId) {
        let confirmDelete = await showConfirm("Delete Custom Fee?", "Are you sure you want to remove this customized fee? The student will be billed standard fees for this category.");
        if (!confirmDelete) return;

        try {
            document.getElementById('loadingOverlay').classList.remove('hidden', 'opacity-0', 'pointer-events-none');

            let res = await axios.delete(`/ajax/students/custom-fees/${feeId}`, getAuthHeaders());
            if (res.data.status === 'success') {
                let reloadRes = await axios.get(`/ajax/students/${studentId}/custom-fees`, getAuthHeaders());
                renderCustomFees(reloadRes.data.data);
                await showAlert(res.data.message, "Success");
            }
        } catch (err) {
            let errMsg = err.response?.data?.message || "Failed to delete customized fee.";
            await showAlert(errMsg, "Error");
        } finally {
            document.getElementById('loadingOverlay').classList.add('opacity-0', 'pointer-events-none');
            setTimeout(() => document.getElementById('loadingOverlay').classList.add('hidden'), 300);
        }
    }

    async function pushToDevice() {
        try {
            let confirmed = await showConfirm("Push Student to Device", "Do you want to push this student's record to the biometric device?");
            if (!confirmed) return;

            document.getElementById('loadingOverlay').classList.remove('hidden', 'opacity-0', 'pointer-events-none');

            let res = await axios.post(`/ajax/students/${studentId}/push-to-device`, {}, getAuthHeaders());
            if (res.data.status === 'success') {
                await showAlert(res.data.message, "Push Success");
            } else {
                await showAlert(res.data.message || "Failed to push student to device.", "Error");
            }
        } catch (err) {
            let errMsg = err.response?.data?.message || "Device sync failed.";
            await showAlert(errMsg, "Push Error");
        } finally {
            document.getElementById('loadingOverlay').classList.add('opacity-0', 'pointer-events-none');
            setTimeout(() => document.getElementById('loadingOverlay').classList.add('hidden'), 300);
        }
    }

    window.toggleAdmissionHeadsRow = function(invoiceId) {
        const row = document.getElementById('adm-heads-row-' + invoiceId);
        if (row) {
            row.classList.toggle('hidden');
        }
    };

    if (typeof window.datePicker !== 'function') {
        window.datePicker = function(initialValue = '') {
            const today = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const parsed = (initialValue && /^\d{4}-\d{2}-\d{2}$/.test(initialValue))
                ? new Date(initialValue + 'T00:00:00')
                : today;
            return {
                show: false,
                mOpen: false,
                formatted: initialValue || '',
                year: parsed.getFullYear(),
                month: parsed.getMonth(),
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
                    this.blankDays = Array.from({ length: firstDay }, (_, i) => i + 1);
                    this.daysInMonth = Array.from({ length: totalDays }, (_, i) => i + 1);
                },
                selectDay(day) {
                    const y = parseInt(this.year, 10) || today.getFullYear();
                    this.formatted = `${y}-${pad(this.month + 1)}-${pad(day)}`;
                    this.show = false;
                },
                isSelected(day) {
                    const y = parseInt(this.year, 10) || today.getFullYear();
                    return this.formatted === `${y}-${pad(this.month + 1)}-${pad(day)}`;
                }
            };
        };
    }

    @if(auth()->user()?->hasAccess('fees.invoices.generate'))
    window.openGenerateAdmissionInvoiceModal = function() {
        const s = window.studentProfileData || {};
        const studentName = s.student_name || 'Student';
        const classLabel = s.school_class?.class_name || s.schoolClass?.class_name || '';
        const branchLabel = s.branch?.branch_name || '';
        const sessionLabel = s.session_year?.session_name || s.sessionYear?.session_name || '';
        const meta = [branchLabel, classLabel, sessionLabel].filter(Boolean).join(' • ');
        window.dispatchEvent(new CustomEvent('open-generate-admission-invoice-modal', {
            detail: {
                is_regeneration: Boolean(window.hasCancelledAdmissionInvoice),
                student_summary: meta ? `${studentName} (${meta})` : studentName,
            }
        }));
    };

    window.generateAdmissionInvoiceModalComponent = function() {
        return {
            isOpen: false,
            isSubmitting: false,
            modalTitle: 'Generate Admission Invoice',
            studentSummary: '',
            discountType: 'none',
            discountLabel: 'No Discount',
            discountValue: '0.00',
            dueDate: '',
            discOpen: false,
            discountOptions: [
                { value: 'none', label: 'No Discount' },
                { value: 'fixed', label: 'Fixed Amount (৳)' },
                { value: 'percentage', label: 'Percentage (%)' },
            ],

            open(detail) {
                this.modalTitle = detail?.is_regeneration ? 'Regenerate Admission Invoice' : 'Generate Admission Invoice';
                this.studentSummary = detail?.student_summary || '';
                this.discountType = 'none';
                this.discountLabel = 'No Discount';
                this.discountValue = '0.00';
                this.dueDate = '';
                this.discOpen = false;
                this.isOpen = true;
            },

            close() {
                this.isOpen = false;
                this.discOpen = false;
            },

            async submit() {
                if (this.isSubmitting) return;

                const confirmed = await showConfirm(
                    this.modalTitle,
                    'Generate an active Admission Fee invoice from the active package for this student\'s branch, class, and session?'
                );
                if (!confirmed) return;

                this.isSubmitting = true;
                try {
                    const res = await axios.post(`/fees/invoice/admission/${studentId}`, {
                        discount_type: this.discountType,
                        discount_value: this.discountType === 'none' ? '0.00' : (this.discountValue || '0.00'),
                        due_date: this.dueDate || null,
                    }, getAuthHeaders());

                    if (res.data?.success) {
                        this.close();
                        await showSuccess(res.data.message || 'Admission invoice generated successfully.');
                        await loadStudentData();
                    } else {
                        await showAlert(res.data?.message || 'Unable to generate admission invoice.', 'Generation Failed');
                    }
                } catch (err) {
                    const errMsg = err.response?.data?.message || 'Unable to generate admission invoice.';
                    await showAlert(errMsg, 'Generation Error');
                } finally {
                    this.isSubmitting = false;
                }
            }
        };
    };
    @endif
</script>
@endpush