<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Student List Report</title>
    @php
        $fontInterRegular = str_replace('\\', '/', public_path('fonts/Inter-Regular.ttf'));
        $fontInterSemiBold = str_replace('\\', '/', public_path('fonts/Inter-SemiBold.ttf'));
        $fontInterBold = str_replace('\\', '/', public_path('fonts/Inter-Bold.ttf'));
        $fontInterExtraBold = str_replace('\\', '/', public_path('fonts/Inter-ExtraBold.ttf'));

        $logoPath = public_path('img/macs_logo.jpeg');
        $logoSrc = '';
        if (file_exists($logoPath)) {
            $logoSrc = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($logoPath));
        } else {
            $fallbackPath = public_path('img/logo.svg');
            if (file_exists($fallbackPath)) {
                $logoSrc = 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($fallbackPath));
            }
        }

        $totalStudents = $students->count();
        $showAllBranchesInStrip = (($filters['branch'] ?? '') === 'All Branches');
        $showGenderInStrip = !empty($filters['gender']) && $filters['gender'] !== 'All Genders';
    @endphp
    <style>
        /* Local tracked Inter fonts (zero external CDN calls, zero Times New Roman fallback) */
        @if(file_exists($fontInterRegular))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fontInterRegular }}') format('truetype');
        }
        @endif
        @if(file_exists($fontInterSemiBold))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $fontInterSemiBold }}') format('truetype');
        }
        @endif
        @if(file_exists($fontInterBold))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fontInterBold }}') format('truetype');
        }
        @endif
        @if(file_exists($fontInterExtraBold))
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 800;
            src: url('{{ $fontInterExtraBold }}') format('truetype');
        }
        @endif

        @page {
            size: A4 portrait;
            margin: 10mm 10mm 14mm 10mm;
        }

        body, table, thead, tbody, tr, th, td, h1, h2, h3, p, span, div {
            font-family: 'Inter', 'DejaVu Sans', Helvetica, Arial, sans-serif;
        }

        body {
            margin: 0;
            padding: 0;
            background: #FFFFFF;
            color: #0F172A;
            font-size: 9px;
            font-weight: 400;
            line-height: 1.3;
        }

        /* Executive Header */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .header-left {
            width: 64%;
            vertical-align: middle;
        }

        .header-right {
            width: 36%;
            vertical-align: middle;
            text-align: right;
        }

        .brand-table {
            border-collapse: collapse;
        }

        .brand-logo-cell {
            vertical-align: middle;
            padding-right: 9px;
        }

        .logo-img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 1px solid #CBD5E1;
            display: block;
        }

        .brand-text-cell {
            vertical-align: middle;
        }

        .school-name {
            font-size: 14.5px;
            font-weight: 800;
            color: #0F172A;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            line-height: 1.15;
            margin: 0;
        }

        .school-branch {
            font-size: 9px;
            font-weight: 700;
            color: #047857;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-top: 2px;
        }

        .report-title {
            font-size: 10.5px;
            font-weight: 800;
            color: #0F172A;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            line-height: 1.2;
        }

        .total-pill {
            display: inline-block;
            margin-top: 3px;
            padding: 2px 7px;
            font-size: 8px;
            font-weight: 700;
            color: #047857;
            background-color: #ECFDF5;
            border: 1px solid #A7F3D0;
            border-radius: 3px;
            letter-spacing: 0.2px;
        }

        .generated-meta {
            font-size: 7.2px;
            font-weight: 400;
            color: #64748B;
            margin-top: 3px;
        }

        .header-rule {
            border: 0;
            border-top: 2px solid #0F172A;
            margin: 0 0 6px 0;
        }

        /* Metadata Filter Strip */
        .filter-strip {
            width: 100%;
            border-collapse: collapse;
            background-color: #F8FAFC;
            border: 1px solid #E2E8F0;
            margin-bottom: 8px;
        }

        .filter-strip td {
            padding: 5px 8px;
            font-size: 8.2px;
            color: #1E293B;
            vertical-align: middle;
        }

        .filter-label {
            font-weight: 700;
            color: #64748B;
            text-transform: uppercase;
            font-size: 7.2px;
            letter-spacing: 0.4px;
            margin-right: 2px;
        }

        .filter-value {
            font-weight: 700;
            color: #0F172A;
        }

        .filter-sep {
            color: #CBD5E1;
            padding: 0 7px;
        }

        /* Data Table */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #E2E8F0;
        }

        .data-table thead {
            display: table-header-group;
        }

        .data-table thead th {
            background-color: #0F172A;
            color: #FFFFFF;
            font-size: 7.8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.55px;
            padding: 6.5px 7px;
            text-align: left;
            border-bottom: 1.5px solid #0F172A;
            white-space: nowrap;
        }

        .data-table tbody tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .data-table tbody tr:nth-child(even) {
            background-color: #F8FAFC;
        }

        .data-table tbody td {
            padding: 5.5px 7px;
            font-size: 8.5px;
            border-bottom: 1px solid #E2E8F0;
            vertical-align: middle;
        }

        .sl-cell {
            text-align: center;
            font-weight: 700;
            color: #64748B;
            font-size: 8.5px;
        }

        .photo-cell {
            text-align: center;
            padding-left: 4px !important;
            padding-right: 4px !important;
        }

        .student-photo {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 1px solid #CBD5E1;
            object-fit: cover;
            display: block;
            margin: 0 auto;
        }

        .initials-avatar {
            width: 34px;
            height: 34px;
            line-height: 34px;
            border-radius: 50%;
            color: #FFFFFF;
            text-align: center;
            font-weight: 700;
            font-size: 10px;
            border: 1px solid #CBD5E1;
            margin: 0 auto;
        }

        .student-name {
            font-size: 10px;
            font-weight: 700;
            color: #0F172A;
            line-height: 1.25;
        }

        .student-meta-line {
            margin-top: 2px;
            font-size: 8px;
            line-height: 1.25;
            color: #475569;
        }

        .id-chip {
            display: inline-block;
            font-weight: 700;
            color: #047857;
            letter-spacing: 0.15px;
        }

        .meta-pipe {
            color: #CBD5E1;
            padding: 0 3px;
        }

        .device-label {
            font-weight: 600;
            color: #475569;
        }

        .academic-top {
            line-height: 1.25;
        }

        .class-text {
            font-size: 9.5px;
            font-weight: 700;
            color: #0F172A;
        }

        .roll-pill {
            display: inline-block;
            margin-left: 4px;
            padding: 1px 5px;
            font-size: 8px;
            font-weight: 700;
            color: #0F172A;
            background-color: #F1F5F9;
            border: 1px solid #CBD5E1;
            border-radius: 3px;
        }

        .academic-sub {
            font-size: 7.8px;
            font-weight: 400;
            color: #475569;
            margin-top: 2px;
            line-height: 1.25;
        }

        .promoted-badge {
            display: inline-block;
            margin-top: 2.5px;
            padding: 1px 5px;
            font-size: 7.2px;
            font-weight: 700;
            color: #0369A1;
            background-color: #E0F2FE;
            border: 1px solid #BAE6FD;
            border-radius: 3px;
            line-height: 1.2;
        }

        .contact-line {
            font-size: 8px;
            color: #1E293B;
            line-height: 1.35;
        }

        .contact-label {
            font-weight: 600;
            color: #64748B;
        }

        .contact-val {
            font-weight: 700;
            color: #1E293B;
        }

        .empty-cell {
            text-align: center;
            padding: 22px 10px !important;
            color: #DC2626;
            font-weight: 700;
            font-size: 9.5px;
            background-color: #FEF2F2;
        }

        /* Reserved Running Footer inside 14mm bottom margin */
        .document-footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -9mm;
            height: 6mm;
            width: 100%;
            border-top: 1px solid #E2E8F0;
            padding-top: 3px;
            font-size: 7.3px;
            font-weight: 600;
            color: #64748B;
        }
    </style>
