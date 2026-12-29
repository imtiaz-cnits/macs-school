@extends('tyro-dashboard::layouts.admin')

@section('title', 'Generate Marksheet')

@section('content')
<div x-data="marksheetGenerator(
    @js($classSections ?? []),
    @js($examsPayload ?? []),
    @js($sessions->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) $s->session_name])->values()->all()),
    @js($branches->map(fn ($b) => ['id' => (int) $b->id, 'name' => (string) $b->branch_name])->values()->all()),
    {{ $defaultSessionId ? (int) $defaultSessionId : 'null' }},
    {{ $defaultBranchId ? (int) $defaultBranchId : 'null' }}
)" class="w-full min-h-screen">
    
    <!-- Header Section -->
    <div class="mb-8 flex flex-col md:flex-row justify-between items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <circle cx="12" cy="8" r="7"/>
                    <polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>
                </svg>
                Marksheet Hub
            </h1>
            <p class="text-sm font-medium text-gray-555 dark:text-gray-400 mt-1">Generate official academic progress report marksheets (Single Exam or 3-Term Combined)</p>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-6 p-4 bg-red-100 dark:bg-red-950/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 font-bold rounded-r-lg shadow-sm">
            {{ $errors->first() }}
        </div>
    @endif

    <!-- Form Card Wrapper -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
        <form action="{{ route('results.generate') }}" method="POST" target="_blank" @submit="
            if(!form.session_year_id) { event.preventDefault(); showAlert('Please select Academic Session!', 'Validation'); return; }
            if(!form.branch_id) { event.preventDefault(); showAlert('Please select Branch!', 'Validation'); return; }
            if(availableExams.length === 0) { event.preventDefault(); showAlert('No exams are configured for the selected academic session.', 'Validation'); return; }
            if(reportType === 'single' && !form.exam_id) { event.preventDefault(); showAlert('Please select Exam!', 'Validation'); return; }
            if(!form.student_identity && !form.class_id) { event.preventDefault(); showAlert('Please enter a Student ID/Roll OR select a Class for bulk marksheet generation!', 'Validation'); return; }
        ">
            @csrf
            
            <input type="hidden" name="report_type" :value="reportType">
            <input type="hidden" name="session_year_id" :value="form.session_year_id">
            <input type="hidden" name="branch_id" :value="form.branch_id">
            <input type="hidden" name="exam_id" :value="form.exam_id">
            <input type="hidden" name="class_id" :value="form.class_id">
            <input type="hidden" name="section_id" :value="form.section_id">
            <input type="hidden" name="publish_date" :value="form.publish_date">

            <!-- Report Type Switcher Tabs -->
            <div class="mb-8 p-1.5 bg-gray-50 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] rounded-2xl flex flex-row gap-1.5 sm:gap-2 max-w-xl mx-auto">
                <button type="button" @click="reportType = 'single'" class="flex-1 min-w-0 py-2.5 sm:py-3 px-2.5 sm:px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all flex items-center justify-start sm:justify-center gap-1.5 sm:gap-2" :class="reportType === 'single' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-md' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span class="leading-tight">Single Exam</span>
                </button>
                <button type="button" @click="reportType = 'combined'" class="flex-1 min-w-0 py-2.5 sm:py-3 px-2.5 sm:px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all flex items-center justify-start sm:justify-center gap-1.5 sm:gap-2" :class="reportType === 'combined' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-md' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span class="leading-tight">Combined 3-Terms</span>
                </button>
            </div>

            <!-- Notice for Combined Report -->
            <template x-if="reportType === 'combined'">
                <div class="mb-6 p-4 bg-indigo-50 dark:bg-themeBlue/10 border border-themeBlue/20 rounded-2xl flex items-center gap-3">
                    <svg class="w-5 h-5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <p class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                        Generates the comprehensive <strong>3-Term Progress Report</strong> (1st Term + 2nd Term + Annual Exam) with final cumulative GPA, LG, and term-by-term merit positions.
                    </p>
                </div>
            </template>
            
            <!-- Empty-Exam Guard Banner (Option 2A) -->
            <template x-if="form.session_year_id && availableExams.length === 0">
                <div class="mb-6 p-4 bg-amber-50 dark:bg-amber-950/25 border border-amber-200 dark:border-amber-500/30 rounded-2xl flex items-center gap-3">
                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/>
                    </svg>
                    <p class="text-xs font-semibold text-amber-800 dark:text-amber-200">
                        No exams are configured for <strong x-text="sessionText"></strong> yet. Switch to a session with exams to generate marksheets.
                    </p>
                </div>
            </template>

            <!-- Balanced 2x3 Grid (Row 1: Branch, Session, Class | Row 2: Exam/Included, Student ID/Roll, Publish Date) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                <!-- Row 1 Col 1: Branch Dropdown (Option 1A Required) -->
                <div class="relative" @click.away="if(activeDropdown === 'branch') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Branch *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'branch' ? null : 'branch'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="branchText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($branches as $branch)
                            <button type="button" @click="selectBranch(@js((string) $branch->id), @js((string) $branch->branch_name))" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.branch_id) === @js((string) $branch->id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $branch->branch_name }}</span>
                                <template x-if="String(form.branch_id) === @js((string) $branch->id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Row 1 Col 2: Session Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'session') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Academic Session *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'session' ? null : 'session'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sessionText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($sessions as $session)
                            <button type="button" @click="selectSession(@js((string) $session->id), @js((string) $session->session_name))" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.session_year_id) === @js((string) $session->id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $session->session_name }}</span>
                                <template x-if="String(form.session_year_id) === @js((string) $session->id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Row 1 Col 3: Class Dropdown (Helper for Roll lookup or Bulk Target) -->
                <div class="relative" @click.away="if(activeDropdown === 'class') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Class <span class="text-themeBlue font-bold">(Required for Bulk)</span></label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'class' ? null : 'class'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="classText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectClass('', 'All Classes')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors text-gray-500 dark:text-gray-400">
                            <span>All Classes</span>
                        </button>
                        @foreach($classes as $class)
                            <button type="button" @click="selectClass(@js((string) $class->id), @js((string) $class->class_name))" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.class_id) === @js((string) $class->id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $class->class_name }}</span>
                                <template x-if="String(form.class_id) === @js((string) $class->id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Row 2 Col 1: Dynamic Exam Dropdown (Visible only for Single Exam, Option 2A) -->
                <div class="relative" x-show="reportType === 'single'" @click.away="if(activeDropdown === 'exam') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Select Exam *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'exam' ? null : 'exam'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left" :class="availableExams.length === 0 ? 'text-gray-400 dark:text-gray-500' : 'text-gray-700 dark:text-gray-200'">
                        <span class="truncate" x-text="examText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'exam'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <template x-if="availableExams.length === 0">
                            <div class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 text-center">
                                No exams found for selected session
                            </div>
                        </template>
                        <template x-for="exam in availableExams" :key="'exam-' + exam.id">
                            <button type="button" @click="selectExam(exam.id, exam.name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.exam_id) === String(exam.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span x-text="exam.name"></span>
                                <template x-if="String(form.exam_id) === String(exam.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Row 2 Col 1: Combined Info Card when in combined mode -->
                <div x-show="reportType === 'combined'" class="flex flex-col justify-center">
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Included Exams</label>
                    <div class="h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center text-xs font-bold truncate"
                         :class="availableExams.length === 0 ? 'text-amber-600 dark:text-amber-400' : 'text-themeBlue'"
                         x-text="availableExams.length === 0 ? 'No exams configured for selected session' : availableExams.map(e => e.name).join(' + ')">
                    </div>
                </div>

                <!-- Row 2 Col 2: Student Identity -->
                <div>
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Student ID or Roll</label>
                    <input type="text" name="student_identity" x-model="form.student_identity" placeholder="Enter ID / Roll (Leave empty for All Class Students)" class="w-full h-11 px-4 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                </div>

                <!-- Custom Publish Date Picker (Rule-10 Alpine.js Date Picker) -->
                <div class="relative" x-data="datePicker(form.publish_date)" @date-selected.window="if($event.detail) form.publish_date = $event.detail" @click.away="show = false; mOpen = false">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Publish Date</label>
                    <button type="button" @click="show = !show; mOpen = false" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="formatDisplay(value)"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </button>

                    <!-- Calendar Dropdown Panel -->
                    <div x-show="show" x-cloak class="absolute right-0 z-50 mt-1.5 w-64 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl p-3" x-transition>
                        <div class="flex items-center justify-between gap-1 mb-2">
                            <button type="button" @click="prevMonth()" class="p-1 hover:bg-gray-50 dark:hover:bg-themeDark/45 rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5 text-gray-550 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                            </button>

                            <div class="flex items-center gap-1 relative">
                                <button type="button" @click="mOpen = !mOpen" class="px-2 py-1 text-xs font-black text-gray-800 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-themeDark rounded-lg transition-colors flex items-center gap-1">
                                    <span x-text="monthNames[currentMonth]"></span>
                                    <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="number" x-model.number="currentYear" @change="generateCalendar()" min="2000" max="2099" class="w-14 px-1.5 py-0.5 text-center text-xs font-black text-gray-800 dark:text-gray-100 bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-gray-700 rounded-lg focus:outline-none focus:border-themeBlue [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">

                                <!-- Month Selector Dropdown -->
                                <div x-show="mOpen" x-cloak class="absolute left-0 top-8 z-50 w-36 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-xl shadow-xl py-1 max-h-48 overflow-y-auto">
                                    <template x-for="(mName, mIdx) in monthNames" :key="mIdx">
                                        <button type="button" @click="currentMonth = mIdx; mOpen = false; generateCalendar()" class="w-full px-3 py-1.5 text-left text-xs font-semibold hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="currentMonth === mIdx ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'" x-text="mName"></button>
                                    </template>
                                </div>
                            </div>

                            <button type="button" @click="nextMonth()" class="p-1 hover:bg-gray-50 dark:hover:bg-themeDark/45 rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5 text-gray-550 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </button>
                        </div>

                        <!-- Days header -->
                        <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-widest mb-1">
                            <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                        </div>

                        <!-- Days grid -->
                        <div class="grid grid-cols-7 gap-1">
                            <template x-for="(d, i) in days" :key="i">
                                <button type="button" @click="selectDay(d.day)"
                                        class="h-7 w-7 text-[10px] font-bold rounded-lg flex items-center justify-center transition-all"
                                        :class="isSelectedDay(d) ? 'bg-themeBlue text-white font-black shadow-sm' : d.isCurrentMonth ? 'text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-themeDark/45' : 'text-transparent cursor-default'"
                                        :disabled="!d.isCurrentMonth">
                                    <span x-text="d.day"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Conditional Section Dropdown (Rendered cleanly when selected Branch+Session+Class has >1 section) -->
                <div x-show="hasSections" x-cloak class="relative" @click.away="if(activeDropdown === 'section') activeDropdown = null" x-transition>
                    <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Section <span class="text-gray-400 font-normal lowercase">(optional for all)</span></label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'section' ? null : 'section'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sectionText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'section'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectSection('', 'All Sections')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="!form.section_id || form.section_id === 'all' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>All Sections</span>
                            <template x-if="!form.section_id || form.section_id === 'all'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <template x-for="sec in availableSections" :key="sec.id">
                            <button type="button" @click="selectSection(sec.id, sec.section_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.section_id) === String(sec.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span x-text="sec.section_name"></span>
                                <template x-if="String(form.section_id) === String(sec.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <div class="flex flex-col items-center justify-center border-t border-gray-100 dark:border-white/[0.06] pt-6 gap-2">
                <button type="submit"
                        :disabled="!canSubmit"
                        :class="!canSubmit ? 'opacity-50 cursor-not-allowed' : 'hover:shadow-xl hover:-translate-y-0.5 active:scale-95'"
                        class="bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black py-3.5 px-14 rounded-xl shadow-lg transition-all uppercase tracking-widest text-xs flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span x-text="!form.student_identity && form.class_id ? 'Generate Bulk Class Marksheets PDF' : 'Generate Marksheet PDF'"></span>
                </button>
                <p class="text-[11px] font-semibold text-amber-600 dark:text-amber-400" x-show="form.session_year_id && availableExams.length === 0" x-cloak>
                    * Generation disabled until a session with configured exams is selected.
                </p>
                <p class="text-[11px] font-semibold text-themeBlue dark:text-blue-400" x-show="availableExams.length > 0 && !form.student_identity && form.class_id">
                    * Bulk Mode: Marksheets will be generated for all students in the selected branch and class.
                </p>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function datePicker(initialValue = '') {
        const parseIso = (val) => {
            if (!val || typeof val !== 'string') return null;
            const parts = val.split('-').map(Number);
            if (parts.length !== 3 || parts.some(isNaN)) return null;
            return { y: parts[0], m: parts[1] - 1, d: parts[2] };
        };
        const initParsed = parseIso(initialValue);
        const now = new Date();

        return {
            show: false,
            mOpen: false,
            value: initialValue,
            currentYear: initParsed ? initParsed.y : now.getFullYear(),
            currentMonth: initParsed ? initParsed.m : now.getMonth(),
            days: [],
            monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],

            init() {
                this.generateCalendar();
                this.$watch('value', (val) => {
                    const parsed = parseIso(val);
                    if (parsed) {
                        this.currentYear = parsed.y;
                        this.currentMonth = parsed.m;
                        this.generateCalendar();
                    }
                });
            },

            generateCalendar() {
                const yr = parseInt(this.currentYear, 10);
                if (isNaN(yr) || yr < 1900 || yr > 2099) return;

                const firstDayIndex = new Date(yr, this.currentMonth, 1).getDay();
                const totalDays = new Date(yr, this.currentMonth + 1, 0).getDate();
                const days = [];
                for (let i = 0; i < firstDayIndex; i++) {
                    days.push({ day: '', isCurrentMonth: false });
                }
                for (let i = 1; i <= totalDays; i++) {
                    days.push({ day: i, isCurrentMonth: true });
                }
                this.days = days;
            },

            prevMonth() {
                if (this.currentMonth === 0) {
                    this.currentMonth = 11;
                    this.currentYear--;
                } else {
                    this.currentMonth--;
                }
                this.generateCalendar();
            },

            nextMonth() {
                if (this.currentMonth === 11) {
                    this.currentMonth = 0;
                    this.currentYear++;
                } else {
                    this.currentMonth++;
                }
                this.generateCalendar();
            },

            selectDay(day) {
                if (!day) return;
                const formattedMonth = String(this.currentMonth + 1).padStart(2, '0');
                const formattedDay = String(day).padStart(2, '0');
                this.value = `${this.currentYear}-${formattedMonth}-${formattedDay}`;
                this.show = false;
                this.mOpen = false;
                this.$dispatch('date-selected', this.value);
            },

            isSelectedDay(d) {
                if (!d.isCurrentMonth || !this.value) return false;
                const parsed = parseIso(this.value);
                if (!parsed) return false;
                return parsed.y === parseInt(this.currentYear, 10) && parsed.m === this.currentMonth && parsed.d === d.day;
            },

            formatDisplay(val) {
                const parsed = parseIso(val);
                if (!parsed) return 'Select Date';
                const dt = new Date(parsed.y, parsed.m, parsed.d);
                return dt.toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' });
            }
        };
    }

    function marksheetGenerator(
        classSectionsData = {},
        examsData = [],
        sessionsData = [],
        branchesData = [],
        defaultSessionId = null,
        defaultBranchId = null
    ) {
        return {
            classSections: classSectionsData,
            allExams: Array.isArray(examsData) ? examsData : [],
            allSessions: Array.isArray(sessionsData) ? sessionsData : [],
            allBranches: Array.isArray(branchesData) ? branchesData : [],
            availableSections: [],
            hasSections: false,
            reportType: 'single',
            activeDropdown: null,
            sessionText: 'Select Session',
            branchText: 'Select Branch',
            examText: 'No exams found',
            classText: 'All Classes',
            sectionText: 'All Sections',

            form: {
                session_year_id: defaultSessionId ? String(defaultSessionId) : '',
                branch_id: defaultBranchId ? String(defaultBranchId) : '',
                exam_id: '',
                class_id: '',
                section_id: '',
                student_identity: '',
                publish_date: '{{ \Carbon\Carbon::now("Asia/Dhaka")->format("Y-m-d") }}'
            },

            get availableExams() {
                if (!this.form.session_year_id) {
                    return [];
                }
                const targetSessionId = Number(this.form.session_year_id);
                const targetBranchId = this.form.branch_id ? Number(this.form.branch_id) : null;

                return this.allExams.filter((ex) => {
                    if (Number(ex.session_year_id) !== targetSessionId) {
                        return false;
                    }
                    if (ex.branch_id !== null && ex.branch_id !== '' && targetBranchId !== null) {
                        return Number(ex.branch_id) === targetBranchId;
                    }
                    return true;
                });
            },

            get canSubmit() {
                if (!this.form.session_year_id || !this.form.branch_id) {
                    return false;
                }
                if (this.availableExams.length === 0) {
                    return false;
                }
                if (this.reportType === 'single' && !this.form.exam_id) {
                    return false;
                }
                return true;
            },

            init() {
                if (this.form.session_year_id) {
                    const matchedSession = this.allSessions.find((s) => String(s.id) === String(this.form.session_year_id));
                    if (matchedSession) {
                        this.sessionText = matchedSession.name;
                    }
                }
                if (this.form.branch_id) {
                    const matchedBranch = this.allBranches.find((b) => String(b.id) === String(this.form.branch_id));
                    if (matchedBranch) {
                        this.branchText = matchedBranch.name;
                    }
                }
                this.syncExamsForScope();
                this.refreshSections();
            },

            syncExamsForScope() {
                const matching = this.availableExams;
                const currentValid = matching.find((ex) => String(ex.id) === String(this.form.exam_id));
                if (currentValid) {
                    this.examText = currentValid.name;
                    return;
                }
                if (matching.length > 0) {
                    this.form.exam_id = String(matching[0].id);
                    this.examText = matching[0].name;
                } else {
                    this.form.exam_id = '';
                    this.examText = 'No exams found for selected session';
                }
            },

            refreshSections() {
                if (!this.form.branch_id || !this.form.session_year_id || !this.form.class_id) {
                    this.availableSections = [];
                    this.hasSections = false;
                    this.form.section_id = '';
                    this.sectionText = 'All Sections';
                    return;
                }
                const key = `${this.form.branch_id}:${this.form.session_year_id}:${this.form.class_id}`;
                const sections = this.classSections[key] || [];
                if (sections.length > 1) {
                    this.availableSections = sections;
                    this.hasSections = true;
                    const stillValid = sections.find((s) => String(s.id) === String(this.form.section_id));
                    if (!stillValid) {
                        this.form.section_id = '';
                        this.sectionText = 'All Sections';
                    }
                } else {
                    this.availableSections = [];
                    this.hasSections = false;
                    this.form.section_id = '';
                    this.sectionText = 'All Sections';
                }
            },

            selectSession(id, name) {
                this.form.session_year_id = String(id);
                this.sessionText = name;
                this.activeDropdown = null;
                this.syncExamsForScope();
                this.refreshSections();
            },

            selectBranch(id, name) {
                this.form.branch_id = String(id);
                this.branchText = name;
                this.activeDropdown = null;
                this.syncExamsForScope();
                this.refreshSections();
            },

            selectExam(id, name) {
                this.form.exam_id = String(id);
                this.examText = name;
                this.activeDropdown = null;
            },

            selectClass(id, name) {
                this.form.class_id = String(id);
                this.classText = name;
                this.activeDropdown = null;
                this.refreshSections();
            },

            selectSection(id, name) {
                this.form.section_id = String(id);
                this.sectionText = name;
                this.activeDropdown = null;
            }
        };
    }
</script>
@endpush