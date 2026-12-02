<?php

use Illuminate\Support\Facades\Route;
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
use App\Http\Controllers\IdCardController;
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

// Custom Login Page Override
Route::get('/login', function () {
    return view('auth.login');
})->middleware('guest')->name('login');

// ২. Tyro Dashboard এর Error ফিক্স করার জন্য এই রাউটটি যোগ করুন
Route::get('/tyro-login', function () {
    return redirect()->route('login');
})->name('tyro-login.login');

// ১. মেইন ইউআরএল এ গেলে ড্যাশবোর্ডে পাঠাবে
Route::get('/', function () {
    return redirect()->route('dashboard.dashboard');
});

// ২. ড্যাশবোর্ড রাউট (যা কন্ট্রোলার থেকে ডাটা নিয়ে আসবে)
Route::get('dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'roles:editor,admin,super-admin'])
    ->name('dashboard.dashboard');

// ৩. প্যাকেজের /admin ইউআরএল ওভাররাইড করে ডাইরেক্ট স্কুল ড্যাশবোর্ড দেখাবে
Route::get('admin', [DashboardController::class, 'index'])
    ->middleware(['auth', 'roles:editor,admin,super-admin'])
    ->name('tyro-dashboard.index');

// Tyro Dashboard এর মিডলওয়্যার
Route::middleware(['auth', 'roles:editor, admin, super-admin'])->group(function () {
    
    // ১. এই রাউটটি আপনার পেজ (ভিউ) লোড করছে (এটি ঠিক আছে)
    Route::get('/classes', function () {
        return view('pages.classes.index');
    })->name('classes.index');

    // ২. এই রাউটটি ডাটা আদান-প্রদান করবে (এটি মিসিং থাকতে পারে)
    Route::apiResource('ajax/classes', ClassesController::class); 
});

Route::middleware(['auth', 'roles:editor, admin, super-admin'])->group(function () {
    
    // Section Management Routes
    Route::get('/sections', function () {
        return view('pages.sections.index');
    })->name('sections.index');

    Route::resource('ajax/sections', SectionController::class);
    
});

Route::middleware(['auth', 'roles:editor, admin, super-admin'])->group(function () {
    
    // Shift Management Routes
    Route::get('/shifts', function () {
        return view('pages.shifts.index');
    })->name('shifts.index');

    Route::resource('ajax/shifts', ShiftController::class);
    
});

Route::middleware(['auth', 'roles:editor, admin, super-admin'])->group(function () {
    
    // Session Year Management Routes
    Route::get('/sessions', function () {
        return view('pages.sessions.index');
    })->name('sessions.index');

    Route::post('ajax/sessions/{id}/copy-fees', [SessionYearController::class, 'copyFees'])->name('sessions.copy_fees');
    Route::post('ajax/sessions/{id}/generate-annual-fees', [SessionYearController::class, 'generateAnnualFees']);
    Route::resource('ajax/sessions', SessionYearController::class);
    
});

Route::middleware(['auth', 'roles:editor, admin, super-admin'])->group(function () {
    
    // Branch Management Routes
    Route::get('/branches', function () {
        return view('pages.branches.index');
    })->name('branches.index');

    Route::resource('ajax/branches', BranchController::class);
    
});

// =======================================================
// Student Management (Editor এবং Super Admin উভয়েই পাবে)
// =======================================================
Route::middleware(['auth', 'roles:editor,admin,super-admin'])->group(function () {

    // ---------------------------------------------------
    // Student Views (Prefix: /student, Name: student.)
    // ---------------------------------------------------
    Route::prefix('student')->name('student.')->group(function () {
        
        // ১. অ্যাডমিশন ফর্ম (GET: /student/admission)
        Route::get('/admission', function () {
            return view('pages.students.admission');
        })->name('admission');

        // ২. স্টুডেন্ট প্রোফাইল দেখা (GET: /student/view/{id})
        Route::get('/view/{id}', function ($id) {
            return view('pages.students.view', compact('id'));
        })->name('view');

        // ৩. স্টুডেন্ট প্রোফাইল এডিট (GET: /student/edit/{id})
        Route::get('/edit/{id}', function ($id) {
            return view('pages.students.edit', compact('id'));
        })->name('edit');

        
        Route::get('/promotion', function () {
                return view('pages.students.promotion');
            })->name('promotion');
        
    });

    // ---------------------------------------------------
    // Student List & AJAX API
    // ---------------------------------------------------
    
    // ৪. স্টুডেন্ট লিস্ট দেখার রাউট (GET: /students)
    Route::get('/students', function () {
        return view('pages.students.index');
    })->name('students.index');

    // 🚨 ৬. Custom AJAX রাউটগুলো অবশ্যই Resource এর ঠিক উপরে বসবে 🚨
    Route::get('/ajax/students/promotion-list', [StudentController::class, 'getStudentsForPromotion'])->name('students.promotion.list');
    Route::get('/ajax/students/detect', [StudentController::class, 'detectStudentInfo'])->name('students.detect');
    Route::get('/ajax/students/scan-card', [StudentController::class, 'scanRfidCard'])->name('students.scan-card');
    Route::post('/ajax/students/{id}/sync-card', [StudentController::class, 'syncRfidCard'])->name('students.sync-card');
    Route::post('/ajax/students/{id}/push-to-device', [StudentController::class, 'pushToDevice'])->name('students.push-to-device');
    Route::post('/ajax/students/bulk-sync-cards', [StudentController::class, 'bulkSyncRfidCards'])->name('students.bulk-sync-cards');
    Route::get('/ajax/students/next-serial', [StudentController::class, 'getNextSerial'])->name('students.next-serial');
    Route::post('/ajax/students/promote', [StudentController::class, 'promoteStudents'])->name('students.promote'); // (এটি মিসিং ছিল)
    Route::get('/ajax/students/export-excel', [StudentController::class, 'exportExcel'])->name('students.export.excel');
    Route::get('/ajax/students/export-pdf', [StudentController::class, 'exportPDF'])->name('students.export.pdf');
    Route::get('/ajax/students/areas', [StudentController::class, 'getAreas'])->name('students.areas');
    Route::get('/ajax/students/{id}/custom-fees', [StudentController::class, 'getCustomFees'])->name('students.custom-fees.index');
    Route::post('/ajax/students/{id}/custom-fees', [StudentController::class, 'saveCustomFee'])->name('students.custom-fees.store');
    Route::get('/ajax/students/{id}/discontinuation-preview', [StudentController::class, 'previewDiscontinuation'])->name('students.discontinuation.preview');
    Route::post('/ajax/students/{id}/discontinue-reconcile', [StudentController::class, 'discontinueAndReconcile'])->name('students.discontinue.reconcile');
    Route::post('/ajax/students/{id}/reactivate', [StudentController::class, 'reactivateStudent'])->name('students.reactivate');
    Route::post('/ajax/students/{id}/toggle-status', [StudentController::class, 'toggleStatus'])->name('students.toggle-status');
    Route::post('/ajax/invoices/{id}/restore', [FeeInvoiceController::class, 'restoreInvoice'])->name('invoices.restore_ajax');
    Route::get('/ajax/admission-structures/active', [AdmissionFeeStructureController::class, 'activeForScope'])->name('ajax.admission.structures.active');

    // ৫. ডাটা সেভ, আপডেট, ডিলিট এবং রিড করার জন্য AJAX রাউট (API Resource)
    Route::resource('ajax/students', StudentController::class);


       /*
    |--------------------------------------------------------------------------
    | Teacher Management Routes
    |--------------------------------------------------------------------------
    */
    
    // ১. ফর্ম দেখানোর রাউট (GET)
    Route::get('/teacher/add', function () {
        return view('pages.teachers.create');
    })->name('teacher.add');

    // ২. শিক্ষক লিস্ট দেখার রাউট (GET) - ভবিষ্যতের জন্য
    Route::get('/teachers', function () {
        return view('pages.teachers.index');
    })->name('teachers.index');

    // ৩. ডাটা সেভ করার AJAX রাউট (API Resource)
    Route::resource('ajax/teachers', TeacherController::class);
    Route::post('/ajax/teachers/{id}/push-to-device', [TeacherController::class, 'pushToDevice'])->name('teachers.push-to-device');

    // Teacher View & Edit Pages
    Route::get('/teacher/view/{id}', function ($id) {
        return view('pages.teachers.view', compact('id'));
    })->name('teacher.view');

    Route::get('/teacher/edit/{id}', function ($id) {
        return view('pages.teachers.edit', compact('id'));
    })->name('teacher.edit');



});



// =======================================================
// Administration Routes (শুধুমাত্র Super Admin পাবে)
// =======================================================
Route::middleware(['auth', 'tyro-dashboard.admin'])->group(function () {

 

     /*
    |--------------------------------------------------------------------------
    | Subject Management Routes
    |--------------------------------------------------------------------------
    */

        // ১. নতুন সাবজেক্ট তৈরির ফর্ম দেখানোর রাউট (GET)
    Route::get('/subject/add', function () {
        // resources/views/pages/subjects/add.blade.php ফাইলটি লোড করবে
        return view('pages.subjects.add');
    })->name('subject.add');

    // ২. সাবজেক্ট লিস্ট দেখার রাউট (GET)
    Route::get('/subjects', function () {
        // resources/views/pages/subjects/index.blade.php ফাইলটি লোড করবে
        return view('pages.subjects.index');
    })->name('subjects.index');

    // ৩. ডাটা সেভ করার AJAX রাউট (API Resource)
    Route::resource('ajax/subjects', SubjectController::class);

    Route::get('/subjects/{id}/edit', [SubjectController::class, 'edit']);
    Route::put('/subjects/{id}', [SubjectController::class, 'update']);



    /*
    |--------------------------------------------------------------------------
    | Attendance Management Routes
    |--------------------------------------------------------------------------
    */

        // ১. ডেইলি হাজিরা দেওয়ার পেজ দেখানোর রাউট (GET)
    Route::get('/attendance', function () {
        // resources/views/pages/attendance/index.blade.php ফাইলটি লোড করবে
        return view('pages.attendance.index');
    })->name('attendance.index');

    // ২. নির্দিষ্ট ক্লাসের স্টুডেন্ট লিস্ট পাওয়ার AJAX রাউট (GET)
    // এটি ড্রপডাউন থেকে ক্লাস সিলেক্ট করলে ওই ক্লাসের স্টুডেন্টদের ডাটা নিয়ে আসবে
    Route::get('/ajax/attendance/students', [\App\Http\Controllers\AttendanceController::class, 'getStudents']);
    Route::get('/ajax/attendance/recent', [\App\Http\Controllers\AttendanceController::class, 'getRecentLogs']);
    Route::get('/ajax/attendance/device-status', [\App\Http\Controllers\AttendanceController::class, 'getDeviceStatus']);
    Route::post('/ajax/attendance/sync-biometric', [\App\Http\Controllers\AttendanceController::class, 'syncBiometric']);
    Route::get('/ajax/attendance/effective-schedule', [StudentAttendanceScheduleController::class, 'effectiveSchedule'])->name('attendance.effective-schedule');

    // Dynamic Student Attendance Schedules (Normal School Time & Exam Time Campaigns)
    Route::prefix('attendance/schedules')->name('attendance.schedules.')->group(function () {
        Route::get('/', [StudentAttendanceScheduleController::class, 'index'])->name('index');
        Route::post('/', [StudentAttendanceScheduleController::class, 'store'])->name('store');
        Route::put('/{schedule}', [StudentAttendanceScheduleController::class, 'update'])->name('update');
        Route::post('/{schedule}/toggle', [StudentAttendanceScheduleController::class, 'toggleStatus'])->name('toggle');
        Route::delete('/{schedule}', [StudentAttendanceScheduleController::class, 'destroy'])->name('destroy');
    });

    // হাজিরা রিপোর্ট দেখার পেজ
    Route::get('/attendance/report', [AttendanceController::class, 'reportIndex'])->name('attendance.report');
    Route::get('/attendance/report/export', [AttendanceController::class, 'exportReport'])->name('attendance.report.export');

    // রিপোর্ট ডাটা ফিল্টার করার AJAX রাউট
    Route::get('/ajax/attendance/report-data', [AttendanceController::class, 'getReportData'])->name('attendance.report.data');

    // Staff Biometric Attendance Management Routes
    Route::get('/staff-attendance', [\App\Http\Controllers\StaffAttendanceController::class, 'index'])->name('staff-attendance.index');
    Route::post('/ajax/staff-attendance/sync', [\App\Http\Controllers\StaffAttendanceController::class, 'sync'])->name('staff-attendance.sync');
    Route::post('/ajax/staff-attendance/simulate', [\App\Http\Controllers\StaffAttendanceController::class, 'simulate'])->name('staff-attendance.simulate');


 /*
    |--------------------------------------------------------------------------
    | ID CARD GENERATION Routes
    |--------------------------------------------------------------------------
    */

    Route::get('/id-cards', [IdCardController::class, 'index'])->name('id-cards.index');
    Route::post('/id-cards/generate', [IdCardController::class, 'generatePDF'])->name('id-cards.generate');

    // সার্টিফিকেট ম্যানেজমেন্ট রাউটস
    Route::get('/certificates', [App\Http\Controllers\CertificateController::class, 'index'])->name('certificates.index');
    Route::get('/ajax/certificates/students', [App\Http\Controllers\CertificateController::class, 'getStudents'])->name('certificates.students');
    Route::post('/certificates/generate', [App\Http\Controllers\CertificateController::class, 'generate'])->name('certificates.generate');

    // Exam Routes
    Route::prefix('exams')->name('exams.')->group(function () {
        Route::get('/', [ExamController::class, 'index'])->name('index');
        Route::post('/store', [ExamController::class, 'store'])->name('store');
        Route::delete('/{id}', [ExamController::class, 'destroy'])->name('destroy');
    });

    // Grade Setup Routes
    Route::prefix('grades')->name('grades.')->group(function () {
        Route::get('/', [GradeController::class, 'index'])->name('index');
        Route::post('/store', [GradeController::class, 'store'])->name('store');
        Route::delete('/{id}', [GradeController::class, 'destroy'])->name('destroy');
    });

    // Exam Schedule & Subject Setup Routes
    Route::prefix('exam-schedules')->name('exam-schedules.')->group(function () {
        Route::get('/', [ExamScheduleController::class, 'index'])->name('index');
        Route::post('/store', [ExamScheduleController::class, 'store'])->name('store');
        Route::delete('/{id}', [ExamScheduleController::class, 'destroy'])->name('destroy');
    });

    // Smart Marks Entry Routes
    Route::prefix('marks')->name('marks.')->group(function () {
        Route::get('/', [MarkController::class, 'index'])->name('index');
        Route::post('/store-ajax', [MarkController::class, 'storeAjax'])->name('store.ajax');
    });

    // Marksheet & Result Routes
    Route::prefix('results')->name('results.')->group(function () {
        Route::get('/', [ResultController::class, 'index'])->name('index'); // সার্চ করার ফর্ম
        Route::get('/generate', fn() => redirect()->route('results.index')); // GET রিকোয়েস্ট রিডাইরেক্ট
        Route::post('/generate', [ResultController::class, 'generate'])->name('generate'); // PDF জেনারেট
    });

     // Tabulation Sheet Routes
        Route::get('/tabulation', [ResultController::class, 'tabulationIndex'])->name('results.tabulation');
        Route::post('/tabulation/generate', [ResultController::class, 'tabulationGenerate'])->name('results.tabulation.generate');

    // Admit Card Routes
    Route::prefix('admit-cards')->name('admit-cards.')->group(function () {
        Route::get('/', [AdmitCardController::class, 'index'])->name('index');
        Route::post('/generate', [AdmitCardController::class, 'generate'])->name('generate');
    });

    // Seat Plan Routes
    Route::prefix('seat-plans')->name('seat-plans.')->group(function () {
        Route::get('/', [SeatPlanController::class, 'index'])->name('index');
        Route::post('/generate', [SeatPlanController::class, 'generate'])->name('generate');
    });

    // SMS Management Routes
    Route::prefix('sms')->name('sms.')->group(function () {
        // General Notice SMS Broadcast
        Route::get('/general-notice', [SmsController::class, 'generalNotice'])->name('general-notice');
        Route::match(['GET', 'POST'], '/general-notice/recipient-summary', [SmsController::class, 'recipientSummary'])->name('general-notice.recipient-summary');
        Route::match(['GET', 'POST'], '/general-notice/preview-recipients', [SmsController::class, 'previewRecipients'])->name('general-notice.preview-recipients');
        Route::post('/general-notice/send', [SmsController::class, 'sendGeneralNotice'])->name('general-notice.send');

        // Scheduled Notice SMS Management
        Route::get('/general-notice/schedules', [SmsController::class, 'listSchedules'])->name('general-notice.schedules');
        Route::post('/general-notice/schedule', [SmsController::class, 'storeSchedule'])->name('general-notice.schedule.store');
        Route::put('/general-notice/schedules/{id}', [SmsController::class, 'updateSchedule'])->name('general-notice.schedules.update');
        Route::put('/general-notice/schedule/{id}', [SmsController::class, 'updateSchedule'])->name('general-notice.schedule.update');
        Route::post('/general-notice/schedules/{id}/cancel', [SmsController::class, 'cancelSchedule'])->name('general-notice.schedules.cancel');
        Route::post('/general-notice/schedule/{id}/cancel', [SmsController::class, 'cancelSchedule'])->name('general-notice.schedule.cancel');
        
        // SMS Delivery Report
        Route::get('/report', [SmsController::class, 'report'])->name('report');
        Route::get('/report/print-data', [SmsController::class, 'reportPrintData'])->name('report.print-data');
        Route::get('/ajax/report-print-data', [SmsController::class, 'reportPrintData'])->name('report.ajax-print-data');
        
        // Result SMS
        Route::get('/result', [SmsController::class, 'resultSms'])->name('result');
        Route::post('/result/send', [SmsController::class, 'sendResultSms'])->name('result.send');
    });

    // Class Routine Routes
    Route::prefix('routine')->name('routine.')->group(function () {
        Route::get('/', [ClassRoutineController::class, 'index'])->name('index');
        Route::get('/get', [ClassRoutineController::class, 'getRoutine'])->name('get');
        Route::post('/store', [ClassRoutineController::class, 'store'])->name('store');
        Route::delete('/destroy/{id}', [ClassRoutineController::class, 'destroy'])->name('destroy');
        Route::put('/update/{id}', [ClassRoutineController::class, 'update'])->name('update');
    });

    // Exam Routine Routes
    Route::prefix('exam-routine')->name('exam-routine.')->group(function () {
        Route::get('/', [ExamRoutineController::class, 'index'])->name('index');
        Route::get('/list', [ExamRoutineController::class, 'listRoutines'])->name('list');
        Route::get('/get', [ExamRoutineController::class, 'getRoutine'])->name('get');
        Route::get('/students-by-class', [ExamRoutineController::class, 'getStudentsByClass'])->name('students-by-class');
        Route::post('/store', [ExamRoutineController::class, 'store'])->name('store');
        Route::put('/update/{id}', [ExamRoutineController::class, 'update'])->name('update');
        Route::delete('/destroy/{id}', [ExamRoutineController::class, 'destroy'])->name('destroy');
        Route::post('/bulk-destroy', [ExamRoutineController::class, 'bulkDestroy'])->name('bulk-destroy');
    });

        // Fee Management Routes
    Route::prefix('fees')->name('fees.')->group(function () {
        
        // Fee Categories
        Route::get('/categories', [FeeSetupController::class, 'categoryIndex'])->name('categories.index');
        Route::post('/categories', [FeeSetupController::class, 'categoryStore'])->name('categories.store');
        // এডিটের জন্য নতুন দুটি রাউট
        Route::get('/categories/{id}/edit', [FeeSetupController::class, 'categoryEdit'])->name('categories.edit');
        Route::put('/categories/{id}', [FeeSetupController::class, 'categoryUpdate'])->name('categories.update');
    
        Route::delete('/categories/{id}', [FeeSetupController::class, 'categoryDestroy'])->name('categories.destroy');
  

        // Fee Setups
        Route::get('/setup', [FeeSetupController::class, 'setupIndex'])->name('setup.index');
        Route::post('/setup', [FeeSetupController::class, 'setupStore'])->name('setup.store');
        Route::get('/setup/copy-preview', [FeeSetupController::class, 'setupCopyPreview'])->name('setup.copy_preview');
        Route::post('/setup/copy-from-session', [FeeSetupController::class, 'setupCopyFromSession'])->name('setup.copy_from_session');
        Route::get('/setup/matrix-data', [FeeSetupController::class, 'setupMatrixData'])->name('setup.matrix_data');
        Route::post('/setup/bulk-matrix', [FeeSetupController::class, 'setupBulkMatrix'])->name('setup.bulk_matrix');
        Route::put('/setup/{id}', [FeeSetupController::class, 'setupUpdate'])->name('setup.update');
        Route::delete('/setup/{id}', [FeeSetupController::class, 'setupDestroy'])->name('setup.destroy');

        // Fee Collection (নতুন)
        Route::get('/collection', [FeeCollectionController::class, 'index'])->name('collection.index');
        Route::post('/collection', [FeeCollectionController::class, 'store'])->name('collection.store');
        Route::post('/custom-fee/update-inline', [FeeCollectionController::class, 'updateCustomFeeAjax'])->name('custom_fee.update_inline');
        Route::post('/invoice/adjust', [FeeCollectionController::class, 'adjustInvoiceFee'])->name('invoice.adjust');
        Route::post('/invoice/{invoice}/late-fine', [FeeCollectionController::class, 'addManualLateFine'])->name('invoice.late_fine');
        Route::post('/invoice/{invoice}/waive-fine', [FeeCollectionController::class, 'waiveLateFine'])->name('invoice.waive_fine');

        // Generate Invoices Routes
        Route::get('/invoice/generate', [FeeInvoiceController::class, 'index'])->name('invoice.generate');
        Route::post('/invoice/generate', [FeeInvoiceController::class, 'generate'])->name('invoice.store');
        Route::post('/invoice/admission/{student_id}', [FeeInvoiceController::class, 'generateAdmission'])->name('invoice.admission.generate');

        // Admission Fee Structures (Subphase 4E CRUD, Versioning & Admin Discount Preview)
        Route::get('/admission-structures', [AdmissionFeeStructureController::class, 'index'])->name('admission.structures.index');
        Route::post('/admission-structures', [AdmissionFeeStructureController::class, 'store'])->name('admission.structures.store');
        Route::put('/admission-structures/{id}', [AdmissionFeeStructureController::class, 'update'])->name('admission.structures.update');
        Route::post('/admission-structures/{id}/activate', [AdmissionFeeStructureController::class, 'activate'])->name('admission.structures.activate');
        Route::post('/admission-structures/{id}/deactivate', [AdmissionFeeStructureController::class, 'deactivate'])->name('admission.structures.deactivate');
        Route::delete('/admission-structures/{id}', [AdmissionFeeStructureController::class, 'destroy'])->name('admission.structures.destroy');
        Route::post('/admission-structures/discount-preview', [AdmissionFeeStructureController::class, 'discountPreview'])->name('admission.structures.discount_preview');
        
        // POS Print Route
        Route::get('/invoice/{id}/pos-print', [FeeInvoiceController::class, 'printPos'])->name('invoice.pos_print');
        Route::post('/invoice/{id}/restore', [FeeInvoiceController::class, 'restoreInvoice'])->name('invoice.restore');

        // Bulk Payment & Master Receipt Routes
        Route::post('/collection/bulk', [FeeCollectionController::class, 'bulkStore'])->name('collection.bulk_store');
        Route::post('/collection/bulk-students', [FeeCollectionController::class, 'bulkStudentsStore'])->name('collection.bulk_students_store');
        Route::get('/receipt/{receipt_no}/pos-print', [FeeCollectionController::class, 'printBulkPos'])->name('receipt.pos_print');
        Route::get('/receipt/{receipt_no}/pos-print-individual', [FeeCollectionController::class, 'printBulkIndividualPos'])->name('receipt.pos_print_individual');
        Route::get('/payments', [FeeCollectionController::class, 'paymentsIndex'])->name('payments.index');
        Route::post('/payments/print-selected', [FeeCollectionController::class, 'printSelectedIndividualPos'])->name('payments.print_selected');
        Route::post('/payments/{id}/reverse', [FeeCollectionController::class, 'reversePayment'])->name('payments.reverse');

        // Fee Reports
        Route::get('/reports', [FeeReportController::class, 'index'])->name('reports.index');
        // নতুন: Summary Report
        Route::get('/reports/summary', [FeeReportController::class, 'summaryReport'])->name('reports.summary');
        // Admission Fee Reports (Subphase 4C Backend/Excel + Subphase 4D UI, Data API & Print View)
        Route::get('/admission-reports', [AdmissionFeeReportController::class, 'index'])->name('admission.reports.index');
        Route::get('/admission-reports/data', [AdmissionFeeReportController::class, 'data'])->name('admission.reports.data');
        Route::get('/admission-reports/print', [AdmissionFeeReportController::class, 'printReport'])->name('admission.reports.print');
        Route::get('/admission-reports/export-excel', [AdmissionFeeReportController::class, 'exportExcel'])->name('admission.reports.export_excel');
        
    });

    
    // Stock Inventory Routes
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/ajax/inventory/items', [InventoryController::class, 'getItemsAjax']);
    Route::post('/ajax/inventory/items', [InventoryController::class, 'storeItemAjax']);
    Route::delete('/ajax/inventory/items/{id}', [InventoryController::class, 'deleteItemAjax']);
    Route::post('/ajax/inventory/adjust', [InventoryController::class, 'adjustStockAjax']);
    Route::get('/ajax/inventory/logs', [InventoryController::class, 'getLogsAjax']);

    // Accounts & Finance: Expense Receipt Secure Streaming
    Route::get('/expenses/{id}/receipt', [ExpenseReceiptController::class, 'viewReceipt'])
        ->name('expenses.receipt.view');

    // Accounts & Finance: Expense Management Routes
    Route::prefix('accounts')->name('accounts.')->group(function () {
        // Expense Categories
        Route::get('/categories', [ExpenseCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [ExpenseCategoryController::class, 'store'])->name('categories.store');
        Route::post('/categories/ajax', [ExpenseCategoryController::class, 'storeAjax'])->name('categories.store_ajax');
        Route::put('/categories/{id}', [ExpenseCategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{id}', [ExpenseCategoryController::class, 'destroy'])->name('categories.destroy');

        // Expense Vendors / Recipients
        Route::get('/vendors', [ExpenseVendorController::class, 'index'])->name('vendors.index');
        Route::post('/vendors/ajax', [ExpenseVendorController::class, 'storeAjax'])->name('vendors.store_ajax');

        // Expenses
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('/expenses/{id}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        Route::get('/expenses/{id}/voucher-print', [ExpenseController::class, 'printVoucher'])->name('expenses.voucher_print');

        // Payables & Due Management
        Route::get('/payables', [PayableManagementController::class, 'index'])->name('payables.index');
        Route::get('/payables/vendors/{id}/ledger', [PayableManagementController::class, 'ledger'])->name('payables.ledger');
        Route::get('/payables/vendors/{id}/ledger/print', [PayableManagementController::class, 'printLedger'])->name('payables.ledger_print');
        Route::post('/payables/opening-balance', [PayableManagementController::class, 'storeOpeningBalance'])->name('payables.opening_balance.store');

        // Vendor Payments
        Route::get('/vendor-payments', [VendorPaymentController::class, 'index'])->name('vendor-payments.index');
        Route::get('/vendor-payments/create', [VendorPaymentController::class, 'create'])->name('vendor-payments.create');
        Route::post('/vendor-payments', [VendorPaymentController::class, 'store'])->name('vendor-payments.store');
        Route::get('/vendor-payments/{id}', [VendorPaymentController::class, 'show'])->name('vendor-payments.show');
        Route::get('/vendor-payments/bills-ajax/{vendorId}', [VendorPaymentController::class, 'getVendorBillsAjax'])->name('vendor-payments.bills_ajax');

        // Financial Reports & Statements
        Route::get('/reports', [FinancialReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/print', [FinancialReportController::class, 'printStatement'])->name('reports.print');

        // Class-wise Financial Report
        Route::get('/reports/class-wise', [ClassWiseFinancialReportController::class, 'index'])->name('reports.class_wise');
        Route::get('/reports/class-wise/print', [ClassWiseFinancialReportController::class, 'printReport'])->name('reports.class_wise_print');
        Route::get('/reports/class-wise/export-excel', [ClassWiseFinancialReportController::class, 'exportExcel'])->name('reports.class_wise_excel');
        Route::get('/reports/class-wise/export-pdf', [ClassWiseFinancialReportController::class, 'exportPdf'])->name('reports.class_wise_pdf');
    });
});