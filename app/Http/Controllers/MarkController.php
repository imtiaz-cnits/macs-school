<?php
namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Classes; 
use App\Models\Subject;
use App\Models\Student; 
use App\Models\Mark;
use App\Models\Grade;
use App\Models\ExamSchedule;
use App\Models\Branch;        
use App\Models\SessionYear;   
use App\Models\Section;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class MarkController extends Controller
{
    public function index(Request $request)
    {
        // ড্রপডাউনের জন্য সব ডাটা নিয়ে আসা হচ্ছে
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $branches = Branch::all();
        $exams = Exam::orderBy('name', 'asc')->get();
        $classes = Classes::all();
        $subjects = Subject::all();
        $sections = Section::all();

        // প্রতিটি ক্লাসের স্টুডেন্টদের যেসকল সেকশনে পাওয়া যায় তার ম্যাপিং
        $studentSectionPairs = Student::select('class_id', 'section_id')
            ->whereNotNull('section_id')
            ->distinct()
            ->with('section')
            ->get();

        $classSections = [];
        foreach ($studentSectionPairs as $pair) {
            if ($pair->section) {
                $classSections[$pair->class_id][] = [
                    'id'           => $pair->section->id,
                    'section_name' => $pair->section->section_name,
                ];
            }
        }

        $students = [];
        $exam_schedule = null;

        // ৫টি ফিল্ডই ফিলাপ করা থাকলে তবেই স্টুডেন্ট লোড হবে
        if ($request->filled(['session_year_id', 'branch_id', 'exam_id', 'class_id', 'subject_id'])) {
            
            // বিষয়টির মার্কস ডিস্ট্রিবিউশন আনা (ব্রাঞ্চ, ক্লাস ও সাবজেক্ট অনুযায়ী)
            $exam_schedule = $this->getExamSchedule(
                $request->class_id,
                $request->subject_id,
                $request->branch_id,
                $request->exam_id
            );

            // নির্দিষ্ট সেশন, ব্রাঞ্চ এবং ক্লাসের 'Active' স্টুডেন্টদের আনা হচ্ছে (রোল অনুযায়ী সিরিয়াল)
            $studentQuery = Student::where('status', 'Active')
                ->where('session_year_id', $request->session_year_id)
                ->where('branch_id', $request->branch_id)
                ->where('class_id', $request->class_id);

            // সেকশন ফিল্টার থাকলে নির্দিষ্ট সেকশনের স্টুডেন্ট লোড হবে
            if ($request->filled('section_id')) {
                $studentQuery->where('section_id', $request->section_id);
            }

            $students = $studentQuery->orderByRaw('CAST(roll_number AS UNSIGNED) ASC, roll_number ASC')
                ->get()
                ->map(function ($student) use ($request, $exam_schedule) {
                    $mark = Mark::where('session_year_id', $request->session_year_id)
                        ->where('branch_id', $request->branch_id)
                        ->where('exam_id', $request->exam_id)
                        ->where('class_id', $request->class_id)
                        ->where('subject_id', $request->subject_id)
                        ->where('student_id', $student->id) 
                        ->first();

                    // পূর্বে সংরক্ষিত কিন্তু ভুলবশত F হওয়া গ্রেড স্বয়ংক্রিয়ভাবে ঠিক করা
                    if ($mark && $exam_schedule) {
                        $fullMarks = (float)($exam_schedule->full_marks ?? 100);
                        $passMarks = (float)($exam_schedule->pass_marks ?? 33);
                        if ($mark->total_mark >= $passMarks && ($mark->letter_grade === 'F' || $mark->grade_point == 0)) {
                            $calc = $this->calculateGradeAndPoint($mark->total_mark, $fullMarks, $passMarks);
                            $mark->letter_grade = $calc['letter_grade'];
                            $mark->grade_point = $calc['grade_point'];
                            Mark::withoutActivityLogging(static fn () => $mark->save());
                        }
                    }

                    $student->mark = $mark;
                    return $student;
                });
        }

        $entryMode = $request->input('entry_mode', 'all');
        if (!in_array($entryMode, ['all', 'ct_only', 'mt_only', 'terminal_only'])) {
            $entryMode = 'all';
        }

        if ($request->filled('class_id') && $this->isClassTen($request->class_id)) {
            $entryMode = 'all';
        }

        return view('pages.marks.index', compact('sessions', 'branches', 'exams', 'classes', 'subjects', 'sections', 'classSections', 'students', 'exam_schedule', 'entryMode'));
    }

    // AJAX এর মাধ্যমে রিয়েল-টাইম ডাটা সেভ করার ফাংশন
    public function storeAjax(Request $request)
    {
        $request->validate([
            'session_year_id' => 'required',
            'branch_id'       => 'required',
            'exam_id'         => 'required',
            'class_id'        => 'required',
            'subject_id'      => 'required',
            'student_id'      => 'required',
            'entry_mode'      => 'nullable|in:all,ct_only,mt_only,terminal_only',
        ]);

        $isTen = $this->isClassTen($request->class_id);
        $entryMode = $isTen ? 'all' : ($request->input('entry_mode') ?: 'all');

        $exam_schedule = $this->getExamSchedule(
            $request->class_id,
            $request->subject_id,
            $request->branch_id,
            $request->exam_id
        );

        $existingMark = Mark::where([
            'session_year_id' => $request->session_year_id,
            'branch_id'       => $request->branch_id,
            'exam_id'         => $request->exam_id,
            'class_id'        => $request->class_id,
            'subject_id'      => $request->subject_id,
            'student_id'      => $request->student_id,
        ])->first();

        // Selective component resolution based on entry mode
        if ($entryMode === 'ct_only') {
            $ct = ($request->has('ct_mark') && $request->ct_mark !== null && $request->ct_mark !== '') ? (float)$request->ct_mark : 0.0;
            $written = $existingMark ? (float)$existingMark->written_mark : 0.0;
            $mcq = $existingMark ? (float)$existingMark->mcq_mark : 0.0;
        } elseif ($entryMode === 'mt_only') {
            $ct = $existingMark ? (float)$existingMark->ct_mark : 0.0;
            $mcq = ($request->has('mcq_mark') && $request->mcq_mark !== null && $request->mcq_mark !== '') ? (float)$request->mcq_mark : 0.0;
            $written = $existingMark ? (float)$existingMark->written_mark : 0.0;
        } elseif ($entryMode === 'terminal_only') {
            $ct = $existingMark ? (float)$existingMark->ct_mark : 0.0;
            $mcq = $existingMark ? (float)$existingMark->mcq_mark : 0.0;
            $written = ($request->has('written_mark') && $request->written_mark !== null && $request->written_mark !== '') ? (float)$request->written_mark : 0.0;
        } else {
            // 'all' mode: update supplied inputs, retain existing if not supplied or preserve safe defaults
            $ct = ($request->has('ct_mark') && $request->ct_mark !== null && $request->ct_mark !== '') ? (float)$request->ct_mark : ($existingMark ? (float)$existingMark->ct_mark : 0.0);
            $written = ($request->has('written_mark') && $request->written_mark !== null && $request->written_mark !== '') ? (float)$request->written_mark : ($existingMark ? (float)$existingMark->written_mark : 0.0);
            $mcq = ($request->has('mcq_mark') && $request->mcq_mark !== null && $request->mcq_mark !== '') ? (float)$request->mcq_mark : ($existingMark ? (float)$existingMark->mcq_mark : 0.0);
        }

        if ($ct < 0 || $written < 0 || $mcq < 0) {
            return response()->json([
                'success' => false,
                'message' => 'Marks cannot be negative!'
            ], 422);
        }

        // বেস মার্কস ভ্যালিডেশন চেক
        if ($exam_schedule) {
            if ($isTen) {
                $maxMcq = (float)($exam_schedule->mcq_marks ?? 0);
                $maxWritten = (float)($exam_schedule->written_marks ?? 0);
                $maxPractical = (float)($exam_schedule->ct_marks ?? 0);

                if ($maxMcq <= 0) {
                    $mcq = 0;
                } elseif ($mcq > $maxMcq) {
                    return response()->json([
                        'success' => false,
                        'message' => "MCQ mark ({$mcq}) cannot exceed base mark of {$maxMcq}!"
                    ], 422);
                }

                if ($maxWritten <= 0) {
                    $written = 0;
                } elseif ($written > $maxWritten) {
                    return response()->json([
                        'success' => false,
                        'message' => "Written CQ mark ({$written}) cannot exceed base mark of {$maxWritten}!"
                    ], 422);
                }

                if ($maxPractical <= 0) {
                    $ct = 0;
                } elseif ($ct > $maxPractical) {
                    return response()->json([
                        'success' => false,
                        'message' => "Practical mark ({$ct}) cannot exceed base mark of {$maxPractical}!"
                    ], 422);
                }
            } else {
                $maxCt = (float)($exam_schedule->ct_marks ?? 0);
                $maxMt = (float)($exam_schedule->mcq_marks ?? 0);
                $maxTerminal = (float)($exam_schedule->written_marks ?? 0);

                if ($entryMode === 'ct_only' || $entryMode === 'all') {
                    if ($maxCt <= 0) {
                        $ct = 0;
                    } elseif ($ct > $maxCt) {
                        return response()->json([
                            'success' => false,
                            'message' => "CT mark ({$ct}) cannot exceed base mark of {$maxCt}!"
                        ], 422);
                    }
                }

                if ($entryMode === 'mt_only' || $entryMode === 'all') {
                    if ($maxMt <= 0) {
                        $mcq = 0;
                    } elseif ($mcq > $maxMt) {
                        return response()->json([
                            'success' => false,
                            'message' => "MT mark ({$mcq}) cannot exceed base mark of {$maxMt}!"
                        ], 422);
                    }
                }

                if ($entryMode === 'terminal_only' || $entryMode === 'all') {
                    if ($maxTerminal <= 0) {
                        $written = 0;
                    } elseif ($written > $maxTerminal) {
                        return response()->json([
                            'success' => false,
                            'message' => "Terminal mark ({$written}) cannot exceed base mark of {$maxTerminal}!"
                        ], 422);
                    }
                }
            }
        }

        // টোটাল মার্কস ক্যালকুলেট (সমন্বিত composite total)
        $total = $ct + $written + $mcq;

        // ফুল মার্কস ও পাস মার্কস নির্ধারণ
        $fullMarks = $exam_schedule && $exam_schedule->full_marks > 0 ? (float)$exam_schedule->full_marks : 100.00;
        $passMarks = $exam_schedule && $exam_schedule->pass_marks > 0 ? (float)$exam_schedule->pass_marks : 33.00;

        // গ্রেড ও গ্রেড পয়েন্ট ক্যালকুলেট
        $gradeResult = $this->calculateGradeAndPoint($total, $fullMarks, $passMarks);

        // স্টুডেন্টের সেকশন আইডি বের করা
        $student = Student::find($request->student_id);

        // ডাটাবেসে সেভ বা আপডেট করা (coalesce high-frequency cell autosaves into one batch summary audit entry)
        $mark = Mark::withoutActivityLogging(static fn (): Mark => Mark::updateOrCreate(
            [
                'session_year_id' => $request->session_year_id,
                'branch_id'       => $request->branch_id,
                'exam_id'         => $request->exam_id,
                'class_id'        => $request->class_id,
                'subject_id'      => $request->subject_id,
                'student_id'      => $request->student_id,
            ],
            [
                'section_id'   => $student->section_id ?? null,
                'ct_mark'      => $ct,
                'written_mark' => $written,
                'mcq_mark'     => $mcq,
                'total_mark'   => $total,
                'letter_grade' => $gradeResult['letter_grade'],
                'grade_point'  => $gradeResult['grade_point'],
            ]
        ));

        if ($mark->wasRecentlyCreated || $mark->wasChanged()) {
            $actorId = (int) (Auth::id() ?? 0);
            $batchCacheKey = sprintf(
                'macs:marks_audit_batch:%d:%d:%d:%d:%d:%d',
                $actorId,
                (int) $request->session_year_id,
                (int) $request->branch_id,
                (int) $request->exam_id,
                (int) $request->class_id,
                (int) $request->subject_id
            );

            if (Cache::add($batchCacheKey, true, now()->addMinutes(15))) {
                $examName = Exam::whereKey($request->exam_id)->value('name') ?? ('Exam #' . $request->exam_id);
                $className = Classes::withoutGlobalScope('custom_order')->whereKey($request->class_id)->value('class_name') ?? ('Class #' . $request->class_id);
                $subjectName = Subject::whereKey($request->subject_id)->value('subject_name') ?? ('Subject #' . $request->subject_id);

                app(ActivityLogger::class)->logAction(
                    'marks.bulk_saved',
                    'Exams',
                    "Entered/updated marks for {$examName} — Class {$className} ({$subjectName})",
                    $mark,
                    null,
                    [
                        'session_year_id' => (int) $request->session_year_id,
                        'branch_id'       => (int) $request->branch_id,
                        'exam_id'         => (int) $request->exam_id,
                        'class_id'        => (int) $request->class_id,
                        'subject_id'      => (int) $request->subject_id,
                        'entry_mode'      => $entryMode,
                        'created_count'   => $mark->wasRecentlyCreated ? 1 : 0,
                        'updated_count'   => $mark->wasRecentlyCreated ? 0 : 1,
                    ],
                    ['ct_mark', 'mcq_mark', 'written_mark', 'total_mark']
                );
            }
        }

        // সফল হলে JSON রেসপন্স রিটার্ন
        return response()->json([
            'success'      => true, 
            'total'        => $total, 
            'letter_grade' => $mark->letter_grade,
            'grade_point'  => $mark->grade_point,
            'ct_mark'      => (float)$mark->ct_mark,
            'mcq_mark'     => (float)$mark->mcq_mark,
            'written_mark' => (float)$mark->written_mark,
        ]);
    }

    /**
     * Get Exam Schedule helper
     */
    protected function getExamSchedule($classId, $subjectId, $branchId, $examId = null)
    {
        $query = ExamSchedule::where('class_id', $classId)
            ->where('subject_id', $subjectId);

        if ($examId) {
            $schedule = (clone $query)->where('exam_id', $examId)
                ->where('branch_id', $branchId)
                ->first();
            if ($schedule) return $schedule;

            $schedule = (clone $query)->where('exam_id', $examId)->first();
            if ($schedule) return $schedule;
        }

        $schedule = (clone $query)->where('branch_id', $branchId)->first();
        if ($schedule) return $schedule;

        return $query->first();
    }

    /**
     * Check if class is Class Ten (High School criteria: MCQ, Written, Practical)
     */
    protected function isClassTen($classId)
    {
        $class = Classes::find($classId);
        if (!$class) return false;
        $name = strtolower(trim($class->class_name));
        return in_array($name, ['ten', 'class ten', '10', 'class 10']);
    }

    /**
     * Calculate letter grade and grade point based on total, full_marks, and pass_marks
     */
    protected function calculateGradeAndPoint($total, $fullMarks = 100.00, $passMarks = 33.00)
    {
        $total = (float)$total;
        $fullMarks = (float)$fullMarks > 0 ? (float)$fullMarks : 100.00;
        $passMarks = (float)$passMarks;

        // পাস মার্কের কম পেলে নিশ্চিত ফেইল (F / 0.00)
        if ($total < $passMarks) {
            return [
                'letter_grade' => 'F',
                'grade_point'  => 0.00,
            ];
        }

        // ফুল মার্কসের সাথে পার্সেন্টেজ হিসাব
        $percentage = ($total / $fullMarks) * 100.0;

        // ডায়নামিক Grade টেবিল সেটআপ থাকলে চেক করা
        $grades = Grade::orderBy('min_mark', 'desc')->get();
        if ($grades->isNotEmpty()) {
            foreach ($grades as $g) {
                if ($percentage >= (float)$g->min_mark) {
                    return [
                        'letter_grade' => $g->grade_name,
                        'grade_point'  => (float)$g->grade_point,
                    ];
                }
            }
        }

        // স্ট্যান্ডার্ড বাংলাদেশ / MACS গ্রেডিং স্কেল ফলব্যাক
        if ($percentage >= 80) {
            return ['letter_grade' => 'A+', 'grade_point' => 5.00];
        } elseif ($percentage >= 70) {
            return ['letter_grade' => 'A',  'grade_point' => 4.00];
        } elseif ($percentage >= 60) {
            return ['letter_grade' => 'A-', 'grade_point' => 3.50];
        } elseif ($percentage >= 50) {
            return ['letter_grade' => 'B',  'grade_point' => 3.00];
        } elseif ($percentage >= 40) {
            return ['letter_grade' => 'C',  'grade_point' => 2.00];
        } elseif ($percentage >= 33) {
            return ['letter_grade' => 'D',  'grade_point' => 1.00];
        } else {
            return ['letter_grade' => 'F',  'grade_point' => 0.00];
        }
    }
}