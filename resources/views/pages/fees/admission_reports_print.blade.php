<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $reportData['mode_label'] ?? 'Admission Fee Report' }} - Printable Sheet</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            color: #0F172A;
            background: #f8fafc;
            font-variant-numeric: tabular-nums;
        }
        .font-mono {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            font-variant-numeric: tabular-nums;
        }
        @media screen {
            body {
                background: #f1f5f9;
                padding: 16px;
                display: flex;
                flex-direction: column;
                align-items: center;
                min-height: 100vh;
            }
            .print-sheet {
                width: 100%;
                max-width: 297mm;
                min-height: 210mm;
                background: #ffffff;
                padding: 6mm 6mm;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.08), 0 8px 10px -6px rgba(15, 23, 42, 0.04);
                box-sizing: border-box;
                display: flex;
                flex-direction: column;
            }
        }
        @media print {
            html, body {
                height: auto;
                background: #ffffff;
                padding: 0;
                margin: 0;
                color: #0F172A;
            }
            .print-sheet {
                width: 100%;
                max-width: none;
                min-height: 0;
                padding: 0;
                margin: 0;
                box-sizing: border-box;
                border: none;
                box-shadow: none;
                display: block;
            }
            .no-print {
                display: none !important;
            }
            .matrix-scroll-wrap,
            .table-scroll-wrap {
                overflow: visible !important;
            }
            @page {
                size: A4 landscape;
                margin: 6mm 6mm 9mm 6mm;
                @bottom-right {
                    content: "Page " counter(page) " of " counter(pages);
                    font-family: 'Inter', Arial, sans-serif;
                    font-size: 7.5px;
                    font-weight: 600;
                    color: #64748B;
                }
            }
            thead {
                display: table-header-group;
            }
            tfoot {
                display: table-row-group !important;
            }
            tr {
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .kpi-strip,
            .sig-footer {
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }

        /* Executive KPI Strip (Locked 6 Columns) */
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 6px;
            margin-bottom: 8px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 5px 7px;
            text-align: center;
            background: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .kpi-label {
            font-size: 7.2px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            line-height: 1.15;
        }
        .kpi-val {
            font-size: 10.5px;
            font-weight: 800;
            line-height: 1.25;
            margin-top: 2px;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .matrix-scroll-wrap,
        .table-scroll-wrap {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
        }

        /* Summary Report Tables (Branch, Class Summary, Head) */
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-variant-numeric: tabular-nums;
        }
        .report-table th,
        .report-table td {
            padding: 3.5px 5px !important;
            font-size: 8.8px;
            line-height: 1.2;
            border: 1px solid #e2e8f0;
            font-variant-numeric: tabular-nums;
        }
        .report-table thead th {
            background-color: #0F172A !important;
            color: #ffffff !important;
            border-color: #1e293b !important;
            font-size: 7.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 4.5px 5px !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .report-table tbody tr:nth-child(even):not(.grand-total-row) {
            background-color: #f8fafc !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Dedicated 16-Column Compact Student-wise Table (Total = 100.0% within 285mm) */
        .student-report-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-variant-numeric: tabular-nums;
        }
        .student-report-table th,
        .student-report-table td {
            padding: 2.5px 4px !important;
            font-size: 7.4px;
            line-height: 1.18;
            border: 1px solid #e2e8f0;
            font-variant-numeric: tabular-nums;
            vertical-align: middle;
        }
        .student-report-table thead th {
            background-color: #0F172A !important;
            color: #ffffff !important;
            border-color: #1e293b !important;
            font-size: 6.7px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 4px 4px !important;
            line-height: 1.15;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .student-report-table tbody tr:nth-child(even):not(.grand-total-row) {
            background-color: #f8fafc !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .student-report-table .col-wrap {
            overflow-wrap: break-word;
            word-break: normal;
        }

        /* Status Pills (Student-wise Mode) */
        .status-pill {
            display: inline-block;
            padding: 1px 5px;
            border-radius: 9999px;
            font-size: 6.8px;
            font-weight: 800;
            line-height: 1.25;
            border: 1px solid transparent;
            white-space: nowrap;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .status-paid { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
        .status-partial { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .status-waived { background: #f0f9ff; color: #075985; border-color: #bae6fd; }
        .status-unpaid { background: #fff1f2; color: #9f1239; border-color: #fecdd3; }

        /* Dedicated 23-Column Class-wise Fee Head Matrix */
        .matrix-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            font-variant-numeric: tabular-nums;
        }
        .matrix-table th,
        .matrix-table td {
            padding: 2.5px 2px !important;
            font-size: 7.3px;
            line-height: 1.2;
            border: 1px solid #cbd5e1;
            font-variant-numeric: tabular-nums;
        }
        .matrix-table thead th {
            background-color: #0F172A !important;
            color: #ffffff !important;
            border-color: #1e293b !important;
            font-size: 6.5px;
            line-height: 1.15;
            padding: 3.5px 2px !important;
            overflow-wrap: break-word;
            word-break: normal;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .matrix-table thead th.matrix-tuition-col {
            background-color: #1e3a5f !important;
            max-width: 62px;
        }
        .matrix-table thead th.matrix-head-col {
            max-width: 56px;
        }
        .matrix-table tbody tr:nth-child(even):not(.grand-total-row) {
            background-color: #f8fafc !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .matrix-table .matrix-summary-col {
            padding: 2.5px 3px !important;
        }
        .matrix-table .summary-divider {
            border-left: 1.5px solid #475569 !important;
        }
        .matrix-table thead th.summary-divider {
            border-left: 1.5px solid #94a3b8 !important;
        }

        /* Non-Repeating Grand Total Row (Placed inside tbody, NEVER tfoot) */
        .grand-total-row td {
            background-color: #f1f5f9 !important;
            color: #0F172A !important;
            font-weight: 800 !important;
            border-top: 1.5px solid #0F172A !important;
            border-bottom: 1.5px solid #0F172A !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .matrix-table .grand-total-row td {
            font-size: 7.5px;
            padding: 3px 2px !important;
        }
        .matrix-table .grand-total-row td.matrix-summary-col {
            padding: 3px 3px !important;
        }
        .student-report-table .grand-total-row td {
            font-size: 7.5px;
            padding: 3.5px 4px !important;
        }

        /* Semantic Monetary Colors */
        .amt-disc { color: #b45309; font-weight: 700; }
        .amt-coll { color: #047857; font-weight: 700; }
        .amt-due { color: #be123c; font-weight: 700; }
        .amt-period { color: #3730a3; font-weight: 700; }
        .amt-zero { color: #94a3b8; }

        /* Signature Footer */
        .sig-footer {
            margin-top: 14px;
            padding-top: 6px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
    </style>
</head>
<body>

    @php
        $mode = $reportData['mode'] ?? 'branch';
        $summary = $reportData['summary'] ?? [];
        $recon = $reportData['reconciliation'] ?? [];
        $rows = $reportData['rows'] ?? [];
        $classMatrix = $reportData['class_matrix'] ?? [];
        $matrixCols = $classMatrix['head_columns'] ?? [];
        $matrixRows = $classMatrix['rows'] ?? [];
        $matrixTotals = $classMatrix['column_totals'] ?? [];
        $useClassMatrix = ($mode === 'class' && (($reportData['filters']['class_view'] ?? 'matrix') !== 'summary') && count($matrixCols) > 0);
    @endphp

    <!-- Sticky Action Toolbar (Hidden in Print) -->
    <div class="fixed top-5 right-6 flex items-center gap-3 no-print z-50">
        <button onclick="window.print()" class="bg-gray-900 hover:bg-black text-white text-xs font-black uppercase tracking-widest py-2.5 px-5 rounded-xl shadow-lg transition-all flex items-center gap-2 active:scale-95">
            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                <polyline points="6 9 6 2 18 2 18 9"></polyline>
                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                <rect x="6" y="14" width="12" height="8"></rect>
            </svg>
            Print Sheet
        </button>
        <button onclick="window.close()" class="bg-white border-2 border-gray-200 hover:bg-gray-50 text-gray-700 text-xs font-black uppercase tracking-widest py-2 px-4 rounded-xl shadow-sm transition-all active:scale-95">
            Close
        </button>
    </div>

    <!-- Printable Sheet Container -->
    <div class="print-sheet">

        <!-- Institutional Header -->
        <div class="flex justify-between items-center border-b-2 border-slate-900 pb-2 mb-2">
            <div class="flex items-center gap-3">
                <img src="{{ asset('img/macs_logo.jpeg') }}" class="w-11 h-11 object-contain rounded" alt="MACS Logo">
                <div>
                    <h1 class="text-lg font-black uppercase tracking-tight text-slate-900 leading-none">MACS School &amp; College</h1>
                    <p class="text-[9.5px] font-semibold text-slate-600 mt-0.5">Jalalpur, Pabna Sadar, Pabna &bull; Phone: 01896-220299, 01896-220300</p>
                </div>
            </div>

            <div class="text-right">
                <span class="text-[7.5px] font-black uppercase border border-slate-800 px-1.5 py-0.5 bg-slate-100 inline-block rounded tracking-wider">
                    Admission Fee Financial Audit
                </span>
                <h2 class="text-sm font-black uppercase text-slate-900 tracking-tight mt-0.5 leading-tight">
                    {{ $reportData['mode_label'] ?? 'Admission Fee Report' }}
                </h2>
                <div class="text-[8.5px] font-semibold text-slate-700 mt-0.5">
                    Branch: <strong class="text-slate-900">{{ $filterLabels['branch'] ?? 'All Branches' }}</strong>
                    &bull; Session: <strong class="text-slate-900">{{ $filterLabels['session'] ?? 'All Sessions' }}</strong>
                    &bull; Class: <strong class="text-slate-900">{{ $filterLabels['class'] ?? 'All Classes' }}</strong>
                    &bull; Category: <strong class="text-slate-900">{{ $filterLabels['category'] ?? 'All Categories' }}</strong>
                </div>
                <p class="text-[7.8px] font-medium text-slate-500 mt-0.5">
                    Date Range: <strong>{{ $filterLabels['date_range'] ?? 'All Dates' }}</strong>
                    &bull; Invoice: <strong>{{ $filterLabels['invoice_status'] ?? 'All Active Statuses' }}</strong>
                    &bull; Generated: {{ $reportData['generated_at'] ?? now()->format('d M Y, h:i A') }}
                    &bull; Reconciliation: <strong>{{ !empty($recon['is_reconciled']) ? 'VERIFIED' : 'VARIANCE' }}</strong>
                </p>
            </div>
        </div>

        <!-- Pre-Migration Warning (When Schema Is Pending) -->
        @if(!$schemaReady && !empty($schemaWarning))
            <div class="mb-2 p-2.5 border-2 border-amber-500 bg-amber-50 rounded text-amber-900 text-[10px] font-bold">
                {{ $schemaWarning }}
            </div>
        @endif

        <!-- Date Basis Clarification -->
        <div class="mb-2 text-slate-600 bg-slate-50 border border-slate-200 rounded" style="padding: 4px 8px; font-size: 7.2px; line-height: 1.3;">
            <strong>Date Basis:</strong> Gross, Discount, Net Receivable, Cumulative Collected &amp; Due are grouped by Invoice/Due Date (Cohort); Period Collected independently totals Active Cash Receipts by Payment Date. Historical Admission Class attribution uses <em>admission_fee_structures.class_id</em>.
        </div>

        <!-- Locked 6-Column Executive KPI Strip -->
        <div class="kpi-strip">
            <div class="kpi-card" style="border-top: 2px solid #334155;">
                <div class="kpi-label" style="color: #475569;">Gross Billed</div>
                <div class="kpi-val" style="color: #0F172A;">Tk {{ $summary['gross_formatted'] ?? '0.00' }}</div>
            </div>
            <div class="kpi-card" style="border-top: 2px solid #d97706;">
                <div class="kpi-label" style="color: #b45309;">Discount</div>
                <div class="kpi-val" style="color: #92400e;">Tk {{ $summary['discount_formatted'] ?? '0.00' }}</div>
            </div>
            <div class="kpi-card" style="border-top: 2px solid #008ED6;">
                <div class="kpi-label" style="color: #0369a1;">Net Receivable</div>
                <div class="kpi-val" style="color: #0c4a6e;">Tk {{ $summary['net_receivable_formatted'] ?? '0.00' }}</div>
            </div>
            <div class="kpi-card" style="border-top: 2px solid #009A49;">
                <div class="kpi-label" style="color: #047857;">Collected ({{ $summary['collection_rate'] ?? '0.0' }}%)</div>
                <div class="kpi-val" style="color: #065f46;">Tk {{ $summary['collected_formatted'] ?? '0.00' }}</div>
            </div>
            <div class="kpi-card" style="border-top: 2px solid #e11d48;">
                <div class="kpi-label" style="color: #be123c;">Outstanding Due</div>
                <div class="kpi-val" style="color: #9f1239;">Tk {{ $summary['due_formatted'] ?? '0.00' }}</div>
            </div>
            <div class="kpi-card" style="border-top: 2px solid #4f46e5;">
                <div class="kpi-label" style="color: #4338ca;">Period Collected</div>
                <div class="kpi-val" style="color: #3730a3;">Tk {{ $summary['period_collected_formatted'] ?? '0.00' }}</div>
            </div>
        </div>

        <!-- Mode-Specific Reconciled Data Table -->
        <div class="w-full">
            @if($useClassMatrix)
                <div class="mb-1 flex items-center justify-between text-[8.5px] font-bold text-slate-700">
                    <span>
                        Class-wise Fee Head Matrix &bull; Head Column Metric:
                        <strong class="uppercase text-slate-900">{{ $classMatrix['metric_label'] ?? 'Net Receivable' }}</strong>
                    </span>
                    <span class="font-mono">
                        {{ count($matrixRows) }} Class(es) &bull; {{ count($matrixCols) }} Fee Head(s)
                    </span>
                </div>

                <div class="matrix-scroll-wrap">
                    <table class="w-full matrix-table text-left border-collapse">
                        <thead>
                            <tr>
                                <th class="text-center font-black whitespace-nowrap">SL</th>
                                <th class="font-black whitespace-nowrap">Class</th>
                                <th class="text-center font-black whitespace-nowrap">Inv</th>
                                <th class="text-center font-black whitespace-nowrap">Std</th>
                                @foreach($matrixCols as $mCol)
                                    <th class="text-center font-black align-bottom {{ !empty($mCol['is_tuition_head']) ? 'matrix-tuition-col' : 'matrix-head-col' }}">
                                        <div class="mx-auto leading-[1.15] {{ !empty($mCol['is_tuition_head']) ? 'max-w-[60px]' : 'max-w-[52px]' }}">{{ $mCol['head_name'] }}</div>
                                    </th>
                                @endforeach
                                <th class="summary-divider matrix-summary-col text-right font-black whitespace-nowrap">Gross</th>
                                <th class="matrix-summary-col text-right font-black whitespace-nowrap">Disc.</th>
                                <th class="matrix-summary-col text-right font-black whitespace-nowrap">Net Rec.</th>
                                <th class="matrix-summary-col text-right font-black whitespace-nowrap">Collected</th>
                                <th class="matrix-summary-col text-right font-black whitespace-nowrap">Due</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach($matrixRows as $mRow)
                                <tr>
                                    <td class="text-center text-slate-500 whitespace-nowrap">{{ $loop->iteration }}</td>
                                    <td class="font-bold whitespace-nowrap">{{ $mRow['class_name'] }}</td>
                                    <td class="text-center whitespace-nowrap">{{ $mRow['invoice_count'] }}</td>
                                    <td class="text-center whitespace-nowrap">{{ $mRow['student_count'] }}</td>
                                    @foreach($matrixCols as $mCol)
                                        @php
                                            $hKey = $mCol['head_key'];
                                            $cell = $mRow['cells'][$hKey] ?? null;
                                            $isZero = $cell ? !empty($cell['is_zero']) : true;
                                        @endphp
                                        <td class="text-right whitespace-nowrap {{ $isZero ? 'amt-zero' : 'text-slate-900 font-semibold' }}">
                                            {{ $cell['active_value_formatted'] ?? '0.00' }}
                                        </td>
                                    @endforeach
                                    <td class="summary-divider matrix-summary-col text-right whitespace-nowrap">{{ $mRow['gross_formatted'] }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap {{ ($mRow['discount_formatted'] ?? '0.00') !== '0.00' ? 'amt-disc' : 'amt-zero' }}">{{ $mRow['discount_formatted'] }}</td>
                                    <td class="matrix-summary-col text-right font-bold whitespace-nowrap">{{ $mRow['net_receivable_formatted'] }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap {{ ($mRow['collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-coll' : 'amt-zero' }}">{{ $mRow['collected_formatted'] }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap {{ ($mRow['due_formatted'] ?? '0.00') !== '0.00' ? 'amt-due' : 'amt-zero' }}">{{ $mRow['due_formatted'] }}</td>
                                </tr>
                            @endforeach

                            @if(count($matrixRows) > 0)
                                <tr class="grand-total-row">
                                    <td colspan="2" class="uppercase tracking-wide whitespace-nowrap">Grand Total</td>
                                    <td class="text-center whitespace-nowrap">{{ $summary['active_invoice_count'] ?? 0 }}</td>
                                    <td class="text-center whitespace-nowrap">{{ $summary['active_student_count'] ?? 0 }}</td>
                                    @foreach($matrixCols as $mCol)
                                        @php
                                            $hKey = $mCol['head_key'];
                                            $colTotal = $matrixTotals[$hKey] ?? null;
                                        @endphp
                                        <td class="text-right whitespace-nowrap">{{ $colTotal['active_value_formatted'] ?? '0.00' }}</td>
                                    @endforeach
                                    <td class="summary-divider matrix-summary-col text-right whitespace-nowrap">{{ $summary['gross_formatted'] ?? '0.00' }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap amt-disc">{{ $summary['discount_formatted'] ?? '0.00' }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap">{{ $summary['net_receivable_formatted'] ?? '0.00' }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap amt-coll">{{ $summary['collected_formatted'] ?? '0.00' }}</td>
                                    <td class="matrix-summary-col text-right whitespace-nowrap amt-due">{{ $summary['due_formatted'] ?? '0.00' }}</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            @elseif($mode === 'student')
                <div class="table-scroll-wrap">
                    <table class="student-report-table text-left">
                        <colgroup>
                            <col style="width: 2.4%;">
                            <col style="width: 11.8%;">
                            <col style="width: 6.8%;">
                            <col style="width: 13.5%;">
                            <col style="width: 4.4%;">
                            <col style="width: 6.8%;">
                            <col style="width: 5.8%;">
                            <col style="width: 4.6%;">
                            <col style="width: 3.0%;">
                            <col style="width: 5.3%;">
                            <col style="width: 4.4%;">
                            <col style="width: 5.3%;">
                            <col style="width: 5.3%;">
                            <col style="width: 5.3%;">
                            <col style="width: 5.3%;">
                            <col style="width: 10.0%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="text-center whitespace-nowrap">SL</th>
                                <th class="whitespace-nowrap">Invoice No</th>
                                <th class="whitespace-nowrap">Student ID</th>
                                <th>Student Name</th>
                                <th class="whitespace-nowrap">Class</th>
                                <th class="whitespace-nowrap">Branch</th>
                                <th class="whitespace-nowrap">Date</th>
                                <th class="text-center whitespace-nowrap">Status</th>
                                <th class="text-center whitespace-nowrap">Heads</th>
                                <th class="text-right whitespace-nowrap">Gross</th>
                                <th class="text-right whitespace-nowrap">Disc.</th>
                                <th class="text-right whitespace-nowrap">Net Rec.</th>
                                <th class="text-right whitespace-nowrap">Collected</th>
                                <th class="text-right whitespace-nowrap">Due</th>
                                <th class="text-right whitespace-nowrap">Period Coll.</th>
                                <th>Collected By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $r)
                                @php
                                    $statusLabel = (string) ($r['display_status'] ?? 'Unpaid');
                                    $statusClass = match ($statusLabel) {
                                        'Paid' => 'status-paid',
                                        'Partial', 'Partially Paid' => 'status-partial',
                                        'Waived' => 'status-waived',
                                        default => 'status-unpaid',
                                    };
                                    $collectorDisplay = trim((string) ($r['collector_names'] ?? ''));
                                    $hasCollector = $collectorDisplay !== '' && $collectorDisplay !== '—';
                                @endphp
                                <tr>
                                    <td class="text-center text-slate-500 whitespace-nowrap">{{ $loop->iteration }}</td>
                                    <td class="font-bold text-slate-800 whitespace-nowrap">{{ $r['invoice_no'] }}</td>
                                    <td class="text-slate-700 whitespace-nowrap">{{ $r['student_identity'] }}</td>
                                    <td class="font-bold text-slate-900 col-wrap">{{ $r['student_name'] }}</td>
                                    <td class="text-slate-700 whitespace-nowrap">{{ $r['admission_class_name'] }}</td>
                                    <td class="text-slate-700 whitespace-nowrap">{{ $r['branch_name'] }}</td>
                                    <td class="text-slate-600 whitespace-nowrap">{{ $r['invoice_date'] ?? 'N/A' }}</td>
                                    <td class="text-center whitespace-nowrap">
                                        <span class="status-pill {{ $statusClass }}">{{ $statusLabel }}</span>
                                    </td>
                                    <td class="text-center text-slate-700 whitespace-nowrap">{{ $r['head_count'] }}</td>
                                    <td class="text-right whitespace-nowrap">{{ $r['gross_formatted'] }}</td>
                                    <td class="text-right whitespace-nowrap {{ ($r['discount_formatted'] ?? '0.00') !== '0.00' ? 'amt-disc' : 'amt-zero' }}">{{ $r['discount_formatted'] }}</td>
                                    <td class="text-right font-bold whitespace-nowrap">{{ $r['net_receivable_formatted'] }}</td>
                                    <td class="text-right whitespace-nowrap {{ ($r['collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-coll' : 'amt-zero' }}">{{ $r['collected_formatted'] }}</td>
                                    <td class="text-right whitespace-nowrap {{ ($r['due_formatted'] ?? '0.00') !== '0.00' ? 'amt-due' : 'amt-zero' }}">{{ $r['due_formatted'] }}</td>
                                    <td class="text-right whitespace-nowrap {{ ($r['period_collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-period' : 'amt-zero' }}">{{ $r['period_collected_formatted'] }}</td>
                                    <td class="col-wrap {{ $hasCollector ? 'font-semibold text-slate-800' : 'text-center amt-zero' }}">{{ $hasCollector ? $collectorDisplay : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="16" class="text-center py-6 font-bold text-slate-500">
                                        {{ !$schemaReady ? 'No data rendered while schema migrations are pending.' : 'No active admission fee records matched the selected filters.' }}
                                    </td>
                                </tr>
                            @endforelse

                            @if(count($rows) > 0)
                                <tr class="grand-total-row">
                                    <td colspan="8" class="uppercase tracking-wide whitespace-nowrap">Grand Total ({{ $summary['active_invoice_count'] ?? 0 }} Active Invoices / {{ $summary['active_student_count'] ?? 0 }} Students)</td>
                                    <td class="text-center amt-zero whitespace-nowrap">—</td>
                                    <td class="text-right whitespace-nowrap">{{ $summary['gross_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right whitespace-nowrap amt-disc">{{ $summary['discount_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right whitespace-nowrap">{{ $summary['net_receivable_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right whitespace-nowrap amt-coll">{{ $summary['collected_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right whitespace-nowrap amt-due">{{ $summary['due_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right whitespace-nowrap amt-period">{{ $summary['period_collected_formatted'] ?? '0.00' }}</td>
                                    <td class="text-center amt-zero whitespace-nowrap">—</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            @else
                <div class="table-scroll-wrap">
                    <table class="w-full report-table text-left border-collapse">
                        <thead>
                            @if($mode === 'branch')
                                <tr>
                                    <th class="text-center whitespace-nowrap">SL</th>
                                    <th>Branch</th>
                                    <th class="text-center">Invoices</th>
                                    <th class="text-center">Students</th>
                                    <th class="text-right">Gross</th>
                                    <th class="text-right">Discount</th>
                                    <th class="text-right">Net Receivable</th>
                                    <th class="text-right">Collected (Cumul.)</th>
                                    <th class="text-right">Due</th>
                                    <th class="text-right">Period Collected</th>
                                    <th class="text-right">Rate</th>
                                </tr>
                            @elseif($mode === 'class')
                                <tr>
                                    <th class="text-center whitespace-nowrap">SL</th>
                                    <th>Admission Class</th>
                                    <th class="text-center">Invoices</th>
                                    <th class="text-center">Students</th>
                                    <th class="text-right">Gross</th>
                                    <th class="text-right">Discount</th>
                                    <th class="text-right">Net Receivable</th>
                                    <th class="text-right">Collected (Cumul.)</th>
                                    <th class="text-right">Due</th>
                                    <th class="text-right">Period Collected</th>
                                    <th class="text-right">Rate</th>
                                </tr>
                            @else
                                <tr>
                                    <th class="text-center whitespace-nowrap">SL</th>
                                    <th>Fee Category</th>
                                    <th>Fee Head</th>
                                    <th class="text-center">Tuition</th>
                                    <th class="text-center">Invoices</th>
                                    <th class="text-right">Gross</th>
                                    <th class="text-right">Discount</th>
                                    <th class="text-right">Net Receivable</th>
                                    <th class="text-right">Collected (Cumul.)</th>
                                    <th class="text-right">Due</th>
                                    <th class="text-right">Period Collected</th>
                                    <th class="text-right">Rate</th>
                                </tr>
                            @endif
                        </thead>

                        <tbody>
                            @forelse($rows as $r)
                                @if($mode === 'branch')
                                    <tr>
                                        <td class="text-center text-slate-500">{{ $loop->iteration }}</td>
                                        <td class="font-bold">{{ $r['branch_name'] }}</td>
                                        <td class="text-center">{{ $r['invoice_count'] }}</td>
                                        <td class="text-center">{{ $r['student_count'] }}</td>
                                        <td class="text-right">{{ $r['gross_formatted'] }}</td>
                                        <td class="text-right {{ ($r['discount_formatted'] ?? '0.00') !== '0.00' ? 'amt-disc' : 'amt-zero' }}">{{ $r['discount_formatted'] }}</td>
                                        <td class="text-right font-bold">{{ $r['net_receivable_formatted'] }}</td>
                                        <td class="text-right {{ ($r['collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-coll' : 'amt-zero' }}">{{ $r['collected_formatted'] }}</td>
                                        <td class="text-right {{ ($r['due_formatted'] ?? '0.00') !== '0.00' ? 'amt-due' : 'amt-zero' }}">{{ $r['due_formatted'] }}</td>
                                        <td class="text-right {{ ($r['period_collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-period' : 'amt-zero' }}">{{ $r['period_collected_formatted'] }}</td>
                                        <td class="text-right font-semibold">{{ $r['collection_rate'] }}%</td>
                                    </tr>
                                @elseif($mode === 'class')
                                    <tr>
                                        <td class="text-center text-slate-500">{{ $loop->iteration }}</td>
                                        <td class="font-bold">{{ $r['class_name'] }}</td>
                                        <td class="text-center">{{ $r['invoice_count'] }}</td>
                                        <td class="text-center">{{ $r['student_count'] }}</td>
                                        <td class="text-right">{{ $r['gross_formatted'] }}</td>
                                        <td class="text-right {{ ($r['discount_formatted'] ?? '0.00') !== '0.00' ? 'amt-disc' : 'amt-zero' }}">{{ $r['discount_formatted'] }}</td>
                                        <td class="text-right font-bold">{{ $r['net_receivable_formatted'] }}</td>
                                        <td class="text-right {{ ($r['collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-coll' : 'amt-zero' }}">{{ $r['collected_formatted'] }}</td>
                                        <td class="text-right {{ ($r['due_formatted'] ?? '0.00') !== '0.00' ? 'amt-due' : 'amt-zero' }}">{{ $r['due_formatted'] }}</td>
                                        <td class="text-right {{ ($r['period_collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-period' : 'amt-zero' }}">{{ $r['period_collected_formatted'] }}</td>
                                        <td class="text-right font-semibold">{{ $r['collection_rate'] }}%</td>
                                    </tr>
                                @else
                                    <tr>
                                        <td class="text-center text-slate-500">{{ $loop->iteration }}</td>
                                        <td class="font-semibold">{{ $r['category_name'] }}</td>
                                        <td class="font-bold">{{ $r['head_name'] }}</td>
                                        <td class="text-center">{{ !empty($r['is_tuition_head']) ? 'Yes' : 'No' }}</td>
                                        <td class="text-center">{{ $r['invoice_count'] }}</td>
                                        <td class="text-right">{{ $r['gross_formatted'] }}</td>
                                        <td class="text-right {{ ($r['discount_formatted'] ?? '0.00') !== '0.00' ? 'amt-disc' : 'amt-zero' }}">{{ $r['discount_formatted'] }}</td>
                                        <td class="text-right font-bold">{{ $r['net_receivable_formatted'] }}</td>
                                        <td class="text-right {{ ($r['collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-coll' : 'amt-zero' }}">{{ $r['collected_formatted'] }}</td>
                                        <td class="text-right {{ ($r['due_formatted'] ?? '0.00') !== '0.00' ? 'amt-due' : 'amt-zero' }}">{{ $r['due_formatted'] }}</td>
                                        <td class="text-right {{ ($r['period_collected_formatted'] ?? '0.00') !== '0.00' ? 'amt-period' : 'amt-zero' }}">{{ $r['period_collected_formatted'] }}</td>
                                        <td class="text-right font-semibold">{{ $r['collection_rate'] }}%</td>
                                    </tr>
                                @endif
                            @empty
                                <tr>
                                    <td colspan="{{ $mode === 'head' ? 12 : 11 }}" class="text-center py-6 font-bold text-slate-500">
                                        {{ !$schemaReady ? 'No data rendered while schema migrations are pending.' : 'No active admission fee records matched the selected filters.' }}
                                    </td>
                                </tr>
                            @endforelse

                            @if(count($rows) > 0)
                                <tr class="grand-total-row">
                                    @if($mode === 'branch' || $mode === 'class')
                                        <td colspan="2" class="uppercase tracking-wider">Grand Total</td>
                                        <td class="text-center">{{ $summary['active_invoice_count'] ?? 0 }}</td>
                                        <td class="text-center">{{ $summary['active_student_count'] ?? 0 }}</td>
                                    @else
                                        <td colspan="4" class="uppercase tracking-wider">Grand Total</td>
                                        <td class="text-center">{{ $summary['active_invoice_count'] ?? 0 }}</td>
                                    @endif
                                    <td class="text-right">{{ $summary['gross_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right amt-disc">{{ $summary['discount_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right">{{ $summary['net_receivable_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right amt-coll">{{ $summary['collected_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right amt-due">{{ $summary['due_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right amt-period">{{ $summary['period_collected_formatted'] ?? '0.00' }}</td>
                                    <td class="text-right">{{ $summary['collection_rate'] ?? '0.0' }}%</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <!-- Compact Signature Footer for Official Auditing -->
        <div class="sig-footer">
            <div class="pt-5 grid grid-cols-4 gap-6 text-center text-[10px] font-bold text-slate-700">
                <div>
                    <div class="border-t border-slate-400 pt-1">Prepared By</div>
                </div>
                <div>
                    <div class="border-t border-slate-400 pt-1">Accountant / Cashier</div>
                </div>
                <div>
                    <div class="border-t border-slate-400 pt-1">Internal Auditor</div>
                </div>
                <div>
                    <div class="border-t border-slate-400 pt-1">Principal / Head of Institute</div>
                </div>
            </div>

            <div class="mt-2.5 pt-1.5 border-t border-slate-200 flex justify-between items-center text-[8px] text-slate-500">
                <span>Admission Fee Report &bull; MACS Education Management System</span>
                <span>Printed on: {{ now()->format('d M Y, h:i:s A') }}</span>
            </div>
        </div>

    </div>

</body>
</html>
