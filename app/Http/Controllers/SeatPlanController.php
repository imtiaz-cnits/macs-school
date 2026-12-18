<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Services\Results\AcademicProgressReportService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SeatPlanController extends Controller
{
    /**
     * Render the Seat Plan Generator filter form aligned with /admit-cards and /tabulation.
     */
    public function index()
    {
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $branches = Branch::orderBy('id', 'asc')->get();
        $classes = Classes::all();
        $exams = Exam::orderBy('id', 'desc')->get(['id', 'name', 'session_year_id', 'branch_id', 'start_date']);

        $examsMeta = $exams->map(static fn (Exam $exam): array => [
            'id'              => (int) $exam->id,
            'name'            => (string) $exam->name,
            'session_year_id' => (int) ($exam->session_year_id ?? 0),
            'branch_id'       => $exam->branch_id ? (int) $exam->branch_id : null,
            'start_date'      => $exam->start_date ? (string) $exam->start_date : null,
        ])->values()->all();

        $classSections = Student::where('status', 'Active')
            ->whereNotNull('section_id')
            ->select('class_id', 'section_id')
            ->distinct()
            ->with('section:id,section_name')
            ->get()
            ->groupBy('class_id')
            ->map(static function ($items): array {
                return $items->pluck('section')
                    ->filter()
                    ->unique('id')
                    ->sortBy('section_name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values()
                    ->map(static fn (Section $sec): array => [
                        'id'           => (int) $sec->id,
                        'section_name' => (string) $sec->section_name,
                    ])
                    ->all();
            })
            ->all();

        $classShifts = Student::where('status', 'Active')
            ->whereNotNull('shift_id')
            ->select('class_id', 'shift_id')
            ->distinct()
            ->with('shift:id,shift_name,type')
            ->get()
            ->groupBy('class_id')
            ->map(static function ($items): array {
                return $items->pluck('shift')
                    ->filter(static fn ($sh): bool => $sh instanceof Shift && ($sh->type === null || $sh->type === 'student'))
                    ->unique('id')
                    ->sortBy('id')
                    ->values()
                    ->map(static function (Shift $sh): array {
                        $label = trim((string) str_ireplace([' student', ' staff'], '', (string) $sh->shift_name));

                        return [
                            'id'         => (int) $sh->id,
                            'shift_name' => $label !== '' ? $label : (string) $sh->shift_name,
                        ];
                    })
                    ->all();
            })
            ->all();

        $sessionIdsWithExams = $exams->pluck('session_year_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();

        $currentYear = date('Y');
        $defaultSession = $sessions->first(
            static fn (SessionYear $s): bool => trim((string) $s->session_name) === $currentYear
                && in_array((int) $s->id, $sessionIdsWithExams, true)
        )
            ?? $sessions->first(static fn (SessionYear $s): bool => in_array((int) $s->id, $sessionIdsWithExams, true))
            ?? $sessions->first();
        $defaultSessionId = $defaultSession ? (int) $defaultSession->id : null;

        $activeBranchId = $defaultSessionId
            ? Student::where('status', 'Active')
                ->where('session_year_id', $defaultSessionId)
                ->whereNotNull('branch_id')
                ->value('branch_id')
            : null;
        $defaultBranch = $activeBranchId ? $branches->firstWhere('id', (int) $activeBranchId) : null;
        $defaultBranch ??= $branches->first();
        $defaultBranchId = $defaultBranch ? (int) $defaultBranch->id : null;

        return view('pages.seat_plans.index', compact(
            'sessions',
            'branches',
            'classes',
            'exams',
            'examsMeta',
            'classSections',
            'classShifts',
            'defaultSessionId',
            'defaultBranchId'
        ));
    }

    /**
     * Generate Exam Seat Plan Stickers PDF (A4 Portrait, 10 stickers/page).
     */
    public function generate(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $rawRollFrom = $this->normalizeDigits($request->input('roll_from'));
        $rawRollTo = $this->normalizeDigits($request->input('roll_to'));
        $rawRoomNo = trim((string) ($request->input('room_no') ?? ''));

        $input = array_merge($request->all(), [
            'roll_from' => $rawRollFrom !== '' ? $rawRollFrom : null,
            'roll_to'   => $rawRollTo !== '' ? $rawRollTo : null,
            'room_no'   => $rawRoomNo !== '' ? $rawRoomNo : null,
        ]);

        $validated = Validator::make($input, [
            'session_year_id' => ['required', 'integer', 'exists:session_years,id'],
            'branch_id'       => ['required', 'integer', 'exists:branches,id'],
            'exam_id'         => ['required', 'integer', 'exists:exams,id'],
            'class_id'        => ['required', 'integer', 'exists:classes,id'],
            'section_id'      => ['nullable'],
            'shift_id'        => ['nullable'],
            'roll_from'       => ['nullable', 'integer', 'min:1', 'max:99999'],
            'roll_to'         => ['nullable', 'integer', 'min:1', 'max:99999'],
            'room_no'         => ['nullable', 'string', 'max:40'],
        ])->validate();

        $rollFrom = isset($validated['roll_from']) ? (int) $validated['roll_from'] : null;
        $rollTo = isset($validated['roll_to']) ? (int) $validated['roll_to'] : null;
        $roomNo = isset($validated['room_no']) ? trim((string) $validated['room_no']) : null;
        if ($roomNo === '') {
            $roomNo = null;
        }

        if ($rollFrom !== null && $rollTo !== null && $rollFrom > $rollTo) {
            throw ValidationException::withMessages([
                'roll_to' => 'To Roll must be greater than or equal to From Roll.',
            ]);
        }

        $session = SessionYear::findOrFail((int) $validated['session_year_id']);
        $branch = Branch::findOrFail((int) $validated['branch_id']);
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $schoolClass = Classes::withoutGlobalScope('custom_order')->findOrFail((int) $validated['class_id']);

        if ($exam->session_year_id !== null && (int) $exam->session_year_id !== (int) $session->id) {
            throw ValidationException::withMessages([
                'exam_id' => 'The selected exam does not belong to the chosen academic session.',
            ]);
        }

        $selectedSection = $this->resolveOptionalSection($request->input('section_id'));
        $selectedShift = $this->resolveOptionalShift($request->input('shift_id'));

        $students = Student::with(['schoolClass', 'branch', 'section', 'shift'])
            ->where('status', 'Active')
            ->where('session_year_id', $session->id)
            ->where('branch_id', $branch->id)
            ->where('class_id', $schoolClass->id)
            ->when($selectedSection, static fn ($q) => $q->where('section_id', $selectedSection->id))
            ->when($selectedShift, static fn ($q) => $q->where('shift_id', $selectedShift->id))
            ->get();

        if ($rollFrom !== null || $rollTo !== null) {
            $students = $students->filter(function (Student $student) use ($rollFrom, $rollTo): bool {
                $num = $this->extractNumericRoll($student->roll_number);
                if ($num === null) {
                    return false;
                }
                if ($rollFrom !== null && $num < $rollFrom) {
                    return false;
                }
                if ($rollTo !== null && $num > $rollTo) {
                    return false;
                }

                return true;
            });
        }

        $students = $students->sort(static function (Student $a, Student $b): int {
            $cmp = strnatcmp(trim((string) ($a->roll_number ?? '')), trim((string) ($b->roll_number ?? '')));

            return $cmp !== 0 ? $cmp : ($a->id <=> $b->id);
        })->values();

        if ($students->isEmpty()) {
            return back()->withErrors(['error' => 'No active students found for the selected criteria!'])->withInput();
        }

        $reportService = app(AcademicProgressReportService::class);
        $data = array_merge([
            'exam'        => $exam,
            'schoolClass' => $schoolClass,
            'branch'      => $branch,
            'session'     => $session,
            'students'    => $students,
            'roomNo'      => $roomNo,
            'logoSrc'     => $reportService->resolveLogoPath(),
        ], AcademicProgressReportService::getFontPaths());

        $pdf = PDF::loadView('pages.seat_plans.seat_plan_pdf', $data)->setPaper('a4', 'portrait');

        $slug = static fn (string $value): string => trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $value), '_') ?: 'Report';
        $sectionPart = $selectedSection ? '_' . $slug((string) $selectedSection->section_name) : '';
        $roomPart = $roomNo !== null ? '_' . $slug($roomNo) : '';
        $filename = 'Seat_Plan_' . $slug((string) $schoolClass->class_name) . $sectionPart . $roomPart . '_' . $slug((string) $exam->name) . '.pdf';

        return $pdf->stream($filename);
    }

    private function resolveOptionalSection(mixed $rawSection): ?Section
    {
        if ($rawSection === null) {
            return null;
        }
        $trimmed = trim((string) $rawSection);
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return null;
        }
        if (!ctype_digit($trimmed)) {
            throw ValidationException::withMessages(['section_id' => 'The selected section is invalid.']);
        }
        $section = Section::find((int) $trimmed);
        if (!$section) {
            throw ValidationException::withMessages(['section_id' => 'The selected section does not exist.']);
        }

        return $section;
    }

    private function resolveOptionalShift(mixed $rawShift): ?Shift
    {
        if ($rawShift === null) {
            return null;
        }
        $trimmed = trim((string) $rawShift);
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return null;
        }
        if (!ctype_digit($trimmed)) {
            throw ValidationException::withMessages(['shift_id' => 'The selected shift is invalid.']);
        }
        $shift = Shift::find((int) $trimmed);
        if (!$shift) {
            throw ValidationException::withMessages(['shift_id' => 'The selected shift does not exist.']);
        }

        return $shift;
    }

    private function normalizeDigits(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $converted = str_replace(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $raw
        );

        return trim($converted);
    }

    private function extractNumericRoll(?string $rawRoll): ?int
    {
        $normalized = $this->normalizeDigits($rawRoll);
        if ($normalized === '' || !ctype_digit($normalized)) {
            return null;
        }

        return (int) $normalized;
    }
}
