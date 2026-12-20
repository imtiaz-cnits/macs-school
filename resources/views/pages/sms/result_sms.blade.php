@extends('tyro-dashboard::layouts.admin')

@section('title', 'Send Result SMS')

@push('styles')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush

@section('content')
@php
    $initialBranchId = old('branch_id', $defaultBranchId ?? '');
    $initialSessionId = old('session_year_id', $sessions->first()->id ?? '');
    $initialExamId = old('exam_id', $exams->first()->id ?? '');
    $initialClassId = old('class_id', '');
    $initialSectionId = old('section_id', '');
    $defaultTemplate = 'Dear Parent, your child {student_name} (Roll: {roll}) has scored GPA: {gpa} ({grade}), Total Marks: {total_marks}, Merit: {merit} in {exam} ({branch}). - MACS School & College';
@endphp

<div class="w-full min-h-screen" x-data="resultSmsApp()">

    <!-- Header Section -->
    <div class="mb-8 flex flex-col md:flex-row justify-between items-center gap-4 no-print">
        <div class="w-full">
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Smart Result SMS
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                Broadcast branch-isolated personalized exam results directly via MiM SMS using verified marksheet GPA, grade, and merit calculations.
            </p>
        </div>
    </div>

    <!-- Feedback Banners -->
    @if($errors->any())
        <div class="mb-6 p-4 bg-red-50 dark:bg-red-950/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 font-bold rounded-r-2xl shadow-sm text-sm">
            {{ $errors->first() }}
        </div>
    @endif

    @if(session('success'))
        <div class="mb-6 p-4 bg-green-50 dark:bg-green-950/20 border-l-4 border-themeGreen text-themeGreen dark:text-green-400 font-bold rounded-r-2xl shadow-sm text-sm">
            {{ session('success') }}
        </div>
    @endif

    <!-- Form Panel Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 md:p-10 shadow-sm hover:shadow-md transition-all duration-300">
        <form action="{{ route('sms.result.send') }}" method="POST" @submit="return validateBeforeSubmit($event)">
            @csrf

            <input type="hidden" name="branch_id" :value="branchId">
            <input type="hidden" name="session_year_id" :value="sessionYearId">
            <input type="hidden" name="exam_id" :value="examId">
            <input type="hidden" name="class_id" :value="classId">
            <input type="hidden" name="section_id" :value="sectionId">

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-5 mb-8">

                <!-- 1. Branch Custom Dropdown (Defaults to Primary Branch — Option 2B) -->
                <div class="relative" :class="openDropdown === 'branch' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'branch') openDropdown = null">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-2 block">
                        Branch <span class="text-red-500 ml-0.5">*</span>
                    </label>
                    <button type="button" @click="toggle('branch')" @keydown.escape.window="openDropdown = null"
                            class="w-full h-11 flex items-center justify-between px-3 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="labelFor(branches, branchId, 'Choose Branch...')"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'branch' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'branch'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="item in branches" :key="item.id">
                            <button type="button" @click="branchId = item.id; openDropdown = null"
                                    :class="String(branchId) === String(item.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span x-text="item.name"></span>
                                <template x-if="String(branchId) === String(item.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- 2. Session Custom Dropdown -->
                <div class="relative" :class="openDropdown === 'session' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'session') openDropdown = null">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-2 block">
                        Session <span class="text-red-500 ml-0.5">*</span>
                    </label>
                    <button type="button" @click="toggle('session')" @keydown.escape.window="openDropdown = null"
                            class="w-full h-11 flex items-center justify-between px-3 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="labelFor(sessions, sessionYearId, 'Choose Session...')"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'session' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'session'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="item in sessions" :key="item.id">
                            <button type="button" @click="sessionYearId = item.id; openDropdown = null"
                                    :class="String(sessionYearId) === String(item.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span x-text="item.name"></span>
                                <template x-if="String(sessionYearId) === String(item.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- 3. Exam Custom Dropdown -->
                <div class="relative" :class="openDropdown === 'exam' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'exam') openDropdown = null">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-2 block">
                        Exam <span class="text-red-500 ml-0.5">*</span>
                    </label>
                    <button type="button" @click="toggle('exam')" @keydown.escape.window="openDropdown = null"
                            class="w-full h-11 flex items-center justify-between px-3 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="labelFor(exams, examId, 'Choose Exam...')"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'exam' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'exam'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="item in exams" :key="item.id">
                            <button type="button" @click="examId = item.id; openDropdown = null"
                                    :class="String(examId) === String(item.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span x-text="item.name"></span>
                                <template x-if="String(examId) === String(item.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- 4. Class Custom Dropdown -->
                <div class="relative" :class="openDropdown === 'class' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'class') openDropdown = null">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-2 block">
                        Class <span class="text-red-500 ml-0.5">*</span>
                    </label>
                    <button type="button" @click="toggle('class')" @keydown.escape.window="openDropdown = null"
                            class="w-full h-11 flex items-center justify-between px-3 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="labelFor(classes, classId, 'Choose Class...')"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'class' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'class'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <template x-for="item in classes" :key="item.id">
                            <button type="button" @click="classId = item.id; openDropdown = null"
                                    :class="String(classId) === String(item.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span x-text="item.name"></span>
                                <template x-if="String(classId) === String(item.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- 5. Section Custom Dropdown (Optional) -->
                <div class="relative" :class="openDropdown === 'section' ? 'z-40' : 'z-10'" @click.away="if (openDropdown === 'section') openDropdown = null">
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-2 block">
                        Section (Optional)
                    </label>
                    <button type="button" @click="toggle('section')" @keydown.escape.window="openDropdown = null"
                            class="w-full h-11 flex items-center justify-between px-3 text-sm font-semibold bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                        <span class="truncate" x-text="sectionId ? labelFor(sections, sectionId, 'All Sections') : 'All Sections'"></span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform duration-200" :class="openDropdown === 'section' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="openDropdown === 'section'" x-cloak x-transition
                         class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto">
                        <button type="button" @click="sectionId = ''; openDropdown = null"
                                :class="sectionId === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                            <span>All Sections</span>
                            <template x-if="sectionId === ''">
                                <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <template x-for="item in sections" :key="item.id">
                            <button type="button" @click="sectionId = item.id; openDropdown = null"
                                    :class="String(sectionId) === String(item.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                    class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer">
                                <span x-text="item.name"></span>
                                <template x-if="String(sectionId) === String(item.id)">
                                    <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <div class="mb-6">
                <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-2 block">
                    Message Template <span class="text-red-500 ml-0.5">*</span>
                </label>
                <div class="flex flex-wrap gap-2 items-center mb-3 bg-gray-50/50 dark:bg-themeDark p-3 rounded-2xl border border-gray-100 dark:border-white/[0.05]">
                    <span class="text-xs font-bold text-gray-500 dark:text-gray-400">Click to Insert:</span>
                    @foreach(['{student_name}', '{roll}', '{class}', '{exam}', '{total_marks}', '{gpa}', '{grade}', '{merit}', '{branch}'] as $tag)
                        <button type="button"
                                class="h-8 px-3 rounded-lg border border-gray-200 dark:border-gray-700 hover:border-themeBlue hover:text-themeBlue dark:hover:text-themeBlue hover:bg-white dark:hover:bg-themeDark/60 text-gray-600 dark:text-gray-300 font-mono font-bold text-xs cursor-pointer transition-all shadow-sm"
                                @click="insertCode('{{ $tag }}')">{{ $tag }}</button>
                    @endforeach
                </div>

                <textarea name="message_template" id="message_template" x-model="messageTemplate" maxlength="1000"
                          class="w-full min-h-[120px] border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-semibold text-gray-700 dark:text-gray-200 p-4 placeholder-gray-400 font-mono"
                          required></textarea>
                <p class="text-[11px] font-bold text-gray-400 dark:text-gray-500 mt-2 ml-1">
                    Tags are replaced per student strictly inside the selected branch. Duplicate sends for the same exam and student are automatically skipped via idempotent keys.
                </p>
            </div>

            <!-- Inline Client Validation Warning -->
            <template x-if="formError">
                <div class="mb-4 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-xs font-bold text-amber-800 dark:text-amber-200" x-text="formError"></div>
            </template>

            <!-- Footer Actions -->
            <div class="flex justify-center mt-8 border-t border-gray-100 dark:border-white/[0.05] pt-6">
                <button type="submit" class="h-11 px-12 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest flex items-center justify-center gap-2 active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                    Process &amp; Send Results
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function resultSmsApp() {
    return {
        branches: @json($branches->map(fn($b) => ['id' => (string) $b->id, 'name' => $b->branch_name])),
        sessions: @json($sessions->map(fn($s) => ['id' => (string) $s->id, 'name' => $s->session_name])),
        exams: @json($exams->map(fn($e) => ['id' => (string) $e->id, 'name' => $e->name])),
        classes: @json($classes->map(fn($c) => ['id' => (string) $c->id, 'name' => $c->class_name])),
        sections: @json($sections->map(fn($sec) => ['id' => (string) $sec->id, 'name' => $sec->section_name])),

        branchId: @json((string) $initialBranchId),
        sessionYearId: @json((string) $initialSessionId),
        examId: @json((string) $initialExamId),
        classId: @json((string) $initialClassId),
        sectionId: @json((string) $initialSectionId),
        messageTemplate: @json(old('message_template', $defaultTemplate)),

        openDropdown: null,
        formError: '',

        toggle(name) {
            this.openDropdown = this.openDropdown === name ? null : name;
        },

        labelFor(list, value, placeholder) {
            if (!value) return placeholder;
            const match = list.find(x => String(x.id) === String(value));
            return match ? match.name : placeholder;
        },

        insertCode(code) {
            const textarea = document.getElementById('message_template');
            if (!textarea) return;
            const startPos = textarea.selectionStart ?? this.messageTemplate.length;
            const endPos = textarea.selectionEnd ?? startPos;
            this.messageTemplate =
                this.messageTemplate.substring(0, startPos) +
                code +
                this.messageTemplate.substring(endPos);
            this.$nextTick(() => {
                textarea.focus();
                textarea.selectionStart = startPos + code.length;
                textarea.selectionEnd = startPos + code.length;
            });
        },

        validateBeforeSubmit(event) {
            this.formError = '';
            if (!this.branchId && this.branches.length > 1) {
                event.preventDefault();
                this.formError = 'Please select a Branch before sending Result SMS.';
                return false;
            }
            if (!this.sessionYearId || !this.examId || !this.classId) {
                event.preventDefault();
                this.formError = 'Please select Session, Exam, and Class before sending Result SMS.';
                return false;
            }
            return true;
        },
    };
}
</script>
@endpush
@endsection
