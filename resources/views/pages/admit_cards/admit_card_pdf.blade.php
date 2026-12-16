<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Admit Cards - {{ $schoolClass->class_name }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8px 14px;
        }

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

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', 'Noto Serif Bengali', 'Helvetica', 'Arial', sans-serif;
            color: #0F172A;
            font-size: 8.5px;
            line-height: 1.2;
            background: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* 3 Cards per A4 Portrait Page (outer = 340 + 10 padding + 3.6 border = 353.6px; 3 x 353.6 + 2 x 8 = 1076.8px inside 1106.5px usable height) */
        .admit-card-box {
            border: 1.8px dashed #009A49;
            padding: 6px 12px 4px 12px;
            border-radius: 6px;
            margin-bottom: 8px;
            height: 340px;
            position: relative;
            overflow: hidden;
            background: #ffffff;
        }

        .admit-card-box-last-on-page {
            margin-bottom: 0;
        }

        .page-break {
            page-break-after: always;
        }

        /* Compact Formal Header */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-bottom: 3px;
        }
        .header-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }
        .logo-img {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: inline-block;
        }
        .logo-fallback {
            width: 36px;
            height: 36px;
            border: 1.5px solid #008ED6;
            border-radius: 50%;
            line-height: 34px;
            text-align: center;
            font-size: 8px;
            color: #008ED6;
            font-weight: 800;
            display: inline-block;
        }
        .school-name {
            font-size: 14.5px;
            font-weight: 800;
            color: #002C53;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            line-height: 1.05;
        }
        .school-address {
            font-size: 7.8px;
            font-weight: 600;
            color: #475569;
            margin-top: 1px;
        }
        .admit-title {
            display: inline-block;
            background-color: #002C53;
            color: #ffffff;
            font-size: 7.6px;
            font-weight: 800;
            padding: 2px 12px;
            border-radius: 12px;
            margin-top: 2px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        .session-pill {
            display: inline-block;
            background-color: #EFF6FF;
            border: 1px solid #BFDBFE;
            color: #002C53;
            font-size: 7px;
            font-weight: 700;
            padding: 1.5px 7px;
            border-radius: 10px;
            white-space: nowrap;
        }
        .header-time-wrap {
            margin-top: 3px;
        }
        .exam-time-badge {
            display: inline-block;
            background-color: #EFF6FF;
            border: 1px solid #93C5FD;
            color: #0369A1;
            font-size: 7px;
            font-weight: 800;
            padding: 1.5px 6.5px;
            border-radius: 10px;
            white-space: nowrap;
        }

        /* Side-by-Side Equal-Height Student Metadata Box + Enlarged Photo Frame */
        .profile-layout-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 3px;
            table-layout: fixed;
        }
        .info-card-cell {
            width: 87.5%;
            background-color: #F8FAFC;
            border: 1.2px solid #CBD5E1;
            border-radius: 5px;
            padding: 3px 8px;
            height: 88px;
            vertical-align: middle;
            box-sizing: border-box;
        }
        .profile-gap-cell {
            width: 1.5%;
            border: none;
            padding: 0;
            background: transparent;
        }
        .photo-frame-cell {
            width: 11%;
            height: 88px;
            border: 1.2px solid #008ED6;
            border-radius: 5px;
            background-color: #ffffff;
            padding: 2px;
            text-align: center;
            vertical-align: middle;
            box-sizing: border-box;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }
        .info-table td {
            border: none;
            border-bottom: 1px dashed #E2E8F0;
            padding: 3px 2px;
            font-size: 8.2px;
            vertical-align: middle;
        }
        .info-table tr:last-child td {
            border-bottom: none;
        }
        .info-label {
            font-weight: 700;
            color: #475569;
            width: 17%;
            white-space: nowrap;
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: 0.15px;
        }
        .info-val {
            font-weight: 700;
            color: #0F172A;
            width: 33%;
        }
        .info-name {
            font-size: 8.8px;
            font-weight: 800;
            color: #002C53;
            text-transform: uppercase;
        }
        .info-id {
            font-weight: 800;
            color: #008ED6;
            font-size: 8.3px;
        }
        .roll-pill {
            display: inline-block;
            background-color: #ECFDF5;
            border: 1px solid #A7F3D0;
            color: #009A49;
            font-weight: 800;
            font-size: 8.2px;
            padding: 0.5px 6px;
            border-radius: 4px;
        }
        .student-photo-img {
            max-width: 72px;
            max-height: 86px;
            width: auto;
            height: auto;
            display: inline-block;
            vertical-align: middle;
        }
        .photo-placeholder-text {
            font-size: 8px;
            font-weight: 700;
            color: #94A3B8;
            text-transform: uppercase;
        }

        /* Clean Single-Line Allowance Bar */
        .allowance-bar {
            width: 100%;
            margin-bottom: 3px;
            text-align: left;
            line-height: 1.15;
        }
        .allowance-text {
            font-size: 8.1px;
            font-weight: 600;
            font-style: italic;
            color: #1E293B;
        }
        .allowance-text-dense {
            font-size: 7.6px;
        }

        /* Structured Routine Table */
        .routine-grid-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin: 0;
        }
        .routine-grid-table > tbody > tr > td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .routine-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            font-size: 8px;
        }
        .routine-table th {
            background-color: #EFF6FF;
            border: 1px solid #CBD5E1;
            padding: 2.2px 4px;
            color: #002C53;
            font-size: 7.1px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            text-align: center;
        }
        .routine-table td {
            border: 1px solid #CBD5E1;
            padding: 2.2px 4px;
            color: #1E293B;
            font-weight: 600;
            line-height: 1.15;
            vertical-align: middle;
        }
        .routine-table tbody tr:nth-child(even) td {
            background-color: #F8FAFC;
        }
        .routine-date-cell {
            text-align: center;
            white-space: nowrap;
            color: #0F172A;
            font-weight: 700;
        }
        .routine-subject-cell {
            text-align: left;
            padding-left: 5px !important;
        }
        .routine-time-override {
            font-size: 6.7px;
            font-weight: 700;
            color: #0369A1;
            white-space: nowrap;
        }

        /* Dense Routine Tuning (11-13 Subjects e.g. Class Six, Seven, Eight, Nine) */
        .routine-table-dense {
            font-size: 7.2px;
        }
        .routine-table-dense th {
            padding: 1.4px 3px;
            font-size: 6.7px;
        }
        .routine-table-dense td {
            padding: 1.3px 3px;
            line-height: 1.08;
        }

        .no-routine-box {
            border: 1px dashed #CBD5E1;
            background-color: #F8FAFC;
            border-radius: 5px;
            padding: 8px;
            text-align: center;
            color: #64748B;
            font-size: 8px;
            font-weight: 600;
            margin-top: 4px;
        }

        /* Bottom-Pinned Instruction Line + Signatures */
        .card-footer-stack {
            position: absolute;
            bottom: 4px;
            left: 12px;
            right: 12px;
        }
        .instruction-line {
            font-size: 6.8px;
            font-weight: 600;
            color: #475569;
            border-top: 1px dotted #CBD5E1;
            padding-top: 1.5px;
            margin-bottom: 1.5px;
            text-align: center;
        }
        .signatures {
            width: 100%;
            border-collapse: collapse;
            border: none;
        }
        .signatures td {
            border: none;
            font-weight: 700;
            font-size: 8px;
            color: #334155;
            padding: 0;
            vertical-align: bottom;
        }
        .sign-block {
            display: inline-block;
            text-align: center;
            width: 125px;
        }
        .sign-spacer {
            height: 22px;
        }
        .sign-img {
            max-height: 23px;
            width: auto;
            display: inline-block;
            margin-bottom: 1px;
        }
        .sign-line {
            border-top: 1px solid #64748B;
            display: block;
            width: 125px;
            padding-top: 2px;
            text-align: center;
            color: #002C53;
            font-weight: 700;
            font-size: 8px;
        }
    </style>
