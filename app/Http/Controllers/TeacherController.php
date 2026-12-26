<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\StudentPhotoOptimizationService;
use Carbon\Carbon;
use Exception;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        ]);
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
                    $q->where('employee_id', 'LIKE', "%{$search}%")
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

            $formattedData = $teachers->map(static function (Teacher $t): array {
                return [
                    'id'           => $t->id,
                    'name'         => $t->user->name ?? 'Unknown User',
                    'email'        => $t->user->email ?? 'No Email',
                    'phone'        => $t->phone,
                    'employee_id'  => $t->employee_id,
                    'designation'  => $t->designation,
                    'department'   => $t->department,
                    'biometric_id' => $t->biometric_id,
                    'shift_id'     => $t->shift_id,
                    'shift_name'   => $t->shift?->name ?? $t->shift?->shift_name,
                    'photo'        => $t->photo,
                    'joining_date' => $t->joining_date,
                    'gender'       => $t->gender,
                    'blood_group'  => $t->blood_group,
                ];
            });

            return response()->json(['status' => 'success', 'teacherData' => $formattedData], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Failed to fetch data'], 500);
        }
    }

    /**
     * Register a new Teacher / Staff record and linked User login account.
     */
    public function store(Request $request): JsonResponse
    {
        $designation = preg_replace('/\s+/u', ' ', trim((string) $request->input('designation', ''))) ?? '';
        $rawDepartment = preg_replace('/\s+/u', ' ', trim((string) $request->input('department', ''))) ?? '';
        $department = $rawDepartment === '' ? null : $rawDepartment;

        $request->merge([
            'designation' => $designation,
            'department'  => $department,
        ]);

        $validated = $request->validate([
            'name'         => 'required|string|max:255',
            'email'        => 'required|email|unique:users,email',
            'password'     => 'required|string|min:6',
            'employee_id'  => 'required|string|max:255|unique:teachers,employee_id',
            'biometric_id' => 'nullable|string|max:255|unique:teachers,biometric_id',
            'shift_id'     => 'nullable|integer|exists:shifts,id',
            'designation'  => 'required|string|max:255',
            'department'   => 'nullable|string|max:255',
            'phone'        => 'required|string|max:20',
            'address'      => 'required|string',
            'gender'       => 'required|string|max:50',
            'blood_group'  => 'nullable|string|max:20',
            'joining_date' => 'required|date',
            'photo'        => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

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
            $user = User::create([
                'name'     => trim($validated['name']),
                'email'    => trim($validated['email']),
                'password' => Hash::make($validated['password']),
            ]);

            if ($teacherRole = Role::where('slug', 'teacher')->first()) {
                $user->roles()->syncWithoutDetaching([$teacherRole->id]);
            }

            Teacher::create([
                'user_id'      => $user->id,
                'employee_id'  => trim($validated['employee_id']),
                'biometric_id' => isset($validated['biometric_id']) && trim($validated['biometric_id']) !== '' ? trim($validated['biometric_id']) : null,
                'shift_id'     => isset($validated['shift_id']) && $validated['shift_id'] !== '' ? (int) $validated['shift_id'] : null,
                'designation'  => $validated['designation'],
                'department'   => $validated['department'] ?? null,
                'phone'        => trim($validated['phone']),
                'address'      => trim($validated['address']),
                'gender'       => trim($validated['gender']),
                'blood_group'  => isset($validated['blood_group']) && trim($validated['blood_group']) !== '' ? trim($validated['blood_group']) : null,
                'joining_date' => $validated['joining_date'],
                'photo'        => $photoPath,
                'created_by'   => $request->user()->id,
            ]);

            DB::commit();

            app(AccessControlService::class)->forgetUserCache($user);

            return response()->json([
                'status'  => 'success',
                'message' => 'Teacher / staff member added and user account created successfully!',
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

            return response()->json(['status' => 'success', 'data' => $teacher], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Teacher / staff member not found'], 404);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Teacher / staff member not found'], 404);
        }
    }

    /**
     * Update a Teacher / Staff record (404 on Super Admin targets).
     */
    public function update(Request $request, $id): JsonResponse
    {
        $teacher = Teacher::excludeSuperAdmin()->findOrFail($id);
        $userId = $teacher->user_id;

        $designation = preg_replace('/\s+/u', ' ', trim((string) $request->input('designation', ''))) ?? '';
        $rawDepartment = preg_replace('/\s+/u', ' ', trim((string) $request->input('department', ''))) ?? '';
        $department = $rawDepartment === '' ? null : $rawDepartment;

        $request->merge([
            'designation' => $designation,
            'department'  => $department,
        ]);

        $validated = $request->validate([
            'name'         => 'required|string|max:255',
            'email'        => 'required|email|unique:users,email,' . $userId,
            'password'     => 'nullable|string|min:6',
            'employee_id'  => 'required|string|max:255|unique:teachers,employee_id,' . $teacher->id,
            'biometric_id' => 'nullable|string|max:255|unique:teachers,biometric_id,' . $teacher->id,
            'shift_id'     => 'nullable|integer|exists:shifts,id',
            'designation'  => 'required|string|max:255',
            'department'   => 'nullable|string|max:255',
            'phone'        => 'required|string|max:20',
            'address'      => 'required|string',
            'gender'       => 'required|string|max:50',
            'blood_group'  => 'nullable|string|max:20',
            'joining_date' => 'required|date',
            'photo'        => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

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
            $userData = [
                'name'  => trim($validated['name']),
                'email' => trim($validated['email']),
            ];

            if (!empty($validated['password'])) {
                $userData['password'] = Hash::make($validated['password']);
            }

            User::where('id', $userId)->update($userData);

            $teacherUpdateData = [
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

            $teacher->update($teacherUpdateData);

            DB::commit();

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
     * Delete a Teacher / Staff member and linked User account (404 on Super Admin targets).
     */
    public function destroy($id): JsonResponse
    {
        $teacher = Teacher::excludeSuperAdmin()->findOrFail($id);
        $oldPhotoPath = $teacher->photo;

        try {
            $user = User::findOrFail($teacher->user_id);

            $user->delete();

            if ($oldPhotoPath) {
                app(StudentPhotoOptimizationService::class)->deleteReplacedPhoto($oldPhotoPath);
            }

            return response()->json(['status' => 'success', 'message' => 'Teacher / staff member deleted successfully!'], 200);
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
            $cleanName = substr(preg_replace('/[^A-Za-z0-9\s]/', '', $teacher->user->name ?? 'Staff ' . $teacher->id), 0, 24);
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
