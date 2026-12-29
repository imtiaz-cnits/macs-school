@extends('tyro-dashboard::layouts.admin')

@section('title', 'Fee Setup Management')

@push('styles')
<style>
    select option { background: #ffffff; color: #1f2937; }
    .dark select option { background: #0f1e2c; color: #ffffff; }
    .table th { background-color: transparent !important; }

    /* Print & PDF CSS - Optimized for A4 */
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        body * { visibility: hidden; }
        #printableTableArea, #printableTableArea * { visibility: visible; }
        #printableTableArea { position: absolute; left: 0; top: 0; width: 100%; padding: 0; background: white; box-shadow: none; border: none; }
        .no-print { display: none !important; }
        
        .print-header { display: block !important; text-align: center; margin-bottom: 15px; font-weight: bold; font-size: 20px; color: black; }
        
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        
        th, td { 
            border: 1px solid #333 !important; 
            padding: 4px 6px !important; 
            color: black !important; 
            font-size: 11px !important; 
            line-height: 1.2 !important;
        }
        
        .text-lg, .text-sm, .text-xs { font-size: 11px !important; }
        .bg-blue-50, .bg-red-50 { background: transparent !important; }
        th { background-color: #f3f4f6 !important; -webkit-print-color-adjust: exact; }
    }
</style>
@endpush

@section('content')
<div class="w-full min-h-screen">
    
    <!-- Header Section -->
    <div class="mb-8 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Class-wise Fee Setup
            </h1>
            <p class="text-sm font-medium text-gray-555 dark:text-gray-400 mt-1">Assign, clone, and bulk-configure class fee amounts across academic sessions</p>
        </div>

        <div class="flex flex-wrap items-center gap-3 flex-shrink-0">
            @if(!empty($canReconcileMonthlyFees))
                <button type="button"
                        onclick="window.dispatchEvent(new CustomEvent('open-monthly-reconcile-modal'))"
                        class="h-11 px-5 bg-emerald-50 dark:bg-themeGreen/15 border-2 border-emerald-200 dark:border-themeGreen/40 hover:bg-themeGreen hover:border-themeGreen text-themeGreen hover:text-white font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center gap-2 active:scale-95">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    Reconcile Monthly Fees
                </button>
            @endif

            <button type="button"
                    onclick="window.dispatchEvent(new CustomEvent('open-copy-session-modal', { detail: {} }))"
                    @if($cloneableSources->isEmpty()) disabled title="No source session has active fee setups to copy yet" @endif
                    class="h-11 px-5 bg-white dark:bg-themeNavy border-2 border-themeBlue/30 dark:border-themeBlue/40 hover:border-themeBlue text-themeBlue font-black rounded-xl shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center gap-2 active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:translate-y-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                </svg>
                Copy from Session
            </button>

            <button type="button"
                    onclick="window.dispatchEvent(new CustomEvent('open-bulk-matrix-modal', { detail: {} }))"
                    class="h-11 px-5 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest inline-flex items-center gap-2 active:scale-95">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                </svg>
                Bulk Class Matrix
            </button>
        </div>
    </div>

    <!-- Alert Messages -->
    @if(session('success')) 
        <div class="mb-6 p-4 bg-green-50 dark:bg-green-950/20 border-l-4 border-themeGreen text-themeGreen dark:text-green-400 font-bold rounded-r-2xl shadow-sm text-sm no-print">
            {{ session('success') }}
        </div> 
    @endif
    @if(session('error')) 
        <div class="mb-6 p-4 bg-red-50 dark:bg-red-950/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 font-bold rounded-r-2xl shadow-sm text-sm no-print">
            {{ session('error') }}
        </div> 
    @endif
    @if($errors->any()) 
        <div class="mb-6 p-4 bg-red-50 dark:bg-red-950/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 font-bold rounded-r-2xl shadow-sm text-sm no-print">
            {{ $errors->first() }}
        </div> 
    @endif

    <!-- Form Panel Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 md:p-8 mb-8 relative no-print shadow-sm hover:shadow-md transition-all duration-300">
        <h3 class="text-sm font-black text-gray-800 dark:text-white uppercase tracking-wider mb-6 border-b border-gray-100 dark:border-white/[0.05] pb-3">Assign New Fee</h3>
        
        <form action="{{ route('fees.setup.store') }}" method="POST">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-6">
                
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Branch <span class="text-red-500 ml-0.5">*</span></label>
                    <div x-data="{ 
                        open: false, 
                        value: '', 
                        label: 'Select Branch',
                        items: [
                            @foreach($branches as $b)
                                { value: '{{ $b->id }}', label: '{{ $b->branch_name }}' },
                            @endforeach
                        ],
                        select(val, txt) {
                            this.value = val;
                            this.label = txt;
                            this.open = false;
                            let inp = this.$refs.hiddenInput;
                            inp.value = val;
                            inp.dispatchEvent(new Event('input', { bubbles: true }));
                            inp.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }" class="relative w-full text-gray-900 dark:text-white" @click.away="open = false">
                        <button type="button" @click="open = !open" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-4 h-4 text-gray-450 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" name="branch_id" x-ref="hiddenInput" value="" required>
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <template x-for="item in items" :key="item.value">
                                <button type="button" @click="select(item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="value == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="item.label"></span>
                                    <svg x-show="value == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
                
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Session <span class="text-red-500 ml-0.5">*</span></label>
                    <div x-data="{ 
                        open: false, 
                        value: '{{ $selectedSessionId !== 'all' ? $selectedSessionId : '' }}', 
                        label: '{{ $selectedSessionId !== 'all' ? addslashes($selectedSessionName) : 'Select Session' }}',
                        items: [
                            @foreach($sessions as $s)
                                { value: '{{ $s->id }}', label: '{{ addslashes($s->session_name) }}' },
                            @endforeach
                        ],
                        select(val, txt) {
                            this.value = val;
                            this.label = txt;
                            this.open = false;
                            let inp = this.$refs.hiddenInput;
                            inp.value = val;
                            inp.dispatchEvent(new Event('input', { bubbles: true }));
                            inp.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }" class="relative w-full text-gray-900 dark:text-white" @click.away="open = false">
                        <button type="button" @click="open = !open" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-4 h-4 text-gray-450 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" name="session_year_id" x-ref="hiddenInput" value="{{ $selectedSessionId !== 'all' ? $selectedSessionId : '' }}" required>
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <template x-for="item in items" :key="item.value">
                                <button type="button" @click="select(item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="value == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="item.label"></span>
                                    <svg x-show="value == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Class <span class="text-red-500 ml-0.5">*</span></label>
                    <div x-data="{ 
                        open: false, 
                        value: '', 
                        label: 'Select Class',
                        items: [
                            @foreach($classes as $c)
                                { value: '{{ $c->id }}', label: '{{ $c->class_name }}' },
                            @endforeach
                        ],
                        select(val, txt) {
                            this.value = val;
                            this.label = txt;
                            this.open = false;
                            let inp = this.$refs.hiddenInput;
                            inp.value = val;
                            inp.dispatchEvent(new Event('input', { bubbles: true }));
                            inp.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }" class="relative w-full text-gray-900 dark:text-white" @click.away="open = false">
                        <button type="button" @click="open = !open" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" name="class_id" x-ref="hiddenInput" value="" required>
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <template x-for="item in items" :key="item.value">
                                <button type="button" @click="select(item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="value == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="item.label"></span>
                                    <svg x-show="value == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Fee Category <span class="text-red-500 ml-0.5">*</span></label>
                    <div x-data="{ 
                        open: false, 
                        value: '', 
                        label: 'Select Category',
                        items: [
                            @foreach($categories as $cat)
                                { value: '{{ $cat->id }}', label: '{{ $cat->name }}' },
                            @endforeach
                        ],
                        select(val, txt) {
                            this.value = val;
                            this.label = txt;
                            this.open = false;
                            let inp = this.$refs.hiddenInput;
                            inp.value = val;
                            inp.dispatchEvent(new Event('input', { bubbles: true }));
                            inp.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }" class="relative w-full text-gray-900 dark:text-white" @click.away="open = false">
                        <button type="button" @click="open = !open" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" name="fee_category_id" x-ref="hiddenInput" value="" required>
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <template x-for="item in items" :key="item.value">
                                <button type="button" @click="select(item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="value == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="item.label"></span>
                                    <svg x-show="value == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Fee Month (Optional)</label>
                    <div x-data="{ 
                        open: false, 
                        value: '', 
                        label: '-- One Time / Yearly Fee --',
                        items: [
                            { value: '', label: '-- One Time / Yearly Fee --' },
                            { value: 'Monthly', label: 'Every Month (Tuition/Salary)' },
                            @foreach(['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as $month)
                                { value: '{{ $month }}', label: '{{ $month }}' },
                            @endforeach
                        ],
                        select(val, txt) {
                            this.value = val;
                            this.label = txt;
                            this.open = false;
                            let inp = this.$refs.hiddenInput;
                            inp.value = val;
                            inp.dispatchEvent(new Event('input', { bubbles: true }));
                            inp.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }" class="relative w-full text-gray-900 dark:text-white" @click.away="open = false">
                        <button type="button" @click="open = !open" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                            <span class="truncate" x-text="label"></span>
                            <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" name="fee_month" x-ref="hiddenInput" value="">
                        <div x-show="open" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" x-transition>
                            <template x-for="item in items" :key="item.value">
                                <button type="button" @click="select(item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="value === item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span x-text="item.label"></span>
                                    <svg x-show="value === item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Amount (৳) <span class="text-red-500 ml-0.5">*</span></label>
                    <input type="number" step="0.01" name="amount" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-bold text-red-500 dark:text-red-400 px-3 placeholder-gray-400" placeholder="0.00" required>
                </div>

                <div class="md:col-span-3 lg:col-span-2 flex items-end">
                    <button type="submit" class="w-full h-11 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest flex items-center justify-center gap-2 active:scale-95">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                        Set Fee Amount
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Data Logs List Card -->
    <div id="printableTableArea" x-data="feeTableFilter()" class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl shadow-sm hover:shadow-md transition-all duration-300 overflow-hidden">
        
        <div class="print-header hidden">
            School Fee Setup Details
            <p style="font-size: 12px; font-weight: normal; margin-top: 5px;">Session: {{ $selectedSessionName }} &nbsp;|&nbsp; Printed on: {{ date('d M Y') }}</p>
        </div>

        <!-- Session Filter Pill Bar -->
        <div class="px-6 pt-5 pb-4 border-b border-gray-100 dark:border-white/[0.05] bg-white dark:bg-themeNavy flex flex-wrap items-center justify-between gap-3 no-print">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-[10px] font-black tracking-widest text-gray-400 dark:text-gray-500 uppercase mr-1">Session Filter:</span>

                <a href="{{ route('fees.setup.index', ['session_year_id' => 'all']) }}"
                   class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-black tracking-wider transition-all {{ $selectedSessionId === 'all' ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'bg-gray-100/80 dark:bg-themeDark/60 text-gray-600 dark:text-gray-300 hover:bg-gray-200/70 dark:hover:bg-themeDark' }}">
                    <span>All Sessions</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono {{ $selectedSessionId === 'all' ? 'bg-white/20 text-white' : 'bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300' }}">{{ $totalAllSetupsCount }}</span>
                </a>

                @foreach($sessions as $sessionTab)
                    @php
                        $tabCount = $sessionSetupCounts[$sessionTab->id] ?? 0;
                        $isTabActive = ($selectedSessionId !== 'all' && (int) $selectedSessionId === (int) $sessionTab->id);
                    @endphp
                    <a href="{{ route('fees.setup.index', ['session_year_id' => $sessionTab->id]) }}"
                       class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-black tracking-wider transition-all {{ $isTabActive ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'bg-gray-100/80 dark:bg-themeDark/60 text-gray-600 dark:text-gray-300 hover:bg-gray-200/70 dark:hover:bg-themeDark' }}">
                        <span>{{ $sessionTab->session_name }}</span>
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono {{ $isTabActive ? 'bg-white/20 text-white' : ($tabCount === 0 ? 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300' : 'bg-white dark:bg-themeNavy text-gray-600 dark:text-gray-300') }}">{{ $tabCount }}</span>
                    </a>
                @endforeach
            </div>

            @if($selectedSessionId !== 'all')
                <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">
                    Showing <span class="font-black text-themeBlue">{{ $setups->count() }}</span> setup(s) for Session <span class="font-black text-gray-800 dark:text-white">{{ $selectedSessionName }}</span>
                </div>
            @endif
        </div>

        @if($selectedSessionId !== 'all' && $setups->isEmpty())
            <div class="mx-6 mt-5 p-4 rounded-2xl border border-themeBlue/25 bg-blue-50/60 dark:bg-themeBlue/10 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 no-print">
                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-themeBlue/15 text-themeBlue flex items-center justify-center flex-shrink-0 mt-0.5">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-black text-gray-900 dark:text-white">Session {{ $selectedSessionName }} has no fee setups configured yet</p>
                        <p class="text-xs font-medium text-gray-600 dark:text-gray-300 mt-0.5">Carry forward active fee rules from a previous session in one click or configure all 12 classes together using the Bulk Class Matrix. Admission Fee Structures are already global.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                    @if($cloneableSources->isNotEmpty())
                        <button type="button"
                                onclick="window.dispatchEvent(new CustomEvent('open-copy-session-modal', { detail: { target_session_id: '{{ $selectedSessionId }}' } }))"
                                class="h-10 px-4 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl text-[11px] uppercase tracking-widest shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all inline-flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                            Copy from {{ $cloneableSources->first()['session_name'] }} ({{ $cloneableSources->first()['active_setups_count'] }})
                        </button>
                    @endif
                    <button type="button"
                            onclick="window.dispatchEvent(new CustomEvent('open-bulk-matrix-modal', { detail: { session_year_id: '{{ $selectedSessionId }}' } }))"
                            class="h-10 px-4 bg-white dark:bg-themeNavy border-2 border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 hover:border-themeBlue hover:text-themeBlue font-black rounded-xl text-[11px] uppercase tracking-widest transition-all">
                        Open Bulk Matrix
                    </button>
                </div>
            </div>
        @endif

        <div class="p-6 border-b border-gray-100 dark:border-white/[0.05] flex flex-col md:flex-row justify-between items-start md:items-center gap-3 md:gap-4 bg-gray-50/30 dark:bg-themeDark/30">
            <h3 class="text-sm font-black text-gray-800 dark:text-white uppercase tracking-wider">Current Fee Assignments</h3>
            
            <div class="grid grid-cols-2 sm:flex sm:flex-row items-center gap-2.5 sm:gap-3 w-full md:w-auto no-print">
                <!-- Category Filter Dropdown -->
                <div class="relative col-span-1 order-1 w-full sm:w-56 min-w-0" @click.away="filterDropdownOpen = false">
                    <button type="button" 
                            @click="filterDropdownOpen = !filterDropdownOpen" 
                            class="w-full h-11 px-3 bg-white dark:bg-themeDark border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                        <span class="flex items-center gap-2 truncate">
                            <svg class="w-3.5 h-3.5 text-themeBlue flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                            </svg>
                            <span class="truncate" x-text="filterCategoryId === 'all' ? 'All Categories' : filterCategoryName"></span>
                        </span>
                        <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 transition-transform duration-200" :class="filterDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div x-show="filterDropdownOpen" 
                         x-cloak 
                         class="absolute left-0 z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-60 overflow-y-auto" 
                         x-transition>
                        <button type="button" 
                                @click="selectCategory('all', 'All Categories')" 
                                class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" 
                                :class="filterCategoryId === 'all' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                            <span>All Categories</span>
                            <template x-if="filterCategoryId === 'all'">
                                <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </template>
                        </button>
                        @foreach($categories as $category)
                            <button type="button" 
                                    @click="selectCategory('{{ $category->id }}', '{{ addslashes($category->name) }}')" 
                                    class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" 
                                    :class="filterCategoryId == '{{ $category->id }}' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                <span>{{ $category->name }}</span>
                                <template x-if="filterCategoryId == '{{ $category->id }}'">
                                    <svg class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </template>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Search Input -->
                <div class="relative col-span-2 order-3 sm:order-2 w-full sm:flex-1 sm:w-64">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>
                    <input type="text" id="searchTableInput" x-model="searchQuery" @input="applyFilter()" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-white dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-semibold text-gray-700 dark:text-gray-250 pl-10 pr-3 placeholder-gray-400" placeholder="Search Branch, Class, Fee...">
                </div>
                
                <button onclick="window.print()" class="col-span-1 order-2 sm:order-3 w-full sm:w-auto inline-flex items-center justify-center bg-gray-800 hover:bg-gray-900 dark:bg-gray-700 dark:hover:bg-gray-600 text-white text-xs font-black rounded-xl px-3 sm:px-4 h-11 uppercase tracking-widest transition-all hover:-translate-y-0.5 active:scale-95 shadow-sm whitespace-nowrap">
                    <svg class="w-4 h-4 mr-1.5 sm:mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    Print / PDF
                </button>
            </div>
        </div>

        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 overflow-x-auto">
            <table class="w-full text-left border-collapse table">
                <thead>
                    <tr class="!bg-transparent">
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">Branch</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">Session</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">Class</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">Fee Name</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">Month</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em] text-right">Amount (৳)</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em] text-right no-print w-36">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700" id="feeSetupTableBody">
                    @forelse($setups as $setup)
                    @php $setupInvoiceCount = $invoiceCountsBySetup[$setup->id] ?? 0; @endphp
                    <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors border-b border-gray-100 dark:border-white/[0.04]" data-category-id="{{ $setup->fee_category_id }}">
                        <td class="py-4 px-4 font-bold text-gray-600 dark:text-gray-450 text-sm">{{ $setup->branch->branch_name ?? 'N/A' }}</td>
                        <td class="py-4 px-4 font-bold text-gray-600 dark:text-gray-450 text-sm">{{ $setup->sessionYear->session_name ?? 'N/A' }}</td>
                        <td class="py-4 px-4 font-bold text-gray-900 dark:text-gray-100 text-sm">{{ $setup->schoolClass->class_name ?? 'N/A' }}</td>
                        <td class="py-4 px-4 font-bold text-gray-900 dark:text-gray-100 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <span>{{ $setup->category->name }}</span>
                                @if($setupInvoiceCount > 0)
                                    <span class="no-print inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/25" title="Protected in Bulk Matrix because {{ $setupInvoiceCount }} invoice(s) already reference this setup">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                        Invoiced ({{ $setupInvoiceCount }})
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="py-4 px-4">
                            @if($setup->fee_month)
                                <span class="bg-blue-50 dark:bg-blue-950/20 text-themeBlue dark:text-blue-400 text-[10px] font-black uppercase tracking-wider rounded-lg inline-block px-3 py-1">{{ strtoupper($setup->fee_month) }}</span>
                            @else
                                <span class="text-gray-400 italic text-sm font-semibold">One Time</span>
                            @endif
                        </td>
                        <td class="py-4 px-4 text-right font-black text-themeRed dark:text-red-400 text-sm font-mono">
                            {{ number_format($setup->amount, 2) }}
                        </td>
                        <td class="py-4 px-4 text-right no-print">
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" @click="$dispatch('open-edit-modal', {
                                    id: '{{ $setup->id }}',
                                    branch_id: '{{ $setup->branch_id }}',
                                    branch_name: '{{ addslashes($setup->branch->branch_name ?? '') }}',
                                    session_year_id: '{{ $setup->session_year_id }}',
                                    session_name: '{{ addslashes($setup->sessionYear->session_name ?? '') }}',
                                    class_id: '{{ $setup->class_id }}',
                                    class_name: '{{ addslashes($setup->schoolClass->class_name ?? '') }}',
                                    fee_category_id: '{{ $setup->fee_category_id }}',
                                    category_name: '{{ addslashes($setup->category->name ?? '') }}',
                                    fee_month: '{{ $setup->fee_month ?? '' }}',
                                    amount: '{{ $setup->amount }}'
                                })" class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue" title="Edit Assignment">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                                <form action="{{ route('fees.setup.destroy', $setup->id) }}" method="POST" class="inline" onsubmit="return confirmDelete(event);">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="action-btn text-red-650 hover:text-red-800 hover:border-red-600" title="Remove Assignment">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr id="emptyRow">
                        <td colspan="7" class="py-12 text-center text-gray-500 font-bold uppercase tracking-wider">No fee setups found. Assign a fee to a class above!</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Edit Modal -->
    <div x-data="editFeeSetupModal()" @open-edit-modal.window="openModal($event.detail)" x-show="isOpen" class="fixed inset-0 z-[9999] flex items-center justify-center p-4 overflow-y-auto no-print" x-cloak>
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-themeDark/40 backdrop-blur-md transition-opacity" @click="closeModal()"></div>
        
        <!-- Modal Content Container -->
        <div class="relative bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl w-full max-w-2xl p-6 md:p-8 shadow-2xl overflow-y-visible transform transition-all" x-show="isOpen" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 border-b border-gray-100 dark:border-white/[0.05] mb-6">
                <h3 class="text-sm font-black text-gray-800 dark:text-white uppercase tracking-wider flex items-center gap-2">
                    <svg class="w-5 h-5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    Edit Class-wise Fee
                </h3>
                <button @click="closeModal()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-250 transition-colors">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Form -->
            <form :action="`/fees/setup/${form.id}`" method="POST">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    
                    <!-- Branch -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Branch <span class="text-red-500 ml-0.5">*</span></label>
                        <div class="relative w-full text-gray-900 dark:text-white" @click.away="activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('branch')" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="branchText"></span>
                                <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <input type="hidden" name="branch_id" :value="form.branch_id" required>
                            <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-155 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto" x-transition>
                                <template x-for="item in branches" :key="item.value">
                                    <button type="button" @click="selectValue('branch_id', item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.branch_id == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span x-text="item.label"></span>
                                        <svg x-show="form.branch_id == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Session -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Session <span class="text-red-500 ml-0.5">*</span></label>
                        <div class="relative w-full text-gray-900 dark:text-white" @click.away="activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('session')" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="sessionText"></span>
                                <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <input type="hidden" name="session_year_id" :value="form.session_year_id" required>
                            <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto" x-transition>
                                <template x-for="item in sessions" :key="item.value">
                                    <button type="button" @click="selectValue('session_year_id', item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.session_year_id == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span x-text="item.label"></span>
                                        <svg x-show="form.session_year_id == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Class -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Class <span class="text-red-500 ml-0.5">*</span></label>
                        <div class="relative w-full text-gray-900 dark:text-white" @click.away="activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('class')" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="classText"></span>
                                <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <input type="hidden" name="class_id" :value="form.class_id" required>
                            <div x-show="activeDropdown === 'class'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-155 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto" x-transition>
                                <template x-for="item in classes" :key="item.value">
                                    <button type="button" @click="selectValue('class_id', item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.class_id == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span x-text="item.label"></span>
                                        <svg x-show="form.class_id == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Fee Category -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Fee Category <span class="text-red-500 ml-0.5">*</span></label>
                        <div class="relative w-full text-gray-900 dark:text-white" @click.away="activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('category')" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="categoryText"></span>
                                <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <input type="hidden" name="fee_category_id" :value="form.fee_category_id" required>
                            <div x-show="activeDropdown === 'category'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto" x-transition>
                                <template x-for="item in categories" :key="item.value">
                                    <button type="button" @click="selectValue('fee_category_id', item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.fee_category_id == item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span x-text="item.label"></span>
                                        <svg x-show="form.fee_category_id == item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Fee Month -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Fee Month (Optional)</label>
                        <div class="relative w-full text-gray-900 dark:text-white" @click.away="activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('month')" class="w-full h-11 px-3 bg-gray-55/50 dark:bg-themeNavy border-2 border-gray-100 dark:border-gray-800 rounded-xl flex items-center justify-between text-sm font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="monthText"></span>
                                <svg class="w-4 h-4 text-gray-455 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <input type="hidden" name="fee_month" :value="form.fee_month">
                            <div x-show="activeDropdown === 'month'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-150 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-48 overflow-y-auto" x-transition>
                                <template x-for="item in months" :key="item.value">
                                    <button type="button" @click="selectValue('fee_month', item.value, item.label)" class="w-full flex items-center justify-between px-4 py-2.5 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="form.fee_month === item.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span x-text="item.label"></span>
                                        <svg x-show="form.fee_month === item.value" class="w-3.5 h-3.5 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Amount -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Amount (৳) <span class="text-red-500 ml-0.5">*</span></label>
                        <input type="number" step="0.01" name="amount" x-model="form.amount" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-bold text-red-500 dark:text-red-400 px-3 placeholder-gray-400" placeholder="0.00" required>
                    </div>

                </div>

                <!-- Footer Buttons -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-white/[0.05]">
                    <button type="button" @click="closeModal()" class="h-11 px-6 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-750 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-widest transition-all">
                        Cancel
                    </button>
                    <button type="submit" class="h-11 px-8 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest active:scale-95">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Copy from Session Modal -->
    <div x-data="copyFromSessionModal()" @open-copy-session-modal.window="openModal($event.detail || {})" @keydown.escape.window="if (isOpen) closeModal()" x-show="isOpen" class="fixed inset-0 z-[9999] flex items-center justify-center p-4 no-print" x-cloak>
        <div class="fixed inset-0 bg-themeDark/40 backdrop-blur-md transition-opacity" @click="closeModal()"></div>

        <div class="relative bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] rounded-3xl w-full max-w-2xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden transform transition-all"
             x-show="isOpen"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

            <!-- Sticky Modal Header -->
            <div class="flex-shrink-0 flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/30">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-black text-gray-900 dark:text-white tracking-tight truncate">Copy Fee Setups from Session</h3>
                        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 truncate">Carry forward active class fee structures atomically without duplicating existing slots</p>
                    </div>
                </div>
                <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/[0.06] transition-colors flex-shrink-0 ml-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Scrollable Modal Body -->
            <div class="flex-1 min-h-0 overflow-y-auto px-6 py-5 space-y-4">
                <!-- Source, Target & Branch Selectors (Compact 3-Col Row) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <!-- Source Session -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Source Session <span class="text-red-500">*</span></label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'source') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('source')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="sourceSessionLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'source'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <template x-for="src in cloneableSources" :key="src.id">
                                    <button type="button" @click="selectSource(String(src.id))" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="sourceSessionId == String(src.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="src.label"></span>
                                        <svg x-show="sourceSessionId == String(src.id)" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Target Session -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Target Session <span class="text-red-500">*</span></label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'target') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('target')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="targetSessionLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'target'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <template x-for="sess in sessions" :key="sess.value">
                                    <button type="button" @click="selectTarget(sess.value)" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="targetSessionId == sess.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="sess.label + ' (' + sess.count + ' existing)'"></span>
                                        <svg x-show="targetSessionId == sess.value" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Branch Scope -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Branch Scope</label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'branch') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('branch')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="branchLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <button type="button" @click="selectBranch('')" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="branchId === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                    <span>All Branches</span>
                                    <svg x-show="branchId === ''" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                                <template x-for="br in branches" :key="br.value">
                                    <button type="button" @click="selectBranch(br.value)" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="branchId == br.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="br.label"></span>
                                        <svg x-show="branchId == br.value" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Categories Selection -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Scheduled Fee Categories</label>
                        <button type="button" @click="toggleAllScheduled()" class="text-[11px] font-bold text-themeBlue hover:underline" x-text="selectedCategoryIds.length === scheduledCategories.length ? 'Unselect All' : 'Select All'"></button>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <template x-for="cat in scheduledCategories" :key="cat.id">
                            <label class="flex items-center gap-2 px-3 py-2 rounded-xl border-2 cursor-pointer transition-all text-xs font-bold select-none"
                                   :class="selectedCategoryIds.includes(cat.id) ? 'border-themeBlue/40 bg-blue-50/60 dark:bg-themeBlue/10 text-gray-900 dark:text-white' : 'border-gray-200/80 dark:border-gray-800 bg-gray-50/40 dark:bg-themeDark/40 text-gray-500 dark:text-gray-400'">
                                <input type="checkbox" :value="cat.id" :checked="selectedCategoryIds.includes(cat.id)" @change="toggleCategory(cat.id)" class="sr-only">
                                <span class="w-4 h-4 rounded-md border-2 flex items-center justify-center flex-shrink-0 transition-all"
                                      :class="selectedCategoryIds.includes(cat.id) ? 'bg-themeBlue border-themeBlue text-white' : 'bg-white dark:bg-themeDark border-gray-300 dark:border-gray-600 text-transparent'">
                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <span class="truncate" x-text="cat.name"></span>
                            </label>
                        </template>
                    </div>

                    <!-- Optional Legacy Admission Fee Toggle -->
                    <div x-show="admissionCategory !== null" class="mt-2.5 p-3 rounded-2xl border border-amber-200/80 dark:border-amber-500/25 bg-amber-50/60 dark:bg-amber-500/5">
                        <label class="flex items-start gap-2.5 cursor-pointer select-none">
                            <input type="checkbox" x-model="includeAdmissionFee" @change="schedulePreview()" class="sr-only">
                            <span class="w-4 h-4 mt-0.5 rounded-md border-2 flex items-center justify-center flex-shrink-0 transition-all"
                                  :class="includeAdmissionFee ? 'bg-amber-500 border-amber-500 text-white' : 'bg-white dark:bg-themeDark border-amber-400/80 dark:border-amber-500/50 text-transparent'">
                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </span>
                            <div>
                                <span class="text-xs font-black text-gray-800 dark:text-gray-100 block">Include Legacy Admission Fee Setup (Optional)</span>
                                <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Excluded by default because Admission Fee Structures are already global across all sessions.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Amount Adjustment -->
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Optional Fee Adjustment</label>
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" @click="setAdjustmentType('none')" class="h-9 rounded-xl text-[11px] font-black uppercase tracking-wider border-2 transition-all" :class="adjustmentType === 'none' ? 'border-themeBlue bg-blue-50/70 dark:bg-themeBlue/15 text-themeBlue' : 'border-gray-200/80 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-500 dark:text-gray-400'">
                            Exact Copy
                        </button>
                        <button type="button" @click="setAdjustmentType('flat')" class="h-9 rounded-xl text-[11px] font-black uppercase tracking-wider border-2 transition-all" :class="adjustmentType === 'flat' ? 'border-themeBlue bg-blue-50/70 dark:bg-themeBlue/15 text-themeBlue' : 'border-gray-200/80 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-500 dark:text-gray-400'">
                            Fixed (±৳)
                        </button>
                        <button type="button" @click="setAdjustmentType('percent')" class="h-9 rounded-xl text-[11px] font-black uppercase tracking-wider border-2 transition-all" :class="adjustmentType === 'percent' ? 'border-themeBlue bg-blue-50/70 dark:bg-themeBlue/15 text-themeBlue' : 'border-gray-200/80 dark:border-gray-800 bg-gray-50/50 dark:bg-themeDark text-gray-500 dark:text-gray-400'">
                            Percent (±%)
                        </button>
                    </div>

                    <div x-show="adjustmentType !== 'none'" x-cloak class="mt-2.5 flex items-center gap-3">
                        <input type="number" step="0.01" x-model="adjustmentValue" @input="schedulePreview()"
                               :placeholder="adjustmentType === 'flat' ? 'e.g. 50 or -20 (BDT)' : 'e.g. 10 or -5 (%)'"
                               class="w-full h-10 px-3 border-2 border-gray-200/80 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-bold text-gray-900 dark:text-white">
                        <span class="text-xs font-black text-gray-500 dark:text-gray-400 uppercase flex-shrink-0" x-text="adjustmentType === 'flat' ? 'BDT' : '%'"></span>
                    </div>
                </div>

                <!-- Live Preview Card -->
                <div class="p-3.5 rounded-2xl border border-gray-200/80 dark:border-white/[0.08] bg-gray-50/80 dark:bg-themeDark/60">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase">Live Copy Preview</span>
                        <span x-show="previewLoading" class="text-[11px] font-bold text-themeBlue">Calculating...</span>
                    </div>

                    <template x-if="previewLoading">
                        <div class="animate-pulse space-y-2 py-1">
                            <div class="h-4 w-3/4 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                            <div class="h-4 w-1/2 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div>
                        </div>
                    </template>

                    <template x-if="!previewLoading && previewError">
                        <div class="p-2.5 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-500/30 text-xs font-bold text-red-700 dark:text-red-300" x-text="previewError"></div>
                    </template>

                    <template x-if="!previewLoading && !previewError && preview">
                        <div>
                            <div class="grid grid-cols-3 gap-2 mb-2.5">
                                <div class="p-2 rounded-xl bg-white dark:bg-themeNavy border border-gray-200/70 dark:border-white/[0.06] text-center">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-gray-400">Will Create</div>
                                    <div class="text-base font-black font-mono text-themeGreen" x-text="preview.will_create"></div>
                                </div>
                                <div class="p-2 rounded-xl bg-white dark:bg-themeNavy border border-gray-200/70 dark:border-white/[0.06] text-center">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-gray-400">Will Skip</div>
                                    <div class="text-base font-black font-mono text-gray-600 dark:text-gray-300" x-text="preview.will_skip_existing"></div>
                                </div>
                                <div class="p-2 rounded-xl bg-white dark:bg-themeNavy border border-gray-200/70 dark:border-white/[0.06] text-center">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-gray-400">Excluded Adm.</div>
                                    <div class="text-base font-black font-mono text-amber-600 dark:text-amber-400" x-text="preview.excluded_admission"></div>
                                </div>
                            </div>

                            <div x-show="preview.by_category && preview.by_category.length > 0" class="flex flex-wrap gap-1.5">
                                <template x-for="item in preview.by_category" :key="item.fee_category_id">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] text-gray-700 dark:text-gray-200">
                                        <span x-text="item.category_name + ':'"></span>
                                        <span class="font-mono text-themeBlue font-black" x-text="'+' + item.will_create"></span>
                                        <span x-show="item.will_skip > 0" class="font-mono text-gray-400" x-text="'(' + item.will_skip + ' skip)'"></span>
                                    </span>
                                </template>
                            </div>
                        </div>
                    </template>

                    <p class="mt-2.5 pt-2 border-t border-gray-200/80 dark:border-white/[0.06] text-[11px] font-semibold text-gray-500 dark:text-gray-400 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-themeGreen flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        <span>Review-First Safety: Only fee setup rules are copied. No student invoices will be generated automatically.</span>
                    </p>
                </div>
            </div>

            <!-- Sticky Modal Footer -->
            <div class="flex-shrink-0 flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40">
                <button type="button" @click="closeModal()" class="h-10 px-5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-widest transition-all">
                    Cancel
                </button>
                <button type="button"
                        @click="executeClone()"
                        :disabled="submitting || previewLoading || !!previewError || !preview || preview.will_create === 0"
                        class="h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:translate-y-0">
                    <span x-show="!submitting" x-text="preview && preview.will_create > 0 ? ('Copy ' + preview.will_create + ' Fee Setup(s)') : 'Nothing New to Copy'"></span>
                    <span x-show="submitting">Copying...</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Bulk Class Matrix Modal -->
    <div x-data="bulkClassMatrixModal()" @open-bulk-matrix-modal.window="openModal($event.detail || {})" @keydown.escape.window="if (isOpen) closeModal()" x-show="isOpen" class="fixed inset-0 z-[9999] flex items-center justify-center p-4 no-print" x-cloak>
        <div class="fixed inset-0 bg-themeDark/40 backdrop-blur-md transition-opacity" @click="closeModal()"></div>

        <div class="relative bg-white dark:bg-themeNavy border border-gray-200/80 dark:border-white/[0.08] rounded-3xl w-full max-w-3xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden transform transition-all"
             x-show="isOpen"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

            <!-- Sticky Modal Header -->
            <div class="flex-shrink-0 flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] bg-gray-50/60 dark:bg-themeDark/30">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-themeBlue/10 text-themeBlue flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-black text-gray-900 dark:text-white tracking-tight truncate">Bulk Class &times; Fee Matrix Editor</h3>
                        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 truncate">Configure Play through Ten in a single grid. Classes with generated invoices are automatically lock-protected.</p>
                    </div>
                </div>
                <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/[0.06] transition-colors flex-shrink-0 ml-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Scrollable Modal Body -->
            <div class="flex-1 min-h-0 overflow-y-auto px-6 py-5 space-y-4">
                <!-- Scope Selectors (4 Rule-7 Dropdowns) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <!-- Branch -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Branch</label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'branch') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('branch')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="branchLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'branch'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <template x-for="br in branches" :key="br.value">
                                    <button type="button" @click="selectBranch(br.value)" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="branchId == br.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="br.label"></span>
                                        <svg x-show="branchId == br.value" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Session -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Session</label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'session') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('session')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="sessionLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'session'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <template x-for="sess in sessions" :key="sess.value">
                                    <button type="button" @click="selectSession(sess.value)" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="sessionYearId == sess.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="sess.label"></span>
                                        <svg x-show="sessionYearId == sess.value" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Fee Category -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Fee Category</label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'category') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('category')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="categoryLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'category'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <template x-for="cat in categories" :key="cat.id">
                                    <button type="button" @click="selectCategory(String(cat.id))" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="feeCategoryId == String(cat.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="cat.name"></span>
                                        <svg x-show="feeCategoryId == String(cat.id)" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Fee Month -->
                    <div>
                        <label class="text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 block">Fee Month</label>
                        <div class="relative w-full" @click.away="if (activeDropdown === 'month') activeDropdown = null">
                            <button type="button" @click.stop="toggleDropdown('month')" class="w-full h-10 px-3 bg-gray-50/70 dark:bg-themeDark border-2 border-gray-200/80 dark:border-gray-800 rounded-xl flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-left">
                                <span class="truncate" x-text="monthLabel"></span>
                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="activeDropdown === 'month'" x-cloak class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto" x-transition>
                                <template x-for="m in months" :key="m.value">
                                    <button type="button" @click="selectMonth(m.value)" class="w-full flex items-center justify-between px-3.5 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45 transition-colors" :class="feeMonth === m.value ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200'">
                                        <span class="truncate" x-text="m.label"></span>
                                        <svg x-show="feeMonth === m.value" class="w-3.5 h-3.5 text-themeBlue flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Fill Helper Bar -->
                <div class="p-3 rounded-2xl bg-gray-50/80 dark:bg-themeDark/50 border border-gray-200/70 dark:border-white/[0.06] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2 text-xs font-bold text-gray-600 dark:text-gray-300">
                        <span>Configured: <span class="font-mono font-black text-themeBlue" x-text="configuredCount + ' / ' + rows.length"></span></span>
                        <template x-if="lockedCount > 0">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-amber-100/80 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                <span x-text="lockedCount + ' Locked'"></span>
                            </span>
                        </template>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <input type="number" step="0.01" min="0" x-model="quickFillAmount" placeholder="Uniform ৳" class="w-full sm:w-32 h-9 px-3 border-2 border-gray-200/80 dark:border-gray-800 rounded-xl bg-white dark:bg-themeNavy focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue text-xs font-mono font-bold text-gray-900 dark:text-white">
                        <button type="button" @click="applyUniformAmount()" class="h-9 px-3.5 bg-white dark:bg-themeNavy border-2 border-themeBlue/30 hover:border-themeBlue text-themeBlue text-[10px] font-black uppercase tracking-widest rounded-xl transition-all flex-shrink-0">
                            Apply to Unlocked
                        </button>
                    </div>
                </div>

                <!-- Matrix Error Banner -->
                <div x-show="matrixError" x-cloak class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-500/30 text-xs font-bold text-red-700 dark:text-red-300" x-text="matrixError"></div>

                <!-- Class Grid Table (Play -> Ten) -->
                <div class="rounded-2xl border border-gray-200/80 dark:border-white/[0.06] overflow-hidden">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-gray-50 dark:bg-themeDark">
                            <tr>
                                <th class="border-b border-gray-200 dark:border-white/[0.08] py-2.5 px-4 text-[10px] font-black text-gray-400 uppercase tracking-[0.2em] w-14 text-center">SL</th>
                                <th class="border-b border-gray-200 dark:border-white/[0.08] py-2.5 px-4 text-[10px] font-black text-gray-400 uppercase tracking-[0.2em]">Class</th>
                                <th class="border-b border-gray-200 dark:border-white/[0.08] py-2.5 px-4 text-[10px] font-black text-gray-400 uppercase tracking-[0.2em]">Status</th>
                                <th class="border-b border-gray-200 dark:border-white/[0.08] py-2.5 px-4 text-[10px] font-black text-gray-400 uppercase tracking-[0.2em] text-right w-44">Amount (৳)</th>
                            </tr>
                        </thead>
                        <tbody x-show="loading" class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                            <template x-for="n in 6" :key="n">
                                <tr class="animate-pulse">
                                    <td class="py-3 px-4"><div class="h-4 w-6 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                    <td class="py-3 px-4"><div class="h-4 w-24 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                    <td class="py-3 px-4"><div class="h-4 w-28 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                                    <td class="py-3 px-4"><div class="h-9 w-32 ml-auto bg-gray-200 dark:bg-gray-700/60 rounded-xl"></div></td>
                                </tr>
                            </template>
                        </tbody>
                        <tbody x-show="!loading" class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                            <template x-for="(row, idx) in rows" :key="row.class_id">
                                <tr class="hover:bg-gray-50/60 dark:hover:bg-themeDark/30 transition-colors">
                                    <td class="py-2 px-4 text-center font-mono font-black text-xs text-gray-400" x-text="idx + 1"></td>
                                    <td class="py-2 px-4 text-sm font-bold text-gray-900 dark:text-gray-100" x-text="row.class_name"></td>
                                    <td class="py-2 px-4">
                                        <span x-show="row.is_locked" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/25">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            <span x-text="'Locked (' + row.invoices_count + ' inv)'"></span>
                                        </span>
                                        <span x-show="!row.is_locked && row.setup_id" class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-green-50 dark:bg-green-500/15 text-themeGreen dark:text-green-400">
                                            Configured
                                        </span>
                                        <span x-show="!row.is_locked && !row.setup_id" class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-gray-100 dark:bg-white/[0.06] text-gray-500 dark:text-gray-400">
                                            Not Set
                                        </span>
                                    </td>
                                    <td class="py-2 px-4 text-right">
                                        <input type="number" step="0.01" min="0"
                                               x-model="row.amount"
                                               :disabled="row.is_locked"
                                               :title="row.is_locked ? 'Protected because ' + row.invoices_count + ' invoice(s) already exist for this setup' : 'Enter fee amount for ' + row.class_name"
                                               placeholder="Leave blank to skip"
                                               class="w-36 h-9 px-3 text-right border-2 rounded-xl font-mono text-xs font-bold transition-all focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue"
                                               :class="row.is_locked ? 'bg-gray-100 dark:bg-themeDark/70 border-gray-200 dark:border-gray-800 text-gray-400 cursor-not-allowed' : 'bg-white dark:bg-themeDark border-gray-200/80 dark:border-gray-800 text-red-500 dark:text-red-400'">
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Sticky Modal Footer -->
            <div class="flex-shrink-0 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] bg-gray-50/70 dark:bg-themeDark/40">
                <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">Blank rows are skipped. Only fee setup rules are saved (no automatic invoice generation).</span>
                <div class="flex items-center gap-3 self-end sm:self-auto flex-shrink-0">
                    <button type="button" @click="closeModal()" class="h-10 px-5 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-widest transition-all">
                        Cancel
                    </button>
                    <button type="button"
                            @click="saveMatrix()"
                            :disabled="submitting || loading || rows.length === 0"
                            class="h-10 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed">
                        <span x-show="!submitting">Save Class Matrix</span>
                        <span x-show="submitting">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@if(!empty($canReconcileMonthlyFees))
    @php
        $reconSessionsPayload = $sessions->map(fn ($s) => ['id' => (string) $s->id, 'name' => (string) $s->session_name])->values();
        $reconBranchesPayload = $branches->map(fn ($b) => ['id' => (string) $b->id, 'name' => (string) $b->branch_name])->values();
        $reconClassesPayload = $classes->map(fn ($c) => ['id' => (string) $c->id, 'name' => (string) $c->class_name])->values();
    @endphp
    <div x-data="monthlyReconciliationModal({
             sessions: @js($reconSessionsPayload),
             branches: @js($reconBranchesPayload),
             classes: @js($reconClassesPayload),
             previewUrl: @js(route('fees.monthly_reconciliation.preview')),
             executeUrl: @js(route('fees.monthly_reconciliation.execute')),
             csrfToken: @js(csrf_token())
         })"
         @open-monthly-reconcile-modal.window="openModal()"
         @keydown.escape.window="if (isOpen && !isRunning) closeModal()">
        <template x-teleport="body">
            <div x-show="isOpen"
                 x-cloak
                 class="!m-0 fixed inset-0 w-screen h-screen z-[9999] flex items-center justify-center bg-themeDark/50 backdrop-blur-md p-4 no-print">
                <div @click.away="if (!isRunning) closeModal()"
                     class="bg-white dark:bg-themeNavy rounded-3xl border border-gray-100 dark:border-white/[0.08] shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden">
                    <!-- Sticky Header -->
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.06] flex items-start justify-between gap-4 flex-shrink-0">
                        <div>
                            <h3 class="text-base font-black text-gray-900 dark:text-white uppercase tracking-wider">Reconcile Monthly Fees</h3>
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mt-0.5">
                                Sync standalone Monthly Fee invoices to updated Fee Setup rates (clearing prior-session custom fee carry-over).
                            </p>
                        </div>
                        <button type="button" @click="closeModal()" :disabled="isRunning"
                                class="h-8 w-8 rounded-xl border border-gray-200 dark:border-white/[0.08] flex items-center justify-center text-gray-400 hover:text-rose-500 transition-colors flex-shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Scrollable Body -->
                    <div class="p-6 space-y-5 overflow-y-auto flex-1">
                        <!-- Scope Filters (Rule-7 Custom Alpine Dropdowns) -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                            <div class="relative" @click.away="if (activeDropdown === 'session') activeDropdown = null">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 px-1">Target Session</label>
                                <button type="button" @click="activeDropdown = activeDropdown === 'session' ? null : 'session'" :disabled="isRunning"
                                        class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark/40 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 text-left">
                                    <span class="truncate" x-text="labelFor('sessions', filters.session_year_id, 'Latest Session')"></span>
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="activeDropdown === 'session'" x-cloak x-transition
                                     class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto">
                                    <template x-for="opt in sessions" :key="'mr-s-' + opt.id">
                                        <button type="button" @click="selectFilter('session_year_id', opt.id)"
                                                :class="String(filters.session_year_id) === String(opt.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                class="w-full flex items-center justify-between px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45">
                                            <span x-text="'Session ' + opt.name"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div class="relative" @click.away="if (activeDropdown === 'branch') activeDropdown = null">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 px-1">Branch Scope</label>
                                <button type="button" @click="activeDropdown = activeDropdown === 'branch' ? null : 'branch'" :disabled="isRunning"
                                        class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark/40 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 text-left">
                                    <span class="truncate" x-text="labelFor('branches', filters.branch_id, 'All Branches')"></span>
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="activeDropdown === 'branch'" x-cloak x-transition
                                     class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto">
                                    <button type="button" @click="selectFilter('branch_id', '')"
                                            :class="filters.branch_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                            class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45">All Branches</button>
                                    <template x-for="opt in branches" :key="'mr-b-' + opt.id">
                                        <button type="button" @click="selectFilter('branch_id', opt.id)"
                                                :class="String(filters.branch_id) === String(opt.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45" x-text="opt.name"></button>
                                    </template>
                                </div>
                            </div>

                            <div class="relative" @click.away="if (activeDropdown === 'class') activeDropdown = null">
                                <label class="block text-[10px] font-black tracking-widest text-gray-500 dark:text-gray-400 uppercase mb-1.5 px-1">Class Scope</label>
                                <button type="button" @click="activeDropdown = activeDropdown === 'class' ? null : 'class'" :disabled="isRunning"
                                        class="w-full h-11 px-3.5 bg-gray-50/50 dark:bg-themeDark/40 border-2 border-gray-200 dark:border-white/[0.08] rounded-xl flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 text-left">
                                    <span class="truncate" x-text="labelFor('classes', filters.class_id, 'All Classes')"></span>
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="activeDropdown === 'class'" x-cloak x-transition
                                     class="absolute z-50 w-full mt-1.5 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.08] rounded-2xl shadow-xl py-1 max-h-52 overflow-y-auto">
                                    <button type="button" @click="selectFilter('class_id', '')"
                                            :class="filters.class_id === '' ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                            class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45">All Classes</button>
                                    <template x-for="opt in classes" :key="'mr-c-' + opt.id">
                                        <button type="button" @click="selectFilter('class_id', opt.id)"
                                                :class="String(filters.class_id) === String(opt.id) ? 'bg-indigo-50 dark:bg-themeBlue/10 text-themeBlue font-black' : 'text-gray-700 dark:text-gray-200 font-semibold'"
                                                class="w-full px-4 py-2 text-xs text-left hover:bg-gray-50 dark:hover:bg-themeDark/45" x-text="opt.name"></button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Option Checkboxes -->
                        <div class="flex flex-wrap gap-5 px-1">
                            <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-700 dark:text-gray-200">
                                <input type="checkbox" x-model="filters.include_new_admissions" @change="fetchPreview()" :disabled="isRunning"
                                       class="w-4 h-4 rounded border-gray-300 text-themeBlue focus:ring-themeBlue">
                                <span>Include brand-new (non-promoted) Unpaid invoices</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-700 dark:text-gray-200">
                                <input type="checkbox" x-model="filters.reopen_zero_cash_paid" @change="fetchPreview()" :disabled="isRunning"
                                       class="w-4 h-4 rounded border-gray-300 text-themeGreen focus:ring-themeGreen">
                                <span>Reopen zero-cash Paid waivers (paid_amount = 0.00)</span>
                            </label>
                        </div>

                        <!-- Safety Guarantee Notice -->
                        <div class="rounded-2xl border border-emerald-200/80 dark:border-themeGreen/30 bg-emerald-50/70 dark:bg-themeGreen/10 px-4 py-3 text-xs font-semibold text-gray-700 dark:text-gray-200">
                            Protected automatically: <strong class="text-themeGreen">Cancelled</strong> invoices, any invoice with <strong class="text-themeGreen">paid &gt; 0 / active payments</strong>, all <strong class="text-themeGreen">INV-SES-*</strong> packages, prior sessions, and <strong class="text-themeGreen" x-text="previewData ? (previewData.totals.preserved_exam_waivers_count + ' Exam/Term 0.00 waiver(s)') : 'Exam/Term 0.00 waivers'"></strong> remain untouched.
                        </div>

                        <!-- Error Alert -->
                        <div x-show="errorMessage !== ''" x-cloak
                             class="rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-950/30 px-4 py-3 text-xs font-bold text-rose-700 dark:text-rose-300"
                             x-text="errorMessage"></div>

                        <!-- Commit Result Banner -->
                        <div x-show="resultData !== null" x-cloak
                             class="rounded-2xl border border-emerald-200 dark:border-themeGreen/30 bg-emerald-50/90 dark:bg-themeGreen/15 px-4 py-3.5 flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-black text-themeGreen uppercase tracking-wider" x-text="resultData ? resultData.message : ''"></p>
                            <span class="font-mono text-xs font-black text-gray-700 dark:text-gray-200"
                                  x-text="resultData ? ('Updated: ' + resultData.updated_count + ' · Audit Logs: ' + resultData.logged_count + ' · Delta: ৳ ' + resultData.actual_net_delta) : ''"></span>
                        </div>

                        <!-- Skeleton Loading -->
                        <div x-show="isLoading" x-cloak class="space-y-4 animate-pulse">
                            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                                <div class="h-20 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                            </div>
                            <div class="h-32 rounded-2xl bg-gray-200 dark:bg-gray-700/50"></div>
                        </div>

                        <!-- KPI Summary Cards & Breakdown -->
                        <div x-show="!isLoading && previewData" x-cloak class="space-y-4">
                            <p x-show="resultData !== null" x-cloak
                               class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 px-1">
                                Preview snapshot before run &mdash; reconciliation completed with audit logs written.
                            </p>
                            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                                <div class="rounded-2xl border border-gray-200 dark:border-white/[0.08] bg-gray-50/70 dark:bg-themeDark/40 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">Eligible</div>
                                    <div class="text-xl font-black font-mono text-gray-900 dark:text-white mt-1" x-text="previewData ? previewData.totals.eligible_count : 0"></div>
                                    <div class="text-[10px] font-semibold text-gray-400 mt-0.5" x-text="previewData ? ('Synced: ' + previewData.totals.already_synced) : ''"></div>
                                </div>
                                <div class="rounded-2xl border border-indigo-200/70 dark:border-themeBlue/30 bg-indigo-50/60 dark:bg-themeBlue/10 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-themeBlue">Promoted Unpaid</div>
                                    <div class="text-xl font-black font-mono text-themeBlue mt-1" x-text="previewData ? previewData.totals.promoted_unpaid_count : 0"></div>
                                    <div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5" x-text="previewData ? ('Skip canc: ' + previewData.totals.skipped_cancelled) : ''"></div>
                                </div>
                                <div class="rounded-2xl border border-amber-200/80 dark:border-amber-500/30 bg-amber-50/60 dark:bg-amber-950/20 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300">Zero-Cash Paid</div>
                                    <div class="text-xl font-black font-mono text-amber-700 dark:text-amber-300 mt-1" x-text="previewData ? previewData.totals.promoted_zero_paid_count : 0"></div>
                                    <div class="text-[10px] font-semibold text-amber-600 dark:text-amber-400 mt-0.5">Reopen to Unpaid</div>
                                </div>
                                <div class="rounded-2xl border border-sky-200/80 dark:border-sky-500/30 bg-sky-50/60 dark:bg-sky-950/20 p-3.5">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-sky-700 dark:text-sky-300">New Adm Unpaid</div>
                                    <div class="text-xl font-black font-mono text-sky-700 dark:text-sky-300 mt-1" x-text="previewData ? previewData.totals.new_admission_unpaid_count : 0"></div>
                                    <div class="text-[10px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5" x-text="previewData ? ('Cash skip: ' + previewData.totals.skipped_cash_paid) : ''"></div>
                                </div>
                                <div class="rounded-2xl border border-emerald-200/80 dark:border-themeGreen/30 bg-emerald-50/70 dark:bg-themeGreen/10 p-3.5 col-span-2 lg:col-span-1">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-themeGreen">Net Delta</div>
                                    <div class="text-lg font-black font-mono text-themeGreen mt-1 whitespace-nowrap" x-text="previewData ? ('৳ ' + previewData.totals.net_delta) : '৳ 0.00'"></div>
                                    <div class="text-[10px] font-mono font-semibold text-gray-500 dark:text-gray-400 mt-0.5 whitespace-nowrap" x-text="previewData ? ('New: ৳ ' + previewData.totals.total_new_net) : ''"></div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-gray-200 dark:border-white/[0.08] overflow-x-auto">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-gray-50 dark:bg-themeDark/70 border-b border-gray-200 dark:border-white/[0.08]">
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 whitespace-nowrap">Branch | Class</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 whitespace-nowrap">Bucket</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Status</th>
                                            <th class="py-2.5 px-2 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-center whitespace-nowrap">Count</th>
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-right whitespace-nowrap">Old Net</th>
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-right whitespace-nowrap">New Net</th>
                                            <th class="py-2.5 px-3 text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400 text-right whitespace-nowrap">Delta</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-white/[0.06]">
                                        <template x-if="!previewData || previewData.rows.length === 0">
                                            <tr>
                                                <td colspan="7" class="py-8 text-center text-xs font-bold text-gray-500 dark:text-gray-400">
                                                    All matching standalone Monthly Fee invoices are already synced.
                                                </td>
                                            </tr>
                                        </template>
                                        <template x-for="(row, idx) in (previewData ? previewData.rows : [])" :key="'mr-row-' + idx">
                                            <tr class="hover:bg-gray-50/70 dark:hover:bg-themeDark/30">
                                                <td class="py-2 px-3 text-xs font-bold text-gray-800 dark:text-gray-100 whitespace-nowrap" x-text="row.branch_name + ' | ' + row.class_name"></td>
                                                <td class="py-2 px-2 text-[11px] font-semibold text-gray-600 dark:text-gray-300 whitespace-nowrap" x-text="row.bucket"></td>
                                                <td class="py-2 px-2 text-[11px] font-bold text-gray-600 dark:text-gray-300 text-center whitespace-nowrap" x-text="row.old_status"></td>
                                                <td class="py-2 px-2 text-xs font-mono font-bold text-gray-800 dark:text-gray-200 text-center" x-text="row.count"></td>
                                                <td class="py-2 px-3 text-xs font-mono text-gray-600 dark:text-gray-300 text-right whitespace-nowrap" x-text="'৳ ' + row.old_net"></td>
                                                <td class="py-2 px-3 text-xs font-mono font-bold text-gray-900 dark:text-white text-right whitespace-nowrap" x-text="'৳ ' + row.new_net"></td>
                                                <td class="py-2 px-3 text-xs font-mono font-black text-right whitespace-nowrap"
                                                    :class="String(row.delta).startsWith('-') ? 'text-amber-600 dark:text-amber-400' : 'text-themeGreen'"
                                                    x-text="'৳ ' + row.delta"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Sticky Footer -->
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3 flex-shrink-0 bg-gray-50/60 dark:bg-themeDark/30">
                        <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                            Dry-run makes zero changes until confirmed. Every updated invoice writes a FeeAdjustmentLog snapshot.
                        </span>
                        <div class="flex items-center gap-2.5">
                            <button type="button" @click="closeModal()" :disabled="isRunning"
                                    class="h-11 px-5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 text-xs font-black uppercase tracking-wider transition-all">
                                Close
                            </button>
                            <button type="button"
                                    @click="executeReconciliation()"
                                    :disabled="isLoading || isRunning || !previewData || Number((previewData.totals || {}).eligible_count || 0) === 0 || resultData !== null"
                                    :class="(!isRunning && isReconcileCompleted()) ? 'bg-emerald-600 dark:bg-themeGreen/80 text-white cursor-not-allowed opacity-90 shadow-sm' : 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-md hover:shadow-lg disabled:opacity-50 disabled:cursor-not-allowed'"
                                    class="h-11 px-6 rounded-xl text-xs font-black uppercase tracking-widest transition-all whitespace-nowrap inline-flex items-center justify-center gap-1.5">
                                <span x-show="!isRunning && !isReconcileCompleted()">Confirm &amp; Recalculate</span>
                                <span x-show="!isRunning && isReconcileCompleted()" x-cloak class="inline-flex items-center gap-1.5">
                                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    <span>Reconciled</span>
                                </span>
                                <span x-show="isRunning" x-cloak>Recalculating...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endif

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
<script>
    function feeTableFilter() {
        return {
            filterCategoryId: 'all',
            filterCategoryName: 'All Categories',
            filterDropdownOpen: false,
            searchQuery: '',

            selectCategory(id, name) {
                this.filterCategoryId = id;
                this.filterCategoryName = name;
                this.filterDropdownOpen = false;
                this.applyFilter();
            },

            applyFilter() {
                const tableBody = document.getElementById('feeSetupTableBody');
                if (!tableBody) return;
                const rows = tableBody.querySelectorAll('tr:not(#emptyRow):not(#noMatchRow)');
                const query = this.searchQuery ? this.searchQuery.toLowerCase().trim() : '';
                const catId = this.filterCategoryId;

                let visibleCount = 0;
                rows.forEach(row => {
                    const rowCatId = row.getAttribute('data-category-id');
                    const rowText = row.innerText.toLowerCase();

                    const matchesCat = (catId === 'all' || rowCatId == catId);
                    const matchesSearch = (!query || rowText.includes(query));

                    if (matchesCat && matchesSearch) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                });

                let noMatchRow = document.getElementById('noMatchRow');
                if (visibleCount === 0 && rows.length > 0) {
                    if (!noMatchRow) {
                        noMatchRow = document.createElement('tr');
                        noMatchRow.id = 'noMatchRow';
                        noMatchRow.innerHTML = `<td colspan="7" class="py-12 text-center text-gray-400 font-bold uppercase tracking-wider text-xs">No fee assignments match the selected category or search query.</td>`;
                        tableBody.appendChild(noMatchRow);
                    }
                    noMatchRow.style.display = '';
                } else if (noMatchRow) {
                    noMatchRow.style.display = 'none';
                }
            }
        };
    }

    async function confirmDelete(event) {
        event.preventDefault();
        const form = event.currentTarget;
        if (await showDanger('Remove Fee Assignment', 'Are you sure you want to remove this class fee setup? This might affect student billing logs.')) {
            form.submit();
        }
    }

    function editFeeSetupModal() {
        return {
            isOpen: false,
            branches: [],
            sessions: [],
            classes: [],
            categories: [],
            months: [
                { value: '', label: '-- One Time / Yearly Fee --' },
                { value: 'Monthly', label: 'Every Month (Tuition/Salary)' },
                { value: 'January', label: 'January' },
                { value: 'February', label: 'February' },
                { value: 'March', label: 'March' },
                { value: 'April', label: 'April' },
                { value: 'May', label: 'May' },
                { value: 'June', label: 'June' },
                { value: 'July', label: 'July' },
                { value: 'August', label: 'August' },
                { value: 'September', label: 'September' },
                { value: 'October', label: 'October' },
                { value: 'November', label: 'November' },
                { value: 'December', label: 'December' }
            ],
            form: {
                id: '',
                branch_id: '',
                session_year_id: '',
                class_id: '',
                fee_category_id: '',
                fee_month: '',
                amount: ''
            },
            branchText: 'Select Branch',
            sessionText: 'Select Session',
            classText: 'Select Class',
            categoryText: 'Select Category',
            monthText: '-- One Time / Yearly Fee --',
            activeDropdown: null,

            init() {
                this.branches = [
                    @foreach($branches as $b)
                        { value: '{{ $b->id }}', label: '{{ addslashes($b->branch_name) }}' },
                    @endforeach
                ];
                this.sessions = [
                    @foreach($sessions as $s)
                        { value: '{{ $s->id }}', label: '{{ addslashes($s->session_name) }}' },
                    @endforeach
                ];
                this.classes = [
                    @foreach($classes as $c)
                        { value: '{{ $c->id }}', label: '{{ addslashes($c->class_name) }}' },
                    @endforeach
                ];
                this.categories = [
                    @foreach($categories as $cat)
                        { value: '{{ $cat->id }}', label: '{{ addslashes($cat->name) }}' },
                    @endforeach
                ];
            },

            openModal(data) {
                this.form.id = data.id;
                this.form.branch_id = data.branch_id;
                this.form.session_year_id = data.session_year_id;
                this.form.class_id = data.class_id;
                this.form.fee_category_id = data.fee_category_id;
                this.form.fee_month = data.fee_month || '';
                this.form.amount = data.amount;

                this.branchText = data.branch_name;
                this.sessionText = data.session_name;
                this.classText = data.class_name;
                this.categoryText = data.category_name;
                
                const foundMonth = this.months.find(m => m.value === (data.fee_month || ''));
                this.monthText = foundMonth ? foundMonth.label : '-- One Time / Yearly Fee --';

                this.isOpen = true;
            },

            closeModal() {
                this.isOpen = false;
                this.activeDropdown = null;
            },

            toggleDropdown(name) {
                this.activeDropdown = this.activeDropdown === name ? null : name;
            },

            selectValue(field, val, text) {
                this.form[field] = val;
                const mapping = {
                    branch_id: 'branchText',
                    session_year_id: 'sessionText',
                    class_id: 'classText',
                    fee_category_id: 'categoryText',
                    fee_month: 'monthText'
                };
                if (mapping[field]) {
                    this[mapping[field]] = text;
                }
                this.activeDropdown = null;
            }
        };
    }

    function copyFromSessionModal() {
        const cloneableSourcesData = @js($cloneableSources->values()->all());
        const sessionsData = @js($sessions->map(fn($s) => [
            'value' => (string) $s->id,
            'label' => (string) $s->session_name,
            'count' => (int) ($sessionSetupCounts[$s->id] ?? 0),
        ])->values()->all());
        const branchesData = @js($branches->map(fn($b) => [
            'value' => (string) $b->id,
            'label' => (string) $b->branch_name,
        ])->values()->all());
        const categoriesData = @js($categories->map(fn($c) => [
            'id' => (int) $c->id,
            'name' => (string) $c->name,
            'lower' => strtolower(trim((string) $c->name)),
        ])->values()->all());
        const selectedPageSessionId = @js($selectedSessionId === 'all' ? '' : (string) $selectedSessionId);

        const scheduledCats = categoriesData.filter(c => c.lower !== 'fine' && c.lower !== 'admission fee');
        const admissionCat = categoriesData.find(c => c.lower === 'admission fee') || null;

        return {
            isOpen: false,
            activeDropdown: null,
            cloneableSources: cloneableSourcesData,
            sessions: sessionsData,
            branches: branchesData,
            scheduledCategories: scheduledCats,
            admissionCategory: admissionCat,

            sourceSessionId: '',
            targetSessionId: '',
            branchId: '',
            selectedCategoryIds: [],
            includeAdmissionFee: false,
            adjustmentType: 'none',
            adjustmentValue: '',

            previewLoading: false,
            previewError: '',
            preview: null,
            previewTimer: null,
            previewRequestSeq: 0,
            submitting: false,

            get sourceSessionLabel() {
                const found = this.cloneableSources.find(s => String(s.id) === String(this.sourceSessionId));
                return found ? found.label : 'Select Source Session';
            },

            get targetSessionLabel() {
                const found = this.sessions.find(s => String(s.value) === String(this.targetSessionId));
                return found ? `${found.label} (${found.count} existing)` : 'Select Target Session';
            },

            get branchLabel() {
                if (!this.branchId) return 'All Branches';
                const found = this.branches.find(b => String(b.value) === String(this.branchId));
                return found ? found.label : 'All Branches';
            },

            openModal(detail = {}) {
                if (!this.cloneableSources.length) {
                    showAlert('No source session has active fee setups to copy yet.', 'Nothing to Copy');
                    return;
                }

                this.sourceSessionId = detail.source_session_id
                    ? String(detail.source_session_id)
                    : String(this.cloneableSources[0].id);

                let resolvedTarget = '';
                if (detail.target_session_id && String(detail.target_session_id) !== this.sourceSessionId) {
                    resolvedTarget = String(detail.target_session_id);
                } else if (selectedPageSessionId && selectedPageSessionId !== this.sourceSessionId) {
                    resolvedTarget = selectedPageSessionId;
                } else {
                    const emptyDiff = this.sessions.find(s => s.value !== this.sourceSessionId && s.count === 0);
                    const anyDiff = this.sessions.find(s => s.value !== this.sourceSessionId);
                    resolvedTarget = emptyDiff ? emptyDiff.value : (anyDiff ? anyDiff.value : '');
                }

                this.targetSessionId = resolvedTarget;
                this.branchId = '';
                this.selectedCategoryIds = this.scheduledCategories.map(c => c.id);
                this.includeAdmissionFee = false;
                this.adjustmentType = 'none';
                this.adjustmentValue = '';
                this.activeDropdown = null;
                this.previewError = '';
                this.preview = null;
                this.isOpen = true;
                document.body.classList.add('overflow-hidden');

                this.fetchPreview();
            },

            closeModal() {
                this.isOpen = false;
                this.activeDropdown = null;
                document.body.classList.remove('overflow-hidden');
            },

            toggleDropdown(name) {
                this.activeDropdown = this.activeDropdown === name ? null : name;
            },

            selectSource(id) {
                this.sourceSessionId = String(id);
                this.activeDropdown = null;
                this.schedulePreview();
            },

            selectTarget(id) {
                this.targetSessionId = String(id);
                this.activeDropdown = null;
                this.schedulePreview();
            },

            selectBranch(id) {
                this.branchId = String(id);
                this.activeDropdown = null;
                this.schedulePreview();
            },

            toggleCategory(catId) {
                const idx = this.selectedCategoryIds.indexOf(catId);
                if (idx >= 0) {
                    this.selectedCategoryIds.splice(idx, 1);
                } else {
                    this.selectedCategoryIds.push(catId);
                }
                this.schedulePreview();
            },

            toggleAllScheduled() {
                if (this.selectedCategoryIds.length === this.scheduledCategories.length) {
                    this.selectedCategoryIds = [];
                } else {
                    this.selectedCategoryIds = this.scheduledCategories.map(c => c.id);
                }
                this.schedulePreview();
            },

            setAdjustmentType(type) {
                this.adjustmentType = type;
                if (type === 'none') {
                    this.adjustmentValue = '';
                }
                this.schedulePreview();
            },

            buildPayloadCategoryIds() {
                // If all scheduled categories are checked, omit explicit filter so backend clones all scheduled (+ admission if opted in)
                if (this.selectedCategoryIds.length === this.scheduledCategories.length) {
                    return [];
                }
                const ids = [...this.selectedCategoryIds];
                if (this.includeAdmissionFee && this.admissionCategory && !ids.includes(this.admissionCategory.id)) {
                    ids.push(this.admissionCategory.id);
                }
                return ids;
            },

            schedulePreview() {
                clearTimeout(this.previewTimer);
                this.previewTimer = setTimeout(() => this.fetchPreview(), 180);
            },

            async fetchPreview() {
                if (!this.sourceSessionId || !this.targetSessionId) {
                    this.preview = null;
                    this.previewError = 'Please select both a source session and a target session.';
                    return;
                }
                if (this.sourceSessionId === this.targetSessionId) {
                    this.preview = null;
                    this.previewError = 'Source session and target session must be different.';
                    return;
                }
                if (this.selectedCategoryIds.length === 0 && !this.includeAdmissionFee) {
                    this.preview = null;
                    this.previewError = 'Select at least one fee category to copy.';
                    return;
                }

                const reqId = ++this.previewRequestSeq;
                this.previewLoading = true;
                this.previewError = '';

                const params = new URLSearchParams();
                params.set('source_session_id', this.sourceSessionId);
                params.set('target_session_id', this.targetSessionId);
                if (this.branchId) {
                    params.set('branch_id', this.branchId);
                }
                params.set('include_admission_fee', this.includeAdmissionFee ? '1' : '0');
                params.set('adjustment_type', this.adjustmentType);
                params.set('adjustment_value', this.adjustmentType === 'none' ? '0' : (this.adjustmentValue === '' ? '0' : this.adjustmentValue));

                const catIds = this.buildPayloadCategoryIds();
                catIds.forEach(cid => params.append('category_ids[]', String(cid)));

                try {
                    const res = await fetch(`{{ route('fees.setup.copy_preview') }}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (reqId !== this.previewRequestSeq) return;

                    if (res.ok && data.success) {
                        this.preview = data.preview;
                        this.previewError = '';
                    } else {
                        this.preview = null;
                        this.previewError = data.message || 'Unable to preview copy operation.';
                    }
                } catch (err) {
                    if (reqId !== this.previewRequestSeq) return;
                    this.preview = null;
                    this.previewError = 'Network error while generating copy preview.';
                } finally {
                    if (reqId === this.previewRequestSeq) {
                        this.previewLoading = false;
                    }
                }
            },

            async executeClone() {
                if (this.submitting || !this.preview || this.preview.will_create === 0) return;

                this.submitting = true;
                try {
                    const payload = {
                        source_session_id: Number(this.sourceSessionId),
                        target_session_id: Number(this.targetSessionId),
                        branch_id: this.branchId ? Number(this.branchId) : null,
                        category_ids: this.buildPayloadCategoryIds(),
                        include_admission_fee: this.includeAdmissionFee,
                        adjustment_type: this.adjustmentType,
                        adjustment_value: this.adjustmentType === 'none' ? '0' : (this.adjustmentValue === '' ? '0' : String(this.adjustmentValue))
                    };

                    const res = await fetch(`{{ route('fees.setup.copy_from_session') }}`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();

                    if (res.ok && data.success) {
                        this.closeModal();
                        await showSuccess(data.message || 'Fee setups copied successfully!');
                        window.location.href = `{{ route('fees.setup.index') }}?session_year_id=${encodeURIComponent(this.targetSessionId)}`;
                    } else {
                        this.previewError = data.message || 'Failed to copy fee setups.';
                        await showAlert(this.previewError, 'Copy Failed');
                    }
                } catch (err) {
                    this.previewError = 'Network error while copying fee setups.';
                    await showAlert(this.previewError, 'Connection Error');
                } finally {
                    this.submitting = false;
                }
            }
        };
    }

    function bulkClassMatrixModal() {
        const branchesData = @js($branches->map(fn($b) => [
            'value' => (string) $b->id,
            'label' => (string) $b->branch_name,
        ])->values()->all());
        const sessionsData = @js($sessions->map(fn($s) => [
            'value' => (string) $s->id,
            'label' => (string) $s->session_name,
        ])->values()->all());
        const categoriesData = @js($categories->map(fn($c) => [
            'id' => (int) $c->id,
            'name' => (string) $c->name,
            'lower' => strtolower(trim((string) $c->name)),
        ])->values()->all());
        const selectedPageSessionId = @js($selectedSessionId === 'all' ? '' : (string) $selectedSessionId);

        return {
            isOpen: false,
            activeDropdown: null,
            branches: branchesData,
            sessions: sessionsData,
            categories: categoriesData,
            months: [
                { value: '', label: 'One Time / Yearly' },
                { value: 'Monthly', label: 'Monthly (Every Month)' },
                { value: 'January', label: 'January' },
                { value: 'February', label: 'February' },
                { value: 'March', label: 'March' },
                { value: 'April', label: 'April' },
                { value: 'May', label: 'May' },
                { value: 'June', label: 'June' },
                { value: 'July', label: 'July' },
                { value: 'August', label: 'August' },
                { value: 'September', label: 'September' },
                { value: 'October', label: 'October' },
                { value: 'November', label: 'November' },
                { value: 'December', label: 'December' }
            ],

            branchId: '',
            sessionYearId: '',
            feeCategoryId: '',
            feeMonth: '',
            quickFillAmount: '',

            loading: false,
            submitting: false,
            matrixError: '',
            rows: [],
            configuredCount: 0,
            lockedCount: 0,
            matrixRequestSeq: 0,

            get branchLabel() {
                const f = this.branches.find(b => b.value == this.branchId);
                return f ? f.label : 'Select Branch';
            },
            get sessionLabel() {
                const f = this.sessions.find(s => s.value == this.sessionYearId);
                return f ? f.label : 'Select Session';
            },
            get categoryLabel() {
                const f = this.categories.find(c => String(c.id) === String(this.feeCategoryId));
                return f ? f.name : 'Select Category';
            },
            get monthLabel() {
                const f = this.months.find(m => m.value === this.feeMonth);
                return f ? f.label : 'One Time / Yearly';
            },

            openModal(detail = {}) {
                this.branchId = detail.branch_id
                    ? String(detail.branch_id)
                    : (this.branches.length ? this.branches[0].value : '');

                this.sessionYearId = detail.session_year_id
                    ? String(detail.session_year_id)
                    : (selectedPageSessionId || (this.sessions.length ? this.sessions[0].value : ''));

                const monthlyCat = this.categories.find(c => c.lower === 'monthly fee');
                const fallbackCat = this.categories.find(c => c.lower !== 'fine') || this.categories[0];
                const defaultCat = monthlyCat || fallbackCat;

                this.feeCategoryId = detail.fee_category_id
                    ? String(detail.fee_category_id)
                    : (defaultCat ? String(defaultCat.id) : '');

                const chosenCat = this.categories.find(c => String(c.id) === String(this.feeCategoryId));
                this.feeMonth = detail.fee_month !== undefined
                    ? String(detail.fee_month)
                    : (chosenCat && chosenCat.lower === 'monthly fee' ? 'Monthly' : '');

                this.quickFillAmount = '';
                this.matrixError = '';
                this.activeDropdown = null;
                this.isOpen = true;
                document.body.classList.add('overflow-hidden');

                this.loadMatrix();
            },

            closeModal() {
                this.isOpen = false;
                this.activeDropdown = null;
                document.body.classList.remove('overflow-hidden');
            },

            toggleDropdown(name) {
                this.activeDropdown = this.activeDropdown === name ? null : name;
            },

            selectBranch(val) {
                this.branchId = String(val);
                this.activeDropdown = null;
                this.loadMatrix();
            },

            selectSession(val) {
                this.sessionYearId = String(val);
                this.activeDropdown = null;
                this.loadMatrix();
            },

            selectCategory(val) {
                this.feeCategoryId = String(val);
                const cat = this.categories.find(c => String(c.id) === String(val));
                if (cat && cat.lower === 'monthly fee') {
                    this.feeMonth = 'Monthly';
                } else if (this.feeMonth === 'Monthly') {
                    this.feeMonth = '';
                }
                this.activeDropdown = null;
                this.loadMatrix();
            },

            selectMonth(val) {
                this.feeMonth = String(val);
                this.activeDropdown = null;
                this.loadMatrix();
            },

            applyUniformAmount() {
                const raw = String(this.quickFillAmount ?? '').trim();
                if (raw === '' || isNaN(Number(raw)) || Number(raw) < 0) {
                    showAlert('Enter a valid non-negative fee amount first.', 'Invalid Amount');
                    return;
                }
                const formatted = Number(raw).toFixed(2);
                this.rows.forEach(row => {
                    if (!row.is_locked) {
                        row.amount = formatted;
                    }
                });
            },

            async loadMatrix() {
                if (!this.branchId || !this.sessionYearId || !this.feeCategoryId) {
                    this.rows = [];
                    return;
                }

                const reqId = ++this.matrixRequestSeq;
                this.loading = true;
                this.matrixError = '';

                const params = new URLSearchParams({
                    branch_id: this.branchId,
                    session_year_id: this.sessionYearId,
                    fee_category_id: this.feeCategoryId,
                    fee_month: this.feeMonth
                });

                try {
                    const res = await fetch(`{{ route('fees.setup.matrix_data') }}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (reqId !== this.matrixRequestSeq) return;

                    if (res.ok && data.success && data.matrix) {
                        this.rows = data.matrix.rows || [];
                        this.configuredCount = data.matrix.configured_count || 0;
                        this.lockedCount = data.matrix.locked_count || 0;
                    } else {
                        this.rows = [];
                        this.matrixError = data.message || 'Unable to load class fee matrix.';
                    }
                } catch (err) {
                    if (reqId !== this.matrixRequestSeq) return;
                    this.rows = [];
                    this.matrixError = 'Network error while loading class fee matrix.';
                } finally {
                    if (reqId === this.matrixRequestSeq) {
                        this.loading = false;
                    }
                }
            },

            async saveMatrix() {
                if (this.submitting || this.loading) return;

                const amounts = {};
                this.rows.forEach(row => {
                    if (!row.is_locked) {
                        amounts[row.class_id] = row.amount === null || row.amount === undefined ? '' : String(row.amount).trim();
                    }
                });

                this.submitting = true;
                this.matrixError = '';

                try {
                    const res = await fetch(`{{ route('fees.setup.bulk_matrix') }}`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            branch_id: Number(this.branchId),
                            session_year_id: Number(this.sessionYearId),
                            fee_category_id: Number(this.feeCategoryId),
                            fee_month: this.feeMonth || null,
                            amounts: amounts
                        })
                    });
                    const data = await res.json();

                    if (res.ok && data.success) {
                        this.closeModal();
                        await showSuccess(data.message || 'Bulk class fee matrix saved successfully!');
                        window.location.href = `{{ route('fees.setup.index') }}?session_year_id=${encodeURIComponent(this.sessionYearId)}`;
                    } else {
                        this.matrixError = data.message || 'Failed to save bulk class fee matrix.';
                        await showAlert(this.matrixError, 'Save Failed');
                    }
                } catch (err) {
                    this.matrixError = 'Network error while saving bulk class fee matrix.';
                    await showAlert(this.matrixError, 'Connection Error');
                } finally {
                    this.submitting = false;
                }
            }
        };
    }

    window.monthlyReconciliationModal = function(config) {
        return {
            isOpen: false,
            isLoading: false,
            isRunning: false,
            activeDropdown: null,
            sessions: config.sessions || [],
            branches: config.branches || [],
            classes: config.classes || [],
            filters: {
                session_year_id: '',
                branch_id: '',
                class_id: '',
                include_new_admissions: true,
                reopen_zero_cash_paid: true
            },
            previewData: null,
            resultData: null,
            errorMessage: '',

            openModal() {
                this.filters.session_year_id = this.sessions.length > 0 ? String(this.sessions[0].id) : '';
                this.filters.branch_id = '';
                this.filters.class_id = '';
                this.filters.include_new_admissions = true;
                this.filters.reopen_zero_cash_paid = true;
                this.previewData = null;
                this.resultData = null;
                this.errorMessage = '';
                this.activeDropdown = null;
                this.isOpen = true;
                document.body.classList.add('overflow-hidden');
                this.fetchPreview();
            },

            closeModal() {
                if (this.isRunning) return;
                this.isOpen = false;
                this.activeDropdown = null;
                document.body.classList.remove('overflow-hidden');
            },

            labelFor(group, idVal, fallback) {
                if (!idVal) return fallback;
                const match = (this[group] || []).find((o) => String(o.id) === String(idVal));
                return match ? (group === 'sessions' ? 'Session ' + match.name : match.name) : fallback;
            },

            selectFilter(key, val) {
                this.filters[key] = String(val);
                this.activeDropdown = null;
                this.resultData = null;
                this.fetchPreview();
            },

            async fetchPreview() {
                if (this.isLoading) return;
                this.isLoading = true;
                this.errorMessage = '';
                this.resultData = null;
                try {
                    const params = new URLSearchParams();
                    if (this.filters.session_year_id) params.set('session_year_id', this.filters.session_year_id);
                    if (this.filters.branch_id) params.set('branch_id', this.filters.branch_id);
                    if (this.filters.class_id) params.set('class_id', this.filters.class_id);
                    params.set('include_new_admissions', this.filters.include_new_admissions ? '1' : '0');
                    params.set('reopen_zero_cash_paid', this.filters.reopen_zero_cash_paid ? '1' : '0');

                    const res = await fetch(`${config.previewUrl}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.previewData = data;
                    } else {
                        this.previewData = null;
                        this.errorMessage = data.message || 'Unable to load monthly fee reconciliation preview.';
                    }
                } catch (err) {
                    this.previewData = null;
                    this.errorMessage = 'Network error while loading reconciliation preview.';
                } finally {
                    this.isLoading = false;
                }
            },

            isReconcileCompleted() {
                return Boolean(this.resultData && this.resultData.success === true);
            },

            async executeReconciliation() {
                if (this.isRunning || this.isLoading || !this.previewData || this.resultData !== null) return;
                if (Number((this.previewData.totals || {}).eligible_count || 0) === 0) return;

                this.isRunning = true;
                this.errorMessage = '';
                try {
                    const payload = {
                        session_year_id: this.filters.session_year_id ? Number(this.filters.session_year_id) : null,
                        branch_id: this.filters.branch_id ? Number(this.filters.branch_id) : null,
                        class_id: this.filters.class_id ? Number(this.filters.class_id) : null,
                        include_new_admissions: Boolean(this.filters.include_new_admissions),
                        reopen_zero_cash_paid: Boolean(this.filters.reopen_zero_cash_paid)
                    };
                    const res = await fetch(config.executeUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': config.csrfToken
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.resultData = data;
                    } else {
                        this.errorMessage = data.message || 'Unable to execute reconciliation.';
                    }
                } catch (err) {
                    this.errorMessage = 'Network error while executing reconciliation.';
                } finally {
                    this.isRunning = false;
                }
            }
        };
    }
</script>
@endpush