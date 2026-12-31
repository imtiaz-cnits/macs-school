@php
    $student = $card['student'] ?? null;
    $meta = $card['payment_meta'] ?? [];
    $isFullyReversed = !empty($card['is_fully_reversed']);
    $hasPartialReversals = !empty($card['has_partial_reversals']);
    $isCancelled = !empty($card['is_cancelled']);
    $isWaived = !empty($card['is_waived']);
    $hasAnyDiscount = !empty($card['has_discount']);
    $hasAnyFine = !empty($card['has_fine']);
    $hasAnyAdmission = !empty($card['has_any_admission']);
    $isInvoiceMode = !empty($card['is_invoice_mode']);
@endphp

<div class="receipt-container text-[10.5px] leading-normal">

    <!-- Top Section: Header, Audit Banners, Student Info & Itemized Accounting Table -->
    <div>
        <!-- School Header & Receipt Meta -->
        <div class="flex justify-between items-start gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <img src="{{ asset('img/macs_logo.jpeg') }}" class="w-10 h-10 object-contain shrink-0" alt="Logo">
                <div class="min-w-0">
                    <h1 class="text-[13px] font-black tracking-tight uppercase leading-tight whitespace-nowrap">MACS SCHOOL &amp; COLLEGE</h1>
                    <p class="text-[8.5px] font-semibold text-gray-700 leading-tight whitespace-nowrap">{{ $card['branch_address_line'] }}</p>
                    <p class="text-[8.5px] font-semibold text-gray-700 leading-tight whitespace-nowrap">Phone: 01896-220299, 01896-220300</p>
                </div>
            </div>
            <div class="text-right shrink-0">
                <h2 class="text-xs font-black uppercase tracking-wider text-gray-900 block leading-tight">
                    {{ $isFullyReversed ? 'Void Receipt' : 'Fee Receipt' }}
                </h2>
                @if(!empty($card['receipt_no']))
                    <p class="text-[9px] mt-0.5 font-semibold text-gray-700 whitespace-nowrap">Receipt No: <strong>{{ $card['receipt_no'] }}</strong></p>
                @endif
                @if(!empty($card['single_invoice_mode']) && !empty($card['invoice_no']))
                    <p class="text-[9px] font-semibold text-gray-700 whitespace-nowrap">Invoice No: <strong>{{ $card['invoice_no'] }}</strong></p>
                @endif
                <p class="text-[9px] font-semibold text-gray-700 whitespace-nowrap">Date: {{ $card['date_display'] }}</p>
                <p class="text-[9px] font-semibold text-gray-700 whitespace-nowrap">Print Date: {{ $card['print_date_display'] }}</p>
            </div>
        </div>

        @if($isFullyReversed)
            <div class="mt-2 border-2 border-black bg-gray-100 px-2.5 py-2 text-[9px]">
                <div class="flex justify-between items-center font-black uppercase tracking-wider text-red-700">
                    <span>VOID / REVERSED RECEIPT</span>
                    <span>Audit Copy</span>
                </div>
                <div class="mt-1 grid grid-cols-2 gap-x-2 gap-y-0.5 font-semibold text-gray-800">
                    <div>Original Receipt: <span class="font-mono font-black">{{ $meta['receipt_no'] ?? $card['receipt_no'] ?? 'N/A' }}</span></div>
                    <div>Reversal Ref: <span class="font-mono font-black">{{ $meta['reversal_reference'] ?? 'N/A' }}</span></div>
                    <div>Reversal Date: {{ $meta['reversed_at_formatted'] ?? 'N/A' }}</div>
                    <div>Reversed By: {{ $meta['reversed_by_name'] ?? 'Authorized Admin' }}</div>
                    <div class="col-span-2">Reason: {{ $meta['reversal_reason'] ?? 'No reason recorded' }}</div>
                </div>
            </div>
        @elseif($hasPartialReversals)
            <div class="mt-2 border border-black bg-gray-100 px-2.5 py-1.5 text-[8.5px] font-bold text-gray-900">
                <span class="uppercase font-black text-red-700">PARTIAL REVERSAL NOTICE:</span>
                Reversed items ({{ $meta['reversal_reference'] ?? 'N/A' }}) are shown separately for audit and excluded from Paid Now totals.
            </div>
        @elseif($isCancelled)
            <div class="mt-2 border-2 border-black bg-gray-100 px-2.5 py-1 text-center font-black uppercase tracking-wider text-[9px] text-red-700">
                CANCELLED INVOICE — VOID FOR COLLECTION
            </div>
        @endif

        <div class="double-line"></div>

        <!-- Student Information Grid -->
        <div class="grid grid-cols-2 gap-x-3 gap-y-1 py-1 text-[11.5px] leading-snug font-medium">
            <div class="truncate"><span class="font-bold text-gray-600">Student Name:</span> {{ $student->student_name ?? 'N/A' }}</div>
            <div class="whitespace-nowrap"><span class="font-bold text-gray-600">Student ID:</span> <strong>{{ $student->student_identity ?? 'N/A' }}</strong></div>

            <div class="truncate"><span class="font-bold text-gray-600">Class:</span> {{ $student->schoolClass->class_name ?? 'N/A' }} ({{ $student->section->section_name ?? 'N/A' }})</div>
            <div class="whitespace-nowrap"><span class="font-bold text-gray-600">Roll No:</span> {{ $student->roll_number ?? 'N/A' }}</div>

            <div class="col-span-2"><span class="font-bold text-gray-600">Session:</span> {{ $student->sessionYear->session_name ?? 'N/A' }}</div>
        </div>

        <div class="double-line"></div>

        <!-- Active Fee Breakdown Table (Unified Math Columns) -->
        @if($card['active_items']->isNotEmpty())
            <table class="w-full text-left mt-1 border-collapse">
                <thead>
                    <tr class="border-b border-black text-[8.5px] font-black uppercase text-gray-700">
                        <th class="py-1 pr-1">Fee Description</th>
                        <th class="py-1 px-[2.5px] whitespace-nowrap">Month</th>
                        <th class="py-1 px-[2.5px] text-right whitespace-nowrap tabular-nums">Gross</th>
                        <th class="py-1 px-[2.5px] text-right whitespace-nowrap tabular-nums">Disc</th>
                        <th class="py-1 px-[2.5px] text-right whitespace-nowrap tabular-nums">Net</th>
                        <th class="py-1 px-[2.5px] text-right whitespace-nowrap tabular-nums">Prev.</th>
                        <th class="py-1 px-[2.5px] text-right whitespace-nowrap tabular-nums">Paid</th>
                        <th class="py-1 pl-[2.5px] text-right whitespace-nowrap tabular-nums">Due</th>
                    </tr>
                </thead>
                <tbody class="text-[9.5px] leading-tight">
                    @foreach($card['active_items'] as $item)
                        <tr class="border-b {{ (($item['is_admission'] && !empty($item['head_lines'])) || (!$item['is_admission'] && !empty($item['has_fine']))) ? 'border-gray-300' : 'border-gray-200' }}">
                            <td class="py-1 pr-1 font-bold text-gray-900">
                                {{ $item['label'] }}
                                @if($item['is_admission'] && !empty($item['tuition_month_label']))
                                    <span class="block text-[8.5px] font-semibold text-gray-600">
                                        Inv: {{ $item['invoice_no'] }} | Includes {{ $item['tuition_month_label'] }} Tuition
                                    </span>
                                @elseif(!empty($item['invoice_no']) && empty($card['single_invoice_mode']))
                                    <span class="block text-[8.5px] font-normal font-mono text-gray-500">{{ $item['invoice_no'] }}</span>
                                @endif
                            </td>
                            <td class="py-1 px-[2.5px] font-semibold text-gray-700 whitespace-nowrap">{{ $item['month_label'] }}</td>
                            <td class="py-1 px-[2.5px] text-right tabular-nums whitespace-nowrap">{{ $item['gross_formatted'] }}</td>
                            <td class="py-1 px-[2.5px] text-right tabular-nums whitespace-nowrap">{{ bccomp($item['discount'], '0.00', 2) > 0 ? ('-' . $item['discount_formatted']) : '0.00' }}</td>
                            <td class="py-1 px-[2.5px] text-right tabular-nums font-bold whitespace-nowrap">{{ $item['payable_formatted'] }}</td>
                            <td class="py-1 px-[2.5px] text-right tabular-nums text-gray-600 whitespace-nowrap">{{ $item['prev_paid_formatted'] }}</td>
                            <td class="py-1 px-[2.5px] text-right tabular-nums font-black text-green-700 whitespace-nowrap">
                                {{ (!$item['is_admission'] && !empty($item['has_fine']) && bccomp($item['fine_paid'], '0.00', 2) > 0) ? $item['tuition_paid_formatted'] : $item['paid_amount_formatted'] }}
                            </td>
                            <td class="py-1 pl-[2.5px] text-right tabular-nums font-bold text-red-700 whitespace-nowrap">
                                {{ $item['due_after_formatted'] }}
                                @if(!empty($item['has_due_diff']))
                                    <span class="block text-[8px] font-semibold text-gray-500">Now: {{ $item['current_due_formatted'] }}</span>
                                @endif
                            </td>
                        </tr>
                        @if(!$item['is_admission'] && !empty($item['has_fine']) && bccomp($item['fine'], '0.00', 2) > 0)
                            <tr class="border-b border-gray-200 bg-gray-50/60 text-[9px] text-gray-800">
                                <td class="py-0.5 pl-2.5 pr-1 font-semibold">
                                    &bull; Late Fine
                                    @if(!empty($item['fine_source']))
                                        <span class="ml-0.5 text-[7.5px] font-bold uppercase text-gray-600">({{ ucfirst($item['fine_source']) }})</span>
                                    @endif
                                </td>
                                <td class="py-0.5 px-[2.5px] text-gray-600 whitespace-nowrap">{{ $item['month_label'] }}</td>
                                <td class="py-0.5 px-[2.5px] text-right tabular-nums whitespace-nowrap">{{ $item['fine_formatted'] }}</td>
                                <td class="py-0.5 px-[2.5px] text-right tabular-nums whitespace-nowrap">0.00</td>
                                <td class="py-0.5 px-[2.5px] text-right tabular-nums font-semibold whitespace-nowrap">{{ $item['fine_formatted'] }}</td>
                                <td class="py-0.5 px-[2.5px] text-right tabular-nums whitespace-nowrap">—</td>
                                <td class="py-0.5 px-[2.5px] text-right tabular-nums font-bold text-green-700 whitespace-nowrap">{{ $item['fine_paid_formatted'] }}</td>
                                <td class="py-0.5 pl-[2.5px] text-right tabular-nums whitespace-nowrap">—</td>
                            </tr>
                        @endif
                        @if($item['is_admission'] && !empty($item['head_lines']))
                            @foreach($item['head_lines'] as $head)
                                <tr class="border-b border-gray-100 bg-gray-50/60 text-[8.5px] text-gray-700 leading-tight">
                                    <td class="py-[2.5px] pl-2.5 pr-1" colspan="2">
                                        &bull; {{ $head['head_name'] }}
                                        @if(!empty($head['is_tuition_head']))
                                            <span class="ml-0.5 px-1 border border-gray-400 text-[7px] font-bold uppercase leading-tight">Tuition</span>
                                        @endif
                                    </td>
                                    <td class="py-[2.5px] px-[2.5px] text-right tabular-nums whitespace-nowrap">{{ $head['gross_formatted'] ?? '—' }}</td>
                                    <td class="py-[2.5px] px-[2.5px] text-right tabular-nums whitespace-nowrap">{{ $head['discount_formatted'] ?? '—' }}</td>
                                    <td class="py-[2.5px] px-[2.5px] text-right tabular-nums whitespace-nowrap">{{ $head['net_formatted'] ?? '—' }}</td>
                                    <td class="py-[2.5px] px-[2.5px] text-right tabular-nums whitespace-nowrap">—</td>
                                    <td class="py-[2.5px] px-[2.5px] text-right tabular-nums font-bold text-gray-900 whitespace-nowrap">{{ $head['allocated_paid_formatted'] }}</td>
                                    <td class="py-[2.5px] pl-[2.5px] text-right tabular-nums whitespace-nowrap">{{ $head['due_formatted'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        @elseif($item['is_admission'] && !empty($item['has_alloc_status_mismatch']))
                            <tr class="border-b border-gray-100 bg-gray-50/60 text-[8.5px] text-gray-600 italic">
                                <td class="py-[2.5px] pl-2.5" colspan="8">
                                    Active head allocation breakdown unavailable (no Active head allocations matched).
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        @endif

        <!-- Reversed Audit Lines Table (Strictly Excluded from Active Collected Totals) -->
        @if($card['reversed_items']->isNotEmpty())
            <div class="mt-2">
                <p class="text-[8px] font-black uppercase tracking-wider text-red-700 mb-0.5">
                    Reversed Payment Line Items (Excluded from Active Totals)
                </p>
                <table class="w-full text-left border-collapse">
                    @if($card['active_items']->isEmpty())
                        <thead>
                            <tr class="border-b border-black text-[8.5px] font-bold uppercase text-gray-700">
                                <th class="py-1">Fee Description</th>
                                <th class="py-1 w-20 text-left">Month</th>
                                <th class="py-1 w-24 text-right">Reversed Amt</th>
                            </tr>
                        </thead>
                    @endif
                    <tbody class="text-[8.5px] text-gray-500">
                        @foreach($card['reversed_items'] as $rItem)
                            <tr class="border-b border-gray-200">
                                <td class="py-1 font-semibold">
                                    <span class="line-through">{{ $rItem['label'] }}</span>
                                    <span class="ml-1 border border-black px-1 bg-gray-100 text-[7.5px] font-black text-red-700 uppercase">[REVERSED]</span>
                                    @if(!empty($rItem['reversal_reference']))
                                        <span class="block text-[7.5px] font-mono text-gray-600">
                                            Ref: {{ $rItem['reversal_reference'] }} | Receipt: {{ $rItem['receipt_no'] }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-1 line-through whitespace-nowrap">{{ $rItem['month_label'] }}</td>
                                <td class="py-1 text-right font-mono font-bold line-through text-red-700 whitespace-nowrap">৳{{ $rItem['reversed_amount_formatted'] }}</td>
                            </tr>
                            @if($rItem['is_admission'] && !empty($rItem['head_lines']))
                                @foreach($rItem['head_lines'] as $rHead)
                                    <tr class="border-b border-gray-100 text-[7.5px] text-gray-500">
                                        <td class="py-0.5 pl-2.5" colspan="2">
                                            <span class="line-through">&bull; {{ $rHead['head_name'] }}</span>
                                            @if(!empty($rHead['is_unsynced_original']))
                                                <span class="ml-1 px-1 border border-gray-400 text-[6.5px] font-bold uppercase text-gray-600">[ORIG ALLOCATION — REVERSAL STATUS MISSING]</span>
                                            @endif
                                        </td>
                                        <td class="py-0.5 text-right font-mono line-through whitespace-nowrap">৳{{ $rHead['allocated_paid_formatted'] }}</td>
                                    </tr>
                                @endforeach
                            @elseif($rItem['is_admission'] && !empty($rItem['missing_expected_allocations']))
                                <tr class="border-b border-gray-100 text-[7.5px] text-gray-500 italic">
                                    <td class="py-0.5 pl-2.5" colspan="3">
                                        Reversed head allocation rows missing from ledger (active collected: ৳0.00).
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Bottom Section: Payment Meta, Complete Math Summary Box & Signatures -->
    <div class="mt-3">
        <div class="flex justify-between items-end border-t border-black pt-2 gap-3">
            <!-- Left Meta Block -->
            <div class="flex-1 min-w-0 text-[8.5px] space-y-0.5 font-bold text-gray-700">
                @if($isFullyReversed)
                    <p class="text-red-700 font-black">Status: VOID / REVERSED</p>
                    <p>Total Reversed: <span class="font-mono line-through">৳{{ $card['reversed_grand_total_formatted'] }}</span></p>
                @elseif($meta['mode'] === 'waived')
                    <p>{{ $meta['settlement_text'] ?? '100% Discount Waived (No Payment Required)' }}</p>
                    <p class="mt-0.5">Status: <span class="border border-black px-1.5 py-0.5 bg-gray-100 font-black">WAIVED</span></p>
                @elseif($meta['mode'] === 'active')
                    <p>Method: {{ $meta['method'] }}</p>
                    @if(!empty($meta['trx_id']))
                        <p>Trx ID: {{ $meta['trx_id'] }}</p>
                    @endif
                    @if(!empty($meta['note']))
                        <p class="text-gray-600 font-semibold break-words">Note: {{ $meta['note'] }}</p>
                    @endif
                    @if($isInvoiceMode && !empty($meta['active_receipt_nos']))
                        <p class="break-words">Receipt(s): <span class="font-mono">{{ implode(', ', $meta['active_receipt_nos']) }}</span></p>
                    @endif
                    <p class="mt-0.5">Status: <span class="border border-black px-1.5 py-0.5 bg-gray-50 font-black">{{ $card['status_label'] }}</span></p>
                @else
                    <p>Payment: No Active Payment</p>
                    <p class="mt-0.5">Status: <span class="border border-black px-1.5 py-0.5 bg-gray-50 font-black">{{ $card['status_label'] }}</span></p>
                @endif

                @if(!$isFullyReversed && !empty($meta['reversed_excluded_summary']))
                    <p class="text-[8px] text-gray-600 pt-0.5 break-words">
                        Reversed Excluded: {{ $meta['reversed_excluded_summary'] }}
                    </p>
                @endif
            </div>

            <!-- Right Accounting Summary Box -->
            <div class="w-60 shrink-0 space-y-1 text-[10.5px] leading-snug font-bold">
                @if($isFullyReversed)
                    <div class="flex justify-between text-gray-500">
                        <span>Reversed Amount:</span>
                        <span class="tabular-nums line-through">৳{{ $card['reversed_grand_total_formatted'] }}</span>
                    </div>
                    <div class="border-t border-black my-0.5"></div>
                    <div class="flex justify-between font-black text-[11.5px] text-red-700">
                        <span>Active Paid:</span>
                        <span class="tabular-nums">৳0.00</span>
                    </div>
                @else
                    <div class="flex justify-between text-gray-600">
                        <span>Gross Amount:</span>
                        <span class="tabular-nums">৳{{ $card['gross_total_formatted'] }}</span>
                    </div>
                    @if($hasAnyDiscount || $hasAnyAdmission)
                        <div class="flex justify-between text-gray-600">
                            <span>Discount:</span>
                            <span class="tabular-nums">-৳{{ $card['discount_total_formatted'] }}</span>
                        </div>
                    @endif
                    @if($hasAnyFine)
                        <div class="flex justify-between text-gray-600">
                            <span>Late Fine:</span>
                            <span class="tabular-nums">+৳{{ $card['fine_total_formatted'] }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between text-gray-900 font-extrabold">
                        <span>Net Payable:</span>
                        <span class="tabular-nums">৳{{ $card['payable_total_formatted'] }}</span>
                    </div>
                    <div class="flex justify-between text-gray-600">
                        <span>Prev. Paid:</span>
                        <span class="tabular-nums">৳{{ $card['prev_paid_total_formatted'] }}</span>
                    </div>
                    <div class="flex justify-between text-green-700 font-black text-[11.5px]">
                        <span>Paid Now:</span>
                        <span class="tabular-nums">৳{{ $card['paid_now_total_formatted'] }}</span>
                    </div>
                    <div class="border-t border-black my-0.5"></div>
                    <div class="flex justify-between font-black text-[12px] {{ bccomp($card['due_after_total'], '0.00', 2) > 0 ? 'text-red-600' : 'text-gray-900' }}">
                        <span>
                            Due After Payment:
                            @if(!empty($card['has_any_live_fallback']))
                                <span class="text-[7.5px] font-semibold text-gray-500 uppercase">(live)</span>
                            @endif
                        </span>
                        <span class="tabular-nums">৳{{ $card['due_after_total_formatted'] }}</span>
                    </div>
                    @if(!empty($card['has_due_diff']))
                        <div class="flex justify-between text-[9px] font-semibold text-gray-600">
                            <span>Current Inv. Due:</span>
                            <span class="tabular-nums">৳{{ $card['current_due_total_formatted'] }}</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        <!-- Footer: Amount in Words & Cashier Signature -->
        @php
            $collectorName = trim((string) ($meta['collector_name'] ?? ''));
        @endphp
        <div class="flex justify-between items-end mt-4 pt-2 border-t border-dashed border-gray-300 gap-4">
            <div class="flex-1 min-w-0 pr-2">
                <p class="text-[8px] font-bold text-gray-500 uppercase tracking-wider">In Words:</p>
                <p class="text-[9.5px] font-bold leading-snug text-gray-900 break-words">{{ $card['paid_in_words'] }}</p>
            </div>
            <div class="text-center min-w-[8rem] max-w-[11rem] shrink-0">
                @if($collectorName !== '')
                    <p class="text-[7.5px] font-bold text-gray-800 leading-tight break-words mb-1">Collected By: {{ $collectorName }}</p>
                @endif
                <div class="border-t border-black w-full mb-0.5"></div>
                <p class="text-[8px] font-black uppercase text-gray-600">Authorized Cashier</p>
            </div>
        </div>
    </div>

</div>
