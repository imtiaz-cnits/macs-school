<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\StaffTimingResolver;
use App\Services\StudentPhotoOptimizationService;
use Carbon\Carbon;
use Exception;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use RuntimeException;

class TeacherController extends Controller
{
    /**
     * Collect distinct, trimmed, case-insensitively deduplicated values
     * from non-Super-Admin `teachers` rows for searchable dropdowns.
     *
     * @return list<string>
     */
    protected function distinctFieldOptions(string $column): array
    {
        if (!in_array($column, ['designation', 'department'], true)) {
            return [];
        }

        $rawValues = Teacher::excludeSuperAdmin()
            ->whereNotNull($column)
            ->pluck($column);

        $seen = [];
        $options = [];

        foreach ($rawValues as $value) {
            $trimmed = preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '';
            if ($trimmed === '') {
                continue;
            }

            $key = mb_strtolower($trimmed, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $options[] = $trimmed;
        }

        natcasesort($options);

        return array_values($options);
    }

    /**
     * Prepare staff attendance shift options for Create / Edit forms.
     *
     * @return list<array{id: int, label: string}>
     */
    protected function loadStaffShifts(): array
    {
        return Shift::query()
            ->where('type', 'staff')
            ->orderBy('in_time_start')
            ->orderBy('id')
            ->get(['id', 'name', 'shift_name', 'in_time_start', 'in_time_end', 'out_time'])
            ->map(static function (Shift $shift): array {
                $baseName = (string) ($shift->name ?: $shift->shift_name ?: 'Staff Shift');
                $timeRange = ($shift->in_time_start && $shift->out_time)
                    ? ' (' . Carbon::parse($shift->in_time_start, 'Asia/Dhaka')->format('h:i A')
                        . ' – ' . Carbon::parse($shift->out_time, 'Asia/Dhaka')->format('h:i A') . ')'
                    : '';

                return [
                    'id'    => (int) $shift->id,
                    'label' => $baseName . $timeRange,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Render Teachers & Staffs directory page.
     */
    public function indexPage(): View
    {
        return view('pages.teachers.index', [
            'designationOptions' => $this->distinctFieldOptions('designation'),
            'departmentOptions'  => $this->distinctFieldOptions('department'),
        ]);
    }

    /**
     * Render Add New Teacher & Staff form page.
     */
    public function createPage(): View
    {
        return view('pages.teachers.create', [
            'designationOptions' => $this->distinctFieldOptions('designation'),
            'departmentOptions'  => $this->distinctFieldOptions('department'),
            'staffShifts'        => $this->loadStaffShifts(),
            'defaultTiming'      => app(StaffTimingResolver::class)->getDefaultSummary(),
        ]);
    }

    /**
     * Render Teacher & Staff profile view page (404 on Super Admin targets).
     */
    public function viewPage(int $id): View
    {
        Teacher::excludeSuperAdmin()->findOrFail($id);

        return view('pages.teachers.view', ['id' => $id]);
    }

    /**
     * Render Edit Teacher & Staff form page (404 on Super Admin targets).
     */
    public function editPage(int $id): View
    {
        Teacher::excludeSuperAdmin()->findOrFail($id);

        return view('pages.teachers.edit', [
            'id'                 => $id,
            'designationOptions' => $this->distinctFieldOptions('designation'),
            'departmentOptions'  => $this->distinctFieldOptions('department'),
            'staffShifts'        => $this->loadStaffShifts(),
            'defaultTiming'      => app(StaffTimingResolver::class)->getDefaultSummary(),
        ]);
    }

    /**
     * Normalize optional time input (`H:i` or `H:i:s`) into `H:i` (or null when blank).
     */
    private function normalizeInputTime(mixed $value): ?string
    {
        $raw = is_string($value) ? trim($value) : '';
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $raw, $m) === 1) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return $raw;
    }

    /**
     * Validate optional custom `in-out` timing fields, including late grace window bounds.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string>|null
     */
    private function validateCustomTimingBounds(array $validated): ?array
    {
        $in = $validated['custom_in_time'] ?? null;
        $out = $validated['custom_out_time'] ?? null;
        $late = $validated['custom_late_time_end'] ?? null;

        if ($late !== null && $late !== '') {
            if ($in === null || $in === '' || $out === null || $out === '') {
                return ['custom_late_time_end' => 'Custom Late Grace Time requires both Custom In Time and Custom Out Time.'];
            }
            if ($late < $in) {
                return ['custom_late_time_end' => 'Custom Late Grace Time cannot be earlier than Custom In Time.'];
            }
            if ($late >= $out) {
                return ['custom_late_time_end' => 'Custom Late Grace Time must be earlier than Custom Out Time.'];
            }
        }

        return null;
    }

    /**
     * Return whether a `users` row owns historical records that must never be cascade-deleted.
     */
    private function userHasOwnedAuditRecords(int $userId): bool
    {
        $checks = [
            ['fee_payments', 'collected_by'],
            ['fee_invoices', 'user_id'],
            ['students', 'user_id'],
            ['attendances', 'user_id'],
            ['teachers', 'created_by'],
            ['branches', 'user_id'],
            ['classes', 'user_id'],
            ['sections', 'user_id'],
            ['session_years', 'user_id'],
            ['shifts', 'user_id'],
        ];

        foreach ($checks as [$table, $column]) {
            if (DB::table($table)->where($column, $userId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return filtered Teachers & Staffs JSON list (unconditionally excluding Super Admin).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Teacher::excludeSuperAdmin()->with(['user', 'shift'])->latest();

            if ($request->filled('search')) {
                $search = trim((string) $request->input('search'));
                $query->where(static function ($q) use ($search): void {
                    $q->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('email', 'LIKE', "%{$search}%")
                        ->orWhere('employee_id', 'LIKE', "%{$search}%")
                        ->orWhere('phone', 'LIKE', "%{$search}%")
                        ->orWhere('designation', 'LIKE', "%{$search}%")
                        ->orWhere('department', 'LIKE', "%{$search}%")
                        ->orWhere('biometric_id', 'LIKE', "%{$search}%")
                        ->orWhereHas('user', static function ($userQuery) use ($search): void {
                            $userQuery->where('name', 'LIKE', "%{$search}%")
                                ->orWhere('email', 'LIKE', "%{$search}%");
                        });
                });
            }

            if ($request->filled('designation')) {
                $designation = trim((string) $request->input('designation'));
                $query->whereRaw('LOWER(TRIM(designation)) = ?', [mb_strtolower($designation, 'UTF-8')]);
            }

            if ($request->filled('department')) {
                $department = trim((string) $request->input('department'));
                $query->whereRaw('LOWER(TRIM(department)) = ?', [mb_strtolower($department, 'UTF-8')]);
            }

            $teachers = $query->get();
            $timingResolver = app(StaffTimingResolver::class);
            $defaultShift = $timingResolver->getDefaultStaffShift();

            $formattedData = $teachers->map(static function (Teacher $t) use ($timingResolver, $defaultShift): array {
                $hasLogin = $t->user_id !== null;
                $loginSuspended = $hasLogin && $t->user?->suspended_at !== null;
                $timing = $timingResolver->resolveSummary($t, $defaultShift);

                return [
                    'id'              => $t->id,
                    'user_id'         => $t->user_id,
                    'name'            => $t->display_name,
                    'email'           => $t->user?->email ?? $t->email,
                    'phone'           => $t->phone,
                    'employee_id'     => $t->employee_id,
                    'designation'     => $t->designation,
                    'department'      => $t->department,
                    'biometric_id'    => $t->biometric_id,
                    'shift_id'        => $t->shift_id,
                    'shift_name'      => $t->shift?->name ?? $t->shift?->shift_name,
                    'has_login'       => $hasLogin,
                    'login_suspended' => $loginSuspended,
                    'login_status'    => !$hasLogin ? 'none' : ($loginSuspended ? 'suspended' : 'active'),
                    'timing'          => $timing,
                    'photo'           => $t->photo,
                    'joining_date'    => $t->joining_date,
                    'gender'          => $t->gender,
                    'blood_group'     => $t->blood_group,
                ];
            });

            return response()->json(['status' => 'success', 'teacherData' => $formattedData], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Failed to fetch data'], 500);
        }
    }

    /**
     * Register a new Teacher / Staff record with optional User login account (D1=A) and optional custom timing (D3=A, D4=A).
     */
    public function store(Request $request): JsonResponse
    {
        $designation = preg_replace('/\s+/u', ' ', trim((string) $request->input('designation', ''))) ?? '';
        $rawDepartment = preg_replace('/\s+/u', ' ', trim((string) $request->input('department', ''))) ?? '';
        $department = $rawDepartment === '' ? null : $rawDepartment;
        $createLogin = $request->has('create_login_account') ? $request->boolean('create_login_account') : true;

        $rawEmail = trim((string) $request->input('email', ''));
        $request->merge([
            'designation'          => $designation,
            'department'           => $department,
            'email'                => $rawEmail === '' ? null : $rawEmail,
            'password'             => $request->filled('password') ? (string) $request->input('password') : null,
            'create_login_account' => $createLogin,
            'custom_in_time'       => $this->normalizeInputTime($request->input('custom_in_time')),
            'custom_out_time'      => $this->normalizeInputTime($request->input('custom_out_time')),
            'custom_late_time_end' => $this->normalizeInputTime($request->input('custom_late_time_end')),
        ]);

        $validated = $request->validate([
            'name'                 => 'required|string|max:255',
            'create_login_account' => 'boolean',
            'email'                => $createLogin ? 'required|email|unique:users,email' : 'nullable|email|max:255',
            'password'             => $createLogin ? 'required|string|min:6' : 'nullable|string|min:6',
            'employee_id'          => 'required|string|max:255|unique:teachers,employee_id',
            'biometric_id'         => 'nullable|string|max:255|unique:teachers,biometric_id',
            'shift_id'             => 'nullable|integer|exists:shifts,id',
            'custom_in_time'       => 'nullable|required_with:custom_out_time|date_format:H:i',
            'custom_out_time'      => 'nullable|required_with:custom_in_time|date_format:H:i|after:custom_in_time',
            'custom_late_time_end' => 'nullable|date_format:H:i',
            'designation'          => 'required|string|max:255',
            'department'           => 'nullable|string|max:255',
            'phone'                => 'required|string|max:20',
            'address'              => 'required|string',
            'gender'               => 'required|string|max:50',
            'blood_group'          => 'nullable|string|max:20',
            'joining_date'         => 'required|date',
            'photo'                => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($timingError = $this->validateCustomTimingBounds($validated)) {
            return response()->json([
                'status'  => 'error',
                'message' => reset($timingError),
                'errors'  => collect($timingError)->map(static fn (string $m): array => [$m])->all(),
            ], 422);
        }

        $photoOptimizer = app(StudentPhotoOptimizationService::class);
        $photoPath = null;
        if ($request->hasFile('photo')) {
            try {
                $photoPath = $photoOptimizer->storeOptimizedUploadedPhoto(
                    $request->file('photo'),
                    'teacher_photos',
                    600,
                    600,
                    80
                );
            } catch (RuntimeException $e) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $e->getMessage(),
                    'errors'  => ['photo' => [$e->getMessage()]],
                ], 422);
            }
        }

        DB::beginTransaction();

        try {
            $user = null;
            if ($createLogin) {
                $user = User::create([
                    'name'     => trim($validated['name']),
                    'email'    => trim((string) $validated['email']),
                    'password' => Hash::make((string) $validated['password']),
                ]);

                if ($teacherRole = Role::where('slug', 'teacher')->first()) {
                    $user->roles()->syncWithoutDetaching([$teacherRole->id]);
                }
            }

            $teacher = Teacher::create([
                'user_id'              => $user?->id,
                'name'                 => trim($validated['name']),
                'email'                => $validated['email'] ?? null,
                'employee_id'          => trim($validated['employee_id']),
                'biometric_id'         => isset($validated['biometric_id']) && trim($validated['biometric_id']) !== '' ? trim($validated['biometric_id']) : null,
                'shift_id'             => isset($validated['shift_id']) && $validated['shift_id'] !== '' ? (int) $validated['shift_id'] : null,
                'custom_in_time'       => !empty($validated['custom_in_time']) ? $validated['custom_in_time'] . ':00' : null,
                'custom_out_time'      => !empty($validated['custom_out_time']) ? $validated['custom_out_time'] . ':00' : null,
                'custom_late_time_end' => !empty($validated['custom_late_time_end']) ? $validated['custom_late_time_end'] . ':00' : null,
                'designation'          => $validated['designation'],
                'department'           => $validated['department'] ?? null,
                'phone'                => trim($validated['phone']),
                'address'              => trim($validated['address']),
                'gender'               => trim($validated['gender']),
                'blood_group'          => isset($validated['blood_group']) && trim($validated['blood_group']) !== '' ? trim($validated['blood_group']) : null,
                'joining_date'         => $validated['joining_date'],
                'photo'                => $photoPath,
                'created_by'           => $request->user()->id,
            ]);

            DB::commit();

            if ($user !== null) {
                app(AccessControlService::class)->forgetUserCache($user);
            }

            return response()->json([
                'status'    => 'success',
                'has_login' => $user !== null,
                'data'      => ['id' => $teacher->id, 'user_id' => $user?->id],
                'message'   => $user !== null
                    ? 'Teacher / staff member added and login account created successfully!'
                    : 'Teacher / staff member added successfully (no dashboard login account).',
            ], 201);
        } catch (Exception $e) {
            DB::rollBack();

            if ($photoPath !== null) {
                $photoOptimizer->deleteReplacedPhoto($photoPath);
            }

            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to add teacher / staff member!',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a single Teacher / Staff record (404 on Super Admin targets).
     */
    public function show($id): JsonResponse
    {
        try {
            $teacher = Teacher::excludeSuperAdmin()->with(['user', 'creator', 'shift'])->findOrFail($id);
            $timingResolver = app(StaffTimingResolver::class);
            $hasLogin = $teacher->user_id !== null;
            $loginSuspended = $hasLogin && $teacher->user?->suspended_at !== null;

            $payload = $teacher->toArray();
            $payload['display_name'] = $teacher->display_name;
            $payload['name'] = $teacher->display_name;
            $payload['email'] = $teacher->user?->email ?? $teacher->email;
            $payload['has_login'] = $hasLogin;
            $payload['login_suspended'] = $loginSuspended;
            $payload['login_status'] = !$hasLogin ? 'none' : ($loginSuspended ? 'suspended' : 'active');
            $payload['suspension_reason'] = $teacher->user?->suspension_reason;
            $payload['custom_in_time'] = $timingResolver->normalizeTime($teacher->custom_in_time) ? substr($timingResolver->normalizeTime($teacher->custom_in_time), 0, 5) : null;
            $payload['custom_out_time'] = $timingResolver->normalizeTime($teacher->custom_out_time) ? substr($timingResolver->normalizeTime($teacher->custom_out_time), 0, 5) : null;
            $payload['custom_late_time_end'] = $timingResolver->normalizeTime($teacher->custom_late_time_end) ? substr($timingResolver->normalizeTime($teacher->custom_late_time_end), 0, 5) : null;
            $payload['timing'] = $timingResolver->resolveSummary($teacher);

            return response()->json(['status' => 'success', 'data' => $payload], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Teacher / staff member not found'], 404);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Teacher / staff member not found'], 404);
        }
    }

    /**
     * Update a Teacher / Staff record (supports optional login lifecycle transitions D1=A, D2=A and custom timing D3=A, D4=A).
     */
    public function update(Request $request, $id): JsonResponse
    {
        $teacher = Teacher::excludeSuperAdmin()->with('user')->findOrFail($id);
        $userId = $teacher->user_id;

        $designation = preg_replace('/\s+/u', ' ', trim((string) $request->input('designation', ''))) ?? '';
        $rawDepartment = preg_replace('/\s+/u', ' ', trim((string) $request->input('department', ''))) ?? '';
        $department = $rawDepartment === '' ? null : $rawDepartment;

        $loginAction = strtolower(trim((string) $request->input('login_action', 'keep')));
        if (!in_array($loginAction, ['keep', 'enable', 'suspend', 'reactivate'], true)) {
            $loginAction = 'keep';
        }
        if ($userId === null && $request->boolean('create_login_account')) {
            $loginAction = 'enable';
        }

        $rawEmail = trim((string) $request->input('email', ''));
        $mergeData = [
            'designation'  => $designation,
            'department'   => $department,
            'email'        => $rawEmail === '' ? null : $rawEmail,
            'password'     => $request->filled('password') ? (string) $request->input('password') : null,
            'login_action' => $loginAction,
        ];
        if ($request->has('custom_in_time')) {
            $mergeData['custom_in_time'] = $this->normalizeInputTime($request->input('custom_in_time'));
        }
        if ($request->has('custom_out_time')) {
            $mergeData['custom_out_time'] = $this->normalizeInputTime($request->input('custom_out_time'));
        }
        if ($request->has('custom_late_time_end')) {
            $mergeData['custom_late_time_end'] = $this->normalizeInputTime($request->input('custom_late_time_end'));
        }
        $request->merge($mergeData);

        if ($loginAction === 'enable' && $userId === null) {
            $emailRule = 'required|email|unique:users,email';
            $passwordRule = 'required|string|min:6';
        } elseif ($userId !== null) {
            $emailRule = 'required|email|unique:users,email,' . $userId;
            $passwordRule = 'nullable|string|min:6';
        } else {
            $emailRule = 'nullable|email|max:255';
            $passwordRule = 'nullable|string|min:6';
        }

        $rules = [
            'name'                 => 'required|string|max:255',
            'email'                => $emailRule,
            'password'             => $passwordRule,
            'login_action'         => 'in:keep,enable,suspend,reactivate',
            'suspension_reason'    => 'nullable|string|max:255',
            'employee_id'          => 'required|string|max:255|unique:teachers,employee_id,' . $teacher->id,
            'biometric_id'         => 'nullable|string|max:255|unique:teachers,biometric_id,' . $teacher->id,
            'shift_id'             => 'nullable|integer|exists:shifts,id',
            'designation'          => 'required|string|max:255',
            'department'           => 'nullable|string|max:255',
            'phone'                => 'required|string|max:20',
            'address'              => 'required|string',
            'gender'               => 'required|string|max:50',
            'blood_group'          => 'nullable|string|max:20',
            'joining_date'         => 'required|date',
            'photo'                => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ];

        $hasTimingInput = $request->has('custom_in_time') || $request->has('custom_out_time') || $request->has('custom_late_time_end');
        if ($hasTimingInput) {
            $rules['custom_in_time'] = 'nullable|required_with:custom_out_time|date_format:H:i';
            $rules['custom_out_time'] = 'nullable|required_with:custom_in_time|date_format:H:i|after:custom_in_time';
            $rules['custom_late_time_end'] = 'nullable|date_format:H:i';
        }

        $validated = $request->validate($rules);

        if ($hasTimingInput && ($timingError = $this->validateCustomTimingBounds($validated))) {
            return response()->json([
                'status'  => 'error',
                'message' => reset($timingError),
                'errors'  => collect($timingError)->map(static fn (string $m): array => [$m])->all(),
            ], 422);
        }

        if ($loginAction === 'suspend' && $userId !== null && (int) $userId === (int) $request->user()?->id) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You cannot suspend your own login account.',
            ], 422);
        }

        $photoOptimizer = app(StudentPhotoOptimizationService::class);
        $oldPhotoPath = $teacher->photo;
        $newPhotoPath = null;
        $photoPath = $oldPhotoPath;

        if ($request->hasFile('photo')) {
            try {
                $newPhotoPath = $photoOptimizer->storeOptimizedUploadedPhoto(
                    $request->file('photo'),
                    'teacher_photos',
                    600,
                    600,
                    80
                );
                $photoPath = $newPhotoPath;
            } catch (RuntimeException $e) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $e->getMessage(),
                    'errors'  => ['photo' => [$e->getMessage()]],
                ], 422);
            }
        }

        DB::beginTransaction();

        try {
            $affectedUser = null;
            $newUserId = $userId;

            if ($userId === null && $loginAction === 'enable') {
                $affectedUser = User::create([
                    'name'     => trim($validated['name']),
                    'email'    => trim((string) $validated['email']),
                    'password' => Hash::make((string) $validated['password']),
                ]);
                if ($teacherRole = Role::where('slug', 'teacher')->first()) {
                    $affectedUser->roles()->syncWithoutDetaching([$teacherRole->id]);
                }
                $newUserId = $affectedUser->id;
            } elseif ($userId !== null) {
                $affectedUser = User::findOrFail($userId);
                $userUpdates = [
                    'name'  => trim($validated['name']),
                    'email' => trim((string) $validated['email']),
                ];
                if (!empty($validated['password'])) {
                    $userUpdates['password'] = Hash::make((string) $validated['password']);
                }
                $affectedUser->update($userUpdates);

                if ($loginAction === 'suspend') {
                    $reason = trim((string) ($validated['suspension_reason'] ?? ''))
                        ?: 'Login access disabled from Teachers & Staffs profile.';
                    $affectedUser->suspend($reason);
                } elseif ($loginAction === 'reactivate') {
                    if (method_exists($affectedUser, 'unsuspend')) {
                        $affectedUser->unsuspend();
                    }
                    $affectedUser->forceFill([
                        'suspended_at'      => null,
                        'suspension_reason' => null,
                    ])->save();
                }
            }

            $teacherUpdateData = [
                'user_id'      => $newUserId,
                'name'         => trim($validated['name']),
                'email'        => $validated['email'] ?? null,
                'employee_id'  => trim($validated['employee_id']),
                'biometric_id' => isset($validated['biometric_id']) && trim($validated['biometric_id']) !== '' ? trim($validated['biometric_id']) : null,
                'designation'  => $validated['designation'],
                'department'   => $validated['department'] ?? null,
                'phone'        => trim($validated['phone']),
                'address'      => trim($validated['address']),
                'gender'       => trim($validated['gender']),
                'blood_group'  => isset($validated['blood_group']) && trim($validated['blood_group']) !== '' ? trim($validated['blood_group']) : null,
                'joining_date' => $validated['joining_date'],
                'photo'        => $photoPath,
            ];

            if ($request->has('shift_id')) {
                $teacherUpdateData['shift_id'] = isset($validated['shift_id']) && $validated['shift_id'] !== '' ? (int) $validated['shift_id'] : null;
            }
            if ($hasTimingInput) {
                $teacherUpdateData['custom_in_time'] = !empty($validated['custom_in_time']) ? $validated['custom_in_time'] . ':00' : null;
                $teacherUpdateData['custom_out_time'] = !empty($validated['custom_out_time']) ? $validated['custom_out_time'] . ':00' : null;
                $teacherUpdateData['custom_late_time_end'] = !empty($validated['custom_late_time_end']) ? $validated['custom_late_time_end'] . ':00' : null;
            }

            $teacher->update($teacherUpdateData);

            DB::commit();

            if ($affectedUser !== null) {
                app(AccessControlService::class)->forgetUserCache($affectedUser);
            }

            if ($newPhotoPath !== null && $oldPhotoPath && $oldPhotoPath !== $newPhotoPath) {
                $photoOptimizer->deleteReplacedPhoto($oldPhotoPath);
            }

            return response()->json(['status' => 'success', 'message' => 'Teacher / staff member updated successfully!'], 200);
        } catch (Exception $e) {
            DB::rollBack();

            if ($newPhotoPath !== null) {
                $photoOptimizer->deleteReplacedPhoto($newPhotoPath);
            }

            return response()->json(['status' => 'error', 'message' => 'Update Failed!', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Delete a Teacher / Staff member cleanly (handles NULL user_id and guards audit/financial FKs).
     */
    public function destroy($id): JsonResponse
    {
        $teacher = Teacher::excludeSuperAdmin()->findOrFail($id);
        $oldPhotoPath = $teacher->photo;
        $userId = $teacher->user_id;

        if ($userId !== null && $this->userHasOwnedAuditRecords((int) $userId)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Cannot delete this member because the linked login account owns historical school or financial records. Suspend login access from Edit instead.',
            ], 422);
        }

        try {
            DB::transaction(function () use ($teacher, $userId): void {
                $teacher->delete();
                if ($userId !== null) {
                    $user = User::find($userId);
                    if ($user) {
                        $user->delete();
                    }
                }
            });

            if ($oldPhotoPath) {
                app(StudentPhotoOptimizationService::class)->deleteReplacedPhoto($oldPhotoPath);
            }

            return response()->json(['status' => 'success', 'message' => 'Teacher / staff member deleted successfully!'], 200);
        } catch (QueryException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Cannot delete this member because related records still reference this account. Suspend login access from Edit instead.',
            ], 422);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Delete Failed!'], 500);
        }
    }

