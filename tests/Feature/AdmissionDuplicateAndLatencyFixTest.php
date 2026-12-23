<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
use App\Models\AdmissionInvoiceHeadAllocation;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\StudentCustomFee;
use App\Models\User;
use App\Services\AdmissionFeeStructureService;
use App\Services\FeeGenerationService;
use Carbon\Carbon;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdmissionDuplicateAndLatencyFixTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Branch $branch;
    protected SessionYear $session2027;
    protected Classes $classPlay;
    protected Section $sectionA;
    protected Section $sectionB;
    protected FeeCategory $admissionCat;
    protected FeeCategory $sessionCat;
    protected FeeCategory $monthlyCat;
    protected FeeSetup $monthlySetup2027;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->adminUser = User::create([
            'name' => 'Test Admin',
            'email' => 'dup_fix_admin@macsschool.test',
            'password' => bcrypt('secret'),
        ]);
        $this->adminUser->assignRole($superAdminRole);

        $this->branch = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'student_id_start' => 1,
            'student_id_end' => 4999,
            'user_id' => $this->adminUser->id,
        ]);

        $this->session2027 = SessionYear::create([
            'session_name' => '2027',
            'user_id' => $this->adminUser->id,
        ]);

        $this->classPlay = Classes::create([
            'class_name' => 'Play',
            'user_id' => $this->adminUser->id,
        ]);

        $this->sectionA = Section::create([
            'section_name' => 'Section A',
            'class_id' => $this->classPlay->id,
            'session_year_id' => $this->session2027->id,
            'user_id' => $this->adminUser->id,
        ]);

        $this->sectionB = Section::create([
            'section_name' => 'Section B',
            'class_id' => $this->classPlay->id,
            'session_year_id' => $this->session2027->id,
            'user_id' => $this->adminUser->id,
        ]);

        $this->admissionCat = FeeCategory::create(['name' => 'Admission Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $this->sessionCat = FeeCategory::create(['name' => 'Session Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $this->monthlyCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);

        $this->monthlySetup2027 = FeeSetup::create([
            'branch_id' => $this->branch->id,
            'class_id' => $this->classPlay->id,
            'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month' => 'Monthly',
            'amount' => 670.00,
            'status' => 'Active',
            'user_id' => $this->adminUser->id,
        ]);

        app(AdmissionFeeStructureService::class)->createStructure([
            'branch_id' => $this->branch->id,
            'class_id' => $this->classPlay->id,
            'structure_name' => 'Play Admission Fee',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'status' => 'Active',
            'items' => [
                [
                    'fee_category_id' => $this->monthlyCat->id,
                    'head_name' => 'Monthly Tuition Fee (January)',
                    'amount' => '670.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order' => 10,
                ],
                [
                    'fee_category_id' => $this->admissionCat->id,
                    'head_name' => 'Admission Fee',
                    'amount' => '1200.00',
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order' => 20,
                ],
            ],
        ], $this->adminUser->id);

        $this->actingAs($this->adminUser);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'student_name' => 'Mst. Marzia',
            'roll_number' => '11',
            'branch_id' => $this->branch->id,
            'class_id' => $this->classPlay->id,
            'section_id' => $this->sectionA->id,
            'session_year_id' => $this->session2027->id,
            'father_name' => 'Sample Father',
            'father_mobile' => '01700000001',
            'mother_name' => 'Sample Mother',
            'mother_mobile' => '01700000002',
            'guardian_name' => 'Sample Father',
            'guardian_mobile' => '01700000001',
            'dob' => '2021-05-10',
            'gender' => 'Female',
            'present_village' => 'Jalalpur',
            'present_post_office' => 'Jalalpur',
            'present_district' => 'Pabna',
            'present_division' => 'Rajshahi',
            'permanent_village' => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district' => 'Pabna',
            'permanent_division' => 'Rajshahi',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRawStudent(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'student_identity' => '27010P00001',
            'roll_number' => '1',
            'student_name' => 'Existing Peer',
            'dob' => '2021-01-01',
            'gender' => 'Male',
            'father_name' => 'Father',
            'father_mobile' => '01700000101',
            'mother_name' => 'Mother',
            'mother_mobile' => '01700000102',
            'guardian_name' => 'Guardian',
            'guardian_mobile' => '01700000103',
            'present_village' => 'Jalalpur',
            'present_post_office' => 'Jalalpur',
            'present_district' => 'Pabna',
            'present_division' => 'Rajshahi',
            'permanent_village' => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district' => 'Pabna',
            'permanent_division' => 'Rajshahi',
            'branch_id' => $this->branch->id,
            'class_id' => $this->classPlay->id,
            'section_id' => $this->sectionA->id,
            'session_year_id' => $this->session2027->id,
            'status' => 'Active',
            'sms_status' => 'Active',
            'photo' => 'img/boy.png',
            'user_id' => $this->adminUser->id,
        ], $overrides));
    }

    public function test_single_student_fee_generation_scopes_strictly_to_new_student_and_honors_session_custom_fees(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-05 10:00:00'));

        // Unrelated Active student in the same class/session with missing monthly invoices
        $unrelated = $this->createRawStudent([
            'student_identity' => '27010P00001',
            'roll_number' => '1',
            'student_name' => 'Existing Peer',
            'guardian_mobile' => '01700000901',
        ]);

        // Admit 1 new student via HTTP POST /ajax/students
        $res = $this->postJson(route('students.store'), $this->basePayload(['roll_number' => '11']))
            ->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $newStudent = Student::where('student_identity', $res->json('identity'))->firstOrFail();

        // Only the new student received 1 INV-ADM + 11 standalone Monthly Fee invoices (Feb..Dec; Jan covered by package)
        $this->assertSame(1, FeeInvoice::admissionInvoices()->where('student_id', $newStudent->id)->count());
        $this->assertSame(11, FeeInvoice::where('student_id', $newStudent->id)
            ->where('fee_setup_id', $this->monthlySetup2027->id)
            ->count());
        $this->assertSame(0, FeeInvoice::where('student_id', $unrelated->id)->count());

        // Direct unit check on generateForStudentSession with session-scoped StudentCustomFee
        $scopedStudent = $this->createRawStudent([
            'student_identity' => '27010P00002',
            'roll_number' => '12',
            'student_name' => 'Custom Fee Peer',
            'gender' => 'Female',
            'guardian_mobile' => '01700000902',
            'photo' => 'img/girl.png',
        ]);
        $otherSession = SessionYear::create(['session_name' => '2026', 'user_id' => $this->adminUser->id]);
        StudentCustomFee::create([
            'student_id' => $scopedStudent->id,
            'fee_category_id' => $this->monthlyCat->id,
            'session_year_id' => $otherSession->id,
            'amount' => 300.00,
        ]);
        StudentCustomFee::create([
            'student_id' => $scopedStudent->id,
            'fee_category_id' => $this->monthlyCat->id,
            'session_year_id' => $this->session2027->id,
            'amount' => 500.00,
        ]);

        $genRes = app(FeeGenerationService::class)->generateForStudentSession($scopedStudent, $this->session2027->id, $this->adminUser->id);
        $this->assertTrue($genRes['success']);
        $this->assertSame(12, $genRes['total_generated']);
        $this->assertSame(
            '500.00',
            number_format((float) FeeInvoice::where('student_id', $scopedStudent->id)->firstOrFail()->net_amount, 2, '.', '')
        );
        $this->assertSame(0, FeeInvoice::where('student_id', $unrelated->id)->count());
    }

    public function test_idempotency_key_replays_committed_admission_and_returns_409_when_inflight(): void
    {
        $key = (string) Str::uuid();
        $payload = $this->basePayload(['idempotency_key' => $key]);

        $first = $this->postJson(route('students.store'), $payload)
            ->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $second = $this->postJson(route('students.store'), $payload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('idempotent_replay', true)
            ->assertJsonPath('identity', $first->json('identity'))
            ->assertJsonPath('admission_invoice', $first->json('admission_invoice'));

        $this->assertSame(1, Student::count());
        $this->assertSame(1, FeeInvoice::admissionInvoices()->count());
        $this->assertSame($first->json('student_id'), $second->json('student_id'));

        // Simulate in-flight lock held by another request with the same key -> 409
        $busyKey = (string) Str::uuid();
        $scopedKey = hash('sha256', 'student_admission|' . $this->adminUser->id . '|admission_form|' . $busyKey);
        $heldLock = Cache::lock('student_admission_inflight:' . $scopedKey, 30);
        $this->assertTrue($heldLock->get());
        try {
            $this->postJson(route('students.store'), $this->basePayload([
                'roll_number' => '25',
                'student_name' => 'Busy Student',
                'guardian_mobile' => '01799999999',
                'idempotency_key' => $busyKey,
            ]))->assertStatus(409);
        } finally {
            $heldLock->release();
        }
    }

    public function test_d1_active_roll_collision_blocks_store_and_update_but_ignores_inactive_students(): void
    {
        // Historical Inactive student holding Roll 11 MUST NOT block a new Active student
        $this->createRawStudent([
            'student_identity' => '26010P00010',
            'roll_number' => '11',
            'student_name' => 'Former Student',
            'guardian_mobile' => '01700000910',
            'status' => 'Inactive',
        ]);

        // First Active Roll 11 succeeds
        $first = $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '11',
            'student_name' => 'First Active',
            'guardian_mobile' => '01711111111',
        ]))->assertStatus(201);
        $studentA = Student::findOrFail($first->json('student_id'));

        // Second Active Roll 11 in same (branch, session, class, section) MUST be blocked with 422
        $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '11',
            'student_name' => 'Second Active',
            'guardian_mobile' => '01722222222',
        ]))->assertStatus(422)->assertJsonValidationErrors(['roll_number']);

        // Different section with Roll 11 succeeds
        $second = $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '11',
            'section_id' => $this->sectionB->id,
            'student_name' => 'Section B Student',
            'guardian_mobile' => '01733333333',
        ]))->assertStatus(201);
        $studentB = Student::findOrFail($second->json('student_id'));

        // Update: keeping own roll succeeds
        $this->putJson(route('students.update', $studentA->id), [
            'roll_number' => '11',
            'student_name' => 'First Active Updated',
        ])->assertStatus(200);

        // Update: stealing Student A's roll inside Section A fails with 422
        $this->putJson(route('students.update', $studentB->id), [
            'section_id' => $this->sectionA->id,
            'roll_number' => '11',
        ])->assertStatus(422)->assertJsonValidationErrors(['roll_number']);
    }

    public function test_d2_duplicate_name_class_mobile_warns_without_caching_key_and_allows_explicit_override(): void
    {
        $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '11',
            'student_name' => 'Mst. Marzia',
            'guardian_mobile' => '01755550001',
        ]))->assertStatus(201);

        $twinKey = (string) Str::uuid();

        // Matching normalized name + Bangla-digit guardian mobile in same (branch, session, class) -> 422 duplicate_warning
        $warn = $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '12',
            'student_name' => '  mst.   marzia ',
            'guardian_mobile' => '০১৭৫৫৫৫০০০১',
            'idempotency_key' => $twinKey,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('duplicate_warning', true)
            ->assertJsonPath('duplicates.0.roll_number', '11')
            ->assertJsonPath('duplicates.0.section_name', 'Section A');

        // Must NOT echo raw phone number in warning payload
        $this->assertStringNotContainsString('01755550001', $warn->getContent());
        $this->assertSame(1, Student::count());

        // Retry with EXACT SAME idempotency_key + confirm_duplicate = 1 MUST succeed (422 was never cached)
        $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '12',
            'student_name' => '  mst.   marzia ',
            'guardian_mobile' => '০১৭৫৫৫৫০০০১',
            'idempotency_key' => $twinKey,
            'confirm_duplicate' => 1,
        ]))
            ->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $this->assertSame(2, Student::count());
    }

    public function test_destroy_cleans_unpaid_multi_head_allocations_and_blocks_students_with_payments(): void
    {
        $unpaidRes = $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '11',
            'student_name' => 'Unpaid Duplicate',
            'guardian_mobile' => '01766660001',
        ]))->assertStatus(201);
        $unpaidStudent = Student::findOrFail($unpaidRes->json('student_id'));
        $this->assertGreaterThan(0, AdmissionInvoiceHeadAllocation::where('student_id', $unpaidStudent->id)->count());

        $this->deleteJson(route('students.destroy', $unpaidStudent->id))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('students', ['id' => $unpaidStudent->id]);
        $this->assertSame(0, AdmissionInvoiceHeadAllocation::where('student_id', $unpaidStudent->id)->count());
        $this->assertSame(0, FeeInvoice::where('student_id', $unpaidStudent->id)->count());

        // Student with payment record MUST be blocked with 422
        $paidRes = $this->postJson(route('students.store'), $this->basePayload([
            'roll_number' => '12',
            'student_name' => 'Paid Student',
            'guardian_mobile' => '01766660002',
        ]))->assertStatus(201);
        $paidStudent = Student::findOrFail($paidRes->json('student_id'));
        $admInv = FeeInvoice::admissionInvoices()->where('student_id', $paidStudent->id)->firstOrFail();

        FeePayment::create([
            'receipt_no' => 'REC-TEST-0001',
            'fee_invoice_id' => $admInv->id,
            'student_id' => $paidStudent->id,
            'branch_id' => $this->branch->id,
            'paid_amount' => 100.00,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'status' => 'Active',
            'collected_by' => $this->adminUser->id,
        ]);

        $this->deleteJson(route('students.destroy', $paidStudent->id))->assertStatus(422);
        $this->assertDatabaseHas('students', ['id' => $paidStudent->id]);
        $this->assertSame(1, DB::table('fee_payments')->where('student_id', $paidStudent->id)->count());
    }

    public function test_admission_and_edit_blades_target_explicit_submit_buttons_and_stay_hygienic(): void
    {
        $admission = file_get_contents(resource_path('views/pages/students/admission.blade.php'));
        $edit = file_get_contents(resource_path('views/pages/students/edit.blade.php'));

        $this->assertStringContainsString('id="confirmAdmissionBtn"', $admission);
        $this->assertStringContainsString('id="admissionIdempotencyKey"', $admission);
        $this->assertStringContainsString('name="idempotency_key"', $admission);
        $this->assertStringContainsString('name="confirm_duplicate"', $admission);
        $this->assertStringContainsString('id="duplicateWarningBanner"', $admission);
        $this->assertStringContainsString('isAdmissionSubmitting', $admission);
        $this->assertStringNotContainsString("document.querySelector('button[type=\"submit\"]')", $admission);
        $this->assertStringNotContainsString('x-html', $admission);

        $this->assertStringContainsString('id="updateStudentBtn"', $edit);
        $this->assertStringContainsString('isStudentUpdateSubmitting', $edit);
        $this->assertStringNotContainsString("document.querySelector('button[type=\"submit\"]')", $edit);
        $this->assertStringNotContainsString('x-html', $edit);
    }
}