</head>
<body>

@php
    $routineCount = $routines->count();
    $isDenseRoutine = $routineCount >= 11;
    $twoColRoutines = $routineCount > 5;
    $routineChunks = $twoColRoutines ? $routines->chunk((int) ceil($routineCount / 2)) : collect([$routines]);
    $timeOverrides = $routineTimeOverrides ?? [];

    $branchLabel = trim((string) ($branch->branch_name ?? 'Main Branch'));
    if ($branchLabel !== '' && !str_ends_with(strtolower($branchLabel), 'branch')) {
        $branchLabel .= ' Branch';
    }

    $examNameClean = str_ireplace('Exam', 'Examination', (string) ($exam->name ?? 'Examination'));
    if (strpos($examNameClean, '-') === false) {
        $examNameClean = preg_replace('/\s+(\d{4})$/', ' - $1', $examNameClean);
    }
@endphp

@foreach($students as $index => $student)
    @php
        $isThirdOnPage = (($index + 1) % 3 === 0);
        $photoSrc = $studentPhotos[$student->id] ?? '';
        $rawShiftName = (string) ($student->shift->shift_name ?? 'N/A');
        $cleanShiftName = trim((string) str_ireplace([' student', ' staff'], '', $rawShiftName));
        if ($cleanShiftName === '') {
            $cleanShiftName = $rawShiftName;
        }
    @endphp

    <div class="admit-card-box {{ ($isThirdOnPage || $loop->last) ? 'admit-card-box-last-on-page' : '' }}">
        <!-- Compact Header (Balanced 24% | 52% | 24% so title stays dead-center) -->
        <table class="header-table">
            <tr>
                <td style="width: 24%; text-align: left;">
                    @if(!empty($logoSrc))
                        <img src="{{ $logoSrc }}" class="logo-img" alt="MACS Logo" />
                    @else
                        <span class="logo-fallback">MACS</span>
                    @endif
                </td>
                <td style="width: 52%; text-align: center;">
                    <div class="school-name">MACS School &amp; College</div>
                    <div class="school-address">{{ $branchLabel }} &bull; Pabna Sadar, Pabna</div>
                    <div class="admit-title">ADMIT CARD &mdash; {{ strtoupper((string) $exam->name) }}</div>
                </td>
                <td style="width: 24%; text-align: right;">
                    <div><span class="session-pill">Session {{ $session->session_name }}</span></div>
                    @if(!empty($uniformExamTime))
                        <div class="header-time-wrap"><span class="exam-time-badge">Exam Time: {{ $uniformExamTime }}</span></div>
                    @endif
                </td>
            </tr>
        </table>

        <!-- Side-by-Side Strictly Equal-Height Student Metadata Box + Enlarged Photo Frame -->
        <table class="profile-layout-table">
            <tbody>
                <tr>
                    <td class="info-card-cell">
                        <table class="info-table">
                            <tr>
                                <td class="info-label">Student Name:</td>
                                <td class="info-val info-name" colspan="3">{{ $student->student_name ?? trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? '')) }}</td>
                            </tr>
                            <tr>
                                <td class="info-label">Roll Number:</td>
                                <td class="info-val"><span class="roll-pill">{{ $student->roll_number }}</span></td>
                                <td class="info-label">Student ID:</td>
                                <td class="info-val info-id">{{ $student->student_identity }}</td>
                            </tr>
                            <tr>
                                <td class="info-label">Class:</td>
                                <td class="info-val">{{ $schoolClass->class_name }}</td>
                                <td class="info-label">Section:</td>
                                <td class="info-val">{{ $student->section->section_name ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <td class="info-label">Shift:</td>
                                <td class="info-val">{{ $cleanShiftName }}</td>
                                <td class="info-label">Branch:</td>
                                <td class="info-val">{{ $branchLabel }}</td>
                            </tr>
                        </table>
                    </td>
                    <td class="profile-gap-cell"></td>
                    <td class="photo-frame-cell">
                        @if($photoSrc !== '')
                            <img src="{{ $photoSrc }}" class="student-photo-img" alt="Student Photo" />
                        @else
                            <span class="photo-placeholder-text">Photo</span>
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Clean Single-Line Allowance Statement -->
        <div class="allowance-bar">
            <span class="allowance-text {{ $isDenseRoutine ? 'allowance-text-dense' : '' }}">
                The above student is permitted to sit for the {{ $examNameClean }}.
            </span>
        </div>

        <!-- Structured Exam Routine Schedule -->
        @if($routineCount > 0)
            @if($twoColRoutines)
                <table class="routine-grid-table">
                    <tbody>
                        <tr>
                            <td style="width: 49.2%;">
                                @if(isset($routineChunks[0]))
                                    <table class="routine-table {{ $isDenseRoutine ? 'routine-table-dense' : '' }}">
                                        <thead>
                                            <tr>
                                                <th style="width: 29%;">Date</th>
                                                <th style="width: 71%; text-align: left; padding-left: 5px;">Subject</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($routineChunks[0] as $routine)
                                                <tr>
                                                    <td class="routine-date-cell">{{ \Carbon\Carbon::parse($routine->exam_date)->format('d M Y') }}</td>
                                                    <td class="routine-subject-cell">
                                                        {{ $routine->subject->translated_name ?? $routine->subject->subject_name ?? 'N/A' }}
                                                        @if(isset($timeOverrides[$routine->id]))
                                                            <span class="routine-time-override">({{ $timeOverrides[$routine->id] }})</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </td>
                            <td style="width: 1.6%;"></td>
                            <td style="width: 49.2%;">
                                @if(isset($routineChunks[1]))
                                    <table class="routine-table {{ $isDenseRoutine ? 'routine-table-dense' : '' }}">
                                        <thead>
                                            <tr>
                                                <th style="width: 29%;">Date</th>
                                                <th style="width: 71%; text-align: left; padding-left: 5px;">Subject</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($routineChunks[1] as $routine)
                                                <tr>
                                                    <td class="routine-date-cell">{{ \Carbon\Carbon::parse($routine->exam_date)->format('d M Y') }}</td>
                                                    <td class="routine-subject-cell">
                                                        {{ $routine->subject->translated_name ?? $routine->subject->subject_name ?? 'N/A' }}
                                                        @if(isset($timeOverrides[$routine->id]))
                                                            <span class="routine-time-override">({{ $timeOverrides[$routine->id] }})</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>
            @else
                <table class="routine-table">
                    <thead>
                        <tr>
                            <th style="width: 24%;">Date</th>
                            <th style="width: 76%; text-align: left; padding-left: 8px;">Subject</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($routines as $routine)
                            <tr>
                                <td class="routine-date-cell">{{ \Carbon\Carbon::parse($routine->exam_date)->format('d M Y') }}</td>
                                <td class="routine-subject-cell" style="padding-left: 8px !important;">
                                    {{ $routine->subject->translated_name ?? $routine->subject->subject_name ?? 'N/A' }}
                                    @if(isset($timeOverrides[$routine->id]))
                                        <span class="routine-time-override">({{ $timeOverrides[$routine->id] }})</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @else
            <div class="no-routine-box">(Exam Routine Not Published Yet)</div>
        @endif

        <!-- Bottom-Pinned Instruction Line & Formal Signatures -->
        <div class="card-footer-stack">
            <div class="instruction-line">
                Instructions: Bring this Admit Card to the exam hall daily and report 15 minutes before the scheduled start time.
            </div>
            <table class="signatures">
                <tr>
                    <td style="width: 50%; text-align: left; padding-left: 14px;">
                        <div class="sign-block">
                            <div class="sign-spacer"></div>
                            <span class="sign-line">Class Teacher</span>
                        </div>
                    </td>
                    <td style="width: 50%; text-align: right; padding-right: 14px;">
                        <div class="sign-block">
                            @if(!empty($signatureSrc))
                                <img src="{{ $signatureSrc }}" class="sign-img" alt="Principal Signature" /><br>
                            @else
                                <div class="sign-spacer"></div>
                            @endif
                            <span class="sign-line">Principal</span>
                        </div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    @if($isThirdOnPage && !$loop->last)
        <div class="page-break"></div>
    @endif
@endforeach

</body>
</html>
