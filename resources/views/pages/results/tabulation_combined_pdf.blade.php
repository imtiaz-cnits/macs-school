<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Combined Tabulation Sheet - {{ $schoolClass->class_name }}{{ !empty($section) ? ' - ' . $section->section_name : '' }}</title>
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

        /* Header Layout */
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
            font-size: 15.5px;
            font-weight: 800;
            color: #0F1E2C;
            letter-spacing: -0.3px;
            text-transform: uppercase;
            line-height: 1.1;
        }
        .school-address {
            font-size: 7.8px;
            font-weight: 600;
            color: #475569;
            margin-top: 1px;
        }
        .report-badge {
            display: inline-block;
            background-color: #008ED6;
            color: #ffffff;
            font-size: 7.4px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            padding: 1.4px 11px;
            border-radius: 12px;
            margin-top: 1.5px;
        }
        .exam-banner-title {
            font-size: 8px;
            font-weight: 700;
            color: #008ED6;
            margin-top: 1.4px;
            letter-spacing: 0.15px;
        }
        .exam-list-line {
            font-size: 7.2px;
            font-weight: 600;
            color: #334155;
            margin-top: 1px;
        }
        .cohort-box {
            display: inline-block;
            border: 1px solid #CBD5E1;
            border-radius: 6px;
            background-color: #F8FAFC;
            padding: 2.5px 6px;
            text-align: right;
            font-size: 7px;
            line-height: 1.3;
            color: #334155;
        }
        .cohort-box strong {
            color: #0F1E2C;
        }
        .cohort-pass {
            color: #009A49;
            font-weight: 800;
        }
        .cohort-fail {
            color: #DC2626;
            font-weight: 800;
        }

        /* Main Combined Tabulation Table */
        .tabulation-table {
            width: 100%;
            table-layout: auto;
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
            padding: 2.2px 1.5px;
            border: 1px solid #1E293B;
            text-transform: uppercase;
            letter-spacing: 0.05px;
            font-size: 7.4px;
            line-height: 1.15;
            white-space: normal;
            word-break: normal;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }
        .th-main-medium {
            font-size: 6.7px;
            line-height: 1.1;
            padding: 2px 1.2px;
        }
        .th-main-dense {
            font-size: 6.1px;
            line-height: 1.05;
            padding: 1.8px 1px;
        }
        .th-full-tag {
            display: block;
            font-size: 6px;
            font-weight: 600;
            color: #E0F2FE;
            margin-top: 0.5px;
            white-space: nowrap;
        }
        .th-roll {
            font-size: 7.5px;
            font-weight: 800;
            text-align: center;
            padding: 2.4px 1px;
            white-space: nowrap;
            word-break: normal;
        }
        .th-student {
            font-size: 7.8px;
            font-weight: 800;
            letter-spacing: 0.1px;
            text-align: left;
            padding: 2.4px 3px 2.4px 4px !important;
            white-space: normal;
            word-break: normal;
            overflow-wrap: normal;
        }
        .th-summary-group {
            background-color: #009A49;
            border-color: #047857;
            font-size: 7.4px;
            font-weight: 800;
            letter-spacing: 0.15px;
            white-space: nowrap;
            word-break: normal;
        }
        .th-sub {
            background-color: #0277B5;
            color: #ffffff;
            font-size: 6.6px;
            font-weight: 700;
            text-align: center;
            padding: 1.6px 0.5px;
            border: 1px solid #1E293B;
            text-transform: uppercase;
            letter-spacing: -0.1px;
            white-space: nowrap;
            word-break: normal;
        }
        .th-sub-lg {
            background-color: #0369A1;
            font-weight: 800;
        }
        .th-sub-summary {
            background-color: #059669;
            color: #ffffff;
            border-color: #047857;
            font-size: 6.4px;
            font-weight: 800;
            padding: 1.6px 1px;
            text-transform: uppercase;
            white-space: nowrap;
            word-break: normal;
        }
        .th-sub-summary-medium {
            font-size: 6.1px;
            padding: 1.6px 0.8px;
        }
        .th-sub-summary-dense {
            font-size: 5.4px;
            letter-spacing: -0.15px;
            padding: 1.6px 0.4px;
        }
        .th-sub-term {
            background-color: #0D9488;
            border-color: #0F766E;
        }
        .th-sub-grand-total {
            background-color: #047857;
            border-color: #065F46;
        }

        /* Comfortable Body Rows */
        .tabulation-table td {
            border: 1px solid #1E293B;
            padding: 2.4px 0.8px;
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

        .td-roll {
            text-align: center !important;
            font-weight: 800;
            color: #0F1E2C;
            font-size: 8.6px;
            padding: 2.4px 0.8px !important;
            white-space: nowrap;
        }
        .name-col {
            text-align: left !important;
            padding: 2.4px 3px 2.4px 4px !important;
            font-weight: 700;
            color: #0F1E2C;
            font-size: 8.6px;
            white-space: normal;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: normal;
            line-height: 1.2;
        }
        .name-col-medium {
            font-size: 8.1px;
        }
        .name-col-dense {
            font-size: 7.7px;
        }

        .td-avg {
            font-size: 8.8px;
            color: #1E293B;
            font-weight: 700;
            padding: 2.4px 0.4px !important;
            white-space: nowrap;
        }
        .td-avg-medium {
            font-size: 8.2px;
        }
        .td-avg-dense {
            font-size: 7.7px;
        }
        .td-lg {
            font-size: 8.8px;
            font-weight: 800;
            padding: 2.4px 0.4px !important;
            white-space: nowrap;
        }
        .td-lg-medium {
            font-size: 8.2px;
        }
        .td-lg-dense {
            font-size: 7.7px;
        }
        .td-muted {
            color: #94A3B8;
            font-weight: 600;
        }
        .mark-fail {
            color: #DC2626 !important;
            font-weight: 800 !important;
            background-color: #FEF2F2 !important;
        }

        /* Summary Column Cells */
        .td-summary {
            font-size: 8.2px;
            font-weight: 700;
            text-align: center;
            padding: 2.4px 1px !important;
            white-space: nowrap;
        }
        .td-summary-medium {
            font-size: 7.5px;
        }
        .td-summary-dense {
            font-size: 6.9px;
            padding: 2.4px 0.6px !important;
        }
        .td-term-total {
            font-weight: 700;
            color: #334155;
        }
        .td-grand-total {
            font-weight: 800;
            color: #0F1E2C;
            background-color: #F0FDF4 !important;
        }
        .rank-badge {
            display: inline-block;
            background-color: #F1F5F9;
            border: 1px solid #CBD5E1;
            color: #0F1E2C;
            padding: 0.4px 2.2px;
            border-radius: 3px;
            font-weight: 800;
            font-size: 8.1px;
            line-height: 1.15;
        }
        .rank-badge-medium {
            font-size: 7.6px;
            padding: 0.3px 2px;
        }
        .rank-badge-dense {
            font-size: 7.0px;
            padding: 0.2px 1.6px;
        }
        .rank-badge-fail {
            background-color: #FEF2F2;
            border-color: #FECACA;
            color: #DC2626;
        }

        /* Grade Colors */
        .grade-pill {
            font-weight: 800;
            font-size: inherit;
        }
        .grade-aplus, .grade-a { color: #009A49; }
        .grade-aminus, .grade-b { color: #0284C7; }
        .grade-c, .grade-d { color: #D97706; }
        .grade-fail { color: #DC2626 !important; font-weight: 800; }
        .grade-neutral { color: #94A3B8; }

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

        /* Last-Page-Only Bottom-Pinned Signatures */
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
            <td style="text-align: left;">Generated on: {{ date('d M Y, h:i A') }} &bull; Combined {{ $termCount ?? count($exams ?? []) }}-Term Tabulation ({{ $examNamesLabel ?? '' }})</td>
        </tr>
    </table>
</div>

@php
    $chunks = $subjectChunks ?? collect([$subjects ?? collect()]);
    $isMultiPart = $chunks->count() > 1;
    $stats = $summaryStats ?? ['total_students' => count($studentData ?? []), 'passed' => 0, 'failed' => 0, 'no_marks' => 0];
    $sortLabel = ($sortBy ?? 'roll') === 'merit' ? 'Merit Wise' : 'Roll Wise';

    $termCols = $termColumns ?? collect($exams ?? [])->values()->map(static fn ($e, $idx): array => [
        'id'          => (int) $e->id,
        'short_label' => 'T' . ($idx + 1),
        'name'        => (string) $e->name,
    ])->all();
    $activeTermCount = max(1, count($termCols));
    $summaryColCount = $activeTermCount + 4;
    $resolvedLegendLabel = $examLegendLabel ?? implode(' • ', array_map(
        static fn (array $c): string => $c['short_label'] . ': ' . $c['name'],
        $termCols
    ));

    $gradeCssClass = static function (?string $lg): string {
        return match ($lg) {
            'A+'    => 'grade-aplus',
            'A'     => 'grade-a',
            'A-'    => 'grade-aminus',
            'B'     => 'grade-b',
            'C'     => 'grade-c',
            'D'     => 'grade-d',
            'F', 'Fail' => 'grade-fail',
            default => 'grade-neutral',
        };
    };

    $formatCleanNumber = static function (float $val): string {
        return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
    };
@endphp

@foreach($chunks as $chunkIndex => $chunkSubjects)
    @php
        $isLastPart = ($chunkIndex === $chunks->count() - 1);
        $partNumber = $chunkIndex + 1;
        $totalParts = $chunks->count();
        $chunkCount = max(1, $chunkSubjects->count());

        // Dynamic 3-tier density profile (Low: <= 8, Medium: 9..11, Dense: >= 12 subjects)
        $densityTier = $chunkCount >= 12 ? 'dense' : ($chunkCount >= 9 ? 'medium' : 'standard');
        $thDensityClass = $densityTier === 'dense' ? 'th-main-dense' : ($densityTier === 'medium' ? 'th-main-medium' : '');
        $nameDensityClass = $densityTier === 'dense' ? 'name-col-dense' : ($densityTier === 'medium' ? 'name-col-medium' : '');
        $avgDensityClass = $densityTier === 'dense' ? 'td-avg-dense' : ($densityTier === 'medium' ? 'td-avg-medium' : '');
        $lgDensityClass = $densityTier === 'dense' ? 'td-lg-dense' : ($densityTier === 'medium' ? 'td-lg-medium' : '');
        $summaryDensityClass = $densityTier === 'dense' ? 'td-summary-dense' : ($densityTier === 'medium' ? 'td-summary-medium' : '');
        $thSummaryDensityClass = $densityTier === 'dense' ? 'th-sub-summary-dense' : ($densityTier === 'medium' ? 'th-sub-summary-medium' : '');
        $rankBadgeDensityClass = $densityTier === 'dense' ? 'rank-badge-dense' : ($densityTier === 'medium' ? 'rank-badge-medium' : '');

        // Dynamic subject-count AND term-count aware column widths totaling strictly 100.000%
        // Summary columns: T1..TN | TOTAL | GPA | GRADE | MERIT (N + 4 columns)
        if ($densityTier === 'standard') {
            $rollWidthPct    = 3.2;
            $nameWidthPct    = $activeTermCount >= 4 ? 15.2 : 16.0;
            $summaryTermPct  = $isLastPart ? ($activeTermCount >= 4 ? 3.8 : 4.0) : 0.0;
            $summaryTotalPct = $isLastPart ? 4.4 : 0.0;
            $summaryGpaPct   = $isLastPart ? 2.8 : 0.0;
            $summaryGradePct = $isLastPart ? 2.7 : 0.0;
            $summaryMeritPct = $isLastPart ? 2.8 : 0.0;
            $avgSplitRatio   = 0.625;
        } elseif ($densityTier === 'medium') {
            $rollWidthPct    = 2.8;
            $nameWidthPct    = $activeTermCount >= 4 ? 12.2 : 12.8;
            $summaryTermPct  = $isLastPart ? ($activeTermCount >= 4 ? 3.3 : 3.5) : 0.0;
            $summaryTotalPct = $isLastPart ? 4.0 : 0.0;
            $summaryGpaPct   = $isLastPart ? 2.5 : 0.0;
            $summaryGradePct = $isLastPart ? 2.3 : 0.0;
            $summaryMeritPct = $isLastPart ? 2.4 : 0.0;
            $avgSplitRatio   = 0.635;
        } else {
            $rollWidthPct    = 2.6;
            $nameWidthPct    = 10.6;
            $summaryTermPct  = $isLastPart ? 3.2 : 0.0;
            $summaryTotalPct = $isLastPart ? 3.8 : 0.0;
            $summaryGpaPct   = $isLastPart ? 2.4 : 0.0;
            $summaryGradePct = $isLastPart ? 2.2 : 0.0;
            $summaryMeritPct = $isLastPart ? 2.3 : 0.0;
            $avgSplitRatio   = 0.640;
        }

        // Guard extreme 5+ term selections so term columns scale cleanly without starving subjects
        if ($isLastPart && $activeTermCount > 4) {
            $summaryTermPct = round(max(2.6, min($summaryTermPct, 14.5 / $activeTermCount)), 3);
        }

        $summaryGroupPct = $isLastPart
            ? round(($activeTermCount * $summaryTermPct) + $summaryTotalPct + $summaryGpaPct + $summaryGradePct + $summaryMeritPct, 3)
            : 0.0;
        $remainingPct    = max(20.0, 100.0 - ($rollWidthPct + $nameWidthPct + $summaryGroupPct));
        $perSubjectPct   = $remainingPct / $chunkCount;
        $subAvgPct       = round($perSubjectPct * $avgSplitRatio, 3);
        $subLgPct        = round($perSubjectPct - $subAvgPct, 3);
        $subjectGroupPct = round($subAvgPct + $subLgPct, 3);

        // Reconcile any sub-0.01% rounding residual directly into STUDENT NAME so total === 100.000%
        $computedSumPct  = round($rollWidthPct + $nameWidthPct + $summaryGroupPct + ($chunkCount * $subjectGroupPct), 3);
        $nameWidthPct    = round($nameWidthPct + (100.0 - $computedSumPct), 3);
    @endphp

    <div class="tabulation-part" style="{{ !$loop->first ? 'page-break-before: always;' : '' }}">

        <!-- Header Section -->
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

                    <!-- Center: School Identity & Combined Multi-Term Banner -->
                    <td style="width: 72%; text-align: center; vertical-align: middle;">
                        <div class="school-name">MACS SCHOOL &amp; COLLEGE</div>
                        <div class="school-address">{{ str_ends_with(strtolower($branch->branch_name ?? ''), 'branch') ? $branch->branch_name : (($branch->branch_name ?? 'Jalalpur') . ' Branch') }} &bull; Pabna Sadar, Pabna &bull; Bangladesh</div>
                        <div class="report-badge">
                            @if($isMultiPart)
                                COMBINED MULTI-TERM TABULATION SHEET &bull; PART {{ $partNumber }} OF {{ $totalParts }}
                            @else
                                COMBINED MULTI-TERM TABULATION SHEET
                            @endif
                        </div>
                        <div class="exam-banner-title">
                            Class: {{ $schoolClass->class_name }}
                            @if(!empty($section))
                                &bull; Section: {{ $section->section_name }}
                            @else
                                &bull; All Sections
                            @endif
                            &bull; Session: {{ $sessionYear->session_name ?? date('Y') }} &bull; {{ $termCount }} Terms &bull; Sort: {{ $sortLabel }}
                        </div>
                        <div class="exam-list-line">
                            <strong>Term Legend:</strong> {{ $resolvedLegendLabel }} &bull; Subject Marks: Average across {{ $activeTermCount }} Terms (Combined % Grading)
                        </div>
                    </td>

                    <!-- Right: Cohort Summary Pill -->
                    <td style="width: 16%; text-align: right; vertical-align: middle;">
                        <div class="cohort-box">
                            <div>Students: <strong>{{ $stats['total_students'] }}</strong></div>
                            <div>Pass: <span class="cohort-pass">{{ $stats['passed'] }}</span> &bull; Fail: <span class="cohort-fail">{{ $stats['failed'] }}</span></div>
                        </div>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Main Combined Tabulation Table -->
        <table class="tabulation-table">
            <colgroup>
                <col style="width: {{ $rollWidthPct }}%;" />
                <col style="width: {{ $nameWidthPct }}%;" />
                @foreach($chunkSubjects as $subMeta)
                    <col style="width: {{ $subAvgPct }}%;" />
                    <col style="width: {{ $subLgPct }}%;" />
                @endforeach
                @if($isLastPart)
                    @foreach($termCols as $termCol)
                        <col style="width: {{ $summaryTermPct }}%;" />
                    @endforeach
                    <col style="width: {{ $summaryTotalPct }}%;" />
                    <col style="width: {{ $summaryGpaPct }}%;" />
                    <col style="width: {{ $summaryGradePct }}%;" />
                    <col style="width: {{ $summaryMeritPct }}%;" />
                @endif
            </colgroup>
            <thead>
                <tr>
                    <th rowspan="2" class="th-main th-roll" style="width: {{ $rollWidthPct }}%;">ROLL</th>
                    <th rowspan="2" class="th-main th-student" style="width: {{ $nameWidthPct }}%;">STUDENT NAME</th>
                    @foreach($chunkSubjects as $subMeta)
                        <th colspan="2" class="th-main {{ $thDensityClass }}" style="width: {{ $subjectGroupPct }}%;">
                            {{ $subMeta->short_name }}
                            <span class="th-full-tag">({{ $formatCleanNumber((float) $subMeta->average_full_marks) }})</span>
                        </th>
                    @endforeach

                    @if($isLastPart)
                        <th colspan="{{ $summaryColCount }}" class="th-main th-summary-group">COMBINED SUMMARY</th>
                    @endif
                </tr>
                <tr>
                    @foreach($chunkSubjects as $subMeta)
                        <th class="th-sub" style="width: {{ $subAvgPct }}%;">AVG</th>
                        <th class="th-sub th-sub-lg" style="width: {{ $subLgPct }}%;">LG</th>
                    @endforeach

                    @if($isLastPart)
                        @foreach($termCols as $termCol)
                            <th class="th-sub-summary th-sub-term {{ $thSummaryDensityClass }}" style="width: {{ $summaryTermPct }}%;">{{ $termCol['short_label'] }}</th>
                        @endforeach
                        <th class="th-sub-summary th-sub-grand-total {{ $thSummaryDensityClass }}" style="width: {{ $summaryTotalPct }}%;">TOTAL</th>
                        <th class="th-sub-summary {{ $thSummaryDensityClass }}" style="width: {{ $summaryGpaPct }}%;">GPA</th>
                        <th class="th-sub-summary {{ $thSummaryDensityClass }}" style="width: {{ $summaryGradePct }}%;">GRADE</th>
                        <th class="th-sub-summary {{ $thSummaryDensityClass }}" style="width: {{ $summaryMeritPct }}%;">MERIT</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($studentData as $data)
                    @php
                        $isOverallFail = ($data->status === 'Fail' || $data->final_grade === 'F');
                        $isNoMarks = ($data->status === 'No Marks');
                    @endphp
                    <tr>
                        <td class="td-roll" style="width: {{ $rollWidthPct }}%;">{{ $data->student->roll_number ?? $data->student->student_identity }}</td>
                        <td class="name-col {{ $nameDensityClass }}" style="width: {{ $nameWidthPct }}%;">{{ $data->student->student_name ?? 'Name N/A' }}</td>

                        @foreach($chunkSubjects as $subMeta)
                            @php
                                $cell = $data->subject_results->get($subMeta->subject_id);
                                $isGraded = $cell && !empty($cell->is_graded);
                                $isSubFail = $isGraded && !empty($cell->is_failed);
                                $cellGrade = $isGraded ? (string) $cell->letter_grade : '-';
                            @endphp
                            <td class="td-avg {{ $avgDensityClass }} {{ !$isGraded ? 'td-muted' : ($isSubFail ? 'mark-fail' : '') }}" style="width: {{ $subAvgPct }}%;">
                                {{ $isGraded ? $cell->avg_display : '-' }}
                            </td>
                            <td class="td-lg {{ $lgDensityClass }} {{ !$isGraded ? 'td-muted' : ($isSubFail ? 'mark-fail' : '') }}" style="width: {{ $subLgPct }}%;">
                                <span class="grade-pill {{ $gradeCssClass($cellGrade) }}">{{ $cellGrade }}</span>
                            </td>
                        @endforeach

                        @if($isLastPart)
                            @foreach($termCols as $termCol)
                                @php
                                    $termInfo = ($data->term_totals ?? [])[$termCol['id']] ?? ['has_marks' => false, 'display' => '-'];
                                    $hasTermMarks = !empty($termInfo['has_marks']);
                                @endphp
                                <td class="td-summary {{ $summaryDensityClass }} td-term-total {{ !$hasTermMarks ? 'td-muted' : '' }}" style="width: {{ $summaryTermPct }}%;">
                                    {{ $termInfo['display'] }}
                                </td>
                            @endforeach
                            <td class="td-summary {{ $summaryDensityClass }} td-grand-total {{ $isNoMarks ? 'td-muted' : '' }}" style="width: {{ $summaryTotalPct }}%;">
                                {{ $isNoMarks ? '-' : $formatCleanNumber((float) $data->grand_total) }}
                            </td>
                            <td class="td-summary {{ $summaryDensityClass }} {{ $isNoMarks ? 'td-muted' : ($isOverallFail ? 'mark-fail' : '') }}" style="width: {{ $summaryGpaPct }}%;">
                                {{ $isNoMarks ? '-' : number_format((float) $data->cgpa, 2) }}
                            </td>
                            <td class="td-summary {{ $summaryDensityClass }} {{ $isOverallFail ? 'mark-fail' : '' }}" style="width: {{ $summaryGradePct }}%;">
                                <span class="grade-pill {{ $gradeCssClass($data->final_grade) }}">{{ $data->final_grade }}</span>
                            </td>
                            <td class="td-summary {{ $summaryDensityClass }}" style="width: {{ $summaryMeritPct }}%;">
                                @if($isNoMarks)
                                    <span class="td-muted">-</span>
                                @else
                                    <span class="rank-badge {{ $rankBadgeDensityClass }} {{ $isOverallFail ? 'rank-badge-fail' : '' }}">{{ $data->merit_rank }}</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 2 + ($chunkSubjects->count() * 2) + ($isLastPart ? $summaryColCount : 0) }}" class="no-data-cell">
                            No student records found for this class and selected examinations.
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
