<?php

namespace App\Services\Website;

use App\Models\Classes;
use App\Models\Exam;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\Website\WebPublishedResult;
use App\Services\Results\AcademicProgressReportService;
use Illuminate\Support\Collection;

class PublicResultSearchService
{
    public function __construct(
        private readonly AcademicProgressReportService $reportService,
    ) {
    }

    /**
     * Return cascading Session Year -> Published Exam/Term -> Published Class -> Sections
     * strictly derived from `web_published_results` (`is_published = true`).
     *
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    public function getPublishedFilters(): array
    {
        $publishedRows = WebPublishedResult::query()
            ->where('is_published', true)
            ->with(['exam.sessionYear:id,session_name'])
            ->get(['id', 'exam_id', 'class_id', 'published_at']);

        if ($publishedRows->isEmpty()) {
            return $this->emptyFilterResponse();
        }

        $orderedClasses = Classes::query()->get(['id', 'class_name']);
        $classOrderMap = [];
        $classNameMap = [];
        foreach ($orderedClasses->values() as $idx => $cls) {
            $classOrderMap[(int) $cls->id] = $idx;
            $classNameMap[(int) $cls->id] = (string) $cls->class_name;
        }

        $examIds = $publishedRows->pluck('exam_id')->map(static fn ($v): int => (int) $v)->unique()->values()->all();
        $classIds = $publishedRows->pluck('class_id')->map(static fn ($v): int => (int) $v)->unique()->values()->all();
        $includeInactive = (bool) config('website.public_results.include_inactive_students', true);

        // Fetch distinct (exam_id, class_id, section_id) combinations that actually have marks
        $markCombosQuery = Mark::query()
            ->select('marks.exam_id', 'marks.class_id', 'marks.section_id')
            ->join('exams', 'exams.id', '=', 'marks.exam_id')
            ->join('subjects', 'subjects.id', '=', 'marks.subject_id')
            ->join('students', 'students.id', '=', 'marks.student_id')
            ->whereColumn('marks.session_year_id', 'exams.session_year_id')
            ->whereIn('marks.exam_id', $examIds)
            ->whereIn('marks.class_id', $classIds)
            ->distinct();

        if (!$includeInactive) {
            $markCombosQuery->where('students.status', 'Active');
        }

        $markCombos = $markCombosQuery->get();

        if ($markCombos->isEmpty()) {
            return $this->emptyFilterResponse();
        }

        $hasMarksLookup = [];
        $sectionIdsByExamClass = [];
        $allSectionIds = [];

        foreach ($markCombos as $combo) {
            $eId = (int) $combo->exam_id;
            $cId = (int) $combo->class_id;
            $pairKey = "{$eId}:{$cId}";
            $hasMarksLookup[$pairKey] = true;

            if ($combo->section_id !== null) {
                $sId = (int) $combo->section_id;
                $sectionIdsByExamClass[$pairKey][$sId] = $sId;
                $allSectionIds[$sId] = $sId;
            }
        }

        $sectionsMap = empty($allSectionIds)
            ? collect()
            : Section::query()
                ->whereIn('id', array_values($allSectionIds))
                ->orderBy('section_name')
                ->orderBy('id')
                ->get(['id', 'section_name'])
                ->keyBy('id');

        // Group published classes by session -> exam
        $sessionBuckets = [];
        $publishedClassCount = 0;

        foreach ($publishedRows as $pub) {
            $exam = $pub->exam;
            if (!$exam instanceof Exam || !$exam->sessionYear instanceof SessionYear) {
                continue;
            }

            $eId = (int) $exam->id;
            $cId = (int) $pub->class_id;
            $pairKey = "{$eId}:{$cId}";

            if (!isset($hasMarksLookup[$pairKey]) || !isset($classNameMap[$cId])) {
                continue;
            }

            $sy = $exam->sessionYear;
            $syId = (int) $sy->id;

            if (!isset($sessionBuckets[$syId])) {
                $sessionBuckets[$syId] = [
                    'id'    => $syId,
                    'name'  => (string) $sy->session_name,
                    'exams' => [],
                ];
            }

            if (!isset($sessionBuckets[$syId]['exams'][$eId])) {
                $startDate = $exam->start_date instanceof \DateTimeInterface
                    ? $exam->start_date->format('Y-m-d')
                    : (is_string($exam->start_date) && trim($exam->start_date) !== ''
                        ? substr(trim($exam->start_date), 0, 10)
                        : null);

                $sessionBuckets[$syId]['exams'][$eId] = [
                    'id'          => $eId,
                    'name'        => (string) $exam->name,
                    'startDate'   => $startDate,
                    'publishedAt' => $pub->published_at?->toIso8601String(),
                    'classes'     => [],
                ];
            } else {
                // Keep the latest publishedAt timestamp across classes in the exam
                $existingPub = $sessionBuckets[$syId]['exams'][$eId]['publishedAt'];
                $candidatePub = $pub->published_at?->toIso8601String();
                if ($candidatePub !== null && ($existingPub === null || $candidatePub > $existingPub)) {
                    $sessionBuckets[$syId]['exams'][$eId]['publishedAt'] = $candidatePub;
                }
            }

            $rawSecIds = array_values($sectionIdsByExamClass[$pairKey] ?? []);
            $sectionsPayload = [];
            foreach ($sectionsMap as $sec) {
                if (in_array((int) $sec->id, $rawSecIds, true)) {
                    $sectionsPayload[] = [
                        'id'   => (int) $sec->id,
                        'name' => (string) $sec->section_name,
                    ];
                }
            }

            $sessionBuckets[$syId]['exams'][$eId]['classes'][] = [
                'id'       => $cId,
                'name'     => $classNameMap[$cId],
                'sections' => $sectionsPayload,
                '_order'   => $classOrderMap[$cId] ?? 999,
            ];
            $publishedClassCount++;
        }

        // Sort sessions descending (latest session first), exams descending (latest term first), classes Play->Ten
        usort($sessionBuckets, static function (array $a, array $b): int {
            $cmp = strcmp($b['name'], $a['name']);

            return $cmp !== 0 ? $cmp : ($b['id'] <=> $a['id']);
        });

        $sessions = [];
        $publishedExamCount = 0;

        foreach ($sessionBuckets as $bucket) {
            $examsList = array_values($bucket['exams']);
            usort($examsList, static function (array $a, array $b): int {
                $dateA = $a['startDate'] ?? '';
                $dateB = $b['startDate'] ?? '';
                $cmp = strcmp($dateB, $dateA);

                return $cmp !== 0 ? $cmp : ($b['id'] <=> $a['id']);
            });

            $cleanExams = [];
            foreach ($examsList as $ex) {
                if (empty($ex['classes'])) {
                    continue;
                }

                usort($ex['classes'], static function (array $a, array $b): int {
                    $cmp = $a['_order'] <=> $b['_order'];

                    return $cmp !== 0 ? $cmp : ($a['id'] <=> $b['id']);
                });

                $ex['classes'] = array_map(static fn (array $c): array => [
                    'id'       => $c['id'],
                    'name'     => $c['name'],
                    'sections' => $c['sections'],
                ], $ex['classes']);

                $cleanExams[] = $ex;
                $publishedExamCount++;
            }

            if (!empty($cleanExams)) {
                $sessions[] = [
                    'id'    => $bucket['id'],
                    'name'  => $bucket['name'],
                    'exams' => $cleanExams,
                ];
            }
        }

        $defaultSessionId = $sessions[0]['id'] ?? null;
        $defaultExamId = $sessions[0]['exams'][0]['id'] ?? null;

        return [
            'data' => [
                'sessions'         => $sessions,
                'defaultSessionId' => $defaultSessionId,
                'defaultExamId'    => $defaultExamId,
            ],
            'meta' => [
                'generatedAt'         => now()->toIso8601String(),
                'publishedExamCount'  => $publishedExamCount,
                'publishedClassCount' => $publishedClassCount,
            ],
        ];
    }

    /**
     * Strictly resolve a single student's published exam result and render the official
     * Academic Progress Report PDF binary (identical to ERP `/results/generate`).
     *
     * @return array{ok: true, pdf: string, filename: string, studentIdentity: string}|array{ok: false, status: int, code: string, error: string}
     */
    public function resolveAndGeneratePdf(
        int $sessionYearId,
        int $examId,
        int $classId,
        ?int $sectionId,
        string $rawIdentifier
    ): array {
        $identifier = $this->normalizeIdentifier($rawIdentifier);
        if ($identifier === '' || preg_match('/^[A-Z0-9-]{1,32}$/', $identifier) !== 1) {
            return $this->notFoundResponse();
        }

        $exam = Exam::with('sessionYear:id,session_name')->find($examId);
        if (
            !$exam instanceof Exam
            || (int) $exam->session_year_id !== $sessionYearId
            || !$exam->sessionYear instanceof SessionYear
        ) {
            return $this->notFoundResponse();
        }

        // Strict fail-closed publication gate
        $publishedRecord = WebPublishedResult::query()
            ->where('exam_id', $examId)
            ->where('class_id', $classId)
            ->where('is_published', true)
            ->first(['id', 'published_at']);

        if (!$publishedRecord instanceof WebPublishedResult) {
            return $this->notFoundResponse();
        }

        // Pull distinct marked (student_id, section_id) pairs for this exact published (exam, class, session)
        $markedRows = Mark::query()
            ->select('marks.student_id', 'marks.section_id')
            ->join('subjects', 'subjects.id', '=', 'marks.subject_id')
            ->where('marks.exam_id', $examId)
            ->where('marks.class_id', $classId)
            ->where('marks.session_year_id', $sessionYearId)
            ->distinct()
            ->get();

        if ($markedRows->isEmpty()) {
            return $this->notFoundResponse();
        }

        $markedSectionByStudent = [];
        foreach ($markedRows as $row) {
            $sid = (int) $row->student_id;
            if (!array_key_exists($sid, $markedSectionByStudent) || $markedSectionByStudent[$sid] === null) {
                $markedSectionByStudent[$sid] = $row->section_id !== null ? (int) $row->section_id : null;
            }
        }

        $studentIds = array_keys($markedSectionByStudent);
        $includeInactive = (bool) config('website.public_results.include_inactive_students', true);

        $studentsQuery = Student::query()
            ->with(['schoolClass', 'branch', 'section', 'shift', 'sessionYear'])
            ->whereIn('id', $studentIds);

        if (!$includeInactive) {
            $studentsQuery->where('status', 'Active');
        }

        /** @var Collection<int, Student> $candidates */
        $candidates = $studentsQuery->get();
        if ($candidates->isEmpty()) {
            return $this->notFoundResponse();
        }

        // Historical roll records for post-promotion sessions (when present)
        $historiesByStudent = StudentAcademicHistory::query()
            ->whereIn('student_id', $candidates->pluck('id')->all())
            ->where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(static fn (Collection $group): ?StudentAcademicHistory => $group->first());

        // Pass 1: Exact Student ID (`student_identity` — globally unique across school)
        $matched = $candidates->filter(
            static fn (Student $s): bool => strtoupper(trim((string) $s->student_identity)) === $identifier
        )->values();

        // Pass 2: Roll number lookup (if Pass 1 found 0 and input is numeric)
        if ($matched->isEmpty() && preg_match('/^[0-9]{1,8}$/', $identifier) === 1) {
            $targetRollCanonical = $this->canonicalizeNumericRoll($identifier);

            $rollPool = $candidates;
            if ($sectionId !== null) {
                $rollPool = $rollPool->filter(
                    static fn (Student $s): bool => (int) ($markedSectionByStudent[$s->id] ?? $s->section_id ?? 0) === $sectionId
                );
            }

            $matched = $rollPool->filter(function (Student $s) use ($historiesByStudent, $identifier, $targetRollCanonical): bool {
                $effectiveRoll = $this->resolveEffectiveRoll($s, $historiesByStudent->get($s->id));
                if ($effectiveRoll === '') {
                    return false;
                }

                if ($effectiveRoll === $identifier) {
                    return true;
                }

                if (preg_match('/^[0-9]+$/', $effectiveRoll) === 1) {
                    return $this->canonicalizeNumericRoll($effectiveRoll) === $targetRollCanonical;
                }

                return false;
            })->values();
        }

        if ($matched->isEmpty()) {
            return $this->notFoundResponse();
        }

        if ($matched->count() > 1) {
            return [
                'ok'     => false,
                'status' => 409,
                'code'   => 'RESULT_AMBIGUOUS_ROLL',
                'error'  => 'Multiple students share this roll number. Please select the Section or enter the Student ID.',
            ];
        }

        /** @var Student $student */
        $student = $matched->first();
        $effectiveSectionId = $markedSectionByStudent[$student->id] ?? ($student->section_id ? (int) $student->section_id : null);
        $historyRow = $historiesByStudent->get($student->id);
        $effectiveRoll = $historyRow instanceof StudentAcademicHistory && trim((string) $historyRow->roll_number) !== ''
            ? trim((string) $historyRow->roll_number)
            : null;

        $report = $this->reportService->buildSingleStudentReport(
            $student,
            $exam,
            $exam->sessionYear,
            $classId,
            $effectiveSectionId,
            $effectiveRoll
        );

        if ($report === null) {
            return $this->notFoundResponse();
        }

        $publishDateFormatted = $publishedRecord->published_at
            ? $publishedRecord->published_at->copy()->timezone(config('app.timezone', 'Asia/Dhaka'))->format('d M, Y')
            : null;

        $pdfBinary = $this->reportService->renderSingleReportPdfBinary($report, $publishDateFormatted);

        $safeIdentity = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $student->student_identity) ?: 'Student';
        $safeExam = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $exam->name), '_') ?: 'Exam';
        $filename = "MACS_Progress_Report_{$safeIdentity}_{$safeExam}.pdf";

        return [
            'ok'              => true,
            'pdf'             => $pdfBinary,
            'filename'        => $filename,
            'studentIdentity' => (string) $student->student_identity,
        ];
    }

    /**
     * Normalize Bangla numerals (০–৯ -> 0–9), whitespace, and case.
     */
    public function normalizeIdentifier(string $raw): string
    {
        $converted = strtr($raw, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);

        return strtoupper(trim($converted));
    }

    private function resolveEffectiveRoll(Student $student, ?StudentAcademicHistory $history): string
    {
        $raw = ($history instanceof StudentAcademicHistory && trim((string) $history->roll_number) !== '')
            ? (string) $history->roll_number
            : (string) ($student->roll_number ?? '');

        return $this->normalizeIdentifier($raw);
    }

    private function canonicalizeNumericRoll(string $digits): string
    {
        $trimmed = ltrim($digits, '0');

        return $trimmed === '' ? '0' : $trimmed;
    }

    /**
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function emptyFilterResponse(): array
    {
        return [
            'data' => [
                'sessions'         => [],
                'defaultSessionId' => null,
                'defaultExamId'    => null,
            ],
            'meta' => [
                'generatedAt'         => now()->toIso8601String(),
                'publishedExamCount'  => 0,
                'publishedClassCount' => 0,
            ],
        ];
    }

    /**
     * @return array{ok: false, status: int, code: string, error: string}
     */
    private function notFoundResponse(): array
    {
        return [
            'ok'     => false,
            'status' => 404,
            'code'   => 'RESULT_NOT_FOUND',
            'error'  => 'No published result found for the provided details.',
        ];
    }
}
