<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Seat Plan - {{ $schoolClass->class_name ?? 'Class' }}</title>
    <style>
        @if(!empty($fontInterRegular) && is_file($fontInterRegular))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fontInterRegular }}') format('truetype');
        }
        @endif
        @if(!empty($fontInterSemiBold) && is_file($fontInterSemiBold))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $fontInterSemiBold }}') format('truetype');
        }
        @endif
        @if(!empty($fontInterBold) && is_file($fontInterBold))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fontInterBold }}') format('truetype');
        }
        @endif
        @if(!empty($fontInterExtraBold) && is_file($fontInterExtraBold))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 800;
            src: url('{{ $fontInterExtraBold }}') format('truetype');
        }
        @endif
        @if(!empty($fontNotoRegular) && is_file($fontNotoRegular))
        @font-face {
            font-family: 'Noto Serif Bengali';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fontNotoRegular }}') format('truetype');
        }
        @endif
        @if(!empty($fontNotoBold) && is_file($fontNotoBold))
        @font-face {
            font-family: 'Noto Serif Bengali';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fontNotoBold }}') format('truetype');
        }
        @endif

        /* Balanced A4 Portrait setup: exactly 10 stickers (5 rows x 2 cols) per page */
        @page {
            size: A4 portrait;
            margin: 34px 18px 22px 18px;
        }

        body {
            font-family: 'Inter', 'Noto Serif Bengali', Helvetica, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.25;
            margin: 0;
            padding: 0;
            color: #0F172A;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .page-sheet {
            width: 100%;
        }

        .page-break {
            page-break-after: always;
        }

        /* Main 2-Column Sticker Grid: 48.2% + 3.6% + 48.2% = 100.0% */
        .main-grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .main-grid > tbody > tr {
            page-break-inside: avoid;
        }

        .card-td {
            width: 48.2%;
            vertical-align: top;
            padding: 0;
        }
        .gap-td {
            width: 3.6%;
            vertical-align: middle;
            padding: 0;
            text-align: center;
        }
        .cut-line-v {
            width: 0;
            height: 192px;
            border-left: 1px dashed #CBD5E1;
            margin: 0 auto;
        }
        .cut-row-td {
            height: 12px;
            padding: 0;
            border: none;
            vertical-align: middle;
            font-size: 0;
            line-height: 0;
        }
        .cut-line-h {
            border-top: 1px dashed #CBD5E1;
            width: 100%;
            height: 0;
            margin: 0;
        }

        /* Individual Seat Sticker Card (outer height = 180 + 16 pad + 4 border = 200px = 150pt) */
        .seat-card {
            border: 2px solid #009A49;
            border-radius: 10px;
            padding: 8px 12px;
            background: #FFFFFF;
            height: 180px;
            overflow: hidden;
        }

        /* Header Inner Table: strictly 18% + 62% + 20% = 100% */
        .card-header-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .card-header-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .school-logo {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            border: 1px solid #CBD5E1;
            padding: 2px;
            background: #FFFFFF;
            display: block;
        }
        .school-logo-fallback {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            border: 1px solid #CBD5E1;
            line-height: 44px;
            font-size: 8px;
            font-weight: 700;
            text-align: center;
            color: #64748B;
        }

        .center-content {
            text-align: center;
            padding: 0 3px;
        }
        .school-name {
            color: #002C53;
            font-weight: 800;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            line-height: 1.15;
            margin-bottom: 5px;
        }
        .badge-row {
            text-align: center;
            line-height: 1.1;
        }
        .badge {
            border: 1px solid #009A49;
            border-radius: 10px;
            display: inline-block;
            font-size: 7.8px;
            font-weight: 800;
            padding: 2px 8px;
            color: #009A49;
            background-color: #EDFDF1;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .room-badge {
            border: 1px solid #008ED6;
            border-radius: 10px;
            display: inline-block;
            font-size: 7.8px;
            font-weight: 800;
            padding: 2px 7px;
            color: #002C53;
            background-color: #EFF6FF;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-left: 3px;
        }

        /* Prominent Roll Box */
        .roll-box {
            border: 2px solid #008ED6;
            text-align: center;
            border-radius: 6px;
            overflow: hidden;
            display: block;
            width: 56px;
            background: #FFFFFF;
            margin-left: auto;
            margin-right: 0;
        }
        .roll-title {
            background: #008ED6;
            color: #FFFFFF;
            font-size: 8px;
            font-weight: 800;
            padding: 2.5px 0;
            text-transform: uppercase;
            letter-spacing: 0.9px;
            line-height: 1.1;
        }
        .roll-number {
            font-size: 17px;
            font-weight: 800;
            padding: 3px 0;
            color: #009A49;
            line-height: 1.15;
        }

        .header-divider {
            height: 4px;
            border-bottom: 1px solid #E2E8F0;
            margin-bottom: 4px;
            font-size: 0;
            line-height: 0;
        }

        /* 4-Row Student Details Grid: strictly 62% + 38% = 100% */
        .details-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .details-table td {
            padding: 3.5px 2px 3.5px 0;
            text-align: left;
            border-bottom: 1px dashed #E2E8F0;
            vertical-align: top;
            font-size: 9.5px;
            line-height: 1.25;
        }
        .details-table tr:last-child td {
            border-bottom: none;
            padding-bottom: 0;
        }

        .label {
            font-weight: 700;
            color: #475569;
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }
        .val {
            font-weight: 700;
            color: #0F172A;
            text-transform: uppercase;
            font-size: 10px;
            word-wrap: break-word;
        }
        .val-name {
            color: #002C53;
            font-weight: 800;
            font-size: 10.5px;
        }
        .id-cell {
            white-space: nowrap;
            padding-left: 4px !important;
        }
        .id-line {
            white-space: nowrap;
            line-height: 1.25;
        }
        .val-id {
            font-weight: 800;
            color: #0F172A;
            font-size: 9.5px;
            letter-spacing: 0.1px;
        }
        .val-exam {
            color: #002C53;
            font-weight: 800;
            font-size: 10px;
        }
    </style>
