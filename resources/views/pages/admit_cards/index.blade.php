@extends('tyro-dashboard::layouts.admin')

@section('title', 'Generate Admit Card')

@section('content')
<div
    x-data="admitCardGenerator(
        @js($classSections ?? []),
        @js($classShifts ?? []),
        @js($examsMeta ?? []),
        @js($sessions->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) $s->session_name])->values()->all()),
        @js($branches->map(fn ($b) => ['id' => (int) $b->id, 'name' => (string) $b->branch_name])->values()->all()),
        {{ $defaultSessionId ? (int) $defaultSessionId : 'null' }},
        {{ $defaultBranchId ? (int) $defaultBranchId : 'null' }}
    )"
    class="w-full min-h-screen"
>

    <!-- Header Section -->
    <div class="mb-8 flex flex-col md:flex-row justify-between items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 9a2 2 0 10-4 0 2 2 0 004 0zM12 14a6 6 0 00-6 6h12a6 6 0 00-6-6zM3 4H21a2 2 0 012 2v12a2 2 0 01-2 2H3a2 2 0 01-2-2V6a2 2 0 012-2z"/>
                </svg>
                Admit Card Generator
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">Generate and print formal student admit cards for term examinations (Full Class Bulk or Single Student Reprint)</p>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-6 p-4 bg-red-100 dark:bg-red-950/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 font-bold rounded-r-lg shadow-sm">
            {{ $errors->first() }}
        </div>
    @endif

    <!-- Form Card Wrapper -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
        <form action="{{ route('admit-cards.generate') }}" method="POST" target="_blank" @submit="validateForm($event)">
            @csrf

            <input type="hidden" name="session_year_id" :value="form.session_year_id">
            <input type="hidden" name="branch_id" :value="form.branch_id">
            <input type="hidden" name="exam_id" :value="form.exam_id">
            <input type="hidden" name="class_id" :value="form.class_id">
            <input type="hidden" name="section_id" :value="hasSections ? (form.section_id || 'all') : 'all'">
            <input type="hidden" name="shift_id" :value="hasShifts ? (form.shift_id || 'all') : 'all'">

            <!-- Primary Filter Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-6">
                <!-- Session Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'session') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Session *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'session' ? null : 'session'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sessionText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($sessions as $session)
                            <button type="button" @click="selectSession('{{ $session->id }}', '{{ e($session->session_name) }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.session_year_id) === '{{ $session->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $session->session_name }}</span>
                                <template x-if="String(form.session_year_id) === '{{ $session->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Branch Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'branch') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Branch *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'branch' ? null : 'branch'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="branchText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($branches as $branch)
                            <button type="button" @click="selectBranch('{{ $branch->id }}', '{{ e($branch->branch_name) }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.branch_id) === '{{ $branch->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $branch->branch_name }}</span>
                                <template x-if="String(form.branch_id) === '{{ $branch->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Session-Filtered Exam Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'exam') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Exam *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'exam' ? null : 'exam'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="examText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'exam'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <template x-if="availableExams.length === 0">
                            <div class="px-4 py-3 text-xs font-semibold text-gray-400 dark:text-gray-500">No exams configured for this session.</div>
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

                <!-- Class Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'class') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">
                        <span x-text="isSingleMode ? 'Class (Optional for ID)' : 'Class *'"></span>
                    </label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'class' ? null : 'class'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="classText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <template x-if="isSingleMode">
                            <button type="button" @click="selectClass('', 'All Classes')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="!form.class_id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-500 dark:text-gray-400'">
                                <span>All Classes</span>
                                <template x-if="!form.class_id">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                        @foreach($classes as $class)
                            <button type="button" @click="selectClass('{{ $class->id }}', '{{ e($class->class_name) }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.class_id) === '{{ $class->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $class->class_name }}</span>
                                <template x-if="String(form.class_id) === '{{ $class->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Conditional & Single-Student Reprint Row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 mb-8">
                <!-- Conditional Section Dropdown (shown only when selected class has > 1 section) -->
                <div x-show="hasSections" x-cloak x-transition class="relative" @click.away="if(activeDropdown === 'section') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Section (Optional)</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'section' ? null : 'section'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sectionText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'section'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectSection('all', 'All Sections')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id === 'all' || !form.section_id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>All Sections</span>
                            <template x-if="form.section_id === 'all' || !form.section_id">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <template x-for="sec in availableSections" :key="'sec-' + sec.id">
                            <button type="button" @click="selectSection(sec.id, sec.section_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.section_id) === String(sec.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span x-text="sec.section_name"></span>
                                <template x-if="String(form.section_id) === String(sec.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Conditional Shift Dropdown (shown only when selected class spans > 1 student shift) -->
                <div x-show="hasShifts" x-cloak x-transition class="relative" @click.away="if(activeDropdown === 'shift') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Shift (Optional)</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'shift' ? null : 'shift'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="shiftText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'shift'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectShift('all', 'All Shifts')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.shift_id === 'all' || !form.shift_id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>All Shifts</span>
                            <template x-if="form.shift_id === 'all' || !form.shift_id">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <template x-for="sh in availableShifts" :key="'shift-' + sh.id">
                            <button type="button" @click="selectShift(sh.id, sh.shift_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="String(form.shift_id) === String(sh.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span x-text="sh.shift_name"></span>
                                <template x-if="String(form.shift_id) === String(sh.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Optional Single Student Reprint Input -->
                <div :class="!hasSections && !hasShifts ? 'sm:col-span-2 lg:col-span-3' : (!hasSections || !hasShifts ? 'lg:col-span-2' : '')">
                    <label for="admit_student_identity" class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Student ID or Roll (Optional)</label>
                    <div class="relative">
                        <input
                            id="admit_student_identity"
                            type="text"
                            name="student_identity"
                            x-model="form.student_identity"
                            placeholder="Enter Student ID or Roll (leave blank for full class bulk admit cards)"
                            class="w-full h-11 px-4 pr-9 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 placeholder-gray-400 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all"
                        >
                        <button
                            type="button"
                            x-show="isSingleMode"
                            x-cloak
                            @click="form.student_identity = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 p-1"
                            title="Clear student filter"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 mt-1.5 ml-1">
                        Leave blank for full class bulk admit cards; enter Student ID or Roll for single reprint.
                    </p>
                </div>
            </div>

            <div class="flex flex-col items-center justify-center border-t border-gray-100 dark:border-white/[0.06] pt-6 gap-2">
                <button type="submit" class="bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black py-3.5 px-12 rounded-xl shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all uppercase tracking-widest text-xs active:scale-95 flex items-center justify-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span x-text="isSingleMode ? 'Generate Single Admit Card PDF' : 'Generate Bulk Class Admit Cards PDF'"></span>
                </button>
                <p class="text-[11px] font-semibold text-themeBlue dark:text-blue-400" x-show="isSingleMode" x-cloak>
                    Single Reprint Mode: Generates an admit card strictly for the matching student.
                </p>
                <p class="text-[11px] font-semibold text-gray-500 dark:text-gray-400" x-show="!isSingleMode && form.class_id" x-cloak>
                    Bulk Class Mode: Generates A4 Portrait admit cards (3 per page) for all active students in the selected class.
                </p>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function admitCardGenerator(
        classSectionsData = {},
        classShiftsData = {},
        examsData = [],
        sessionsData = [],
        branchesData = [],
        defaultSessionId = null,
        defaultBranchId = null
    ) {
        return {
            classSections: classSectionsData || {},
            classShifts: classShiftsData || {},
            allExams: Array.isArray(examsData) ? examsData : [],
            allSessions: Array.isArray(sessionsData) ? sessionsData : [],
            allBranches: Array.isArray(branchesData) ? branchesData : [],

            activeDropdown: null,
            availableSections: [],
            hasSections: false,
            availableShifts: [],
            hasShifts: false,

            sessionText: 'Select Session',
            branchText: 'Select Branch',
            examText: 'Select Exam',
            classText: 'Select Class',
            sectionText: 'All Sections',
            shiftText: 'All Shifts',

            form: {
                session_year_id: defaultSessionId ? String(defaultSessionId) : '',
                branch_id: defaultBranchId ? String(defaultBranchId) : '',
                exam_id: '',
                class_id: '',
                section_id: 'all',
                shift_id: 'all',
                student_identity: ''
            },

            init() {
                if (this.form.session_year_id) {
                    const matchedSession = this.allSessions.find(s => String(s.id) === String(this.form.session_year_id));
                    if (matchedSession) {
                        this.sessionText = matchedSession.name;
                    }
                }

                if (this.form.branch_id) {
                    const matchedBranch = this.allBranches.find(b => String(b.id) === String(this.form.branch_id));
                    if (matchedBranch) {
                        this.branchText = matchedBranch.name;
                    }
                }

                const sessionExams = this.availableExams;
                if (sessionExams.length > 0) {
                    this.form.exam_id = String(sessionExams[0].id);
                    this.examText = sessionExams[0].name;
                }
            },

            get availableExams() {
                if (!this.form.session_year_id) {
                    return [];
                }
                const targetSessionId = Number(this.form.session_year_id);
                return this.allExams.filter(ex => Number(ex.session_year_id) === targetSessionId);
            },

            get isSingleMode() {
                return String(this.form.student_identity || '').trim() !== '';
            },

            selectSession(id, name) {
                this.form.session_year_id = String(id);
                this.sessionText = name;
                this.activeDropdown = null;

                const matchingExams = this.availableExams;
                const currentValid = matchingExams.find(ex => String(ex.id) === String(this.form.exam_id));
                if (!currentValid) {
                    if (matchingExams.length > 0) {
                        this.form.exam_id = String(matchingExams[0].id);
                        this.examText = matchingExams[0].name;
                    } else {
                        this.form.exam_id = '';
                        this.examText = 'Select Exam';
                    }
                }
            },

            selectBranch(id, name) {
                this.form.branch_id = String(id);
                this.branchText = name;
                this.activeDropdown = null;
            },

            selectExam(id, name) {
                this.form.exam_id = String(id);
                this.examText = name;
                this.activeDropdown = null;
            },

            selectClass(id, name) {
                this.form.class_id = id ? String(id) : '';
                this.classText = id ? name : 'All Classes';
                this.activeDropdown = null;

                const sections = id ? (this.classSections[id] || []) : [];
                if (sections.length > 1) {
                    this.availableSections = sections;
                    this.hasSections = true;
                } else {
                    this.availableSections = [];
                    this.hasSections = false;
                }
                this.form.section_id = 'all';
                this.sectionText = 'All Sections';

                const shifts = id ? (this.classShifts[id] || []) : [];
                if (shifts.length > 1) {
                    this.availableShifts = shifts;
                    this.hasShifts = true;
                } else {
                    this.availableShifts = [];
                    this.hasShifts = false;
                }
                this.form.shift_id = 'all';
                this.shiftText = 'All Shifts';
            },

            selectSection(id, name) {
                this.form.section_id = String(id);
                this.sectionText = name;
                this.activeDropdown = null;
            },

            selectShift(id, name) {
                this.form.shift_id = String(id);
                this.shiftText = name;
                this.activeDropdown = null;
            },

            validateForm(event) {
                if (!this.form.session_year_id) {
                    event.preventDefault();
                    showAlert('Please select Academic Session!', 'Validation');
                    return;
                }
                if (!this.form.branch_id) {
                    event.preventDefault();
                    showAlert('Please select Branch!', 'Validation');
                    return;
                }
                if (!this.form.exam_id) {
                    event.preventDefault();
                    showAlert('Please select Exam!', 'Validation');
                    return;
                }

                const identity = String(this.form.student_identity || '').trim();
                if (!identity && !this.form.class_id) {
                    event.preventDefault();
                    showAlert('Please select a Class for bulk admit cards, or enter a Student ID / Roll number!', 'Validation');
                    return;
                }

                if (identity && !this.form.class_id && /^[0-9০-৯]{1,4}$/.test(identity)) {
                    event.preventDefault();
                    showAlert('To search by Roll Number, please select the Class first (or enter the full Student ID).', 'Validation');
                    return;
                }
            }
        };
    }
</script>
@endpush