    /**
     * Push a specific staff/teacher to the biometric attendance machine (404 on Super Admin targets).
     */
    public function pushToDevice($id): JsonResponse
    {
        $teacher = Teacher::excludeSuperAdmin()->with('user')->find($id);
        if (!$teacher) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Staff record not found.',
            ], 404);
        }

        try {
            $zkService = app(\App\Services\ZktecoService::class);
            $cleanName = substr(preg_replace('/[^A-Za-z0-9\s]/', '', $teacher->display_name), 0, 24);
            if (empty($cleanName)) {
                $cleanName = 'Staff ' . $teacher->id;
            }

            $deviceId = $teacher->biometric_id ? (int) preg_replace('/[^0-9]/', '', $teacher->biometric_id) : (10000 + $teacher->id);

            if (empty($teacher->biometric_id)) {
                $teacher->update(['biometric_id' => (string) $deviceId]);
            }

            if ($zkService->getMode() === 'simulation') {
                return response()->json([
                    'status'  => 'success',
                    'message' => "[Simulation] Staff {$cleanName} (Device ID: {$deviceId}) pushed to device successfully!",
                ], 200);
            }

            $zk = new \Jmrashed\Zkteco\Lib\ZKTeco($zkService->getIp(), $zkService->getPort());
            if (!$zk->connect()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Unable to establish connection with ZKTeco biometric device.',
                ], 500);
            }

            $zk->disableDevice();

            $cardno = 0;
            $zk->setUser($deviceId, $deviceId, $cleanName, '', 0, $cardno);

            $zk->enableDevice();
            $zk->disconnect();

            return response()->json([
                'status'  => 'success',
                'message' => "Staff {$cleanName} (Device ID: {$deviceId}) successfully pushed to biometric device.",
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to push staff to device: ' . $e->getMessage(),
            ], 500);
        }
    }
}
