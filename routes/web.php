<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\UserAccessController;
use App\Http\Controllers\ClassesController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SessionYearController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\StudentAttendanceScheduleController;
use App\Http\Controllers\StaffAttendanceController;
use App\Http\Controllers\IdCardController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\ExamScheduleController;
use App\Http\Controllers\MarkController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\AdmitCardController;
use App\Http\Controllers\SeatPlanController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\ClassRoutineController;
use App\Http\Controllers\ExamRoutineController;
use App\Http\Controllers\FeeSetupController;
use App\Http\Controllers\FeeCollectionController;
use App\Http\Controllers\FeeInvoiceController;
use App\Http\Controllers\FeeReportController;
use App\Http\Controllers\AdmissionFeeReportController;
use App\Http\Controllers\AdmissionFeeStructureController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\ExpenseVendorController;
use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\ClassWiseFinancialReportController;
use App\Http\Controllers\PayableManagementController;
use App\Http\Controllers\VendorPaymentController;

// =======================================================
// Public / Auth Entry Routes
// =======================================================
Route::get('/login', function () {
    return view('auth.login');
})->middleware(['guest', 'no-cache'])->name('login');

Route::get('/csrf-token', function () {
    return response()->json([
        'token' => csrf_token(),
    ]);
})->middleware(['no-cache', 'throttle:60,1'])->name('csrf.token');

Route::get('/tyro-login', function () {
    return redirect()->route('login');
})->name('tyro-login.login');

if (!config('tyro-login.registration.enabled', false)) {
    Route::match(['GET', 'POST'], '/register', [UserAccessController::class, 'registrationDisabled'])
        ->name('tyro-login.register.disabled');
}

Route::get('/', function () {
    return redirect()->route('dashboard.dashboard');
});

// =======================================================
// Dashboard Entry Routes (All Authorized 5-Tier Roles)
// =======================================================
Route::middleware(['auth', 'macs.permission:dashboard.view'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.dashboard');
    Route::get('admin', [DashboardController::class, 'index'])->name('tyro-dashboard.index');
});

// =======================================================
// Shared Read-Only AJAX Reference Lookups (Non-Sensitive School Structure Dropdowns)
// Mutations (POST/PUT/DELETE) remain strictly gated under each module's `.manage` permission below.
// =======================================================
$sharedLookupPerms = 'dashboard.view|students.view|students.create|students.edit|students.promotion|attendance.view|attendance.report.view|id_cards.manage|exams.view|exam_routine.view|exam_schedules.view|admit_cards.manage|seat_plans.manage|marks.entry|results.view|tabulation.view|certificates.manage|teachers.view|staff_attendance.view|sms.notice.view|academic.classes.view|academic.classes.manage|academic.routine.view|academic.sections.manage|academic.shifts.manage|academic.sessions.view|academic.sessions.manage|academic.branches.manage|academic.subjects.manage|fees.collection.view|fees.setup.view|fees.invoices.generate|fees.admission_structures.manage|reports.class_wise.view|reports.admission.view';

Route::middleware(['auth', "macs.permission:{$sharedLookupPerms}"])->group(function () {
    Route::get('ajax/classes', [ClassesController::class, 'index'])->name('ajax.classes.index');
    Route::get('ajax/sections', [SectionController::class, 'index'])->name('ajax.sections.index');
    Route::get('ajax/shifts', [ShiftController::class, 'index'])->name('ajax.shifts.index');
    Route::get('ajax/sessions', [SessionYearController::class, 'index'])->name('ajax.sessions.index');
    Route::get('ajax/branches', [BranchController::class, 'index'])->name('ajax.branches.index');
    Route::get('ajax/subjects', [SubjectController::class, 'index'])->name('ajax.subjects.index');
});

