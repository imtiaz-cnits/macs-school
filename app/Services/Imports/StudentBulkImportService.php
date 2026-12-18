<?php

namespace App\Services\Imports;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\StudentIdGeneratorService;
use App\Services\Website\BangladeshiPhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class StudentBulkImportService
{
    public const MISSING_DOB_FALLBACK_DATE = '2020-01-01';

    /** @var array<string, string> Bangla-to-ASCII digit map */
    private const BANGLA_DIGITS = [
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
        '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
    ];

    /** @var array<string, string> Normalized branch alias map */
    private const BRANCH_ALIASES = [
        'ekdanta'         => 'ekdanto branch',
        'ekdanta branch'  => 'ekdanto branch',
        'ekdanto'         => 'ekdanto branch',
        'ekdanto branch'  => 'ekdanto branch',
        'jalalpur'        => 'jalalpur branch',
        'jalalpur branch' => 'jalalpur branch',
    ];

    /** @var array<string, string> Bangladesh district -> division lookup */
    private const DISTRICT_TO_DIVISION = [
        'pabna' => 'Rajshahi', 'rajshahi' => 'Rajshahi', 'natore' => 'Rajshahi', 'sirajganj' => 'Rajshahi',
        'bogra' => 'Rajshahi', 'bogura' => 'Rajshahi', 'naogaon' => 'Rajshahi', 'joypurhat' => 'Rajshahi',
        'chapainawabganj' => 'Rajshahi', 'nawabganj' => 'Rajshahi',
        'dhaka' => 'Dhaka', 'gazipur' => 'Dhaka', 'narayanganj' => 'Dhaka', 'tangail' => 'Dhaka',
        'manikganj' => 'Dhaka', 'munshiganj' => 'Dhaka', 'narsingdi' => 'Dhaka', 'faridpur' => 'Dhaka',
        'gopalganj' => 'Dhaka', 'madaripur' => 'Dhaka', 'rajbari' => 'Dhaka', 'shariatpur' => 'Dhaka', 'kishoreganj' => 'Dhaka',
        'chattogram' => 'Chattogram', 'chittagong' => 'Chattogram', 'cumilla' => 'Chattogram', 'comilla' => 'Chattogram',
        'feni' => 'Chattogram', 'noakhali' => 'Chattogram', 'lakshmipur' => 'Chattogram', 'chandpur' => 'Chattogram',
        'brahmanbaria' => 'Chattogram', 'cox\'s bazar' => 'Chattogram', 'bandarban' => 'Chattogram', 'rangamati' => 'Chattogram', 'khagrachari' => 'Chattogram',
        'khulna' => 'Khulna', 'jessore' => 'Khulna', 'jashore' => 'Khulna', 'kushtia' => 'Khulna',
        'satkhira' => 'Khulna', 'bagerhat' => 'Khulna', 'chuadanga' => 'Khulna', 'jhenaidah' => 'Khulna', 'magura' => 'Khulna', 'meherpur' => 'Khulna', 'narail' => 'Khulna',
        'barishal' => 'Barishal', 'barisal' => 'Barishal', 'bhola' => 'Barishal', 'jhalokati' => 'Barishal',
        'patuakhali' => 'Barishal', 'pirojpur' => 'Barishal', 'barguna' => 'Barishal',
        'sylhet' => 'Sylhet', 'habiganj' => 'Sylhet', 'moulvibazar' => 'Sylhet', 'sunamganj' => 'Sylhet',
        'rangpur' => 'Rangpur', 'dinajpur' => 'Rangpur', 'gaibandha' => 'Rangpur', 'kurigram' => 'Rangpur',
        'lalmonirhat' => 'Rangpur', 'nilphamari' => 'Rangpur', 'panchagarh' => 'Rangpur', 'thakurgaon' => 'Rangpur',
        'mymensingh' => 'Mymensingh', 'jamalpur' => 'Mymensingh', 'netrokona' => 'Mymensingh', 'sherpur' => 'Mymensingh',
    ];

    public function __construct(
        private readonly SimpleXlsxReader $xlsxReader,
        private readonly BijoyToUnicodeConverter $bijoyConverter,
        private readonly BangladeshiPhoneNormalizer $phoneNormalizer,
        private readonly StudentIdGeneratorService $idGenerator,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    /**
     * Parse, validate, and optionally commit bulk student records from an `.xlsx` spreadsheet.
     *
     * @param  array{
     *     branch?: string|int|null,
     *     session?: string|null,
     *     user_id?: int|null,
     *     commit?: bool,
     *     sheet?: string|null
     * }  $options
     * @return array<string, mixed>
     */
    public function import(string $filePath, array $options = []): array
    {
        $commit = (bool) ($options['commit'] ?? false);
        $branchOverride = isset($options['branch']) && trim((string) $options['branch']) !== ''
            ? trim((string) $options['branch'])
            : null;
        $sessionOverride = isset($options['session']) && trim((string) $options['session']) !== ''
            ? trim((string) $options['session'])
            : null;
        $preferredSheet = isset($options['sheet']) && trim((string) $options['sheet']) !== ''
            ? trim((string) $options['sheet'])
            : 'Students';

        $sheet = $this->xlsxReader->readSheet($filePath, $preferredSheet);
        $actor = $this->resolveActorUser($options['user_id'] ?? null);
        $creatorUserId = $actor ? (int) $actor->id : 1;

        // Preload reference lookup tables once (zero N+1 queries)
        $branches = Branch::query()->get();
        $sessions = SessionYear::query()->get();
        $classes = Classes::query()->get();
        $sections = Section::query()->get();
        $studentShifts = $this->loadStudentShifts();

        $existingIdentities = Student::query()
            ->pluck('student_identity')
            ->mapWithKeys(static fn ($id): array => [strtoupper(trim((string) $id)) => true])
            ->all();

        $overrideBranchModel = $branchOverride !== null ? $this->resolveBranch($branchOverride, $branches) : null;
        if ($branchOverride !== null && $overrideBranchModel === null) {
            throw new RuntimeException("Target branch '{$branchOverride}' was not found in the branches table.");
        }

        $overrideSessionModel = $sessionOverride !== null ? $this->resolveSession($sessionOverride, $sessions) : null;
        if ($sessionOverride !== null && $overrideSessionModel === null) {
            throw new RuntimeException("Target session '{$sessionOverride}' was not found in the session_years table.");
        }

        $preparedRows = [];
        $seenInFile = [];
        $warnings = [];
        $errors = [];
        $classCounts = [];
        $genderCounts = ['Male' => 0, 'Female' => 0];
        $branchUsage = [];
        $sessionUsage = [];

        $stats = [
            'mode'                        => $commit ? 'commit' : 'dry-run',
            'file'                        => basename($filePath),
            'sheet_name'                  => $sheet['sheet_name'],
            'total_excel_rows'            => count($sheet['rows']),
            'valid_rows'                  => 0,
            'ready_to_insert'             => 0,
            'inserted'                    => 0,
            'skipped_blank_rows'          => 0,
            'skipped_empty_identity_rows' => 0,
            'skipped_existing'            => 0,
            'identities_uppercased'       => 0,
            'bengali_fields_total'        => 0,
            'bengali_fields_converted'    => 0,
            'bengali_fields_already_utf8' => 0,
            'bengali_fields_with_artifacts' => 0,
            'mobile_single_valid'         => 0,
            'mobile_dual_split'           => 0,
            'mobile_missing_or_invalid'   => 0,
            'bcn_non_null'                => 0,
            'bcn_float_truncated_00'      => 0,
            'bcn_non_17_digits'           => 0,
            'dob_missing_fallbacks'       => 0,
            'dob_outliers'                => 0,
            'admission_date_invalid'      => 0,
            'admission_date_outliers'     => 0,
            'sms_active'                  => 0,
            'sms_inactive'                => 0,
            'audit_log_recorded'          => false,
        ];

        $convertedBengaliPreviewCheck = [
            'clean_count'    => 0,
            'artifact_rows'  => [],
        ];

        foreach ($sheet['rows'] as $rowEntry) {
            $excelRow = (int) $rowEntry['excel_row'];
            $v = $rowEntry['values'];

            if ($this->isCompletelyEmptyRow($v)) {
                $stats['skipped_blank_rows']++;
                continue;
            }

            $rawIdentity = trim((string) ($v['Student ID'] ?? ''));
            $rawClass = trim((string) ($v['Class'] ?? ''));
            $rawRoll = $this->normalizeRoll((string) ($v['Roll'] ?? ''));

            if ($rawIdentity === '') {
                $stats['skipped_empty_identity_rows']++;
                $warnings[] = [
                    'excel_row'        => $excelRow,
                    'code'             => 'SKIPPED_EMPTY_STUDENT_ID',
                    'class'            => $rawClass !== '' ? $rawClass : '-',
                    'roll'             => $rawRoll !== '' ? $rawRoll : '-',
                    'student_identity' => '-',
                    'detail'           => 'Skipped non-blank row with empty Student ID.',
                ];
                continue;
            }

            $studentIdentity = strtoupper($rawIdentity);
            if ($studentIdentity !== $rawIdentity) {
                $stats['identities_uppercased']++;
            }

            if (isset($seenInFile[$studentIdentity])) {
                $errors[] = "Excel Row {$excelRow}: Duplicate Student ID '{$studentIdentity}' within spreadsheet (first seen at Row {$seenInFile[$studentIdentity]}).";
                continue;
            }
            $seenInFile[$studentIdentity] = $excelRow;

            // Resolve branch, session, class, section, shift
            $branch = $overrideBranchModel ?? $this->resolveBranch((string) ($v['Branch'] ?? ''), $branches);
            if ($branch === null) {
                $errors[] = "Excel Row {$excelRow} ({$studentIdentity}): Unrecognized branch '" . trim((string) ($v['Branch'] ?? '')) . "'.";
                continue;
            }

            $session = $overrideSessionModel ?? $this->resolveSession((string) ($v['Session'] ?? ''), $sessions);
            if ($session === null) {
                $errors[] = "Excel Row {$excelRow} ({$studentIdentity}): Unrecognized session '" . trim((string) ($v['Session'] ?? '')) . "'.";
                continue;
            }

            $schoolClass = $this->resolveClass($rawClass, $classes);
            if ($schoolClass === null) {
                $errors[] = "Excel Row {$excelRow} ({$studentIdentity}): Unrecognized class '{$rawClass}'.";
                continue;
            }

            $section = $this->resolveSection((string) ($v['Section'] ?? ''), $sections);
            if ($section === null) {
                $errors[] = "Excel Row {$excelRow} ({$studentIdentity}): Unrecognized section '" . trim((string) ($v['Section'] ?? '')) . "'.";
                continue;
            }

            $shift = $this->resolveStudentShift((string) ($v['Shift'] ?? ''), $studentShifts);
            if ($shift === null) {
                $errors[] = "Excel Row {$excelRow} ({$studentIdentity}): Unrecognized student shift '" . trim((string) ($v['Shift'] ?? '')) . "'.";
                continue;
            }

            // Validate Student ID structure & branch range membership
            if (strlen($studentIdentity) === 11 && ctype_digit(substr($studentIdentity, 2, 2))) {
                $idMonth = (int) substr($studentIdentity, 2, 2);
                if ($idMonth < 1 || $idMonth > 12) {
                    $warnings[] = [
                        'excel_row'        => $excelRow,
                        'code'             => 'IDENTITY_INVALID_MONTH',
                        'class'            => $schoolClass->class_name,
                        'roll'             => $rawRoll,
                        'student_identity' => $studentIdentity,
                        'detail'           => "Student ID month segment '{$idMonth}' is outside 01–12; kept verbatim per Option 2A.",
                    ];
                }
            }

            if ($branch->student_id_start !== null) {
                $rangeStart = (int) $branch->student_id_start;
                $rangeEnd = $branch->student_id_end !== null ? (int) $branch->student_id_end : StudentIdGeneratorService::MAX_SERIAL;
                if ($this->idGenerator->extractSerialIfInRange($studentIdentity, $rangeStart, $rangeEnd) === null) {
                    $warnings[] = [
                        'excel_row'        => $excelRow,
                        'code'             => 'IDENTITY_OUTSIDE_BRANCH_RANGE',
                        'class'            => $schoolClass->class_name,
                        'roll'             => $rawRoll,
                        'student_identity' => $studentIdentity,
                        'detail'           => "Student ID serial is outside configured {$branch->branch_name} range ({$rangeStart}–{$rangeEnd}).",
                    ];
                }
            }

            // Names (English + Bijoy -> Unicode Bengali)
            $studentName = $this->cleanText((string) ($v['Student Name'] ?? ''));
            $fatherName = $this->cleanText((string) ($v['Father Name'] ?? ''));
            $motherName = $this->cleanText((string) ($v['Mother Name'] ?? ''));

            if ($studentName === '' || $fatherName === '' || $motherName === '') {
                $errors[] = "Excel Row {$excelRow} ({$studentIdentity}): Missing required Student/Father/Mother English name.";
                continue;
            }

            $bnMap = [
                'name_in_bangla' => (string) ($v['Name (Bengali)'] ?? ''),
                'father_name_bn' => (string) ($v['Father Name (Bengali)'] ?? ''),
                'mother_name_bn' => (string) ($v['Mother Name (Bengali)'] ?? ''),
            ];
            $convertedBn = [];
            foreach ($bnMap as $colKey => $rawBn) {
                $trimmedBn = trim($rawBn);
                if ($trimmedBn === '') {
                    $convertedBn[$colKey] = null;
                    continue;
                }

                $stats['bengali_fields_total']++;
                $wasUnicode = $this->bijoyConverter->isUnicodeBengali($trimmedBn);
                $utf8Bn = $this->bijoyConverter->convert($trimmedBn);
                $convertedBn[$colKey] = $utf8Bn;

                if ($wasUnicode) {
                    $stats['bengali_fields_already_utf8']++;
                } else {
                    $stats['bengali_fields_converted']++;
                }

                if ($this->bijoyConverter->hasLeftoverBijoyArtifacts($utf8Bn)) {
                    $stats['bengali_fields_with_artifacts']++;
                    $convertedBengaliPreviewCheck['artifact_rows'][] = [
                        'excel_row'        => $excelRow,
                        'column'           => $colKey,
                        'student_identity' => $studentIdentity,
                    ];
                    $warnings[] = [
                        'excel_row'        => $excelRow,
                        'code'             => 'BENGALI_LEFTOVER_ARTIFACT',
                        'class'            => $schoolClass->class_name,
                        'roll'             => $rawRoll,
                        'student_identity' => $studentIdentity,
                        'detail'           => "Unmapped character detected in {$colKey} after Bijoy conversion.",
                    ];
                } else {
                    $convertedBengaliPreviewCheck['clean_count']++;
                }
            }

            // Gender & gender-matched lightweight placeholder photo (Option 3A)
            $gender = $this->normalizeGender((string) ($v['Gender'] ?? ''));
            $photo = $gender === 'Female' ? 'img/girl_thumb.png' : 'img/boy_thumb.png';

            // Date of Birth (`dob` is NOT NULL in DB)
            $dobParsed = $this->parseDateValue($v['Date of Birth'] ?? null);
            if ($dobParsed['was_empty']) {
                $dob = self::MISSING_DOB_FALLBACK_DATE;
                $stats['dob_missing_fallbacks']++;
                $warnings[] = [
                    'excel_row'        => $excelRow,
                    'code'             => 'MISSING_DOB_FALLBACK',
                    'class'            => $schoolClass->class_name,
                    'roll'             => $rawRoll,
                    'student_identity' => $studentIdentity,
                    'detail'           => 'Date of Birth missing; assigned temporary fallback ' . self::MISSING_DOB_FALLBACK_DATE . ' (requires office update).',
                ];
            } elseif (!$dobParsed['valid'] || $dobParsed['date'] === null) {
                $dob = self::MISSING_DOB_FALLBACK_DATE;
                $stats['dob_missing_fallbacks']++;
                $warnings[] = [
                    'excel_row'        => $excelRow,
                    'code'             => 'INVALID_DOB_FALLBACK',
                    'class'            => $schoolClass->class_name,
                    'roll'             => $rawRoll,
                    'student_identity' => $studentIdentity,
                    'detail'           => 'Unparseable Date of Birth; assigned temporary fallback ' . self::MISSING_DOB_FALLBACK_DATE . '.',
                ];
            } else {
                $dob = $dobParsed['date'];
                $dobYear = (int) substr($dob, 0, 4);
                if ($dobYear < 2005 || $dobYear > 2025) {
                    $stats['dob_outliers']++;
                    $warnings[] = [
                        'excel_row'        => $excelRow,
                        'code'             => 'DOB_OUTLIER',
                        'class'            => $schoolClass->class_name,
                        'roll'             => $rawRoll,
                        'student_identity' => $studentIdentity,
                        'detail'           => "Date of Birth '{$dob}' has outlier year ({$dobYear}); imported verbatim for office verification.",
                    ];
                }
            }

            // Admission Date (`admission_date` is nullable in DB)
            $admParsed = $this->parseDateValue($v['Admission Date'] ?? null);
            $admissionDate = null;
            if (!$admParsed['was_empty']) {
                if (!$admParsed['valid'] || $admParsed['date'] === null) {
                    $admissionDate = null;
                    $stats['admission_date_invalid']++;
                    $warnings[] = [
                        'excel_row'        => $excelRow,
                        'code'             => 'INVALID_ADMISSION_DATE',
                        'class'            => $schoolClass->class_name,
                        'roll'             => $rawRoll,
                        'student_identity' => $studentIdentity,
                        'detail'           => "Unparseable Admission Date '" . trim((string) ($v['Admission Date'] ?? '')) . "'; stored as NULL (requires office correction).",
                    ];
                } else {
                    $admissionDate = $admParsed['date'];
                    $admYear = (int) substr($admissionDate, 0, 4);
                    if ($admYear < 2018 || $admYear > 2026) {
                        $stats['admission_date_outliers']++;
                        $warnings[] = [
                            'excel_row'        => $excelRow,
                            'code'             => 'ADMISSION_DATE_OUTLIER',
                            'class'            => $schoolClass->class_name,
                            'roll'             => $rawRoll,
                            'student_identity' => $studentIdentity,
                            'detail'           => "Admission Date '{$admissionDate}' has outlier year ({$admYear}); imported verbatim for office verification.",
                        ];
                    }
                }
            }

            // Birth Certificate No
            $bcn = $this->cleanBirthCertificate($v['Birth Certificate No'] ?? null);
            if ($bcn !== null) {
                $stats['bcn_non_null']++;
                if (strlen($bcn) >= 15 && str_ends_with($bcn, '00')) {
                    $stats['bcn_float_truncated_00']++;
                }
                if (!ctype_digit($bcn) || strlen($bcn) !== 17) {
                    $stats['bcn_non_17_digits']++;
                }
            }

            // Guardian / Father / Mother Mobiles & SMS Status (Option 3A)
            $mobileParsed = $this->parseGuardianMobile($v['Guardian Mobile'] ?? null);
            if ($mobileParsed['kind'] === 'dual') {
                $stats['mobile_dual_split']++;
                $stats['sms_active']++;
            } elseif ($mobileParsed['kind'] === 'single') {
                $stats['mobile_single_valid']++;
                $stats['sms_active']++;
            } else {
                $stats['mobile_missing_or_invalid']++;
                $stats['sms_inactive']++;
                $warnings[] = [
                    'excel_row'        => $excelRow,
                    'code'             => 'MISSING_OR_INVALID_MOBILE',
                    'class'            => $schoolClass->class_name,
                    'roll'             => $rawRoll,
                    'student_identity' => $studentIdentity,
                    'detail'           => "Missing/invalid mobile; stored as 'N/A' with sms_status='Inactive'.",
                ];
            }

            // Structured Address Parsing
            $addr = $this->parseStructuredAddress($v['Present Village/Area'] ?? null);

            $stats['valid_rows']++;
            $classCounts[$schoolClass->class_name] = ($classCounts[$schoolClass->class_name] ?? 0) + 1;
            $genderCounts[$gender] = ($genderCounts[$gender] ?? 0) + 1;
            $branchUsage[$branch->branch_name] = ($branchUsage[$branch->branch_name] ?? 0) + 1;
            $sessionUsage[$session->session_name] = ($sessionUsage[$session->session_name] ?? 0) + 1;

            if (isset($existingIdentities[$studentIdentity])) {
                $stats['skipped_existing']++;
                continue;
            }

            $stats['ready_to_insert']++;

            $preparedRows[] = [
                'student_identity'      => $studentIdentity,
                'card_number'           => null,
                'admission_number'      => null,
                'roll_number'           => $rawRoll !== '' ? $rawRoll : '0',
                'admission_date'        => $admissionDate,
                'student_name'          => $studentName,
                'name_in_bangla'        => $convertedBn['name_in_bangla'],
                'birth_certificate'     => $bcn,
                'blood_group'           => null,
                'religion'              => null,
                'photo'                 => $photo,
                'document_file'         => null,
                'dob'                   => $dob,
                'gender'                => $gender,
                'email'                 => null,
                'father_name'           => $fatherName,
                'father_name_bn'        => $convertedBn['father_name_bn'],
                'father_nid'            => null,
                'father_mobile'         => $mobileParsed['father_mobile'],
                'father_occupation'     => null,
                'mother_name'           => $motherName,
                'mother_name_bn'        => $convertedBn['mother_name_bn'],
                'mother_nid'            => null,
                'mother_mobile'         => $mobileParsed['mother_mobile'],
                'mother_occupation'     => null,
                'present_village'       => $addr['village'],
                'present_post_office'   => $addr['post_office'],
                'present_district'      => $addr['district'],
                'present_post_code'     => null,
                'present_division'      => $addr['division'],
                'permanent_village'     => $addr['village'],
                'permanent_post_office' => $addr['post_office'],
                'permanent_district'    => $addr['district'],
                'permanent_post_code'   => null,
                'permanent_division'    => $addr['division'],
                'guardian_name'         => $fatherName,
                'guardian_occupation'   => null,
                'guardian_mobile'       => $mobileParsed['guardian_mobile'],
                'sms_status'            => $mobileParsed['sms_status'],
                'status'                => 'Active',
                'branch_id'             => (int) $branch->id,
                'class_id'              => (int) $schoolClass->id,
                'section_id'            => (int) $section->id,
                'shift_id'              => (int) $shift->id,
                'session_year_id'       => (int) $session->id,
                'user_id'               => $creatorUserId,
            ];
        }

        // Execute atomic transactional commit only when explicitly requested and zero blocking errors exist
        if ($commit && empty($errors) && !empty($preparedRows)) {
            $insertedCount = 0;

            DB::transaction(function () use ($preparedRows, &$insertedCount): void {
                Student::withoutActivityLogging(function () use ($preparedRows, &$insertedCount): void {
                    foreach ($preparedRows as $attributes) {
                        // Double-check existence inside transaction for strict concurrency idempotency
                        $alreadyExists = Student::query()
                            ->whereRaw('UPPER(TRIM(student_identity)) = ?', [$attributes['student_identity']])
                            ->exists();

                        if ($alreadyExists) {
                            continue;
                        }

                        Student::create($attributes);
                        $insertedCount++;
                    }
                });
            });

            $stats['inserted'] = $insertedCount;

            if ($insertedCount > 0) {
                $targetBranchSubject = $overrideBranchModel
                    ?? ($branches->firstWhere('branch_name', array_key_first($branchUsage)) ?: null);
                $branchLabel = $targetBranchSubject?->branch_name ?? implode(', ', array_keys($branchUsage));
                $sessionLabel = implode(', ', array_keys($sessionUsage));

                $this->activityLogger->logAction(
                    'students.bulk_imported',
                    'Students',
                    "Bulk imported {$insertedCount} students into {$branchLabel} (Session {$sessionLabel}) from {$stats['file']}",
                    $targetBranchSubject,
                    null,
                    [
                        'source_file'      => $stats['file'],
                        'branch'           => $branchLabel,
                        'session'          => $sessionLabel,
                        'inserted'         => $insertedCount,
                        'skipped_existing' => $stats['skipped_existing'],
                        'class_breakdown'  => $classCounts,
                    ],
                    ['students'],
                    $actor
                );
                $stats['audit_log_recorded'] = true;
            }
        }

        return [
            'stats'          => $stats,
            'class_counts'   => $classCounts,
            'gender_counts'  => $genderCounts,
            'branch_usage'   => $branchUsage,
            'session_usage'  => $sessionUsage,
            'bengali_audit'  => $convertedBengaliPreviewCheck,
            'warnings'       => $warnings,
            'errors'         => $errors,
        ];
    }

    /**
     * @param  array<string, ?string>  $values
     */
    private function isCompletelyEmptyRow(array $values): bool
    {
        foreach ($values as $val) {
            if ($val !== null && trim($val) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeRoll(string $raw): string
    {
        $ascii = strtr(trim($raw), self::BANGLA_DIGITS);
        if (preg_match('/^(\d+)\.0+$/', $ascii, $m) === 1) {
            return $m[1];
        }

        return $ascii;
    }

    private function cleanText(string $raw): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $raw));
    }

    private function normalizeGender(string $raw): string
    {
        $lower = strtolower(trim($raw));
        if ($lower === 'female' || $lower === 'f') {
            return 'Female';
        }

        return 'Male';
    }

    /**
     * Strictly parse Excel dates and common date strings (rejecting impossible calendar dates like `23/22/25`).
     *
     * @return array{date: ?string, valid: bool, was_empty: bool}
     */
    private function parseDateValue(?string $raw): array
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '' || strtolower($trimmed) === 'nan' || strtolower($trimmed) === 'null') {
            return ['date' => null, 'valid' => false, 'was_empty' => true];
        }

        // Pure numeric Excel serial date (when style detection didn't already convert it)
        if (preg_match('/^\d+(\.\d+)?$/', $trimmed) === 1) {
            $serialDate = SimpleXlsxReader::excelSerialToDate($trimmed);
            if ($serialDate !== null) {
                return ['date' => $serialDate, 'valid' => true, 'was_empty' => false];
            }
        }

        // ISO `YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS`
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:\s+\d{2}:\d{2}:\d{2})?$/', $trimmed, $m) === 1) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return ['date' => sprintf('%04d-%02d-%02d', $y, $mo, $d), 'valid' => true, 'was_empty' => false];
            }

            return ['date' => null, 'valid' => false, 'was_empty' => false];
        }

        // Slash/hyphen `DD/MM/YYYY` or `DD/MM/YY` (strict calendar validation!)
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $trimmed, $m) === 1) {
            $p1 = (int) $m[1];
            $p2 = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += ($y <= 35 ? 2000 : 1900);
            }

            if (checkdate($p2, $p1, $y)) {
                return ['date' => sprintf('%04d-%02d-%02d', $y, $p2, $p1), 'valid' => true, 'was_empty' => false];
            }
            if (checkdate($p1, $p2, $y)) {
                return ['date' => sprintf('%04d-%02d-%02d', $y, $p1, $p2), 'valid' => true, 'was_empty' => false];
            }

            return ['date' => null, 'valid' => false, 'was_empty' => false];
        }

        return ['date' => null, 'valid' => false, 'was_empty' => false];
    }

    private function cleanBirthCertificate(?string $raw): ?string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '' || strtolower($trimmed) === 'nan' || strtolower($trimmed) === 'null') {
            return null;
        }

        $normalized = SimpleXlsxReader::normalizeNumericXmlValue($trimmed);
        $normalized = strtr($normalized, self::BANGLA_DIGITS);
        $clean = trim((string) preg_replace('/\s+/', '', $normalized));

        return $clean !== '' ? $clean : null;
    }

    /**
     * Parse single or dual guardian mobile numbers into NOT NULL student mobile fields.
     *
     * @return array{kind: string, guardian_mobile: string, father_mobile: string, mother_mobile: string, sms_status: string}
     */
    private function parseGuardianMobile(?string $raw): array
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '' || strtolower($trimmed) === 'nan' || strtolower($trimmed) === 'null') {
            return [
                'kind'            => 'missing',
                'guardian_mobile' => 'N/A',
                'father_mobile'   => 'N/A',
                'mother_mobile'   => 'N/A',
                'sms_status'      => 'Inactive',
            ];
        }

        $parts = preg_split('/[\/,;|]+/', $trimmed) ?: [];
        $validNumbers = [];

        foreach ($parts as $part) {
            $candidate = trim($part);
            if ($candidate === '' || str_contains($candidate, '?')) {
                continue;
            }
            $normalized = $this->phoneNormalizer->normalize($candidate);
            if ($normalized !== null && !in_array($normalized, $validNumbers, true)) {
                $validNumbers[] = $normalized;
            }
        }

        if (count($validNumbers) >= 2) {
            return [
                'kind'            => 'dual',
                'guardian_mobile' => $validNumbers[0],
                'father_mobile'   => $validNumbers[0],
                'mother_mobile'   => $validNumbers[1],
                'sms_status'      => 'Active',
            ];
        }

        if (count($validNumbers) === 1) {
            return [
                'kind'            => 'single',
                'guardian_mobile' => $validNumbers[0],
                'father_mobile'   => $validNumbers[0],
                'mother_mobile'   => $validNumbers[0],
                'sms_status'      => 'Active',
            ];
        }

        return [
            'kind'            => 'missing',
            'guardian_mobile' => 'N/A',
            'father_mobile'   => 'N/A',
            'mother_mobile'   => 'N/A',
            'sms_status'      => 'Inactive',
        ];
    }

    /**
     * Parse structured `Village: ..., Post Office: ..., Upazila: ..., District: ...` address strings.
     *
     * @return array{village: string, post_office: string, district: string, division: string}
     */
    private function parseStructuredAddress(?string $raw): array
    {
        $text = $this->cleanText((string) ($raw ?? ''));
        if ($text === '') {
            return [
                'village'     => 'N/A',
                'post_office' => 'N/A',
                'district'    => 'Pabna',
                'division'    => 'Rajshahi',
            ];
        }

        $village = $this->extractAddressSegment($text, 'Village');
        $postOffice = $this->extractAddressSegment($text, 'Post\s*Office');
        $upazila = $this->extractAddressSegment($text, 'Upazila');
        $district = $this->extractAddressSegment($text, 'District');

        if ($village !== null) {
            $combinedVillage = $upazila !== null ? "{$village}, {$upazila}" : $village;
        } else {
            $combinedVillage = $text;
        }

        $resolvedDistrict = $district ?? 'Pabna';
        $resolvedDivision = self::DISTRICT_TO_DIVISION[strtolower($resolvedDistrict)] ?? 'Rajshahi';

        return [
            'village'     => mb_substr($combinedVillage, 0, 255),
            'post_office' => mb_substr($postOffice ?? 'N/A', 0, 255),
            'district'    => mb_substr($resolvedDistrict, 0, 255),
            'division'    => $resolvedDivision,
        ];
    }

    private function extractAddressSegment(string $text, string $labelPattern): ?string
    {
        $pattern = '/\b' . $labelPattern . '\s*:\s*([^,]+)(?:,|$)/i';
        if (preg_match($pattern, $text, $m) === 1) {
            $value = trim($m[1]);
            return $value !== '' ? $value : null;
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Branch>  $branches
     */
    private function resolveBranch(string $raw, $branches): ?Branch
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            $byId = $branches->firstWhere('id', (int) $trimmed);
            if ($byId !== null) {
                return $byId;
            }
        }

        $lower = strtolower($trimmed);
        $canonical = self::BRANCH_ALIASES[$lower] ?? $lower;

        foreach ($branches as $branch) {
            $dbLower = strtolower(trim((string) $branch->branch_name));
            if ($dbLower === $lower || $dbLower === $canonical) {
                return $branch;
            }
        }

        foreach ($branches as $branch) {
            $dbLower = strtolower(trim((string) $branch->branch_name));
            if (str_contains($dbLower, $lower) || str_contains($dbLower, str_replace(' branch', '', $canonical))) {
                return $branch;
            }
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SessionYear>  $sessions
     */
    private function resolveSession(string $raw, $sessions): ?SessionYear
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        foreach ($sessions as $session) {
            if (strcasecmp(trim((string) $session->session_name), $trimmed) === 0) {
                return $session;
            }
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Classes>  $classes
     */
    private function resolveClass(string $raw, $classes): ?Classes
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        foreach ($classes as $class) {
            if (strcasecmp(trim((string) $class->class_name), $trimmed) === 0) {
                return $class;
            }
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Section>  $sections
     */
    private function resolveSection(string $raw, $sections): ?Section
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        foreach ($sections as $section) {
            $name = trim((string) $section->section_name);
            if (strcasecmp($name, $trimmed) === 0 || strcasecmp($name, 'Section ' . $trimmed) === 0) {
                return $section;
            }
        }

        return null;
    }

    /**
     * Load only student shifts (strictly excluding staff shifts).
     *
     * @return \Illuminate\Support\Collection<int, Shift>
     */
    private function loadStudentShifts()
    {
        $query = Shift::query();
        if (Schema::hasColumn('shifts', 'type')) {
            $query->where('type', 'student');
        }

        return $query->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Shift>  $studentShifts
     */
    private function resolveStudentShift(string $raw, $studentShifts): ?Shift
    {
        $lower = strtolower(trim($raw));
        if ($lower === '') {
            return null;
        }

        foreach ($studentShifts as $shift) {
            $nameLower = strtolower(trim((string) $shift->shift_name));
            if (str_contains($nameLower, 'staff')) {
                continue;
            }
            if ($nameLower === $lower || $nameLower === ($lower . ' student') || str_starts_with($nameLower, $lower)) {
                return $shift;
            }
        }

        return null;
    }

    private function resolveActorUser(?int $userId): ?User
    {
        if ($userId !== null && $userId > 0) {
            $found = User::query()->find($userId);
            if ($found !== null) {
                return $found;
            }
        }

        return User::query()->orderBy('id')->first();
    }
}
