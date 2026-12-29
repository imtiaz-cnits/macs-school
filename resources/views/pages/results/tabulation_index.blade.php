@extends('tyro-dashboard::layouts.admin')

@section('title', 'Generate Tabulation Sheet')

@section('content')
@php
    $examsMeta = ($exams ?? collect())->map(static fn ($e): array => [
        'id'              => (int) $e->id,
        'name'            => (string) $e->name,
        'session_year_id' => (int) ($e->session_year_id ?? 0),
        'start_date'      => $e->start_date ? (string) $e->start_date : null,
    ])->values();
@endphp
<div x-data="tabulationGenerator(@js($classSections ?? []), @js($examsMeta), '{{ route('results.tabulation.generate') }}', '{{ route('results.tabulation.combined.generate') }}')" class="w-full min-h-screen">
    
    <!-- Header Section -->
    <div class="mb-8 flex flex-col md:flex-row justify-between items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Tabulation Sheet
            </h1>
            <p class="text-sm font-medium text-gray-555 dark:text-gray-400 mt-1">Generate class-wise academic result tabulation summary sheets (Single Exam or Combined Multi-Term)</p>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-6 p-4 bg-red-100 dark:bg-red-950/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 font-bold rounded-r-lg shadow-sm">
            {{ $errors->first() }}
        </div>
    @endif

    <!-- Form Card Wrapper -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
        <form action="{{ route('results.tabulation.generate') }}" :action="tabulationMode === 'combined' ? combinedActionUrl : singleActionUrl" method="POST" target="_blank" @submit="validateForm($event)">
            @csrf
            
            <input type="hidden" name="session_year_id" :value="form.session_year_id">
            <input type="hidden" name="branch_id" :value="form.branch_id">
            <template x-if="tabulationMode === 'single'">
                <input type="hidden" name="exam_id" :value="form.exam_id">
            </template>
            <input type="hidden" name="class_id" :value="form.class_id">
            <input type="hidden" name="section_id" :value="tabulationMode === 'combined' ? (form.section_id || 'all') : form.section_id">
            <input type="hidden" name="sort_by" :value="form.sort_by">
            <template x-if="tabulationMode === 'single'">
                <input type="hidden" name="exam_component_mode" :value="form.exam_component_mode">
            </template>
            <template x-for="examId in (tabulationMode === 'combined' ? form.exam_ids : [])" :key="'hidden-exam-' + examId">
                <input type="hidden" name="exam_ids[]" :value="examId">
            </template>

            <!-- Mode Switcher Tabs (Single Exam | Combined Multi-Term) -->
            <div class="mb-8 p-1.5 bg-gray-50 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] rounded-2xl flex flex-row gap-1.5 sm:gap-2 max-w-xl mx-auto">
                <button type="button" @click="switchMode('single')" class="flex-1 min-w-0 py-2.5 sm:py-3 px-2.5 sm:px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all flex items-center justify-start sm:justify-center gap-1.5 sm:gap-2 cursor-pointer" :class="tabulationMode === 'single' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-md' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span class="leading-tight">Single Exam</span>
                </button>
                <button type="button" @click="switchMode('combined')" class="flex-1 min-w-0 py-2.5 sm:py-3 px-2.5 sm:px-4 rounded-xl text-xs font-black uppercase tracking-wider transition-all flex items-center justify-start sm:justify-center gap-1.5 sm:gap-2 cursor-pointer" :class="tabulationMode === 'combined' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-md' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span class="leading-tight">Combined (Multi-Term)</span>
                </button>
            </div>

            <!-- Notice Banner in Combined Mode -->
            <template x-if="tabulationMode === 'combined'">
                <div class="mb-6 p-4 bg-indigo-50 dark:bg-themeBlue/10 border border-themeBlue/20 rounded-2xl flex items-center gap-3">
                    <svg class="w-5 h-5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <p class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                        Generates an <strong>A4 Landscape Combined Multi-Term Tabulation Sheet</strong> across any 2, 3, or more exams in the chosen session, displaying each subject's combined average mark &amp; letter grade alongside grand total, grand average, CGPA, final grade, and merit position.
                    </p>
                </div>
            </template>
            
            <div :class="gridColsClass">
                <!-- Session Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'session') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Session *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'session' ? null : 'session'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sessionText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($sessions as $session)
                            <button type="button" @click="selectSession('{{ $session->id }}', '{{ $session->session_name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.session_year_id == '{{ $session->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $session->session_name }}</span>
                                <template x-if="form.session_year_id == '{{ $session->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Branch Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'branch') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Branch *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'branch' ? null : 'branch'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="branchText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($branches as $branch)
                            <button type="button" @click="selectBranch('{{ $branch->id }}', '{{ $branch->branch_name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.branch_id == '{{ $branch->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $branch->branch_name }}</span>
                                <template x-if="form.branch_id == '{{ $branch->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Single Exam Dropdown (Single Exam Mode Only) -->
                <div x-show="tabulationMode === 'single'" class="relative" @click.away="if(activeDropdown === 'exam') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Exam *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'exam' ? null : 'exam'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="examText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'exam'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($exams as $exam)
                            <button type="button" @click="selectExam('{{ $exam->id }}', '{{ $exam->name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.exam_id == '{{ $exam->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $exam->name }}</span>
                                <template x-if="form.exam_id == '{{ $exam->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Class Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'class') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Class *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'class' ? null : 'class'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="classText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        @foreach($classes as $class)
                            <button type="button" @click="selectClass('{{ $class->id }}', '{{ $class->class_name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.class_id == '{{ $class->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $class->class_name }}</span>
                                <template x-if="form.class_id == '{{ $class->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Section Dropdown (Conditionally displayed when class has multiple sections) -->
                <div x-show="hasSections" x-cloak class="relative" @click.away="if(activeDropdown === 'section') activeDropdown = null" x-transition>
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">
                        <span x-text="tabulationMode === 'combined' ? 'Section (Optional)' : 'Section *'"></span>
                    </label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'section' ? null : 'section'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sectionText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'section'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectSection('all', 'All Sections')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id === 'all' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>All Sections</span>
                            <template x-if="form.section_id === 'all'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <template x-for="sec in availableSections" :key="sec.id">
                            <button type="button" @click="selectSection(sec.id, sec.section_name)" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id == sec.id ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span x-text="sec.section_name"></span>
                                <template x-if="form.section_id == sec.id">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Exam Component Dropdown (Single Exam Mode Only) -->
                <div x-show="tabulationMode === 'single'" class="relative" @click.away="if(activeDropdown === 'component') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Exam Component *</label>
                    <button type="button"
                        :disabled="isClassTen"
                        @click="if(!isClassTen) activeDropdown = activeDropdown === 'component' ? null : 'component'"
                        class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left"
                        :class="isClassTen ? 'opacity-70 cursor-not-allowed bg-gray-100 dark:bg-themeDark/60' : ''">
                        <span class="truncate" x-text="isClassTen ? 'All (Class 10)' : componentText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'component' && !isClassTen" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectComponent('all', 'All Components (Default)')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.exam_component_mode === 'all' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>All Components (Default)</span>
                            <template x-if="form.exam_component_mode === 'all'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <button type="button" @click="selectComponent('ct_only', 'CT Only')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.exam_component_mode === 'ct_only' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>CT Only</span>
                            <template x-if="form.exam_component_mode === 'ct_only'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <button type="button" @click="selectComponent('mt_only', 'MT Only')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.exam_component_mode === 'mt_only' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>MT Only</span>
                            <template x-if="form.exam_component_mode === 'mt_only'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <button type="button" @click="selectComponent('ct_mt', 'CT + MT')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.exam_component_mode === 'ct_mt' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>CT + MT</span>
                            <template x-if="form.exam_component_mode === 'ct_mt'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <button type="button" @click="selectComponent('terminal_only', 'Terminal Only')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.exam_component_mode === 'terminal_only' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>Terminal Only</span>
                            <template x-if="form.exam_component_mode === 'terminal_only'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                    </div>
                </div>

                <!-- Read-Only Evaluation Basis Badge (Combined Mode Only — Rule 4A) -->
                <div x-show="tabulationMode === 'combined'" x-cloak>
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Evaluation Scope</label>
                    <div class="w-full h-11 px-3 bg-sky-50/70 dark:bg-themeBlue/10 border-2 border-themeBlue/20 rounded-xl flex items-center gap-2 text-xs font-bold text-themeBlue">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="truncate">Combined Full Marks (All Components)</span>
                    </div>
                </div>

                <!-- Sort By Dropdown -->
                <div class="relative" @click.away="if(activeDropdown === 'sort') activeDropdown = null">
                    <label class="block text-[10px] font-black text-gray-555 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Sort By *</label>
                    <button type="button" @click="activeDropdown = activeDropdown === 'sort' ? null : 'sort'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-250 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="truncate" x-text="sortText"></span>
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="activeDropdown === 'sort'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                        <button type="button" @click="selectSort('roll', 'Roll Wise')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.sort_by === 'roll' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>Roll Wise</span>
                            <template x-if="form.sort_by === 'roll'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        <button type="button" @click="selectSort('merit', 'Merit Wise')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.sort_by === 'merit' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>Merit Wise</span>
                            <template x-if="form.sort_by === 'merit'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Multi-Exam Selector Panel (Combined Multi-Term Mode Only) -->
            <div x-show="tabulationMode === 'combined'" x-cloak x-transition class="mb-8 p-5 rounded-2xl bg-gray-50/70 dark:bg-themeDark/40 border border-gray-200/80 dark:border-white/[0.08]">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="text-[10px] font-black text-gray-600 dark:text-gray-300 uppercase tracking-widest">Select Exams (2 or More Terms) *</span>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider border"
                              :class="form.exam_ids.length >= 2 ? 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen border-themeGreen/30' : 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-300/50'"
                              x-text="form.exam_ids.length + (form.exam_ids.length === 1 ? ' Exam Selected' : ' Exams Selected')"></span>
                    </div>
                    <div x-show="availableCombinedExams.length > 0" class="flex items-center gap-2">
                        <button type="button" @click="selectAllSessionExams()" class="px-3 py-1.5 rounded-lg bg-white dark:bg-themeNavy border border-themeBlue/30 hover:border-themeBlue text-themeBlue text-[10px] font-black uppercase tracking-wider transition-all cursor-pointer">Select All</button>
                        <button type="button" @click="clearSelectedExams()" class="px-3 py-1.5 rounded-lg bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/10 hover:border-red-400 text-gray-500 hover:text-red-500 text-[10px] font-black uppercase tracking-wider transition-all cursor-pointer">Clear</button>
                    </div>
                </div>

                <template x-if="!form.session_year_id">
                    <div class="p-4 rounded-xl bg-white dark:bg-themeNavy border border-dashed border-gray-200 dark:border-white/10 text-xs font-semibold text-gray-500 dark:text-gray-400 text-center">
                        Please select an <strong>Academic Session</strong> above to load exams available for combined tabulation.
                    </div>
                </template>

                <template x-if="form.session_year_id && availableCombinedExams.length === 0">
                    <div class="p-4 rounded-xl bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 text-xs font-semibold text-amber-800 dark:text-amber-300 text-center">
                        No exams are configured for the selected academic session yet.
                    </div>
                </template>

                <template x-if="form.session_year_id && availableCombinedExams.length > 0">
                    <div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                            <template x-for="examItem in availableCombinedExams" :key="'comb-exam-' + examItem.id">
                                <button type="button"
                                        @click="toggleCombinedExam(examItem.id)"
                                        class="w-full p-3.5 rounded-xl border-2 text-left transition-all flex items-center justify-between gap-3 cursor-pointer"
                                        :class="isExamSelected(examItem.id) ? 'border-themeBlue bg-sky-50/70 dark:bg-themeBlue/15 shadow-sm' : 'border-gray-100 dark:border-gray-800 bg-white dark:bg-themeNavy hover:border-themeBlue/40'">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="w-5 h-5 rounded-md border-2 flex items-center justify-center flex-shrink-0 transition-all"
                                              :class="isExamSelected(examItem.id) ? 'bg-themeBlue border-themeBlue text-white' : 'bg-white dark:bg-themeDark border-gray-300 dark:border-gray-600 text-transparent'">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </span>
                                        <span class="text-xs font-bold truncate"
                                              :class="isExamSelected(examItem.id) ? 'text-themeBlue dark:text-white' : 'text-gray-700 dark:text-gray-200'"
                                              x-text="examItem.name"></span>
                                    </div>
                                    <span x-show="isExamSelected(examItem.id)" class="text-[10px] font-black uppercase tracking-wider text-themeGreen flex-shrink-0">Included</span>
                                </button>
                            </template>
                        </div>

                        <p x-show="availableCombinedExams.length < 2" class="mt-3 text-[11px] font-semibold text-amber-700 dark:text-amber-300">
                            At least 2 exams in the selected session are required to generate a Combined Multi-Term Tabulation Sheet.
                        </p>
                    </div>
                </template>
            </div>

            <div class="flex justify-center border-t border-gray-100 dark:border-white/[0.06] pt-6">
                <button type="submit" class="bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black py-4 px-16 rounded-xl shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all uppercase tracking-widest text-xs active:scale-95 flex items-center justify-center cursor-pointer">
                    <span x-text="tabulationMode === 'combined' ? 'Generate Combined Tabulation Sheet' : 'Generate Tabulation Sheet'"></span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function tabulationGenerator(classSectionsData = {}, examsListData = [], singleActionUrl = '', combinedActionUrl = '') {
        return {
            tabulationMode: 'single',
            singleActionUrl: singleActionUrl,
            combinedActionUrl: combinedActionUrl,
            classSections: classSectionsData,
            allExams: Array.isArray(examsListData) ? examsListData : [],
            availableSections: [],
            hasSections: false,
            activeDropdown: null,
            sessionText: 'Choose Session',
            branchText: 'Choose Branch',
            examText: 'Choose Exam',
            classText: 'Choose Class',
            sectionText: 'Choose Section',
            sortText: 'Roll Wise',
            componentText: 'All Components (Default)',
            
            form: {
                session_year_id: '',
                branch_id: '',
                exam_id: '',
                exam_ids: [],
                class_id: '',
                section_id: '',
                sort_by: 'roll',
                exam_component_mode: 'all'
            },

            get gridColsClass() {
                if (this.tabulationMode === 'combined') {
                    return this.hasSections
                        ? 'grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6'
                        : 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-6';
                }

                return this.hasSections
                    ? 'grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-7 gap-4 mb-8'
                    : 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 mb-8';
            },

            get availableCombinedExams() {
                if (!this.form.session_year_id) {
                    return [];
                }
                const targetSessionId = Number(this.form.session_year_id);
                return this.allExams.filter(ex => Number(ex.session_year_id) === targetSessionId);
            },
            
            get isClassTen() {
                const cls = (this.classText || '').toLowerCase().trim();
                return ['ten', 'class ten', '10', 'class 10'].includes(cls);
            },

            switchMode(mode) {
                this.tabulationMode = mode;
                this.activeDropdown = null;

                if (mode === 'combined') {
                    if (this.hasSections && !this.form.section_id) {
                        this.form.section_id = 'all';
                        this.sectionText = 'All Sections';
                    }
                    if (this.form.session_year_id && this.form.exam_ids.length === 0) {
                        this.selectAllSessionExams();
                    }
                }
            },

            isExamSelected(id) {
                return this.form.exam_ids.includes(Number(id));
            },

            toggleCombinedExam(id) {
                const numericId = Number(id);
                const idx = this.form.exam_ids.indexOf(numericId);
                if (idx >= 0) {
                    this.form.exam_ids.splice(idx, 1);
                } else {
                    this.form.exam_ids.push(numericId);
                }
            },

            selectAllSessionExams() {
                this.form.exam_ids = this.availableCombinedExams.map(ex => Number(ex.id));
            },

            clearSelectedExams() {
                this.form.exam_ids = [];
            },

            validateForm(event) {
                if (!this.form.session_year_id) {
                    event.preventDefault();
                    showAlert('Please select Session!', 'Validation');
                    return;
                }
                if (!this.form.branch_id) {
                    event.preventDefault();
                    showAlert('Please select Branch!', 'Validation');
                    return;
                }
                if (this.tabulationMode === 'single' && !this.form.exam_id) {
                    event.preventDefault();
                    showAlert('Please select Exam!', 'Validation');
                    return;
                }
                if (this.tabulationMode === 'combined' && this.form.exam_ids.length < 2) {
                    event.preventDefault();
                    showAlert('Please select at least 2 exams for Combined Tabulation Sheet!', 'Validation');
                    return;
                }
                if (!this.form.class_id) {
                    event.preventDefault();
                    showAlert('Please select Class!', 'Validation');
                    return;
                }
                if (this.tabulationMode === 'single' && this.hasSections && !this.form.section_id) {
                    event.preventDefault();
                    showAlert('Please select Section!', 'Validation');
                    return;
                }
                if (!this.form.sort_by) {
                    event.preventDefault();
                    showAlert('Please select Sort Order!', 'Validation');
                    return;
                }
            },

            selectSession(id, name) {
                this.form.session_year_id = id;
                this.sessionText = name;
                this.activeDropdown = null;

                const validIds = this.availableCombinedExams.map(ex => Number(ex.id));
                this.form.exam_ids = this.form.exam_ids.filter(eid => validIds.includes(Number(eid)));
                if (this.tabulationMode === 'combined' && this.form.exam_ids.length === 0 && validIds.length >= 2) {
                    this.form.exam_ids = [...validIds];
                }
            },
            selectBranch(id, name) {
                this.form.branch_id = id;
                this.branchText = name;
                this.activeDropdown = null;
            },
            selectExam(id, name) {
                this.form.exam_id = id;
                this.examText = name;
                this.activeDropdown = null;
            },
            selectClass(id, name) {
                this.form.class_id = id;
                this.classText = name;
                this.activeDropdown = null;

                if (['ten', 'class ten', '10', 'class 10'].includes((name || '').toLowerCase().trim())) {
                    this.form.exam_component_mode = 'all';
                    this.componentText = 'All Components (Default)';
                }

                const sections = this.classSections[id] || [];
                if (sections.length > 1) {
                    this.availableSections = sections;
                    this.hasSections = true;
                    if (this.tabulationMode === 'combined') {
                        this.form.section_id = 'all';
                        this.sectionText = 'All Sections';
                    } else {
                        this.form.section_id = '';
                        this.sectionText = 'Choose Section';
                    }
                } else {
                    this.availableSections = [];
                    this.hasSections = false;
                    this.form.section_id = '';
                    this.sectionText = 'Choose Section';
                }
            },
            selectSection(id, name) {
                this.form.section_id = id;
                this.sectionText = name;
                this.activeDropdown = null;
            },
            selectSort(val, name) {
                this.form.sort_by = val;
                this.sortText = name;
                this.activeDropdown = null;
            },
            selectComponent(val, name) {
                this.form.exam_component_mode = val;
                this.componentText = name;
                this.activeDropdown = null;
            }
        };
    }
</script>
@endpush