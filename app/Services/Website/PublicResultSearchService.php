<?php

namespace App\Services\Website;

use App\Models\Branch;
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

/**
 * Strictly read-only public website result search and PDF dispatch service.
 *
 * Enforces multi-branch isolation (`branch_id`), fail-closed publication gates
 * (`web_published_results.is_published = true`), and explicit `result_mode` dispatch
 * (`single` A4 Portrait vs `combined` 3-Terms A4 Landscape).
 */
class PublicResultSearchService
{
    public function __construct(
        private readonly AcademicProgressReportService $reportService,
    ) {
    }

    /**
     * Build published-only cascading filters grouped by active branch:
     * `branches[] -> sessions[] -> exams[] -> classes[] -> sections[]`.
     *
     * Per Option 2A, ALL active branches are included (branches with 0 published results
     * return `sessions: []`). Backwards-compatible top-level `sessions`, `defaultSessionId`,
     * and `defaultExamId` mirror `defaultBranchId`.
     *
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    public function getPublishedFilters(): array
    {
        $activeBranches = Branch::query()
            ->orderBy('id')
            ->get(['id', 'branch_name']);

        $publishedRows = WebPublishedResult::query()
            ->where('is_published', true)
            ->with(['exam.sessionYear:id,session_name'])
            ->get(['id', 'branch_id', 'exam_id', 'class_id', 'result_mode', 'published_at']);

        if ($publishedRows->isEmpty()) {
            return $this->emptyFilterResponse($activeBranches);
        }

        $orderedClasses = Classes::query()->get(['id', 'class_name']);
        $classOrderMap = [];
        $classNameMap = [];
        foreach ($orderedClasses->values() as $idx => $cls) {
            $classOrderMap[(int) $cls->id] = $idx;
            $classNameMap[(int) $cls->id] = (string) $cls->class_name;
        }

        $branchIds = $publishedRows->pluck('branch_id')->map(static fn ($v): int => (int) $v)->unique()->values()->all();
        $examIds = $publishedRows->pluck('exam_id')->map(static fn ($v): int => (int) $v)->unique()->values()->all();
        $classIds = $publishedRows->pluck('class_id')->map(static fn ($v): int => (int) $v)->unique()->values()->all();
        $includeInactive = (bool) config('website.public_results.include_inactive_students', true);

        // Fetch distinct (branch_id, exam_id, class_id, section_id) combinations that actually have marks
        $markCombosQuery = Mark::query()
            ->select('marks.branch_id', 'marks.exam_id', 'marks.class_id', 'marks.section_id')
            ->join('exams', 'exams.id', '=', 'marks.exam_id')
            ->join('subjects', 'subjects.id', '=', 'marks.subject_id')
            ->join('students', 'students.id', '=', 'marks.student_id')
            ->whereColumn('marks.session_year_id', 'exams.session_year_id')
            ->whereIn('marks.branch_id', $branchIds)
            ->whereIn('marks.exam_id', $examIds)
            ->whereIn('marks.class_id', $classIds)
            ->distinct();

        if (!$includeInactive) {
            $markCombosQuery->where('students.status', 'Active');
        }

        $markCombos = $markCombosQuery->get();

        if ($markCombos->isEmpty()) {
            return $this->emptyFilterResponse($activeBranches);
        }

        $hasMarksLookup = [];
        $sectionIdsByTriple = [];
        $allSectionIds = [];

        foreach ($markCombos as $combo) {
            $bId = (int) $combo->branch_id;
            $eId = (int) $combo->exam_id;
            $cId = (int) $combo->class_id;
            $tripleKey = "{$bId}:{$eId}:{$cId}";
            $hasMarksLookup[$tripleKey] = true;

            if ($combo->section_id !== null) {
                $sId = (int) $combo->section_id;
                $sectionIdsByTriple[$tripleKey][$sId] = $sId;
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

        $branchNameMap = [];
        foreach ($activeBranches as $br) {
            $branchNameMap[(int) $br->id] = (string) $br->branch_name;
        }

        // Group published classes by branch -> session -> exam
        $sessionBucketsByBranch = [];
        $publishedClassCount = 0;

        foreach ($publishedRows as $pub) {
            $exam = $pub->exam;
            $bId = (int) $pub->branch_id;
            if (
                !$exam instanceof Exam
                || !$exam->sessionYear instanceof SessionYear
                || !isset($branchNameMap[$bId])
            ) {
                continue;
            }

            $eId = (int) $exam->id;
            $cId = (int) $pub->class_id;
            $tripleKey = "{$bId}:{$eId}:{$cId}";

            if (!isset($hasMarksLookup[$tripleKey]) || !isset($classNameMap[$cId])) {
                continue;
            }

            $sy = $exam->sessionYear;
            $syId = (int) $sy->id;
            $rowMode = $pub->result_mode === WebPublishedResult::MODE_COMBINED
                ? WebPublishedResult::MODE_COMBINED
                : WebPublishedResult::MODE_SINGLE;

            if (!isset($sessionBucketsByBranch[$bId][$syId])) {
                $sessionBucketsByBranch[$bId][$syId] = [
                    'id'    => $syId,
                    'name'  => (string) $sy->session_name,
                    'exams' => [],
                ];
            }

            if (!isset($sessionBucketsByBranch[$bId][$syId]['exams'][$eId])) {
                $startDate = $exam->start_date instanceof \DateTimeInterface
                    ? $exam->start_date->format('Y-m-d')
                    : (is_string($exam->start_date) && trim($exam->start_date) !== ''
                        ? substr(trim($exam->start_date), 0, 10)
                        : null);

                $sessionBucketsByBranch[$bId][$syId]['exams'][$eId] = [
                    'id'          => $eId,
                    'name'        => (string) $exam->name,
                    'resultMode'  => $rowMode,
                    'startDate'   => $startDate,
                    'publishedAt' => $pub->published_at?->toIso8601String(),
                    'classes'     => [],
                ];
            } else {
                // Promote exam resultMode to combined if any published class uses combined mode
                if ($rowMode === WebPublishedResult::MODE_COMBINED) {
                    $sessionBucketsByBranch[$bId][$syId]['exams'][$eId]['resultMode'] = WebPublishedResult::MODE_COMBINED;
                }

                // Keep the latest publishedAt timestamp across classes in the exam
                $existingPub = $sessionBucketsByBranch[$bId][$syId]['exams'][$eId]['publishedAt'];
                $candidatePub = $pub->published_at?->toIso8601String();
                if ($candidatePub !== null && ($existingPub === null || $candidatePub > $existingPub)) {
                    $sessionBucketsByBranch[$bId][$syId]['exams'][$eId]['publishedAt'] = $candidatePub;
                }
            }

            $rawSecIds = array_values($sectionIdsByTriple[$tripleKey] ?? []);
            $sectionsPayload = [];
            foreach ($sectionsMap as $sec) {
                if (in_array((int) $sec->id, $rawSecIds, true)) {
                    $sectionsPayload[] = [
                        'id'   => (int) $sec->id,
                        'name' => (string) $sec->section_name,
                    ];
                }
            }

            $sessionBucketsByBranch[$bId][$syId]['exams'][$eId]['classes'][] = [
                'id'         => $cId,
                'name'       => $classNameMap[$cId],
                'resultMode' => $rowMode,
                'sections'   => $sectionsPayload,
                '_order'     => $classOrderMap[$cId] ?? 999,
            ];
            $publishedClassCount++;
        }

        $branchesPayload = [];
        $publishedExamCount = 0;

        foreach ($activeBranches as $br) {
            $bId = (int) $br->id;
            $sessionBuckets = $sessionBucketsByBranch[$bId] ?? [];

            usort($sessionBuckets, static function (array $a, array $b): int {
                $cmp = strcmp($b['name'], $a['name']);

                return $cmp !== 0 ? $cmp : ($b['id'] <=> $a['id']);
            });

            $sessions = [];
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
                        'id'         => $c['id'],
                        'name'       => $c['name'],
                        'resultMode' => $c['resultMode'],
                        'sections'   => $c['sections'],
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

            $branchesPayload[] = [
                'id'       => $bId,
                'name'     => (string) $br->branch_name,
                'sessions' => $sessions,
            ];
        }

        // Order branches with published results first (preserving ID order within each group)
        usort($branchesPayload, static function (array $a, array $b): int {
            $aHas = !empty($a['sessions']) ? 0 : 1;
            $bHas = !empty($b['sessions']) ? 0 : 1;
            if ($aHas !== $bHas) {
                return $aHas <=> $bHas;
            }

            return $a['id'] <=> $b['id'];
        });

        $defaultBranch = collect($branchesPayload)->first(
            static fn (array $br): bool => !empty($br['sessions'])
        ) ?? ($branchesPayload[0] ?? null);

        $defaultBranchId = $defaultBranch['id'] ?? null;
        $defaultSessions = $defaultBranch['sessions'] ?? [];
        $defaultSessionId = $defaultSessions[0]['id'] ?? null;
        $defaultExamId = $defaultSessions[0]['exams'][0]['id'] ?? null;

        return [
            'data' => [
                'defaultBranchId'  => $defaultBranchId,
                'branches'         => $branchesPayload,
                'sessions'         => $defaultSessions,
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
     * Strictly resolve a single student's published exam result inside the selected branch
     * and stream either the Single-Term A4 Portrait PDF or Combined 3-Terms A4 Landscape PDF.
     *
     * @return array{ok: true, pdf: string, filename: string, studentIdentity: string, resultMode: string}|array{ok: false, status: int, code: string, error: string}
     */
    public function resolveAndGeneratePdf(
        int $sessionYearId,
        int $examId,
        int $classId,
        ?int $sectionId,
        string $rawIdentifier,
        ?int $branchId = null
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

        // Strict fail-closed publication gate keyed by (branch_id, exam_id, class_id)
        if ($branchId !== null && $branchId > 0) {
            $publishedRecord = WebPublishedResult::query()
                ->where('branch_id', $branchId)
                ->where('exam_id', $examId)
                ->where('class_id', $classId)
                ->where('is_published', true)
                ->first(['id', 'branch_id', 'result_mode', 'published_at']);

            if (!$publishedRecord instanceof WebPublishedResult) {
                return $this->notFoundResponse();
            }
        } else {
            // Backwards-compatible resolution ONLY when uniquely published in a single branch
            $matchingRecords = WebPublishedResult::query()
                ->where('exam_id', $examId)
                ->where('class_id', $classId)
                ->where('is_published', true)
                ->get(['id', 'branch_id', 'result_mode', 'published_at']);

            if ($matchingRecords->isEmpty()) {
                return $this->notFoundResponse();
            }

            if ($matchingRecords->count() > 1) {
                return [
                    'ok'     => false,
                    'status' => 422,
                    'code'   => 'RESULT_BRANCH_REQUIRED',
                    'error'  => 'Please select a branch to view this result.',
                ];
            }

            $publishedRecord = $matchingRecords->first();
        }

        $effectiveBranchId = (int) $publishedRecord->branch_id;
        $resultMode = $publishedRecord->result_mode === WebPublishedResult::MODE_COMBINED
            ? WebPublishedResult::MODE_COMBINED
            : WebPublishedResult::MODE_SINGLE;

        // Pull distinct marked (student_id, section_id) pairs strictly inside this branch/exam/class/session
        $markedRows = Mark::query()
            ->select('marks.student_id', 'marks.section_id')
            ->join('subjects', 'subjects.id', '=', 'marks.subject_id')
            ->where('marks.branch_id', $effectiveBranchId)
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
            ->where('branch_id', $effectiveBranchId)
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

        // Pass 1: Exact Student ID (`student_identity` — scoped to branch candidates)
        $matched = $candidates->filter(
            static fn (Student $s): bool => strtoupper(trim((string) $s->student_identity)) === $identifier
        )->values();

        // Pass 2: Branch-scoped roll number lookup (eliminates cross-branch roll collisions)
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

        $publishDateFormatted = $publishedRecord->published_at
            ? $publishedRecord->published_at->copy()->timezone(config('app.timezone', 'Asia/Dhaka'))->format('d M, Y')
            : null;

        $safeIdentity = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $student->student_identity) ?: 'Student';

