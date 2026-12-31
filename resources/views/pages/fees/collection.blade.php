@extends('tyro-dashboard::layouts.admin')

@section('title', 'Fee Collection')

@section('content')
<div id="feeCollectionRoot" class="w-full min-h-screen" x-data="{ loading: false }" @trigger-loader.window="loading = true">
    
    <!-- Page Header -->
    <div class="mb-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a2.25 2.25 0 00-2.25-2.25H15a3 3 0 11-6 0H5.25A2.25 2.25 0 003 12m18 0v6a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 18v-6m18 0V9M3 12V9m18-1.5a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 7.5" />
                </svg>
                Fee Collection
            </h1>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-1">
                @if(request('mode', 'single') === 'bulk')
                    Collect fees in bulk by class and category
                @else
                    Search student and collect pending dues
                @endif
            </p>
        </div>
        
        <!-- Shortcut Action Buttons at Header Top-Right -->
        <div class="flex flex-wrap gap-3 w-full md:w-auto justify-start md:justify-end">
            <a href="{{ route('fees.categories.index') }}" class="h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm hover:shadow-md">
                <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                Categories
            </a>
            <a href="{{ route('fees.setup.index') }}" class="h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm hover:shadow-md">
                <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/></svg>
                Setup
            </a>
            <a href="{{ route('fees.invoice.generate') }}" class="h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm hover:shadow-md">
                <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v3m0 0v3m0-3h3m-3 0H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Generate
            </a>
            <a href="{{ route('fees.reports.index') }}" class="h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-all shadow-sm hover:shadow-md">
                <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Reports
            </a>
        </div>
    </div>

    @if(isset($hasAdmissionSchema) && !$hasAdmissionSchema)
        <div class="mb-6 rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50/90 dark:bg-amber-950/30 px-4 py-3 text-xs font-bold text-amber-800 dark:text-amber-300 flex items-center gap-3 no-print">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
            <span>Admission schema migrations are pending. Please contact the system administrator.</span>
        </div>
    @endif

    <!-- Collection Mode Tabs -->
    <div class="flex gap-4 border-b border-gray-100 dark:border-white/[0.06] pb-px mb-8 no-print" x-data="{ activeTab: '{{ request('mode', 'single') }}' }">
        <a href="{{ route('fees.collection.index', ['mode' => 'single']) }}" 
           class="px-4 py-2.5 text-xs font-black uppercase tracking-widest border-b-2 transition-all flex items-center gap-2"
           :class="activeTab === 'single' ? 'border-themeBlue text-themeBlue' : 'border-transparent text-gray-400 hover:text-gray-600 dark:hover:text-gray-300'"
           @click="window.dispatchEvent(new CustomEvent('trigger-loader'))">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            Single Student Collection
        </a>
        <a href="{{ route('fees.collection.index', ['mode' => 'bulk']) }}" 
           class="px-4 py-2.5 text-xs font-black uppercase tracking-widest border-b-2 transition-all flex items-center gap-2"
           :class="activeTab === 'bulk' ? 'border-themeBlue text-themeBlue' : 'border-transparent text-gray-400 hover:text-gray-600 dark:hover:text-gray-300'"
           @click="window.dispatchEvent(new CustomEvent('trigger-loader'))">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            Bulk / Class / Category Collection
        </a>
    </div>

    <!-- Filter Criteria & Student Search (Single Collection) -->
    @if(request('mode', 'single') === 'single')
        <div class="mb-8 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 no-print" x-data="singleCollectionFilter()">
            <form action="{{ route('fees.collection.index') }}" method="GET" @submit="window.dispatchEvent(new CustomEvent('trigger-loader'))">
                <input type="hidden" name="mode" value="single">
                <input type="hidden" name="branch_id" :value="form.branch_id">
                <input type="hidden" name="session_year_id" :value="form.session_year_id">
                <input type="hidden" name="class_id" :value="form.class_id">
                <input type="hidden" name="section_id" :value="form.section_id">

                <!-- Row 1: Dropdown Filters -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                    <!-- Branch Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'branch') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Branch</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'branch' ? null : 'branch'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="branchText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <button type="button" @click="selectBranch('', 'All Branches')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.branch_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Branches</span>
                                <template x-if="form.branch_id === ''">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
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

                    <!-- Session Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'session') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Academic Session</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'session' ? null : 'session'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="sessionText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <button type="button" @click="selectSession('', 'All Sessions')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.session_year_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Sessions</span>
                                <template x-if="form.session_year_id === ''">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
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

                    <!-- Class Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'class') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Class</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'class' ? null : 'class'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="classText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <button type="button" @click="selectClass('', 'All Classes')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.class_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Classes</span>
                                <template x-if="form.class_id === ''">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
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

                    <!-- Section Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'section') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Section</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'section' ? null : 'section'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="sectionText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'section'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <button type="button" @click="selectSection('', 'All Sections')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>All Sections</span>
                                <template x-if="form.section_id === ''">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                            @foreach($sections as $sec)
                                <button type="button" @click="selectSection('{{ $sec->id }}', '{{ $sec->section_name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id == '{{ $sec->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>{{ $sec->section_name }}</span>
                                    <template x-if="form.section_id == '{{ $sec->id }}'">
                                        <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </template>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Row 2: Search Input & Action Buttons -->
                <div class="flex flex-col sm:flex-row gap-3 items-center">
                    <div class="relative w-full flex-1">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="text" name="student_identity" value="{{ request('student_identity', request('search', '')) }}" placeholder="Enter Student ID (e.g. PIS-...) or Search by Name / Roll / Mobile..." class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-xs font-semibold text-gray-700 dark:text-gray-200 pl-10 pr-3 placeholder-gray-400">
                    </div>
                    <div class="flex gap-2 w-full sm:w-auto">
                        <button type="submit" class="flex-1 sm:flex-none h-11 px-7 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center gap-2 whitespace-nowrap active:scale-95">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            <span>Search / Filter</span>
                        </button>
                        <a href="{{ route('fees.collection.index', ['mode' => 'single']) }}" class="flex-1 sm:flex-none h-11 px-5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl transition-all uppercase tracking-wider active:scale-95 flex items-center justify-center gap-1.5 whitespace-nowrap">
                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span>Reset</span>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    @endif

    @if(session('success')) 
        <div class="bg-green-50 dark:bg-themeGreen/10 text-themeGreen p-4 rounded-2xl mb-6 font-bold border border-green-200/30 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
            <span>{{ session('success') }}</span>
            <div class="flex gap-2">
                @if(session('print_receipt_no'))
                    <a href="{{ route('fees.receipt.pos_print', session('print_receipt_no')) }}" target="_blank" class="h-9 px-4 bg-themeBlue text-white text-[10px] font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        Receipt
                    </a>
                @elseif(session('print_invoice_id'))
                    <a href="{{ route('fees.invoice.pos_print', session('print_invoice_id')) }}" target="_blank" class="h-9 px-4 bg-themeBlue text-white text-[10px] font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        Receipt
                    </a>
                @endif
            </div>
        </div> 
    @endif
    @if(session('error')) <div class="bg-red-50 dark:bg-red-950/20 text-red-600 dark:text-red-400 p-4 rounded-2xl mb-6 font-bold border border-red-200/30">{{ session('error') }}</div> @endif
    @if($errors->any()) <div class="bg-red-50 dark:bg-red-950/20 text-red-600 dark:text-red-400 p-4 rounded-2xl mb-6 font-bold border border-red-200/30">{{ $errors->first() }}</div> @endif

    <!-- Main Content Panel (Hidden when loading) -->
    <div x-show="!loading">
        <!-- Single Mode View -->
        @if(request('mode', 'single') === 'single')
        @if($student)
        <div class="mb-4 flex flex-wrap justify-between items-center gap-3">
            <a href="{{ route('fees.collection.index', array_merge(request()->except(['student_identity', 'search']), ['mode' => 'single'])) }}" class="inline-flex items-center gap-2 text-xs font-black uppercase tracking-wider text-themeBlue hover:text-themeGreen active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span>Back to Fee Collection</span>
            </a>
            <a href="{{ route('student.view', $student->id) }}" class="inline-flex items-center gap-1.5 px-3.5 h-8 rounded-xl border border-gray-200 dark:border-white/[0.08] bg-white dark:bg-themeNavy text-[10px] font-black uppercase tracking-widest text-gray-600 dark:text-gray-300 hover:border-themeBlue hover:text-themeBlue transition-all shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                <span>Student Profile</span>
            </a>
        </div>

        <div class="w-full min-w-0 space-y-6">
            <!-- Full-Width Horizontal Student Profile Banner -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl px-6 py-4 shadow-sm hover:shadow-md transition-all duration-300">
                <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                    <!-- Student Identity & Status -->
                    @php
                        $rawStudentPhoto = trim((string) ($student->getRawOriginal('photo') ?? ''));
                        $normalizedPhoto = ltrim(str_replace('\\', '/', $rawStudentPhoto), '/');
                        $placeholderPhotos = [
                            '',
                            'img/boy.png',
                            'img/girl.png',
                            'img/default-student.png',
                            'student_photos/boy.png',
                            'student_photos/girl.png',
                        ];
                        $studentPhotoUrl = null;
                        if ($normalizedPhoto !== '' && !in_array(strtolower($normalizedPhoto), $placeholderPhotos, true)) {
                            $studentPhotoUrl = str_starts_with($normalizedPhoto, 'http://') || str_starts_with($normalizedPhoto, 'https://')
                                ? $normalizedPhoto
                                : (str_starts_with($normalizedPhoto, 'img/')
                                    ? asset($normalizedPhoto)
                                    : asset('storage/' . $normalizedPhoto));
                        }
                        $nameParts = preg_split('/\s+/u', trim((string) ($student->student_name ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                        $studentInitials = count($nameParts) >= 2
                            ? mb_strtoupper(mb_substr($nameParts[0], 0, 1) . mb_substr($nameParts[1], 0, 1))
                            : (count($nameParts) === 1 ? mb_strtoupper(mb_substr($nameParts[0], 0, 2)) : 'ST');
                    @endphp
                    <div class="flex items-center gap-4 min-w-0">
                        <div x-data="{ imgFailed: false }" class="w-14 h-14 bg-gray-50 dark:bg-themeDark rounded-2xl border-2 border-gray-200 dark:border-white/10 shadow-sm flex items-center justify-center overflow-hidden flex-shrink-0">
                            @if($studentPhotoUrl)
                                <img src="{{ $studentPhotoUrl }}"
                                     alt="{{ $student->student_name }}"
                                     loading="lazy"
                                     x-show="!imgFailed"
                                     x-on:error="imgFailed = true"
                                     class="w-full h-full object-cover object-top">
                            @endif
                            <span @if($studentPhotoUrl) x-show="imgFailed" x-cloak @endif
                                  class="w-full h-full flex items-center justify-center bg-themeBlue text-white text-base font-black tracking-wide select-none">
                                {{ $studentInitials }}
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <h3 class="text-lg font-black text-gray-900 dark:text-white tracking-tight truncate">{{ $student->student_name }}</h3>
                                @if(($student->status ?? 'Active') === 'Inactive')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400 border border-rose-200 dark:border-rose-500/20 whitespace-nowrap">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Inactive Student
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/20 whitespace-nowrap">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Active Student
                                    </span>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <span class="px-2.5 py-0.5 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue font-mono font-black text-xs tracking-wider">{{ $student->student_identity }}</span>
                                @if($student->branch)
                                    <span class="text-xs font-semibold text-gray-500 dark:text-gray-400 whitespace-nowrap">&middot; {{ $student->branch->branch_name }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Academic & Contact Metadata Chips -->
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 xl:flex xl:items-center xl:gap-3">
                        <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2">
                            <div class="text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Session</div>
                            <div class="text-xs font-mono font-black text-themeBlue mt-0.5 whitespace-nowrap">{{ $studentBannerMeta['live_session_name'] ?? ($student->sessionYear->session_name ?? 'N/A') }}</div>
                        </div>
                        <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2">
                            <div class="text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Class</div>
                            <div class="text-xs font-black text-gray-800 dark:text-gray-100 mt-0.5 whitespace-nowrap">{{ $student->schoolClass->class_name ?? 'N/A' }}</div>
                        </div>
                        <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2">
                            <div class="text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Section</div>
                            <div class="text-xs font-black text-gray-800 dark:text-gray-100 mt-0.5 whitespace-nowrap">{{ $student->section->section_name ?? 'N/A' }}</div>
                        </div>
                        <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2">
                            <div class="text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Roll No</div>
                            <div class="text-xs font-mono font-black text-gray-800 dark:text-gray-100 mt-0.5 whitespace-nowrap">{{ $student->roll_number }}</div>
                        </div>
                        <div class="rounded-2xl bg-gray-50/80 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] px-3.5 py-2">
                            <div class="text-[9px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500">Mobile</div>
                            <div class="text-xs font-mono font-bold text-gray-800 dark:text-gray-100 mt-0.5 whitespace-nowrap">{{ $student->father_mobile }}</div>
                        </div>
                    </div>
                </div>
                @if(!empty($studentBannerMeta['promoted_from_labels']) || !empty($studentBannerMeta['is_historical_lookup']))
                    <div class="mt-3 pt-3 border-t border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center gap-2">
                        @if(!empty($studentBannerMeta['promoted_from_labels']))
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20 text-themeBlue dark:text-sky-300 text-[10px] font-black uppercase tracking-wider whitespace-nowrap">
                                Promoted from {{ implode(', ', $studentBannerMeta['promoted_from_labels']) }}
                            </span>
                        @endif
                        @if(!empty($studentBannerMeta['is_historical_lookup']) && !empty($studentBannerMeta['matched_historical_label']))
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-[10px] font-black uppercase tracking-wider whitespace-nowrap">
                                Matched Cohort: {{ $studentBannerMeta['matched_historical_label'] }} &rarr; Live: {{ $studentBannerMeta['live_class_name'] }} &middot; {{ $studentBannerMeta['live_session_name'] }}
                            </span>
                        @endif
                    </div>
                @endif
            </div>

            @if(($student->status ?? 'Active') === 'Inactive')
            <!-- Inactive Student Account Notice Banner -->
            <div class="p-4 rounded-2xl bg-rose-50/90 dark:bg-rose-950/25 border-2 border-rose-200 dark:border-rose-900/50 text-rose-800 dark:text-rose-300 flex items-center gap-3.5 shadow-sm">
                <div class="w-10 h-10 rounded-xl bg-rose-100 dark:bg-rose-900/60 flex items-center justify-center shrink-0 text-rose-600 dark:text-rose-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div>
                    <div class="font-black text-xs uppercase tracking-wider text-rose-700 dark:text-rose-300 flex items-center gap-2">
                        <span>Inactive Student Account</span>
                        <span class="px-2 py-0.5 text-[9px] font-black rounded-md bg-rose-200/70 dark:bg-rose-900/70 text-rose-900 dark:text-rose-100">School Leaver</span>
                    </div>
                    <p class="font-medium text-xs text-rose-700 dark:text-rose-300/90 mt-0.5">This student has been marked as <strong>Inactive</strong>. You can collect previous pending dues below, but no new monthly or exam fee invoices will be generated for them.</p>
                </div>
            </div>
            @endif

            @php
                $initSessionTab = (string) ($defaultSessionTab ?? 'all');
                $initSummaries = $sessionSummaries ?? [];
                $initActiveSummary = $initSummaries[$initSessionTab] ?? ($initSummaries['all'] ?? [
                    'invoice_count' => $invoices->count(),
                    'pending_count' => $invoices->count(),
                    'paid_count' => 0,
                    'waived_count' => 0,
                    'total_bill' => '0.00',
                    'total_bill_raw' => '0.00',
                    'total_discount' => '0.00',
                    'total_discount_raw' => '0.00',
                    'total_paid' => '0.00',
                    'total_paid_raw' => '0.00',
                    'total_due' => '0.00',
                    'total_due_raw' => '0.00',
                ]);
                $settledInvoices = $paidInvoices ?? collect();
            @endphp

            <div id="studentLedgerSessionRoot"
                 class="space-y-6"
                 x-data="{
                    activeSessionTab: {{ \Illuminate\Support\Js::from($initSessionTab) }},
                    invoiceViewMode: 'pending',
                    sessionSummaries: {{ \Illuminate\Support\Js::from($initSummaries) }},
                    get activeSummary() {
                        return this.sessionSummaries[String(this.activeSessionTab)] || this.sessionSummaries['all'] || {
                            invoice_count: 0, pending_count: 0, paid_count: 0, waived_count: 0,
                            total_bill: '0.00', total_discount: '0.00', total_discount_raw: '0.00',
                            total_paid: '0.00', total_due: '0.00'
                        };
                    }
                 }"
                 @fee-summaries-updated.window="if ($event.detail) { sessionSummaries = $event.detail; }">

            <!-- Dynamic Academic Session Tabs (Options 1A, 2A, 4A) -->
            <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl px-5 py-4 shadow-sm">
                <x-session-tabs
                    mode="alpine"
                    :tabs="$studentSessionTabs ?? []"
                    activeModel="activeSessionTab"
                    onSelect="window.applyFeeSessionTabFilter(KEY)"
                    label="Academic Session"
                    ariaLabel="Student fee session tabs"
                />
            </div>

            <!-- Full-Width Pending Dues / Paid & Waived Card (AGENTS.md Rule 9) -->
            <form action="{{ route('fees.collection.bulk_store') }}" method="POST" id="bulkPaymentForm" class="w-full min-w-0">
                @csrf
                <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden relative">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-col xl:flex-row justify-between items-start xl:items-center gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button"
                                    @click="invoiceViewMode = 'pending'"
                                    :class="invoiceViewMode === 'pending' ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-500/30 shadow-sm' : 'bg-gray-50 dark:bg-themeDark/50 text-gray-600 dark:text-gray-300 border-gray-200 dark:border-white/[0.08] hover:border-rose-200'"
                                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-xs font-black uppercase tracking-wider transition-all whitespace-nowrap cursor-pointer">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Pending Dues</span>
                                <span class="px-1.5 py-0.5 rounded-md bg-white/80 dark:bg-black/20 font-mono text-[10px] tabular-nums" x-text="activeSummary.pending_count">{{ $initActiveSummary['pending_count'] }}</span>
                            </button>
                            <button type="button"
                                    @click="invoiceViewMode = 'settled'"
                                    :class="invoiceViewMode === 'settled' ? 'bg-emerald-50 dark:bg-themeGreen/15 text-themeGreen dark:text-emerald-400 border-emerald-200 dark:border-themeGreen/30 shadow-sm' : 'bg-gray-50 dark:bg-themeDark/50 text-gray-600 dark:text-gray-300 border-gray-200 dark:border-white/[0.08] hover:border-emerald-200'"
                                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-xs font-black uppercase tracking-wider transition-all whitespace-nowrap cursor-pointer">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Paid &amp; Waived</span>
                                <span class="px-1.5 py-0.5 rounded-md bg-white/80 dark:bg-black/20 font-mono text-[10px] tabular-nums" x-text="activeSummary.paid_count">{{ $initActiveSummary['paid_count'] }}</span>
                            </button>
                        </div>

                        <!-- Accurate Per-Session Financial Summary Badges (Total Bill = Total Paid + Total Due) -->
                        <div class="flex flex-wrap items-center gap-2">
                            <!-- Dynamic Selected Amount (shown when checkboxes are checked) -->
                            <div id="headerSelectedPill" class="hidden px-3.5 py-1.5 rounded-xl bg-gradient-to-r from-themeBlue to-indigo-600 text-white shadow-md shadow-themeBlue/20 text-xs font-black flex items-center gap-1.5 transition-all whitespace-nowrap">
                                <span class="text-[10px] font-black uppercase tracking-wider opacity-90">Selected:</span>
                                <span class="font-mono text-xs font-black tabular-nums">৳ <span id="headerSelectedDisplay">0.00</span></span>
                            </div>

                            <!-- Total Non-Cancelled Invoices Count -->
                            <div class="px-3 py-1.5 rounded-xl bg-gray-50/80 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-xs font-semibold flex items-center gap-1.5 shadow-sm whitespace-nowrap">
                                <span class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">Invoices:</span>
                                <span id="summaryInvoicesCount" class="font-black font-mono tabular-nums text-gray-800 dark:text-gray-200" x-text="activeSummary.invoice_count">{{ $initActiveSummary['invoice_count'] }}</span>
                            </div>

                            <!-- Total Bill (all non-cancelled invoices in active session) -->
                            <div class="px-3 py-1.5 rounded-xl bg-gray-50/80 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-xs font-semibold flex items-center gap-1.5 shadow-sm whitespace-nowrap">
                                <span class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">Total Bill:</span>
                                <span id="summaryTotalBill" class="font-black font-mono tabular-nums text-gray-900 dark:text-white" x-text="'৳ ' + activeSummary.total_bill">৳ {{ $initActiveSummary['total_bill'] }}</span>
                            </div>

                            <!-- Total Discount (all non-cancelled invoices in active session) -->
                            <div id="summaryDiscountWrapper" x-show="parseFloat(String(activeSummary.total_discount_raw || '0')) > 0" class="{{ ((float) ($initActiveSummary['total_discount_raw'] ?? 0)) > 0 ? '' : 'hidden' }} px-3 py-1.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200/60 dark:border-amber-800/40 text-xs font-semibold flex items-center gap-1.5 shadow-sm text-amber-700 dark:text-amber-400 whitespace-nowrap">
                                <span class="text-[10px] font-black uppercase tracking-wider opacity-80">Discount:</span>
                                <span id="summaryDiscount" class="font-black font-mono tabular-nums" x-text="'৳ ' + activeSummary.total_discount">৳ {{ $initActiveSummary['total_discount'] }}</span>
                            </div>

                            <!-- Total Paid (Active payments for active session) -->
                            <div class="px-3 py-1.5 rounded-xl bg-green-50/70 dark:bg-themeGreen/10 border border-green-200/60 dark:border-green-800/40 text-xs font-semibold flex items-center gap-1.5 shadow-sm text-themeGreen whitespace-nowrap">
                                <span class="text-[10px] font-black uppercase tracking-wider opacity-80">Total Paid:</span>
                                <span id="summaryTotalPaid" class="font-black font-mono tabular-nums" x-text="'৳ ' + activeSummary.total_paid">৳ {{ $initActiveSummary['total_paid'] }}</span>
                            </div>

                            <!-- Total Pending Due (Prominent Red Badge) -->
                            <div class="px-3.5 py-1.5 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 text-white shadow-md shadow-red-500/20 text-xs font-black flex items-center gap-1.5 whitespace-nowrap">
                                <span class="uppercase tracking-wider text-[10px] opacity-90">Total Due:</span>
                                <span id="summaryTotalDue" class="font-mono text-xs sm:text-sm font-black tracking-tight tabular-nums" x-text="'৳ ' + activeSummary.total_due">৳ {{ $initActiveSummary['total_due'] }}</span>
                            </div>
                        </div>
                    </div>

                    <div x-show="invoiceViewMode === 'pending'" class="px-6 pb-4 pt-1">
                        <div x-show="String(activeSessionTab) === 'all'" x-cloak class="mt-2 mb-1 px-3.5 py-2 rounded-xl bg-sky-50/80 dark:bg-themeBlue/10 border border-themeBlue/20 text-[11px] font-semibold text-themeBlue dark:text-sky-300 flex items-center gap-2">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/></svg>
                            <span>Select a specific session tab to use <strong>Select All</strong> or bulk-collect fees for that year.</span>
                        </div>
                        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                            <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                                <thead>
                                    <tr class="!bg-transparent">
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-center w-10">
                                            <input type="checkbox"
                                                   id="selectAllDues"
                                                   :disabled="String(activeSessionTab) === 'all'"
                                                   :title="String(activeSessionTab) === 'all' ? 'Select a session tab to bulk-select' : 'Select all due invoices in active session'"
                                                   class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 accent-themeBlue focus:ring-themeBlue cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                                        </th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Fee Description</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Month</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Net Bill</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-themeGreen dark:text-themeGreen uppercase tracking-[0.18em] text-right whitespace-nowrap">Due Amt (৳)</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $checkoutPayloadMap = []; @endphp
                                    @forelse($invoices as $inv)
                                    @php
                                        $isAdmInv = method_exists($inv, 'isAdmissionInvoice') && $inv->isAdmissionInvoice();
                                        $fineAmountStr = method_exists($inv, 'fineAmountDecimal') ? $inv->fineAmountDecimal() : '0.00';
                                        $hasLateFine = !$isAdmInv && bccomp($fineAmountStr, '0.00', 2) > 0;
                                        $isMonthlyTuition = (bool) ($inv->is_monthly_tuition_row ?? (method_exists($inv, 'isMonthlyTuitionInvoice') && $inv->isMonthlyTuitionInvoice()));
                                        $canManageLateFine = (bool) ($inv->can_manage_late_fine ?? (
                                            $isMonthlyTuition
                                            && ($inv->status === 'Unpaid')
                                            && bccomp((string) ($inv->net_amount ?? '0'), '0.00', 2) > 0
                                            && bccomp((string) ($inv->paid_amount ?? '0'), '0.00', 2) === 0
                                        ));
                                        $canWaiveFine = (bool) ($inv->can_waive_late_fine ?? ($canManageLateFine && $hasLateFine));
                                        $fineSource = $inv->fine_source ?? null;
                                        $fineReason = $inv->fine_reason ?? null;
                                        $invCategoryId = $inv->feeSetup->fee_category_id ?? '';
                                        $invSessionId = (string) ($inv->resolved_session_year_id ?? $inv->session_year_id ?? '');
                                        $invSessionName = (string) ($inv->resolved_session_name ?? '');
                                        $admPkgLabel = $isAdmInv
                                            ? ($inv->prepared_package_label ?? ($inv->admissionFeeStructure?->displayPackageLabel() ?? 'Admission Fee Package'))
                                            : '';
                                        $admStructType = $isAdmInv
                                            ? ($inv->prepared_structure_type ?? ($inv->admissionFeeStructure?->structure_type ?? 'new_admission'))
                                            : 'new_admission';
                                        $invTitle = $isAdmInv
                                            ? ($admPkgLabel . ' — ' . ($inv->admissionFeeStructure->structure_name ?? 'Admission Fee'))
                                            : ($inv->feeSetup?->category?->name ?? 'Fee Payment');
                                        $checkoutPayloadMap[(string) $inv->id] = [
                                            'invoice_id' => (int) $inv->id,
                                            'invoice_no' => (string) $inv->invoice_no,
                                            'is_admission' => $isAdmInv,
                                            'fee_title' => (string) $invTitle,
                                            'month_name' => (string) $inv->month_name,
                                            'session_name' => $invSessionName,
                                            'gross_amount' => bcadd((string) ($inv->amount ?? '0'), '0.00', 2),
                                            'prev_discount_amount' => bcadd((string) ($inv->discount ?? '0'), '0.00', 2),
                                            'net_amount' => bcadd((string) ($inv->net_amount ?? '0'), '0.00', 2),
                                            'fine_amount' => $fineAmountStr,
                                            'prev_paid_amount' => bcadd((string) ($inv->paid_amount ?? '0'), '0.00', 2),
                                            'due_amount' => bcadd((string) ($inv->due_amount ?? '0'), '0.00', 2),
                                            'structure_type' => $admStructType,
                                            'package_label' => $admPkgLabel,
                                            'structure_name' => $isAdmInv ? (string) ($inv->prepared_structure_name ?? ($invTitle ?: 'Admission Fee Package')) : '',
                                            'heads' => $isAdmInv ? ($inv->prepared_admission_heads ?? []) : [],
                                        ];
                                    @endphp
                                    <tr id="inv-row-{{ $inv->id }}"
                                        data-category-id="{{ $invCategoryId }}"
                                        data-session-id="{{ $invSessionId }}"
                                        class="pending-due-row hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                                        <td class="py-0 px-0 text-center">
                                            <input type="checkbox"
                                                   id="checkbox-{{ $inv->id }}"
                                                   name="invoice_ids[]"
                                                   value="{{ $inv->id }}"
                                                   data-invoice-id="{{ $inv->id }}"
                                                   data-session-id="{{ $invSessionId }}"
                                                   data-amount="{{ $inv->due_amount }}"
                                                   class="due-checkbox w-4 h-4 rounded border-gray-300 dark:border-gray-600 accent-themeBlue focus:ring-themeBlue cursor-pointer">
                                        </td>
                                        <td class="py-0 px-0">
                                            <div>
                                                <div class="font-bold text-gray-900 dark:text-gray-100 text-sm flex flex-wrap items-center gap-2">
                                                    <span class="whitespace-nowrap">{{ $invTitle }}</span>
                                                    @if($invSessionName !== '')
                                                        <span x-show="String(activeSessionTab) === 'all'" class="inline-flex items-center px-2 py-0.5 bg-gray-100 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-gray-600 dark:text-gray-300 text-[9px] font-mono font-black uppercase tracking-wider rounded-lg whitespace-nowrap">{{ $invSessionName }}</span>
                                                    @endif
                                                    @if($isAdmInv)
                                                        <span class="inline-flex items-center px-2 py-0.5 {{ $admStructType === 'promoted' ? 'bg-emerald-50 dark:bg-themeGreen/15 border-emerald-200 dark:border-themeGreen/30 text-themeGreen' : 'bg-indigo-50 dark:bg-themeBlue/15 border-indigo-100 dark:border-themeBlue/30 text-themeBlue' }} border text-[9px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">{{ $admStructType === 'promoted' ? 'Session Fee' : 'Admission' }}</span>
                                                    @elseif($hasLateFine)
                                                        <span title="{{ $fineReason ?: 'Late payment fine' }}" class="inline-flex items-center px-2 py-0.5 bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-[9px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">
                                                            + ৳{{ number_format((float) $fineAmountStr, 2) }} Late Fine &bull; {{ $fineSource === 'auto' ? 'Auto' : 'Manual' }}
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="text-[11px] text-gray-400 dark:text-gray-500 font-mono mt-0.5 whitespace-nowrap">{{ $inv->invoice_no }}</div>
                                            </div>
                                        </td>
                                        <td class="py-0 px-0 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 bg-sky-50/70 dark:bg-themeDark border border-sky-100 dark:border-white/[0.06] text-themeBlue text-[10px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">{{ $inv->month_name }}</span>
                                        </td>
                                        <td class="py-0 px-0 text-right font-mono whitespace-nowrap">
                                            <div id="net-bill-{{ $inv->id }}" class="text-sm font-bold text-gray-600 dark:text-gray-400">{{ number_format($inv->net_amount, 2) }}</div>
                                            <div id="net-disc-{{ $inv->id }}" class="text-[10px] font-bold text-amber-600 dark:text-amber-400 mt-0.5 {{ (float) ($inv->discount ?? 0) > 0 ? '' : 'hidden' }}">- ৳{{ number_format((float) ($inv->discount ?? 0), 2) }} disc.</div>
                                            @if($hasLateFine)
                                                <div class="text-[10px] font-black text-amber-600 dark:text-amber-400 mt-0.5">+ ৳{{ number_format((float) $fineAmountStr, 2) }} Fine</div>
                                            @endif
                                        </td>
                                        <td class="py-0 px-0 text-right whitespace-nowrap">
                                            <span class="inline-flex items-center px-3 py-1 rounded-xl bg-emerald-50/70 dark:bg-themeGreen/10 border border-emerald-200/60 dark:border-themeGreen/25 text-sm font-black font-mono text-themeGreen whitespace-nowrap">
                                                <span class="text-xs mr-1 opacity-75">৳</span>
                                                <span id="due-display-{{ $inv->id }}">{{ number_format($inv->due_amount, 2) }}</span>
                                            </span>
                                        </td>
                                        <td class="py-0 px-0 text-right whitespace-nowrap">
                                            <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                                @if(!$isAdmInv && $inv->feeSetup)
                                                <button type="button"
                                                        id="adjust-btn-{{ $inv->id }}"
                                                        data-fee-name="{{ $invTitle }}"
                                                        data-month-name="{{ $inv->month_name }}"
                                                        data-setup-amount="{{ $inv->feeSetup->amount }}"
                                                        data-gross-amount="{{ $inv->amount }}"
                                                        data-discount-amount="{{ $inv->discount }}"
                                                        data-net-amount="{{ $inv->net_amount }}"
                                                        data-fine-amount="{{ $fineAmountStr }}"
                                                        data-fine-reason="{{ $fineReason ?? '' }}"
                                                        data-paid-amount="{{ $inv->paid_amount }}"
                                                        data-due-amount="{{ $inv->due_amount }}"
                                                        data-can-manage-late-fine="{{ $canManageLateFine ? '1' : '0' }}"
                                                        data-late-fine-url="{{ route('fees.invoice.late_fine', $inv->id) }}"
                                                        onclick="openAdjustModal({{ $inv->id }})"
                                                        title="{{ $canManageLateFine ? 'Add Late Fine or Adjust Fee' : 'Adjust Fee Amount' }} for {{ $inv->month_name }}"
                                                        class="h-8 w-8 rounded-lg border border-themeBlue/30 hover:border-themeBlue bg-sky-50/70 hover:bg-themeBlue dark:bg-themeBlue/10 dark:hover:bg-themeBlue text-themeBlue hover:text-white flex items-center justify-center transition-all active:scale-95 flex-shrink-0 group">
                                                    <svg class="w-4 h-4 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                                    </svg>
                                                </button>
                                                @endif
                                                @if($canWaiveFine)
                                                <button type="button"
                                                        id="waive-btn-{{ $inv->id }}"
                                                        onclick="openWaiveFineModal({{ $inv->id }}, {{ \Illuminate\Support\Js::from($inv->invoice_no) }}, {{ \Illuminate\Support\Js::from($inv->month_name) }}, {{ (float) $fineAmountStr }}, {{ \Illuminate\Support\Js::from(route('fees.invoice.waive_fine', $inv->id)) }})"
                                                        title="Waive unpaid late fine"
                                                        class="h-8 px-2.5 rounded-lg border border-rose-200 dark:border-rose-500/30 bg-rose-50/70 dark:bg-rose-500/10 hover:bg-rose-600 hover:border-rose-600 text-rose-600 dark:text-rose-400 hover:text-white text-[10px] font-black uppercase tracking-wider transition-all active:scale-95 flex-shrink-0">
                                                    Waive Fine
                                                </button>
                                                @endif
                                                <button type="button"
                                                        id="pay-btn-{{ $inv->id }}"
                                                        data-invoice-id="{{ $inv->id }}"
                                                        onclick="window.openUnifiedCollectionForInvoice(this.dataset.invoiceId)"
                                                        class="h-8 px-3.5 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-[10px] font-black rounded-lg shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center active:scale-95 whitespace-nowrap cursor-pointer">
                                                    {{ $isAdmInv ? 'Collect Heads' : 'Pay Single' }}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="6" class="py-12 text-center text-themeGreen dark:text-themeGreen font-black text-sm uppercase tracking-wider">
                                            <svg class="w-12 h-12 mx-auto mb-3 text-themeGreen opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                            All Clear! No pending dues for this student.
                                        </td>
                                    </tr>
                                    @endforelse
                                    <tr id="pendingSessionEmptyRow" class="hidden">
                                        <td colspan="6" class="py-12 text-center text-themeGreen dark:text-themeGreen font-black text-sm uppercase tracking-wider">
                                            <svg class="w-12 h-12 mx-auto mb-3 text-themeGreen opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                            All Clear! No pending dues for this session.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Paid & Waived Invoices View (Per-Session) -->
                    <div x-show="invoiceViewMode === 'settled'" x-cloak class="px-6 pb-4 pt-1">
                        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                            <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                                <thead>
                                    <tr class="!bg-transparent">
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Fee Description</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Month</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Gross / Disc</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Paid (৳)</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center whitespace-nowrap">Status</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($settledInvoices as $sInv)
                                        @php
                                            $sIsAdm = method_exists($sInv, 'isAdmissionInvoice') && $sInv->isAdmissionInvoice();
                                            $sPkgLabel = $sIsAdm ? ($sInv->admissionFeeStructure?->displayPackageLabel() ?? 'Admission Fee Package') : '';
                                            $sTitle = $sIsAdm
                                                ? ($sPkgLabel . ' — ' . ($sInv->admissionFeeStructure->structure_name ?? 'Admission Fee'))
                                                : ($sInv->feeSetup?->category?->name ?? 'Fee Payment');
                                            $sSessionId = (string) ($sInv->resolved_session_year_id ?? $sInv->session_year_id ?? '');
                                            $sSessionName = (string) ($sInv->resolved_session_name ?? '');
                                            $sDisplayStatus = (string) ($sInv->display_status ?? $sInv->status ?? 'Paid');
                                            $isWaived = $sDisplayStatus === 'Waived';
                                        @endphp
                                        <tr data-session-id="{{ $sSessionId }}" class="settled-invoice-row hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                                            <td class="py-0 px-0">
                                                <div class="font-bold text-gray-900 dark:text-gray-100 text-sm flex flex-wrap items-center gap-2">
                                                    <span class="whitespace-nowrap">{{ $sTitle }}</span>
                                                    @if($sSessionName !== '')
                                                        <span x-show="String(activeSessionTab) === 'all'" class="inline-flex items-center px-2 py-0.5 bg-gray-100 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-gray-600 dark:text-gray-300 text-[9px] font-mono font-black uppercase tracking-wider rounded-lg whitespace-nowrap">{{ $sSessionName }}</span>
                                                    @endif
                                                </div>
                                                <div class="text-[11px] text-gray-400 dark:text-gray-500 font-mono mt-0.5 whitespace-nowrap">{{ $sInv->invoice_no }}</div>
                                            </td>
                                            <td class="py-0 px-0 whitespace-nowrap">
                                                <span class="inline-flex items-center px-2.5 py-1 bg-sky-50/70 dark:bg-themeDark border border-sky-100 dark:border-white/[0.06] text-themeBlue text-[10px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">{{ $sInv->month_name }}</span>
                                            </td>
                                            <td class="py-0 px-0 text-right font-mono whitespace-nowrap">
                                                <div class="text-xs font-bold text-gray-700 dark:text-gray-300">৳ {{ number_format((float) $sInv->amount, 2) }}</div>
                                                @if((float) $sInv->discount > 0)
                                                    <div class="text-[10px] font-bold text-amber-600 dark:text-amber-400">- ৳ {{ number_format((float) $sInv->discount, 2) }}</div>
                                                @endif
                                            </td>
                                            <td class="py-0 px-0 text-right font-mono whitespace-nowrap">
                                                <span class="text-sm font-black {{ $isWaived ? 'text-gray-400 dark:text-gray-500' : 'text-themeGreen dark:text-emerald-400' }}">৳ {{ number_format((float) $sInv->paid_amount, 2) }}</span>
                                            </td>
                                            <td class="py-0 px-0 text-center whitespace-nowrap">
                                                @if($isWaived)
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-sky-50 dark:bg-themeBlue/15 border border-sky-200 dark:border-themeBlue/30 text-themeBlue dark:text-sky-300 text-[10px] font-black uppercase tracking-wider">Waived (100%)</span>
                                                @else
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 border border-emerald-200 dark:border-themeGreen/30 text-themeGreen dark:text-emerald-400 text-[10px] font-black uppercase tracking-wider">Paid</span>
                                                @endif
                                            </td>
                                            <td class="py-0 px-0 text-right whitespace-nowrap">
                                                @php
                                                    $settledActivePayments = $sInv->relationLoaded('activePayments') ? $sInv->activePayments : collect();
                                                    $settledPrintUrl = $settledActivePayments->count() === 1
                                                        ? route('fees.receipt.pos_print', $settledActivePayments->first()->receipt_no)
                                                        : route('fees.invoice.pos_print', $sInv->id);
                                                @endphp
                                                <a href="{{ $settledPrintUrl }}" target="_blank" class="h-8 px-3 bg-sky-50 hover:bg-themeBlue text-themeBlue hover:text-white border border-sky-200/70 dark:bg-themeBlue/10 dark:border-themeBlue/25 dark:hover:bg-themeBlue text-[10px] font-black rounded-lg transition-all uppercase tracking-widest inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                                                    Receipt
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="py-10 text-center text-gray-500 dark:text-gray-400 font-bold text-xs uppercase tracking-wider">
                                                No paid or waived invoices yet.
                                            </td>
                                        </tr>
                                    @endforelse
                                    <tr id="settledSessionEmptyRow" class="hidden">
                                        <td colspan="6" class="py-10 text-center text-gray-500 dark:text-gray-400 font-bold text-xs uppercase tracking-wider">
                                            No paid or waived invoices for this session.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Simplified Floating Selected Dues Bar (opens UnifiedCollectionModal) -->
                    @if($invoices->count() > 0)
                    <div id="bulkPaymentBar" class="fixed bottom-6 left-1/2 -translate-x-1/2 z-[999] w-[calc(100%-2rem)] max-w-2xl bg-gradient-to-r from-themeBlue to-themeGreen p-4 rounded-3xl shadow-2xl flex flex-col sm:flex-row justify-between items-center gap-3 hidden transition-all duration-300">
                        <div class="text-white flex flex-wrap items-center justify-center sm:justify-start gap-2.5">
                            <span class="px-2.5 py-1 rounded-xl bg-white/20 border border-white/25 text-[11px] font-black uppercase tracking-wider whitespace-nowrap">
                                <span id="bulkCountDisplay" class="font-mono">0</span> Selected
                            </span>
                            <span class="text-xs font-black uppercase tracking-wider opacity-85">Due Total:</span>
                            <span class="text-xl sm:text-2xl font-black font-mono tabular-nums">৳ <span id="bulkTotalDisplay">0.00</span></span>
                        </div>
                        <div class="flex items-center gap-2.5 w-full sm:w-auto">
                            <button type="button" onclick="window.clearSelectedDues()" class="h-10 px-4 bg-white/15 hover:bg-white/25 border border-white/25 text-white font-black rounded-xl text-[11px] uppercase tracking-widest transition-all whitespace-nowrap cursor-pointer">
                                Clear
                            </button>
                            <button type="button" onclick="window.openUnifiedCollectionFromSelected()" class="flex-1 sm:flex-none h-10 px-6 bg-white text-themeGreen font-black rounded-xl text-xs uppercase tracking-widest hover:bg-gray-50 hover:-translate-y-0.5 active:scale-95 transition-all shadow-md whitespace-nowrap cursor-pointer">
                                Pay Selected
                            </button>
                        </div>
                    </div>
                    @endif
                    <script type="application/json" id="feeCheckoutInvoicesData">{!! json_encode($checkoutPayloadMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                </div>
            </form>

            <!-- Full-Width Payment History Table (AGENTS.md Rule 9) -->
            <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-center justify-between gap-3">
                    <h3 class="text-sm font-black text-themeGreen dark:text-themeGreen uppercase tracking-wider flex items-center">
                        <svg class="w-5 h-5 mr-2 text-themeGreen flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                        Payment History
                    </h3>
                    <span id="paymentHistoryCountLabel" class="text-xs font-mono font-bold text-gray-400 dark:text-gray-500 whitespace-nowrap">{{ $paymentHistory->count() }} receipt(s)</span>
                </div>

                <div class="px-6 pb-4 pt-1">
                    <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                        <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                            <thead>
                                <tr class="!bg-transparent">
                                    <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Paid Items</th>
                                    <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Date &amp; Method</th>
                                    <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Total Paid</th>
                                    <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($paymentHistory as $receiptNo => $payments)
                                @php
                                    $activeGroupPayments = $payments->filter(fn ($pay) => !$pay->isReversed());
                                    $reversedGroupPayments = $payments->filter(fn ($pay) => $pay->isReversed());
                                    $totalPaid = '0.00';
                                    $sessionTotalsMap = [];
                                    foreach ($activeGroupPayments as $activePay) {
                                        $totalPaid = \App\Helpers\NumberToWords::add($totalPaid, $activePay->paid_amount);
                                        $pSid = (string) ($activePay->resolved_session_year_id ?? $activePay->invoice?->session_year_id ?? 0);
                                        $sessionTotalsMap[$pSid] = \App\Helpers\NumberToWords::add($sessionTotalsMap[$pSid] ?? '0.00', $activePay->paid_amount);
                                    }
                                    $sessionTotalsMap['all'] = $totalPaid;
                                    $receiptSessionIds = $payments->map(fn ($p) => (string) ($p->resolved_session_year_id ?? $p->invoice?->session_year_id ?? 0))->unique()->values()->all();
                                    $receiptSessionNames = $payments->map(fn ($p) => (string) ($p->resolved_session_name ?? ''))->filter()->unique()->values()->all();
                                    $totalReversed = '0.00';
                                    foreach ($reversedGroupPayments as $reversedPay) {
                                        $totalReversed = \App\Helpers\NumberToWords::add($totalReversed, $reversedPay->reversed_amount ?: $reversedPay->paid_amount);
                                    }
                                    $primaryPay = $activeGroupPayments->first() ?? $payments->first();
                                    $date = $primaryPay->payment_date;
                                    $method = $primaryPay->payment_method;
                                    $isGroupFullyReversed = $activeGroupPayments->isEmpty() && $reversedGroupPayments->isNotEmpty();
                                    $collectorSource = $activeGroupPayments->isNotEmpty() ? $activeGroupPayments : $payments;
                                    $receiptCollectorNames = $collectorSource
                                        ->sort(function ($a, $b): int {
                                            $dA = substr((string) ($a->payment_date ?? ''), 0, 10);
                                            $dB = substr((string) ($b->payment_date ?? ''), 0, 10);
                                            $c = strcmp($dB, $dA);
                                            return $c !== 0 ? $c : ((int) $b->id <=> (int) $a->id);
                                        })
                                        ->map(fn ($cp) => trim((string) ($cp->collector?->name ?? '')))
                                        ->filter()
                                        ->unique()
                                        ->values();
                                    $receiptCollectorLabel = $receiptCollectorNames->join(', ');
                                @endphp

                                <tr class="payment-history-row hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors"
                                    data-session-ids="{{ json_encode($receiptSessionIds) }}"
                                    data-session-totals="{{ json_encode($sessionTotalsMap) }}">
                                    <td class="py-0 px-0">
                                        <div class="space-y-1.5 mb-2">
                                            @foreach($payments as $p)
                                                @php
                                                    $isAdmItem = $p->invoice && $p->invoice->isAdmissionInvoice();
                                                    $itemPkgLabel = $isAdmItem ? ($p->invoice->admissionFeeStructure?->displayPackageLabel() ?? 'Admission Fee Package') : '';
                                                    $itemTitle = $isAdmItem
                                                        ? ($itemPkgLabel . ' — ' . ($p->invoice->admissionFeeStructure->structure_name ?? 'Admission Fee'))
                                                        : ($p->invoice->feeSetup->category->name ?? 'Fee Payment');
                                                    $isItemReversed = $p->isReversed();
                                                @endphp
                                                <div>
                                                    <div class="font-bold {{ $isItemReversed ? 'text-gray-400 dark:text-gray-500 line-through' : 'text-gray-900 dark:text-gray-100' }} text-sm flex flex-wrap items-center gap-1.5">
                                                        @if($isItemReversed)
                                                            <svg class="w-4 h-4 text-rose-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path></svg>
                                                        @else
                                                            <svg class="w-4 h-4 text-themeGreen flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                                        @endif
                                                        <span>{{ $itemTitle }}</span>
                                                        <span class="inline-flex items-center px-2 py-0.5 bg-sky-50/70 dark:bg-themeDark border border-sky-100 dark:border-white/[0.06] text-themeBlue text-[9px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">{{ $p->invoice->month_name ?? 'One Time' }}</span>
                                                        @if(!$isAdmItem && method_exists($p, 'fineAmountDecimal') && bccomp($p->fineAmountDecimal(), '0.00', 2) > 0)
                                                            <span class="inline-flex items-center px-2 py-0.5 bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-[9px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">
                                                                Incl. ৳{{ number_format((float) $p->fineAmountDecimal(), 2) }} Late Fine
                                                            </span>
                                                        @endif
                                                        @if($isItemReversed)
                                                            <span class="inline-flex items-center px-2 py-0.5 bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-600 dark:text-rose-400 text-[9px] font-black uppercase tracking-wider rounded-lg whitespace-nowrap">
                                                                Reversed{{ $p->reversal_reference ? ' · ' . $p->reversal_reference : '' }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                    @if($isAdmItem)
                                                        @php
                                                            $allocSelection = $p->prepared_alloc_selection ?? [
                                                                'allocations' => collect(),
                                                                'has_status_mismatch' => false,
                                                                'missing_expected_allocations' => false,
                                                                'used_provenance_fallback' => false,
                                                            ];
                                                            $displayHeadAllocs = $allocSelection['allocations'] ?? collect();
                                                        @endphp
                                                        @if($displayHeadAllocs->isNotEmpty())
                                                            <div class="mt-1 pl-5 flex flex-wrap gap-1.5">
                                                                @foreach($displayHeadAllocs as $headAlloc)
                                                                    <span class="px-2 py-0.5 text-[10px] font-semibold rounded-md border border-gray-100 dark:border-white/[0.06] bg-gray-50 dark:bg-themeDark whitespace-nowrap {{ $isItemReversed ? 'text-gray-400 line-through' : 'text-gray-600 dark:text-gray-300' }}">
                                                                        {{ $headAlloc->head_name_snapshot }}: ৳{{ \App\Helpers\NumberToWords::formatDecimal($headAlloc->allocated_paid_amount) }}
                                                                        @if($isItemReversed && !$headAlloc->isReversed())
                                                                            <span class="ml-0.5 text-[9px] font-black uppercase text-rose-500 no-underline inline-block">(Orig. Unsynced)</span>
                                                                        @endif
                                                                    </span>
                                                                @endforeach
                                                            </div>
                                                        @elseif($allocSelection['has_status_mismatch'] && !$isItemReversed)
                                                            <div class="mt-1 pl-5 text-[10px] font-semibold text-amber-600 dark:text-amber-400">
                                                                Active head allocation breakdown unavailable (no Active head allocations matched).
                                                            </div>
                                                        @elseif($isItemReversed && $allocSelection['missing_expected_allocations'])
                                                            <div class="mt-1 pl-5 text-[10px] font-semibold text-gray-400 italic">
                                                                Reversed head allocation details missing from ledger.
                                                            </div>
                                                        @endif
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                        <span class="text-[10px] text-gray-500 dark:text-gray-400 font-mono bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-white/[0.06] inline-block px-2 py-0.5 rounded-lg whitespace-nowrap">{{ $receiptNo }}</span>
                                    </td>

                                    <td class="py-0 px-0 whitespace-nowrap">
                                        <div class="font-bold text-gray-900 dark:text-white text-sm whitespace-nowrap">{{ $date ? date('d M, Y', strtotime((string) $date)) : 'N/A' }}</div>
                                        @if($isGroupFullyReversed)
                                            <div class="text-[10px] text-rose-600 dark:text-rose-400 font-black uppercase tracking-wider mt-0.5 whitespace-nowrap">Void / Reversed</div>
                                        @else
                                            <div class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-0.5 whitespace-nowrap">Via {{ $method }}</div>
                                        @endif
                                        @if($receiptCollectorLabel !== '')
                                            <div class="text-[10px] text-gray-500 dark:text-gray-400 font-semibold mt-0.5 whitespace-nowrap">By {{ $receiptCollectorLabel }}</div>
                                        @endif
                                    </td>

                                    <td class="py-0 px-0 text-right whitespace-nowrap">
                                        <div class="font-black {{ $isGroupFullyReversed ? 'text-rose-600 dark:text-rose-400' : 'text-themeGreen dark:text-themeGreen' }} text-base font-mono tabular-nums whitespace-nowrap">
                                            ৳ <span class="receipt-amount-display">{{ \App\Helpers\NumberToWords::formatDecimal($totalPaid) }}</span>
                                        </div>
                                        @if($reversedGroupPayments->isNotEmpty())
                                            <div class="text-[10px] font-bold text-rose-500 line-through mt-0.5 whitespace-nowrap">
                                                Reversed: ৳{{ \App\Helpers\NumberToWords::formatDecimal($totalReversed) }}
                                            </div>
                                        @endif
                                    </td>

                                    <td class="py-0 px-0 text-right whitespace-nowrap">
                                        <a href="{{ route('fees.receipt.pos_print', $receiptNo) }}" target="_blank" class="h-8 px-3.5 bg-sky-50 hover:bg-themeBlue text-themeBlue hover:text-white border border-sky-200/70 dark:bg-themeBlue/10 dark:border-themeBlue/25 dark:hover:bg-themeBlue dark:hover:text-white text-[10px] font-black rounded-lg shadow-sm hover:-translate-y-0.5 transition-all uppercase tracking-widest inline-flex items-center justify-center gap-1.5 whitespace-nowrap active:scale-95">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.3"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                                            {{ $isGroupFullyReversed ? 'Void Receipt' : 'Receipt' }}
                                        </a>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="4" class="py-12 text-center text-gray-500 font-bold text-xs uppercase tracking-wider">
                                        No payment history available.
                                    </td>
                                </tr>
                                @endforelse
                                <tr id="paymentSessionEmptyRow" class="hidden">
                                    <td colspan="4" class="py-12 text-center text-gray-500 dark:text-gray-400 font-bold text-xs uppercase tracking-wider">
                                        No payment history for this session.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            </div> <!-- /#studentLedgerSessionRoot -->
        </div>
        @else
            @php
                $isSearchLookup = (bool) ($hasSearchQuery ?? false);
                $stdFeeCols = $standardFeeColumns ?? collect();
                $stdFeeRows = $standardFeeRows ?? collect();
                $stdScopeLabel = $standardFeeScopeLabel ?? '';
            @endphp

            @if($isSearchLookup)
                <!-- Search Results Directory (Only shown when partial search matches multiple students, AGENTS.md Rule 9) -->
                <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden relative">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap justify-between items-center gap-3">
                        <h3 class="text-sm font-black text-themeBlue uppercase tracking-wider flex items-center">
                            <svg class="w-5 h-5 mr-2 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            Matching Students
                        </h3>
                        <div class="text-xs font-bold text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-themeDark px-3.5 py-1.5 rounded-xl border border-gray-100 dark:border-white/[0.08] whitespace-nowrap">
                            Matched: <span class="text-themeBlue font-black font-mono">{{ method_exists($dueStudents, 'total') ? $dueStudents->total() : $dueStudents->count() }}</span>
                        </div>
                    </div>

                    <div class="px-6 pb-4 pt-1">
                        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                            <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                                <thead>
                                    <tr class="!bg-transparent">
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Student ID</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Student Name</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Class / Section &amp; Roll</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Outstanding Due</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-right whitespace-nowrap">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($dueStudents as $ds)
                                    @php $dsDue = (float) ($ds->total_due ?? 0); @endphp
                                    <tr class="transition-colors">
                                        <td class="py-0 px-0 whitespace-nowrap">
                                            <span class="font-mono font-black text-themeBlue text-xs uppercase">{{ $ds->student_identity }}</span>
                                        </td>
                                        <td class="py-0 px-0 whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <span class="font-bold text-gray-900 dark:text-gray-100 text-sm">{{ $ds->student_name }}</span>
                                                @if(($ds->status ?? 'Active') === 'Inactive')
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400 border border-rose-200 dark:border-rose-500/20">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Inactive
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-0 px-0 whitespace-nowrap">
                                            <span class="font-bold text-gray-700 dark:text-gray-300 text-xs">{{ $ds->schoolClass->class_name ?? 'N/A' }}</span>
                                            @if($ds->section)
                                                <span class="text-xs text-gray-400"> - {{ $ds->section->section_name }}</span>
                                            @endif
                                            @if($ds->roll_number)
                                                <span class="text-gray-400 mx-1">&bull;</span>
                                                <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400">Roll: {{ $ds->roll_number }}</span>
                                            @endif
                                        </td>
                                        <td class="py-0 px-0 text-right whitespace-nowrap">
                                            <span class="font-mono font-black text-sm {{ $dsDue > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-themeGreen dark:text-emerald-400' }}">
                                                ৳ {{ number_format($dsDue, 2) }}
                                            </span>
                                        </td>
                                        <td class="py-0 px-0 text-right whitespace-nowrap">
                                            <a href="{{ route('fees.collection.index', ['mode' => 'single', 'student_identity' => $ds->student_identity]) }}" class="h-8 px-3.5 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-[10px] font-black rounded-lg shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all uppercase tracking-widest inline-flex items-center justify-center active:scale-95 whitespace-nowrap">Open Ledger</a>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="py-10 text-center text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                                                No students found matching your search query.
                                            </div>
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if(method_exists($dueStudents, 'hasPages') && $dueStudents->hasPages())
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/40 dark:bg-themeDark/25">
                        {{ $dueStudents->onEachSide(1)->links('partials.pagination') }}
                    </div>
                    @endif
                </div>
            @else
                <!-- Class-wise Standard Fee Schedule Reference Table (Full-Width, AGENTS.md Rule 9) -->
                <div class="w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden relative">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex flex-wrap justify-between items-center gap-3">
                        <div class="flex items-center gap-2.5">
                            <svg class="w-5 h-5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                            </svg>
                            <div>
                                <h3 class="text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider">
                                    Class-wise Standard Fee Schedule
                                </h3>
                                <p class="text-[11px] font-medium text-gray-400 dark:text-gray-500 mt-0.5">
                                    Standard configured fee amounts by academic class (Play to Ten)
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if($stdScopeLabel)
                            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-sky-50 dark:bg-themeBlue/15 border border-sky-200/70 dark:border-themeBlue/30 text-[11px] font-black text-themeBlue dark:text-blue-300 whitespace-nowrap">
                                {{ $stdScopeLabel }}
                            </span>
                            @endif
                            <span class="inline-flex items-center px-3 py-1.5 rounded-xl bg-gray-50 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] text-[11px] font-bold text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                Classes: <strong class="font-mono font-black text-gray-900 dark:text-white ml-1">{{ $stdFeeRows->count() }}</strong>
                            </span>
                        </div>
                    </div>

                    <div class="px-6 pb-4 pt-1">
                        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                            <table class="w-full text-left border-collapse table tabular-nums [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-0.5 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-0.5 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                                <thead>
                                    <tr class="!bg-transparent">
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] text-center w-12 whitespace-nowrap">#</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Class</th>
                                        @foreach($stdFeeCols as $col)
                                            <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black uppercase tracking-[0.18em] text-right whitespace-nowrap {{ $col['type'] === 'admission' ? 'text-themeGreen' : ($col['type'] === 'monthly' ? 'text-themeBlue' : 'text-gray-400 dark:text-gray-500') }}">
                                                {{ $col['label'] }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($stdFeeRows as $idx => $row)
                                    <tr class="transition-colors">
                                        <td class="py-0 px-0 text-center whitespace-nowrap">
                                            <span class="font-mono font-black text-xs text-gray-400 dark:text-gray-500">{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                        </td>
                                        <td class="py-0 px-0 whitespace-nowrap">
                                            <span class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ $row['class_name'] }}</span>
                                        </td>
                                        @foreach($stdFeeCols as $col)
                                            @php $cellVal = $row['cells'][$col['key']] ?? null; @endphp
                                            <td class="py-0 px-0 text-right whitespace-nowrap">
                                                @if($col['type'] === 'admission')
                                                    @if(is_array($cellVal))
                                                        <div class="inline-flex items-center justify-end gap-1.5">
                                                            @if(!empty($cellVal['includes_tuition']))
                                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-md bg-sky-50 dark:bg-themeBlue/15 border border-sky-200/60 dark:border-themeBlue/25 text-[9px] font-black uppercase tracking-wider text-themeBlue dark:text-blue-300" title="Includes January Monthly Tuition">Incl. Jan</span>
                                                            @endif
                                                            <span class="font-mono font-black text-sm text-themeGreen dark:text-emerald-400">{{ $cellVal['amount'] }}</span>
                                                        </div>
                                                    @else
                                                        <span class="font-mono text-xs text-gray-300 dark:text-gray-600">—</span>
                                                    @endif
                                                @else
                                                    @if($cellVal !== null)
                                                        <span class="font-mono text-sm {{ $col['type'] === 'monthly' ? 'font-black text-themeBlue dark:text-blue-400' : 'font-bold text-gray-800 dark:text-gray-200' }}">{{ $cellVal }}</span>
                                                    @else
                                                        <span class="font-mono text-xs text-gray-300 dark:text-gray-600">—</span>
                                                    @endif
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="{{ 2 + $stdFeeCols->count() }}">
                                            <div class="py-10 text-center text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                                                No active standard fee setup configured for the selected scope.
                                            </div>
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        @endif
    @endif

    <!-- Bulk Mode View -->
    @if(request('mode') === 'bulk')
        <!-- Filters Card -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300 mb-8" x-data="bulkCollectionSetup()">
            <form action="{{ route('fees.collection.index') }}" method="GET" @submit="window.dispatchEvent(new CustomEvent('trigger-loader'))">
                <input type="hidden" name="mode" value="bulk">
                <input type="hidden" name="branch_id" :value="form.branch_id">
                <input type="hidden" name="session_year_id" :value="form.session_year_id">
                <input type="hidden" name="class_id" :value="form.class_id">
                <input type="hidden" name="section_id" :value="form.section_id">
                <input type="hidden" name="fee_category_id" :value="form.fee_category_id">
                <input type="hidden" name="fee_month" :value="form.fee_month">

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                    <!-- Branch Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'branch') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Select Branch *</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'branch' ? null : 'branch'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="branchText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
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

                    <!-- Session Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'session') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Academic Session *</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'session' ? null : 'session'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="sessionText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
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

                    <!-- Class Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'class') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Select Class *</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'class' ? null : 'class'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="classText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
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
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                    <!-- Section Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'section') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Select Section (Optional)</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'section' ? null : 'section'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="sectionText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'section'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            @foreach($sections as $sec)
                                <button type="button" @click="selectSection('{{ $sec->id }}', '{{ $sec->section_name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.section_id == '{{ $sec->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>{{ $sec->section_name }}</span>
                                    <template x-if="form.section_id == '{{ $sec->id }}'">
                                        <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </template>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <!-- Fee Category Dropdown -->
                    <div class="relative" @click.away="if(activeDropdown === 'category') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Fee Category *</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'category' ? null : 'category'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="categoryText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'category'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            @foreach($categories as $cat)
                                <button type="button" @click="selectCategory('{{ $cat->id }}', '{{ $cat->name }}')" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.fee_category_id == '{{ $cat->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>{{ $cat->name }}</span>
                                    <template x-if="form.fee_category_id == '{{ $cat->id }}'">
                                        <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </template>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <!-- Month Dropdown (Optional) -->
                    <div class="relative" @click.away="if(activeDropdown === 'month') activeDropdown = null">
                        <label class="block text-[10px] font-black text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-1.5 ml-1">Select Month (Optional)</label>
                        <button type="button" @click="activeDropdown = activeDropdown === 'month' ? null : 'month'" class="w-full h-11 px-3 bg-gray-50/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="monthText"></span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="activeDropdown === 'month'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <button type="button" @click="selectMonth('', 'Choose Month')" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors text-gray-700 dark:text-gray-200 font-bold">
                                <span>Choose Month</span>
                            </button>
                            @foreach(['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as $month)
                                <button type="button" @click="selectMonth('{{ $month }}', '{{ $month }}')" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.fee_month == '{{ $month }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>{{ $month }}</span>
                                    <template x-if="form.fee_month == '{{ $month }}'">
                                        <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </template>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3">
                    <a href="{{ route('fees.collection.index', ['mode' => 'bulk']) }}" class="h-11 px-6 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy hover:bg-gray-50 dark:hover:bg-themeDark/45 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-[0.15em] flex items-center justify-center transition-all shadow-sm hover:shadow-md hover:-translate-y-0.5 active:scale-95 whitespace-nowrap" @click="window.dispatchEvent(new CustomEvent('trigger-loader'))">
                        Reset Filters
                    </a>
                    <button type="submit" class="h-11 px-8 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-[0.15em] text-xs active:scale-95 flex items-center justify-center min-w-[200px]">
                        Load Invoices
                    </button>
                </div>
            </form>
        </div>

        @if(request()->filled(['branch_id', 'session_year_id', 'class_id', 'fee_category_id']))
            <form action="{{ route('fees.collection.bulk_students_store') }}" method="POST" id="bulkStudentsPaymentForm"
                  @submit.prevent="submitBulkStudents($el)"
                  x-data="{
                      selectedInvoices: [],
                      payingAmounts: {},
                      dueAmounts: {},
                      totalOutstanding: 0,
                      totalPaying: 0,
                      paymentMethod: 'Cash',
                      paymentMethods: ['Cash', 'bKash', 'Nagad', 'Bank', 'Rocket'],
                      methodOpen: false,
                      paymentDate: '{{ \Carbon\Carbon::now('Asia/Dhaka')->toDateString() }}',
                      transactionId: '',
                      note: '',
                      idempotencyKey: '',
                      isSubmitting: false,

                      init() {
                          this.idempotencyKey = window.generateFeeIdempotencyKey('bulk-stu');
                          @foreach($bulkInvoices as $inv)
                              this.dueAmounts['{{ $inv->id }}'] = {{ $inv->due_amount }};
                              this.payingAmounts['{{ $inv->id }}'] = {{ $inv->due_amount }};
                              this.selectedInvoices.push('{{ $inv->id }}');
                          @endforeach
                          this.recalculate();
                      },

                      toggleInvoice(id) {
                          const idx = this.selectedInvoices.indexOf(id);
                          if (idx > -1) {
                              this.selectedInvoices.splice(idx, 1);
                          } else {
                              this.selectedInvoices.push(id);
                          }
                          this.recalculate();
                      },

                      isAllSelected() {
                          return this.selectedInvoices.length > 0 && this.selectedInvoices.length === {{ $bulkInvoices->count() }};
                      },

                      toggleAll() {
                          if (this.isAllSelected()) {
                              this.selectedInvoices = [];
                          } else {
                              this.selectedInvoices = [];
                              @foreach($bulkInvoices as $inv)
                                  this.selectedInvoices.push('{{ $inv->id }}');
                              @endforeach
                          }
                          this.recalculate();
                      },

                      recalculate() {
                          let outSum = 0;
                          let paySum = 0;
                          this.selectedInvoices.forEach(id => {
                              outSum += parseFloat(this.dueAmounts[id] || 0);
                              paySum += parseFloat(this.payingAmounts[id] || 0);
                          });
                          this.totalOutstanding = outSum;
                          this.totalPaying = paySum;
                      },

                      async submitBulkStudents(formEl) {
                          if (this.isSubmitting) return;
                          if (this.selectedInvoices.length === 0) {
                              await showAlert('Please select at least one student invoice to collect.', 'Validation Error');
                              return;
                          }
                          if (this.totalPaying <= 0) {
                              await showAlert('Total paying amount must be greater than zero.', 'Validation Error');
                              return;
                          }
                          if (!this.idempotencyKey) {
                              this.idempotencyKey = window.generateFeeIdempotencyKey('bulk-stu');
                          }
                          const msg = `Record ৳${this.totalPaying.toFixed(2)} across ${this.selectedInvoices.length} student invoice(s) via ${this.paymentMethod} on ${this.paymentDate}?`;
                          if (await showConfirm('Confirm Bulk Collection', msg)) {
                              this.isSubmitting = true;
                              window.dispatchEvent(new CustomEvent('trigger-loader'));
                              formEl.submit();
                          }
                      }
                  }">
                @csrf
                <input type="hidden" name="branch_id" value="{{ request('branch_id') }}">
                <input type="hidden" name="session_year_id" value="{{ request('session_year_id') }}">
                <input type="hidden" name="class_id" value="{{ request('class_id') }}">
                <input type="hidden" name="section_id" value="{{ request('section_id') }}">
                <input type="hidden" name="fee_category_id" value="{{ request('fee_category_id') }}">
                <input type="hidden" name="fee_month" value="{{ request('fee_month') }}">
                <input type="hidden" name="payment_method" :value="paymentMethod">
                <input type="hidden" name="payment_date" :value="paymentDate">
                <input type="hidden" name="idempotency_key" :value="idempotencyKey">

                <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden relative mb-6">
                    <div class="p-6 border-b border-gray-100 dark:border-white/[0.05] flex justify-between items-center">
                        <h3 class="text-sm font-black text-themeBlue uppercase tracking-wider flex items-center">
                            <svg class="w-5 h-5 mr-2 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                            Outstanding Invoices
                        </h3>
                        <div class="text-xs font-bold text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-themeDark px-4 py-2 rounded-xl border border-gray-100 dark:border-gray-800">
                            Found: <span class="text-themeBlue font-black">{{ $bulkInvoices->count() }}</span> Invoice(s)
                        </div>
                    </div>

                    <div class="px-6 pb-4 pt-1">
                        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 !rounded-none overflow-x-auto">
                            <table class="w-full text-left border-collapse table [&>thead>tr]:!bg-transparent [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2.5 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-1 [&>thead>tr>th:last-child]:!pr-0.5 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr]:!bg-transparent [&>tbody>tr>td]:!py-3 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-1 [&>tbody>tr>td:last-child]:!pr-0.5 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06] [&>tbody>tr:last-child>td]:!border-b-0 [&>tbody>tr:hover>td]:!bg-gray-50/60 dark:[&>tbody>tr:hover>td]:!bg-themeDark/35">
                                <thead>
                                    <tr class="!bg-transparent">
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-center w-10">
                                            <input type="checkbox" :checked="isAllSelected()" @click="toggleAll()" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 accent-themeBlue focus:ring-themeBlue cursor-pointer">
                                        </th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Student Details</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.18em] whitespace-nowrap">Invoice No</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-red-500 dark:text-red-400 uppercase tracking-[0.18em] text-right whitespace-nowrap">Due Amt</th>
                                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-themeGreen dark:text-themeGreen uppercase tracking-[0.18em] text-right w-44 whitespace-nowrap">Paying Amt (৳)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($bulkInvoices as $inv)
                                    <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors">
                                        <td class="py-0 px-0 text-center">
                                            <input type="checkbox" name="invoice_ids[]" value="{{ $inv->id }}" :checked="selectedInvoices.includes('{{ $inv->id }}')" @click="toggleInvoice('{{ $inv->id }}')" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 accent-themeBlue focus:ring-themeBlue cursor-pointer">
                                        </td>
                                        <td class="py-0 px-0 whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <span class="font-bold text-gray-900 dark:text-gray-100 text-sm">{{ $inv->student->student_name }}</span>
                                                @if(($inv->student->status ?? 'Active') === 'Inactive')
                                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-black uppercase tracking-wider bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400 border border-rose-200 dark:border-rose-500/20">
                                                        <span class="w-1 h-1 rounded-full bg-rose-500"></span> Inactive
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="text-[10px] text-themeBlue font-mono font-black mt-0.5">{{ $inv->student->student_identity }}</div>
                                        </td>
                                        <td class="py-0 px-0 text-sm font-semibold text-gray-600 dark:text-gray-400 whitespace-nowrap">
                                            <div class="font-mono text-xs">{{ $inv->invoice_no }}</div>
                                            <div class="text-[10px] text-themeBlue font-black mt-0.5 uppercase">{{ $inv->month_name }}</div>
                                        </td>
                                        <td class="py-0 px-0 text-right font-black text-red-600 dark:text-red-400 text-sm font-mono whitespace-nowrap">৳ {{ number_format($inv->due_amount, 2) }}</td>
                                        <td class="py-0 px-0 text-right whitespace-nowrap">
                                            <input type="number" step="0.01" min="0" max="{{ $inv->due_amount }}" name="paying_amounts[{{ $inv->id }}]" x-model.number="payingAmounts['{{ $inv->id }}']" @input="recalculate()" class="w-full h-9 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-bold font-mono text-themeGreen dark:text-themeGreen px-3 text-right">
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="5" class="py-12 text-center text-themeGreen dark:text-themeGreen font-black text-sm uppercase tracking-wider">
                                            <svg class="w-12 h-12 mx-auto mb-3 text-themeGreen opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                            No outstanding invoices found matching these filters.
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                @if($bulkInvoices->count() > 0)
                <!-- Shared Payment Metadata Card -->
                <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-5 sm:p-6 shadow-sm mb-6 no-print">
                    <h4 class="text-xs font-black text-gray-800 dark:text-white uppercase tracking-widest mb-4 flex items-center gap-2">
                        <svg class="w-4 h-4 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z"/></svg>
                        Shared Payment Details
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Payment Method (Rule 7 Custom Alpine Dropdown) -->
                        <div>
                            <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Payment Method <span class="text-red-500">*</span></label>
                            <div class="relative w-full" @click.away="methodOpen = false">
                                <button type="button" @click="methodOpen = !methodOpen" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                    <span class="truncate" x-text="paymentMethod"></span>
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="methodOpen" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                                    <template x-for="opt in paymentMethods" :key="'blk-m-' + opt">
                                        <button type="button" @click="paymentMethod = opt; methodOpen = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="paymentMethod === opt ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                            <span x-text="opt"></span>
                                            <svg x-show="paymentMethod === opt" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Date (Rule 10 Custom Alpine Date Picker) -->
                        <div>
                            <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Payment Date <span class="text-red-500">*</span></label>
                            <div class="relative" x-data="datePicker(paymentDate)" @click.away="show = false" @date-selected="if($event.detail) paymentDate = $event.detail">
                                <button type="button" @click="show = !show" class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all">
                                    <span x-text="paymentDate || 'Select Date'" class="truncate font-mono"></span>
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                </button>
                                <div x-show="show" x-cloak class="absolute z-50 right-0 sm:left-0 mt-1.5 w-72 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-4">
                                    <div class="flex items-center justify-between gap-2 mb-3">
                                        <div class="relative" @click.away="mOpen = false">
                                            <button type="button" @click="mOpen = !mOpen" class="px-2.5 py-1.5 rounded-lg bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-xs font-black text-gray-800 dark:text-gray-200 flex items-center gap-1">
                                                <span x-text="months[month]"></span>
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                            <div x-show="mOpen" x-cloak class="absolute z-50 left-0 mt-1 w-36 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-xl py-1 max-h-48 overflow-y-auto">
                                                <template x-for="(mName, mIdx) in months" :key="'blk-mo-' + mIdx">
                                                    <button type="button" @click="month = mIdx; mOpen = false; calculateDays()" class="w-full flex items-center justify-between px-3 py-1.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45" :class="month === mIdx ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                                        <span x-text="mName"></span>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                        <input type="number" x-model.number="year" @input="calculateDays()" class="w-20 h-8 px-2 text-center text-xs font-black rounded-lg border border-gray-200 dark:border-white/[0.08] bg-gray-50 dark:bg-themeDark text-gray-800 dark:text-gray-200 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                    </div>
                                    <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-black text-gray-400 uppercase mb-1">
                                        <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                                    </div>
                                    <div class="grid grid-cols-7 gap-1 text-center text-xs">
                                        <template x-for="(blank, bi) in blankDays" :key="'blk-b-' + bi"><div></div></template>
                                        <template x-for="day in daysInMonth" :key="'blk-d-' + day">
                                            <button type="button" @click="selectDay(day); $dispatch('date-selected', formatted)" class="h-8 w-8 rounded-lg font-bold transition-colors flex items-center justify-center" :class="isSelected(day) ? 'bg-themeBlue text-white font-black' : 'hover:bg-gray-100 dark:hover:bg-themeDark/50 text-gray-700 dark:text-gray-200'" x-text="day"></button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Transaction ID (Optional) -->
                        <div>
                            <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Transaction ID (Optional)</label>
                            <input type="text" name="transaction_id" x-model="transactionId" maxlength="100" class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-semibold text-gray-800 dark:text-gray-200 placeholder-gray-400 transition-all" placeholder="e.g. 8N2K9DJ3">
                        </div>

                        <!-- Collection Note (Optional) -->
                        <div>
                            <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Collection Note (Optional)</label>
                            <input type="text" name="note" x-model="note" maxlength="500" class="w-full h-11 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-semibold text-gray-800 dark:text-gray-200 placeholder-gray-400 transition-all" placeholder="Optional counter note">
                        </div>
                    </div>
                </div>

                <!-- Bulk Collection Summary Card (Bottom Sticky Floating Panel) -->
                <div class="sticky bottom-4 z-40 bg-white/95 dark:bg-themeNavy/95 backdrop-blur-md border border-gray-200 dark:border-white/[0.08] px-6 py-4 rounded-2xl text-gray-900 dark:text-white no-print shadow-[0_8px_30px_rgba(0,0,0,0.08)] flex flex-col md:flex-row md:items-center md:justify-between gap-4 animate-fade-in-up">
                    <!-- Left: Summary Stats -->
                    <div class="flex flex-wrap items-center gap-6 divide-x divide-gray-100 dark:divide-white/[0.08]">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-0.5">Selected Dues</span>
                            <span class="text-lg font-black font-mono text-red-600 dark:text-red-400">৳ <span x-text="totalOutstanding.toFixed(2)">0.00</span></span>
                        </div>
                        <div class="pl-6">
                            <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-0.5">Paying Amount</span>
                            <span class="text-lg font-black font-mono text-themeGreen dark:text-themeGreen">৳ <span x-text="totalPaying.toFixed(2)">0.00</span></span>
                        </div>
                        <div class="pl-6">
                            <span class="text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-gray-500 block mb-0.5">Selected Count</span>
                            <span class="text-sm font-black text-gray-800 dark:text-white"><span x-text="selectedInvoices.length">0</span> Student(s)</span>
                        </div>
                    </div>

                    <!-- Right: Submit Button with Double-Submit Lock -->
                    <div class="flex items-center gap-3">
                        <span class="hidden sm:inline-flex items-center px-3 py-1.5 rounded-xl bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-[10px] font-black uppercase tracking-wider text-gray-600 dark:text-gray-300" x-text="paymentMethod + ' · ' + paymentDate"></span>
                        <button type="submit" :disabled="isSubmitting || selectedInvoices.length === 0 || totalPaying <= 0" class="w-full sm:w-auto bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black h-10 px-8 rounded-xl shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all uppercase tracking-[0.15em] text-xs active:scale-95 whitespace-nowrap flex items-center justify-center gap-2 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer">
                            <svg x-show="isSubmitting" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span x-text="isSubmitting ? 'Collecting...' : 'Collect Fees'">Collect Fees</span>
                        </button>
                    </div>
                </div>
                @endif
            </form>
        @endif
    @endif
    </div>

    <!-- Skeleton Loading Block (Shown when loading) -->
    <div x-show="loading" x-cloak class="space-y-6">
        <!-- Skeleton Card 1 (Summary/Search State) -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm animate-pulse">
            <div class="h-4 w-1/4 bg-gray-200 dark:bg-gray-700/60 rounded-md mb-4"></div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
                <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
                <div class="h-10 bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div>
            </div>
        </div>
        <!-- Skeleton Card 2 (Table/Invoices State) -->
        <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl shadow-sm overflow-hidden animate-pulse">
            <div class="p-6 border-b border-gray-100 dark:border-white/[0.05]">
                <div class="h-5 w-40 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
            </div>
            <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0">
                <table class="w-full text-left border-collapse table">
                    <thead>
                        <tr class="!bg-transparent">
                            <th class="w-16 border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4"><div class="h-3 w-8 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></th>
                            <th class="border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4"><div class="h-3 w-32 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></th>
                            <th class="border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4"><div class="h-3 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></th>
                            <th class="border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-right"><div class="h-3 w-20 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></th>
                            <th class="border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-right"><div class="h-3 w-24 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(range(1, 5) as $i)
                        <tr>
                            <td class="py-4 px-4"><div class="h-4 w-6 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                            <td class="py-4 px-4">
                                <div class="h-4 w-48 bg-gray-200 dark:bg-gray-700/60 rounded-md mb-2"></div>
                                <div class="h-3 w-24 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                            </td>
                            <td class="py-4 px-4"><div class="h-4 w-12 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                            <td class="py-4 px-4 text-right"><div class="h-4 w-16 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                            <td class="py-4 px-4 text-right"><div class="h-5 w-24 bg-gray-200 dark:bg-gray-700/60 rounded-md ml-auto"></div></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Unified Fee Collection Modal (Single, Admission/Session Package & Mixed Multi-Select Checkout) -->
<div id="unifiedCollectionModal"
     x-data="unifiedCollectionModalComponent()"
     x-show="isOpen"
     x-cloak
     @open-unified-collection-modal.window="open($event.detail)"
     @keydown.escape.window="if (isOpen && !isSubmitting) handleClose()"
     class="fixed inset-0 z-[9999] flex items-center justify-center bg-themeDark/50 backdrop-blur-md p-2 sm:p-4">
    <div class="bg-white dark:bg-themeNavy w-full max-w-4xl max-h-[94vh] flex flex-col rounded-3xl shadow-2xl border border-gray-100 dark:border-white/[0.08] overflow-hidden" @click.away="if (!isSubmitting) handleClose()">
        <!-- Modal Header -->
        <div class="px-5 sm:px-6 py-3.5 border-b border-gray-100 dark:border-white/[0.06] flex items-center justify-between gap-4 flex-shrink-0 bg-gray-50/60 dark:bg-themeDark/40">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-black text-gray-900 dark:text-white uppercase tracking-wider" x-text="modalTitle"></h3>
                    <span x-show="completedResult === null && items.length > 1"
                          x-cloak
                          class="inline-flex items-center px-2 py-0.5 rounded-lg bg-themeBlue/10 text-themeBlue border border-themeBlue/20 text-[10px] font-black uppercase tracking-wider font-mono"
                          x-text="items.length + ' Invoices'"></span>
                    <span x-show="completedResult === null && hasAnyPartialInstallment"
                          x-cloak
                          class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-amber-100 dark:bg-amber-500/20 border border-amber-300/70 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 text-[10px] font-black uppercase tracking-wider">
                        Partial Installment
                    </span>
                </div>
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-0.5 truncate" x-text="modalSubtitle"></p>
            </div>
            <button type="button" @click="if (!isSubmitting) handleClose()" class="w-8 h-8 rounded-xl flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-gray-100 dark:hover:bg-themeDark transition-colors flex-shrink-0 cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <!-- Post-Payment Success State -->
        <div x-show="completedResult !== null" x-cloak class="p-6 sm:p-8 text-center space-y-5 overflow-y-auto">
            <div class="w-16 h-16 mx-auto rounded-3xl bg-emerald-50 dark:bg-themeGreen/15 border border-emerald-200 dark:border-themeGreen/30 flex items-center justify-center text-themeGreen">
                <svg class="w-9 h-9" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
            <div class="space-y-1.5">
                <h4 class="text-lg font-black text-gray-900 dark:text-white tracking-tight"
                    x-text="completedResult && completedResult.receipt_no ? 'Payment Recorded Successfully' : 'Discount Applied Successfully'"></h4>
                <p class="text-sm font-semibold text-gray-600 dark:text-gray-300 max-w-lg mx-auto"
                   x-text="completedResult ? completedResult.message : ''"></p>
            </div>
            <div x-show="completedResult && completedResult.receipt_no" class="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-sky-50 dark:bg-themeBlue/15 border border-themeBlue/20">
                <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Receipt No:</span>
                <span class="text-sm font-mono font-black text-themeBlue" x-text="completedResult ? completedResult.receipt_no : ''"></span>
            </div>
            <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
                <a x-show="completedResult && completedResult.receipt_url"
                   :href="completedResult ? completedResult.receipt_url : '#'"
                   target="_blank"
                   class="w-full sm:w-auto h-11 px-7 bg-themeBlue hover:bg-sky-600 text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Receipt</span>
                </a>
                <button type="button"
                        @click="refreshAfterSuccess()"
                        class="w-full sm:w-auto h-11 px-7 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center justify-center cursor-pointer">
                    Done &amp; Refresh
                </button>
            </div>
        </div>

        <!-- Unified Checkout Form -->
        <form x-show="completedResult === null" @submit.prevent="submit()" class="flex-1 flex flex-col min-h-0 text-gray-900 dark:text-white">
            <!-- Scrollable Per-Row Cards -->
            <div class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-3.5">
                <!-- Inline Error Banner (Zero native alert) -->
                <div x-show="errorMessage" x-cloak class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50/90 dark:bg-rose-950/30 px-4 py-3 text-rose-700 dark:text-rose-300 space-y-1">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-2.5 text-xs font-bold">
                            <svg class="w-4 h-4 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                            <span x-text="errorMessage"></span>
                        </div>
                        <button type="button" @click="errorMessage = ''; fieldErrors = []" class="text-rose-400 hover:text-rose-600 flex-shrink-0 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <ul x-show="fieldErrors.length > 0" class="list-disc pl-8 text-[11px] font-semibold space-y-0.5">
                        <template x-for="(fe, fi) in fieldErrors" :key="'fe-' + fi">
                            <li x-text="fe"></li>
                        </template>
                    </ul>
                </div>

                <!-- Invoice Cards -->
                <template x-for="(item, idx) in items" :key="'ucm-item-' + item.invoice_id">
                    <div class="rounded-2xl border border-gray-200/80 dark:border-white/[0.08] bg-gray-50/40 dark:bg-themeDark/35 overflow-hidden">
                        <!-- Row Card Header -->
                        <div class="px-4 py-3 flex flex-wrap items-center justify-between gap-2 bg-white/80 dark:bg-themeNavy/70 border-b border-gray-100 dark:border-white/[0.06]">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-gray-900 dark:text-white" x-text="item.is_admission ? item.structure_name : item.fee_title"></span>
                                    <span x-show="!item.is_admission && item.month_name" class="px-2 py-0.5 rounded-lg bg-sky-50 dark:bg-themeBlue/15 border border-sky-100 dark:border-themeBlue/25 text-themeBlue text-[9px] font-black uppercase tracking-wider" x-text="item.month_name"></span>
                                    <span x-show="item.is_admission" class="px-2 py-0.5 rounded-lg border text-[9px] font-black uppercase tracking-wider" :class="item.structure_type === 'promoted' ? 'bg-emerald-50 dark:bg-themeGreen/15 border-emerald-200 dark:border-themeGreen/30 text-themeGreen' : 'bg-indigo-50 dark:bg-themeBlue/15 border-indigo-100 dark:border-themeBlue/30 text-themeBlue'" x-text="item.structure_type === 'promoted' ? 'Session Fee' : 'Admission'"></span>
                                    <span x-show="item.session_name" class="px-1.5 py-0.5 rounded-md bg-gray-100 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-[9px] font-mono font-black text-gray-600 dark:text-gray-300" x-text="item.session_name"></span>
                                    <span x-show="!item.is_admission && toPaisa(item.fine_amount) > 0" class="px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-[9px] font-black uppercase tracking-wider font-mono" x-text="'+৳' + formatMoney(toPaisa(item.fine_amount)) + ' Fine'"></span>
                                </div>
                                <div class="text-[11px] font-mono font-bold text-gray-500 dark:text-gray-400 mt-0.5" x-text="item.invoice_no"></div>
                            </div>
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <span x-show="item.is_admission && items.length > 1" class="hidden sm:inline-flex items-center px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-themeDark text-[10px] font-mono font-black text-themeGreen" x-text="'Pay ৳' + formatMoney(rowPayingPaisa(item))"></span>
                                <button type="button"
                                        x-show="item.is_admission && items.length > 1"
                                        @click="item.expanded = !item.expanded"
                                        class="h-8 px-2.5 rounded-lg border border-gray-200 dark:border-white/[0.08] bg-white dark:bg-themeDark text-[10px] font-black uppercase tracking-wider text-themeBlue hover:bg-themeBlue/10 transition-colors cursor-pointer"
                                        x-text="item.expanded ? 'Hide Heads' : 'Manage Heads'"></button>
                                <button type="button"
                                        x-show="items.length > 1"
                                        @click="removeItem(item.invoice_id)"
                                        title="Remove from checkout"
                                        class="h-8 w-8 rounded-lg border border-gray-200 dark:border-white/[0.08] text-gray-400 hover:text-rose-500 hover:border-rose-300 flex items-center justify-center transition-colors cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>

                        <!-- CASE A: Regular / Legacy Invoice Row -->
                        <div x-show="!item.is_admission" class="p-4 space-y-3">
                            <!-- Read-only Accounting Chips -->
                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                                <div class="rounded-xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] px-3 py-1.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Gross</div>
                                    <div class="text-xs font-mono font-bold text-gray-700 dark:text-gray-200" x-text="'৳' + formatMoney(toPaisa(item.gross_amount))"></div>
                                </div>
                                <div class="rounded-xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] px-3 py-1.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Prev. Disc</div>
                                    <div class="text-xs font-mono font-bold text-amber-600 dark:text-amber-400" x-text="'৳' + formatMoney(toPaisa(item.prev_discount_amount))"></div>
                                </div>
                                <div class="rounded-xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] px-3 py-1.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Fine</div>
                                    <div class="text-xs font-mono font-bold text-gray-700 dark:text-gray-200" x-text="'৳' + formatMoney(toPaisa(item.fine_amount))"></div>
                                </div>
                                <div class="rounded-xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] px-3 py-1.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Prev. Paid</div>
                                    <div class="text-xs font-mono font-bold text-themeGreen" x-text="'৳' + formatMoney(toPaisa(item.prev_paid_amount))"></div>
                                </div>
                                <div class="rounded-xl bg-rose-50/70 dark:bg-rose-500/10 border border-rose-200/70 dark:border-rose-500/25 px-3 py-1.5 col-span-2 sm:col-span-1">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-rose-500 dark:text-rose-400">Current Due</div>
                                    <div class="text-xs font-mono font-black text-rose-600 dark:text-rose-400" x-text="'৳' + formatMoney(toPaisa(item.due_amount))"></div>
                                </div>
                            </div>

                            <!-- Per-Row Inputs -->
                            <div class="grid grid-cols-1 gap-3" :class="canAdjustLegacyFee ? 'sm:grid-cols-12' : 'sm:grid-cols-12'">
                                <!-- RBAC-Gated Legacy Discount Inputs (fees.invoice.adjust) -->
                                <template x-if="canAdjustLegacyFee">
                                    <div class="sm:col-span-3">
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="text-[10px] font-black tracking-widest text-amber-700 dark:text-amber-300 uppercase">Discount (৳)</label>
                                            <button type="button" x-show="rowDiscountPaisa(item) > 0" @click="clearLegacyDiscount(item)" class="text-[9px] font-black uppercase text-gray-400 hover:text-rose-500 cursor-pointer">Clear</button>
                                        </div>
                                        <input type="number"
                                               step="0.01"
                                               min="0"
                                               :max="formatMoney(maxLegacyDiscountPaisa(item))"
                                               x-model="item.discountInput"
                                               @input="onLegacyDiscountInput(item)"
                                               placeholder="0.00"
                                               class="w-full h-10 px-3 border-2 border-amber-200/80 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-mono font-black text-amber-700 dark:text-amber-300 transition-all">
                                    </div>
                                </template>
                                <template x-if="canAdjustLegacyFee">
                                    <div class="sm:col-span-4">
                                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Discount Reason</label>
                                        <input type="text"
                                               x-model="item.discountReason"
                                               maxlength="255"
                                               placeholder="Optional waiver reason"
                                               class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-xs font-semibold text-gray-800 dark:text-gray-200 transition-all">
                                    </div>
                                </template>
                                <template x-if="!canAdjustLegacyFee">
                                    <div class="sm:col-span-7 flex items-end pb-1">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-gray-100/80 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-[10px] font-bold text-gray-500 dark:text-gray-400">
                                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            Inline discounts require invoice adjustment permission.
                                        </span>
                                    </div>
                                </template>
                                <div class="sm:col-span-3">
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="text-[10px] font-black tracking-widest text-themeGreen uppercase">Paying Now (৳)</label>
                                        <div class="flex items-center gap-1.5">
                                            <button type="button" x-show="rowDiscountPaisa(item) > 0" @click="item.payInput = '0.00'" class="text-[9px] font-black uppercase text-amber-600 hover:underline cursor-pointer">৳0</button>
                                            <button type="button" @click="item.payInput = formatMoney(effectiveRowDuePaisa(item))" class="text-[9px] font-black uppercase text-themeBlue hover:underline cursor-pointer">Full</button>
                                        </div>
                                    </div>
                                    <input type="number"
                                           step="0.01"
                                           min="0"
                                           :max="formatMoney(effectiveRowDuePaisa(item))"
                                           x-model="item.payInput"
                                           class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-mono font-black text-themeGreen transition-all">
                                </div>
                                <div class="sm:col-span-2 flex flex-col justify-end">
                                    <div class="h-10 px-2.5 rounded-xl border border-gray-200 dark:border-white/[0.08] bg-white dark:bg-themeNavy flex flex-col justify-center text-right">
                                        <span class="text-[8px] font-black uppercase tracking-wider text-gray-400 leading-none">Due After</span>
                                        <span class="text-xs font-mono font-black leading-tight mt-0.5"
                                              :class="rowDueAfterPaisa(item) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-themeGreen'"
                                              x-text="'৳' + formatMoney(rowDueAfterPaisa(item))"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- CASE B: Admission / Session Package Row -->
                        <div x-show="item.is_admission && item.expanded" class="p-4 space-y-3.5">
                            <!-- Row Summary Strip -->
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-white dark:bg-themeNavy p-2.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Net Collectible Due</div>
                                    <div class="flex items-baseline gap-2 mt-0.5">
                                        <div class="text-base font-black font-mono text-rose-600 dark:text-rose-400" x-text="'৳ ' + formatMoney(effectiveRowDuePaisa(item))"></div>
                                        <span x-show="rowDiscountPaisa(item) > 0" class="text-[11px] font-mono font-bold text-gray-400 line-through" x-text="'৳' + formatMoney(toPaisa(item.due_amount))"></span>
                                    </div>
                                </div>
                                <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-white dark:bg-themeNavy p-2.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Paying Now</div>
                                    <div class="text-base font-black font-mono text-themeGreen mt-0.5" x-text="'৳ ' + formatMoney(rowPayingPaisa(item))"></div>
                                </div>
                                <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-white dark:bg-themeNavy p-2.5">
                                    <div class="text-[9px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Due After</div>
                                    <div class="text-base font-black font-mono mt-0.5" :class="rowDueAfterPaisa(item) > 0 ? 'text-gray-800 dark:text-gray-200' : 'text-themeGreen'" x-text="'৳ ' + formatMoney(rowDueAfterPaisa(item))"></div>
                                </div>
                            </div>

                            <!-- Allocation Mode Toggle (Auto Split First & Default) -->
                            <div class="flex flex-wrap items-center justify-between gap-2.5">
                                <div class="inline-flex rounded-xl border border-gray-200 dark:border-white/[0.08] bg-white dark:bg-themeNavy p-1">
                                    <button type="button"
                                            @click="item.allocationMode = 'lump_sum'"
                                            class="px-3.5 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all cursor-pointer"
                                            :class="item.allocationMode === 'lump_sum' ? 'bg-themeBlue text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'">
                                        Auto Split
                                    </button>
                                    <button type="button"
                                            @click="item.allocationMode = 'per_head'"
                                            class="px-3.5 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all cursor-pointer"
                                            :class="item.allocationMode === 'per_head' ? 'bg-themeBlue text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'">
                                        Per-Head Allocation
                                    </button>
                                </div>
                                <button type="button"
                                        @click="fillAdmissionFullDue(item)"
                                        class="h-8 px-3.5 rounded-xl border-2 border-themeBlue/20 bg-themeBlue/10 text-themeBlue text-[10px] font-black uppercase tracking-widest hover:bg-themeBlue hover:text-white transition-all cursor-pointer"
                                        x-text="(item.allocationMode === 'lump_sum' && hasTuitionHead(item) && !item.includeTuitionInAutoSplit && pendingTuitionDuePaisa(item) > 0) ? 'Pay Non-Tuition Due' : 'Pay Full Due'">
                                </button>
                            </div>

                            <!-- Auto Split Mode -->
                            <div x-show="item.allocationMode === 'lump_sum'" class="space-y-3">
                                <div class="rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-white dark:bg-themeNavy p-3.5 space-y-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase block">
                                            Total Paying Amount (৳) <span x-show="rowDiscountPaisa(item) <= 0" class="text-red-500">*</span>
                                        </label>
                                        <span x-show="hasTuitionHead(item) && !item.includeTuitionInAutoSplit && pendingTuitionDuePaisa(item) > 0"
                                              x-cloak
                                              class="px-2 py-0.5 rounded-lg bg-themeBlue/10 text-themeBlue text-[10px] font-mono font-black">
                                            Non-Tuition Max: ৳<span x-text="formatMoney(autoSplitMaxPaisa(item))"></span>
                                        </span>
                                    </div>
                                    <input type="number"
                                           step="0.01"
                                           :min="rowDiscountPaisa(item) > 0 ? '0' : '0.01'"
                                           :max="formatMoney(autoSplitMaxPaisa(item))"
                                           x-model="item.lumpAmount"
                                           class="w-full h-10 px-3.5 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-base font-mono font-black text-themeGreen transition-all">
                                    <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400"
                                       x-text="(hasTuitionHead(item) && !item.includeTuitionInAutoSplit && pendingTuitionDuePaisa(item) > 0)
                                           ? ('Monthly Tuition Fee (৳' + formatMoney(pendingTuitionDuePaisa(item)) + ' due) is excluded — Auto Split settles non-tuition heads sequentially in sort_order.')
                                           : 'Auto Split settles pending fee heads sequentially in package sort_order (waterfall). You may collect a partial installment and pay the rest later.'">
                                    </p>
                                </div>

                                <!-- Live Waterfall Allocation Preview -->
                                <div x-show="waterfallPreviewRows(item).length > 0"
                                     x-cloak
                                     class="rounded-2xl border border-gray-100 dark:border-white/[0.08] bg-white dark:bg-themeNavy overflow-hidden">
                                    <div class="px-3.5 py-2 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/50 flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-[10px] font-black uppercase tracking-widest text-gray-600 dark:text-gray-300">Live Waterfall Allocation Preview (sort_order)</span>
                                        <span class="text-[10px] font-mono font-bold text-gray-500 dark:text-gray-400"
                                              x-text="waterfallPreviewRows(item).filter(r => r.status === 'Settled').length + ' settled · ' + waterfallPreviewRows(item).filter(r => r.status === 'Partial').length + ' partial · ' + waterfallPreviewRows(item).filter(r => r.status === 'Unpaid').length + ' unpaid'"></span>
                                    </div>
                                    <div class="max-h-40 overflow-y-auto divide-y divide-gray-100 dark:divide-white/[0.06]">
                                        <template x-for="row in waterfallPreviewRows(item)" :key="'wf-' + item.invoice_id + '-' + row.id">
                                            <div class="px-3.5 py-1.5 flex items-center justify-between gap-3 text-xs">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <span class="font-mono text-[10px] font-bold text-gray-400 w-6 flex-shrink-0" x-text="'#' + row.sort_order"></span>
                                                    <span class="font-semibold text-gray-800 dark:text-gray-200 truncate" x-text="row.head_name"></span>
                                                    <span x-show="row.excluded" class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[9px] font-black uppercase text-gray-500">Excluded</span>
                                                </div>
                                                <div class="flex items-center gap-3 flex-shrink-0 font-mono">
                                                    <span class="text-[11px] text-gray-500 dark:text-gray-400" x-text="'Due ৳' + formatMoney(row.duePaisa)"></span>
                                                    <span class="text-[11px] font-black w-20 text-right" :class="row.payPaisa > 0 ? 'text-themeGreen' : 'text-gray-400'" x-text="'৳' + formatMoney(row.payPaisa)"></span>
                                                    <span class="w-16 text-center px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-wider font-sans"
                                                          :class="row.status === 'Settled' ? 'bg-emerald-100 dark:bg-themeGreen/20 text-themeGreen' : (row.status === 'Partial' ? 'bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300' : 'bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400')"
                                                          x-text="row.status"></span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <!-- Monthly Tuition Toggle -->
                                <label x-show="hasTuitionHead(item)"
                                       x-cloak
                                       class="flex items-center justify-between gap-3 rounded-2xl border px-3.5 py-2.5 transition-all select-none"
                                       :class="pendingTuitionDuePaisa(item) <= 0
                                           ? 'border-gray-200 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/30 opacity-75 cursor-not-allowed'
                                           : (item.includeTuitionInAutoSplit
                                               ? 'border-themeBlue/30 bg-sky-50/60 dark:bg-themeBlue/10 cursor-pointer hover:border-themeBlue/50'
                                               : 'border-gray-200 dark:border-white/[0.08] bg-white dark:bg-themeNavy cursor-pointer hover:border-gray-300 dark:hover:border-white/[0.14]')">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <input type="checkbox"
                                               :id="item.invoice_id === primaryAdmissionInvoiceId ? 'includeTuitionInAutoSplitCheckbox' : ('includeTuitionInAutoSplitCheckbox-' + item.invoice_id)"
                                               x-model="item.includeTuitionInAutoSplit"
                                               @change="onTuitionAutoSplitToggle(item)"
                                               :disabled="pendingTuitionDuePaisa(item) <= 0"
                                               class="w-4 h-4 rounded-md border-2 border-gray-300 dark:border-gray-600 text-themeBlue focus:ring-4 focus:ring-themeBlue/15 transition-all cursor-pointer disabled:cursor-not-allowed">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-xs font-black text-gray-900 dark:text-white tracking-tight">Include Monthly Tuition Fee</span>
                                                <span class="px-1.5 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider"
                                                      :class="pendingTuitionDuePaisa(item) <= 0
                                                          ? 'bg-emerald-100 dark:bg-themeGreen/20 text-themeGreen'
                                                          : (item.includeTuitionInAutoSplit ? 'bg-themeBlue/15 text-themeBlue' : 'bg-gray-200/80 dark:bg-gray-800 text-gray-600 dark:text-gray-400')"
                                                      x-text="pendingTuitionDuePaisa(item) <= 0 ? 'Settled' : (item.includeTuitionInAutoSplit ? 'Included' : 'Excluded')"></span>
                                            </div>
                                            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 truncate" x-text="tuitionHeadNames(item)"></p>
                                        </div>
                                    </div>
                                    <div class="text-right flex-shrink-0">
                                        <div class="text-xs font-mono font-black whitespace-nowrap"
                                             :class="pendingTuitionDuePaisa(item) <= 0 ? 'text-themeGreen' : (item.includeTuitionInAutoSplit ? 'text-themeBlue' : 'text-gray-500 dark:text-gray-400 line-through')"
                                             x-text="'৳ ' + formatMoney(pendingTuitionDuePaisa(item))"></div>
                                        <div class="text-[9px] font-black uppercase tracking-wider text-gray-400"
                                             x-text="pendingTuitionDuePaisa(item) <= 0 ? 'Paid' : 'Tuition Due'"></div>
                                    </div>
                                </label>
                            </div>

                            <!-- Per-Head Table Mode -->
                            <div x-show="item.allocationMode === 'per_head'" class="w-full min-w-0 rounded-2xl border border-gray-100 dark:border-white/[0.06] bg-white dark:bg-themeNavy overflow-hidden">
                                <div class="table-container w-full max-w-full max-h-56 overflow-y-auto bg-transparent !border-none !shadow-none !mt-0 !mb-0 overflow-x-auto">
                                    <table class="w-full text-left border-collapse table [&>thead>tr>th]:!bg-transparent [&>thead>tr>th]:!py-2 [&>thead>tr>th]:!px-3 [&>thead>tr>th:first-child]:!pl-4 [&>thead>tr>th:last-child]:!pr-4 [&>thead>tr>th]:!border-b [&>thead>tr>th]:!border-gray-200 dark:[&>thead>tr>th]:!border-white/[0.08] [&>tbody>tr>td]:!py-2 [&>tbody>tr>td]:!px-3 [&>tbody>tr>td:first-child]:!pl-4 [&>tbody>tr>td:last-child]:!pr-4 [&>tbody>tr>td]:!border-b [&>tbody>tr>td]:!border-gray-100 dark:[&>tbody>tr>td]:!border-white/[0.06]">
                                        <thead>
                                            <tr class="!bg-transparent">
                                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em]">Fee Head</th>
                                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Net</th>
                                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Paid</th>
                                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Due</th>
                                                <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-0 !px-0 text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-[0.2em] text-right whitespace-nowrap">Collect Now (৳)</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-200 dark:divide-white/[0.06]">
                                            <template x-for="head in item.heads" :key="'ph-' + item.invoice_id + '-' + head.id">
                                                <tr class="hover:bg-gray-50/60 dark:hover:bg-themeDark/30 transition-colors">
                                                    <td class="py-0 px-0">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="text-sm font-bold text-gray-900 dark:text-gray-100" x-text="head.head_name"></span>
                                                            <span x-show="head.is_tuition_head" class="px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wider rounded-md bg-themeBlue/10 text-themeBlue">Tuition</span>
                                                            <span x-show="head.is_discountable" class="px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wider rounded-md bg-amber-100/80 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300">Discountable</span>
                                                        </div>
                                                        <div class="text-[11px] font-medium text-gray-500 dark:text-gray-400" x-text="head.category_name"></div>
                                                    </td>
                                                    <td class="py-0 px-0 text-right text-xs font-mono font-bold text-gray-600 dark:text-gray-400 whitespace-nowrap" x-text="'৳' + head.net_amount"></td>
                                                    <td class="py-0 px-0 text-right text-xs font-mono font-bold text-gray-600 dark:text-gray-400 whitespace-nowrap" x-text="'৳' + head.allocated_paid_amount"></td>
                                                    <td class="py-0 px-0 text-right text-xs font-mono font-black text-rose-600 dark:text-rose-400 whitespace-nowrap">
                                                        <span x-text="'৳' + formatMoney(effectiveHeadDuePaisa(item, head))"></span>
                                                        <span x-show="(discountShareByHeadId(item)[head.id] || 0) > 0" class="block text-[10px] font-bold text-gray-400 line-through" x-text="'৳' + head.due_amount"></span>
                                                    </td>
                                                    <td class="py-0 px-0 text-right whitespace-nowrap">
                                                        <div class="flex items-center justify-end gap-1.5">
                                                            <input type="number"
                                                                   step="0.01"
                                                                   min="0"
                                                                   :max="formatMoney(effectiveHeadDuePaisa(item, head))"
                                                                   :disabled="effectiveHeadDuePaisa(item, head) <= 0"
                                                                   x-model="head.pay_input"
                                                                   class="w-24 sm:w-28 h-9 px-2.5 text-right text-xs font-mono font-black border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/60 dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 transition-all">
                                                            <button type="button"
                                                                    x-show="effectiveHeadDuePaisa(item, head) > 0"
                                                                    @click="head.pay_input = formatMoney(effectiveHeadDuePaisa(item, head))"
                                                                    class="px-2.5 h-9 rounded-lg border border-gray-200 dark:border-white/[0.08] text-[10px] font-black uppercase tracking-wider text-themeBlue hover:bg-themeBlue/10 transition-colors cursor-pointer">
                                                                Max
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Admin-Only Direct Discount Option (Strict is_discountable Package Rule) -->
                            <div x-show="canGrantDiscount" x-cloak class="rounded-2xl border border-amber-200/80 dark:border-amber-500/20 bg-amber-50/40 dark:bg-amber-950/15 p-3.5 space-y-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-[10px] font-black tracking-widest text-amber-800 dark:text-amber-300 uppercase">Direct Discount (৳)</span>
                                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold font-mono"
                                              :class="eligibleDiscountablePaisa(item) > 0 ? 'bg-amber-100 dark:bg-amber-900/40 text-amber-900 dark:text-amber-200' : 'bg-gray-100 dark:bg-themeDark text-gray-500 dark:text-gray-400'"
                                              x-text="eligibleDiscountablePaisa(item) > 0 ? ('Eligible Due: ৳' + formatMoney(eligibleDiscountablePaisa(item))) : 'Eligible Due: ৳0.00 (No discountable heads)'"></span>
                                    </div>
                                    <div class="flex items-center gap-2" x-show="eligibleDiscountablePaisa(item) > 0">
                                        <button type="button"
                                                @click="applyAdmissionDiscountOnly(item)"
                                                class="px-2.5 h-7 rounded-lg border border-amber-300/80 dark:border-amber-500/30 bg-white dark:bg-themeNavy text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300 hover:bg-amber-100/70 transition-colors cursor-pointer">
                                            Discount Only (৳0 Pay)
                                        </button>
                                        <button type="button"
                                                x-show="rowDiscountPaisa(item) > 0"
                                                @click="clearAdmissionDiscount(item)"
                                                class="px-2.5 h-7 rounded-lg border border-gray-200 dark:border-white/[0.08] bg-white dark:bg-themeNavy text-[10px] font-black uppercase tracking-wider text-gray-500 hover:text-red-500 transition-colors cursor-pointer">
                                            Clear
                                        </button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Discount Amount (৳)</label>
                                        <input type="number"
                                               step="0.01"
                                               min="0"
                                               :max="formatMoney(eligibleDiscountablePaisa(item))"
                                               :disabled="eligibleDiscountablePaisa(item) <= 0"
                                               x-model="item.directDiscountInput"
                                               @input="onAdmissionDirectDiscountInput(item)"
                                               placeholder="0.00"
                                               class="w-full h-10 px-3 border-2 border-amber-200/70 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-mono font-black text-amber-700 dark:text-amber-300 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Discount Reason (Optional)</label>
                                        <input type="text"
                                               :disabled="eligibleDiscountablePaisa(item) <= 0"
                                               x-model="item.discountReason"
                                               maxlength="255"
                                               :placeholder="item.structure_type === 'promoted' ? 'e.g. Principal approved session fee discount' : 'e.g. Principal approved admission discount'"
                                               class="w-full h-10 px-3 border-2 border-amber-200/70 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-xs font-semibold text-gray-800 dark:text-gray-200 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                    </div>
                                </div>
                                <div x-show="eligibleDiscountableHeads(item).length > 0" x-cloak class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                    <span class="text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300 mr-1">Eligible:</span>
                                    <template x-for="dh in eligibleDiscountableHeads(item)" :key="'edh-' + item.invoice_id + '-' + dh.id">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-lg bg-white dark:bg-themeNavy border border-amber-200 dark:border-amber-500/30 text-[10px] font-bold text-gray-700 dark:text-gray-200 font-mono"
                                              x-text="dh.head_name + ' · ৳' + formatMoney(toPaisa(dh.due_amount))"></span>
                                    </template>
                                </div>
                                <p x-show="eligibleDiscountableHeads(item).length > 1" x-cloak class="text-[10px] font-semibold text-amber-700/90 dark:text-amber-300/90">
                                    Priority: Admission/Session Fee first, then remaining eligible heads in package order.
                                </p>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Shared Checkout Footer (Summary Strip + Method/Date/TrxID/Note + Actions) -->
            <div class="flex-shrink-0 border-t border-gray-200 dark:border-white/[0.08] bg-gray-50/90 dark:bg-themeDark/70 p-4 sm:p-5 space-y-3">
                <!-- Grand Summary Strip -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div class="rounded-2xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] px-3 py-2">
                        <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Total Selected Due</div>
                        <div class="text-sm sm:text-base font-mono font-black text-rose-600 dark:text-rose-400 mt-0.5" x-text="'৳ ' + formatMoney(grandDuePaisa)"></div>
                    </div>
                    <div class="rounded-2xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] px-3 py-2">
                        <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Total Discount</div>
                        <div class="text-sm sm:text-base font-mono font-black text-amber-600 dark:text-amber-400 mt-0.5" x-text="'৳ ' + formatMoney(grandDiscountPaisa)"></div>
                    </div>
                    <div class="rounded-2xl bg-emerald-50/80 dark:bg-themeGreen/15 border border-emerald-200/80 dark:border-themeGreen/30 px-3 py-2">
                        <div class="text-[9px] font-black uppercase tracking-widest text-themeGreen">Total Paying Now</div>
                        <div class="text-sm sm:text-base font-mono font-black text-themeGreen mt-0.5" x-text="'৳ ' + formatMoney(grandPayingPaisa)"></div>
                    </div>
                    <div class="rounded-2xl bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] px-3 py-2">
                        <div class="text-[9px] font-black uppercase tracking-widest text-gray-400">Remaining Due After</div>
                        <div class="text-sm sm:text-base font-mono font-black mt-0.5" :class="grandRemainingPaisa > 0 ? 'text-gray-800 dark:text-gray-200' : 'text-themeGreen'" x-text="'৳ ' + formatMoney(grandRemainingPaisa)"></div>
                    </div>
                </div>

                <!-- Discount-Only Notice -->
                <div x-show="grandPayingPaisa === 0 && grandDiscountPaisa > 0" x-cloak class="rounded-xl border border-blue-200/70 dark:border-themeBlue/30 bg-blue-50/60 dark:bg-themeBlue/10 px-3.5 py-2 text-xs font-semibold text-themeBlue">
                    Discount-Only Mode: ৳0.00 cash will be collected, and only the discount audit adjustment will update the selected invoice(s).
                </div>

                <!-- Shared Payment Metadata Fields -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3" :class="grandPayingPaisa === 0 && grandDiscountPaisa > 0 ? 'opacity-50 pointer-events-none' : ''">
                    <!-- Custom Alpine Payment Method Dropdown (opens upward) -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Payment Method <span class="text-red-500">*</span></label>
                        <div class="relative w-full" @click.away="methodOpen = false">
                            <button type="button" @click="methodOpen = !methodOpen" class="w-full h-10 px-3 bg-white dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left cursor-pointer">
                                <span class="truncate" x-text="paymentMethod"></span>
                                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="methodOpen" x-cloak class="absolute z-50 bottom-full mb-1.5 w-full bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                                <template x-for="opt in paymentMethods" :key="'ucm-m-' + opt">
                                    <button type="button" @click="paymentMethod = opt; methodOpen = false" class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors cursor-pointer" :class="paymentMethod === opt ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span x-text="opt"></span>
                                        <svg x-show="paymentMethod === opt" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Custom Alpine Date Picker (opens upward, manual YYYY-MM-DD) -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Payment Date <span class="text-red-500">*</span></label>
                        <div class="relative" x-data="datePicker(paymentDate)" x-effect="if (!show && paymentDate && formatted !== paymentDate) syncDate(paymentDate)" @click.away="show = false" @date-selected="if($event.detail) paymentDate = $event.detail">
                            <button type="button" @click="syncDate(paymentDate); show = !show" class="w-full h-10 px-3 bg-white dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all cursor-pointer">
                                <span x-text="paymentDate || 'Select Date'" class="truncate font-mono"></span>
                                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </button>
                            <div x-show="show" x-cloak class="absolute z-50 bottom-full mb-1.5 right-0 sm:left-0 w-72 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-2xl p-4">
                                <div class="flex items-center justify-between gap-2 mb-3">
                                    <button type="button" @click="prevMonth()" class="h-8 w-8 rounded-lg border border-gray-200 dark:border-white/[0.08] bg-gray-50 dark:bg-themeDark flex items-center justify-center text-gray-600 dark:text-gray-300 hover:bg-gray-100 cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                    </button>
                                    <div class="relative flex-1 flex items-center gap-1.5" @click.away="mOpen = false">
                                        <button type="button" @click="mOpen = !mOpen" class="flex-1 px-2 py-1.5 rounded-lg bg-gray-50 dark:bg-themeDark border border-gray-200 dark:border-white/[0.08] text-xs font-black text-gray-800 dark:text-gray-200 flex items-center justify-between gap-1 cursor-pointer">
                                            <span x-text="months[month]" class="truncate"></span>
                                            <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                        </button>
                                        <div x-show="mOpen" x-cloak class="absolute z-50 left-0 top-full mt-1 w-36 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-xl shadow-xl py-1 max-h-48 overflow-y-auto">
                                            <template x-for="(mName, mIdx) in months" :key="'ucm-mo-' + mIdx">
                                                <button type="button" @click="month = mIdx; mOpen = false; calculateDays()" class="w-full flex items-center justify-between px-3 py-1.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 cursor-pointer" :class="month === mIdx ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                                    <span x-text="mName"></span>
                                                </button>
                                            </template>
                                        </div>
                                        <input type="number" x-model.number="year" @input="calculateDays()" class="w-16 h-8 px-1.5 text-center text-xs font-black rounded-lg border border-gray-200 dark:border-white/[0.08] bg-gray-50 dark:bg-themeDark text-gray-800 dark:text-gray-200 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                    </div>
                                    <button type="button" @click="nextMonth()" class="h-8 w-8 rounded-lg border border-gray-200 dark:border-white/[0.08] bg-gray-50 dark:bg-themeDark flex items-center justify-center text-gray-600 dark:text-gray-300 hover:bg-gray-100 cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                </div>
                                <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-black text-gray-400 uppercase mb-1">
                                    <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                                </div>
                                <div class="grid grid-cols-7 gap-1 text-center text-xs">
                                    <template x-for="(blank, bi) in blankDays" :key="'ucm-b-' + bi"><div></div></template>
                                    <template x-for="day in daysInMonth" :key="'ucm-d-' + day">
                                        <button type="button" @click="selectDay(day); $dispatch('date-selected', formatted)" class="h-8 w-8 rounded-lg font-bold transition-colors flex items-center justify-center cursor-pointer" :class="isSelected(day) ? 'bg-themeBlue text-white font-black' : 'hover:bg-gray-100 dark:hover:bg-themeDark/50 text-gray-700 dark:text-gray-200'" x-text="day"></button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Transaction ID (Optional)</label>
                        <input type="text" x-model="transactionId" maxlength="100" class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-semibold text-gray-800 dark:text-gray-200 transition-all" placeholder="e.g. 8N2K9DJ3">
                    </div>

                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1 block">Collection Note (Optional)</label>
                        <input type="text" x-model="note" maxlength="500" class="w-full h-10 px-3 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy focus:outline-none focus:border-themeBlue focus:ring-4 focus:ring-themeBlue/10 text-sm font-semibold text-gray-800 dark:text-gray-200 transition-all" placeholder="Optional counter note">
                    </div>
                </div>

                <!-- Actions -->
                <div class="pt-1 flex gap-3">
                    <button type="button" @click="if (!isSubmitting) handleClose()" :disabled="isSubmitting" class="flex-1 sm:flex-none sm:w-36 h-10 px-6 bg-gray-200/80 hover:bg-gray-300/80 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all cursor-pointer disabled:opacity-50">Cancel</button>
                    <button type="submit" :disabled="isSubmitting || items.length === 0" class="flex-1 h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest flex items-center justify-center gap-2 active:scale-95 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer">
                        <svg x-show="isSubmitting" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <span x-text="submitButtonLabel"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Adjust Monthly Fee Modal (Single Month or Continuous) -->