// =======================================================
// Academic Setup Routes (Classes, Sections, Shifts, Sessions, Branches, Subjects, Grades, Routine)
// =======================================================
Route::middleware(['auth'])->group(function () {
    // Classes
    Route::get('/classes', fn () => view('pages.classes.index'))
        ->middleware('macs.permission:academic.classes.view|academic.classes.manage')
        ->name('classes.index');

    Route::middleware('macs.permission:academic.classes.manage')->group(function () {
        Route::post('ajax/classes', [ClassesController::class, 'store'])->name('classes.store');
        Route::get('ajax/classes/{class}', [ClassesController::class, 'show'])->name('classes.show');
        Route::match(['PUT', 'PATCH'], 'ajax/classes/{class}', [ClassesController::class, 'update'])->name('classes.update');
        Route::delete('ajax/classes/{class}', [ClassesController::class, 'destroy'])->name('classes.destroy');
    });

    // Sections
    Route::middleware('macs.permission:academic.sections.manage')->group(function () {
        Route::get('/sections', fn () => view('pages.sections.index'))->name('sections.index');
        Route::post('ajax/sections', [SectionController::class, 'store'])->name('sections.store');
        Route::get('ajax/sections/{section}', [SectionController::class, 'show'])->name('sections.show');
        Route::get('ajax/sections/{section}/edit', [SectionController::class, 'edit'])->name('sections.edit');
        Route::match(['PUT', 'PATCH'], 'ajax/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
        Route::delete('ajax/sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');
    });

    // Shifts
    Route::middleware('macs.permission:academic.shifts.manage')->group(function () {
        Route::get('/shifts', fn () => view('pages.shifts.index'))->name('shifts.index');
        Route::post('ajax/shifts', [ShiftController::class, 'store'])->name('shifts.store');
        Route::get('ajax/shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
        Route::get('ajax/shifts/{shift}/edit', [ShiftController::class, 'edit'])->name('shifts.edit');
        Route::match(['PUT', 'PATCH'], 'ajax/shifts/{shift}', [ShiftController::class, 'update'])->name('shifts.update');
        Route::delete('ajax/shifts/{shift}', [ShiftController::class, 'destroy'])->name('shifts.destroy');
    });

    // Sessions
    Route::get('/sessions', fn () => view('pages.sessions.index'))
        ->middleware('macs.permission:academic.sessions.view|academic.sessions.manage')
        ->name('sessions.index');

    Route::middleware('macs.permission:academic.sessions.manage')->group(function () {
        Route::post('ajax/sessions/{id}/copy-fees', [SessionYearController::class, 'copyFees'])->name('sessions.copy_fees');
        Route::post('ajax/sessions/{id}/generate-annual-fees', [SessionYearController::class, 'generateAnnualFees']);
        Route::post('ajax/sessions', [SessionYearController::class, 'store'])->name('sessions.store');
        Route::get('ajax/sessions/{session}', [SessionYearController::class, 'show'])->name('sessions.show');
        Route::get('ajax/sessions/{session}/edit', [SessionYearController::class, 'edit'])->name('sessions.edit');
        Route::match(['PUT', 'PATCH'], 'ajax/sessions/{session}', [SessionYearController::class, 'update'])->name('sessions.update');
        Route::delete('ajax/sessions/{session}', [SessionYearController::class, 'destroy'])->name('sessions.destroy');
    });

    // Branches
    Route::middleware('macs.permission:academic.branches.manage')->group(function () {
        Route::get('/branches', fn () => view('pages.branches.index'))->name('branches.index');
        Route::post('ajax/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::get('ajax/branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
        Route::get('ajax/branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
        Route::match(['PUT', 'PATCH'], 'ajax/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::delete('ajax/branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
    });

    // Subjects
    Route::middleware('macs.permission:academic.subjects.manage')->group(function () {
        Route::get('/subject/add', fn () => view('pages.subjects.add'))->name('subject.add');
        Route::get('/subjects', fn () => view('pages.subjects.index'))->name('subjects.index');
        Route::post('ajax/subjects', [SubjectController::class, 'store'])->name('subjects.store');
        Route::get('ajax/subjects/{subject}', [SubjectController::class, 'show'])->name('subjects.show');
        Route::get('ajax/subjects/{subject}/edit', [SubjectController::class, 'edit'])->name('subjects.edit');
        Route::match(['PUT', 'PATCH'], 'ajax/subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
        Route::delete('ajax/subjects/{subject}', [SubjectController::class, 'destroy'])->name('subjects.destroy');
        Route::get('/subjects/{id}/edit', [SubjectController::class, 'edit']);
        Route::put('/subjects/{id}', [SubjectController::class, 'update']);
    });

    // Grades
    Route::prefix('grades')->name('grades.')->middleware('macs.permission:academic.grades.manage')->group(function () {
        Route::get('/', [GradeController::class, 'index'])->name('index');
        Route::post('/store', [GradeController::class, 'store'])->name('store');
        Route::delete('/{id}', [GradeController::class, 'destroy'])->name('destroy');
    });

    // Class Routine
    Route::prefix('routine')->name('routine.')->group(function () {
        Route::middleware('macs.permission:academic.routine.view|academic.routine.manage')->group(function () {
            Route::get('/', [ClassRoutineController::class, 'index'])->name('index');
            Route::get('/get', [ClassRoutineController::class, 'getRoutine'])->name('get');
        });
        Route::middleware('macs.permission:academic.routine.manage')->group(function () {
            Route::post('/store', [ClassRoutineController::class, 'store'])->name('store');
            Route::delete('/destroy/{id}', [ClassRoutineController::class, 'destroy'])->name('destroy');
            Route::put('/update/{id}', [ClassRoutineController::class, 'update'])->name('update');
        });
    });
});

// =======================================================
// Student Management Routes
// =======================================================
Route::middleware(['auth'])->group(function () {
    // Student Blade Views
    Route::prefix('student')->name('student.')->group(function () {
        Route::get('/admission', fn () => view('pages.students.admission'))
            ->middleware('macs.permission:students.create')
            ->name('admission');

        Route::get('/view/{id}', fn ($id) => view('pages.students.view', compact('id')))
            ->middleware('macs.permission:students.view')
            ->name('view');

        Route::get('/edit/{id}', fn ($id) => view('pages.students.edit', compact('id')))
            ->middleware('macs.permission:students.edit')
            ->name('edit');

        Route::get('/promotion', [StudentController::class, 'promotionPage'])
            ->middleware('macs.permission:students.promotion')
            ->name('promotion');
    });

    // Student List Page
    Route::get('/students', fn () => view('pages.students.index'))
        ->middleware('macs.permission:students.view')
        ->name('students.index');

    // Custom Student AJAX Endpoints (placed BEFORE resource wildcard `{student}`)
    Route::get('/ajax/students/promotion-target-info', [StudentController::class, 'getPromotionTargetInfo'])
        ->middleware('macs.permission:students.promotion')
        ->name('students.promotion.target-info');
    Route::get('/ajax/students/promotion-list', [StudentController::class, 'getStudentsForPromotion'])
        ->middleware('macs.permission:students.promotion')
        ->name('students.promotion.list');
    Route::post('/ajax/students/promote', [StudentController::class, 'promoteStudents'])
        ->middleware('macs.permission:students.promotion')
        ->name('students.promote');

    Route::get('/ajax/students/detect', [StudentController::class, 'detectStudentInfo'])
        ->middleware('macs.permission:students.view|students.create|students.edit|fees.collection.view')
        ->name('students.detect');
    Route::get('/ajax/students/next-serial', [StudentController::class, 'getNextSerial'])
        ->middleware('macs.permission:students.create|students.edit')
        ->name('students.next-serial');
    Route::get('/ajax/students/areas', [StudentController::class, 'getAreas'])
        ->middleware('macs.permission:students.view|students.create|students.edit')
        ->name('students.areas');

    Route::middleware('macs.permission:students.rfid_sync')->group(function () {
        Route::get('/ajax/students/scan-card', [StudentController::class, 'scanRfidCard'])->name('students.scan-card');
        Route::post('/ajax/students/{id}/sync-card', [StudentController::class, 'syncRfidCard'])->name('students.sync-card');
        Route::post('/ajax/students/{id}/push-to-device', [StudentController::class, 'pushToDevice'])->name('students.push-to-device');
        Route::post('/ajax/students/bulk-sync-cards', [StudentController::class, 'bulkSyncRfidCards'])->name('students.bulk-sync-cards');
    });

    Route::middleware('macs.permission:students.export')->group(function () {
        Route::get('/ajax/students/export-excel', [StudentController::class, 'exportExcel'])->name('students.export.excel');
        Route::get('/ajax/students/export-pdf', [StudentController::class, 'exportPDF'])->name('students.export.pdf');
    });

    Route::middleware('macs.permission:students.custom_fees')->group(function () {
        Route::get('/ajax/students/{id}/custom-fees', [StudentController::class, 'getCustomFees'])->name('students.custom-fees.index');
        Route::post('/ajax/students/{id}/custom-fees', [StudentController::class, 'saveCustomFee'])->name('students.custom-fees.store');
    });

    Route::middleware('macs.permission:students.status_manage')->group(function () {
        Route::get('/ajax/students/{id}/discontinuation-preview', [StudentController::class, 'previewDiscontinuation'])->name('students.discontinuation.preview');
        Route::post('/ajax/students/{id}/discontinue-reconcile', [StudentController::class, 'discontinueAndReconcile'])->name('students.discontinue.reconcile');
        Route::post('/ajax/students/{id}/reactivate', [StudentController::class, 'reactivateStudent'])->name('students.reactivate');
        Route::post('/ajax/students/{id}/toggle-status', [StudentController::class, 'toggleStatus'])->name('students.toggle-status');
    });

    Route::post('/ajax/invoices/{id}/restore', [FeeInvoiceController::class, 'restoreInvoice'])
        ->middleware('macs.permission:fees.invoice.restore')
        ->name('invoices.restore_ajax');

    Route::get('/ajax/admission-structures/active', [AdmissionFeeStructureController::class, 'activeForScope'])
        ->middleware('macs.permission:students.create|fees.admission_structures.manage|fees.invoices.generate')
        ->name('ajax.admission.structures.active');

    // Student AJAX CRUD Resource (granular per action, preserving exact route names & `{student}` parameter)
    Route::get('ajax/students', [StudentController::class, 'index'])
        ->middleware('macs.permission:students.view')
        ->name('ajax.students.index');
    Route::post('ajax/students', [StudentController::class, 'store'])
        ->middleware('macs.permission:students.create')
        ->name('students.store');
    Route::get('ajax/students/{student}', [StudentController::class, 'show'])
        ->middleware('macs.permission:students.view|students.edit')
        ->name('students.show');
    Route::get('ajax/students/{student}/edit', [StudentController::class, 'edit'])
        ->middleware('macs.permission:students.edit')
        ->name('students.edit');
    Route::match(['PUT', 'PATCH'], 'ajax/students/{student}', [StudentController::class, 'update'])
        ->middleware('macs.permission:students.edit')
        ->name('students.update');
    Route::delete('ajax/students/{student}', [StudentController::class, 'destroy'])
        ->middleware('macs.permission:students.delete')
        ->name('students.destroy');

    // ID Card Generation
    Route::middleware('macs.permission:id_cards.manage')->group(function () {
        Route::get('/id-cards', [IdCardController::class, 'index'])->name('id-cards.index');
        Route::post('/id-cards/generate', [IdCardController::class, 'generatePDF'])->name('id-cards.generate');
    });
});

// =======================================================
// Attendance Management Routes (Student & Staff)
// =======================================================
Route::middleware(['auth'])->group(function () {
    // Topbar Biometric Machine Device Status
    Route::get('/ajax/attendance/device-status', [AttendanceController::class, 'getDeviceStatus'])
        ->middleware('macs.permission:dashboard.device_status|attendance.sync|staff_attendance.sync')
        ->name('attendance.device-status');

    // Daily Student Attendance
    Route::middleware('macs.permission:attendance.view')->group(function () {
        Route::get('/attendance', fn () => view('pages.attendance.index'))->name('attendance.index');
        Route::get('/ajax/attendance/students', [AttendanceController::class, 'getStudents']);
        Route::get('/ajax/attendance/recent', [AttendanceController::class, 'getRecentLogs']);
    });

    Route::get('/ajax/attendance/effective-schedule', [StudentAttendanceScheduleController::class, 'effectiveSchedule'])
        ->middleware('macs.permission:attendance.view|attendance.schedules.manage')
        ->name('attendance.effective-schedule');

    Route::post('/ajax/attendance/sync-biometric', [AttendanceController::class, 'syncBiometric'])
        ->middleware('macs.permission:attendance.sync');

    // Dynamic Student Attendance Schedules
    Route::prefix('attendance/schedules')->name('attendance.schedules.')->middleware('macs.permission:attendance.schedules.manage')->group(function () {
        Route::get('/', [StudentAttendanceScheduleController::class, 'index'])->name('index');
        Route::post('/', [StudentAttendanceScheduleController::class, 'store'])->name('store');
        Route::put('/{schedule}', [StudentAttendanceScheduleController::class, 'update'])->name('update');
        Route::post('/{schedule}/toggle', [StudentAttendanceScheduleController::class, 'toggleStatus'])->name('toggle');
        Route::delete('/{schedule}', [StudentAttendanceScheduleController::class, 'destroy'])->name('destroy');
    });

    // Attendance Report
    Route::middleware('macs.permission:attendance.report.view')->group(function () {
        Route::get('/attendance/report', [AttendanceController::class, 'reportIndex'])->name('attendance.report');
        Route::get('/ajax/attendance/report-data', [AttendanceController::class, 'getReportData'])->name('attendance.report.data');
    });
    Route::get('/attendance/report/export', [AttendanceController::class, 'exportReport'])
        ->middleware('macs.permission:attendance.report.export')
        ->name('attendance.report.export');

    // Staff Biometric Attendance
    Route::middleware('macs.permission:staff_attendance.view')->group(function () {
        Route::get('/staff-attendance', [StaffAttendanceController::class, 'index'])->name('staff-attendance.index');
        Route::get('/staff-attendance/print', [StaffAttendanceController::class, 'print'])->name('staff-attendance.print');
        Route::get('/staff-attendance/export', [StaffAttendanceController::class, 'export'])->name('staff-attendance.export');
        Route::get('/ajax/staff-attendance/daily-data', [StaffAttendanceController::class, 'dailyData'])->name('staff-attendance.daily-data');
    });
    Route::middleware('macs.permission:staff_attendance.sync')->group(function () {
        Route::post('/ajax/staff-attendance/sync', [StaffAttendanceController::class, 'sync'])->name('staff-attendance.sync');
        Route::post('/ajax/staff-attendance/simulate', [StaffAttendanceController::class, 'simulate'])->name('staff-attendance.simulate');
    });
});

// =======================================================
// Teachers & Staffs Management Routes (Option 1B: URL rename + internal names preserved)
// =======================================================
Route::middleware(['auth'])->group(function () {
    // Primary Teachers & Staffs URLs
    Route::get('/teachers-staffs', [TeacherController::class, 'indexPage'])
        ->middleware('macs.permission:teachers.view')
        ->name('teachers.index');

    Route::get('/teachers-staffs/add', [TeacherController::class, 'createPage'])
        ->middleware('macs.permission:teachers.create')
        ->name('teacher.add');

    Route::get('/teachers-staffs/{id}', [TeacherController::class, 'viewPage'])
        ->whereNumber('id')
        ->middleware('macs.permission:teachers.view')
        ->name('teacher.view');

    Route::get('/teachers-staffs/{id}/edit', [TeacherController::class, 'editPage'])
        ->whereNumber('id')
        ->middleware('macs.permission:teachers.edit')
        ->name('teacher.edit');

    // Legacy URL Redirects (preserve bookmarks without breaking RBAC or route names)
    Route::redirect('/teachers', '/teachers-staffs', 301);
    Route::redirect('/teacher/add', '/teachers-staffs/add', 301);
    Route::get('/teacher/view/{id}', static fn (string $id) => redirect("/teachers-staffs/{$id}", 301))
        ->whereNumber('id');
    Route::get('/teacher/edit/{id}', static fn (string $id) => redirect("/teachers-staffs/{$id}/edit", 301))
        ->whereNumber('id');

    // AJAX / JSON Endpoints (kept intact for backwards compatibility & tests)
    Route::get('ajax/teachers', [TeacherController::class, 'index'])
        ->middleware('macs.permission:teachers.view')
        ->name('ajax.teachers.index');
    Route::post('ajax/teachers', [TeacherController::class, 'store'])
        ->middleware('macs.permission:teachers.create')
        ->name('teachers.store');
    Route::get('ajax/teachers/{teacher}', [TeacherController::class, 'show'])
        ->middleware('macs.permission:teachers.view|teachers.edit')
        ->name('teachers.show');
    Route::match(['PUT', 'PATCH'], 'ajax/teachers/{teacher}', [TeacherController::class, 'update'])
        ->middleware('macs.permission:teachers.edit')
        ->name('teachers.update');
    Route::delete('ajax/teachers/{teacher}', [TeacherController::class, 'destroy'])
        ->middleware('macs.permission:teachers.delete')
        ->name('teachers.destroy');
    Route::post('/ajax/teachers/{id}/push-to-device', [TeacherController::class, 'pushToDevice'])
        ->middleware('macs.permission:teachers.edit')
        ->name('teachers.push-to-device');
});

// =======================================================
// Exam, Marks, Results, Tabulation & Certificates Routes
// =======================================================
Route::middleware(['auth'])->group(function () {
    // Exams
    Route::prefix('exams')->name('exams.')->group(function () {
        Route::get('/', [ExamController::class, 'index'])
            ->middleware('macs.permission:exams.view|exams.manage')
            ->name('index');
        Route::middleware('macs.permission:exams.manage')->group(function () {
            Route::post('/store', [ExamController::class, 'store'])->name('store');
            Route::delete('/{id}', [ExamController::class, 'destroy'])->name('destroy');
        });
    });

    // Exam Routine
    Route::prefix('exam-routine')->name('exam-routine.')->group(function () {
        Route::middleware('macs.permission:exam_routine.view|exam_routine.manage')->group(function () {
            Route::get('/', [ExamRoutineController::class, 'index'])->name('index');
            Route::get('/list', [ExamRoutineController::class, 'listRoutines'])->name('list');
            Route::get('/get', [ExamRoutineController::class, 'getRoutine'])->name('get');
            Route::get('/students-by-class', [ExamRoutineController::class, 'getStudentsByClass'])->name('students-by-class');
        });
        Route::middleware('macs.permission:exam_routine.manage')->group(function () {
            Route::post('/store', [ExamRoutineController::class, 'store'])->name('store');
            Route::put('/update/{id}', [ExamRoutineController::class, 'update'])->name('update');
            Route::delete('/destroy/{id}', [ExamRoutineController::class, 'destroy'])->name('destroy');
            Route::post('/bulk-destroy', [ExamRoutineController::class, 'bulkDestroy'])->name('bulk-destroy');
        });
    });

    // Exam Schedules / Setup
    Route::prefix('exam-schedules')->name('exam-schedules.')->group(function () {
        Route::get('/', [ExamScheduleController::class, 'index'])
            ->middleware('macs.permission:exam_schedules.view|exam_schedules.manage')
            ->name('index');
        Route::middleware('macs.permission:exam_schedules.manage')->group(function () {
            Route::post('/store', [ExamScheduleController::class, 'store'])->name('store');
            Route::delete('/{id}', [ExamScheduleController::class, 'destroy'])->name('destroy');
        });
    });

    // Admit Cards
    Route::prefix('admit-cards')->name('admit-cards.')->middleware('macs.permission:admit_cards.manage')->group(function () {
        Route::get('/', [AdmitCardController::class, 'index'])->name('index');
        Route::post('/generate', [AdmitCardController::class, 'generate'])->name('generate');
    });

    // Seat Plans
    Route::prefix('seat-plans')->name('seat-plans.')->middleware('macs.permission:seat_plans.manage')->group(function () {
        Route::get('/', [SeatPlanController::class, 'index'])->name('index');
        Route::post('/generate', [SeatPlanController::class, 'generate'])->name('generate');
    });

    // Marks Entry
    Route::prefix('marks')->name('marks.')->middleware('macs.permission:marks.entry')->group(function () {
        Route::get('/', [MarkController::class, 'index'])->name('index');
        Route::post('/store-ajax', [MarkController::class, 'storeAjax'])->name('store.ajax');
    });

    // Results & Marksheets
    Route::prefix('results')->name('results.')->middleware('macs.permission:results.view')->group(function () {
        Route::get('/', [ResultController::class, 'index'])->name('index');
        Route::get('/generate', fn () => redirect()->route('results.index'));
        Route::post('/generate', [ResultController::class, 'generate'])->name('generate');
    });

    // Tabulation Sheet
    Route::middleware('macs.permission:tabulation.view')->group(function () {
        Route::get('/tabulation', [ResultController::class, 'tabulationIndex'])->name('results.tabulation');
        Route::post('/tabulation/generate', [ResultController::class, 'tabulationGenerate'])->name('results.tabulation.generate');
        Route::post('/tabulation/combined/generate', [ResultController::class, 'tabulationCombinedGenerate'])->name('results.tabulation.combined.generate');
    });

    // Certificates
    Route::middleware('macs.permission:certificates.manage')->group(function () {
        Route::get('/certificates', [CertificateController::class, 'index'])->name('certificates.index');
        Route::get('/ajax/certificates/students', [CertificateController::class, 'getStudents'])->name('certificates.students');
        Route::post('/certificates/generate', [CertificateController::class, 'generate'])->name('certificates.generate');
    });
});

// =======================================================
// SMS Management Routes
// =======================================================
Route::prefix('sms')->name('sms.')->middleware(['auth'])->group(function () {
    Route::middleware('macs.permission:sms.notice.view|sms.notice.send')->group(function () {
        Route::get('/general-notice', [SmsController::class, 'generalNotice'])->name('general-notice');
        Route::match(['GET', 'POST'], '/general-notice/recipient-summary', [SmsController::class, 'recipientSummary'])->name('general-notice.recipient-summary');
        Route::match(['GET', 'POST'], '/general-notice/preview-recipients', [SmsController::class, 'previewRecipients'])->name('general-notice.preview-recipients');
        Route::get('/general-notice/schedules', [SmsController::class, 'listSchedules'])->name('general-notice.schedules');
    });

    Route::middleware('macs.permission:sms.notice.send')->group(function () {
        Route::post('/general-notice/send', [SmsController::class, 'sendGeneralNotice'])->name('general-notice.send');
        Route::post('/general-notice/schedule', [SmsController::class, 'storeSchedule'])->name('general-notice.schedule.store');
        Route::put('/general-notice/schedules/{id}', [SmsController::class, 'updateSchedule'])->name('general-notice.schedules.update');
        Route::put('/general-notice/schedule/{id}', [SmsController::class, 'updateSchedule'])->name('general-notice.schedule.update');
        Route::post('/general-notice/schedules/{id}/cancel', [SmsController::class, 'cancelSchedule'])->name('general-notice.schedules.cancel');
        Route::post('/general-notice/schedule/{id}/cancel', [SmsController::class, 'cancelSchedule'])->name('general-notice.schedule.cancel');
    });

    Route::middleware('macs.permission:sms.report.view')->group(function () {
        Route::get('/report', [SmsController::class, 'report'])->name('report');
        Route::get('/report/print-data', [SmsController::class, 'reportPrintData'])->name('report.print-data');
        Route::get('/ajax/report-print-data', [SmsController::class, 'reportPrintData'])->name('report.ajax-print-data');
    });
});

// =======================================================
// Accounts & Finance — Fees, Receipts, Admission Structures & Fee Reports
// =======================================================
Route::prefix('fees')->name('fees.')->middleware(['auth'])->group(function () {
    // Fee Categories
    Route::middleware('macs.permission:fees.categories.manage')->group(function () {
        Route::get('/categories', [FeeSetupController::class, 'categoryIndex'])->name('categories.index');
        Route::post('/categories', [FeeSetupController::class, 'categoryStore'])->name('categories.store');
        Route::get('/categories/{id}/edit', [FeeSetupController::class, 'categoryEdit'])->name('categories.edit');
        Route::put('/categories/{id}', [FeeSetupController::class, 'categoryUpdate'])->name('categories.update');
        Route::delete('/categories/{id}', [FeeSetupController::class, 'categoryDestroy'])->name('categories.destroy');
    });

    // Fee Setups (View vs Manage / Clone / Bulk Matrix)
    Route::get('/setup', [FeeSetupController::class, 'setupIndex'])
        ->middleware('macs.permission:fees.setup.view|fees.setup.manage')
        ->name('setup.index');

    Route::middleware('macs.permission:fees.setup.manage')->group(function () {
        Route::post('/setup', [FeeSetupController::class, 'setupStore'])->name('setup.store');
        Route::get('/setup/copy-preview', [FeeSetupController::class, 'setupCopyPreview'])->name('setup.copy_preview');
        Route::post('/setup/copy-from-session', [FeeSetupController::class, 'setupCopyFromSession'])->name('setup.copy_from_session');
        Route::get('/setup/matrix-data', [FeeSetupController::class, 'setupMatrixData'])->name('setup.matrix_data');
        Route::post('/setup/bulk-matrix', [FeeSetupController::class, 'setupBulkMatrix'])->name('setup.bulk_matrix');
        Route::put('/setup/{id}', [FeeSetupController::class, 'setupUpdate'])->name('setup.update');
        Route::delete('/setup/{id}', [FeeSetupController::class, 'setupDestroy'])->name('setup.destroy');
        Route::get('/monthly-reconciliation/preview', [FeeSetupController::class, 'monthlyReconciliationPreview'])->name('monthly_reconciliation.preview');
        Route::post('/monthly-reconciliation/execute', [FeeSetupController::class, 'monthlyReconciliationExecute'])->name('monthly_reconciliation.execute');
    });

    // Fee Collection
    Route::get('/collection', [FeeCollectionController::class, 'index'])
        ->middleware('macs.permission:fees.collection.view|fees.collection.collect')
        ->name('collection.index');

    Route::middleware('macs.permission:fees.collection.collect')->group(function () {
        Route::post('/collection', [FeeCollectionController::class, 'store'])->name('collection.store');
        Route::post('/collection/bulk', [FeeCollectionController::class, 'bulkStore'])->name('collection.bulk_store');
        Route::post('/collection/bulk-students', [FeeCollectionController::class, 'bulkStudentsStore'])->name('collection.bulk_students_store');
    });

    Route::middleware('macs.permission:fees.invoice.adjust')->group(function () {
        Route::post('/custom-fee/update-inline', [FeeCollectionController::class, 'updateCustomFeeAjax'])->name('custom_fee.update_inline');
        Route::post('/invoice/adjust', [FeeCollectionController::class, 'adjustInvoiceFee'])->name('invoice.adjust');
    });

    Route::middleware('macs.permission:fees.invoice.fine_manage')->group(function () {
        Route::post('/invoice/{invoice}/late-fine', [FeeCollectionController::class, 'addManualLateFine'])->name('invoice.late_fine');
        Route::post('/invoice/{invoice}/waive-fine', [FeeCollectionController::class, 'waiveLateFine'])->name('invoice.waive_fine');
    });

    Route::post('/invoice/{id}/restore', [FeeInvoiceController::class, 'restoreInvoice'])
        ->middleware('macs.permission:fees.invoice.restore')
        ->name('invoice.restore');

    // Generate Invoices
    Route::middleware('macs.permission:fees.invoices.generate')->group(function () {
        Route::get('/invoice/generate', [FeeInvoiceController::class, 'index'])->name('invoice.generate');
        Route::post('/invoice/generate', [FeeInvoiceController::class, 'generate'])->name('invoice.store');
        Route::post('/invoice/admission/{student_id}', [FeeInvoiceController::class, 'generateAdmission'])->name('invoice.admission.generate');
    });

    // Admission Fee Structures
    Route::middleware('macs.permission:fees.admission_structures.manage')->group(function () {
        Route::get('/admission-structures', [AdmissionFeeStructureController::class, 'index'])->name('admission.structures.index');
        Route::post('/admission-structures', [AdmissionFeeStructureController::class, 'store'])->name('admission.structures.store');
        Route::put('/admission-structures/{id}', [AdmissionFeeStructureController::class, 'update'])->name('admission.structures.update');
        Route::post('/admission-structures/{id}/activate', [AdmissionFeeStructureController::class, 'activate'])->name('admission.structures.activate');
        Route::post('/admission-structures/{id}/deactivate', [AdmissionFeeStructureController::class, 'deactivate'])->name('admission.structures.deactivate');
        Route::post('/admission-structures/{id}/clone-promoted', [AdmissionFeeStructureController::class, 'clonePromoted'])->name('admission.structures.clone_promoted');
        Route::get('/admission-structures/promoted-invoices/preview', [AdmissionFeeStructureController::class, 'previewAllPromotedInvoices'])->name('admission.structures.promoted_invoices.preview_all');
        Route::post('/admission-structures/promoted-invoices/generate', [AdmissionFeeStructureController::class, 'generateAllPromotedInvoices'])->name('admission.structures.promoted_invoices.generate_all');
        Route::get('/admission-structures/{id}/promoted-invoices/preview', [AdmissionFeeStructureController::class, 'previewPromotedInvoices'])->whereNumber('id')->name('admission.structures.promoted_invoices.preview');
        Route::post('/admission-structures/{id}/promoted-invoices/generate', [AdmissionFeeStructureController::class, 'generatePromotedInvoices'])->whereNumber('id')->name('admission.structures.promoted_invoices.generate');
        Route::delete('/admission-structures/{id}', [AdmissionFeeStructureController::class, 'destroy'])->name('admission.structures.destroy');
    });

    Route::post('/admission-structures/discount-preview', [AdmissionFeeStructureController::class, 'discountPreview'])
        ->middleware('macs.permission:fees.discount.grant|fees.admission_structures.manage')
        ->name('admission.structures.discount_preview');

    // POS Receipts & Payments List
    Route::middleware('macs.permission:fees.payments.view|fees.collection.collect')->group(function () {
        Route::get('/invoice/{id}/pos-print', [FeeInvoiceController::class, 'printPos'])->name('invoice.pos_print');
        Route::get('/receipt/{receipt_no}/pos-print', [FeeCollectionController::class, 'printBulkPos'])->name('receipt.pos_print');
        Route::get('/receipt/{receipt_no}/pos-print-individual', [FeeCollectionController::class, 'printBulkIndividualPos'])->name('receipt.pos_print_individual');
        Route::get('/payments', [FeeCollectionController::class, 'paymentsIndex'])->name('payments.index');
        Route::post('/payments/print-selected', [FeeCollectionController::class, 'printSelectedIndividualPos'])->name('payments.print_selected');
    });

    Route::post('/payments/{id}/reverse', [FeeCollectionController::class, 'reversePayment'])
        ->middleware('macs.permission:fees.payments.reverse')
        ->name('payments.reverse');

    // Fee & Admission Reports
    Route::get('/reports', [FeeReportController::class, 'index'])
        ->middleware('macs.permission:reports.fee_collections.view')
        ->name('reports.index');

    Route::get('/reports/summary', [FeeReportController::class, 'summaryReport'])
        ->middleware('macs.permission:reports.category_summary.view')
        ->name('reports.summary');

    Route::middleware('macs.permission:reports.admission.view')->group(function () {
        Route::get('/admission-reports', [AdmissionFeeReportController::class, 'index'])->name('admission.reports.index');
        Route::get('/admission-reports/data', [AdmissionFeeReportController::class, 'data'])->name('admission.reports.data');
        Route::get('/admission-reports/print', [AdmissionFeeReportController::class, 'printReport'])->name('admission.reports.print');
        Route::get('/admission-reports/export-excel', [AdmissionFeeReportController::class, 'exportExcel'])->name('admission.reports.export_excel');
    });
});

// =======================================================
// Stock Inventory Routes
// =======================================================
Route::middleware(['auth'])->group(function () {
    Route::middleware('macs.permission:inventory.view|inventory.manage')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/ajax/inventory/items', [InventoryController::class, 'getItemsAjax']);
        Route::get('/ajax/inventory/logs', [InventoryController::class, 'getLogsAjax']);
    });

    Route::middleware('macs.permission:inventory.manage')->group(function () {
        Route::post('/ajax/inventory/items', [InventoryController::class, 'storeItemAjax']);
        Route::delete('/ajax/inventory/items/{id}', [InventoryController::class, 'deleteItemAjax']);
        Route::post('/ajax/inventory/adjust', [InventoryController::class, 'adjustStockAjax']);
    });
});

// =======================================================
// Accounts & Finance — Expenses, Payables, Vendor Payments & Financial Reports
// =======================================================
Route::middleware(['auth'])->group(function () {
    Route::get('/expenses/{id}/receipt', [ExpenseReceiptController::class, 'viewReceipt'])
        ->middleware('macs.permission:expenses.view|expenses.create|expenses.edit')
        ->name('expenses.receipt.view');

    Route::prefix('accounts')->name('accounts.')->group(function () {
        // Expense Categories
        Route::middleware('macs.permission:expenses.categories.manage')->group(function () {
            Route::get('/categories', [ExpenseCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [ExpenseCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{id}', [ExpenseCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{id}', [ExpenseCategoryController::class, 'destroy'])->name('categories.destroy');
        });
        Route::post('/categories/ajax', [ExpenseCategoryController::class, 'storeAjax'])
            ->middleware('macs.permission:expenses.categories.manage|expenses.create')
            ->name('categories.store_ajax');

        // Expense Vendors
        Route::get('/vendors', [ExpenseVendorController::class, 'index'])
            ->middleware('macs.permission:expenses.view|payables.view|vendor_payments.view')
            ->name('vendors.index');
        Route::post('/vendors/ajax', [ExpenseVendorController::class, 'storeAjax'])
            ->middleware('macs.permission:expenses.create|payables.manage|vendor_payments.create')
            ->name('vendors.store_ajax');

        // Expenses CRUD & Voucher Print
        Route::middleware('macs.permission:expenses.view|expenses.create|expenses.edit')->group(function () {
            Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
            Route::get('/expenses/{id}/voucher-print', [ExpenseController::class, 'printVoucher'])->name('expenses.voucher_print');
        });
        Route::post('/expenses', [ExpenseController::class, 'store'])
            ->middleware('macs.permission:expenses.create')
            ->name('expenses.store');
        Route::put('/expenses/{id}', [ExpenseController::class, 'update'])
            ->middleware('macs.permission:expenses.edit')
            ->name('expenses.update');
        Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])
            ->middleware('macs.permission:expenses.delete')
            ->name('expenses.destroy');

        // Payables & Vendor Ledgers
        Route::middleware('macs.permission:payables.view|payables.manage')->group(function () {
            Route::get('/payables', [PayableManagementController::class, 'index'])->name('payables.index');
            Route::get('/payables/vendors/{id}/ledger', [PayableManagementController::class, 'ledger'])->name('payables.ledger');
            Route::get('/payables/vendors/{id}/ledger/print', [PayableManagementController::class, 'printLedger'])->name('payables.ledger_print');
        });
        Route::post('/payables/opening-balance', [PayableManagementController::class, 'storeOpeningBalance'])
            ->middleware('macs.permission:payables.manage')
            ->name('payables.opening_balance.store');

        // Vendor Payments
        Route::middleware('macs.permission:vendor_payments.view|vendor_payments.create')->group(function () {
            Route::get('/vendor-payments', [VendorPaymentController::class, 'index'])->name('vendor-payments.index');
            Route::get('/vendor-payments/bills-ajax/{vendorId}', [VendorPaymentController::class, 'getVendorBillsAjax'])->name('vendor-payments.bills_ajax');
            Route::get('/vendor-payments/create', [VendorPaymentController::class, 'create'])
                ->middleware('macs.permission:vendor_payments.create')
                ->name('vendor-payments.create');
            Route::get('/vendor-payments/{id}', [VendorPaymentController::class, 'show'])->name('vendor-payments.show');
        });
        Route::post('/vendor-payments', [VendorPaymentController::class, 'store'])
            ->middleware('macs.permission:vendor_payments.create')
            ->name('vendor-payments.store');

        // Financial Statement Report
        Route::middleware('macs.permission:reports.financial_statement.view')->group(function () {
            Route::get('/reports', [FinancialReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/print', [FinancialReportController::class, 'printStatement'])->name('reports.print');
        });

        // Class-wise Financial Report
        Route::middleware('macs.permission:reports.class_wise.view')->group(function () {
            Route::get('/reports/class-wise', [ClassWiseFinancialReportController::class, 'index'])->name('reports.class_wise');
            Route::get('/reports/class-wise/print', [ClassWiseFinancialReportController::class, 'printReport'])->name('reports.class_wise_print');
            Route::get('/reports/class-wise/export-excel', [ClassWiseFinancialReportController::class, 'exportExcel'])->name('reports.class_wise_excel');
            Route::get('/reports/class-wise/export-pdf', [ClassWiseFinancialReportController::class, 'exportPdf'])->name('reports.class_wise_pdf');
        });
    });
});

// =======================================================
// MACS Administration — Manual RBAC Users, Per-User Overrides & Roles Matrix
// Overrides Tyro Dashboard's unsafe user/role/privilege routes to enforce strict hierarchy.
// =======================================================
Route::prefix('admin')->middleware(['auth'])->group(function () {
    // Exit impersonation (accessible only when a valid Super Admin impersonator_id is active in session)
    Route::post('/leave-impersonation', [UserAccessController::class, 'leaveImpersonation'])
        ->name('tyro-dashboard.leave-impersonation');

    // Users Management
    Route::prefix('users')->group(function () {
        Route::get('/', [UserAccessController::class, 'usersIndex'])
            ->middleware('macs.permission:admin.users.view|admin.users.manage')
            ->name('tyro-dashboard.users.index');

        Route::get('/create', [UserAccessController::class, 'redirectToUsersIndex'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('tyro-dashboard.users.create');

        Route::post('/', [UserAccessController::class, 'userStore'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('tyro-dashboard.users.store');

        Route::get('/{id}/overrides', [UserAccessController::class, 'userOverridesShow'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('admin.users.overrides.show');

        Route::put('/{id}/overrides', [UserAccessController::class, 'userOverridesUpdate'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('admin.users.overrides.update');

        Route::post('/{id}/login-as', [UserAccessController::class, 'loginAs'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.users.login-as');

        Route::get('/{id}/edit', [UserAccessController::class, 'redirectToUsersIndex'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('tyro-dashboard.users.edit');

        Route::get('/{id}', [UserAccessController::class, 'redirectToUsersIndex'])
            ->middleware('macs.permission:admin.users.view|admin.users.manage')
            ->name('tyro-dashboard.users.show');

        Route::put('/{id}', [UserAccessController::class, 'userUpdate'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('tyro-dashboard.users.update');

        Route::delete('/{id}/2fa', [UserAccessController::class, 'userReset2FA'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('tyro-dashboard.users.2fa.reset');

        Route::delete('/{id}/photo', [UserAccessController::class, 'userDeletePhoto'])
            ->middleware('macs.permission:admin.users.manage')
            ->name('tyro-dashboard.users.photo.delete');

        Route::post('/{id}/suspend', [UserAccessController::class, 'userSuspend'])
            ->middleware('macs.permission:admin.users.suspend')
            ->name('tyro-dashboard.users.suspend');

        Route::post('/{id}/unsuspend', [UserAccessController::class, 'userUnsuspend'])
            ->middleware('macs.permission:admin.users.suspend')
            ->name('tyro-dashboard.users.unsuspend');

        Route::delete('/{id}', [UserAccessController::class, 'userDestroy'])
            ->middleware('macs.permission:admin.users.delete')
            ->name('tyro-dashboard.users.destroy');
    });

    // Roles & Manual Permission Matrix
    Route::prefix('roles')->group(function () {
        Route::get('/', [UserAccessController::class, 'rolesIndex'])
            ->middleware('macs.permission:admin.roles.view|admin.roles.manage')
            ->name('tyro-dashboard.roles.index');

        Route::put('/{id}/permissions', [UserAccessController::class, 'rolePermissionsUpdate'])
            ->middleware('macs.permission:admin.roles.manage')
            ->name('admin.roles.permissions.update');

        Route::get('/create', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.roles.create');
        Route::post('/', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.roles.store');
        Route::get('/{id}', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.roles.show');
        Route::get('/{id}/edit', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.roles.edit');
        Route::put('/{id}', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.roles.update');
        Route::delete('/{id}', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.roles.destroy');
        Route::delete('/{id}/users/{userId}', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.roles.remove-user');
    });

    // Legacy Tyro Privileges routes redirected/locked so rogue `*` privileges cannot be forged
    Route::prefix('privileges')->group(function () {
        Route::get('/', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.privileges.index');
        Route::get('/create', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.privileges.create');
        Route::post('/', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.privileges.store');
        Route::get('/{id}', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.privileges.show');
        Route::get('/{id}/edit', [UserAccessController::class, 'redirectToRolesMatrix'])
            ->middleware('macs.permission:admin.roles.view')
            ->name('tyro-dashboard.privileges.edit');
        Route::put('/{id}', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.privileges.update');
        Route::delete('/{id}', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.privileges.destroy');
        Route::delete('/{id}/roles/{roleId}', [UserAccessController::class, 'blockLegacyMutation'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.privileges.remove-role');
    });

    // Legacy Tyro Audit Logs — Read-only for Super Admin; ALL deletion/flush endpoints permanently immutable (403)
    Route::prefix('audits')->group(function () {
        Route::get('/', [\HasinHayder\TyroDashboard\Http\Controllers\AuditController::class, 'index'])
            ->middleware('macs.super_admin')
            ->name('tyro-dashboard.audits.index');
        Route::post('/bulk-delete', [UserAccessController::class, 'blockAuditDeletion'])
            ->name('tyro-dashboard.audits.bulk-destroy');
        Route::delete('/flush', [UserAccessController::class, 'blockAuditDeletion'])
            ->name('tyro-dashboard.audits.flush');
        Route::delete('/{id}', [UserAccessController::class, 'blockAuditDeletion'])
            ->name('tyro-dashboard.audits.destroy');
    });

    // Super Admin-only Immutable User Activity Logs (strictly read-only: ZERO edit/delete/flush routes)
    Route::prefix('activity-logs')->middleware('macs.super_admin')->name('admin.activity_logs.')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('index');
        Route::get('/export', [ActivityLogController::class, 'export'])->name('export');
        Route::get('/{id}', [ActivityLogController::class, 'show'])->whereNumber('id')->name('show');
    });
});

// =======================================================
// Isolated Public Website Management Module (`/website/*`)
// =======================================================
Route::middleware(['auth'])
    ->prefix('website')
    ->name('website.')
    ->group(base_path('routes/website.php'));
