<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $mode = $report['mode'] ?? 'daily';
        $view = $report['view'] ?? 'daily';
        $kpi = $report['kpi'] ?? [];
        $reportTitle = $mode === 'daily'
            ? 'Daily Staff Attendance Report'
            : ($view === 'summary' ? 'Staff Attendance Summary Report (Logged Days)' : 'Staff Attendance Chronological Detail Report');
        $isLandscape = ($orientation ?? 'portrait') === 'landscape';
    @endphp
    <title>{{ $reportTitle }} — {{ $report['period_label'] }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            color: #0F1E2C;
            background: #f1f5f9;
        }
        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }
        @media screen {
            body {
                padding: 24px;
                display: flex;
                flex-direction: column;
                align-items: center;
                min-height: 100vh;
            }
            .print-sheet {
                width: {{ $isLandscape ? '297mm' : '210mm' }};
                min-height: {{ $isLandscape ? '210mm' : '297mm' }};
                background: #ffffff;
                padding: 10mm;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.08);
                box-sizing: border-box;
                display: flex;
                flex-direction: column;
            }
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
                margin: 0;
                color: #000000;
            }
            .print-sheet {
                width: 100%;
                padding: 0;
                border: none;
                box-shadow: none;
                display: flex;
                flex-direction: column;
            }
            .no-print {
                display: none !important;
            }
            @page {
                size: A4 {{ $isLandscape ? 'landscape' : 'portrait' }};
                margin: 8mm;
                @bottom-right {
                    content: "Page " counter(page) " of " counter(pages);
                    font-size: 8px;
                    color: #64748b;
                }
            }
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
        }
        .report-table thead {
            display: table-header-group;
        }
        .report-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .report-table th,
        .report-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            font-size: {{ $isLandscape ? '9px' : '9.5px' }};
            line-height: 1.3;
            vertical-align: middle;
        }
        .report-table thead th {
            background-color: #f1f5f9 !important;
            color: #0f172a;
            font-size: 8.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    </style>
</head>
<body>

    <!-- Action Bar (Hidden on Print) -->
    <div class="fixed top-5 right-6 flex items-center gap-2.5 no-print z-50">
        <button type="button" onclick="window.print()"
                class="bg-gray-900 hover:bg-black text-white text-xs font-black uppercase tracking-widest py-2.5 px-5 rounded-xl shadow-lg flex items-center gap-2 cursor-pointer">
            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.4">
                <polyline points="6 9 6 2 18 2 18 9"></polyline>
                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                <rect x="6" y="14" width="12" height="8"></rect>
            </svg>
            Print A4
        </button>
        <button type="button" onclick="window.close()"
                class="bg-white border-2 border-gray-200 hover:bg-gray-50 text-gray-700 text-xs font-black uppercase tracking-widest py-2 px-4 rounded-xl shadow-sm cursor-pointer">
            Close
        </button>
    </div>

    <div class="print-sheet">
        <!-- Institutional Letterhead -->
        <div class="flex justify-between items-center border-b-2 border-gray-900 pb-3 mb-3">
            <div class="flex items-center gap-3.5">
                <img src="{{ asset('img/macs_logo.jpeg') }}" class="w-14 h-14 object-contain rounded" alt="MACS Logo">
                <div>
                    <h1 class="text-xl font-black uppercase tracking-tight text-gray-900 leading-none">MACS School &amp; College</h1>
                    <p class="text-[11px] font-semibold text-gray-600 mt-1">Jalalpur, Pabna Sadar, Pabna</p>
                    <p class="text-[10px] font-medium text-gray-500">Phone: 01896-220299, 01896-220300</p>
                </div>
            </div>
            <div class="text-right">
                <span class="text-[9px] font-black uppercase border border-gray-800 px-2 py-0.5 bg-gray-100 inline-block rounded tracking-wider">
                    Human Resources &amp; Attendance
                </span>
                <h2 class="text-base font-black uppercase text-gray-900 tracking-tight mt-1 leading-tight">
                    {{ $reportTitle }}
                </h2>
                <p class="text-[10.5px] font-semibold text-gray-700 mt-1">
                    Period: <strong class="text-gray-900">{{ $report['period_label'] }}</strong>
                </p>
            </div>
        </div>

        <!-- Active Filter Pills -->
        @if(!empty($report['filter_badges']))
        <div class="flex flex-wrap items-center gap-1.5 mb-3 text-[9.5px]">
            <span class="font-black uppercase tracking-wider text-gray-500 mr-1">Filters:</span>
            @foreach($report['filter_badges'] as $badge)
                <span class="px-2 py-0.5 rounded border border-gray-300 bg-gray-50 font-semibold text-gray-800">
                    <span class="text-gray-500">{{ $badge['label'] }}:</span> {{ $badge['value'] }}
                </span>
            @endforeach
        </div>
        @endif

        <!-- Compact KPI Strip -->
        @if($mode === 'daily')
        <div class="grid grid-cols-7 gap-2 mb-3 text-center">
            <div class="border border-gray-300 rounded px-2 py-1.5 bg-gray-50">
                <div class="text-[8px] font-black uppercase text-gray-500">Total Staff</div>
                <div class="text-sm font-black font-mono text-gray-900">{{ $kpi['total_staff'] ?? 0 }}</div>
            </div>
            <div class="border border-emerald-300 rounded px-2 py-1.5 bg-emerald-50">
                <div class="text-[8px] font-black uppercase text-emerald-700">Present</div>
                <div class="text-sm font-black font-mono text-emerald-700">{{ $kpi['present_count'] ?? 0 }}</div>
            </div>
            <div class="border border-amber-300 rounded px-2 py-1.5 bg-amber-50">
                <div class="text-[8px] font-black uppercase text-amber-700">Late</div>
                <div class="text-sm font-black font-mono text-amber-700">{{ $kpi['late_count'] ?? 0 }}</div>
            </div>
            <div class="border border-rose-300 rounded px-2 py-1.5 bg-rose-50">
                <div class="text-[8px] font-black uppercase text-rose-700">Absent</div>
                <div class="text-sm font-black font-mono text-rose-700">{{ $kpi['absent_count'] ?? 0 }}</div>
            </div>
            <div class="border border-indigo-300 rounded px-2 py-1.5 bg-indigo-50">
                <div class="text-[8px] font-black uppercase text-indigo-700">Pending</div>
                <div class="text-sm font-black font-mono text-indigo-700">{{ $kpi['pending_count'] ?? 0 }}</div>
            </div>
            <div class="border border-sky-300 rounded px-2 py-1.5 bg-sky-50">
                <div class="text-[8px] font-black uppercase text-sky-700">Missing Out</div>
                <div class="text-sm font-black font-mono text-sky-700">{{ $kpi['missing_out_count'] ?? 0 }}</div>
            </div>
            <div class="border border-gray-300 rounded px-2 py-1.5 bg-gray-100">
                <div class="text-[8px] font-black uppercase text-gray-600">Not Punched</div>
                <div class="text-sm font-black font-mono text-gray-700">{{ $kpi['not_punched_count'] ?? 0 }}</div>
            </div>
        </div>
        @else
        <div class="grid grid-cols-6 gap-2 mb-3 text-center">
            <div class="border border-gray-300 rounded px-2 py-1.5 bg-gray-50">
                <div class="text-[8px] font-black uppercase text-gray-500">Tracked Staff</div>
                <div class="text-sm font-black font-mono text-gray-900">{{ $kpi['tracked_staff'] ?? 0 }}</div>
            </div>
            <div class="border border-gray-300 rounded px-2 py-1.5 bg-gray-50">
                <div class="text-[8px] font-black uppercase text-gray-500">Logged Entries</div>
                <div class="text-sm font-black font-mono text-gray-900">{{ $kpi['total_logged_days'] ?? 0 }}</div>
            </div>
            <div class="border border-emerald-300 rounded px-2 py-1.5 bg-emerald-50">
                <div class="text-[8px] font-black uppercase text-emerald-700">Present / Late</div>
                <div class="text-sm font-black font-mono text-emerald-700">{{ ($kpi['present_count'] ?? 0) }} / {{ ($kpi['late_count'] ?? 0) }}</div>
            </div>
            <div class="border border-rose-300 rounded px-2 py-1.5 bg-rose-50">
                <div class="text-[8px] font-black uppercase text-rose-700">Absent / Pending</div>
                <div class="text-sm font-black font-mono text-rose-700">{{ ($kpi['absent_count'] ?? 0) }} / {{ ($kpi['pending_count'] ?? 0) }}</div>
            </div>
            <div class="border border-sky-300 rounded px-2 py-1.5 bg-sky-50">
                <div class="text-[8px] font-black uppercase text-sky-700">Total Hours</div>
                <div class="text-sm font-black font-mono text-sky-700">{{ $kpi['total_hours_display'] ?? '—' }}</div>
            </div>
            <div class="border border-emerald-300 rounded px-2 py-1.5 bg-emerald-50">
                <div class="text-[8px] font-black uppercase text-emerald-700">Attendance % (Logged)</div>
                <div class="text-sm font-black font-mono text-emerald-700">{{ number_format((float) ($kpi['attendance_pct'] ?? 0), 1) }}%</div>
            </div>
        </div>
        @endif

        @if(!empty($report['detail_truncated']))
        <div class="mb-2 px-3 py-1.5 border border-amber-300 bg-amber-50 rounded text-[9.5px] font-semibold text-amber-800">
            Showing first {{ count($report['detail_rows']) }} of {{ $report['detail_total'] }} chronological entries. Filter by a specific staff member or narrower date range to print every row.
        </div>
        @endif

        <!-- Report Table -->
        <div class="flex-1">
            @if($mode === 'daily')
            <table class="report-table">
                <thead>
                    <tr>
                        <th class="text-center w-8">SL</th>
                        <th class="text-left">Staff Profile</th>
                        <th class="text-center">Schedule</th>
                        <th class="text-center">Check-In</th>
                        <th class="text-center">Check-Out</th>
                        <th class="text-center">Duration</th>
                        <th class="text-center">Status</th>
                        <th class="text-left">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['rows'] as $idx => $row)
                    <tr>
                        <td class="text-center font-mono font-bold">{{ $idx + 1 }}</td>
                        <td>
                            <div class="font-bold text-gray-900">{{ $row['display_name'] }}@if(!$row['has_login']) <span class="text-[7.5px] font-bold text-gray-500 uppercase">[No Login]</span>@endif</div>
                            <div class="text-[8px] text-gray-500 font-mono">
                                ID: {{ $row['employee_id'] ?: 'N/A' }}
                                @if($row['designation']) · {{ $row['designation'] }} @endif
                                @if($row['biometric_id']) · Bio: {{ $row['biometric_id'] }} @endif
                            </div>
                        </td>
                        <td class="text-center">
                            <div class="font-mono font-semibold text-gray-800">{{ $row['schedule']['display_range'] }}</div>
                            <div class="text-[7.5px] text-gray-500 uppercase">{{ $row['schedule']['source_label'] }}</div>
                        </td>
                        <td class="text-center font-mono">
                            <div class="font-bold text-gray-900">{{ $row['check_in_display'] }}</div>
                            @if($row['late_label'])<div class="text-[7.5px] font-bold text-amber-700">{{ $row['late_label'] }}</div>@endif
                        </td>
                        <td class="text-center font-mono">
                            <div class="font-bold text-gray-900">{{ $row['check_out_display'] }}</div>
                            @if($row['missing_out'])
                                <div class="text-[7.5px] font-bold text-sky-700">Missing Out</div>
                            @elseif($row['early_out_label'])
                                <div class="text-[7.5px] font-bold text-amber-700">{{ $row['early_out_label'] }}</div>
                            @endif
                        </td>
                        <td class="text-center font-mono font-semibold">{{ $row['duration_display'] }}</td>
                        <td class="text-center font-black uppercase text-[8px]">{{ $row['status'] }}</td>
                        <td class="text-[8.5px] text-gray-600">{{ $row['remarks'] ?: '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-8 text-gray-500 font-semibold">No staff attendance records match the selected filters.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            @elseif($view === 'summary')
            <table class="report-table">
                <thead>
                    <tr>
                        <th class="text-center w-8">SL</th>
                        <th class="text-left">Staff Profile</th>
                        <th class="text-center">Schedule</th>
                        <th class="text-center">Logged Days</th>
                        <th class="text-center">Present</th>
                        <th class="text-center">Late</th>
                        <th class="text-center">Absent</th>
                        <th class="text-center">Pending</th>
                        <th class="text-center">Missing Out</th>
                        <th class="text-center">Total Hours</th>
                        <th class="text-center">Attendance %</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['summary_rows'] as $idx => $row)
                    <tr>
                        <td class="text-center font-mono font-bold">{{ $idx + 1 }}</td>
                        <td>
                            <div class="font-bold text-gray-900">{{ $row['display_name'] }}@if(!$row['has_login']) <span class="text-[7.5px] font-bold text-gray-500 uppercase">[No Login]</span>@endif</div>
                            <div class="text-[8px] text-gray-500 font-mono">
                                ID: {{ $row['employee_id'] ?: 'N/A' }}
                                @if($row['designation']) · {{ $row['designation'] }} @endif
                            </div>
                        </td>
                        <td class="text-center">
                            <div class="font-mono font-semibold">{{ $row['schedule']['display_range'] }}</div>
                            <div class="text-[7.5px] text-gray-500 uppercase">{{ $row['schedule']['source_label'] }}</div>
                        </td>
                        <td class="text-center font-mono font-bold">{{ $row['logged_days'] }}</td>
                        <td class="text-center font-mono font-bold text-emerald-700">{{ $row['present'] }}</td>
                        <td class="text-center font-mono font-bold text-amber-700">{{ $row['late'] }}</td>
                        <td class="text-center font-mono font-bold text-rose-700">{{ $row['absent'] }}</td>
                        <td class="text-center font-mono font-bold text-indigo-700">{{ $row['pending'] }}</td>
                        <td class="text-center font-mono font-bold text-sky-700">{{ $row['missing_out'] }}</td>
                        <td class="text-center font-mono font-semibold">{{ $row['total_hours_display'] }}</td>
                        <td class="text-center font-mono font-black">{{ $row['attendance_pct'] !== null ? number_format((float) $row['attendance_pct'], 1) . '%' : '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="11" class="text-center py-8 text-gray-500 font-semibold">No staff summary records match the selected filters.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            <p class="mt-2 text-[8.5px] text-gray-500">Formula: Attendance % = (Present + Late) / Logged Days &times; 100.</p>
            @else
            <table class="report-table">
                <thead>
                    <tr>
                        <th class="text-center w-8">SL</th>
                        <th class="text-center">Date</th>
                        <th class="text-left">Staff Profile</th>
                        <th class="text-center">Schedule</th>
                        <th class="text-center">Check-In</th>
                        <th class="text-center">Check-Out</th>
                        <th class="text-center">Duration</th>
                        <th class="text-center">Status</th>
                        <th class="text-left">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['detail_rows'] as $idx => $row)
                    <tr>
                        <td class="text-center font-mono font-bold">{{ $idx + 1 }}</td>
                        <td class="text-center font-mono whitespace-nowrap">
                            <div class="font-bold text-gray-900">{{ $row['date_display'] }}</div>
                            <div class="text-[7.5px] text-gray-500 uppercase">{{ $row['day_name'] }}</div>
                        </td>
                        <td>
                            <div class="font-bold text-gray-900">{{ $row['display_name'] }}</div>
                            <div class="text-[8px] text-gray-500 font-mono">ID: {{ $row['employee_id'] ?: 'N/A' }}</div>
                        </td>
                        <td class="text-center">
                            <div class="font-mono font-semibold">{{ $row['schedule']['display_range'] }}</div>
                            <div class="text-[7.5px] text-gray-500 uppercase">{{ $row['schedule']['source_label'] }}</div>
                        </td>
                        <td class="text-center font-mono">
                            <div class="font-bold text-gray-900">{{ $row['check_in_display'] }}</div>
                            @if($row['late_label'])<div class="text-[7.5px] font-bold text-amber-700">{{ $row['late_label'] }}</div>@endif
                        </td>
                        <td class="text-center font-mono">
                            <div class="font-bold text-gray-900">{{ $row['check_out_display'] }}</div>
                            @if($row['missing_out'])
                                <div class="text-[7.5px] font-bold text-sky-700">Missing Out</div>
                            @elseif($row['early_out_label'])
                                <div class="text-[7.5px] font-bold text-amber-700">{{ $row['early_out_label'] }}</div>
                            @endif
                        </td>
                        <td class="text-center font-mono font-semibold">{{ $row['duration_display'] }}</td>
                        <td class="text-center font-black uppercase text-[8px]">{{ $row['status'] }}</td>
                        <td class="text-[8.5px] text-gray-600">{{ $row['remarks'] ?: '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="text-center py-8 text-gray-500 font-semibold">No chronological logs found for the selected range and filters.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            @endif
        </div>

        <!-- Signature Footer -->
        <div class="mt-10 pt-4 grid grid-cols-2 gap-16 text-center text-xs font-bold text-gray-800">
            <div>
                <div class="border-t border-gray-500 pt-1.5 w-52 mx-auto">Prepared By</div>
            </div>
            <div>
                <div class="border-t border-gray-500 pt-1.5 w-52 mx-auto">Head Teacher / Principal</div>
            </div>
        </div>

        <div class="mt-4 pt-2 border-t border-gray-200 flex justify-between items-center text-[9px] text-gray-500">
            <span>Staff Attendance Report &bull; MACS School &amp; College ERP</span>
            <span>Printed on: {{ $report['generated_at'] }} (Asia/Dhaka)</span>
        </div>
    </div>

</body>
</html>
