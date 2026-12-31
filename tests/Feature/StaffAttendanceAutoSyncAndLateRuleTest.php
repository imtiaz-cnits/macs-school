<?php

namespace Tests\Feature;

use App\Console\Commands\MonitorAttendance;
use App\Exceptions\ZktecoBusyException;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\BiometricRegistryService;
use App\Services\ResolvedStudentSchedule;
use App\Services\StaffAttendanceReportService;
use App\Services\StaffTimingResolver;
use App\Services\StudentPunchEvaluator;
use App\Services\ZktecoService;
use Carbon\Carbon;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Jmrashed\Zkteco\Lib\ZKTeco;
use Tests\TestCase;

class StaffAttendanceAutoSyncAndLateRuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $viewOnlyUser;
    protected Shift $defaultStaffShift;
    protected Branch $branch;
    protected SessionYear $sessionYear;
    protected Classes $schoolClass;
    protected Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'services.zkteco.mode'      => 'live',
            'services.zkteco.device_id' => 'k60_main',
            'services.zkteco.ip'        => '192.168.1.250',
            'services.zkteco.timeout'   => 5,
            'services.mim_sms.test_mode' => true,
        ]);

        $saRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $viewerRole = Role::firstOrCreate(['slug' => 'office-assistant'], ['name' => 'Office Assistant']);

        $this->superAdmin = User::create([
            'name'     => 'System Admin',
            'email'    => 'admin.auto@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        $this->viewOnlyUser = User::create([
            'name'     => 'Viewer Only',
            'email'    => 'viewer.auto@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->viewOnlyUser->roles()->syncWithoutDetaching([$viewerRole->id]);

        $viewPriv = Privilege::firstOrCreate(['slug' => 'staff_attendance.view'], ['name' => 'View Staff Attendance']);
        $syncPriv = Privilege::firstOrCreate(['slug' => 'staff_attendance.sync'], ['name' => 'Sync Staff Biometric Log']);

        $this->viewOnlyUser->privilegeOverrides()->updateOrCreate(
            ['privilege_id' => $viewPriv->id],
            ['effect' => 'allow', 'granted_by' => $this->superAdmin->id]
        );
        $this->viewOnlyUser->privilegeOverrides()->updateOrCreate(
            ['privilege_id' => $syncPriv->id],
            ['effect' => 'deny', 'granted_by' => $this->superAdmin->id]
        );

        $this->defaultStaffShift = Shift::create([
            'shift_name'    => 'Morning Staff',
            'type'          => 'staff',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:30:00',
            'late_time_end' => '09:00:00',
            'absent_time'   => '09:01:00',
            'out_time'      => '12:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        $this->branch = Branch::create(['branch_name' => 'Main Branch', 'user_id' => $this->superAdmin->id]);
        $this->sessionYear = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->schoolClass = Classes::create(['class_name' => 'One', 'user_id' => $this->superAdmin->id]);
        $this->section = Section::create(['section_name' => 'A', 'user_id' => $this->superAdmin->id]);
    }

    private function createTeacher(array $overrides = []): Teacher
    {
        static $seq = 1;
        $idx = $seq++;

        return Teacher::create(array_merge([
            'user_id'      => null,
            'name'         => "Staff Member {$idx}",
            'employee_id'  => sprintf('STF-%03d', $idx),
            'biometric_id' => (string) (1000 + $idx),
            'designation'  => 'Teacher',
            'department'   => 'Academics',
            'phone'        => sprintf('01755%06d', $idx),
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->superAdmin->id,
        ], $overrides));
    }

    public function test_exact_second_boundaries_for_strict_one_minute_staff_late_rule(): void
    {
        $resolver = app(StaffTimingResolver::class);
        $zk = app(ZktecoService::class);
        $date = '2026-12-30';

        $teacher = $this->createTeacher([
            'custom_in_time'       => '09:00:00',
            'custom_out_time'      => '14:00:00',
            'custom_late_time_end' => '09:30:00',
        ]);
        $shift = $resolver->resolveEffectiveShift($teacher, $this->defaultStaffShift);

        $cases = [
            '08:59:59' => ['Present', 0, ''],
            '09:00:00' => ['Present', 0, ''],
            '09:00:30' => ['Present', 0, ''],
            '09:00:59' => ['Present', 0, ''],
            '09:01:00' => ['Late', 1, '+1m late'],
            '09:01:45' => ['Late', 1, '+1m late'],
            '09:17:00' => ['Late', 17, '+17m late'],
            '09:30:00' => ['Late', 30, '+30m late'],
            '09:30:59' => ['Late', 30, '+30m late'],
            '09:31:00' => ['Late', 31, '+31m late'],
        ];

        foreach ($cases as $time => [$expectedStatus, $expectedMinutes, $expectedLabel]) {
            $carbon = Carbon::createFromFormat('Y-m-d H:i:s', "{$date} {$time}", 'Asia/Dhaka');
            $eval = $resolver->evaluateCheckInStatus($carbon, '09:00:00', $date);

            $this->assertSame($expectedStatus, $eval['status'], "evaluateCheckInStatus status failed at {$time}");
            $this->assertSame($expectedMinutes, $eval['late_minutes'], "evaluateCheckInStatus minutes failed at {$time}");
            $this->assertSame($expectedLabel, $eval['late_label'], "evaluateCheckInStatus label failed at {$time}");

            $punchEval = $zk->evaluateStaffPunches([$time, '14:05:00'], $shift, $date);
            $this->assertSame($expectedStatus, $punchEval['status'], "evaluateStaffPunches failed at {$time}");
        }
    }

    public function test_default_and_custom_schedules_and_report_avg_late_excludes_absent_and_present(): void
    {
        $reportService = app(StaffAttendanceReportService::class);
        $zk = app(ZktecoService::class);
        $resolver = app(StaffTimingResolver::class);
        $date = '2026-12-30';

        $tDefault = $this->createTeacher(['name' => 'Alpha Default', 'designation' => 'Clerk']);
        $tNine = $this->createTeacher([
            'name'            => 'Beta Nine',
            'custom_in_time'  => '09:00:00',
            'custom_out_time' => '14:00:00',
            'designation'     => 'Teacher',
        ]);
        $tTen = $this->createTeacher([
            'name'            => 'Gamma Ten',
            'custom_in_time'  => '10:00:00',
            'custom_out_time' => '15:00:00',
            'designation'     => 'Teacher',
        ]);
        $tEleven = $this->createTeacher([
            'name'            => 'Delta Eleven',
            'custom_in_time'  => '11:00:00',
            'custom_out_time' => '16:00:00',
            'designation'     => 'Guard',
        ]);

        // Default 08:30:00 -> 08:30:59 = Present
        $this->assertSame('Present', $zk->evaluateStaffPunches(['08:30:59'], $resolver->resolveEffectiveShift($tDefault), $date)['status']);
        // Custom 10:00:00 -> 10:00:08 = Present
        $this->assertSame('Present', $zk->evaluateStaffPunches(['10:00:08'], $resolver->resolveEffectiveShift($tTen), $date)['status']);
        // Custom 11:00:00 -> 11:01:00 = Late
        $this->assertSame('Late', $zk->evaluateStaffPunches(['11:01:00'], $resolver->resolveEffectiveShift($tEleven), $date)['status']);

        StaffAttendance::create([
            'teacher_id' => $tDefault->id,
            'date'       => $date,
            'check_in'   => '08:30:59',
            'status'     => 'Present',
        ]);
        StaffAttendance::create([
            'teacher_id' => $tNine->id,
            'date'       => $date,
            'check_in'   => '09:10:00',
            'status'     => 'Late',
        ]);
        StaffAttendance::create([
            'teacher_id' => $tTen->id,
            'date'       => $date,
            'check_in'   => '10:20:00',
            'status'     => 'Late',
        ]);
        // Legacy Absent row with very late check-in must NOT inflate avg_late_minutes
        StaffAttendance::create([
            'teacher_id' => $tEleven->id,
            'date'       => $date,
            'check_in'   => '12:50:00',
            'status'     => 'Absent',
        ]);

        $report = $reportService->buildReport([
            'mode'        => 'daily',
            'view'        => 'daily',
            'date'        => $date,
            'from_date'   => $date,
            'to_date'     => $date,
            'search'      => '',
            'status'      => '',
            'shift'       => '',
            'designation' => '',
            'teacher_id'  => null,
            'preset'      => 'this_month',
        ]);

        $this->assertSame(1, $report['kpi']['present_count']);
        $this->assertSame(2, $report['kpi']['late_count']);
        $this->assertSame(1, $report['kpi']['absent_count']);
        // (10 + 20) / 2 = 15 (must ignore Absent row's 110m delta!)
        $this->assertSame(15, $report['kpi']['avg_late_minutes']);

        $byName = collect($report['rows'])->keyBy('display_name');
        $this->assertSame('', $byName['Alpha Default']['late_label']);
        $this->assertSame('+10m late', $byName['Beta Nine']['late_label']);
        $this->assertSame('+20m late', $byName['Gamma Ten']['late_label']);
        $this->assertSame('', $byName['Delta Eleven']['late_label']);
    }

    public function test_lock_contention_try_finally_safety_and_single_pull_monitor_with_throttle(): void
    {
        $today = Carbon::today('Asia/Dhaka')->toDateString();

        // 1. Lock contention throws ZktecoBusyException cleanly without touching socket
        $lock = Cache::lock(ZktecoService::IO_LOCK_KEY, 25);
        $this->assertTrue($lock->get());

        $busyCaught = false;
        try {
            (new ZktecoService())->syncLogs($today);
        } catch (ZktecoBusyException $e) {
            $busyCaught = true;
            $this->assertStringContainsString('busy', strtolower($e->getMessage()));
        } finally {
            $lock->release();
        }
        $this->assertTrue($busyCaught, 'Expected ZktecoBusyException while IO lock is held.');

        // 2. try/finally ensures enableDevice() and disconnect() ALWAYS run when getAttendance() throws
        $failingZk = $this->createMock(ZKTeco::class);
        $failingZk->method('connect')->willReturn(true);
        $failingZk->expects($this->once())->method('disableDevice')->willReturn(true);
        $failingZk->method('getAttendance')->willThrowException(new \RuntimeException('Packet timeout'));
        $failingZk->expects($this->once())->method('enableDevice')->willReturn(true);
        $failingZk->expects($this->once())->method('disconnect')->willReturn(true);
        $this->app->instance(ZKTeco::class, $failingZk);

        try {
            (new ZktecoService())->syncLogs($today);
            $this->fail('Expected syncLogs exception on getAttendance failure.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Packet timeout', $e->getMessage());
        }

        // 3. MonitorAttendance single device pull feeds BOTH student & staff and throttles second cycle (<30s)
        $student = Student::create([
            'user_id'                => $this->superAdmin->id,
            'student_name'           => 'Student One',
            'student_identity'       => 'STU-AUTO-01',
            'card_number'            => 'CARD9001',
            'roll_number'            => '1',
            'dob'                    => '2015-01-01',
            'gender'                 => 'Male',
            'father_name'            => 'Father Name',
            'father_mobile'          => '01700000000',
            'mother_name'            => 'Mother Name',
            'mother_mobile'          => '01700000001',
            'present_village'        => 'Village',
            'present_post_office'    => 'PO',
            'present_district'       => 'District',
            'present_division'       => 'Division',
            'permanent_village'      => 'Village',
            'permanent_post_office'  => 'PO',
            'permanent_district'     => 'District',
            'permanent_division'     => 'Division',
            'guardian_mobile'        => '01700000000',
            'sms_status'             => 'Inactive',
            'branch_id'              => $this->branch->id,
            'session_year_id'        => $this->sessionYear->id,
            'class_id'               => $this->schoolClass->id,
            'section_id'             => $this->section->id,
            'status'                 => 'Active',
        ]);

        $teacher = $this->createTeacher([
            'name'            => 'Single Pull Staff',
            'biometric_id'    => '10901',
            'custom_in_time'  => '09:00:00',
            'custom_out_time' => '14:00:00',
        ]);

        $registry = app(BiometricRegistryService::class);
        $registry->registerUser([
            'device_id'     => 'k60_main',
            'device_uid'    => 9001,
            'device_userid' => '9001',
            'device_cardno' => 'CARD9001',
            'person_type'   => 'student',
            'person_id'     => $student->id,
            'status'        => 'active',
        ]);
        $registry->registerUser([
            'device_id'     => 'k60_main',
            'device_uid'    => 10901,
            'device_userid' => '10901',
            'person_type'   => 'teacher',
            'person_id'     => $teacher->id,
            'status'        => 'active',
        ]);

        $sharedZk = $this->createMock(ZKTeco::class);
        $sharedZk->method('connect')->willReturn(true);
        $sharedZk->method('disableDevice')->willReturn(true);
        $sharedZk->method('enableDevice')->willReturn(true);
        $sharedZk->method('disconnect')->willReturn(true);
        $sharedZk->expects($this->once())->method('getAttendance')->willReturn([
            ['id' => '9001', 'timestamp' => "{$today} 08:15:00", 'state' => 0, 'type' => 1],
            ['id' => '10901', 'timestamp' => "{$today} 09:00:45", 'state' => 0, 'type' => 1],
        ]);
        $sharedZk->expects($this->once())->method('getUser')->willReturn([
            ['userid' => '9001', 'cardno' => 'CARD9001'],
        ]);
        $this->app->instance(ZKTeco::class, $sharedZk);

        $zkService = new ZktecoService();
        $monitor = app(MonitorAttendance::class);
        $monitor->processPollingCycle($zkService, $today);

        $this->assertDatabaseHas('attendances', [
            'student_id'      => $student->id,
            'attendance_date' => $today,
        ]);
        $this->assertDatabaseHas('staff_attendances', [
            'teacher_id' => $teacher->id,
            'date'       => $today,
            'check_in'   => '09:00:45',
            'status'     => 'Present',
        ]);
        $this->assertNotNull($zkService->getLastStaffSyncedAt());

        // 4. Verify second MonitorAttendance cycle within 30s does NOT re-run staff sync
        StaffAttendance::where('teacher_id', $teacher->id)->where('date', $today)->update(['remarks' => 'Sentinel Keep']);
        $sharedZk2 = $this->createMock(ZKTeco::class);
        $sharedZk2->method('connect')->willReturn(true);
        $sharedZk2->method('disableDevice')->willReturn(true);
        $sharedZk2->method('enableDevice')->willReturn(true);
        $sharedZk2->method('disconnect')->willReturn(true);
        $sharedZk2->expects($this->once())->method('getAttendance')->willReturn([
            ['id' => '9001', 'timestamp' => "{$today} 08:15:00", 'state' => 0, 'type' => 1],
            ['id' => '10901', 'timestamp' => "{$today} 09:00:45", 'state' => 0, 'type' => 1],
        ]);
        $sharedZk2->expects($this->once())->method('getUser')->willReturn([
            ['userid' => '9001', 'cardno' => 'CARD9001'],
        ]);
        $this->app->instance(ZKTeco::class, $sharedZk2);
        $monitor->processPollingCycle(new ZktecoService(), $today);
        $this->assertSame(
            'Sentinel Keep',
            StaffAttendance::where('teacher_id', $teacher->id)->where('date', $today)->value('remarks')
        );

        // 5. staff-attendance:sync skips device I/O when synced < 25s ago
        $noCallZk = $this->createMock(ZKTeco::class);
        $noCallZk->expects($this->never())->method('connect');
        $this->app->instance(ZKTeco::class, $noCallZk);

        $exit = Artisan::call('staff-attendance:sync');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Skipped staff biometric sync', Artisan::output());

        // 6. --force bypasses 25s cooldown window
        $forceZk = $this->createMock(ZKTeco::class);
        $forceZk->expects($this->once())->method('connect')->willReturn(true);
        $forceZk->method('disableDevice')->willReturn(true);
        $forceZk->method('enableDevice')->willReturn(true);
        $forceZk->method('disconnect')->willReturn(true);
        $forceZk->method('getAttendance')->willReturn([]);
        $this->app->instance(ZKTeco::class, $forceZk);
        $this->assertSame(0, Artisan::call('staff-attendance:sync', ['--force' => true]));

        // Verify scheduled registration exists in routes/console.php
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode(' ');
        $this->assertStringContainsString('staff-attendance:sync', $events);
    }

    public function test_resync_preserves_missing_out_punch_tag_and_clears_when_checkout_arrives(): void
    {
        $today = Carbon::today('Asia/Dhaka')->toDateString();
        $teacher = $this->createTeacher([
            'biometric_id'    => '10902',
            'custom_in_time'  => '09:00:00',
            'custom_out_time' => '14:00:00',
        ]);

        app(BiometricRegistryService::class)->registerUser([
            'device_id'     => 'k60_main',
            'device_uid'    => 10902,
            'device_userid' => '10902',
            'person_type'   => 'teacher',
            'person_id'     => $teacher->id,
            'status'        => 'active',
        ]);

        StaffAttendance::create([
            'teacher_id' => $teacher->id,
            'date'       => $today,
            'check_in'   => '09:00:19',
            'check_out'  => null,
            'status'     => 'Late',
            'remarks'    => 'Biometric Swipe (Live) | [Missing Out Punch]',
        ]);

        $zkService = new ZktecoService();
        // Re-sync still missing check-out -> tag preserved, status fixed to Present (09:00:19 < 09:01:00)
        $zkService->syncStaffFromRawLogs([
            ['id' => '10902', 'timestamp' => "{$today} 09:00:19", 'state' => 0, 'type' => 1],
        ], $today);

        $afterFirst = StaffAttendance::where('teacher_id', $teacher->id)->where('date', $today)->firstOrFail();
        $this->assertSame('Present', $afterFirst->status);
        $this->assertSame('Biometric Swipe (Live) | [Missing Out Punch]', $afterFirst->remarks);

        // Check-out arrives -> tag cleanly dropped
        $zkService->syncStaffFromRawLogs([
            ['id' => '10902', 'timestamp' => "{$today} 09:00:19", 'state' => 0, 'type' => 1],
            ['id' => '10902', 'timestamp' => "{$today} 14:05:00", 'state' => 0, 'type' => 1],
        ], $today);

        $afterOut = $afterFirst->fresh();
        $this->assertSame('14:05:00', $afterOut->check_out);
        $this->assertSame('Biometric Swipe (Live)', $afterOut->remarks);
    }

    public function test_daily_data_endpoint_rbac_filters_and_sync_validation(): void
    {
        $today = Carbon::today('Asia/Dhaka')->toDateString();
        $tMatch = $this->createTeacher([
            'name'            => 'Unique Filter Match',
            'designation'     => 'Accountant',
            'custom_in_time'  => '09:00:00',
            'custom_out_time' => '14:00:00',
        ]);
        $tOther = $this->createTeacher([
            'name'        => 'Other Clerk',
            'designation' => 'Clerk',
        ]);

        StaffAttendance::create([
            'teacher_id' => $tMatch->id,
            'date'       => $today,
            'check_in'   => '09:05:00',
            'status'     => 'Late',
        ]);
        StaffAttendance::create([
            'teacher_id' => $tOther->id,
            'date'       => $today,
            'check_in'   => '08:25:00',
            'status'     => 'Present',
        ]);

        app(ZktecoService::class)->markStaffSyncedNow();

        // View-only user CAN access read-only daily-data endpoint with preserved filters
        $res = $this->actingAs($this->viewOnlyUser)
            ->getJson(route('staff-attendance.daily-data', [
                'date'        => $today,
                'search'      => 'Unique',
                'status'      => 'Late',
                'shift'       => 'custom',
                'designation' => 'Accountant',
            ]));

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('kpi.late_count', 1)
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.display_name', 'Unique Filter Match')
            ->assertJsonPath('rows.0.late_label', '+5m late');
        $this->assertNotEmpty($res->json('last_synced_at'));

        // View-only user CANNOT trigger sync (403)
        $this->actingAs($this->viewOnlyUser)
            ->postJson(route('staff-attendance.sync'), ['date' => $today])
            ->assertForbidden();

        // Invalid date format rejected (422)
        $this->actingAs($this->superAdmin)
            ->postJson(route('staff-attendance.sync'), ['date' => '30-12-2026'])
            ->assertStatus(422);

        // Busy lock returns 409 Conflict JSON
        $lock = Cache::lock(ZktecoService::IO_LOCK_KEY, 25);
        $this->assertTrue($lock->get());
        try {
            $this->actingAs($this->superAdmin)
                ->postJson(route('staff-attendance.sync'), ['date' => $today])
                ->assertStatus(409)
                ->assertJsonPath('busy', true);
        } finally {
            $lock->release();
        }
    }

    public function test_recalculate_command_requires_bounds_supports_dry_run_and_scopes_to_range(): void
    {
        $teacher = $this->createTeacher([
            'custom_in_time'  => '09:00:00',
            'custom_out_time' => '14:00:00',
        ]);

        // Pre-window row (must remain untouched!)
        $oldRow = StaffAttendance::create([
            'teacher_id' => $teacher->id,
            'date'       => '2026-12-20',
            'check_in'   => '09:00:19',
            'status'     => 'Late',
        ]);
        // In-window +19s row (Late -> Present)
        $edgeRow = StaffAttendance::create([
            'teacher_id' => $teacher->id,
            'date'       => '2026-12-28',
            'check_in'   => '09:00:19',
            'status'     => 'Late',
        ]);
        // In-window post-grace row (Absent -> Late)
        $absentRow = StaffAttendance::create([
            'teacher_id' => $teacher->id,
            'date'       => '2026-12-30',
            'check_in'   => '09:42:00',
            'status'     => 'Absent',
        ]);

        // Missing bounds rejected
        $this->assertSame(1, Artisan::call('staff-attendance:recalculate'));

        // Dry run mutates 0 rows
        $this->assertSame(0, Artisan::call('staff-attendance:recalculate', [
            '--from'    => '2026-12-27',
            '--to'      => '2026-12-30',
            '--dry-run' => true,
        ]));
        $this->assertSame('Late', $edgeRow->fresh()->status);
        $this->assertSame('Absent', $absentRow->fresh()->status);

        // Live run updates ONLY rows inside [2026-12-27, 2026-12-30]
        $this->assertSame(0, Artisan::call('staff-attendance:recalculate', [
            '--from' => '2026-12-27',
            '--to'   => '2026-12-30',
        ]));
        $this->assertSame('Late', $oldRow->fresh()->status);
        $this->assertSame('Present', $edgeRow->fresh()->status);
        $this->assertSame('Late', $absentRow->fresh()->status);
    }

    public function test_student_punch_evaluator_remains_isolated_and_teacher_hints_updated(): void
    {
        $evaluator = app(StudentPunchEvaluator::class);
        $schedule = new ResolvedStudentSchedule(
            mode: 'normal',
            scheduleId: 1,
            scheduleName: 'Regular',
            slotId: 1,
            slotName: 'Morning',
            shiftGroup: 'Morning',
            onTimeStart: '08:00:00',
            onTimeEnd: '09:00:00',
            lateEnd: '09:15:00',
            absentFrom: '09:16:00',
            checkOutFrom: '12:00:00',
            earlyGraceMinutes: 60,
            debounceMinutes: 10,
            minCheckoutGapMinutes: 15,
            source: ResolvedStudentSchedule::SOURCE_NORMAL_SCHEDULE,
        );

        // Student rule keeps its own Absent cutoff past 09:16:00 (completely isolated from Staff D2=A)
        $this->assertSame('Present', $evaluator->evaluate(['09:00:59'], $schedule, '2026-12-30')->status);
        $this->assertSame('Late', $evaluator->evaluate(['09:01:00'], $schedule, '2026-12-30')->status);
        $this->assertSame('Absent', $evaluator->evaluate(['09:20:00'], $schedule, '2026-12-30')->status);

        // Teacher forms reflect updated 1-minute rule hint text
        $createBlade = file_get_contents(resource_path('views/pages/teachers/create.blade.php'));
        $editBlade = file_get_contents(resource_path('views/pages/teachers/edit.blade.php'));
        $this->assertStringNotContainsString('Auto (+30 min)', (string) $createBlade);
        $this->assertStringNotContainsString('Auto (+30 min)', (string) $editBlade);
        $this->assertStringContainsString('1-min rule active', (string) $createBlade);
        $this->assertStringContainsString('1-min rule active', (string) $editBlade);
    }
}