</head>
<body>

    <!-- Running Footer (left text; right "Page X of Y" stamped cleanly by DomPDF script below) -->
    <div class="document-footer">
        MACS School &amp; College &mdash; Student List Report
    </div>

    <!-- Executive 2-Column Branded Header -->
    <table class="header-table">
        <tr>
            <td class="header-left">
                <table class="brand-table">
                    <tr>
                        @if($logoSrc)
                            <td class="brand-logo-cell">
                                <img src="{{ $logoSrc }}" class="logo-img" alt="Logo">
                            </td>
                        @endif
                        <td class="brand-text-cell">
                            <div class="school-name">MACS School &amp; College</div>
                            @if(!empty($branchName) && $branchName !== 'Pabna International School')
                                <div class="school-branch">{{ strtoupper($branchName) }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
            <td class="header-right">
                <div class="report-title">Student List Report</div>
                <div class="total-pill">Total: {{ $totalStudents }} {{ $totalStudents === 1 ? 'Student' : 'Students' }}</div>
                <div class="generated-meta">Generated: {{ \Carbon\Carbon::now('Asia/Dhaka')->format('d M, Y h:i A') }}</div>
            </td>
        </tr>
    </table>

    <hr class="header-rule">

    <!-- Clean Filter Metadata Strip -->
    <table class="filter-strip">
        <tr>
            <td>
                @if($showAllBranchesInStrip)
                    <span class="filter-label">Branch:</span>
                    <span class="filter-value">{{ $filters['branch'] ?? 'All Branches' }}</span>
                    <span class="filter-sep">|</span>
                @endif
                <span class="filter-label">Session:</span>
                <span class="filter-value">{{ $filters['session'] ?? 'All Sessions' }}</span>
                <span class="filter-sep">|</span>
                <span class="filter-label">Class:</span>
                <span class="filter-value">{{ $filters['class'] ?? 'All Classes' }}</span>
                <span class="filter-sep">|</span>
                <span class="filter-label">Section:</span>
                <span class="filter-value">{{ $filters['section'] ?? 'All Sections' }}</span>
                <span class="filter-sep">|</span>
                <span class="filter-label">Shift:</span>
                <span class="filter-value">{{ $filters['shift'] ?? 'All Shifts' }}</span>
                @if($showGenderInStrip)
                    <span class="filter-sep">|</span>
                    <span class="filter-label">Gender:</span>
                    <span class="filter-value">{{ $filters['gender'] }}</span>
                @endif
            </td>
        </tr>
    </table>

    <!-- Student List Table -->
    <table class="data-table">
        <thead>
            <tr>
                <th width="5%" style="text-align: center;">SL</th>
                <th width="9%" style="text-align: center;">Photo</th>
                <th width="31%">Student Information</th>
                <th width="28%">Academic Details</th>
                <th width="27%">Contact &amp; Details</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $student)
                @php
                    $hasCustomPhoto = false;
                    $photoPath = '';
                    if ($student->photo && !str_starts_with($student->photo, 'img/')) {
                        $checkPath = public_path('storage/' . $student->photo);
                        if (file_exists($checkPath)) {
                            $photoPath = $checkPath;
                            $hasCustomPhoto = true;
                        }
                    }

                    if (!$hasCustomPhoto) {
                        $words = preg_split('/\s+/', trim((string) $student->student_name)) ?: [];
                        if (count($words) >= 2) {
                            $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
                        } else {
                            $initials = strtoupper(substr($words[0] ?? 'S', 0, 2));
                        }
                        $avatarBg = ($student->gender === 'Female') ? '#BE185D' : '#0284C7';
                    }

                    $rawSection = trim((string) ($student->section->section_name ?? 'N/A'));
                    $sectionDisplay = ($rawSection === '' || strtoupper($rawSection) === 'N/A')
                        ? 'Section: N/A'
                        : (stripos($rawSection, 'section') === 0 ? $rawSection : 'Section: ' . $rawSection);

                    $rawShift = trim((string) ($student->shift->shift_name ?? 'N/A'));
                    $cleanShift = trim((string) preg_replace('/\s*student$/i', '', $rawShift));
                    $shiftDisplay = ($cleanShift === '' || strtoupper($cleanShift) === 'N/A')
                        ? 'Shift: N/A'
                        : (stripos($cleanShift, 'shift') !== false ? $cleanShift : 'Shift: ' . $cleanShift);
                @endphp
                <tr>
                    <td class="sl-cell">{{ $loop->iteration }}</td>
                    <td class="photo-cell">
                        @if($hasCustomPhoto)
                            <img src="{{ $photoPath }}" class="student-photo" alt="Student">
                        @else
                            <div class="initials-avatar" style="background-color: {{ $avatarBg }};">{{ $initials }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="student-name">{{ $student->student_name }}</div>
                        <div class="student-meta-line">
                            <span class="id-chip">ID: {{ $student->student_identity ?? 'N/A' }}</span>
                            <span class="meta-pipe">|</span>
                            <span class="device-label">Device: {{ $student->id }}</span>
                        </div>
                    </td>
                    <td>
                        <div class="academic-top">
                            <span class="class-text">Class: {{ $student->schoolClass->class_name ?? 'N/A' }}</span>
                            <span class="roll-pill">Roll: {{ $student->roll_number ?? 'N/A' }}</span>
                        </div>
                        <div class="academic-sub">
                            {{ $sectionDisplay }}<span class="meta-pipe">|</span>{{ $shiftDisplay }}
                        </div>
                        @if(!empty($student->is_historical))
                            <div class="promoted-badge">
                                {{ \App\Http\Controllers\StudentController::formatHistoricalStatusAscii($student) }}
                            </div>
                        @endif
                    </td>
                    <td>
                        <div class="contact-line">
                            <span class="contact-label">Emergency:</span>
                            <span class="contact-val">{{ $student->guardian_mobile ?: ($student->father_mobile ?: 'N/A') }}</span>
                        </div>
                        <div class="contact-line">
                            <span class="contact-label">Gender:</span>
                            <span class="contact-val">{{ $student->gender ?? 'N/A' }}</span>
                        </div>
                        <div class="contact-line">
                            <span class="contact-label">DOB:</span>
                            <span class="contact-val">{{ $student->dob ? date('d-m-Y', strtotime($student->dob)) : 'N/A' }}</span>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="empty-cell">
                        No students found matching the filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- DomPDF Dynamic Page X of Y Footer (A4 Portrait, right-aligned inside 14mm bottom margin) -->
    <script type="text/php">
        if (isset($pdf)) {
            $text = "Page " . $PAGE_NUM . " of " . $PAGE_COUNT;
            $font = $fontMetrics->get_font("Inter", "normal");
            if (!$font) {
                $font = $fontMetrics->get_font("Helvetica", "normal");
            }
            $size = 7.3;
            $textWidth = $fontMetrics->getTextWidth($text, $font, $size);
            $rightMarginPt = 28.35; // 10mm
            $x = $pdf->get_width() - $rightMarginPt - $textWidth;
            $y = $pdf->get_height() - 25.5;
            $pdf->page_text($x, $y, $text, $font, $size, array(0.39, 0.45, 0.55));
        }
    </script>

</body>
</html>
