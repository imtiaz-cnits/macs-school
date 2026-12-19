<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Transfer Certificate - {{ $student->student_name }}</title>
    @php
        $fp = $fontPaths ?? [];
        $resolveFont = static function (string $key, string $rel) use ($fp): ?string {
            if (array_key_exists($key, $fp) && is_string($fp[$key]) && $fp[$key] !== '') {
                return $fp[$key];
            }
            $abs = public_path($rel);
            return is_file($abs) ? str_replace('\\', '/', $abs) : null;
        };

        $fCinzelSemi = $resolveFont('cinzel_semibold', 'fonts/Cinzel-SemiBold.ttf');
        $fCinzelBold = $resolveFont('cinzel_bold', 'fonts/Cinzel-Bold.ttf');
        $fGreatVibes = $resolveFont('great_vibes_regular', 'fonts/GreatVibes-Regular.ttf');
        $fGaramondReg = $resolveFont('eb_garamond_regular', 'fonts/EBGaramond-Regular.ttf');
        $fGaramondSemi = $resolveFont('eb_garamond_semibold', 'fonts/EBGaramond-SemiBold.ttf');
        $fGaramondBold = $resolveFont('eb_garamond_bold', 'fonts/EBGaramond-Bold.ttf');
        $fGaramondItal = $resolveFont('eb_garamond_italic', 'fonts/EBGaramond-Italic.ttf');
        $fInterReg = $resolveFont('inter_regular', 'fonts/Inter-Regular.ttf');
        $fInterSemi = $resolveFont('inter_semibold', 'fonts/Inter-SemiBold.ttf');
        $fInterBold = $resolveFont('inter_bold', 'fonts/Inter-Bold.ttf');
        $fNotoBnReg = $resolveFont('noto_bengali_regular', 'fonts/NotoSerifBengali-Regular.ttf');
        $fNotoBnBold = $resolveFont('noto_bengali_bold', 'fonts/NotoSerifBengali-Bold.ttf');

        if (!isset($logoSrc) || !is_string($logoSrc) || $logoSrc === '') {
            $logoAbs = public_path('img/macs_logo.jpeg');
            $logoSrc = is_file($logoAbs) ? str_replace('\\', '/', $logoAbs) : '';
        }

        $branchName = trim((string) ($student->branch->branch_name ?? 'Jalalpur Branch')) ?: 'Jalalpur Branch';
        if (!isset($branchLocationLine) || !is_string($branchLocationLine) || $branchLocationLine === '') {
            $branchLocationLine = stripos($branchName, 'jalalpur') !== false
                ? "{$branchName} • Jalalpur, Pabna Sadar, Pabna • Bangladesh • Est. 2007"
                : "{$branchName} • Pabna • Bangladesh • Est. 2007";
        }

        $sessionName = $student->sessionYear->session_name ?? date('Y');
        if (!isset($certNo) || !$certNo) {
            $certNo = 'MACS/TC/' . $sessionName . '/' . str_pad((string) $student->id, 4, '0', STR_PAD_LEFT);
        }

        if (!isset($tc_exam_phrase) || !is_string($tc_exam_phrase) || trim($tc_exam_phrase) === '') {
            $rawName = trim((string) ($last_exam_name ?? ''));
            $rawName = trim((string) preg_replace('/^(?:the\s+)+/i', '', $rawName));
            if ($rawName === '') {
                $tc_exam_phrase = 'the examination';
            } elseif (preg_match('/\b(exam|examination|test|assessment)\b/i', $rawName) === 1) {
                $tc_exam_phrase = 'the ' . $rawName;
            } else {
                $tc_exam_phrase = 'the ' . $rawName . ' examination';
            }
        }

        $dobFormatted = $student->dob ? date('d M, Y', strtotime($student->dob)) : 'N/A';
        $issueDateFormatted = $issueDateFormatted ?? date('d M, Y', strtotime($date ?? date('Y-m-d')));
        $studentIdentity = trim((string) ($student->student_identity ?? '')) ?: 'N/A';
    @endphp
    <style>
        @page {
            size: a4 landscape;
            margin: 0;
        }
        @if($fCinzelSemi)
        @font-face {
            font-family: 'Cinzel';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $fCinzelSemi }}') format('truetype');
        }
        @endif
        @if($fCinzelBold)
        @font-face {
            font-family: 'Cinzel';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fCinzelBold }}') format('truetype');
        }
        @endif
        @if($fGreatVibes)
        @font-face {
            font-family: 'Great Vibes';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fGreatVibes }}') format('truetype');
        }
        @endif
        @if($fGaramondReg)
        @font-face {
            font-family: 'EB Garamond';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fGaramondReg }}') format('truetype');
        }
        @endif
        @if($fGaramondSemi)
        @font-face {
            font-family: 'EB Garamond';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $fGaramondSemi }}') format('truetype');
        }
        @endif
        @if($fGaramondBold)
        @font-face {
            font-family: 'EB Garamond';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fGaramondBold }}') format('truetype');
        }
        @endif
        @if($fGaramondItal)
        @font-face {
            font-family: 'EB Garamond';
            font-style: italic;
            font-weight: 400;
            src: url('{{ $fGaramondItal }}') format('truetype');
        }
        @endif
        @if($fInterReg)
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fInterReg }}') format('truetype');
        }
        @endif
        @if($fInterSemi)
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $fInterSemi }}') format('truetype');
        }
        @endif
        @if($fInterBold)
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fInterBold }}') format('truetype');
        }
        @endif
        @if($fNotoBnReg)
        @font-face {
            font-family: 'Noto Serif Bengali';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $fNotoBnReg }}') format('truetype');
        }
        @endif
        @if($fNotoBnBold)
        @font-face {
            font-family: 'Noto Serif Bengali';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $fNotoBnBold }}') format('truetype');
        }
        @endif

        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #1E293B;
            font-family: 'EB Garamond', 'Noto Serif Bengali', serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Multi-Tier Institutional Frame (Deep Navy + Heritage Gold + MACS Emerald) */
        .frame-outer {
            position: fixed;
            top: 7mm;
            bottom: 7mm;
            left: 7mm;
            right: 7mm;
            border: 3.5px solid #002C53;
            z-index: 10;
        }
        .frame-gold {
            position: fixed;
            top: 9.4mm;
            bottom: 9.4mm;
            left: 9.4mm;
            right: 9.4mm;
            border: 0.9px solid #C5A059;
            z-index: 11;
        }
        .frame-inner {
            position: fixed;
            top: 11.2mm;
            bottom: 11.2mm;
            left: 11.2mm;
            right: 11.2mm;
            border: 1.4px solid #047857;
            z-index: 12;
        }

        /* Classical Corner Brackets & Emerald Nodes */
        .corner-bracket {
            position: fixed;
            width: 18px;
            height: 18px;
            z-index: 15;
        }
        .cb-tl { top: 8.6mm; left: 8.6mm; border-top: 2.5px solid #C5A059; border-left: 2.5px solid #C5A059; }
        .cb-tr { top: 8.6mm; right: 8.6mm; border-top: 2.5px solid #C5A059; border-right: 2.5px solid #C5A059; }
        .cb-bl { bottom: 8.6mm; left: 8.6mm; border-bottom: 2.5px solid #C5A059; border-left: 2.5px solid #C5A059; }
        .cb-br { bottom: 8.6mm; right: 8.6mm; border-bottom: 2.5px solid #C5A059; border-right: 2.5px solid #C5A059; }

        .corner-node {
            position: fixed;
            width: 6px;
            height: 6px;
            background: #047857;
            z-index: 16;
        }
        .cn-tl { top: 10.6mm; left: 10.6mm; }
        .cn-tr { top: 10.6mm; right: 10.6mm; }
        .cn-bl { bottom: 10.6mm; left: 10.6mm; }
        .cn-br { bottom: 10.6mm; right: 10.6mm; }

        /* Centered Subtle Crest Watermark */
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            width: 380px;
            height: 380px;
            margin-top: -190px;
            margin-left: -190px;
            opacity: 0.055;
            z-index: 1;
        }

        /* Main Certificate Content Canvas (calibrated for 5-paragraph TC clearance) */
        .cert-canvas {
            position: relative;
            z-index: 5;
            padding: 15mm 22mm 0 22mm;
            text-align: center;
        }

        /* Minimal Top Reference Strip */
        .meta-bar {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 1px;
        }
        .meta-bar td {
            font-family: 'Inter', sans-serif;
            font-size: 8px;
            font-weight: 600;
            color: #475569;
            letter-spacing: 1px;
            text-transform: uppercase;
            border: none;
            padding: 0;
        }
        .meta-val {
            font-weight: 700;
            color: #0F172A;
            letter-spacing: 0.6px;
        }

        /* Institution Crest & Heading */
        .logo-wrap {
            margin: 0 auto 2px auto;
            text-align: center;
        }
        .logo-img {
            width: 54px;
            height: 54px;
            object-fit: contain;
        }
        .school-title {
            font-family: 'Cinzel', 'EB Garamond', serif;
            font-size: 24px;
            font-weight: 700;
            color: #002C53;
            letter-spacing: 2.2px;
            line-height: 1.12;
            text-transform: uppercase;
            margin: 0;
            padding: 0;
        }
        .school-subtitle {
            font-family: 'Inter', 'Noto Serif Bengali', sans-serif;
            font-size: 8.8px;
            font-weight: 600;
            color: #334155;
            letter-spacing: 0.5px;
            margin: 3px 0 0 0;
        }

        /* Ornamental Gold Rule */
        .ornament-bar {
            position: relative;
            width: 260px;
            height: 7px;
            margin: 5px auto 8px auto;
        }
        .ornament-rule {
            width: 260px;
            height: 1px;
            background: #C5A059;
            margin-top: 3px;
        }
        .ornament-square {
            position: absolute;
            top: 0;
            left: 127px;
            width: 6px;
            height: 6px;
            background: #C5A059;
            border: 1px solid #ffffff;
        }

        /* Certificate Title Banner (TC: Deep Emerald + Heritage Gold Accent) */
        .title-box {
            display: inline-block;
            border-top: 2px solid #047857;
            border-bottom: 1px solid #C5A059;
            padding: 4px 30px 5px 30px;
            background: #F0FDF4;
        }
        .title-text {
            font-family: 'Cinzel', 'EB Garamond', serif;
            font-size: 14.8px;
            font-weight: 700;
            color: #047857;
            letter-spacing: 3.4px;
            text-transform: uppercase;
        }
        .whom-text {
            font-family: 'Inter', sans-serif;
            font-size: 7.4px;
            font-weight: 600;
            color: #475569;
            letter-spacing: 2.6px;
            text-transform: uppercase;
            margin: 5px 0 6px 0;
        }

        /* Calligraphic Script Intro */
        .certify-script {
            font-family: 'Great Vibes', 'EB Garamond', serif;
            font-size: 26px;
            font-weight: 400;
            color: #047857;
            line-height: 1.12;
            margin: 0 0 1px 0;
        }

        /* Student Name Hero */
        .student-name-hero {
            font-family: 'Cinzel', 'Noto Serif Bengali', serif;
            font-size: 20.5px;
            font-weight: 700;
            color: #002C53;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            line-height: 1.16;
            margin: 0 auto;
            padding: 0 12px;
        }
        .name-accent-line {
            width: 240px;
            height: 1.4px;
            background: #047857;
            margin: 4px auto 22px auto;
        }

        /* Center-Aligned Formal Body Copy (Balanced for 5 Paragraphs + Long Reasons) */
        .body-wrap {
            width: 90%;
            margin: 0 auto;
            text-align: center;
        }
        .body-paragraph {
            font-family: 'EB Garamond', 'Noto Serif Bengali', serif;
            font-size: 13.8px;
            font-weight: 400;
            line-height: 1.42;
            color: #1E293B;
            text-align: center;
            margin: 0 0 9px 0;
        }
        .field-highlight {
            font-family: 'EB Garamond', 'Noto Serif Bengali', serif;
            font-weight: 700;
            color: #0F172A;
            border-bottom: 0.8px solid #C5A059;
            padding: 0 2px 1px 2px;
            line-height: 1.2;
        }
        .nowrap {
            white-space: nowrap;
        }

        /* Anchored 2-Column Bottom Footer (No Seal, No Auto-Signature, No Prepared By) */
        .authority-footer {
            position: fixed;
            bottom: 16.5mm;
            left: 22mm;
            right: 22mm;
            z-index: 6;
        }
        .footer-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .footer-table td {
            border: none;
            padding: 0;
            vertical-align: bottom;
        }
        .issue-info-card {
            border-left: 3px solid #047857;
            padding: 2px 0 2px 10px;
            text-align: left;
            font-family: 'Inter', 'Noto Serif Bengali', sans-serif;
            line-height: 1.5;
        }
        .issue-date-row {
            font-size: 9px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 2px;
        }
        .issue-date-val {
            font-weight: 700;
            color: #002C53;
        }
        .record-row {
            font-size: 7.8px;
            font-weight: 400;
            color: #475569;
        }
        .record-label {
            font-weight: 600;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .record-val {
            font-weight: 700;
            color: #0F172A;
        }
        .sig-block {
            width: 200px;
            margin-left: auto;
            margin-right: 0;
            text-align: center;
        }
        .wet-ink-space {
            height: 48px;
        }
        .sig-line {
            border-top: 1.4px solid #002C53;
            padding-top: 5px;
            text-align: center;
        }
        .sig-title {
            font-family: 'Cinzel', 'Inter', serif;
            font-size: 10px;
            font-weight: 700;
            color: #002C53;
            letter-spacing: 1.6px;
            text-transform: uppercase;
        }
        .sig-sub {
            font-family: 'Inter', sans-serif;
            font-size: 7.8px;
            font-weight: 600;
            color: #334155;
            margin-top: 2px;
        }
    </style>
</head>
<body>
    <!-- Multi-Tier Architectural Frame -->
    <div class="frame-outer"></div>
    <div class="frame-gold"></div>
    <div class="frame-inner"></div>
    <div class="corner-bracket cb-tl"></div>
    <div class="corner-bracket cb-tr"></div>
    <div class="corner-bracket cb-bl"></div>
    <div class="corner-bracket cb-br"></div>
    <div class="corner-node cn-tl"></div>
    <div class="corner-node cn-tr"></div>
    <div class="corner-node cn-bl"></div>
    <div class="corner-node cn-br"></div>

    <!-- Centered Low-Opacity Crest Watermark -->
    @if($logoSrc)
        <img src="{{ $logoSrc }}" class="watermark" alt="MACS Watermark" />
    @endif

    <div class="cert-canvas">
        <!-- Minimal Top Reference Strip -->
        <table class="meta-bar">
            <tr>
                <td style="text-align: left; width: 50%;">
                    STUDENT ID: <span class="meta-val">{{ $studentIdentity }}</span>
                </td>
                <td style="text-align: right; width: 50%;">
                    REF: <span class="meta-val">{{ $certNo }}</span>
                </td>
            </tr>
        </table>

        <!-- School Crest & Header -->
        <div class="logo-wrap">
            @if($logoSrc)
                <img src="{{ $logoSrc }}" class="logo-img" alt="MACS Logo" />
            @endif
        </div>
        <h1 class="school-title">{{ config('app.name', 'MACS School & College') }}</h1>
        <p class="school-subtitle">{{ $branchLocationLine }}</p>

        <div class="ornament-bar">
            <div class="ornament-rule"></div>
            <div class="ornament-square"></div>
        </div>

        <!-- Certificate Title Banner -->
        <div>
            <div class="title-box">
                <span class="title-text">TRANSFER CERTIFICATE</span>
            </div>
        </div>
        <div class="whom-text">TO WHOM IT MAY CONCERN</div>

        <!-- Calligraphic Script Intro & Student Hero Name -->
        <div class="certify-script">This is to certify that</div>
        <div class="student-name-hero">{{ $student->student_name }}</div>
        <div class="name-accent-line"></div>

        <!-- Center-Aligned Prose Body -->
        <div class="body-wrap">
            <p class="body-paragraph">
                Son/Daughter of <span class="field-highlight">{{ $student->father_name ?? '........................' }}</span> and <span class="field-highlight">{{ $student->mother_name ?? '........................' }}</span>, was a regular student of this prestigious institution in Class <span class="field-highlight">{{ $student->schoolClass->class_name ?? 'N/A' }}</span> <span class="nowrap">under the academic session <span class="field-highlight">{{ $sessionName }}</span>.</span>
            </p>

            <p class="body-paragraph">
                His/Her date of birth according to the Admission Register is recorded as <span class="nowrap"><span class="field-highlight">{{ $dobFormatted }}</span>.</span>
            </p>

            <p class="body-paragraph">
                He/She has appeared / passed <span class="field-highlight">{{ $tc_exam_phrase }}</span> of Class <span class="field-highlight">{{ $student->schoolClass->class_name ?? 'N/A' }}</span> and <span class="nowrap">secured the result: <span class="field-highlight">{{ $last_exam_result }}</span>.</span>
            </p>

            <p class="body-paragraph">
                Reason for leaving the institution is stated as: <span class="field-highlight">{{ $leaving_reason }}</span>.
            </p>

            <p class="body-paragraph" style="margin-bottom: 0;">
                To the best of our knowledge, he/she bears a good moral character. All institutional dues have been cleared. I wish him/her every success and a bright future in&nbsp;life.
            </p>
        </div>
    </div>

    <!-- Anchored 2-Column Footer (Official Issue & Record Info | Wet-Ink Principal Signature) -->
    <div class="authority-footer">
        <table class="footer-table">
            <tr>
                <td style="width: 56%; text-align: left;">
                    <div class="issue-info-card">
                        <div class="issue-date-row">
                            <span class="record-label">Issue Date:</span>
                            <span class="issue-date-val">{{ $issueDateFormatted }}</span>
                        </div>
                        <div class="record-row">
                            <span class="record-label">Certificate No:</span>
                            <span class="record-val">{{ $certNo }}</span>
                        </div>
                        <div class="record-row">
                            <span class="record-label">Academic Session:</span>
                            <span class="record-val">{{ $sessionName }}</span>
                            &nbsp;|&nbsp;
                            <span class="record-label">Campus Branch:</span>
                            <span class="record-val">{{ $branchName }}</span>
                        </div>
                    </div>
                </td>
                <td style="width: 44%; text-align: right;">
                    <div class="sig-block">
                        <div class="wet-ink-space"></div>
                        <div class="sig-line">
                            <div class="sig-title">PRINCIPAL</div>
                            <div class="sig-sub">MACS School &amp; College</div>
                        </div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
