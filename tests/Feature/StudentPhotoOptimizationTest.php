<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\FeePayment;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\Results\AcademicProgressReportService;
use App\Services\StudentPhotoOptimizationService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentPhotoOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Branch $branch;
    private SessionYear $session2026;
    private Shift $morningShift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::create([
            'name'     => 'MACS Super Admin',
            'email'    => 'super_photo_opt@macsschool.edu.bd',
            'password' => Hash::make('Password123!'),
        ]);
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superRole);
        $this->actingAs($this->superAdmin);

        $this->branch = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'user_id'     => $this->superAdmin->id,
        ]);

        $this->session2026 = SessionYear::create([
            'session_name' => '2026',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->morningShift = Shift::create([
            'shift_name' => 'Morning Student',
            'type'       => 'student',
            'user_id'    => $this->superAdmin->id,
        ]);
    }

    private function createSyntheticJpegBytes(int $width, int $height, int $quality = 98): string
    {
        $img = imagecreatetruecolor($width, $height);
        // Add varied color bands + noise so the JPEG has realistic entropy/size
        for ($y = 0; $y < $height; $y += 8) {
            $color = imagecolorallocate($img, ($y * 3) % 255, ($y * 7 + 40) % 255, ($y * 11 + 80) % 255);
            imagefilledrectangle($img, 0, $y, $width, min($height, $y + 8), $color);
        }
        for ($i = 0; $i < 4000; $i++) {
            $c = imagecolorallocate($img, ($i * 17) % 255, ($i * 31) % 255, ($i * 47) % 255);
            imagesetpixel($img, ($i * 73) % $width, ($i * 97) % $height, $c);
        }
        ob_start();
        imagejpeg($img, null, $quality);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    private function createSyntheticAlphaPngBytes(int $width, int $height): string
    {
        $img = imagecreatetruecolor($width, $height);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $transparent);
        $blue = imagecolorallocatealpha($img, 0, 142, 214, 0);
        imagefilledrectangle($img, 100, 100, $width - 100, $height - 100, $blue);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    private function createStudent(
        Classes $class,
        Section $section,
        string $roll,
        string $name,
        string $gender = 'Male',
        ?string $photo = 'img/boy.png',
        ?string $identity = null
    ): Student {
        static $seq = 500;
        $seq++;

        return Student::create([
            'student_identity'      => $identity ?? sprintf('26%03d%05d', $class->id, $seq),
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2014-05-01',
            'gender'                => $gender,
            'religion'              => 'Islam',
            'photo'                 => $photo,
            'father_name'           => 'Father ' . $roll,
            'father_mobile'         => '01710000001',
            'mother_name'           => 'Mother ' . $roll,
            'mother_mobile'         => '01720000001',
            'guardian_name'         => 'Father ' . $roll,
            'guardian_mobile'       => '01710000001',
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session2026->id,
            'class_id'              => $class->id,
            'section_id'            => $section->id,
            'shift_id'              => $this->morningShift->id,
            'status'                => 'Active',
            'sms_status'            => 'Active',
            'present_village'       => 'Jalalpur',
            'present_post_office'   => 'Jalalpur',
            'present_district'      => 'Pabna',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'    => 'Pabna',
            'permanent_division'    => 'Rajshahi',
            'user_id'               => $this->superAdmin->id,
        ]);
    }

    /**
     * Test 1: StudentPhotoOptimizationService resizes large JPEG/PNG cleanly, never upscales small images,
     * honors dry-run/idempotency, and strictly protects shared placeholder assets.
     */
    public function test_photo_optimization_service_resizes_compresses_and_protects_placeholders(): void
    {
        Storage::fake('public');

        /** @var StudentPhotoOptimizationService $service */
        $service = app(StudentPhotoOptimizationService::class);

        // 1) Large 1600x2000 JPEG upload -> resized proportionally to 384x480 JPEG
        $largeJpegBytes = $this->createSyntheticJpegBytes(1600, 2000, 98);
        $largeUpload = UploadedFile::fake()->createWithContent('camera_large.jpg', $largeJpegBytes);
        $storedLarge = $service->storeOptimizedUploadedPhoto($largeUpload, 'student_photos');

        $this->assertStringStartsWith('student_photos/', $storedLarge);
        $this->assertStringEndsWith('.jpg', $storedLarge);
        Storage::disk('public')->assertExists($storedLarge);

        $largePath = Storage::disk('public')->path($storedLarge);
        $largeInfo = getimagesize($largePath);
        $this->assertLessThanOrEqual(400, $largeInfo[0]);
        $this->assertLessThanOrEqual(480, $largeInfo[1]);
        $this->assertSame('image/jpeg', $largeInfo['mime']);
        $this->assertLessThan(strlen($largeJpegBytes), filesize($largePath));

        // 2) Large 1000x1200 transparent PNG -> resized to <= 400x480 JPEG with crisp white matte background
        $pngBytes = $this->createSyntheticAlphaPngBytes(1000, 1200);
        $pngUpload = UploadedFile::fake()->createWithContent('alpha_portrait.png', $pngBytes);
        $storedPng = $service->storeOptimizedUploadedPhoto($pngUpload, 'student_photos');

        $pngOutPath = Storage::disk('public')->path($storedPng);
        $pngOutInfo = getimagesize($pngOutPath);
        $this->assertSame(400, $pngOutInfo[0]);
        $this->assertSame(480, $pngOutInfo[1]);
        $this->assertSame('image/jpeg', $pngOutInfo['mime']);

        // Top-left transparent corner must have been composited onto white (#FFFFFF)
        $gdCheck = imagecreatefromjpeg($pngOutPath);
        $cornerRgb = imagecolorat($gdCheck, 2, 2);
        $r = ($cornerRgb >> 16) & 0xFF;
        $g = ($cornerRgb >> 8) & 0xFF;
        $b = $cornerRgb & 0xFF;
        imagedestroy($gdCheck);
        $this->assertGreaterThanOrEqual(245, $r);
        $this->assertGreaterThanOrEqual(245, $g);
        $this->assertGreaterThanOrEqual(245, $b);

        // 3) Small 300x360 JPEG -> never upscaled
        $smallJpegBytes = $this->createSyntheticJpegBytes(300, 360, 75);
        $smallUpload = UploadedFile::fake()->createWithContent('already_small.jpg', $smallJpegBytes);
        $storedSmall = $service->storeOptimizedUploadedPhoto($smallUpload, 'student_photos');
        $smallInfo = getimagesize(Storage::disk('public')->path($storedSmall));
        $this->assertSame(300, $smallInfo[0]);
        $this->assertSame(360, $smallInfo[1]);

        // 4) optimizeExistingFile: dry-run leaves file untouched, live shrinks it, second run skips (idempotent)
        Storage::disk('public')->put('student_photos/existing_big.jpg', $largeJpegBytes);
        $existingAbs = Storage::disk('public')->path('student_photos/existing_big.jpg');
        $origSize = filesize($existingAbs);

        $dry = $service->optimizeExistingFile($existingAbs, 400, 480, 80, 60, true);
        $this->assertSame('optimized', $dry['status']);
        $this->assertSame('dry_run', $dry['reason']);
        $this->assertSame($origSize, filesize($existingAbs));

        $live = $service->optimizeExistingFile($existingAbs, 400, 480, 80, 60, false);
        $this->assertSame('optimized', $live['status']);
        $this->assertLessThan($origSize, filesize($existingAbs));

        $secondRun = $service->optimizeExistingFile($existingAbs, 400, 480, 80, 60, false);
        $this->assertSame('skipped', $secondRun['status']);
        $this->assertSame('already_optimized', $secondRun['reason']);

        // 5) deleteReplacedPhoto deletes uploaded photo, NEVER deletes protected placeholders
        Storage::disk('public')->put('student_photos/boy.png', 'placeholder');
        $service->deleteReplacedPhoto('student_photos/existing_big.jpg');
        Storage::disk('public')->assertMissing('student_photos/existing_big.jpg');

        $service->deleteReplacedPhoto('student_photos/boy.png');
        $service->deleteReplacedPhoto('img/boy.png');
        $service->deleteReplacedPhoto('img/girl.png');
        $service->deleteReplacedPhoto('img/default-student.png');
        Storage::disk('public')->assertExists('student_photos/boy.png');
    }

    /**
     * Test 2: StudentController::update() validates BEFORE touching files (failed validation preserves old photo
     * and leaves zero orphans; valid update stores optimized photo and deletes old uploaded photo).
     */
    public function test_student_update_validation_order_protects_old_photo_and_optimizes_valid_upload(): void
    {
        Storage::fake('public');

        $classFive = Classes::create(['class_name' => 'Five', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        Storage::disk('public')->put('student_photos/old_valid.jpg', $this->createSyntheticJpegBytes(320, 380, 80));

        $otherStudent = $this->createStudent($classFive, $secA, '1', 'Existing Identity Holder', 'Male', 'img/boy.png', '2600500001');
        $targetStudent = $this->createStudent($classFive, $secA, '2', 'Update Target Student', 'Female', 'student_photos/old_valid.jpg', '2600500002');

        // 1) Invalid update (duplicate student_identity) WITH a new photo upload -> must return 422, preserve old photo, leave 0 new files
        $newPhotoBad = UploadedFile::fake()->createWithContent('bad_update.jpg', $this->createSyntheticJpegBytes(1200, 1500, 95));
        $badResp = $this->actingAs($this->superAdmin)->post(route('students.update', $targetStudent->id), [
            '_method'          => 'PUT',
            'student_name'     => 'Update Target Student',
            'student_identity' => $otherStudent->student_identity, // duplicate!
            'photo'            => $newPhotoBad,
        ], ['Accept' => 'application/json']);

        $badResp->assertStatus(422);
        Storage::disk('public')->assertExists('student_photos/old_valid.jpg');
        $this->assertCount(1, Storage::disk('public')->files('student_photos'), 'Failed validation must leave ZERO orphan uploaded photos.');

        // 2) Valid update WITH oversized 1600x2000 photo -> optimizes to <= 400x480 JPEG & deletes old photo cleanly
        $newPhotoGood = UploadedFile::fake()->createWithContent('good_update.jpg', $this->createSyntheticJpegBytes(1600, 2000, 95));
        $goodResp = $this->actingAs($this->superAdmin)->post(route('students.update', $targetStudent->id), [
            '_method'      => 'PUT',
            'student_name' => 'Update Target Student Updated',
            'photo'        => $newPhotoGood,
        ], ['Accept' => 'application/json']);

        $goodResp->assertOk();

        $targetStudent->refresh();
        $newRawPath = $targetStudent->getRawOriginal('photo');
        $this->assertNotSame('student_photos/old_valid.jpg', $newRawPath);
        $this->assertStringStartsWith('student_photos/', $newRawPath);
        Storage::disk('public')->assertMissing('student_photos/old_valid.jpg');
        Storage::disk('public')->assertExists($newRawPath);

        $dims = getimagesize(Storage::disk('public')->path($newRawPath));
        $this->assertLessThanOrEqual(400, $dims[0]);
        $this->assertLessThanOrEqual(480, $dims[1]);
    }

    /**
     * Test 3: `macs:optimize-student-photos` command supports --dry-run, --backup (private archive),
     * preserves exact students.photo DB paths, and skips orphans unless --cleanup-orphans is explicitly passed.
     */
    public function test_optimize_student_photos_artisan_command_dry_run_and_backup(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $classThree = Classes::create(['class_name' => 'Three', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $bigBytes = $this->createSyntheticJpegBytes(1400, 1750, 96);
        Storage::disk('public')->put('student_photos/ref_big.jpg', $bigBytes);
        Storage::disk('public')->put('student_photos/orphan_extra.jpg', $bigBytes);

        $student = $this->createStudent($classThree, $secA, '1', 'Batch Photo Student', 'Male', 'student_photos/ref_big.jpg');
        $origSize = Storage::disk('public')->size('student_photos/ref_big.jpg');

        // 1) --dry-run modifies 0 files and creates 0 backups
        $exitDry = Artisan::call('macs:optimize-student-photos', ['--dry-run' => true]);
        $this->assertSame(0, $exitDry);
        $this->assertSame($origSize, Storage::disk('public')->size('student_photos/ref_big.jpg'));
        $this->assertEmpty(Storage::disk('local')->allFiles('photo_backups'));

        // 2) --backup archives originals privately on `local` disk, optimizes in-place, preserves DB path & orphan
        $exitLive = Artisan::call('macs:optimize-student-photos', ['--backup' => true]);
        $this->assertSame(0, $exitLive);

        $this->assertLessThan($origSize, Storage::disk('public')->size('student_photos/ref_big.jpg'));
        $newDims = getimagesize(Storage::disk('public')->path('student_photos/ref_big.jpg'));
        $this->assertLessThanOrEqual(400, $newDims[0]);
        $this->assertLessThanOrEqual(480, $newDims[1]);

        // Exact DB path untouched
        $this->assertSame('student_photos/ref_big.jpg', $student->fresh()->getRawOriginal('photo'));

        // Private backup created on `local` disk with original full-size bytes
        $backupFiles = Storage::disk('local')->allFiles('photo_backups');
        $this->assertNotEmpty($backupFiles);
        $backedRef = collect($backupFiles)->first(fn (string $f): bool => str_ends_with($f, '/ref_big.jpg'));
        $this->assertNotNull($backedRef);
        $this->assertSame($origSize, Storage::disk('local')->size($backedRef));

        // Orphan still exists because --cleanup-orphans was NOT passed
        Storage::disk('public')->assertExists('student_photos/orphan_extra.jpg');
    }

    /**
     * Test 4: `macs:prune-logs` safety guards (--dry-run, default-safe preview, min 30 days)
     * and targeted --mark-only --force chunked pruning preserving recent & non-Mark rows.
     */
    public function test_prune_logs_command_safety_and_mark_only_execution(): void
    {
        $oldDate = now()->subDays(120)->toDateTimeString();
        $recentDate = now()->subDays(10)->toDateTimeString();

        // Seed old Mark cell-level rows, old Mark summary row, old FeePayment row, recent Mark row, and old SMS row
        DB::table('user_activity_logs')->insert([
            [
                'actor_user_id' => $this->superAdmin->id,
                'event_type'    => 'model.updated',
                'module'        => 'Exams',
                'subject_type'  => Mark::class,
                'subject_id'    => 1,
                'description'   => 'Old cell update 1',
                'created_at'    => $oldDate,
            ],
            [
                'actor_user_id' => $this->superAdmin->id,
                'event_type'    => 'model.created',
                'module'        => 'Exams',
                'subject_type'  => Mark::class,
                'subject_id'    => 2,
                'description'   => 'Old cell create 2',
                'created_at'    => $oldDate,
            ],
            [
                'actor_user_id' => $this->superAdmin->id,
                'event_type'    => 'marks.bulk_saved',
                'module'        => 'Exams',
                'subject_type'  => Mark::class,
                'subject_id'    => 2,
                'description'   => 'Old summary kept',
                'created_at'    => $oldDate,
            ],
            [
                'actor_user_id' => $this->superAdmin->id,
                'event_type'    => 'model.created',
                'module'        => 'Fees',
                'subject_type'  => FeePayment::class,
                'subject_id'    => 99,
                'description'   => 'Old fee payment kept',
                'created_at'    => $oldDate,
            ],
            [
                'actor_user_id' => $this->superAdmin->id,
                'event_type'    => 'model.updated',
                'module'        => 'Exams',
                'subject_type'  => Mark::class,
                'subject_id'    => 3,
                'description'   => 'Recent cell kept',
                'created_at'    => $recentDate,
            ],
        ]);

        SmsLog::create([
            'mobile_number' => '01710000001',
            'message'       => 'Old SMS notice',
            'event_type'    => 'notice',
            'status'        => 'Sent',
            'created_at'    => $oldDate,
            'updated_at'    => $oldDate,
        ]);

        // 1) Reject --days < 30
        $this->assertSame(2, Artisan::call('macs:prune-logs', ['--days' => 15, '--force' => true]));

        // 2) --dry-run (and no --force) deletes ZERO rows
        $countBefore = DB::table('user_activity_logs')->count();
        $this->assertSame(0, Artisan::call('macs:prune-logs', ['--dry-run' => true, '--days' => 90, '--target' => 'activity', '--mark-only' => true]));
        $this->assertSame($countBefore, DB::table('user_activity_logs')->count());

        $this->assertSame(0, Artisan::call('macs:prune-logs', ['--days' => 90, '--target' => 'activity', '--mark-only' => true]));
        $this->assertSame($countBefore, DB::table('user_activity_logs')->count());

        // 3) --days=90 --target=activity --mark-only --force deletes ONLY the 2 old Mark cell-level rows
        $this->assertSame(0, Artisan::call('macs:prune-logs', [
            '--days'      => 90,
            '--target'    => 'activity',
            '--mark-only' => true,
            '--force'     => true,
        ]));

        $this->assertSame($countBefore - 2, DB::table('user_activity_logs')->count());
        $this->assertDatabaseHas('user_activity_logs', ['description' => 'Old summary kept']);
        $this->assertDatabaseHas('user_activity_logs', ['description' => 'Old fee payment kept']);
        $this->assertDatabaseHas('user_activity_logs', ['description' => 'Recent cell kept']);
        $this->assertSame(1, DB::table('sms_logs')->count(), 'SMS logs must stay untouched when --target=activity.');

        // 4) --target=sms --days=90 --force prunes old SMS rows cleanly
        $this->assertSame(0, Artisan::call('macs:prune-logs', [
            '--days'   => 90,
            '--target' => 'sms',
            '--force'  => true,
        ]));
        $this->assertSame(0, DB::table('sms_logs')->count());
    }

    /**
     * Test 5: Bulk marks entry via POST /marks/store-ajax coalesces 5 student saves into ONE summary audit log
     * instead of 5 cell-level Mark rows, while direct Mark::create() still logs normally.
     */
    public function test_marks_store_ajax_coalesces_batch_activity_logs_while_direct_mark_writes_still_log(): void
    {
        Cache::flush();

        $classSix = Classes::create(['class_name' => 'Six', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $subject = Subject::create(['class_id' => $classSix->id, 'subject_name' => 'Mathematics', 'subject_code' => 'MAT-6', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $exam = Exam::create(['name' => 'Annual Exam 2026', 'session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'status' => 'running']);
        ExamSchedule::create([
            'branch_id'     => $this->branch->id,
            'exam_id'       => $exam->id,
            'class_id'      => $classSix->id,
            'subject_id'    => $subject->id,
            'full_marks'    => 100,
            'pass_marks'    => 33,
            'ct_marks'      => 10,
            'mcq_marks'     => 20,
            'written_marks' => 70,
        ]);

        $students = [];
        for ($i = 1; $i <= 5; $i++) {
            $students[] = $this->createStudent($classSix, $secA, (string) $i, "Mark Student {$i}");
        }

        DB::table('user_activity_logs')->delete();

        foreach ($students as $idx => $st) {
            $this->actingAs($this->superAdmin)->postJson(route('marks.store.ajax'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'exam_id'         => $exam->id,
                'class_id'        => $classSix->id,
                'subject_id'      => $subject->id,
                'student_id'      => $st->id,
                'entry_mode'      => 'all',
                'ct_mark'         => 8,
                'mcq_mark'        => 16,
                'written_mark'    => 50 + $idx,
            ])->assertOk()->assertJson(['success' => true]);
        }

        // All 5 marks saved accurately, yet ONLY 1 summary audit log written!
        $this->assertSame(5, Mark::where('exam_id', $exam->id)->where('subject_id', $subject->id)->count());
        $this->assertSame(0, UserActivityLog::where('subject_type', Mark::class)->whereIn('event_type', ['model.created', 'model.updated'])->count());

        $summaryLogs = UserActivityLog::where('event_type', 'marks.bulk_saved')->get();
        $this->assertCount(1, $summaryLogs);
        $this->assertSame(Mark::class, $summaryLogs->first()->subject_type);
        $this->assertSame($exam->id, $summaryLogs->first()->new_values['exam_id'] ?? null);
        $this->assertSame($classSix->id, $summaryLogs->first()->new_values['class_id'] ?? null);
        $this->assertSame($subject->id, $summaryLogs->first()->new_values['subject_id'] ?? null);

        // Direct Mark::create outside storeAjax still logs normally via LogsUserActivity
        $directStudent = $this->createStudent($classSix, $secA, '99', 'Direct Mark Student');
        Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam->id,
            'class_id'        => $classSix->id,
            'section_id'      => $secA->id,
            'subject_id'      => $subject->id,
            'student_id'      => $directStudent->id,
            'ct_mark'         => 9,
            'mcq_mark'        => 18,
            'written_mark'    => 60,
            'total_mark'      => 87,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.00,
        ]);

        $this->assertSame(1, UserActivityLog::where('subject_type', Mark::class)->where('event_type', 'model.created')->count());
    }

    /**
     * Test 6: Bulk Single Marksheet, Bulk Combined Marksheet (3 terms), and Bulk ID Cards render valid PDFs
     * with O(1) constant SQL query counts (zero N+1 scaling) and gender-aware female photo fallbacks.
     */
    public function test_bulk_pdfs_eliminate_n_plus_1_and_apply_female_placeholder_fallback(): void
    {
        $classSmall = Classes::create(['class_name' => 'Two', 'user_id' => $this->superAdmin->id]);
        $classLarge = Classes::create(['class_name' => 'Four', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $exam1 = Exam::create(['name' => '1st Term Exam 2026', 'session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'status' => 'completed']);
        $exam2 = Exam::create(['name' => '2nd Term Exam 2026', 'session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'status' => 'completed']);
        $exam3 = Exam::create(['name' => 'Annual Exam 2026', 'session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'status' => 'completed']);

        $seedClass = function (Classes $cls, int $studentCount) use ($secA, $exam1, $exam2, $exam3): array {
            $subBangla = Subject::create(['class_id' => $cls->id, 'subject_name' => 'Bangla', 'subject_code' => 'BAN-' . $cls->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
            $subMath = Subject::create(['class_id' => $cls->id, 'subject_name' => 'Mathematics', 'subject_code' => 'MAT-' . $cls->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

            foreach ([$subBangla, $subMath] as $sub) {
                ExamSchedule::create([
                    'branch_id'     => $this->branch->id,
                    'exam_id'       => $exam3->id,
                    'class_id'      => $cls->id,
                    'subject_id'    => $sub->id,
                    'full_marks'    => 100,
                    'pass_marks'    => 33,
                    'ct_marks'      => 10,
                    'mcq_marks'     => 20,
                    'written_marks' => 70,
                ]);
            }

            $created = [];
            for ($i = 1; $i <= $studentCount; $i++) {
                $gender = ($i % 2 === 0) ? 'Female' : 'Male';
                $st = $this->createStudent($cls, $secA, (string) $i, "{$cls->class_name} Student {$i}", $gender, 'img/boy.png');
                $created[] = $st;
                foreach ([$exam1, $exam2, $exam3] as $ex) {
                    foreach ([$subBangla, $subMath] as $sub) {
                        Mark::withoutActivityLogging(fn () => Mark::create([
                            'session_year_id' => $this->session2026->id,
                            'branch_id'       => $this->branch->id,
                            'exam_id'         => $ex->id,
                            'class_id'        => $cls->id,
                            'section_id'      => $secA->id,
                            'subject_id'      => $sub->id,
                            'student_id'      => $st->id,
                            'ct_mark'         => 8,
                            'mcq_mark'        => 16,
                            'written_mark'    => 58,
                            'total_mark'      => 82,
                            'letter_grade'    => 'A+',
                            'grade_point'     => 5.00,
                        ]));
                    }
                }
            }

            return $created;
        };

        $smallStudents = $seedClass($classSmall, 2);
        $seedClass($classLarge, 6);

        // Female with stale img/boy.png must resolve to girl_thumb.png in AcademicProgressReportService
        $femaleStudent = $smallStudents[1];
        $resolvedFemale = app(AcademicProgressReportService::class)->resolveStudentPhotoPath($femaleStudent);
        $this->assertStringEndsWith('/img/girl_thumb.png', $resolvedFemale);

        // Warm up auth/RBAC middleware cache once before SQL query count parity comparisons
        $this->actingAs($this->superAdmin)->get(route('results.index'))->assertOk();

        $countQueries = function (callable $action): array {
            $queries = 0;
            DB::listen(static function () use (&$queries): void {
                $queries++;
            });
            $response = $action();

            return [$response, $queries];
        };

        // 1) Bulk Single Marksheets: query count for 6 students must equal 2 students (O(1) constant!)
        [$singleSmallResp, $singleSmallQueries] = $countQueries(fn () => $this->actingAs($this->superAdmin)->post(route('results.generate'), [
            'report_type'     => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam3->id,
            'class_id'        => $classSmall->id,
        ]));
        $singleSmallResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $singleSmallResp->getContent());

        [$singleLargeResp, $singleLargeQueries] = $countQueries(fn () => $this->actingAs($this->superAdmin)->post(route('results.generate'), [
            'report_type'     => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam3->id,
            'class_id'        => $classLarge->id,
        ]));
        $singleLargeResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $singleLargeResp->getContent());
        $this->assertSame($singleSmallQueries, $singleLargeQueries, 'Bulk Single Marksheets must execute O(1) constant SQL queries regardless of class size.');

        // 2) Bulk Combined Marksheets: query count for 6 students must equal 2 students (O(1) constant!)
        [$combSmallResp, $combSmallQueries] = $countQueries(fn () => $this->actingAs($this->superAdmin)->post(route('results.generate'), [
            'report_type'     => 'combined',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $classSmall->id,
        ]));
        $combSmallResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $combSmallResp->getContent());

        [$combLargeResp, $combLargeQueries] = $countQueries(fn () => $this->actingAs($this->superAdmin)->post(route('results.generate'), [
            'report_type'     => 'combined',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $classLarge->id,
        ]));
        $combLargeResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $combLargeResp->getContent());
        $this->assertSame($combSmallQueries, $combLargeQueries, 'Bulk Combined Marksheets must execute O(1) constant SQL queries regardless of class size.');

        // 3) Bulk ID Cards: query count for 6 students must equal 2 students (O(1) constant, section eager-loaded!)
        [$idSmallResp, $idSmallQueries] = $countQueries(fn () => $this->actingAs($this->superAdmin)->post(route('id-cards.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $classSmall->id,
        ]));
        $idSmallResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $idSmallResp->getContent());

        [$idLargeResp, $idLargeQueries] = $countQueries(fn () => $this->actingAs($this->superAdmin)->post(route('id-cards.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $classLarge->id,
        ]));
        $idLargeResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $idLargeResp->getContent());
        $this->assertSame($idSmallQueries, $idLargeQueries, 'Bulk ID Cards must execute O(1) constant SQL queries regardless of class size.');
    }
}