        if ($resultMode === WebPublishedResult::MODE_COMBINED) {
            $report = $this->reportService->buildCombinedStudentReport(
                $student,
                $exam->sessionYear,
                (int) $exam->id,
                $classId,
                $effectiveSectionId,
                $effectiveRoll
            );

            if ($report === null) {
                return $this->notFoundResponse();
            }

            $pdfBinary = $this->reportService->renderCombinedReportPdfBinary($report, $publishDateFormatted);
            $filename = "progress-report-combined-3terms-{$safeIdentity}.pdf";
        } else {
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

            $pdfBinary = $this->reportService->renderSingleReportPdfBinary($report, $publishDateFormatted);
            $safeExam = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $exam->name), '_') ?: 'Exam';
            $filename = "MACS_Progress_Report_{$safeIdentity}_{$safeExam}.pdf";
        }

        return [
            'ok'              => true,
            'pdf'             => $pdfBinary,
            'filename'        => $filename,
            'studentIdentity' => (string) $student->student_identity,
            'resultMode'      => $resultMode,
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
     * @param  Collection<int, Branch>  $activeBranches
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function emptyFilterResponse(Collection $activeBranches): array
    {
        $branches = $activeBranches->map(static fn (Branch $br): array => [
            'id'       => (int) $br->id,
            'name'     => (string) $br->branch_name,
            'sessions' => [],
        ])->values()->all();

        return [
            'data' => [
                'defaultBranchId'  => $branches[0]['id'] ?? null,
                'branches'         => $branches,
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