<div id="adjustFeeModal" 
     x-data="adjustFeeComponent()" 
     x-show="isOpen" 
     x-cloak 
     @open-adjust-modal.window="initModal($event.detail)"
     @keydown.escape.window="closeModal()"
     class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/50 backdrop-blur-md p-4 transition-opacity">
    <div class="bg-white dark:bg-themeNavy w-full max-w-lg rounded-3xl shadow-2xl border border-gray-200 dark:border-white/[0.08] overflow-hidden relative" @click.away="closeModal()">
        
        <!-- Modal Header -->
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex justify-between items-center bg-gray-50/50 dark:bg-themeDark/40">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-2xl bg-themeBlue/10 text-themeBlue flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-2">
                        Adjust Fee Amount
                    </h3>
                    <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-0.5">
                        <span x-text="feeName" class="text-themeBlue"></span> &bull; <span x-text="monthName" class="font-bold"></span>
                    </p>
                </div>
            </div>
            <button @click="closeModal()" type="button" class="w-8 h-8 rounded-xl flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <!-- Modal Content Form -->
        <div class="p-6 text-gray-900 dark:text-white">
            
            <!-- Summary Stats Strip -->
            <div class="grid grid-cols-3 gap-2.5 p-3 rounded-2xl bg-gray-50 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.04] mb-5">
                <div class="text-center">
                    <span class="text-[9px] font-black uppercase tracking-wider text-gray-400 block">Current Bill</span>
                    <span class="text-xs sm:text-sm font-black font-mono text-gray-700 dark:text-gray-300">৳ <span x-text="netAmount.toFixed(2)"></span></span>
                </div>
                <div class="text-center border-x border-gray-200 dark:border-white/[0.08]">
                    <span class="text-[9px] font-black uppercase tracking-wider text-gray-400 block">Already Paid</span>
                    <span class="text-xs sm:text-sm font-black font-mono text-themeGreen">৳ <span x-text="paidAmount.toFixed(2)"></span></span>
                </div>
                <div class="text-center">
                    <span class="text-[9px] font-black uppercase tracking-wider text-gray-400 block">Current Due</span>
                    <span class="text-xs sm:text-sm font-black font-mono text-red-500">৳ <span x-text="currentDue.toFixed(2)"></span></span>
                </div>
            </div>

            <!-- Action Tab Switcher: Shown ONLY for eligible unpaid Monthly Fee invoices -->
            <div x-show="canManageLateFine" x-cloak class="mb-5">
                <div class="grid grid-cols-2 gap-2 p-1 bg-gray-100 dark:bg-themeDark rounded-2xl border border-gray-200/60 dark:border-white/[0.04]">
                    <button type="button"
                            @click="activeTab = 'late_fine'"
                            :class="activeTab === 'late_fine' ? 'bg-white dark:bg-themeNavy text-amber-600 dark:text-amber-400 shadow-sm font-black' : 'text-gray-500 dark:text-gray-400 font-semibold hover:text-gray-900'"
                            class="py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider transition-all"
                            x-text="currentFine > 0 ? 'Update Late Fine' : 'Add Late Fine'">
                    </button>
                    <button type="button"
                            @click="activeTab = 'adjust_fee'"
                            :class="activeTab === 'adjust_fee' ? 'bg-white dark:bg-themeNavy text-themeBlue shadow-sm font-black' : 'text-gray-500 dark:text-gray-400 font-semibold hover:text-gray-900'"
                            class="py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider transition-all">
                        Adjust Tuition Fee
                    </button>
                </div>
            </div>

            <!-- TAB 1: ADD / UPDATE LATE FINE (Embedded on Monthly Fee Row — Strictly Monthly Fee Only) -->
            <div x-show="canManageLateFine && activeTab === 'late_fine'" x-cloak>
                <div class="mb-4 p-3 rounded-2xl bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200/70 dark:border-amber-500/25 text-xs text-amber-800 dark:text-amber-200 font-medium">
                    Applies an embedded <span class="font-black">Late Fine</span> directly on <span x-text="monthName" class="font-black"></span>'s Monthly Fee row (reported under Other Fees so Monthly Tuition stays pure).
                </div>

                <div class="mb-4">
                    <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">
                        Late Fine Amount (৳) <span class="text-red-500">*</span>
                    </label>
                    <div class="flex items-center gap-2 mb-2.5">
                        <button type="button" @click="fineAmount = '20'" :class="String(fineAmount) === '20' ? 'bg-themeBlue text-white border-themeBlue' : 'bg-gray-50 dark:bg-themeDark text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700 hover:border-themeBlue'" class="px-3.5 py-1.5 rounded-xl border-2 text-xs font-black font-mono transition-all">+৳20</button>
                        <button type="button" @click="fineAmount = '40'" :class="String(fineAmount) === '40' ? 'bg-themeBlue text-white border-themeBlue' : 'bg-gray-50 dark:bg-themeDark text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700 hover:border-themeBlue'" class="px-3.5 py-1.5 rounded-xl border-2 text-xs font-black font-mono transition-all">+৳40</button>
                        <button type="button" @click="fineAmount = '50'" :class="String(fineAmount) === '50' ? 'bg-themeBlue text-white border-themeBlue' : 'bg-gray-50 dark:bg-themeDark text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700 hover:border-themeBlue'" class="px-3.5 py-1.5 rounded-xl border-2 text-xs font-black font-mono transition-all">+৳50</button>
                    </div>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400 font-mono font-bold text-sm">৳</span>
                        <input type="number"
                               step="0.01"
                               min="1"
                               max="10000"
                               id="lateFineAmountInput"
                               x-model="fineAmount"
                               placeholder="20.00"
                               class="w-full h-11 pl-9 pr-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-base font-bold font-mono text-gray-900 dark:text-white shadow-sm">
                    </div>
                </div>

                <div class="mb-5">
                    <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">
                        Reason / Remarks <span class="text-red-500">*</span>
                    </label>
                    <input type="text"
                           maxlength="255"
                           x-model="fineReason"
                           placeholder="e.g. Late payment fine"
                           class="w-full h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-xs font-semibold text-gray-900 dark:text-white shadow-sm">
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <button type="button"
                            @click="closeModal()"
                            :disabled="submitting"
                            class="flex-1 h-11 px-4 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all">
                        Cancel
                    </button>
                    <button type="button"
                            @click="submitLateFine()"
                            :disabled="submitting"
                            class="flex-1 h-11 px-4 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-wider flex items-center justify-center gap-2 active:scale-95 disabled:opacity-50">
                        <span x-show="!submitting" x-text="currentFine > 0 ? 'Update Late Fine' : 'Add Late Fine'">Add Late Fine</span>
                        <span x-show="submitting" class="flex items-center gap-2">
                            <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            Saving...
                        </span>
                    </button>
                </div>
            </div>

            <!-- TAB 2: ADJUST TUITION FEE (Existing Single / Continuous Adjustments) -->
            <div x-show="activeTab === 'adjust_fee'" x-cloak>
            <!-- Mode Selector Tabs -->
            <div class="mb-5">
                <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">Select Adjustment Mode</label>
                <div class="grid grid-cols-3 gap-2 p-1 bg-gray-100 dark:bg-themeDark rounded-2xl border border-gray-200/60 dark:border-white/[0.04]">
                    <button type="button" 
                            @click="mode = 'increase'" 
                            :class="mode === 'increase' ? 'bg-white dark:bg-themeNavy text-themeBlue shadow-sm font-black' : 'text-gray-500 dark:text-gray-400 font-semibold hover:text-gray-900'"
                            class="py-2 px-2 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                        Increase (+)
                    </button>
                    <button type="button" 
                            @click="mode = 'decrease'" 
                            :class="mode === 'decrease' ? 'bg-white dark:bg-themeNavy text-rose-500 shadow-sm font-black' : 'text-gray-500 dark:text-gray-400 font-semibold hover:text-gray-900'"
                            class="py-2 px-2 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 12h-15"/></svg>
                        Decrease (-)
                    </button>
                    <button type="button" 
                            @click="mode = 'set_amount'" 
                            :class="mode === 'set_amount' ? 'bg-white dark:bg-themeNavy text-themeGreen shadow-sm font-black' : 'text-gray-500 dark:text-gray-400 font-semibold hover:text-gray-900'"
                            class="py-2 px-2 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5 text-themeGreen" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                        Set Exact (=)
                    </button>
                </div>
            </div>

            <!-- Amount Input Field -->
            <div class="mb-5">
                <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">
                    <span x-show="mode === 'increase'">Extra / Increase Amount (৳)</span>
                    <span x-show="mode === 'decrease'">Discount / Reduction Amount (৳)</span>
                    <span x-show="mode === 'set_amount'">New Net Bill Amount (৳)</span>
                    <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400 font-mono font-bold text-sm">৳</span>
                    <input type="number" 
                           step="0.01" 
                           min="0"
                           id="adjustAmountInput"
                           x-model="adjustAmount" 
                           placeholder="0.00" 
                           class="w-full h-11 pl-9 pr-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-base font-bold font-mono text-gray-900 dark:text-white shadow-sm"
                           required>
                </div>
            </div>

            <!-- Live Preview Calculation Box -->
            <div class="mb-5 p-3.5 rounded-2xl border transition-all" 
                 :class="mode === 'increase' ? 'bg-blue-50/50 dark:bg-themeBlue/10 border-blue-200/60 dark:border-blue-900/40' : (mode === 'decrease' ? 'bg-amber-50/50 dark:bg-amber-950/20 border-amber-200/60 dark:border-amber-900/40' : 'bg-emerald-50/50 dark:bg-emerald-950/20 border-emerald-200/60 dark:border-emerald-900/40')">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-gray-600 dark:text-gray-400">Resulting Due Amount:</span>
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-gray-400 line-through font-mono">৳ <span x-text="currentDue.toFixed(2)"></span></span>
                        <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        <span class="text-base font-black font-mono text-themeGreen dark:text-themeGreen">৳ <span x-text="previewDueAmount.toFixed(2)"></span></span>
                    </div>
                </div>
            </div>

            <!-- Application Scope Choice Cards -->
            <div class="mb-5">
                <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">Application Scope</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div @click="scope = 'single'" 
                         :class="scope === 'single' ? 'border-themeBlue bg-indigo-50/40 dark:bg-themeBlue/10 text-themeBlue ring-2 ring-themeBlue/20' : 'border-gray-200 dark:border-white/[0.06] hover:bg-gray-50 dark:hover:bg-themeDark/40 text-gray-700 dark:text-gray-300'"
                         class="p-3 border-2 rounded-2xl cursor-pointer transition-all flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-black uppercase tracking-wider">This Month Only</span>
                            <span :class="scope === 'single' ? 'bg-themeBlue text-white' : 'border border-gray-300 dark:border-gray-600'" class="w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold">
                                <span x-show="scope === 'single'">✓</span>
                            </span>
                        </div>
                        <p class="text-[10px] text-gray-500 dark:text-gray-400 mt-1 leading-tight">One-time change for <span x-text="monthName" class="font-bold"></span>. Future months stay unchanged.</p>
                    </div>

                    <div @click="scope = 'continuous'" 
                         :class="scope === 'continuous' ? 'border-themeBlue bg-indigo-50/40 dark:bg-themeBlue/10 text-themeBlue ring-2 ring-themeBlue/20' : 'border-gray-200 dark:border-white/[0.06] hover:bg-gray-50 dark:hover:bg-themeDark/40 text-gray-700 dark:text-gray-300'"
                         class="p-3 border-2 rounded-2xl cursor-pointer transition-all flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-black uppercase tracking-wider">Continuous Fee</span>
                            <span :class="scope === 'continuous' ? 'bg-themeBlue text-white' : 'border border-gray-300 dark:border-gray-600'" class="w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold">
                                <span x-show="scope === 'continuous'">✓</span>
                            </span>
                        </div>
                        <p class="text-[10px] text-gray-500 dark:text-gray-400 mt-1 leading-tight">Updates student's monthly fee profile for all eligible unpaid months.</p>
                    </div>
                </div>
            </div>

            <!-- Continuous Confirmation Checkbox Warning -->
            <div x-show="scope === 'continuous'" x-cloak class="mb-5 p-3.5 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-800 dark:text-amber-300">
                <div class="flex items-start gap-2.5">
                    <input type="checkbox" id="continuousConfirmCheck" x-model="continuousConfirmed" class="w-4 h-4 mt-0.5 text-themeBlue rounded border-gray-300 dark:border-gray-700 focus:ring-themeBlue cursor-pointer">
                    <label for="continuousConfirmCheck" class="text-xs font-semibold cursor-pointer">
                        I confirm that I want to update this student's continuous monthly fee profile for all eligible zero-paid upcoming invoices.
                    </label>
                </div>
            </div>

            <!-- Required Reason / Remarks Field -->
            <div class="mb-5">
                <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">
                    Reason / Remarks <span class="text-red-500">*</span>
                </label>
                <input type="text"
                       maxlength="255"
                       x-model="reason"
                       required
                       placeholder="e.g. Principal approved scholarship discount, extra coaching fee"
                       class="w-full h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-xs font-semibold text-gray-900 dark:text-white shadow-sm">
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center gap-3 pt-2">
                <button type="button" 
                        @click="closeModal()" 
                        :disabled="submitting"
                        class="flex-1 h-11 px-4 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all">
                    Cancel
                </button>
                <button type="button" 
                        @click="submitAdjustment()" 
                        :disabled="submitting"
                        class="flex-1 h-11 px-4 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-wider flex items-center justify-center gap-2 active:scale-95 disabled:opacity-50">
                    <span x-show="!submitting">Apply Adjustment</span>
                    <span x-show="submitting" class="flex items-center gap-2">
                        <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        Saving...
                    </span>
                </button>
            </div>
            </div>

        </div>
    </div>