</head>
<body>
@php
    $resolvedLogo = !empty($logoSrc) ? $logoSrc : '';
    $formattedRoomBadge = null;
    if (!empty($roomNo)) {
        $trimmedRoom = trim((string) $roomNo);
        $formattedRoomBadge = (stripos($trimmedRoom, 'room') === 0 || stripos($trimmedRoom, 'hall') === 0)
            ? $trimmedRoom
            : 'Room: ' . $trimmedRoom;
    }
    $pages = $students->chunk(10);
@endphp

@foreach($pages as $pageStudents)
    <div class="page-sheet {{ !$loop->last ? 'page-break' : '' }}">
        <table class="main-grid">
            <tbody>
                @foreach($pageStudents->chunk(2) as $rowStudents)
                    <tr>
                        @foreach($rowStudents as $student)
                            @php
                                $shiftLabel = trim((string) str_ireplace([' student', ' staff'], '', (string) ($student->shift->shift_name ?? 'N/A')));
                                if ($shiftLabel === '') {
                                    $shiftLabel = 'N/A';
                                }
                            @endphp
                            <td class="card-td">
                                <div class="seat-card">
                                    <!-- Top Row: Logo (18%) | School Name & Badge (62%) | Roll Box (20%) = 100% -->
                                    <table class="card-header-table">
                                        <tr>
                                            <td style="width: 18%; text-align: left;">
                                                @if($resolvedLogo !== '')
                                                    <img src="{{ $resolvedLogo }}" class="school-logo" alt="Logo" />
                                                @else
                                                    <div class="school-logo-fallback">LOGO</div>
                                                @endif
                                            </td>
                                            <td style="width: 62%;" class="center-content">
                                                <div class="school-name">MACS SCHOOL &amp; COLLEGE</div>
                                                <div class="badge-row">
                                                    <span class="badge">Exam Seat Plan</span>
                                                    @if($formattedRoomBadge !== null)
                                                        <span class="room-badge">{{ $formattedRoomBadge }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td style="width: 20%; text-align: right;">
                                                <div class="roll-box">
                                                    <div class="roll-title">Roll</div>
                                                    <div class="roll-number">{{ $student->roll_number }}</div>
                                                </div>
                                            </td>
                                        </tr>
                                    </table>

                                    <div class="header-divider"></div>

                                    <!-- 4-Row Student Information Grid: 62% | 38% = 100% -->
                                    <table class="details-table">
                                        <tr>
                                            <td style="width: 62%;">
                                                <span class="label">Name:</span>
                                                <span class="val val-name">{{ $student->student_name ?? $student->first_name }}</span>
                                            </td>
                                            <td style="width: 38%;" class="id-cell">
                                                <div class="id-line"><span class="label">ID:</span> <span class="val-id">{{ $student->student_identity }}</span></div>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td>
                                                <span class="label">Class:</span>
                                                <span class="val">{{ $schoolClass->class_name ?? 'N/A' }}</span>
                                            </td>
                                            <td style="padding-left: 4px;">
                                                <span class="label">Shift:</span>
                                                <span class="val">{{ $shiftLabel }}</span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td>
                                                <span class="label">Section:</span>
                                                <span class="val">{{ $student->section->section_name ?? 'N/A' }}</span>
                                            </td>
                                            <td style="padding-left: 4px;">
                                                <span class="label">Session:</span>
                                                <span class="val">{{ $session->session_name ?? 'N/A' }}</span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td colspan="2" class="exam-cell">
                                                <span class="label">Exam:</span>
                                                <span class="val val-exam">{{ $exam->name ?? 'N/A' }}</span>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            </td>

                            @if($loop->first && $rowStudents->count() > 1)
                                <td class="gap-td">
                                    <div class="cut-line-v"></div>
                                </td>
                            @endif
                        @endforeach

                        @if($rowStudents->count() === 1)
                            <td class="gap-td">
                                <div class="cut-line-v"></div>
                            </td>
                            <td class="card-td"></td>
                        @endif
                    </tr>

                    @if(!$loop->last)
                        <tr>
                            <td colspan="3" class="cut-row-td">
                                <div class="cut-line-h"></div>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
@endforeach
</body>
</html>
