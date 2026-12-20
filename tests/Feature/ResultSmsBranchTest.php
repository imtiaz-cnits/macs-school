<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResultSmsBranchTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private Branch $jalalpur;
    private Branch $ekdanto;
    private SessionYear $session2026;
    private Classes $classEight;
    private Section $sectionA;
    private Exam $exam;
    private Subject $math;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        config([
            'services.mim_sms.username'       => 'test_user',
            'services.mim_sms.api_key'        => 'test_key',
            'services.mim_sms.sender_id'      => 'MACS',
            'services.mim_sms.test_mode'      => false,
            'services.mim_sms.test_recipient' => '',
        ]);

        $this->adminUser = User::create([
            'name'     => 'Result SMS Admin',
            'email'    => 'admin_result_sms@macsschool.com',
            'password' => bcrypt('secret'),
        ]);
        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->adminUser->assignRole($role);
        $this->actingAs($this->adminUser);

        $this->jalalpur = Branch::firstOrCreate(['id' => 3], ['branch_name' => 'Jalalpur Branch', 'user_id' => $this->adminUser->id]);
        $this->ekdanto = Branch::firstOrCreate(['id' => 4], ['branch_name' => 'Ekdanto Branch', 'user_id' => $this->adminUser->id]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->adminUser->id]);
        $this->classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->adminUser->id]);
        $this->sectionA = Section::create(['section_name' => 'Section A', 'class_id' => $this->classEight->id, 'user_id' => $this->adminUser->id]);
        $this->exam = Exam::create(['name' => '1st Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'upcoming']);
        $this->math = Subject::create(['class_id' => $this->classEight->id, 'subject_name' => 'Mathematics', 'subject_code' => '109', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->adminUser->id]);

        ExamSchedule::create([
            'branch_id'  => $this->jalalpur->id,
            'exam_id'    => null,
            'class_id'   => $this->classEight->id,
            'subject_id' => $this->math->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);
    }

    private function createStudent(Branch $branch, string $identity, string $name, string $roll, string $mobile): Student
    {
        return Student::create([
            'user_id'               => $this->adminUser->id,
            'branch_id'             => $branch->id,
            'session_year_id'       => $this->session2026->id,
            'class_id'              => $this->classEight->id,
            'section_id'            => $this->sectionA->id,
            'student_identity'      => $identity,
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2012-01-01',
            'gender'                => 'Male',
            'father_name'           => 'Father',
            'father_mobile'         => $mobile,
            'mother_name'           => 'Mother',
            'mother_mobile'         => $mobile,
            'guardian_name'         => 'Guardian',
            'guardian_mobile'       => $mobile,
            'status'                => 'Active',
            'sms_status'            => 'Active',
            'present_village'       => 'V',
            'present_post_office'   => 'P',
            'present_district'      => 'D',
            'present_division'      => 'Div',
            'permanent_village'     => 'V',
            'permanent_post_office' => 'P',
            'permanent_district'    => 'D',
            'permanent_division'    => 'Div',
        ]);
    }

    private function addMark(Branch $branch, Student $student, float $total): void
    {
        Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $branch->id,
            'exam_id'         => $this->exam->id,
            'class_id'        => $this->classEight->id,
            'section_id'      => $this->sectionA->id,
            'subject_id'      => $this->math->id,
            'student_id'      => $student->id,
            'ct_mark'         => 10,
            'mcq_mark'        => 20,
            'written_mark'    => $total - 30,
            'total_mark'      => $total,
            'letter_grade'    => $total >= 80 ? 'A+' : ($total >= 33 ? 'A' : 'F'),
            'grade_point'     => $total >= 80 ? 5.0 : ($total >= 33 ? 4.0 : 0.0),
            'is_absent'       => 0,
        ]);
    }

    public function test_result_sms_page_renders_custom_branch_dropdown_and_macs_footer(): void
    {
        $res = $this->get(route('sms.result'));
        $res->assertStatus(200);
        $html = $res->getContent();

        $this->assertDoesNotMatchRegularExpression('/<select\b/i', $html);
        $this->assertStringContainsString('Jalalpur Branch', $html);
        $this->assertStringContainsString('Ekdanto Branch', $html);
        $this->assertStringContainsString('- MACS School & College', $html);
        $this->assertStringNotContainsString('- PIS', $html);
        $res->assertViewHas('defaultBranchId', (int) $this->jalalpur->id);
    }

    public function test_send_result_sms_enforces_branch_isolation_merit_parity_and_idempotency(): void
    {
        $sentRequests = [];
        Http::fake([
            'https://api.mimsms.com/api/V2/SMS' => function ($request) use (&$sentRequests) {
                $sentRequests[] = $request->data();
                return Http::response(['statusCode' => '200', 'status' => 'Success'], 200);
            },
        ]);

        // Cross-branch roll collision: Roll 1 exists in BOTH Jalalpur & Ekdanto!
        $jRoll1 = $this->createStudent($this->jalalpur, 'JAL-R1', 'Jalalpur One', '1', '01750000001');
        $jRoll2 = $this->createStudent($this->jalalpur, 'JAL-R2', 'Jalalpur Two', '2', '01750000002');
        $eRoll1 = $this->createStudent($this->ekdanto, 'EKD-R1', 'Ekdanto One', '1', '01760000001');

        $this->addMark($this->jalalpur, $jRoll1, 82); // Jalalpur Merit 2
        $this->addMark($this->jalalpur, $jRoll2, 91); // Jalalpur Merit 1
        $this->addMark($this->ekdanto, $eRoll1, 99);  // Ekdanto Merit 1 (MUST NOT shift Jalalpur!)

        // 1. Missing branch_id rejected when >1 branch exists
        $this->from(route('sms.result'))
            ->post(route('sms.result.send'), [
                'session_year_id'  => $this->session2026->id,
                'exam_id'          => $this->exam->id,
                'class_id'         => $this->classEight->id,
                'message_template' => 'Test {student_name} - MACS School & College',
            ])
            ->assertSessionHasErrors('branch_id');

        $this->assertCount(0, $sentRequests);

        // 2. Dispatch strictly to Jalalpur Branch
        $payload = [
            'branch_id'        => $this->jalalpur->id,
            'session_year_id'  => $this->session2026->id,
            'exam_id'          => $this->exam->id,
            'class_id'         => $this->classEight->id,
            'section_id'       => $this->sectionA->id,
            'message_template' => '{student_name} Roll {roll} Marks {total_marks} GPA {gpa} ({grade}) Merit {merit} [{branch}] - MACS School & College',
        ];

        $this->from(route('sms.result'))
            ->post(route('sms.result.send'), $payload)
            ->assertRedirect(route('sms.result'))
            ->assertSessionHas('success');

        $this->assertCount(2, $sentRequests);
        $phones = array_column($sentRequests, 'mobileNumber');
        $this->assertContains('8801750000001', $phones);
        $this->assertContains('8801750000002', $phones);
        $this->assertNotContains('8801760000001', $phones);

        $byPhone = collect($sentRequests)->keyBy('mobileNumber');
        $this->assertStringContainsString('Merit 2', $byPhone['8801750000001']['message']);
        $this->assertStringContainsString('GPA 5.00 (A+)', $byPhone['8801750000001']['message']);
        $this->assertStringContainsString('Jalalpur Branch', $byPhone['8801750000001']['message']);
        $this->assertStringContainsString('Merit 1', $byPhone['8801750000002']['message']);

        // Idempotent event_key & event_type = result recorded in sms_logs
        $this->assertDatabaseHas('sms_logs', [
            'student_id' => $jRoll1->id,
            'event_key'  => "res_{$this->exam->id}_{$this->jalalpur->id}_{$jRoll1->id}",
            'event_type' => 'result',
            'status'     => 'Sent',
        ]);
        $this->assertDatabaseMissing('sms_logs', [
            'student_id' => $eRoll1->id,
        ]);

        // 3. Re-submitting skips already-sent students (0 extra HTTP calls!)
        $this->from(route('sms.result'))
            ->post(route('sms.result.send'), $payload)
            ->assertRedirect(route('sms.result'))
            ->assertSessionHas('success');

        $this->assertCount(2, $sentRequests);
    }
}