</div>

<!-- Waive Unpaid Late Fine Modal -->
<div id="waiveFineModal"
     x-data="waiveFineComponent()"
     x-show="isOpen"
     x-cloak
     @open-waive-fine-modal.window="initModal($event.detail)"
     @keydown.escape.window="closeModal()"
     class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/50 backdrop-blur-md p-4 transition-opacity">
    <div class="bg-white dark:bg-themeNavy w-full max-w-md rounded-3xl shadow-2xl border border-gray-200 dark:border-white/[0.08] overflow-hidden relative" @click.away="closeModal()">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex justify-between items-center bg-gray-50/50 dark:bg-themeDark/40">
            <div>
                <h3 class="text-base font-black text-gray-900 dark:text-white tracking-tight">Waive Late Fine</h3>
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mt-0.5">
                    <span x-text="invoiceNo" class="font-mono text-themeBlue"></span> &bull; <span x-text="monthName"></span>
                </p>
            </div>
            <button @click="closeModal()" type="button" class="w-8 h-8 rounded-xl flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-themeDark transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <div class="p-6 text-gray-900 dark:text-white">
            <div class="mb-4 p-3.5 rounded-2xl bg-rose-50/70 dark:bg-rose-500/10 border border-rose-200/70 dark:border-rose-500/25 flex items-center justify-between">
                <span class="text-xs font-bold text-rose-700 dark:text-rose-300">Unpaid Fine Amount to Waive</span>
                <span class="text-base font-black font-mono text-rose-600 dark:text-rose-400">৳ <span x-text="dueAmount.toFixed(2)"></span></span>
            </div>

            <div class="mb-5">
                <label class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mb-2 block">
                    Waiver Reason <span class="text-red-500">*</span>
                </label>
                <input type="text"
                       id="waiveFineReasonInput"
                       maxlength="255"
                       x-model="reason"
                       placeholder="e.g. Principal approved late fine waiver"
                       class="w-full h-11 px-4 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-xs font-semibold text-gray-900 dark:text-white shadow-sm">
            </div>

            <div class="flex items-center gap-3">
                <button type="button" @click="closeModal()" :disabled="submitting" class="flex-1 h-11 px-4 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all">Cancel</button>
                <button type="button" @click="submitWaive()" :disabled="submitting" class="flex-1 h-11 px-4 bg-rose-600 hover:bg-rose-700 text-white text-xs font-black rounded-xl shadow-md hover:-translate-y-0.5 transition-all uppercase tracking-wider disabled:opacity-50">
                    <span x-show="!submitting">Confirm Waiver</span>
                    <span x-show="submitting">Processing...</span>
                </button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    function openAdjustModal(invoiceId) {
        const btn = document.getElementById(`adjust-btn-${invoiceId}`);
        if (!btn) return;

        window.dispatchEvent(new CustomEvent('open-adjust-modal', {
            detail: {
                id: invoiceId,
                feeName: btn.dataset.feeName,
                monthName: btn.dataset.monthName,
                setupAmount: parseFloat(btn.dataset.setupAmount) || 0,
                netAmount: parseFloat(btn.dataset.netAmount) || 0,
                fineAmount: parseFloat(btn.dataset.fineAmount) || 0,
                fineReason: btn.dataset.fineReason || '',
                paidAmount: parseFloat(btn.dataset.paidAmount) || 0,
                dueAmount: parseFloat(btn.dataset.dueAmount) || 0,
                canManageLateFine: btn.dataset.canManageLateFine === '1',
                lateFineUrl: btn.dataset.lateFineUrl || ''
            }
        }));
    }

    function openWaiveFineModal(invoiceId, invoiceNo, monthName, dueAmount, waiveUrl) {
        window.dispatchEvent(new CustomEvent('open-waive-fine-modal', {
            detail: {
                id: invoiceId,
                invoiceNo: invoiceNo,
                monthName: monthName,
                dueAmount: parseFloat(dueAmount) || 0,
                waiveUrl: waiveUrl
            }
        }));
    }

    function waiveFineComponent() {
        return {
            isOpen: false,
            submitting: false,
            invoiceId: null,
            invoiceNo: '',
            monthName: '',
            dueAmount: 0,
            waiveUrl: '',
            reason: '',

            initModal(data) {
                this.invoiceId = data.id;
                this.invoiceNo = data.invoiceNo || '';
                this.monthName = data.monthName || '';
                this.dueAmount = parseFloat(data.dueAmount) || 0;
                this.waiveUrl = data.waiveUrl || '';
                this.reason = '';
                this.submitting = false;
                this.isOpen = true;
                this.$nextTick(() => {
                    const inp = document.getElementById('waiveFineReasonInput');
                    if (inp) inp.focus();
                });
            },

            closeModal() {
                if (this.submitting) return;
                this.isOpen = false;
            },

            async submitWaive() {
                if (!this.invoiceId || !this.waiveUrl) return;
                const cleanReason = String(this.reason || '').trim();
                if (cleanReason.length < 3) {
                    showDanger('Reason Required', 'Please enter a waiver reason (at least 3 characters).');
                    return;
                }

                this.submitting = true;
                try {
                    const response = await fetch(this.waiveUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ reason: cleanReason })
                    });
                    const data = await response.json();
                    if (response.ok && data.success) {
                        this.isOpen = false;
                        await showSuccess(data.message || 'Late fine waived successfully.');
                        window.location.reload();
                    } else {
                        showDanger('Waiver Failed', data.message || 'Failed to waive late fine.');
                    }
                } catch (err) {
                    console.error(err);
                    showDanger('Error', 'An error occurred while waiving the late fine.');
                } finally {
                    this.submitting = false;
                }
            }
        };
    }

    function adjustFeeComponent() {
        return {
            isOpen: false,
            submitting: false,
            canManageLateFine: false,
            activeTab: 'adjust_fee',
            invoiceId: null,
            feeName: '',
            monthName: '',
            setupAmount: 0,
            netAmount: 0,
            currentFine: 0,
            paidAmount: 0,
            currentDue: 0,
            lateFineUrl: '',
            fineAmount: '20',
            fineReason: 'Late payment fine',
            mode: 'increase',
            adjustAmount: '',
            scope: 'single',
            reason: '',
            continuousConfirmed: false,

            initModal(data) {
                this.invoiceId = data.id;
                this.feeName = data.feeName;
                this.monthName = data.monthName;
                this.setupAmount = parseFloat(data.setupAmount) || 0;
                this.netAmount = parseFloat(data.netAmount) || 0;
                this.currentFine = parseFloat(data.fineAmount) || 0;
                this.paidAmount = parseFloat(data.paidAmount) || 0;
                this.currentDue = parseFloat(data.dueAmount) || 0;
                this.canManageLateFine = Boolean(data.canManageLateFine);
                this.lateFineUrl = data.lateFineUrl || '';
                this.activeTab = this.canManageLateFine ? 'late_fine' : 'adjust_fee';
                this.fineAmount = this.currentFine > 0 ? String(this.currentFine) : '20';
                this.fineReason = data.fineReason || 'Late payment fine';
                this.mode = 'increase';
                this.adjustAmount = '';
                this.scope = 'single';
                this.reason = '';
                this.continuousConfirmed = false;
                this.submitting = false;
                this.isOpen = true;
                this.$nextTick(() => {
                    const targetId = (this.canManageLateFine && this.activeTab === 'late_fine') ? 'lateFineAmountInput' : 'adjustAmountInput';
                    const inp = document.getElementById(targetId);
                    if (inp) inp.focus();
                });
            },

            closeModal() {
                if (this.submitting) return;
                this.isOpen = false;
            },

            async submitLateFine() {
                if (!this.invoiceId || !this.lateFineUrl) return;
                const val = parseFloat(this.fineAmount);
                if (isNaN(val) || val < 1 || val > 10000) {
                    showDanger('Invalid Fine Amount', 'Please enter a valid late fine amount between ৳1.00 and ৳10,000.00.');
                    return;
                }
                const cleanReason = String(this.fineReason || '').trim();
                if (cleanReason.length < 3) {
                    showDanger('Reason Required', 'Please provide a reason (at least 3 characters) for this late fine.');
                    return;
                }

                this.submitting = true;
                try {
                    const response = await fetch(this.lateFineUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            amount: val,
                            reason: cleanReason
                        })
                    });
                    const data = await response.json();
                    if (response.ok && data.success) {
                        this.isOpen = false;
                        await showSuccess(data.message || 'Late fine added successfully.');
                        window.location.reload();
                    } else {
                        showDanger('Failed to Add Late Fine', data.message || 'Could not create late fine invoice.');
                    }
                } catch (err) {
                    console.error(err);
                    showDanger('Error', 'An error occurred while adding the late fine.');
                } finally {
                    this.submitting = false;
                }
            },

            get previewNetAmount() {
                let val = parseFloat(this.adjustAmount) || 0;
                if (this.mode === 'increase') {
                    return this.netAmount + val;
                } else if (this.mode === 'decrease') {
                    return Math.max(0, this.netAmount - val);
                } else {
                    return val;
                }
            },

            get previewDueAmount() {
                return Math.max(0, (this.previewNetAmount + this.currentFine) - this.paidAmount);
            },

            async submitAdjustment() {
                if (!this.invoiceId) return;
                let val = parseFloat(this.adjustAmount);
                if (isNaN(val) || val < 0) {
                    showDanger('Invalid Amount', 'Please enter a valid non-negative amount.');
                    return;
                }

                if (this.mode === 'decrease' && val > (this.netAmount - this.paidAmount)) {
                    showDanger('Exceeds Limit', 'Decrease amount cannot exceed current unpaid balance of ৳' + (this.netAmount - this.paidAmount).toFixed(2));
                    return;
                }

                if (this.mode === 'set_amount' && val < this.paidAmount) {
                    showDanger('Invalid Amount', 'Desired amount cannot be less than already collected payment of ৳' + this.paidAmount.toFixed(2));
                    return;
                }

                if (this.scope === 'continuous' && !this.continuousConfirmed) {
                    showDanger('Confirmation Required', 'Please confirm continuous adjustment by checking the confirmation box.');
                    return;
                }

                const cleanReason = String(this.reason || '').trim();
                if (cleanReason.length < 3) {
                    showDanger('Reason Required', 'Please enter a reason (at least 3 characters) before applying a tuition fee adjustment.');
                    return;
                }

                this.submitting = true;

                try {
                    const response = await fetch("{{ route('fees.invoice.adjust') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            invoice_id: this.invoiceId,
                            mode: this.mode,
                            amount: val,
                            scope: this.scope,
                            reason: this.reason
                        })
                    });

                    const data = await response.json();

                    if (response.ok && data.success) {
                        if (data.updated_invoices && data.updated_invoices.length > 0) {
                            data.updated_invoices.forEach(invData => {
                                // Update read-only due badge
                                const dueEl = document.getElementById(`due-display-${invData.id}`);
                                if (dueEl) {
                                    dueEl.innerText = parseFloat(invData.due_amount).toFixed(2);
                                }

                                // Update net bill column
                                const netCell = document.getElementById(`net-bill-${invData.id}`);
                                if (netCell) {
                                    netCell.innerText = parseFloat(invData.net_amount).toFixed(2);
                                }
                                const discHintCell = document.getElementById(`net-disc-${invData.id}`);
                                if (discHintCell && invData.discount !== undefined) {
                                    const dVal = parseFloat(invData.discount) || 0;
                                    if (dVal > 0) {
                                        discHintCell.innerText = `- ৳${dVal.toFixed(2)} disc.`;
                                        discHintCell.classList.remove('hidden');
                                    } else {
                                        discHintCell.classList.add('hidden');
                                    }
                                }

                                // Update checkbox
                                const chk = document.getElementById(`checkbox-${invData.id}`);
                                if (chk) {
                                    chk.dataset.amount = invData.due_amount;
                                }

                                // Sync structured checkout registry safely (no unescaped inline onclick interpolation)
                                if (typeof window.syncFeeCheckoutRegistryRow === 'function') {
                                    window.syncFeeCheckoutRegistryRow(invData);
                                }

                                // Update Adjust button data attributes
                                const adjBtn = document.getElementById(`adjust-btn-${invData.id}`);
                                if (adjBtn) {
                                    adjBtn.dataset.netAmount = invData.net_amount;
                                    adjBtn.dataset.dueAmount = invData.due_amount;
                                    adjBtn.dataset.paidAmount = invData.paid_amount;
                                    adjBtn.dataset.grossAmount = invData.amount;
                                    adjBtn.dataset.discountAmount = invData.discount;
                                }
                            });
                        }

                        // Update per-session & global summary badges reactively
                        if (data.session_summaries) {
                            window.dispatchEvent(new CustomEvent('fee-summaries-updated', { detail: data.session_summaries }));
                        } else if (data.summary) {
                            const billEl = document.getElementById('summaryTotalBill');
                            if (billEl) billEl.innerText = '৳ ' + data.summary.total_bill;

                            const dueEl = document.getElementById('summaryTotalDue');
                            if (dueEl) dueEl.innerText = '৳ ' + data.summary.total_due;

                            const paidEl = document.getElementById('summaryTotalPaid');
                            if (paidEl && data.summary.total_paid !== undefined) paidEl.innerText = '৳ ' + data.summary.total_paid;

                            const discWrap = document.getElementById('summaryDiscountWrapper');
                            const discEl = document.getElementById('summaryDiscount');
                            const discountVal = parseFloat(String(data.summary.total_discount).replace(/,/g, ''));
                            if (discountVal > 0) {
                                if (discWrap) discWrap.classList.remove('hidden');
                                if (discEl) discEl.innerText = '৳ ' + data.summary.total_discount;
                            } else if (discWrap) {
                                discWrap.classList.add('hidden');
                            }
                        }

                        if (typeof window.calculateSingleTotal === 'function') {
                            window.calculateSingleTotal();
                        }

                        this.isOpen = false;
                        showSuccess(data.message || 'Fee adjusted successfully.');
                    } else {
                        showDanger('Adjustment Failed', data.message || 'Unable to adjust fee.');
                    }
                } catch (err) {
                    console.error(err);
                    showDanger('Error', 'An error occurred while saving the adjustment.');
                } finally {
                    this.submitting = false;
                }
            }
        };
    }

    window.syncFeeCheckoutRegistryRow = function(invData) {
        const registry = window.getFeeCheckoutInvoices();
        const key = String(invData.id);
        if (!registry[key]) return;
        if (invData.amount !== undefined) registry[key].gross_amount = parseFloat(invData.amount).toFixed(2);
        if (invData.discount !== undefined) registry[key].prev_discount_amount = parseFloat(invData.discount).toFixed(2);
        if (invData.net_amount !== undefined) registry[key].net_amount = parseFloat(invData.net_amount).toFixed(2);
        if (invData.paid_amount !== undefined) registry[key].prev_paid_amount = parseFloat(invData.paid_amount).toFixed(2);
        if (invData.due_amount !== undefined) registry[key].due_amount = parseFloat(invData.due_amount).toFixed(2);
    };

    async function updateSingleFeeAmount(input) {
        const invoiceId = input.dataset.invoiceId;
        const categoryId = input.dataset.categoryId;
        const newAmount = parseFloat(input.value);
        const prevValue = input.dataset.prevValue;
        const spinner = document.getElementById('spinner-' + invoiceId);

        if (isNaN(newAmount) || newAmount < 0) {
            showDanger('Invalid Amount', 'Please enter a valid non-negative fee amount.');
            input.value = prevValue;
            return;
        }

        if (spinner) spinner.classList.remove('hidden');
        input.classList.add('opacity-60');

        try {
            const response = await fetch("{{ route('fees.custom_fee.update_inline') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    invoice_id: invoiceId,
                    amount: newAmount
                })
            });

            const data = await response.json();

            if (response.ok && data.success) {
                // Update all invoices returned in data.updated_invoices
                if (data.updated_invoices && data.updated_invoices.length > 0) {
                    data.updated_invoices.forEach(invData => {
                        // Update input in table
                        const rowInput = document.querySelector(`.single-due-input[data-invoice-id="${invData.id}"]`);
                        if (rowInput) {
                            rowInput.value = parseFloat(invData.due_amount).toFixed(2);
                            rowInput.dataset.prevValue = rowInput.value;
                        }

                        // Update net bill column
                        const netCell = document.getElementById(`net-bill-${invData.id}`);
                        if (netCell) {
                            netCell.innerText = parseFloat(invData.net_amount).toFixed(2);
                        }
                        const discHintCell = document.getElementById(`net-disc-${invData.id}`);
                        if (discHintCell && invData.discount !== undefined) {
                            const dVal = parseFloat(invData.discount) || 0;
                            if (dVal > 0) {
                                discHintCell.innerText = `- ৳${dVal.toFixed(2)} disc.`;
                                discHintCell.classList.remove('hidden');
                            } else {
                                discHintCell.classList.add('hidden');
                            }
                        }

                        // Update checkbox data-amount
                        const chk = document.getElementById(`checkbox-${invData.id}`);
                        if (chk) {
                            chk.dataset.amount = invData.due_amount;
                        }

                        // Sync structured checkout registry safely (no unescaped inline onclick interpolation)
                        if (typeof window.syncFeeCheckoutRegistryRow === 'function') {
                            window.syncFeeCheckoutRegistryRow(invData);
                        }
                    });
                }

                // Update per-session & global summary badges reactively
                if (data.session_summaries) {
                    window.dispatchEvent(new CustomEvent('fee-summaries-updated', { detail: data.session_summaries }));
                } else if (data.summary) {
                    const billEl = document.getElementById('summaryTotalBill');
                    if (billEl) billEl.innerText = '৳ ' + data.summary.total_bill;

                    const dueEl = document.getElementById('summaryTotalDue');
                    if (dueEl) dueEl.innerText = '৳ ' + data.summary.total_due;

                    const paidEl = document.getElementById('summaryTotalPaid');
                    if (paidEl && data.summary.total_paid !== undefined) paidEl.innerText = '৳ ' + data.summary.total_paid;

                    const discWrap = document.getElementById('summaryDiscountWrapper');
                    const discEl = document.getElementById('summaryDiscount');
                    const discountVal = parseFloat(String(data.summary.total_discount).replace(/,/g, ''));
                    if (discountVal > 0) {
                        if (discWrap) discWrap.classList.remove('hidden');
                        if (discEl) discEl.innerText = '৳ ' + data.summary.total_discount;
                    } else if (discWrap) {
                        discWrap.classList.add('hidden');
                    }
                }

                // Recalculate selected total if any checked
                if (typeof window.calculateSingleTotal === 'function') {
                    window.calculateSingleTotal();
                }

                // Visual highlight pulse on all inputs of this category
                document.querySelectorAll(`.single-due-input[data-category-id="${categoryId}"]`).forEach(inp => {
                    inp.classList.add('!border-themeGreen', '!bg-green-50/50', 'dark:!bg-green-950/30');
                    setTimeout(() => {
                        inp.classList.remove('!border-themeGreen', '!bg-green-50/50', 'dark:!bg-green-950/30');
                    }, 1500);
                });

                showSuccess(data.message || 'Custom fee updated successfully.');
            } else {
                showDanger('Update Failed', data.message || 'Failed to update fee.');
                input.value = prevValue;
            }
        } catch (err) {
            console.error(err);
            showDanger('Error', 'An error occurred while updating the fee.');
            input.value = prevValue;
        } finally {
            if (spinner) spinner.classList.add('hidden');
            input.classList.remove('opacity-60');
        }
    }


    document.addEventListener('DOMContentLoaded', function() {
        const checkboxes = Array.from(document.querySelectorAll('.due-checkbox'));
        const pendingRows = Array.from(document.querySelectorAll('.pending-due-row'));
        const settledRows = Array.from(document.querySelectorAll('.settled-invoice-row'));
        const paymentRows = Array.from(document.querySelectorAll('.payment-history-row'));
        const selectAll = document.getElementById('selectAllDues');
        const bulkBar = document.getElementById('bulkPaymentBar');
        const bulkTotal = document.getElementById('bulkTotalDisplay');
        const headerSelectedPill = document.getElementById('headerSelectedPill');
        const headerSelectedDisplay = document.getElementById('headerSelectedDisplay');
        const pendingEmptyRow = document.getElementById('pendingSessionEmptyRow');
        const settledEmptyRow = document.getElementById('settledSessionEmptyRow');
        const paymentEmptyRow = document.getElementById('paymentSessionEmptyRow');
        const paymentCountLabel = document.getElementById('paymentHistoryCountLabel');

        let currentSessionKey = {{ \Illuminate\Support\Js::from((string) ($defaultSessionTab ?? 'all')) }};

        function getVisibleCheckboxes() {
            return checkboxes.filter((box) => {
                const row = box.closest('tr');
                return row && !row.classList.contains('hidden');
            });
        }

        function formatBdt(amount) {
            const num = Number(amount || 0);
            return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function calculateTotal() {
            const visibleBoxes = getVisibleCheckboxes();
            let total = 0;
            let checkedCount = 0;

            checkboxes.forEach((box) => {
                if (box.checked) {
                    total += parseFloat(box.dataset.amount || '0');
                    checkedCount++;
                }
            });

            const bulkCount = document.getElementById('bulkCountDisplay');
            if (bulkCount) bulkCount.innerText = String(checkedCount);
            if (bulkTotal) bulkTotal.innerText = total.toFixed(2);
            if (headerSelectedDisplay) headerSelectedDisplay.innerText = total.toFixed(2);

            if (bulkBar) {
                bulkBar.classList.toggle('hidden', checkedCount === 0);
            }
            if (headerSelectedPill) {
                headerSelectedPill.classList.toggle('hidden', checkedCount === 0);
            }

            if (selectAll) {
                if (currentSessionKey === 'all') {
                    selectAll.checked = false;
                    selectAll.disabled = true;
                } else {
                    selectAll.disabled = visibleBoxes.length === 0;
                    const visibleChecked = visibleBoxes.filter((b) => b.checked).length;
                    selectAll.checked = (visibleBoxes.length > 0 && visibleChecked === visibleBoxes.length);
                }
            }
        }

        function applyFeeSessionTabFilter(sessionKey) {
            currentSessionKey = String(sessionKey || 'all');

            // Reset selected invoices on tab change so cross-year checkout cannot happen (Option 4A)
            checkboxes.forEach((box) => {
                box.checked = false;
            });

            let visiblePending = 0;
            pendingRows.forEach((row) => {
                const match = currentSessionKey === 'all' || String(row.dataset.sessionId) === currentSessionKey;
                row.classList.toggle('hidden', !match);
                if (match) visiblePending++;
            });
            if (pendingEmptyRow) {
                pendingEmptyRow.classList.toggle('hidden', visiblePending > 0);
            }

            let visibleSettled = 0;
            settledRows.forEach((row) => {
                const match = currentSessionKey === 'all' || String(row.dataset.sessionId) === currentSessionKey;
                row.classList.toggle('hidden', !match);
                if (match) visibleSettled++;
            });
            if (settledEmptyRow) {
                settledEmptyRow.classList.toggle('hidden', visibleSettled > 0 || settledRows.length === 0);
            }

            let visiblePayments = 0;
            paymentRows.forEach((row) => {
                let sIds = [];
                let sTotals = {};
                try { sIds = JSON.parse(row.dataset.sessionIds || '[]'); } catch (e) {}
                try { sTotals = JSON.parse(row.dataset.sessionTotals || '{}'); } catch (e) {}
                const match = currentSessionKey === 'all' || sIds.map(String).includes(currentSessionKey);
                row.classList.toggle('hidden', !match);
                if (match) {
                    visiblePayments++;
                    const amtEl = row.querySelector('.receipt-amount-display');
                    if (amtEl) {
                        const rawAmt = currentSessionKey === 'all' ? (sTotals.all ?? '0.00') : (sTotals[currentSessionKey] ?? '0.00');
                        amtEl.textContent = formatBdt(rawAmt);
                    }
                }
            });
            if (paymentEmptyRow) {
                paymentEmptyRow.classList.toggle('hidden', visiblePayments > 0);
            }
            if (paymentCountLabel) {
                paymentCountLabel.textContent = `${visiblePayments} receipt(s)`;
            }

            calculateTotal();
        }

        window.calculateSingleTotal = calculateTotal;
        window.applyFeeSessionTabFilter = applyFeeSessionTabFilter;

        checkboxes.forEach((box) => {
            box.addEventListener('change', function () {
                if (this.checked && currentSessionKey === 'all') {
                    const checkedSessions = new Set(
                        checkboxes.filter((b) => b.checked).map((b) => String(b.dataset.sessionId || ''))
                    );
                    if (checkedSessions.size > 1) {
                        this.checked = false;
                        if (typeof showDanger === 'function') {
                            showDanger('Mixed Sessions Blocked', 'Please select a specific session tab to collect invoices from one academic year at a time.');
                        }
                        calculateTotal();
                        return;
                    }
                }
                calculateTotal();
            });
        });

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                if (currentSessionKey === 'all') {
                    this.checked = false;
                    return;
                }
                getVisibleCheckboxes().forEach((box) => {
                    box.checked = this.checked;
                });
                calculateTotal();
            });
        }

        if (pendingRows.length > 0 || settledRows.length > 0 || paymentRows.length > 0) {
            applyFeeSessionTabFilter(currentSessionKey);
        }
        
        // Listen for all page transition link clicks (pagination, switcher tabs, action buttons)
        document.addEventListener('click', function(e) {
            const link = e.target.closest('a');
            if (link && link.href && !link.href.startsWith('#') && link.getAttribute('target') !== '_blank' && !link.href.startsWith('javascript:')) {
                window.dispatchEvent(new CustomEvent('trigger-loader'));
            }
        });
        
        // Selected checkboxes now open UnifiedCollectionModal (no bare confirm submit)
        const bulkForm = document.getElementById('bulkPaymentForm');
        if (bulkForm) {
            bulkForm.onsubmit = function(e) {
                e.preventDefault();
                window.openUnifiedCollectionFromSelected();
            };
        }
    });

    function singleCollectionFilter() {
        return {
            activeDropdown: null,
            branchText: '{{ request('branch_id') ? ($branches->firstWhere('id', request('branch_id'))->branch_name ?? 'All Branches') : 'All Branches' }}',
            sessionText: '{{ request('session_year_id') ? ($sessions->firstWhere('id', request('session_year_id'))->session_name ?? 'All Sessions') : 'All Sessions' }}',
            classText: '{{ request('class_id') ? ($classes->firstWhere('id', request('class_id'))->class_name ?? 'All Classes') : 'All Classes' }}',
            sectionText: '{{ request('section_id') ? ($sections->firstWhere('id', request('section_id'))->section_name ?? 'All Sections') : 'All Sections' }}',
            
            form: {
                branch_id: '{{ request('branch_id', '') }}',
                session_year_id: '{{ request('session_year_id', '') }}',
                class_id: '{{ request('class_id', '') }}',
                section_id: '{{ request('section_id', '') }}'
            },
            
            selectBranch(id, name) {
                this.form.branch_id = id;
                this.branchText = name;
                this.activeDropdown = null;
            },
            selectSession(id, name) {
                this.form.session_year_id = id;
                this.sessionText = name;
                this.activeDropdown = null;
            },
            selectClass(id, name) {
                this.form.class_id = id;
                this.classText = name;
                this.activeDropdown = null;
            },
            selectSection(id, name) {
                this.form.section_id = id;
                this.sectionText = name;
                this.activeDropdown = null;
            }
        };
    }

    function bulkCollectionSetup() {
        return {
            activeDropdown: null,
            branchText: '{{ request('branch_id') ? ($branches->firstWhere('id', request('branch_id'))->branch_name ?? 'Choose Branch') : 'Choose Branch' }}',
            sessionText: '{{ request('session_year_id') ? ($sessions->firstWhere('id', request('session_year_id'))->session_name ?? 'Choose Session') : 'Choose Session' }}',
            classText: '{{ request('class_id') ? ($classes->firstWhere('id', request('class_id'))->class_name ?? 'Choose Class') : 'Choose Class' }}',
            sectionText: '{{ request('section_id') ? ($sections->firstWhere('id', request('section_id'))->section_name ?? 'Choose Section') : 'Choose Section' }}',
            categoryText: '{{ request('fee_category_id') ? ($categories->firstWhere('id', request('fee_category_id'))->name ?? 'Choose Category') : 'Choose Category' }}',
            monthText: '{{ request('fee_month') ?: 'Choose Month' }}',
            
            form: {
                branch_id: '{{ request('branch_id', '') }}',
                session_year_id: '{{ request('session_year_id', '') }}',
                class_id: '{{ request('class_id', '') }}',
                section_id: '{{ request('section_id', '') }}',
                fee_category_id: '{{ request('fee_category_id', '') }}',
                fee_month: '{{ request('fee_month', '') }}'
            },
            
            selectBranch(id, name) {
                this.form.branch_id = id;
                this.branchText = name;
                this.activeDropdown = null;
            },
            selectSession(id, name) {
                this.form.session_year_id = id;
                this.sessionText = name;
                this.activeDropdown = null;
            },
            selectClass(id, name) {
                this.form.class_id = id;
                this.classText = name;
                this.activeDropdown = null;
            },
            selectSection(id, name) {
                this.form.section_id = id;
                this.sectionText = name;
                this.activeDropdown = null;
            },
            selectCategory(id, name) {
                this.form.fee_category_id = id;
                this.categoryText = name;
                this.activeDropdown = null;
            },
            selectMonth(value, name) {
                this.form.fee_month = value;
                this.monthText = name;
                this.activeDropdown = null;
            }
        };
    }

    window.SERVER_TODAY_DHAKA = @json(\Carbon\Carbon::now('Asia/Dhaka')->toDateString());

    window.generateFeeIdempotencyKey = function(prefix = 'fee-col') {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return prefix + '-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    };

    window.parseIsoDateParts = function(raw) {
        if (typeof raw === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(raw)) {
            const parts = raw.split('-');
            const y = parseInt(parts[0], 10);
            const m = parseInt(parts[1], 10);
            const d = parseInt(parts[2], 10);
            if (y >= 1900 && y <= 2200 && m >= 1 && m <= 12 && d >= 1 && d <= 31) {
                return { y, m, d };
            }
        }
        const fallback = window.SERVER_TODAY_DHAKA || '2026-01-01';
        const fParts = fallback.split('-');
        return {
            y: parseInt(fParts[0], 10),
            m: parseInt(fParts[1], 10),
            d: parseInt(fParts[2], 10),
        };
    };

    if (typeof window.datePicker !== 'function') {
        window.datePicker = function(initialValue = '') {
            const pad = (n) => String(n).padStart(2, '0');
            const initParts = window.parseIsoDateParts(initialValue);
            const initFormatted = `${initParts.y}-${pad(initParts.m)}-${pad(initParts.d)}`;
            return {
                show: false,
                mOpen: false,
                formatted: initFormatted,
                year: initParts.y,
                month: initParts.m - 1,
                months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                blankDays: [],
                daysInMonth: [],
                init() {
                    this.calculateDays();
                },
                syncDate(val) {
                    const p = window.parseIsoDateParts(val);
                    this.year = p.y;
                    this.month = p.m - 1;
                    this.formatted = `${p.y}-${pad(p.m)}-${pad(p.d)}`;
                    this.calculateDays();
                },
                prevMonth() {
                    if (this.month === 0) {
                        this.month = 11;
                        this.year = (parseInt(this.year, 10) || initParts.y) - 1;
                    } else {
                        this.month -= 1;
                    }
                    this.calculateDays();
                },
                nextMonth() {
                    if (this.month === 11) {
                        this.month = 0;
                        this.year = (parseInt(this.year, 10) || initParts.y) + 1;
                    } else {
                        this.month += 1;
                    }
                    this.calculateDays();
                },
                calculateDays() {
                    const y = parseInt(this.year, 10) || initParts.y;
                    const firstDay = new Date(y, this.month, 1).getDay();
                    const totalDays = new Date(y, this.month + 1, 0).getDate();
                    this.blankDays = Array.from({ length: firstDay }, (_, i) => i + 1);
                    this.daysInMonth = Array.from({ length: totalDays }, (_, i) => i + 1);
                },
                selectDay(day) {
                    const y = parseInt(this.year, 10) || initParts.y;
                    this.formatted = `${y}-${pad(this.month + 1)}-${pad(day)}`;
                    this.show = false;
                },
                isSelected(day) {
                    const y = parseInt(this.year, 10) || initParts.y;
                    return this.formatted === `${y}-${pad(this.month + 1)}-${pad(day)}`;
                }
            };
        };
    }

    window.getFeeCheckoutInvoices = function() {
        if (window.__feeCheckoutInvoices && typeof window.__feeCheckoutInvoices === 'object') {
            return window.__feeCheckoutInvoices;
        }
        window.__feeCheckoutInvoices = {};
        const el = document.getElementById('feeCheckoutInvoicesData');
        if (el) {
            try {
                const parsed = JSON.parse(el.textContent || '{}');
                if (parsed && typeof parsed === 'object') {
                    window.__feeCheckoutInvoices = parsed;
                }
            } catch (err) {
                console.error('Failed to parse checkout registry:', err);
            }
        }
        return window.__feeCheckoutInvoices;
    };

    window.openUnifiedCollectionForInvoice = function(invoiceId) {
        const registry = window.getFeeCheckoutInvoices();
        const entry = registry[String(invoiceId)];
        if (!entry) {
            showAlert('Unable to load invoice checkout details. Please refresh the page.', 'Checkout Error');
            return;
        }
        const clone = JSON.parse(JSON.stringify(entry));
        window.dispatchEvent(new CustomEvent('open-unified-collection-modal', { detail: { items: [clone] } }));
    };

    window.openUnifiedCollectionFromSelected = function() {
        const registry = window.getFeeCheckoutInvoices();
        const checked = Array.from(document.querySelectorAll('.due-checkbox:checked'));
        if (checked.length === 0) {
            showAlert('Please select at least one pending invoice first.', 'No Invoices Selected');
            return;
        }
        const sessions = new Set(checked.map((b) => String(b.dataset.sessionId || '')));
        if (sessions.size > 1) {
            showDanger('Mixed Sessions Blocked', 'Please select invoices from one academic session at a time.');
            return;
        }
        const items = [];
        for (const box of checked) {
            const entry = registry[String(box.dataset.invoiceId || box.value)];
            if (entry) {
                items.push(JSON.parse(JSON.stringify(entry)));
            }
        }
        if (items.length === 0) {
            showAlert('Unable to load selected invoice details.', 'Checkout Error');
            return;
        }
        window.dispatchEvent(new CustomEvent('open-unified-collection-modal', { detail: { items } }));
    };

    window.clearSelectedDues = function() {
        document.querySelectorAll('.due-checkbox:checked').forEach((box) => {
            box.checked = false;
        });
        if (typeof window.calculateSingleTotal === 'function') {
            window.calculateSingleTotal();
        }
    };

    window.unifiedCollectionModalComponent = function() {
        return {
            isOpen: false,
            isSubmitting: false,
            canGrantDiscount: @json(auth()->check() && \App\Services\AdmissionInvoiceService::userCanGrantDiscount(auth()->user())),
            canAdjustLegacyFee: @json(auth()->check() && auth()->user()->hasAccess('fees.invoice.adjust')),
            items: [],
            allocationMode: 'lump_sum',
            paymentMethod: 'Cash',
            paymentMethods: ['Cash', 'bKash', 'Nagad', 'Bank', 'Rocket'],
            methodOpen: false,
            paymentDate: window.SERVER_TODAY_DHAKA,
            transactionId: '',
            note: '',
            idempotencyKey: '',
            errorMessage: '',
            fieldErrors: [],
            completedResult: null,

            init() {
                this.$watch('isOpen', (val) => {
                    document.body.classList.toggle('overflow-hidden', Boolean(val));
                });
            },

            toPaisa(val) {
                const parsed = parseFloat(String(val ?? '0').replace(/,/g, ''));
                if (isNaN(parsed)) return 0;
                return Math.round(parsed * 100);
            },

            formatMoney(paisa) {
                return (Math.max(0, Number(paisa || 0)) / 100).toFixed(2);
            },

            get primaryAdmissionInvoiceId() {
                const found = this.items.find((it) => Boolean(it.is_admission));
                return found ? found.invoice_id : null;
            },

            get modalTitle() {
                if (this.completedResult !== null) {
                    return this.completedResult.receipt_no ? 'Collection Complete' : 'Discount Applied';
                }
                if (this.items.length === 1) {
                    const only = this.items[0];
                    if (only.is_admission) {
                        return only.structure_type === 'promoted'
                            ? 'Collect Session & Annual Fee'
                            : 'Collect Admission Fee';
                    }
                    return 'Collect Fee Payment';
                }
                return `Collect Selected Fees (${this.items.length})`;
            },

            get modalSubtitle() {
                if (this.items.length === 1) {
                    const only = this.items[0];
                    return `${only.invoice_no} | ${only.is_admission ? only.structure_name : only.fee_title}`;
                }
                const admCount = this.items.filter((it) => it.is_admission).length;
                const legCount = this.items.length - admCount;
                const parts = [];
                if (admCount > 0) parts.push(`${admCount} package`);
                if (legCount > 0) parts.push(`${legCount} regular`);
                return `Unified checkout · ${parts.join(' + ')} invoice(s) on one receipt`;
            },

            get grandDuePaisa() {
                return this.items.reduce((sum, it) => sum + Math.max(0, this.toPaisa(it.due_amount)), 0);
            },

            get grandDiscountPaisa() {
                return this.items.reduce((sum, it) => sum + this.rowDiscountPaisa(it), 0);
            },

            get grandPayingPaisa() {
                return this.items.reduce((sum, it) => sum + this.rowPayingPaisa(it), 0);
            },

            get grandRemainingPaisa() {
                return Math.max(0, this.grandDuePaisa - this.grandDiscountPaisa - this.grandPayingPaisa);
            },

            get hasAnyPartialInstallment() {
                return this.items.some((it) => {
                    const pay = this.rowPayingPaisa(it);
                    const effDue = this.effectiveRowDuePaisa(it);
                    return pay > 0 && pay < effDue;
                });
            },

            get submitButtonLabel() {
                if (this.isSubmitting) return 'Processing...';
                if (this.grandDiscountPaisa > 0 && this.grandPayingPaisa > 0) return 'Apply Discount & Collect';
                if (this.grandDiscountPaisa > 0 && this.grandPayingPaisa === 0) return 'Apply Discount Only';
                return this.items.length > 1 ? 'Collect Selected Payments' : 'Confirm Payment';
            },

            // --- Shared & Legacy Row Math ---
            maxLegacyDiscountPaisa(item) {
                const netPaisa = Math.max(0, this.toPaisa(item.net_amount));
                const duePaisa = Math.max(0, this.toPaisa(item.due_amount));
                return Math.min(netPaisa, duePaisa);
            },

            rowDiscountPaisa(item) {
                if (item.is_admission) {
                    if (!this.canGrantDiscount) return 0;
                    const raw = Math.max(0, this.toPaisa(item.directDiscountInput));
                    return Math.min(raw, this.eligibleDiscountablePaisa(item));
                }
                if (!this.canAdjustLegacyFee) return 0;
                const raw = Math.max(0, this.toPaisa(item.discountInput));
                return Math.min(raw, this.maxLegacyDiscountPaisa(item));
            },

            effectiveRowDuePaisa(item) {
                return Math.max(0, this.toPaisa(item.due_amount) - this.rowDiscountPaisa(item));
            },

            rowPayingPaisa(item) {
                if (item.is_admission) {
                    if (item.allocationMode === 'lump_sum') {
                        return Math.max(0, this.toPaisa(item.lumpAmount));
                    }
                    return (item.heads || []).reduce((sum, h) => sum + Math.max(0, this.toPaisa(h.pay_input)), 0);
                }
                return Math.max(0, this.toPaisa(item.payInput));
            },

            rowDueAfterPaisa(item) {
                return Math.max(0, this.effectiveRowDuePaisa(item) - this.rowPayingPaisa(item));
            },

            onLegacyDiscountInput(item) {
                const raw = Math.max(0, this.toPaisa(item.discountInput));
                const maxDisc = this.maxLegacyDiscountPaisa(item);
                if (raw > maxDisc) {
                    item.discountInput = this.formatMoney(maxDisc);
                }
                const newEffDue = this.effectiveRowDuePaisa(item);
                const curPay = this.toPaisa(item.payInput);
                if (curPay === item.lastAutoDuePaisa || curPay > newEffDue) {
                    item.payInput = this.formatMoney(newEffDue);
                }
                item.lastAutoDuePaisa = newEffDue;
            },

            clearLegacyDiscount(item) {
                item.discountInput = '';
                item.discountReason = '';
                this.onLegacyDiscountInput(item);
            },

            // --- Admission / Session Package Row Math ---
            eligibleDiscountablePaisa(item) {
                return (item.heads || []).reduce((sum, h) => {
                    if (!h.is_discountable) return sum;
                    return sum + Math.max(0, this.toPaisa(h.due_amount));
                }, 0);
            },

            discountPriorityTier(h) {
                const cat = String(h.category_name || '').trim().toLowerCase();
                const head = String(h.head_name || '').trim().toLowerCase();
                if (cat === 'admission fee' || head === 'admission fee') return 1;
                if (cat === 'session fee' || head === 'session fee') return 2;
                return 3;
            },

            eligibleDiscountableHeads(item) {
                return (item.heads || [])
                    .filter((h) => Boolean(h.is_discountable) && this.toPaisa(h.due_amount) > 0)
                    .sort((a, b) => {
                        const tDiff = this.discountPriorityTier(a) - this.discountPriorityTier(b);
                        if (tDiff !== 0) return tDiff;
                        const sDiff = (Number(a.sort_order) || 0) - (Number(b.sort_order) || 0);
                        return sDiff !== 0 ? sDiff : (Number(a.id) - Number(b.id));
                    });
            },

            discountShareByHeadId(item) {
                const shares = {};
                let remaining = this.rowDiscountPaisa(item);
                if (remaining <= 0) return shares;
                for (const h of this.eligibleDiscountableHeads(item)) {
                    if (remaining <= 0) break;
                    const duePaisa = Math.max(0, this.toPaisa(h.due_amount));
                    const take = Math.min(remaining, duePaisa);
                    if (take > 0) {
                        shares[h.id] = take;
                        remaining -= take;
                    }
                }
                return shares;
            },

            effectiveHeadDuePaisa(item, head) {
                const base = Math.max(0, this.toPaisa(head.due_amount));
                const disc = Number(this.discountShareByHeadId(item)[head.id] || 0);
                return Math.max(0, base - disc);
            },

            tuitionHeads(item) {
                return (item.heads || []).filter((h) => Boolean(h.is_tuition_head));
            },

            hasTuitionHead(item) {
                return this.tuitionHeads(item).length > 0;
            },

            tuitionHeadNames(item) {
                const names = this.tuitionHeads(item).map((h) => h.head_name).filter(Boolean);
                return names.length > 0 ? names.join(', ') : 'Monthly Tuition Fee';
            },

            pendingTuitionDuePaisa(item) {
                return this.tuitionHeads(item).reduce((sum, h) => sum + this.effectiveHeadDuePaisa(item, h), 0);
            },

            autoSplitMaxPaisa(item) {
                const effDue = this.effectiveRowDuePaisa(item);
                if (item.includeTuitionInAutoSplit || !this.hasTuitionHead(item)) {
                    return effDue;
                }
                return Math.max(0, effDue - this.pendingTuitionDuePaisa(item));
            },

            waterfallPreviewRows(item) {
                if (item.allocationMode !== 'lump_sum') return [];
                let remaining = Math.max(0, this.toPaisa(item.lumpAmount));
                const sorted = [...(item.heads || [])].sort((a, b) => {
                    const orderDiff = (Number(a.sort_order) || 0) - (Number(b.sort_order) || 0);
                    return orderDiff !== 0 ? orderDiff : (Number(a.id) - Number(b.id));
                });
                return sorted
                    .map((h) => {
                        const duePaisa = this.effectiveHeadDuePaisa(item, h);
                        if (duePaisa <= 0) return null;
                        const excluded = Boolean(h.is_tuition_head) && !item.includeTuitionInAutoSplit;
                        let payPaisa = 0;
                        if (!excluded && remaining > 0) {
                            payPaisa = Math.min(remaining, duePaisa);
                            remaining -= payPaisa;
                        }
                        let status = 'Unpaid';
                        if (payPaisa >= duePaisa) status = 'Settled';
                        else if (payPaisa > 0) status = 'Partial';
                        return { id: h.id, sort_order: Number(h.sort_order) || 0, head_name: h.head_name, duePaisa, payPaisa, excluded, status };
                    })
                    .filter(Boolean);
            },

            onTuitionAutoSplitToggle(item) {
                const prevAuto = item.lastAutoEffectiveDuePaisa;
                const newMax = this.autoSplitMaxPaisa(item);
                const curLump = this.toPaisa(item.lumpAmount);
                if (!item.includeTuitionInAutoSplit) {
                    if (curLump === prevAuto || curLump > newMax) {
                        item.lumpAmount = this.formatMoney(newMax);
                    }
                } else if (curLump === prevAuto) {
                    item.lumpAmount = this.formatMoney(newMax);
                }
                item.lastAutoEffectiveDuePaisa = newMax;
            },

            onAdmissionDirectDiscountInput(item) {
                const rawEntered = Math.max(0, this.toPaisa(item.directDiscountInput));
                const cap = this.eligibleDiscountablePaisa(item);
                if (rawEntered > cap) {
                    item.directDiscountInput = this.formatMoney(cap);
                }
                const newAutoMax = this.autoSplitMaxPaisa(item);
                const curLump = this.toPaisa(item.lumpAmount);
                if (curLump === item.lastAutoEffectiveDuePaisa || curLump > newAutoMax) {
                    item.lumpAmount = this.formatMoney(newAutoMax);
                }
                item.lastAutoEffectiveDuePaisa = newAutoMax;

                item.heads = (item.heads || []).map((h) => {
                    const effHeadDue = this.effectiveHeadDuePaisa(item, h);
                    const curPay = this.toPaisa(h.pay_input);
                    return {
                        ...h,
                        pay_input: curPay > effHeadDue ? this.formatMoney(effHeadDue) : h.pay_input,
                    };
                });
            },

            applyAdmissionDiscountOnly(item) {
                item.lumpAmount = '0.00';
                item.heads = (item.heads || []).map((h) => ({ ...h, pay_input: '0.00' }));
            },

            clearAdmissionDiscount(item) {
                item.directDiscountInput = '';
                item.discountReason = '';
                this.onAdmissionDirectDiscountInput(item);
            },

            fillAdmissionFullDue(item) {
                const targetMax = this.autoSplitMaxPaisa(item);
                item.lastAutoEffectiveDuePaisa = targetMax;
                item.lumpAmount = this.formatMoney(targetMax);
                item.heads = (item.heads || []).map((h) => ({
                    ...h,
                    pay_input: this.formatMoney(this.effectiveHeadDuePaisa(item, h)),
                }));
            },

            // --- Modal Lifecycle ---
            open(detail) {
                const rawItems = Array.isArray(detail?.items) ? detail.items : [];
                const admOnlyCount = rawItems.filter((it) => Boolean(it.is_admission)).length;
                const autoExpandPackages = rawItems.length === 1 || admOnlyCount === 1;

                this.items = rawItems.map((raw) => {
                    const isAdm = Boolean(raw.is_admission);
                    const dueStr = this.formatMoney(this.toPaisa(raw.due_amount));
                    if (isAdm) {
                        const row = {
                            ...raw,
                            is_admission: true,
                            allocationMode: 'lump_sum',
                            includeTuitionInAutoSplit: true,
                            directDiscountInput: '',
                            discountReason: '',
                            lumpAmount: dueStr,
                            lastAutoEffectiveDuePaisa: this.toPaisa(dueStr),
                            expanded: autoExpandPackages,
                            heads: (Array.isArray(raw.heads) ? raw.heads : []).map((h) => ({
                                ...h,
                                pay_input: h.due_amount || '0.00',
                            })),
                        };
                        return row;
                    }
                    return {
                        ...raw,
                        is_admission: false,
                        discountInput: '',
                        discountReason: '',
                        payInput: dueStr,
                        lastAutoDuePaisa: this.toPaisa(dueStr),
                    };
                });

                this.paymentMethod = 'Cash';
                this.methodOpen = false;
                this.paymentDate = window.SERVER_TODAY_DHAKA;
                this.transactionId = '';
                this.note = '';
                this.idempotencyKey = window.generateFeeIdempotencyKey('ucm');
                this.errorMessage = '';
                this.fieldErrors = [];
                this.completedResult = null;
                this.isOpen = true;
            },

            removeItem(invoiceId) {
                if (this.items.length <= 1) return;
                this.items = this.items.filter((it) => it.invoice_id !== invoiceId);
            },

            handleClose() {
                if (this.completedResult !== null) {
                    this.refreshAfterSuccess();
                    return;
                }
                this.isOpen = false;
                this.methodOpen = false;
                document.body.classList.remove('overflow-hidden');
            },

            refreshAfterSuccess() {
                this.isOpen = false;
                window.dispatchEvent(new CustomEvent('trigger-loader'));
                window.location.reload();
            },

            setInlineError(msg, errorsObj = null) {
                this.errorMessage = msg || 'Unable to process fee collection.';
                if (errorsObj && typeof errorsObj === 'object') {
                    const flat = [];
                    Object.values(errorsObj).forEach((arr) => {
                        if (Array.isArray(arr)) {
                            arr.forEach((line) => flat.push(String(line)));
                        } else if (arr) {
                            flat.push(String(arr));
                        }
                    });
                    this.fieldErrors = [...new Set(flat)].slice(0, 6);
                } else {
                    this.fieldErrors = [];
                }
            },

            async submit() {
                if (this.isSubmitting || this.items.length === 0) return;
                this.errorMessage = '';
                this.fieldErrors = [];

                // Per-row validation
                for (const item of this.items) {
                    const label = item.invoice_no;
                    const discPaisa = this.rowDiscountPaisa(item);
                    const payPaisa = this.rowPayingPaisa(item);
                    const effDuePaisa = this.effectiveRowDuePaisa(item);

                    if (item.is_admission) {
                        const rawEnteredDisc = Math.max(0, this.toPaisa(item.directDiscountInput));
                        if (this.canGrantDiscount && rawEnteredDisc > this.eligibleDiscountablePaisa(item)) {
                            this.setInlineError(`Direct discount on ${label} cannot exceed eligible discountable due of ৳${this.formatMoney(this.eligibleDiscountablePaisa(item))}.`);
                            return;
                        }
                        const tuitionExcluded = item.allocationMode === 'lump_sum'
                            && this.hasTuitionHead(item)
                            && !item.includeTuitionInAutoSplit
                            && this.pendingTuitionDuePaisa(item) > 0;

                        if (payPaisa <= 0 && discPaisa <= 0) {
                            this.setInlineError(`Enter a paying amount or direct discount for ${label} (or remove it from checkout).`);
                            return;
                        }
                        if (item.allocationMode === 'lump_sum') {
                            if (payPaisa > this.autoSplitMaxPaisa(item)) {
                                this.setInlineError(tuitionExcluded
                                    ? `Paying amount on ${label} exceeds eligible non-tuition due of ৳${this.formatMoney(this.autoSplitMaxPaisa(item))}.`
                                    : `Paying amount on ${label} exceeds net collectible due of ৳${this.formatMoney(effDuePaisa)}.`);
                                return;
                            }
                        } else {
                            if (payPaisa > effDuePaisa) {
                                this.setInlineError(`Per-head total on ${label} exceeds net collectible due of ৳${this.formatMoney(effDuePaisa)}.`);
                                return;
                            }
                            for (const h of item.heads) {
                                const hp = this.toPaisa(h.pay_input);
                                const dp = this.effectiveHeadDuePaisa(item, h);
                                if (hp > dp) {
                                    this.setInlineError(`Amount for "${h.head_name}" (${label}) exceeds its due balance of ৳${this.formatMoney(dp)}.`);
                                    return;
                                }
                            }
                        }
                    } else {
                        const rawEnteredDisc = Math.max(0, this.toPaisa(item.discountInput));
                        if (this.canAdjustLegacyFee && rawEnteredDisc > this.maxLegacyDiscountPaisa(item)) {
                            this.setInlineError(`Discount on ${label} cannot exceed allowable reduction of ৳${this.formatMoney(this.maxLegacyDiscountPaisa(item))}.`);
                            return;
                        }
                        if (payPaisa <= 0 && discPaisa <= 0) {
                            this.setInlineError(`Enter a paying amount or discount for ${label} (or remove it from checkout).`);
                            return;
                        }
                        if (payPaisa > effDuePaisa) {
                            this.setInlineError(`Paying amount on ${label} cannot exceed due after discount (৳${this.formatMoney(effDuePaisa)}).`);
                            return;
                        }
                    }
                }

                const totalCash = this.grandPayingPaisa;
                const totalDisc = this.grandDiscountPaisa;
                if (totalCash <= 0 && totalDisc <= 0) {
                    this.setInlineError('Please enter at least one positive payment amount or discount.');
                    return;
                }

                let confirmMsg = `Collect ৳${this.formatMoney(totalCash)} across ${this.items.length} invoice(s) via ${this.paymentMethod} on ${this.paymentDate}?`;
                if (totalDisc > 0 && totalCash > 0) {
                    confirmMsg = `Apply ৳${this.formatMoney(totalDisc)} discount and collect ৳${this.formatMoney(totalCash)} across ${this.items.length} invoice(s) via ${this.paymentMethod}?`;
                } else if (totalDisc > 0 && totalCash === 0) {
                    confirmMsg = `Apply ৳${this.formatMoney(totalDisc)} discount (৳0.00 cash) across ${this.items.length} invoice(s)?`;
                }

                const ok = await showConfirm('Confirm Fee Collection', confirmMsg);
                if (!ok) return;

                let endpoint = "{{ route('fees.collection.store') }}";
                let payload = {};

                if (this.items.length === 1) {
                    const item = this.items[0];
                    const discPaisa = this.rowDiscountPaisa(item);
                    const payPaisa = this.rowPayingPaisa(item);

                    payload = {
                        invoice_id: item.invoice_id,
                        payment_method: totalCash > 0 ? this.paymentMethod : null,
                        payment_date: this.paymentDate,
                        transaction_id: this.transactionId || null,
                        note: this.note || null,
                        idempotency_key: this.idempotencyKey,
                    };

                    if (item.is_admission) {
                        if (discPaisa > 0 && this.canGrantDiscount) {
                            payload.direct_discount_amount = this.formatMoney(discPaisa);
                            payload.discount_reason = item.discountReason || null;
                        }
                        if (item.allocationMode === 'lump_sum') {
                            payload.pay_amount = this.formatMoney(payPaisa);
                            payload.include_tuition_in_auto_split = Boolean(item.includeTuitionInAutoSplit);
                        } else if (payPaisa > 0) {
                            const headMap = {};
                            for (const h of item.heads) {
                                const hp = this.toPaisa(h.pay_input);
                                if (hp > 0) headMap[h.id] = this.formatMoney(hp);
                            }
                            payload.head_allocations = headMap;
                        } else {
                            payload.pay_amount = '0.00';
                        }
                    } else {
                        payload.pay_amount = this.formatMoney(payPaisa);
                        if (discPaisa > 0 && this.canAdjustLegacyFee) {
                            payload.discount_amount = this.formatMoney(discPaisa);
                            payload.discount_reason = item.discountReason || null;
                        }
                    }
                } else {
                    endpoint = "{{ route('fees.collection.bulk_store') }}";
                    const invoiceIds = [];
                    const payingAmounts = {};
                    const discountAmounts = {};
                    const directDiscountAmounts = {};
                    const discountReasons = {};
                    const headAllocations = {};
                    const tuitionToggles = {};

                    for (const item of this.items) {
                        const id = item.invoice_id;
                        const discPaisa = this.rowDiscountPaisa(item);
                        const payPaisa = this.rowPayingPaisa(item);
                        invoiceIds.push(id);

                        if (item.is_admission) {
                            if (discPaisa > 0 && this.canGrantDiscount) {
                                directDiscountAmounts[id] = this.formatMoney(discPaisa);
                                if (item.discountReason) discountReasons[id] = item.discountReason;
                            }
                            if (item.allocationMode === 'lump_sum') {
                                payingAmounts[id] = this.formatMoney(payPaisa);
                                tuitionToggles[id] = Boolean(item.includeTuitionInAutoSplit);
                            } else if (payPaisa > 0) {
                                const headMap = {};
                                for (const h of item.heads) {
                                    const hp = this.toPaisa(h.pay_input);
                                    if (hp > 0) headMap[h.id] = this.formatMoney(hp);
                                }
                                headAllocations[id] = headMap;
                                payingAmounts[id] = this.formatMoney(payPaisa);
                            } else {
                                payingAmounts[id] = '0.00';
                            }
                        } else {
                            payingAmounts[id] = this.formatMoney(payPaisa);
                            if (discPaisa > 0 && this.canAdjustLegacyFee) {
                                discountAmounts[id] = this.formatMoney(discPaisa);
                                if (item.discountReason) discountReasons[id] = item.discountReason;
                            }
                        }
                    }

                    payload = {
                        invoice_ids: invoiceIds,
                        paying_amounts: payingAmounts,
                        payment_method: totalCash > 0 ? this.paymentMethod : null,
                        payment_date: this.paymentDate,
                        transaction_id: this.transactionId || null,
                        note: this.note || null,
                        idempotency_key: this.idempotencyKey,
                    };
                    if (Object.keys(discountAmounts).length > 0) payload.discount_amounts = discountAmounts;
                    if (Object.keys(directDiscountAmounts).length > 0) payload.direct_discount_amounts = directDiscountAmounts;
                    if (Object.keys(discountReasons).length > 0) payload.discount_reasons = discountReasons;
                    if (Object.keys(headAllocations).length > 0) payload.head_allocations = headAllocations;
                    if (Object.keys(tuitionToggles).length > 0) payload.include_tuition_in_auto_split = tuitionToggles;
                }

                this.isSubmitting = true;
                try {
                    const response = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify(payload),
                    });

                    const data = await response.json().catch(() => ({}));
                    if (response.ok && data.success) {
                        this.completedResult = {
                            message: data.message || 'Fee collection recorded successfully.',
                            receipt_no: data.receipt_no || data.master_receipt_no || null,
                            receipt_url: data.receipt_url || null,
                        };
                    } else {
                        this.setInlineError(data.message || `Request failed (HTTP ${response.status}).`, data.errors || null);
                    }
                } catch (err) {
                    console.error(err);
                    this.setInlineError('Network or server error while saving collection. Please retry safely.');
                } finally {
                    this.isSubmitting = false;
                }
            },
        };
    };
</script>
@endpush

@push('css')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush