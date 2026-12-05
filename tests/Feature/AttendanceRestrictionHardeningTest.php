<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendanceSchedule;
use App\Models\StudentAttendanceScheduleSlot;
use App\Models\Teacher;
use App\Models\User;
use App\Services\BiometricRegistryService;
use App\Services\ResolvedStudentSchedule;
use App\Services\StudentAttendanceScheduleResolver;
use App\Services\StudentPunchEvaluator;
use App\Services\ZktecoService;
use Carbon\Carbon;
use Database\Seeders\StudentAttendanceScheduleSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Jmrashed\Zkteco\Lib\ZKTeco;
use Tests\TestCase;

class AttendanceRestrictionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $singleBranch;
    private SessionYear $session;
    private Section $section;
    /** @var array<string, Classes> */
    private array $classes = [];
    private StudentAttendanceScheduleResolver $resolver;
    private StudentPunchEvaluator $evaluator;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.timezone', 'Asia/Dhaka');
        Config::set('services.zkteco.mode', 'live');
        Http::preventStrayRequests();

        $this->admin = User::create([
            'name'     => 'Hardening Admin',
            'email'    => 'hardening_admin@macsschool.test',
            'password' => bcrypt('secret'),
        ]);

        $superAdminRole = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Admin']
        );
        $this->admin->assignRole($superAdminRole);

        // Single-branch installation matching production Jalalpur Branch (id = 3)
        DB::table('branches')->insert([
            'id'          => 3,
            'branch_name' => 'Jalalpur Branch',
            'user_id'     => $this->admin->id,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        $this->singleBranch = Branch::findOrFail(3);

        $this->session = SessionYear::create([
            'session_name' => '2026',
            'user_id'      => $this->admin->id,
        ]);
        $this->section = Section::create([
            'section_name' => 'Section A',
            'user_id'      => $this->admin->id,
        ]);

        foreach (['Play', 'Nursery', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten'] as $name) {
            $this->classes[$name] = Classes::create([
                'class_name' => $name,
                'user_id'    => $this->admin->id,
            ]);
        }

        $this->resolver = app(StudentAttendanceScheduleResolver::class);
        $this->evaluator = app(StudentPunchEvaluator::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createExamCampaignFromTemplate(
        string $name,
        string $startDate,
        string $endDate,
        ?int $branchId = null
    ): StudentAttendanceSchedule {
        $template = StudentAttendanceSchedule::templates()->with('slots.classes')->firstOrFail();

        $campaign = StudentAttendanceSchedule::create([
            'name'        => $name,
            'mode'        => StudentAttendanceSchedule::MODE_EXAM,
            'branch_id'   => $branchId,
            'is_default'  => false,
            'is_template' => false,
            'is_active'   => true,
            'start_date'  => $startDate,
            'end_date'    => $endDate,
            'priority'    => 20,
            'created_by'  => $this->admin->id,
        ]);

        foreach ($template->slots as $slot) {
            $clonedSlot = StudentAttendanceScheduleSlot::create([
                'schedule_id'              => $campaign->id,
                'shift_group'              => $slot->shift_group,
                'slot_name'                => $slot->slot_name,
                'on_time_start'            => $slot->on_time_start,
                'on_time_end'              => $slot->on_time_end,
                'late_end'                 => $slot->late_end,
                'absent_from'              => $slot->absent_from,
                'check_out_from'           => $slot->check_out_from,
                'check_out_end'            => $slot->check_out_end,
                'early_grace_minutes'      => $slot->early_grace_minutes,
                'debounce_minutes'         => $slot->debounce_minutes,
                'min_checkout_gap_minutes' => $slot->min_checkout_gap_minutes,
                'sort_order'               => $slot->sort_order,
            ]);

            foreach ($slot->classes as $classModel) {
                $clonedSlot->slotClasses()->create([
                    'schedule_id' => $campaign->id,
                    'class_id'    => $classModel->id,
                ]);
            }
        }

        return $campaign->fresh('slots.classes');
    }

    private function createStudent(string $className, array $overrides = []): Student
    {
        static $seq = 1;
        $num = $seq++;

        return Student::create(array_merge([
            'user_id'               => $this->admin->id,
            'student_identity'      => sprintf('STD-HRD-%04d', $num),
            'card_number'           => sprintf('HRDCARD%04d', $num),
            'student_name'          => "Student {$className} {$num}",
            'roll_number'           => (string) $num,
            'dob'                   => '2015-01-01',
            'gender'                => 'Male',
            'father_name'           => "Father {$num}",
            'father_mobile'         => '0171100' . str_pad((string) $num, 4, '0', STR_PAD_LEFT),
            'mother_name'           => "Mother {$num}",
            'mother_mobile'         => '0172200' . str_pad((string) $num, 4, '0', STR_PAD_LEFT),
            'guardian_name'         => "Guardian {$num}",
            'guardian_mobile'       => '0173300' . str_pad((string) $num, 4, '0', STR_PAD_LEFT),
            'branch_id'             => $this->singleBranch->id,
            'session_year_id'       => $this->session->id,
            'class_id'              => $this->classes[$className]->id,
            'section_id'            => $this->section->id,
            'status'                => 'Active',
            'sms_status'            => 'Active',
            'present_village'       => 'Jalalpur',
            'present_post_office'   => 'Jalalpur',
            'present_district'      => 'Sylhet',
            'present_division'      => 'Sylhet',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'    => 'Sylhet',
            'permanent_division'    => 'Sylhet',
        ], $overrides));
    }

    private function createTeacher(string $name, string $empId, string $biometricId, ?int $shiftId = null): Teacher
    {
        $user = User::create([
            'name'     => $name,
            'email'    => strtolower(str_replace(' ', '.', $empId)) . '@macsschool.test',
            'password' => bcrypt('secret'),
        ]);

        return Teacher::create([
            'user_id'      => $user->id,
            'employee_id'  => $empId,
            'biometric_id' => $biometricId,
            'shift_id'     => $shiftId,
            'designation'  => 'Assistant Teacher',
            'department'   => 'General',
            'phone'        => '01700000000',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->admin->id,
        ]);
    }

    /**
     * RC-2: Single-branch school with branch_id = 3 active Exam campaign + global Normal schedule.
     * - getEffectiveScheduleOverview($date, null), /ajax/attendance/effective-schedule, and
     *   VerifyAttendanceSchedule CLI (without --branch) all surface the active Exam campaign.
     * - Passing an explicit different branch ID still falls back strictly to Normal.
     * - Multi-branch isolation stays intact when a 2nd branch exists.
     */
    public function test_rc2_single_branch_exam_campaign_surfaces_without_explicit_branch_and_preserves_multi_branch_isolation(): void
    {
        $this->seed(StudentAttendanceScheduleSeeder::class);
        $this->createExamCampaignFromTemplate('Annual Exam', '2026-11-24', '2026-12-06', $this->singleBranch->id);

        $date = '2026-12-03';

        // 1. Resolver overview with $branchId = null auto-resolves the single branch (id = 3)
        $overview = $this->resolver->getEffectiveScheduleOverview($date, null);
        $this->assertSame('exam', $overview['active_mode']);
        $this->assertSame(3, $overview['branch_id']);
        $this->assertSame('Jalalpur Branch', $overview['branch_name']);
        $this->assertCount(1, $overview['exam_campaigns']);
        $this->assertSame('Annual Exam', $overview['exam_campaigns'][0]['name']);
        $this->assertSame('Jalalpur Branch', $overview['exam_campaigns'][0]['branch_name']);
        $this->assertCount(3, $overview['slots']);

        // 2. Effective schedule AJAX endpoint without branch_id also surfaces Annual Exam
        $this->actingAs($this->admin);
        $this->getJson(route('attendance.effective-schedule', ['date' => $date]))
            ->assertStatus(200)
            ->assertJson([
                'status'      => 'success',
                'mode'        => 'exam',
                'branch_id'   => 3,
                'branch_name' => 'Jalalpur Branch',
            ]);

        // 3. VerifyAttendanceSchedule CLI without --branch surfaces Annual Exam cleanly
        $this->artisan('attendance:verify-schedule', ['--date' => $date])
            ->expectsOutputToContain('Jalalpur Branch (ID: 3, auto-selected single branch)')
            ->expectsOutputToContain('Effective Mode on 2026-12-03: EXAM')
            ->expectsOutputToContain('Annual Exam')
            ->expectsOutputToContain('12/12 mapped | 0 unmapped / legacy fallback')
            ->expectsOutputToContain('VERDICT: PASS')
            ->assertExitCode(0);

        // 4. Explicit different branch ID falls back strictly to Normal School Time
        $otherBranchOverview = $this->resolver->getEffectiveScheduleOverview($date, 999);
        $this->assertSame('normal', $otherBranchOverview['active_mode']);
        $this->assertEmpty($otherBranchOverview['exam_campaigns']);

        // 5. Multi-branch safety: once a 2nd branch exists, null overview stays strictly global (Normal)
        $secondBranch = Branch::create(['branch_name' => 'Town Branch', 'user_id' => $this->admin->id]);

        $multiNullOverview = $this->resolver->getEffectiveScheduleOverview($date, null);
        $this->assertSame('normal', $multiNullOverview['active_mode']);
        $this->assertNull($multiNullOverview['branch_id']);

        $secondBranchOverview = $this->resolver->getEffectiveScheduleOverview($date, $secondBranch->id);
        $this->assertSame('normal', $secondBranchOverview['active_mode']);

        $jalalpurOverview = $this->resolver->getEffectiveScheduleOverview($date, $this->singleBranch->id);
        $this->assertSame('exam', $jalalpurOverview['active_mode']);
    }

    /**
     * RC-3a: StudentPunchEvaluator explicitly honors late_end even if absent_from is later.
     */
    public function test_rc3a_late_end_is_strictly_enforced_and_controller_rejects_drifted_absent_from(): void
    {
        $date = '2026-12-03';
        $schedule = new ResolvedStudentSchedule(
            mode: 'exam',
            scheduleId: 3,
            scheduleName: 'Annual Exam',
            slotId: 6,
            slotName: 'Morning Exam (Play - Four)',
            shiftGroup: 'Morning',
            onTimeStart: '08:00:00',
            onTimeEnd: '09:00:00',
            lateEnd: '09:10:00',
            absentFrom: '09:15:00', // Deliberate 4-minute drift past late_end + 1m
            checkOutFrom: '09:40:00',
            earlyGraceMinutes: 60,
            debounceMinutes: 10,
            minCheckoutGapMinutes: 15,
            source: ResolvedStudentSchedule::SOURCE_EXAM_SCHEDULE,
        );

        $onTimeEdge = $this->evaluator->evaluate(['09:00:59'], $schedule, $date);
        $this->assertSame('Present', $onTimeEdge->status);

        $lateEdge = $this->evaluator->evaluate(['09:10:59'], $schedule, $date);
        $this->assertSame('Late', $lateEdge->status);

        // 09:11:00 is strictly past late_end (09:10:59) -> MUST be Absent despite absent_from = 09:15:00
        $pastLateEnd = $this->evaluator->evaluate(['09:11:00'], $schedule, $date);
        $this->assertSame('Absent', $pastLateEnd->status);

        // Controller validation rejects absent_from drifting past late_end + 1 minute
        $this->seed(StudentAttendanceScheduleSeeder::class);
        $this->actingAs($this->admin);

        $this->postJson(route('attendance.schedules.store'), [
            'name'       => 'Drifted Absent Test',
            'mode'       => 'exam',
            'start_date' => '2026-12-10',
            'end_date'   => '2026-12-12',
            'priority'   => 20,
            'is_active'  => true,
            'slots'      => [
                [
                    'slot_name'      => 'Morning',
                    'shift_group'    => 'Morning',
                    'on_time_start'  => '08:00:00',
                    'on_time_end'    => '09:00:00',
                    'late_end'       => '09:10:00',
                    'absent_from'    => '09:15:00',
                    'check_out_from' => '09:40:00',
                    'class_ids'      => [$this->classes['Play']->id],
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['slots.0.absent_from']);
    }

    /**
     * RC-3b: Optional check_out_end upper cutoff prevents stray evening punches from overwriting dismissal time.
     */
    public function test_rc3b_optional_check_out_end_ignores_stray_evening_punches_and_validates_bounds(): void
    {
        $date = '2026-12-03';
        $schedule = new ResolvedStudentSchedule(
            mode: 'exam',
            scheduleId: 3,
            scheduleName: 'Annual Exam',
            slotId: 7,
            slotName: 'Day Exam (Five - Nine)',
            shiftGroup: 'Day',
            onTimeStart: '11:30:00',
            onTimeEnd: '12:00:00',
            lateEnd: '12:10:00',
            absentFrom: '12:11:00',
            checkOutFrom: '13:00:00',
            earlyGraceMinutes: 60,
            debounceMinutes: 10,
            minCheckoutGapMinutes: 15,
            source: ResolvedStudentSchedule::SOURCE_EXAM_SCHEDULE,
            checkOutEnd: '15:00:00',
        );

        // Punches [11:45, 13:15, 19:30] -> 19:30 ignored, checkOut stays 13:15:00
        $eval = $this->evaluator->evaluate(['11:45:00', '13:15:00', '19:30:00'], $schedule, $date);
        $this->assertTrue($eval->hasValidPunch);
        $this->assertSame('Present', $eval->status);
        $this->assertSame('11:45:00', $eval->checkIn);
        $this->assertSame('13:15:00', $eval->checkOut);
        $this->assertSame('Card Swiped (In: 11:45:00, Out: 13:15:00)', $eval->toRemarks());

        // Only stray evening tap after check_out_end -> no checkOut recorded
        $onlyStray = $this->evaluator->evaluate(['11:45:00', '19:30:00'], $schedule, $date);
        $this->assertSame('Present', $onlyStray->status);
        $this->assertNull($onlyStray->checkOut);

        // Controller persistence & validation of check_out_end
        $this->seed(StudentAttendanceScheduleSeeder::class);
        $this->actingAs($this->admin);

        // Invalid: check_out_end <= check_out_from -> 422
        $this->postJson(route('attendance.schedules.store'), [
            'name'       => 'Bad Out End',
            'mode'       => 'exam',
            'start_date' => '2026-12-10',
            'end_date'   => '2026-12-12',
            'slots'      => [
                [
                    'slot_name'      => 'Day',
                    'shift_group'    => 'Day',
                    'on_time_start'  => '11:30:00',
                    'on_time_end'    => '12:00:00',
                    'late_end'       => '12:10:00',
                    'absent_from'    => '12:11:00',
                    'check_out_from' => '13:00:00',
                    'check_out_end'  => '12:45:00',
                    'class_ids'      => [$this->classes['Six']->id],
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['slots.0.check_out_end']);

        // Valid: check_out_end persisted and resolved cleanly
        $okRes = $this->postJson(route('attendance.schedules.store'), [
            'name'       => 'Bounded Out Exam',
            'mode'       => 'exam',
            'start_date' => '2026-12-10',
            'end_date'   => '2026-12-12',
            'is_active'  => true,
            'slots'      => [
                [
                    'slot_name'      => 'Day Bounded',
                    'shift_group'    => 'Day',
                    'on_time_start'  => '11:30:00',
                    'on_time_end'    => '12:00:00',
                    'late_end'       => '12:10:00',
                    'absent_from'    => '12:11:00',
                    'check_out_from' => '13:00:00',
                    'check_out_end'  => '15:00:00',
                    'class_ids'      => [$this->classes['Six']->id],
                ],
            ],
        ]);
        $okRes->assertStatus(201);
        $this->assertSame('15:00:00', $okRes->json('schedule.slots.0.check_out_end'));

        $resolved = $this->resolver->resolveForClassOnDate($this->classes['Six']->id, '2026-12-11', $this->singleBranch->id);
        $this->assertNotNull($resolved);
        $this->assertSame('15:00:00', $resolved->checkOutEnd);
    }

    /**
     * RC-3c: Reproduces DB row id=14404 (Day Exam, earliestValidIn = 10:30:00, punches 08:53:14 and 10:32:07).
     * Verifies 10:32:07 is NOT falsely promoted to a Present check-in.
     */
    public function test_rc3c_early_noise_discard_never_promotes_exit_punch_to_fake_present_checkin(): void
    {
        $date = '2026-11-29';
        $dayExam = new ResolvedStudentSchedule(
            mode: 'exam',
            scheduleId: 3,
            scheduleName: 'Annual Exam',
            slotId: 7,
            slotName: 'Day Exam (Five - Nine)',
            shiftGroup: 'Day',
            onTimeStart: '11:30:00',
            onTimeEnd: '12:00:00',
            lateEnd: '12:10:00',
            absentFrom: '12:11:00',
            checkOutFrom: '13:00:00',
            earlyGraceMinutes: 60, // earliestValidIn = 10:30:00
            debounceMinutes: 10,
            minCheckoutGapMinutes: 15,
            source: ResolvedStudentSchedule::SOURCE_EXAM_SCHEDULE,
        );

        // Exact id=14404 pair: 08:53:14 (Morning arrival) + 10:32:07 (Morning exit inside 10:30 grace band)
        $repro = $this->evaluator->evaluate(['08:53:14', '10:32:07'], $dayExam, $date);
        $this->assertFalse($repro->hasValidPunch);
        $this->assertSame('Absent', $repro->status);
        $this->assertNull($repro->checkIn);
        $this->assertNull($repro->checkOut);
        $this->assertSame(['08:53:14', '10:32:07'], $repro->discardedPunches);

        // If the same student later returns and genuinely attends Day Exam (11:45 In, 13:20 Out),
        // the out-of-slot morning pair is consumed and the real Day Exam attendance succeeds.
        $returned = $this->evaluator->evaluate(['08:53:14', '10:32:07', '11:45:00', '13:20:00'], $dayExam, $date);
        $this->assertTrue($returned->hasValidPunch);
        $this->assertSame('Present', $returned->status);
        $this->assertSame('11:45:00', $returned->checkIn);
        $this->assertSame('13:20:00', $returned->checkOut);
        $this->assertSame(['08:53:14', '10:32:07'], $returned->discardedPunches);
    }

    /**
     * RC-4: Staff attendance enforces 10m debounce, 15m min-gap, shift->out_time gate, and explicit Asia/Dhaka parsing.
     */
    public function test_rc4_staff_sync_enforces_debounce_min_gap_shift_out_time_and_assigned_shift(): void
    {
        $morningStaff = Shift::create([
            'name'          => 'Morning Staff',
            'shift_name'    => 'Morning Staff',
            'type'          => 'staff',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:30:00',
            'late_time_end' => '09:00:00',
            'absent_time'   => '09:01:00',
            'out_time'      => '12:00:00',
            'user_id'       => $this->admin->id,
        ]);

        $dayStaff = Shift::create([
            'name'          => 'Day Staff',
            'shift_name'    => 'Day Staff',
            'type'          => 'staff',
            'in_time_start' => '11:30:00',
            'in_time_end'   => '12:00:00',
            'late_time_end' => '12:30:00',
            'absent_time'   => '12:31:00',
            'out_time'      => '16:00:00',
            'user_id'       => $this->admin->id,
        ]);

        $tDoubleTap = $this->createTeacher('Nargis Khatun', 'TEA-DT-01', '10101', $morningStaff->id);
        $tPremature = $this->createTeacher('Mahmudul Hasan', 'TEA-PR-02', '10102', $morningStaff->id);
        $tValid = $this->createTeacher('Valid Morning', 'TEA-OK-03', '10103', $morningStaff->id);
        $tDay = $this->createTeacher('Rifat Shahrin', 'TEA-DY-04', '10104', $dayStaff->id);

        $registry = app(BiometricRegistryService::class);
        foreach ([
            ['pin' => '10101', 'id' => $tDoubleTap->id],
            ['pin' => '10102', 'id' => $tPremature->id],
            ['pin' => '10103', 'id' => $tValid->id],
            ['pin' => '10104', 'id' => $tDay->id],
        ] as $entry) {
            $registry->registerUser([
                'device_id'     => 'k60_main',
                'device_uid'    => (int) $entry['pin'],
                'device_userid' => $entry['pin'],
                'person_type'   => 'teacher',
                'person_id'     => $entry['id'],
                'status'        => 'active',
            ]);
        }

        $date = '2026-12-03';
        $mockZk = $this->createMock(ZKTeco::class);
        $mockZk->method('connect')->willReturn(true);
        $mockZk->method('disableDevice')->willReturn(true);
        $mockZk->method('enableDevice')->willReturn(true);
        $mockZk->method('disconnect')->willReturn(true);
        $mockZk->method('getAttendance')->willReturn([
            // 2-second rapid double-tap -> check_out must remain NULL
            ['id' => '10101', 'timestamp' => "{$date} 08:38:56", 'state' => 0, 'type' => 1],
            ['id' => '10101', 'timestamp' => "{$date} 08:38:58", 'state' => 0, 'type' => 1],
            // Premature exit (10:33:39 < 12:00:00 out_time) -> check_out must remain NULL
            ['id' => '10102', 'timestamp' => "{$date} 08:56:01", 'state' => 0, 'type' => 1],
            ['id' => '10102', 'timestamp' => "{$date} 10:33:39", 'state' => 0, 'type' => 1],
            // Valid arrival & exit (>= 12:00:00 and >= 15m gap) -> check_out saved
            ['id' => '10103', 'timestamp' => "{$date} 08:20:00", 'state' => 0, 'type' => 1],
            ['id' => '10103', 'timestamp' => "{$date} 12:15:00", 'state' => 0, 'type' => 1],
            // Day Staff teacher arriving at 11:54:47 -> Present (not Absent via Morning fallback)
            ['id' => '10104', 'timestamp' => "{$date} 11:54:47", 'state' => 0, 'type' => 1],
        ]);
        $this->app->instance(ZKTeco::class, $mockZk);

        $synced = (new ZktecoService())->syncLogs($date);
        $this->assertSame(4, $synced);

        $attDouble = StaffAttendance::where('teacher_id', $tDoubleTap->id)->where('date', $date)->firstOrFail();
        $this->assertSame('08:38:56', $attDouble->check_in);
        $this->assertNull($attDouble->check_out);
        $this->assertSame('Late', $attDouble->status);

        $attPremature = StaffAttendance::where('teacher_id', $tPremature->id)->where('date', $date)->firstOrFail();
        $this->assertSame('08:56:01', $attPremature->check_in);
        $this->assertNull($attPremature->check_out);
        $this->assertSame('Late', $attPremature->status);

        $attValid = StaffAttendance::where('teacher_id', $tValid->id)->where('date', $date)->firstOrFail();
        $this->assertSame('08:20:00', $attValid->check_in);
        $this->assertSame('12:15:00', $attValid->check_out);
        $this->assertSame('Present', $attValid->status);

        $attDay = StaffAttendance::where('teacher_id', $tDay->id)->where('date', $date)->firstOrFail();
        $this->assertSame('11:54:47', $attDay->check_in);
        $this->assertNull($attDay->check_out);
        $this->assertSame('Present', $attDay->status);

        // Verify TeacherController accepts & persists shift_id on store/update
        $this->actingAs($this->admin);
        $this->postJson('/ajax/teachers', [
            'name'         => 'New Day Teacher',
            'email'        => 'new.day.teacher@macsschool.test',
            'password'     => 'secret123',
            'employee_id'  => 'TEA-SHIFT-99',
            'biometric_id' => '10999',
            'shift_id'     => $dayStaff->id,
            'designation'  => 'Assistant Teacher',
            'phone'        => '01799999999',
            'address'      => 'Jalalpur',
            'gender'       => 'Female',
            'joining_date' => '2026-12-01',
        ])->assertStatus(201);

        $createdTeacher = Teacher::where('employee_id', 'TEA-SHIFT-99')->firstOrFail();
        $this->assertSame($dayStaff->id, (int) $createdTeacher->shift_id);
    }

    /**
     * RC-5: ResolveMissingOutPunches preserves Present & Late statuses on both attendances and staff_attendances,
     * appends [Missing Out Punch] once, and is strictly idempotent on re-run.
     */
    public function test_rc5_resolve_missing_out_punches_preserves_present_and_late_statuses_idempotently(): void
    {
        $date = '2026-12-06';
        Carbon::setTestNow(Carbon::parse("{$date} 23:59:00", 'Asia/Dhaka'));

        $stuPresentNoOut = $this->createStudent('One');
        $stuLateNoOut = $this->createStudent('Two');
        $stuPresentWithOut = $this->createStudent('Three');

        $attPresent = Attendance::create([
            'student_id'      => $stuPresentNoOut->id,
            'branch_id'       => $this->singleBranch->id,
            'session_year_id' => $this->session->id,
            'class_id'        => $stuPresentNoOut->class_id,
            'section_id'      => $this->section->id,
            'user_id'         => $this->admin->id,
            'attendance_date' => $date,
            'status'          => 'Present',
            'remarks'         => 'Card Swiped (In: 08:05:00)',
        ]);

        $attLate = Attendance::create([
            'student_id'      => $stuLateNoOut->id,
            'branch_id'       => $this->singleBranch->id,
            'session_year_id' => $this->session->id,
            'class_id'        => $stuLateNoOut->class_id,
            'section_id'      => $this->section->id,
            'user_id'         => $this->admin->id,
            'attendance_date' => $date,
            'status'          => 'Late',
            'remarks'         => 'Card Swiped (In: 09:04:58)',
        ]);

        $attComplete = Attendance::create([
            'student_id'      => $stuPresentWithOut->id,
            'branch_id'       => $this->singleBranch->id,
            'session_year_id' => $this->session->id,
            'class_id'        => $stuPresentWithOut->class_id,
            'section_id'      => $this->section->id,
            'user_id'         => $this->admin->id,
            'attendance_date' => $date,
            'status'          => 'Present',
            'remarks'         => 'Card Swiped (In: 08:05:00, Out: 11:10:00)',
        ]);

        $t1 = $this->createTeacher('Staff Present', 'TEA-R5-1', '10501');
        $t2 = $this->createTeacher('Staff Late', 'TEA-R5-2', '10502');
        $t3 = $this->createTeacher('Staff Complete', 'TEA-R5-3', '10503');

        $staffPresent = StaffAttendance::create([
            'teacher_id' => $t1->id,
            'date'       => $date,
            'check_in'   => '08:15:00',
            'check_out'  => null,
            'status'     => 'Present',
            'remarks'    => 'Biometric Swipe (Live)',
        ]);

        $staffLate = StaffAttendance::create([
            'teacher_id' => $t2->id,
            'date'       => $date,
            'check_in'   => '08:45:00',
            'check_out'  => null,
            'status'     => 'Late',
            'remarks'    => 'Biometric Swipe (Live)',
        ]);

        $staffComplete = StaffAttendance::create([
            'teacher_id' => $t3->id,
            'date'       => $date,
            'check_in'   => '08:15:00',
            'check_out'  => '12:15:00',
            'status'     => 'Present',
            'remarks'    => 'Biometric Swipe (Live)',
        ]);

        // Run #1 via alias command name
        $this->artisan('attendance:resolve-missing-out')->assertExitCode(0);

        $attPresent->refresh();
        $attLate->refresh();
        $attComplete->refresh();
        $staffPresent->refresh();
        $staffLate->refresh();
        $staffComplete->refresh();

        // Statuses MUST stay intact (NEVER overwritten to Pending)
        $this->assertSame('Present', $attPresent->status);
        $this->assertSame('Card Swiped (In: 08:05:00) | [Missing Out Punch]', $attPresent->remarks);

        $this->assertSame('Late', $attLate->status);
        $this->assertSame('Card Swiped (In: 09:04:58) | [Missing Out Punch]', $attLate->remarks);

        $this->assertSame('Present', $attComplete->status);
        $this->assertSame('Card Swiped (In: 08:05:00, Out: 11:10:00)', $attComplete->remarks);

        $this->assertSame('Present', $staffPresent->status);
        $this->assertSame('Biometric Swipe (Live) | [Missing Out Punch]', $staffPresent->remarks);

        $this->assertSame('Late', $staffLate->status);
        $this->assertSame('Biometric Swipe (Live) | [Missing Out Punch]', $staffLate->remarks);

        $this->assertSame('Present', $staffComplete->status);
        $this->assertSame('Biometric Swipe (Live)', $staffComplete->remarks);

        // Run #2 via primary scheduled signature -> strictly idempotent (zero duplicate tag)
        $this->artisan('app:resolve-missing-out-punches')->assertExitCode(0);

        $this->assertSame('Card Swiped (In: 09:04:58) | [Missing Out Punch]', $attLate->fresh()->remarks);
        $this->assertSame('Biometric Swipe (Live) | [Missing Out Punch]', $staffLate->fresh()->remarks);
    }

    /**
     * RC-6: Manual syncBiometric at 10:00 AM Asia/Dhaka marks unpunched Morning students Absent
     * while skipping unpunched Day-shift students whose absent_from cutoff (12:21) has not passed.
     */
    public function test_rc6_midday_sync_biometric_marks_past_cutoff_morning_absent_and_skips_upcoming_day_shift(): void
    {
        $this->seed(StudentAttendanceScheduleSeeder::class);
        $this->actingAs($this->admin);

        // Morning Normal: absent_from = 08:31:00 | Day Normal: absent_from = 12:21:00
        $morningAbsentStu = $this->createStudent('One', ['card_number' => 'MORN_ABS_01']);
        $morningPresentStu = $this->createStudent('Two', ['card_number' => 'MORN_PRE_02']);
        $dayUpcomingStu = $this->createStudent('Six', ['card_number' => 'DAY_UPC_03']);

        $today = '2026-12-06';
        Carbon::setTestNow(Carbon::parse("{$today} 10:00:00", 'Asia/Dhaka'));

        Http::fake([
            'https://api.mimsms.com/*' => Http::response(['StatusCode' => '200', 'StatusName' => 'Successful'], 200),
        ]);

        $zkMock = $this->createMock(ZktecoService::class);
        $zkMock->method('getRawLogsByCard')->willReturn([
            'MORN_PRE_02' => ['08:05:00'],
        ]);
        $this->app->instance(ZktecoService::class, $zkMock);

        // Sync today at 10:00 AM
        $res = $this->postJson('/ajax/attendance/sync-biometric', [
            'attendance_date' => $today,
        ]);

        $res->assertStatus(200)
            ->assertJson([
                'status'                       => 'success',
                'synced_count'                 => 1,
                'absent_count'                 => 1,
                'marked_absent_count'          => 1,
                'skipped_upcoming_shift_count' => 1,
            ]);

        // Morning Present student marked Present
        $this->assertDatabaseHas('attendances', [
            'student_id'      => $morningPresentStu->id,
            'attendance_date' => $today,
            'status'          => 'Present',
        ]);

        // Unpunched Morning student (absent_from 08:31 passed) marked Absent
        $this->assertDatabaseHas('attendances', [
            'student_id'      => $morningAbsentStu->id,
            'attendance_date' => $today,
            'status'          => 'Absent',
        ]);

        // Unpunched Day student (absent_from 12:21 NOT yet reached at 10:00 AM) left untouched!
        $this->assertDatabaseMissing('attendances', [
            'student_id'      => $dayUpcomingStu->id,
            'attendance_date' => $today,
        ]);

        // Past date sync still marks ALL unpunched students Absent regardless of current clock hour
        $pastDate = '2026-12-04';
        $zkPastMock = $this->createMock(ZktecoService::class);
        $zkPastMock->method('getRawLogsByCard')->willReturn([]);
        $this->app->instance(ZktecoService::class, $zkPastMock);

        $pastRes = $this->postJson('/ajax/attendance/sync-biometric', [
            'attendance_date' => $pastDate,
        ]);
        $pastRes->assertStatus(200)
            ->assertJson([
                'status'                       => 'success',
                'synced_count'                 => 0,
                'marked_absent_count'          => 3,
                'skipped_upcoming_shift_count' => 0,
            ]);

        $this->assertDatabaseHas('attendances', [
            'student_id'      => $dayUpcomingStu->id,
            'attendance_date' => $pastDate,
            'status'          => 'Absent',
        ]);
    }
}
