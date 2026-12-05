<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ActivityLogger
{
    /**
     * Nesting counter for temporary logging suspension (`withoutLogging`).
     */
    protected static int $pauseDepth = 0;

    /**
     * Re-entrancy guard to prevent recursive logging loops.
     */
    protected static bool $isRecording = false;

    /**
     * Cached table existence flag per connection name to avoid repeated schema probes.
     *
     * @var array<string, bool>
     */
    protected static array $tableExistsCache = [];

    /**
     * Execute a callback without recording any activity logs.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutLogging(callable $callback): mixed
    {
        self::$pauseDepth++;

        try {
            return $callback();
        } finally {
            self::$pauseDepth = max(0, self::$pauseDepth - 1);
        }
    }

    public static function isPaused(): bool
    {
        return self::$pauseDepth > 0 || self::$isRecording;
    }

    /**
     * Record an immutable user activity log entry.
     * Uses `DB::afterCommit()` so rolled-back transactions and deadlock retries never create phantom rows.
     * Strictly fail-safe: errors are logged as warnings and NEVER interrupt business operations.
     *
     * @param  array<string, mixed>  $payload
     */
    public function record(array $payload): ?UserActivityLog
    {
        if (self::isPaused()) {
            return null;
        }

        try {
            $actor = $payload['actor'] ?? Auth::user();
            if (!$actor instanceof User) {
                $actor = null;
            }

            $actorId = $actor?->getKey() ? (int) $actor->getKey() : (isset($payload['actor_user_id']) ? (int) $payload['actor_user_id'] : null);
            $actorName = $payload['actor_name_snapshot'] ?? $actor?->name;
            $actorEmail = $payload['actor_email_snapshot'] ?? $actor?->email;
            $actorRole = $payload['actor_role_snapshot'] ?? $this->resolveActorRoleSnapshot($actor);

            $impersonatorId = $payload['impersonator_user_id'] ?? $this->resolveImpersonatorId($actorId);

            $http = $this->resolveHttpContext();
            $ipAddress = $payload['ip_address'] ?? $http['ip_address'];
            $userAgent = $payload['user_agent'] ?? $http['user_agent'];
            $requestMethod = $payload['request_method'] ?? $http['request_method'];
            $requestUrl = $payload['request_url'] ?? $http['request_url'];

            $oldValues = isset($payload['old_values']) && is_array($payload['old_values'])
                ? $this->redactRecursive($payload['old_values'])
                : null;

            $newValues = isset($payload['new_values']) && is_array($payload['new_values'])
                ? $this->redactRecursive($payload['new_values'])
                : null;

            $changedFields = isset($payload['changed_fields']) && is_array($payload['changed_fields'])
                ? $this->filterChangedFields($payload['changed_fields'])
                : null;

            $attributes = [
                'actor_user_id'        => $actorId,
                'actor_name_snapshot'  => $this->truncate($actorName, 150),
                'actor_email_snapshot' => $this->truncate($actorEmail, 191),
                'actor_role_snapshot'  => $this->truncate($actorRole, 150),
                'impersonator_user_id' => $impersonatorId,
                'event_type'           => $this->truncate((string) ($payload['event_type'] ?? 'system.event'), 64) ?? 'system.event',
                'module'               => $this->truncate((string) ($payload['module'] ?? 'System'), 64) ?? 'System',
                'subject_type'         => $this->truncate(isset($payload['subject_type']) ? (string) $payload['subject_type'] : null, 191),
                'subject_id'           => isset($payload['subject_id']) && is_numeric($payload['subject_id']) ? (int) $payload['subject_id'] : null,
                'subject_label'        => $this->truncate(isset($payload['subject_label']) ? (string) $payload['subject_label'] : null, 191),
                'description'          => $this->truncate((string) ($payload['description'] ?? 'Activity recorded'), 500) ?? 'Activity recorded',
                'old_values'           => $oldValues,
                'new_values'           => $newValues,
                'changed_fields'       => $changedFields,
                'ip_address'           => $this->truncate($ipAddress, 45),
                'user_agent'           => $this->truncate($userAgent, 512),
                'request_method'       => $this->truncate($requestMethod, 10),
                'request_url'          => $this->truncate($requestUrl, 500),
                'created_at'           => $payload['created_at'] ?? now(),
            ];

            $written = null;
            $writer = function () use ($attributes, &$written): void {
                if (self::$isRecording) {
                    return;
                }

                self::$isRecording = true;
                try {
                    if (!$this->activityTableExists()) {
                        return;
                    }

                    $written = UserActivityLog::create($attributes);
                } catch (Throwable $e) {
                    Log::warning('ActivityLogger failed to persist user activity log.', [
                        'event_type' => $attributes['event_type'] ?? null,
                        'module'     => $attributes['module'] ?? null,
                        'error'      => $e->getMessage(),
                    ]);
                } finally {
                    self::$isRecording = false;
                }
            };

            // DB::afterCommit executes immediately outside transactions (including RefreshDatabase base level),
            // defers execution until commit inside active transactions, and discards on rollback/deadlock retry.
            DB::afterCommit($writer);

            return $written;
        } catch (Throwable $e) {
            Log::warning('ActivityLogger failed to prepare user activity log.', [
                'event_type' => $payload['event_type'] ?? null,
                'error'      => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Convenience helper for authentication & session lifecycle events.
     *
     * @param  array<string, mixed>  $meta
     */
    public function logAuth(
        string $eventType,
        ?User $actor,
        string $description,
        array $meta = [],
        ?string $ip = null,
        ?string $userAgent = null
    ): ?UserActivityLog {
        $payload = [
            'actor'         => $actor,
            'event_type'    => $eventType,
            'module'        => 'Auth',
            'subject_type'  => $actor ? User::class : null,
            'subject_id'    => $actor?->getKey(),
            'subject_label' => $actor ? $this->buildSubjectLabel($actor) : ($meta['attempted_email'] ?? null),
            'description'   => $description,
            'new_values'    => !empty($meta) ? $meta : null,
        ];

        if ($ip !== null) {
            $payload['ip_address'] = $ip;
        }
        if ($userAgent !== null) {
            $payload['user_agent'] = $userAgent;
        }

        return $this->record($payload);
    }

    /**
     * Convenience helper for Eloquent model CRUD events (`created`, `updated`, `deleted`).
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  list<string>  $changedFields
     */
    public function logModelEvent(
        Model $model,
        string $event,
        ?array $oldValues,
        ?array $newValues,
        array $changedFields = []
    ): ?UserActivityLog {
        if ($model instanceof UserActivityLog) {
            return null;
        }

        $module = $this->resolveModelModule($model);
        $label = $this->buildSubjectLabel($model);
        $verb = match ($event) {
            'created' => 'Created',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            default   => ucfirst($event),
        };

        $description = "{$verb} {$label}";
        if ($event === 'updated' && !empty($changedFields)) {
            $preview = implode(', ', array_slice($changedFields, 0, 5));
            if (count($changedFields) > 5) {
                $preview .= ' +' . (count($changedFields) - 5) . ' more';
            }
            $description .= " ({$preview})";
        }

        return $this->record([
            'event_type'     => "model.{$event}",
            'module'         => $module,
            'subject_type'   => $model::class,
            'subject_id'     => $model->getKey(),
            'subject_label'  => $label,
            'description'    => $description,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'changed_fields' => $changedFields,
        ]);
    }

    /**
     * Convenience helper for high-value operational actions (RBAC updates, impersonation, bulk cloning, payment reversal).
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  list<string>|null  $changedFields
     */
    public function logAction(
        string $eventType,
        string $module,
        string $description,
        ?Model $subject = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $changedFields = null,
        ?User $actor = null
    ): ?UserActivityLog {
        return $this->record([
            'actor'          => $actor,
            'event_type'     => $eventType,
            'module'         => $module,
            'subject_type'   => $subject ? $subject::class : null,
            'subject_id'     => $subject?->getKey(),
            'subject_label'  => $subject ? $this->buildSubjectLabel($subject) : null,
            'description'    => $description,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'changed_fields' => $changedFields,
        ]);
    }

    /**
     * Resolve clean business module name for a given Eloquent model.
     */
    public function resolveModelModule(Model $model): string
    {
        if (method_exists($model, 'activityModule')) {
            return (string) $model->activityModule();
        }

        return match (class_basename($model)) {
            'User', 'UserPrivilegeOverride', 'Role', 'Privilege' => 'RBAC',
            'Student', 'StudentCustomFee', 'StudentAcademicHistory', 'StudentStatusLog' => 'Students',
            'Teacher' => 'Staff',
            'FeeCategory', 'FeeSetup', 'AdmissionFeeStructure', 'FeeInvoice', 'FeePayment' => 'Fees',
            'ExpenseCategory', 'Expense', 'ExpenseVendor', 'VendorPayment', 'VendorOpeningBalance' => 'Expenses',
            'Exam', 'ExamSchedule', 'ExamRoutine', 'Mark' => 'Exams',
            'Attendance', 'StaffAttendance', 'StudentAttendanceSchedule' => 'Attendance',
            'Branch', 'SessionYear', 'Classes', 'Section', 'Shift', 'Subject', 'Grade', 'ClassRoutine' => 'Academic',
            'SmsLog', 'SmsSchedule' => 'SMS',
            'InventoryItem', 'InventoryLog' => 'Inventory',
            default => 'System',
        };
    }

    /**
     * Build a concise, human-readable label for any Eloquent model.
     */
    public function buildSubjectLabel(Model $model): string
    {
        if (method_exists($model, 'activityLabel')) {
            return (string) $model->activityLabel();
        }

        $short = class_basename($model);
        $id = $model->getKey();
        $idPart = $id !== null ? "#{$id}" : '';

        return match ($short) {
            'Student' => trim("Student {$idPart}" . ($model->getAttribute('student_name') ? " ({$model->getAttribute('student_name')})" : '')),
            'FeeInvoice' => trim('Invoice ' . ($model->getAttribute('invoice_no') ?: $idPart)),
            'FeePayment' => trim('Receipt ' . ($model->getAttribute('receipt_no') ?: $idPart)),
            'User' => trim("User {$idPart}" . ($model->getAttribute('email') ? " ({$model->getAttribute('email')})" : '')),
            'Teacher' => trim("Teacher {$idPart}" . ($model->getAttribute('employee_id') ? " ({$model->getAttribute('employee_id')})" : '')),
            'Branch' => trim("Branch {$idPart}" . ($model->getAttribute('branch_name') ? " ({$model->getAttribute('branch_name')})" : '')),
            'Classes' => trim("Class {$idPart}" . ($model->getAttribute('class_name') ? " ({$model->getAttribute('class_name')})" : '')),
            'Section' => trim("Section {$idPart}" . ($model->getAttribute('section_name') ? " ({$model->getAttribute('section_name')})" : '')),
            'Shift' => trim("Shift {$idPart}" . ($model->getAttribute('shift_name') ? " ({$model->getAttribute('shift_name')})" : '')),
            'SessionYear' => trim("Session {$idPart}" . ($model->getAttribute('session_name') ? " ({$model->getAttribute('session_name')})" : '')),
            'Subject' => trim("Subject {$idPart}" . ($model->getAttribute('subject_name') ? " ({$model->getAttribute('subject_name')})" : '')),
            'Grade' => trim("Grade {$idPart}" . ($model->getAttribute('grade_name') ? " ({$model->getAttribute('grade_name')})" : '')),
            'FeeCategory' => trim("Fee Category {$idPart}" . ($model->getAttribute('name') ? " ({$model->getAttribute('name')})" : '')),
            'FeeSetup' => trim("Fee Setup {$idPart}"),
            'AdmissionFeeStructure' => trim("Admission Structure {$idPart}" . ($model->getAttribute('structure_name') ? " ({$model->getAttribute('structure_name')})" : '')),
            'Expense' => trim('Expense ' . ($model->getAttribute('voucher_no') ?: $idPart)),
            'ExpenseCategory' => trim("Expense Category {$idPart}" . ($model->getAttribute('name') ? " ({$model->getAttribute('name')})" : '')),
            'ExpenseVendor' => trim("Vendor {$idPart}" . ($model->getAttribute('name') ? " ({$model->getAttribute('name')})" : '')),
            'VendorPayment' => trim("Vendor Payment {$idPart}"),
            'InventoryItem' => trim("Inventory Item {$idPart}" . (($model->getAttribute('item_name') ?: $model->getAttribute('name')) ? ' (' . ($model->getAttribute('item_name') ?: $model->getAttribute('name')) . ')' : '')),
            'Exam' => trim("Exam {$idPart}" . ($model->getAttribute('name') ? " ({$model->getAttribute('name')})" : '')),
            'Role' => trim("Role {$idPart}" . ($model->getAttribute('name') ? " ({$model->getAttribute('name')})" : '')),
            default => trim(Str::headline($short) . " {$idPart}"),
        };
    }

    /**
     * Recursively remove sensitive fields from any associative payload array.
     *
     * @param  array<mixed, mixed>  $data
     * @return array<mixed, mixed>
     */
    public function redactRecursive(array $data): array
    {
        $redacted = $this->redactedFieldLookup();
        $clean = [];

        foreach ($data as $key => $value) {
            $keyStr = is_string($key) ? strtolower($key) : '';
            if ($keyStr !== '' && isset($redacted[$keyStr])) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->redactRecursive($value);
            } elseif ($value instanceof \DateTimeInterface) {
                $clean[$key] = $value->format('Y-m-d H:i:s');
            } elseif ($value instanceof \BackedEnum) {
                $clean[$key] = $value->value;
            } elseif ($value instanceof \UnitEnum) {
                $clean[$key] = $value->name;
            } elseif (is_object($value)) {
                $clean[$key] = method_exists($value, '__toString') ? (string) $value : get_class($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * @param  array<int, mixed>  $fields
     * @return list<string>
     */
    protected function filterChangedFields(array $fields): array
    {
        $redacted = $this->redactedFieldLookup();
        $result = [];

        foreach ($fields as $field) {
            $name = (string) $field;
            if ($name === '' || isset($redacted[strtolower($name)])) {
                continue;
            }
            $result[] = $name;
        }

        return array_values(array_unique($result));
    }

    /**
     * @return array<string, true>
     */
    protected function redactedFieldLookup(): array
    {
        $configured = (array) config('rbac.activity_log.redacted_fields', [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'updated_at',
        ]);

        $alwaysSensitive = [
            'password',
            'password_confirmation',
            'current_password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
        ];

        $lookup = [];
        foreach (array_merge($configured, $alwaysSensitive) as $field) {
            $norm = strtolower(trim((string) $field));
            if ($norm !== '') {
                $lookup[$norm] = true;
            }
        }

        return $lookup;
    }

    protected function resolveActorRoleSnapshot(?User $actor): ?string
    {
        if (!$actor) {
            return null;
        }

        try {
            $roles = $actor->relationLoaded('roles')
                ? $actor->roles
                : $actor->roles()->orderByDesc('hierarchy_level')->get(['roles.id', 'roles.name', 'roles.hierarchy_level']);

            if ($roles->isEmpty()) {
                return null;
            }

            return $roles->sortByDesc('hierarchy_level')->pluck('name')->filter()->implode(', ');
        } catch (Throwable) {
            return null;
        }
    }

    protected function resolveImpersonatorId(?int $actorId): ?int
    {
        try {
            if (!app()->bound('request') || !request()->hasSession()) {
                return null;
            }

            $raw = request()->session()->get('impersonator_id');
            if (!empty($raw) && is_numeric($raw) && (int) $raw !== $actorId) {
                return (int) $raw;
            }
        } catch (Throwable) {
            // Ignore in CLI or unbound session contexts
        }

        return null;
    }

    /**
     * @return array{ip_address: ?string, user_agent: ?string, request_method: ?string, request_url: ?string}
     */
    protected function resolveHttpContext(): array
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return [
                'ip_address'     => null,
                'user_agent'     => null,
                'request_method' => null,
                'request_url'    => null,
            ];
        }

        try {
            if (!app()->bound('request')) {
                return [
                    'ip_address'     => null,
                    'user_agent'     => null,
                    'request_method' => null,
                    'request_url'    => null,
                ];
            }

            $req = request();

            return [
                'ip_address'     => $req->ip(),
                'user_agent'     => $req->userAgent(),
                'request_method' => strtoupper((string) $req->getMethod()),
                'request_url'    => $req->fullUrl(),
            ];
        } catch (Throwable) {
            return [
                'ip_address'     => null,
                'user_agent'     => null,
                'request_method' => null,
                'request_url'    => null,
            ];
        }
    }

    protected function activityTableExists(): bool
    {
        $connName = (string) DB::getDefaultConnection();

        if (!isset(self::$tableExistsCache[$connName]) || !self::$tableExistsCache[$connName]) {
            self::$tableExistsCache[$connName] = Schema::hasTable('user_activity_logs');
        }

        return self::$tableExistsCache[$connName];
    }

    protected function truncate(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_strlen($trimmed) > $maxLength
            ? mb_substr($trimmed, 0, $maxLength)
            : $trimmed;
    }
}
