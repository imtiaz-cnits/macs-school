@php
    $summaryData = $dailySummary ?? null;
    $isReactive = !empty($reactive);
    $perms = $summaryData['permissions'] ?? [
        'can_view_collections' => false,
        'can_view_admission' => false,
        'can_view_discounts' => false,
        'can_view_expenses' => false,
        'can_view_net_cashflow' => false,
    ];
    $visibleCardCount = 0;
    foreach (['can_view_collections', 'can_view_admission', 'can_view_discounts', 'can_view_expenses', 'can_view_net_cashflow'] as $permKey) {
        if (!empty($perms[$permKey])) {
            $visibleCardCount++;
        }
    }
    $gridColsClass = match ($visibleCardCount) {
        1 => 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-2',
        2 => 'grid-cols-1 sm:grid-cols-2',
        3 => 'grid-cols-1 sm:grid-cols-3',
        4 => 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-4',
        default => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5',
    };
@endphp

@if($summaryData && $visibleCardCount > 0)
    <section
        aria-label="Today's Live Financial Summary"
        class="no-print print:hidden mb-6 w-full min-w-0 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl p-4 sm:p-5 shadow-sm"
    >
        <!-- Header Bar -->
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3.5 border-b border-gray-100 dark:border-white/[0.06]">
            <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-xl bg-sky-50 dark:bg-themeBlue/15 text-themeBlue flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xs sm:text-sm font-black tracking-tight text-gray-900 dark:text-white">
                            Today's Live Summary
                        </h2>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-emerald-50 dark:bg-themeGreen/15 border border-emerald-200/70 dark:border-themeGreen/30 text-[10px] font-black uppercase tracking-wider text-themeGreen">
                            <span class="w-1.5 h-1.5 rounded-full bg-themeGreen animate-pulse"></span>
                            @if($isReactive)
                                <span x-text="(dailySummary?.date_label || @js($summaryData['date_label'])) + ' · ' + (dailySummary?.timezone || @js($summaryData['timezone']))">{{ $summaryData['date_label'] }} · {{ $summaryData['timezone'] }}</span>
                            @else
                                {{ $summaryData['date_label'] }} · {{ $summaryData['timezone'] }}
                            @endif
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400 mt-0.5">
                        Independent of custom report date filters — updates live for today's branch scope.
                    </p>
                </div>
            </div>

            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-gray-50 dark:bg-themeDark border border-gray-200/80 dark:border-white/[0.08] text-[10px] font-black uppercase tracking-widest text-gray-600 dark:text-gray-300 shrink-0">
                <svg class="w-3.5 h-3.5 text-themeBlue shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" />
                </svg>
                @if($isReactive)
                    <span x-text="dailySummary?.branch_label || @js($summaryData['branch_label'])">{{ $summaryData['branch_label'] }}</span>
                @else
                    {{ $summaryData['branch_label'] }}
                @endif
            </div>
        </div>

        <!-- RBAC-Gated Daily KPI Cards -->
        <div class="grid {{ $gridColsClass }} gap-3 sm:gap-3.5">
            @if(!empty($perms['can_view_collections']))
                <div class="rounded-2xl bg-gray-50/70 dark:bg-themeDark/70 border border-gray-100 dark:border-white/[0.06] p-3.5 min-w-0">
                    <div class="text-[10px] font-black uppercase tracking-widest text-themeGreen truncate">
                        Today's Collection
                    </div>
                    <div class="mt-1 text-lg sm:text-xl font-black font-mono tabular-nums text-gray-900 dark:text-white whitespace-nowrap"
                         @if($isReactive) x-text="'৳ ' + (dailySummary?.fee_collection_total_formatted ?? '0.00')" @endif>
                        ৳ {{ $summaryData['fee_collection_total_formatted'] ?? '0.00' }}
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums"
                         @if($isReactive) x-text="(dailySummary?.receipt_count ?? 0) + ' active receipt(s)'" @endif>
                        {{ $summaryData['receipt_count'] ?? 0 }} active receipt(s)
                    </div>
                </div>
            @endif

            @if(!empty($perms['can_view_admission']))
                <div class="rounded-2xl bg-gray-50/70 dark:bg-themeDark/70 border border-gray-100 dark:border-white/[0.06] p-3.5 min-w-0">
                    <div class="text-[10px] font-black uppercase tracking-widest text-themeBlue truncate">
                        Admission / Session
                    </div>
                    <div class="mt-1 text-lg sm:text-xl font-black font-mono tabular-nums text-themeBlue whitespace-nowrap"
                         @if($isReactive) x-text="'৳ ' + (dailySummary?.admission_collection_total_formatted ?? '0.00')" @endif>
                        ৳ {{ $summaryData['admission_collection_total_formatted'] ?? '0.00' }}
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums"
                         @if($isReactive) x-text="(dailySummary?.admission_payment_count ?? 0) + ' payment(s) today'" @endif>
                        {{ $summaryData['admission_payment_count'] ?? 0 }} payment(s) today
                    </div>
                </div>
            @endif

            @if(!empty($perms['can_view_discounts']))
                <div class="rounded-2xl bg-gray-50/70 dark:bg-themeDark/70 border border-gray-100 dark:border-white/[0.06] p-3.5 min-w-0">
                    <div class="text-[10px] font-black uppercase tracking-widest text-amber-600 dark:text-amber-400 truncate">
                        Discounts Granted
                    </div>
                    <div class="mt-1 text-lg sm:text-xl font-black font-mono tabular-nums text-amber-600 dark:text-amber-400 whitespace-nowrap"
                         @if($isReactive) x-text="'৳ ' + (dailySummary?.discounts_granted_total_formatted ?? '0.00')" @endif>
                        ৳ {{ $summaryData['discounts_granted_total_formatted'] ?? '0.00' }}
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums"
                         @if($isReactive) x-text="(dailySummary?.discount_adjustment_count ?? 0) + ' adjustment(s) today'" @endif>
                        {{ $summaryData['discount_adjustment_count'] ?? 0 }} adjustment(s) today
                    </div>
                </div>
            @endif

            @if(!empty($perms['can_view_expenses']))
                <div class="rounded-2xl bg-gray-50/70 dark:bg-themeDark/70 border border-gray-100 dark:border-white/[0.06] p-3.5 min-w-0">
                    <div class="text-[10px] font-black uppercase tracking-widest text-rose-600 dark:text-rose-400 truncate">
                        Today's Expenses
                    </div>
                    <div class="mt-1 text-lg sm:text-xl font-black font-mono tabular-nums text-rose-600 dark:text-rose-400 whitespace-nowrap"
                         @if($isReactive) x-text="'৳ ' + (dailySummary?.expenses_total_formatted ?? '0.00')" @endif>
                        ৳ {{ $summaryData['expenses_total_formatted'] ?? '0.00' }}
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold text-gray-500 dark:text-gray-400 tabular-nums"
                         @if($isReactive) x-text="(dailySummary?.expense_count ?? 0) + ' voucher(s) today'" @endif>
                        {{ $summaryData['expense_count'] ?? 0 }} voucher(s) today
                    </div>
                </div>
            @endif

            @if(!empty($perms['can_view_net_cashflow']))
                @php
                    $isNegativeCashflow = bccomp((string) ($summaryData['net_cashflow'] ?? '0.00'), '0.00', 2) < 0;
                @endphp
                <div class="rounded-2xl bg-gradient-to-br from-themeBlue to-themeGreen text-white p-3.5 min-w-0 shadow-sm">
                    <div class="text-[10px] font-black uppercase tracking-widest text-sky-100 truncate">
                        Today's Net Cashflow
                    </div>
                    <div class="mt-1 text-lg sm:text-xl font-black font-mono tabular-nums whitespace-nowrap {{ $isNegativeCashflow ? 'text-amber-100' : 'text-white' }}"
                         @if($isReactive)
                             :class="parseFloat(String(dailySummary?.net_cashflow ?? '0').replace(/,/g, '')) < 0 ? 'text-amber-100' : 'text-white'"
                             x-text="'৳ ' + (dailySummary?.net_cashflow_formatted ?? '0.00')"
                         @endif>
                        ৳ {{ $summaryData['net_cashflow_formatted'] ?? '0.00' }}
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold text-sky-100">
                        Collection minus expenses
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
