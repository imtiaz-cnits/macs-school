<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Tabulation Sheet - {{ $schoolClass->class_name }}{{ !empty($section) ? ' - ' . $section->section_name : '' }}</title>
    <style>
        @page {
            size: a4 landscape;
            margin: 3mm 4mm 9mm 4mm;
        }

        /* Embedded TrueType Fonts for Crisp DomPDF Typography */
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fontInterRegular ?? str_replace('\\', '/', public_path('fonts/Inter-Regular.ttf')) }}') format('truetype');
        }
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $fontInterSemiBold ?? str_replace('\\', '/', public_path('fonts/Inter-SemiBold.ttf')) }}') format('truetype');
        }
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fontInterBold ?? str_replace('\\', '/', public_path('fonts/Inter-Bold.ttf')) }}') format('truetype');
        }
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 800;
            src: url('{{ $fontInterExtraBold ?? str_replace('\\', '/', public_path('fonts/Inter-ExtraBold.ttf')) }}') format('truetype');
        }
        @font-face {
            font-family: 'Noto Serif Bengali';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fontNotoRegular ?? str_replace('\\', '/', public_path('fonts/NotoSerifBengali-Regular.ttf')) }}') format('truetype');
        }
        @font-face {
            font-family: 'Noto Serif Bengali';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fontNotoBold ?? str_replace('\\', '/', public_path('fonts/NotoSerifBengali-Bold.ttf')) }}') format('truetype');
        }

        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', 'Noto Serif Bengali', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #0F1E2C;
            font-size: 8px;
            line-height: 1.15;
            background: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        /* Header Layout (Clean & Centered) */
        .header-container {
            margin-bottom: 3px;
            width: 100%;
        }
        .header-table td {
            vertical-align: middle;
            border: none;
            padding: 0;
        }
        .school-name {
            font-size: 16px;
            font-weight: 800;
            color: #0F1E2C;
            letter-spacing: -0.3px;
            text-transform: uppercase;
            line-height: 1.1;
        }
        .school-address {
            font-size: 8px;
            font-weight: 600;
            color: #475569;
            margin-top: 1px;
        }
        .report-badge {
            display: inline-block;
            background-color: #008ED6;
            color: #ffffff;
            font-size: 7.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            padding: 1.2px 11px;
            border-radius: 12px;
            margin-top: 1.5px;
        }
        .exam-banner-title {
            font-size: 8.2px;
            font-weight: 700;
            color: #008ED6;
            margin-top: 1.2px;
            letter-spacing: 0.2px;
        }

        /* Main Tabulation Table */
        .tabulation-table {
            width: 100%;
            border-collapse: collapse;
            border: 1.2px solid #1E293B;
            margin-bottom: 0;
        }
        thead {
            display: table-header-group;
        }
        tr {
            page-break-inside: avoid;
        }

        /* Table Headers */
        .th-main {
            background-color: #008ED6;
            color: #ffffff;
            font-weight: 700;
            text-align: center;
            padding: 2.5px 1.5px;
            border: 1px solid #1E293B;
            text-transform: uppercase;
            letter-spacing: 0.1px;
            font-size: 8.5px;
        }
        .th-roll {
            width: 20px;
            min-width: 18px;
            max-width: 22px;
            font-size: 8.5px;
            font-weight: 800;
            letter-spacing: 0.1px;
            text-align: center;
            padding: 2.5px 1.5px;
        }
        .th-student {
            width: 95px;
            min-width: 85px;
            max-width: 100px;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 0.2px;
            text-align: left;
            padding: 2.5px 2px 2.5px 4px !important;
        }
        .th-summary {
            background-color: #009A49;
            border-color: #047857;
            font-size: 8.2px;
            font-weight: 800;
            width: 22px;
            min-width: 20px;
            max-width: 24px;
            padding: 2.5px 1.5px;
        }
        .th-sub {
            background-color: #0277B5;
            color: #ffffff;
            font-size: 7.2px;
            font-weight: 700;
            text-align: center;
            padding: 1.8px 0.8px;
            border: 1px solid #1E293B;
            text-transform: uppercase;
            width: 18px;
            min-width: 16px;
            max-width: 20px;
            letter-spacing: -0.1px;
        }
        .th-sub-total {
            background-color: #0369A1;
            font-weight: 800;
            width: 20px;
            min-width: 18px;
            max-width: 22px;
        }

        /* Table Body Cells - Comfortable, Airy, Readable 9px Row Spacing */
        .tabulation-table td {
            border: 1px solid #1E293B;
            padding: 2.5px 1.5px;
            text-align: center;
            font-size: 9px;
            font-weight: 600;
            color: #1E293B;
            vertical-align: middle;
            line-height: 1.25;
        }
        .tabulation-table tr:nth-child(even) td {
            background-color: #F8FAFC;
        }

        /* Roll & Student Name Cells */
        .td-roll {
            text-align: center !important;
            font-weight: 800;
            color: #0F1E2C;
            font-size: 9px;
            padding: 2.5px 1.5px !important;
            width: 20px;
        }
        .td-student {
            text-align: left !important;
            padding: 2.5px 3px 2.5px 5px !important;
            font-weight: 700;
            color: #0F1E2C;
            font-size: 9px;
            white-space: nowrap;
            width: 95px;
        }

        /* Mark Cells */
        .td-mark {
            font-size: 9px;
            color: #334155;
            font-weight: 600;
            padding: 2.5px 1px !important;
            width: 18px;
            min-width: 16px;
        }
        .td-total {
            font-weight: 800;
            color: #0F1E2C;
            font-size: 9px;
            width: 20px;
            min-width: 18px;
        }
        .mark-fail {
            color: #DC2626 !important;
            font-weight: 800 !important;
            background-color: #FEF2F2 !important;
        }

        /* Summary Column Cells */
        .td-summary {
            font-size: 9px;
            font-weight: 700;
            text-align: center;
            width: 22px;
            min-width: 20px;
            padding: 2.5px 1.5px !important;
        }
        .td-grand-total {
            font-weight: 800;
            color: #0F1E2C;
        }
        .rank-badge {
            display: inline-block;
            background-color: #F1F5F9;
            border: 1px solid #CBD5E1;
            color: #0F1E2C;
            padding: 0.5px 3px;
            border-radius: 3px;
            font-weight: 800;
            font-size: 8.8px;
            line-height: 1.15;
        }

        /* Final Grade Text */
        .grade-pill {
            font-weight: 800;
            font-size: 9px;
        }
        .grade-aplus, .grade-a { color: #009A49; }
        .grade-aminus, .grade-b { color: #0284C7; }
        .grade-c, .grade-d { color: #D97706; }
        .grade-fail { color: #DC2626 !important; font-weight: 800; }

        .no-data-cell {
            padding: 20px;
            text-align: center;
            font-weight: 700;
            color: #DC2626;
            font-size: 11px;
            background-color: #FEF2F2;
        }

        /* Every-Page Reserved Footer Bar (inside 9mm @page bottom margin) */
        .document-footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -6.5mm;
            height: 5.5mm;
            width: 100%;
            border-top: 1px solid #E2E8F0;
            padding-top: 1.5px;
        }
        .footer-table {
            width: 100%;
            margin: 0;
        }
        .footer-table td {
            border: none;
            font-size: 6.8px;
            color: #94A3B8;
            font-weight: 500;
            padding: 1px 0;
        }

        /* Guaranteed 20mm Clearance Below Final Row Before Last-Page-Only Signatures */
        .signature-clearance {
            height: 20mm;
            width: 100%;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        /* Last-Page-Only Bottom-Pinned Signatures (Rendered after .signature-clearance in final part) */
        .signatures-section {
            position: fixed;
            left: 0;
            right: 0;
            bottom: 1mm;
            height: 15mm;
            width: 100%;
        }
        .signatures-table {
            width: 100%;
            margin: 0;
        }
        .signatures-table td {
            border: none;
            text-align: center;
            vertical-align: bottom;
            font-size: 8px;
            font-weight: 700;
            color: #334155;
            width: 33.33%;
            padding: 22px 0 0 0;
        }
        .sig-line {
            display: inline-block;
            width: 145px;
            border-top: 1.2px dashed #94A3B8;
            padding-top: 2.5px;
        }
    </style>
</head>
<body>

<!-- Every-Page Reserved Footer Bar (inside 9mm @page bottom margin) -->
<div class="document-footer">
    <table class="footer-table">
        <tr>
            <td style="text-align: left;">Generated on: {{ date('d M Y, h:i A') }}</td>
        </tr>
    </table>
</div>

@php
    $chunks = $subjectChunks ?? collect([$schedules]);
    $isMultiPart = $chunks->count() > 1;
    $className = strtolower(trim($schoolClass->class_name ?? ''));
    $isHighSchool = in_array($className, ['ten', 'class ten', '10', 'class 10']);
    $activeComponentMode = $isHighSchool ? 'all' : ($componentMode ?? 'all');
    $subjectColspan = 4;
    if (!$isHighSchool) {
        if ($activeComponentMode === 'ct_only' || $activeComponentMode === 'mt_only' || $activeComponentMode === 'terminal_only') {
            $subjectColspan = 2;
        } elseif ($activeComponentMode === 'ct_mt') {
            $subjectColspan = 4;
        }
    }
@endphp

@foreach($chunks as $chunkIndex => $chunkSchedules)
    @php
        $isLastPart = ($chunkIndex === $chunks->count() - 1);
        $partNumber = $chunkIndex + 1;
        $totalParts = $chunks->count();
    @endphp

    <div class="tabulation-part" style="{{ !$loop->first ? 'page-break-before: always;' : '' }}">

        <!-- Header Section (Compact & Dead Centered) -->
        <div class="header-container">
            <table class="header-table">
                <tr>
                    <!-- Left: School Logo -->
                    <td style="width: 12%; text-align: left; vertical-align: middle;">
                        @if(!empty($logoSrc))
                            <img src="{{ $logoSrc }}" style="width: 40px; height: 40px; object-fit: contain;" alt="MACS Logo" />
                        @else
                            <div style="width: 40px; height: 40px; border: 1.5px solid #008ED6; border-radius: 6px; text-align: center; line-height: 40px; font-weight: 800; color: #008ED6; font-size: 9.5px;">MACS</div>
                        @endif
                    </td>

                    <!-- Center: School Details & Tabulation Banner (Dead Center) -->
                    <td style="width: 76%; text-align: center; vertical-align: middle;">
                        <div class="school-name">MACS SCHOOL &amp; COLLEGE</div>
                        <div class="school-address">{{ str_ends_with(strtolower($branch->branch_name ?? ''), 'branch') ? $branch->branch_name : (($branch->branch_name ?? 'Jalalpur') . ' Branch') }} &bull; Pabna Sadar, Pabna &bull; Bangladesh</div>
                        <div class="report-badge">
                            @if($isMultiPart)
                                ACADEMIC TABULATION SHEET &bull; PART {{ $partNumber }} OF {{ $totalParts }}
                            @else
                                ACADEMIC TABULATION SHEET
                            @endif
                        </div>
                        <div class="exam-banner-title">
                            {{ $exam->name }}@if(!$isHighSchool && $activeComponentMode !== 'all') ({{ strtoupper(str_replace('_', ' ', $activeComponentMode)) }})@endif &bull; Class: {{ $schoolClass->class_name }}@if(!empty($section)) &bull; Section: {{ $section->section_name }}@endif &bull; Session: {{ $sessionYear->session_name ?? date('Y') }}
                        </div>
                    </td>

                    <!-- Right: Balancer Spacer -->
                    <td style="width: 12%; text-align: right; vertical-align: middle;">
                    </td>
                </tr>
            </table>
        </div>

        <!-- Main Tabulation Marks Table -->
        <table class="tabulation-table">
            <thead>
                <tr>
                    <th rowspan="2" class="th-main th-roll">ROLL</th>
                    <th rowspan="2" class="th-main th-student">STUDENT NAME</th>
                    @foreach($chunkSchedules as $schedule)
                        @php
                            $subName = $schedule->formatted_subject_name ?? \App\Http\Controllers\ResultController::formatSubjectName($schedule->subject->subject_name ?? '');
                        @endphp
                        <th colspan="{{ $subjectColspan }}" class="th-main">{{ $subName }}</th>
                    @endforeach

                    @if($isLastPart)
                        <th rowspan="2" class="th-main th-summary">TOTAL</th>
                        <th rowspan="2" class="th-main th-summary">GRADE</th>
                        <th rowspan="2" class="th-main th-summary">GPA</th>
                        <th rowspan="2" class="th-main th-summary">MERIT</th>
                    @endif
                </tr>
                <tr>
                    @foreach($chunkSchedules as $schedule)
                        @if($isHighSchool)
                            <th class="th-sub">MCQ</th>
                            <th class="th-sub">WRT</th>
                            <th class="th-sub">PRAC</th>
                            <th class="th-sub th-sub-total">TOTAL</th>
                        @elseif($activeComponentMode === 'ct_only')
                            <th class="th-sub" style="width: 24px;">CT</th>
                            <th class="th-sub th-sub-total" style="width: 24px;">GRADE</th>
                        @elseif($activeComponentMode === 'mt_only')
                            <th class="th-sub" style="width: 24px;">MT</th>
                            <th class="th-sub th-sub-total" style="width: 24px;">GRADE</th>
                        @elseif($activeComponentMode === 'ct_mt')
                            <th class="th-sub">CT</th>
                            <th class="th-sub">MT</th>
                            <th class="th-sub th-sub-total">TOTAL</th>
                            <th class="th-sub" style="width: 20px;">GRADE</th>
                        @elseif($activeComponentMode === 'terminal_only')
                            <th class="th-sub" style="width: 24px;">TERM</th>
                            <th class="th-sub th-sub-total" style="width: 24px;">GRADE</th>
                        @else
                            <th class="th-sub">CT</th>
                            <th class="th-sub">MT</th>
                            <th class="th-sub">TERM</th>
                            <th class="th-sub th-sub-total">TOTAL</th>
                        @endif
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($studentData as $index => $data)
                @php
                    $isOverallFail = ($data->final_grade === 'F' || $data->final_grade === 'Fail');
                @endphp
                <tr>
                    <td class="td-roll">{{ $data->student->roll_number ?? $data->student->student_identity }}</td>
                    <td class="td-student">{{ $data->student->student_name ?? 'Name N/A' }}</td>

                    @foreach($chunkSchedules as $schedule)
                        @if($isHighSchool)
                            @php
                                $mark = $data->marks->get($schedule->subject_id);
                                $isSubFailed = $mark && ($mark->letter_grade === 'F' || $mark->letter_grade === 'Fail');
                            @endphp
                            <td class="td-mark">{{ $mark && $mark->mcq_mark > 0 ? (float)$mark->mcq_mark : '-' }}</td>
                            <td class="td-mark">{{ $mark && $mark->written_mark > 0 ? (float)$mark->written_mark : '-' }}</td>
                            <td class="td-mark">{{ $mark && $mark->ct_mark > 0 ? (float)$mark->ct_mark : '-' }}</td>
                            <td class="td-mark td-total {{ $isSubFailed ? 'mark-fail' : '' }}">
                                {{ $mark ? (float)$mark->total_mark : '-' }}
                            </td>
                        @elseif($activeComponentMode === 'all')
                            @php
                                $mark = $data->marks->get($schedule->subject_id);
                                $isSubFailed = $mark && ($mark->letter_grade === 'F' || $mark->letter_grade === 'Fail');
                            @endphp
                            <td class="td-mark">{{ $mark && $mark->ct_mark > 0 ? (float)$mark->ct_mark : '-' }}</td>
                            <td class="td-mark">{{ $mark && $mark->mcq_mark > 0 ? (float)$mark->mcq_mark : '-' }}</td>
                            <td class="td-mark">{{ $mark && $mark->written_mark > 0 ? (float)$mark->written_mark : '-' }}</td>
                            <td class="td-mark td-total {{ $isSubFailed ? 'mark-fail' : '' }}">
                                {{ $mark ? (float)$mark->total_mark : '-' }}
                            </td>
                        @else
                            @php
                                $pMark = $data->partial_marks ? $data->partial_marks->get($schedule->subject_id) : null;
                                $isExempt = $pMark && !empty($pMark->is_exempt);
                                $hasMark = $pMark && !empty($pMark->has_mark);
                                $isSubFailed = !$isExempt && $hasMark && ($pMark->letter_grade === 'F' || $pMark->letter_grade === 'Fail');
                            @endphp
                            @if($activeComponentMode === 'ct_only')
                                <td class="td-mark">{{ $hasMark && !$isExempt ? (float)$pMark->ct : '-' }}</td>
                                <td class="td-mark td-total {{ $isSubFailed ? 'mark-fail' : '' }}">{{ $hasMark && !$isExempt ? $pMark->letter_grade : '-' }}</td>
                            @elseif($activeComponentMode === 'mt_only')
                                <td class="td-mark">{{ $hasMark && !$isExempt ? (float)$pMark->mt : '-' }}</td>
                                <td class="td-mark td-total {{ $isSubFailed ? 'mark-fail' : '' }}">{{ $hasMark && !$isExempt ? $pMark->letter_grade : '-' }}</td>
                            @elseif($activeComponentMode === 'ct_mt')
                                <td class="td-mark">{{ $hasMark && !$isExempt && !empty($pMark->is_ct_applicable) ? (float)$pMark->ct : '-' }}</td>
                                <td class="td-mark">{{ $hasMark && !$isExempt && !empty($pMark->is_mt_applicable) ? (float)$pMark->mt : '-' }}</td>
                                <td class="td-mark td-total {{ $isSubFailed ? 'mark-fail' : '' }}">{{ $hasMark && !$isExempt ? (float)$pMark->total : '-' }}</td>
                                <td class="td-mark {{ $isSubFailed ? 'mark-fail' : '' }}" style="font-weight: 700;">{{ $hasMark && !$isExempt ? $pMark->letter_grade : '-' }}</td>
                            @elseif($activeComponentMode === 'terminal_only')
                                <td class="td-mark">{{ $hasMark && !$isExempt ? (float)$pMark->term : '-' }}</td>
                                <td class="td-mark td-total {{ $isSubFailed ? 'mark-fail' : '' }}">{{ $hasMark && !$isExempt ? $pMark->letter_grade : '-' }}</td>
                            @endif
                        @endif
                    @endforeach

                    @if($isLastPart)
                        <td class="td-summary td-grand-total">{{ $data->grand_total }}</td>
                        <td class="td-summary">
                            <span class="grade-pill grade-{{ strtolower(str_replace('+', 'plus', $data->final_grade)) }} {{ $isOverallFail ? 'grade-fail' : '' }}">
                                {{ $data->final_grade }}
                            </span>
                        </td>
                        <td class="td-summary {{ $isOverallFail ? 'mark-fail' : '' }}">
                            {{ number_format((float)$data->cgpa, 2) }}
                        </td>
                        <td class="td-summary">
                            <span class="rank-badge">{{ $data->merit_rank ?? '-' }}</span>
                        </td>
                    @endif
                </tr>
                @empty
                <tr>
                    <td colspan="{{ 2 + count($chunkSchedules) * $subjectColspan + ($isLastPart ? 4 : 0) }}" class="no-data-cell">
                        No student records found for this class and examination.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if($isLastPart)
            <!-- Guaranteed 20mm Clearance Below Final Row (pushes cleanly to a new page if tight) -->
            <div class="signature-clearance"></div>

            <!-- Last-Page-Only Bottom-Pinned Signatures -->
            <div class="signatures-section">
                <table class="signatures-table">
                    <tr>
                        <td>
                            <div class="sig-line">Class Teacher's Signature</div>
                        </td>
                        <td>
                            <div class="sig-line">Exam Controller's Signature</div>
                        </td>
                        <td>
                            <div class="sig-line">Principal's Signature</div>
                        </td>
                    </tr>
                </table>
            </div>
        @endif

    </div>
@endforeach

    <!-- DomPDF Script for Dynamic Page Numbering on all pages (A4 Landscape, inside 9mm reserved bottom margin) -->
    <script type="text/php">
        if (isset($pdf)) {
            $text = "Page " . $PAGE_NUM . " of " . $PAGE_COUNT;
            $font = $fontMetrics->get_font("Helvetica", "normal");
            $size = 7;
            $pdf->page_text(760, 580, $text, $font, $size, array(0.5, 0.55, 0.6));
        }
    </script>

</body>
</html>