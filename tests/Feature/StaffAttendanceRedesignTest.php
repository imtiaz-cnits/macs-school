<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\StaffAttendance;
use App\Models\Teacher;
use App\Models\User;
use App\Services\StaffAttendanceReportService;
use App\Services\ZktecoService;
use Carbon\Carbon;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffAttendanceRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $viewOnlyUser;
    protected Shift $morningShift;
    protected Teacher $customStaff;
    protected Teacher $shiftStaff;
    protected Teacher $defaultStaff;
    protected Teacher $loginlessStaff;
    protected Teacher $superAdminTeacher;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zkteco.mode'         => 'simulation',
            'services.zkteco.device_label' => 'Main Gate Terminal',
            'services.zkteco.ip'           => '192.168.1.250',
        ]);

        $saRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $viewerRole = Role::firstOrCreate(['slug' => 'office-assistant'], ['name' => 'Office Assistant']);

        $this->superAdmin = User::create([
            'name'     => 'System Owner',
            'email'    => 'owner.super@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        $this->viewOnlyUser = User::create([
            'name'     => 'Viewer Staff',
            'email'    => 'viewer@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->viewOnlyUser->roles()->syncWithoutDetaching([$viewerRole->id]);
        // Explicitly allow view and deny sync/device status for RBAC UI gating verification
        $viewPriv = Privilege::firstOrCreate(['slug' => 'staff_attendance.view'], ['name' => 'View Staff Attendance']);
        $syncPriv = Privilege::firstOrCreate(['slug' => 'staff_attendance.sync'], ['name' => 'Sync Staff Biometric Log']);
        $devPriv = Privilege::firstOrCreate(['slug' => 'dashboard.device_status'], ['name' => 'View Biometric Device Badge']);

        $this->viewOnlyUser->privilegeOverrides()->updateOrCreate(
            ['privilege_id' => $viewPriv->id],
            ['effect' => 'allow', 'granted_by' => $this->superAdmin->id]
        );
        $this->viewOnlyUser->privilegeOverrides()->updateOrCreate(
            ['privilege_id' => $syncPriv->id],
            ['effect' => 'deny', 'granted_by' => $this->superAdmin->id]
        );
        $this->viewOnlyUser->privilegeOverrides()->updateOrCreate(
            ['privilege_id' => $devPriv->id],
            ['effect' => 'deny', 'granted_by' => $this->superAdmin->id]
        );

        // Global default shift: 08:30 AM – 12:00 PM
        $this->morningShift = Shift::create([
            'shift_name'    => 'Morning Staff',
            'type'          => 'staff',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:30:00',
            'late_time_end' => '09:00:00',
            'absent_time'   => '09:01:00',
            'out_time'      => '12:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        // Super Admin teacher row — MUST always be excluded
        $this->superAdminTeacher = Teacher::create([
            'user_id'      => $this->superAdmin->id,
            'name'         => 'Hidden Super Admin',
            'employee_id'  => 'SA-001',
            'designation'  => 'Super Admin',
            'phone'        => '01700000000',
            'address'      => 'HQ',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        // Custom schedule staff (09:00 AM – 05:00 PM)
        $this->customStaff = Teacher::create([
            'user_id'              => null,
            'name'                 => 'Tariq Custom',
            'employee_id'          => 'STF-001',
            'biometric_id'         => '501',
            'designation'          => 'Guard',
            'department'           => 'Security',
            'custom_in_time'       => '09:00:00',
            'custom_out_time'      => '17:00:00',
            'custom_late_time_end' => '09:15:00',
            'phone'                => '01711000001',
            'address'              => 'Jalalpur',
            'gender'               => 'Male',
            'joining_date'         => '2026-01-01',
            'created_by'           => $this->superAdmin->id,
        ]);

        // Shift-assigned staff (08:30 – 12:00)
        $shiftUser = User::create([
            'name'     => 'Salma Shift',
            'email'    => 'salma@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->shiftStaff = Teacher::create([
            'user_id'      => $shiftUser->id,
            'name'         => 'Salma Shift',
            'employee_id'  => 'STF-002',
            'biometric_id' => '502',
            'shift_id'     => $this->morningShift->id,
            'designation'  => 'Assistant Teacher',
            'department'   => 'Science',
            'phone'        => '01711000002',
            'address'      => 'Jalalpur',
            'gender'       => 'Female',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        // Default-schedule staff (Pending status in DB)
        $this->defaultStaff = Teacher::create([
            'user_id'      => null,
            'name'         => 'Hasan Default',
            'employee_id'  => 'STF-003',
            'biometric_id' => '503',
            'designation'  => 'Office Assistant',
            'department'   => 'Office',
            'phone'        => '01711000003',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        // Login-less staff with NO attendance row -> Not Punched (D1=A)
        $this->loginlessStaff = Teacher::create([
            'user_id'      => null,
            'name'         => 'Rahim Unpunched',
            'employee_id'  => 'STF-004',
            'biometric_id' => '504',
            'designation'  => 'Cleaner',
            'department'   => 'Support',
            'phone'        => '01711000004',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin);
    }

    public function test_daily_report_enriches_schedule_deltas_pending_not_punched_and_excludes_super_admin(): void
    {
        $date = '2026-12-26';

        // Custom staff: punched 18m late, checked out 30m early -> duration 7h 12m
        StaffAttendance::create([
            'teacher_id' => $this->customStaff->id,
            'date'       => $date,
            'check_in'   => '09:18:00',
            'check_out'  => '16:30:00',
            'status'     => 'Late',
            'remarks'    => 'Gate swipe',
        ]);

        // Shift staff: on-time, Missing Out
        StaffAttendance::create([
            'teacher_id' => $this->shiftStaff->id,
            'date'       => $date,
            'check_in'   => '08:25:00',
            'check_out'  => null,
            'status'     => 'Present',
            'remarks'    => 'Open punch',
        ]);

        // Default staff: Pending status (matching live DB records)
        StaffAttendance::create([
            'teacher_id' => $this->defaultStaff->id,
            'date'       => $date,
            'check_in'   => null,
            'check_out'  => null,
            'status'     => 'Pending',
            'remarks'    => 'Pending sync',
        ]);

        $service = app(StaffAttendanceReportService::class);
        $report = $service->buildDailyReport([
            'mode'        => 'daily',
            'view'        => 'daily',
            'date'        => $date,
            'search'      => '',
            'status'      => '',
            'shift'       => '',
            'designation' => '',
            'teacher_id'  => null,
            'preset'      => 'custom',
        ]);

        $this->assertSame(4, $report['kpi']['total_staff']);
        $this->assertSame(3, $report['kpi']['logged_count']);
        $this->assertSame(1, $report['kpi']['present_count']);
        $this->assertSame(1, $report['kpi']['late_count']);
        $this->assertSame(1, $report['kpi']['pending_count']);
        $this->assertSame(1, $report['kpi']['missing_out_count']);
        $this->assertSame(1, $report['kpi']['not_punched_count']);
        $this->assertSame(18, $report['kpi']['avg_late_minutes']);

        $byId = collect($report['rows'])->keyBy('teacher_id');
        $this->assertFalse($byId->has($this->superAdminTeacher->id));

        $customRow = $byId->get($this->customStaff->id);
        $this->assertSame('custom', $customRow['schedule']['source']);
        $this->assertSame('+18m late', $customRow['late_label']);
        $this->assertTrue($customRow['early_out']);
        $this->assertSame('Early Out (-30m)', $customRow['early_out_label']);
        $this->assertSame('7h 12m', $customRow['duration_display']);
        $this->assertFalse($customRow['has_login']);

        $shiftRow = $byId->get($this->shiftStaff->id);
        $this->assertTrue($shiftRow['missing_out']);
        $this->assertSame('—', $shiftRow['duration_display']);

        $pendingRow = $byId->get($this->defaultStaff->id);
        $this->assertSame('Pending', $pendingRow['status']);

        $unpunchedRow = $byId->get($this->loginlessStaff->id);
        $this->assertSame('Not Punched', $unpunchedRow['status']);
        $this->assertFalse($unpunchedRow['is_logged']);

        // HTTP render checks status filter pills
        $this->get("/staff-attendance?mode=daily&date={$date}")
            ->assertOk()
            ->assertSee('Tariq Custom')
            ->assertSee('+18m late')
            ->assertSee('Early Out (-30m)')
            ->assertSee('Missing Out')
            ->assertSee('Pending')
            ->assertSee('Not Punched')
            ->assertSee('No Login')
            ->assertDontSee('Hidden Super Admin');

        $pendingHtml = $this->get("/staff-attendance?mode=daily&date={$date}&status=Pending")
            ->assertOk()
            ->getContent();
        $this->assertSame(1, preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $pendingHtml, $pendingBody));
        $this->assertStringContainsString('Hasan Default', $pendingBody[1]);
        $this->assertStringNotContainsString('Tariq Custom', $pendingBody[1]);

        $unpunchedHtml = $this->get("/staff-attendance?mode=daily&date={$date}&status=Not+Punched")
            ->assertOk()
            ->getContent();
        $this->assertSame(1, preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $unpunchedHtml, $unpunchedBody));
        $this->assertStringContainsString('Rahim Unpunched', $unpunchedBody[1]);
        $this->assertStringNotContainsString('Salma Shift', $unpunchedBody[1]);
    }

    public function test_range_summary_logged_days_formula_and_chronological_detail_never_truncates_45_days(): void
    {
        $start = Carbon::parse('2026-10-01', 'Asia/Dhaka');

        // Insert 45 consecutive days for shiftStaff (proving no 30-row pagination truncation!)
        for ($i = 0; $i < 45; $i++) {
            $d = $start->copy()->addDays($i)->toDateString();
            $status = match (true) {
                $i < 25 => 'Present',
                $i < 35 => 'Late',
                $i < 40 => 'Absent',
                default => 'Pending',
            };
            StaffAttendance::create([
                'teacher_id' => $this->shiftStaff->id,
                'date'       => $d,
                'check_in'   => in_array($status, ['Present', 'Late'], true) ? '08:20:00' : null,
                'check_out'  => in_array($status, ['Present', 'Late'], true) ? '12:20:00' : null,
                'status'     => $status,
                'remarks'    => "Day {$i}",
            ]);
        }

        // Summary matrix: 45 logged days, 25 Present, 10 Late, 5 Absent, 5 Pending
        // Attendance % = (25 + 10) / 45 * 100 = 77.8%
        $summaryRes = $this->get('/staff-attendance?mode=range&view=summary&from_date=2026-10-01&to_date=2026-11-14')
            ->assertOk()
            ->assertSee('77.8%')
            ->assertSee('Logged Days')
            ->assertSee('140h 0m');

        $summaryRes->assertSee('View Logs');

        // Chronological detail: all 45 rows returned strictly `date ASC`
        $service = app(StaffAttendanceReportService::class);
        $filters = $service->resolveFilters(request()->create('/staff-attendance', 'GET', [
            'mode'       => 'range',
            'from_date'  => '2026-10-01',
            'to_date'    => '2026-11-14',
            'teacher_id' => $this->shiftStaff->id,
        ]));

        // Selecting a specific teacher automatically sets view = 'detail'
        $this->assertSame('detail', $filters['view']);

        $detailReport = $service->buildReport($filters);
        $this->assertCount(45, $detailReport['detail_rows']);
        $this->assertFalse($detailReport['detail_truncated']);
        $this->assertSame('2026-10-01', $detailReport['detail_rows'][0]['date']);
        $this->assertSame('2026-11-14', $detailReport['detail_rows'][44]['date']);

        $this->get('/staff-attendance?mode=range&view=detail&from_date=2026-10-01&to_date=2026-11-14&teacher_id=' . $this->shiftStaff->id)
            ->assertOk()
            ->assertSee('Day 0')
            ->assertSee('Day 44')
            ->assertSee('Showing all 45 chronological record(s)');

        // >366 day window is rejected gracefully with validation message
        $this->get('/staff-attendance?mode=range&from_date=2025-01-01&to_date=2026-12-31')
            ->assertOk()
            ->assertSee('366 days');
    }

    public function test_print_a4_orientations_letterhead_and_xlsx_csv_exports_with_formula_guard(): void
    {
        $date = '2026-12-26';
        StaffAttendance::create([
            'teacher_id' => $this->customStaff->id,
            'date'       => $date,
            'check_in'   => '09:00:00',
            'check_out'  => '17:00:00',
            'status'     => 'Present',
            'remarks'    => '=CMD|\' /C calc\'!A0',
        ]);

        // Daily Print -> A4 Portrait with letterhead, signatures & Pending KPI
        $this->get("/staff-attendance/print?mode=daily&date={$date}")
            ->assertOk()
            ->assertSee('size: A4 portrait', false)
            ->assertSee('MACS School &amp; College', false)
            ->assertSee('Prepared By')
            ->assertSee('Head Teacher / Principal')
            ->assertSee('Pending');

        // Monthly Summary Print -> A4 Landscape
        $this->get('/staff-attendance/print?mode=range&view=summary&from_date=2026-12-01&to_date=2026-12-31')
            ->assertOk()
            ->assertSee('size: A4 landscape', false)
            ->assertSee('Logged Days');

        // XLSX Export (default under D5=C)
        $xlsxRes = $this->get("/staff-attendance/export?mode=daily&date={$date}")
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxRes->headers->get('Content-Type')
        );
        $this->assertTrue(str_starts_with((string) $xlsxRes->getContent(), "PK\x03\x04"));

        // CSV Export (UTF-8 BOM + formula-injection neutralization)
        $csvRes = $this->get("/staff-attendance/export?mode=daily&date={$date}&format=csv")
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $csvBody = $csvRes->streamedContent();
        $this->assertTrue(str_starts_with($csvBody, "\xEF\xBB\xBF"));
        $this->assertStringContainsString("'=CMD|", $csvBody);
        $this->assertStringNotContainsString(",=CMD|", $csvBody);

        // Unauthorized user without staff_attendance.view gets 403 on print & export
        $noPermUser = User::create([
            'name'     => 'No Access',
            'email'    => 'noaccess@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->actingAs($noPermUser)
            ->get("/staff-attendance/print?mode=daily&date={$date}")
            ->assertForbidden();
        $this->actingAs($noPermUser)
            ->get("/staff-attendance/export?mode=daily&date={$date}")
            ->assertForbidden();
    }

    public function test_simulate_and_sync_gating_matches_d3_and_zkteco_topbar_unification_matches_d2(): void
    {
        // In live mode, simulate endpoint returns 403 and UI hides button
        config(['services.zkteco.mode' => 'live']);
        $liveService = new ZktecoService();
        $this->app->instance(ZktecoService::class, $liveService);

        $this->postJson(route('staff-attendance.simulate'), ['date' => '2026-12-26'])
            ->assertForbidden()
            ->assertJson(['success' => false]);

        $liveHtml = $this->get('/staff-attendance')->assertOk()->getContent();
        $this->assertStringNotContainsString('Simulate Logs', $liveHtml);
        $this->assertStringContainsString('Main Gate Terminal', $liveHtml);
        $this->assertStringNotContainsString('ZKTeco K40 Connection', $liveHtml);

        // View-only user sees page, Print & Export, but NOT Sync Logs or Simulate Logs
        config(['services.zkteco.mode' => 'simulation']);
        $this->app->instance(ZktecoService::class, new ZktecoService());

        $viewerHtml = $this->actingAs($this->viewOnlyUser)
            ->get('/staff-attendance')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Print A4', $viewerHtml);
        $this->assertStringNotContainsString('Sync Logs', $viewerHtml);
        $this->assertStringNotContainsString('Simulate Logs', $viewerHtml);

        $this->actingAs($this->viewOnlyUser)
            ->postJson(route('staff-attendance.simulate'), ['date' => '2026-12-26'])
            ->assertForbidden();

        // Check ZktecoService::getConnectionStatus() emits label, device_id & checked_at
        $status = app(ZktecoService::class)->getConnectionStatus();
        $this->assertSame('Main Gate Terminal', $status['label']);
        $this->assertNotEmpty($status['checked_at']);
        $this->assertArrayHasKey('device_id', $status);
    }

    public function test_staff_attendance_views_and_topbar_pass_blade_hygiene_guardrails(): void
    {
        $indexContent = (string) file_get_contents(resource_path('views/pages/staff_attendance/index.blade.php'));
        $printContent = (string) file_get_contents(resource_path('views/pages/staff_attendance/print.blade.php'));
        $topbarContent = (string) file_get_contents(resource_path('views/vendor/tyro-dashboard/partials/topbar.blade.php'));
        $dashContent = (string) file_get_contents(resource_path('views/vendor/tyro-dashboard/dashboard/index.blade.php'));

        foreach (['index' => $indexContent, 'print' => $printContent] as $name => $content) {
            $noComments = preg_replace('/<!--.*?-->/s', '', $content) ?? $content;
            $this->assertStringNotContainsString('x-html', $content, "{$name} must not use x-html");
            $this->assertSame(0, preg_match('/<select\b/i', $noComments), "{$name} must not contain native <select>");
            $this->assertSame(0, preg_match('/<input\b[^>]*type=["\'](date|time)["\']/i', $noComments), "{$name} must not use native date/time inputs");
            $this->assertSame(0, preg_match('/\b(alert|confirm)\s*\(/', $noComments), "{$name} must not call native alert()/confirm()");
            $this->assertSame(0, preg_match('/\bgray-(150|250|450|455|550|555|650|750|850)\b/', $content), "{$name} must not use invalid gray-* shades");
            $this->assertStringNotContainsString('ZKTeco K40', $content, "{$name} must not hardcode ZKTeco K40");
        }

        // No duplicate Axios CDN tag in topbar or staff_attendance index
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/axios', $topbarContent);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/axios', $indexContent);
        $this->assertStringContainsString("hasAnyAccess(['dashboard.device_status', 'attendance.sync', 'staff_attendance.sync'])", $topbarContent);
        $this->assertStringNotContainsString("status: 'Disconnected'", $topbarContent);
        $this->assertStringContainsString('Check Failed', $topbarContent);
        $this->assertStringNotContainsString('ZKTeco K40 Connection', $dashContent);
    }
}
