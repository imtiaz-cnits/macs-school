<?php

namespace App\Services;

use App\Exceptions\ZktecoBusyException;
use App\Models\Teacher;
use App\Models\StaffAttendance;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ZktecoService
{
    public const TIMEZONE = 'Asia/Dhaka';
    public const STAFF_DEBOUNCE_MINUTES = 10;
    public const STAFF_MIN_CHECKOUT_GAP_MINUTES = 15;
    public const IO_LOCK_KEY = 'zkteco_device_io';
    public const IO_LOCK_TTL_SECONDS = 25;
    public const IO_LOCK_WAIT_SECONDS = 3;
    public const LAST_STAFF_SYNC_CACHE_KEY = 'staff_attendance_last_sync_ts';
    public const STAFF_SYNC_THROTTLE_SECONDS = 30;
    public const STAFF_CRON_SKIP_WINDOW_SECONDS = 25;

    private const MISSING_OUT_TAG = '[Missing Out Punch]';
    private const LEGACY_MISSING_OUT_TAG = '[Resolve: Missing Out Punch]';

    protected $ip;
    protected $port;
    protected $timeout;
    protected $mode;

    /**
     * In-memory snapshot captured during the immediately preceding `getRawLogsByCard()` / `fetchRawAttendanceSnapshot()`
     * call so `MonitorAttendance::processPollingCycle()` can sync staff from the exact same single device pull.
     *
     * @var array{date: string, logs: array<int, array<string, mixed>>}|null
     */
    protected ?array $lastRawSnapshot = null;

    public function __construct()
    {
        // Fetch configs from config/services.php with environment fallback
        $this->ip = config('services.zkteco.ip', env('ZKTECO_IP', '192.168.1.201'));
        $this->port = (int) config('services.zkteco.port', env('ZKTECO_PORT', 4370));
        $this->timeout = (int) config('services.zkteco.timeout', env('ZKTECO_TIMEOUT', 3));

        $configuredMode = config('services.zkteco.mode', env('ZKTECO_MODE'));

        if (empty($configuredMode)) {
            // In production, missing configuration MUST default to 'live' and NEVER silently simulate fake data
            $this->mode = app()->isProduction() ? 'live' : 'simulation';
        } else {
            $this->mode = strtolower(trim((string) $configuredMode));
        }
    }

    /**
     * Check connection state of the biometric machine
     */
    public function getConnectionStatus()
    {
        $label = trim((string) config('services.zkteco.device_label', 'Biometric Device')) ?: 'Biometric Device';
        $deviceId = trim((string) config('services.zkteco.device_id', 'k60_main')) ?: 'k60_main';
        $checkedAt = Carbon::now(self::TIMEZONE)->format('h:i:s A');

        if ($this->mode === 'simulation') {
            if (app()->isProduction()) {
                return [
                    'status' => 'Disabled',
                    'connected' => false,
                    'label' => $label,
                    'device_id' => $deviceId,
                    'ip' => $this->ip,
                    'port' => $this->port,
                    'checked_at' => $checkedAt,
                    'message' => 'Simulation mode blocked in production'
                ];
            }

            return [
                'status' => 'Simulated',
                'connected' => true,
                'label' => $label,
                'device_id' => $deviceId,
                'ip' => '127.0.0.1 (Local Simulation)',
                'port' => 4370,
                'checked_at' => $checkedAt,
                'message' => 'Biometric emulator active'
            ];
        }

        // Cache the status for 15 seconds to prevent concurrent socket locking conflicts
        $cached = \Illuminate\Support\Facades\Cache::remember('zkteco_connection_status', 15, function () use ($label, $deviceId) {
            $pingable = $this->ping();
            return [
                'status' => $pingable ? 'Connected' : 'Disconnected',
                'connected' => $pingable,
                'label' => $label,
                'device_id' => $deviceId,
                'ip' => $this->ip,
                'port' => $this->port,
                'checked_at' => Carbon::now(self::TIMEZONE)->format('h:i:s A'),
                'message' => $pingable ? 'Device linked successfully' : 'Device socket unreachable'
            ];
        });

        $cached['label'] = $cached['label'] ?? $label;
        $cached['device_id'] = $cached['device_id'] ?? $deviceId;
        $cached['checked_at'] = $cached['checked_at'] ?? $checkedAt;

        return $cached;
    }

    public function getIp() { return $this->ip; }
    public function getPort() { return $this->port; }
    public function getMode() { return $this->mode; }

    /**
     * Timestamp (Asia/Dhaka) of the most recent completed live staff attendance sync, if recorded.
     */
    public function getLastStaffSyncedAt(): ?Carbon
    {
        $ts = Cache::get(self::LAST_STAFF_SYNC_CACHE_KEY);
        if (!is_numeric($ts) || (int) $ts <= 0) {
            return null;
        }

        return Carbon::createFromTimestamp((int) $ts, self::TIMEZONE);
    }

    /**
     * Determine whether enough time has elapsed since the previous staff sync to run a throttled sync.
     */
    public function shouldRunThrottledStaffSync(int $throttleSeconds = self::STAFF_SYNC_THROTTLE_SECONDS): bool
    {
        $lastTs = (int) Cache::get(self::LAST_STAFF_SYNC_CACHE_KEY, 0);
        if ($lastTs <= 0) {
            return true;
        }

        return (time() - $lastTs) >= max(0, $throttleSeconds);
    }

    /**
     * Check whether staff attendance was synced recently enough for the cron fallback to skip device I/O.
     */
    public function wasStaffSyncedWithin(int $seconds = self::STAFF_CRON_SKIP_WINDOW_SECONDS): bool
    {
        $lastTs = (int) Cache::get(self::LAST_STAFF_SYNC_CACHE_KEY, 0);
        if ($lastTs <= 0) {
            return false;
        }

        return (time() - $lastTs) < max(0, $seconds);
    }

    /**
     * Consume raw logs captured for `$targetDate` by the immediately preceding `getRawLogsByCard()` call.
     * Returns null when no fresh snapshot matches (e.g. PHPUnit mocks overriding `getRawLogsByCard()`).
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function consumeLastRawLogsForDate(string $targetDate): ?array
    {
        if ($this->lastRawSnapshot === null || $this->lastRawSnapshot['date'] !== $targetDate) {
            return null;
        }

        $logs = $this->lastRawSnapshot['logs'];
        $this->lastRawSnapshot = null;

        return $logs;
    }

    /**
     * Record that a live staff sync completed for today (used for daemon throttling & cron fallback skip).
     */
    public function markStaffSyncedNow(?int $timestamp = null): void
    {
        $ts = $timestamp ?? time();
        Cache::put(self::LAST_STAFF_SYNC_CACHE_KEY, $ts, Carbon::now(self::TIMEZONE)->addDay());
    }

    /**
     * Execute a ZKTeco device I/O callback under the shared mutex lock (`zkteco_device_io`).
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws ZktecoBusyException
     */
    protected function withDeviceLock(callable $callback): mixed
    {
        try {
            return Cache::lock(self::IO_LOCK_KEY, self::IO_LOCK_TTL_SECONDS)
                ->block(self::IO_LOCK_WAIT_SECONDS, $callback);
        } catch (LockTimeoutException $e) {
            throw new ZktecoBusyException(
                'Biometric device is currently busy with another sync. Please retry in a few seconds.',
                0,
                $e
            );
        }
    }

    /**
     * Tighten ZKTeco UDP receive timeout from vendor default (60.5s) to stay safely inside the IO lock TTL.
     */
    protected function applySocketTimeout(object $zk): void
    {
        if (
            $zk instanceof \Jmrashed\Zkteco\Lib\ZKTeco
            && isset($zk->_zkclient)
            && ($zk->_zkclient instanceof \Socket || is_resource($zk->_zkclient))
            && function_exists('socket_set_option')
        ) {
            $sec = max(5, min(20, (int) $this->timeout));
            @socket_set_option($zk->_zkclient, SOL_SOCKET, SO_RCVTIMEO, ['sec' => $sec, 'usec' => 500000]);
        }
    }

    /**
     * Resolve the ZKTeco client instance (honoring test container bindings).
     */
    protected function makeClient(): object
    {
        $zk = app()->bound(\Jmrashed\Zkteco\Lib\ZKTeco::class)
            ? app(\Jmrashed\Zkteco\Lib\ZKTeco::class)
            : new \Jmrashed\Zkteco\Lib\ZKTeco($this->ip, $this->port);

        $this->applySocketTimeout($zk);

        return $zk;
    }

    /**
     * Ping the actual socket
     */
    public function ping()
    {
        try {
            $fp = @fsockopen($this->ip, $this->port, $errno, $errstr, $this->timeout);
            if ($fp) {
                fclose($fp);
                return true;
            }
        } catch (\Exception $e) {
            // Unreachable
        }
        return false;
    }

    /**
     * Synchronize staff attendance logs for a specific date (protected by shared device lock & try/finally).
     *
     * @throws ZktecoBusyException
     */
    public function syncLogs($dateString = null)
    {
        $date = $dateString ? Carbon::parse($dateString, self::TIMEZONE) : Carbon::today(self::TIMEZONE);
        $targetDateStr = $date->format('Y-m-d');

        if ($this->mode === 'simulation') {
            if (app()->isProduction()) {
                Log::error('ZKTeco syncLogs: Simulation mode is blocked in production to prevent fake attendance creation.');
                return 0;
            }

            $synced = $this->generateSimulationLogs($date);
            if ($targetDateStr === Carbon::today(self::TIMEZONE)->toDateString()) {
                $this->markStaffSyncedNow();
            }

            return $synced;
        }

        // Live connection logic using ZKTeco library guarded by shared Cache::lock & try/finally
        return $this->withDeviceLock(function () use ($targetDateStr): int {
            $zk = null;
            $connected = false;
            $disabled = false;

            try {
                $zk = $this->makeClient();

                if (!$zk->connect()) {
                    throw new \Exception("Unable to establish connection with Biometric Device at {$this->ip}:{$this->port}");
                }
                $connected = true;

                // Disable device to prevent mutations while downloading log
                $zk->disableDevice();
                $disabled = true;

                $allLogs = $zk->getAttendance();
            } catch (ZktecoBusyException $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new \Exception('Biometric sync failed: ' . $e->getMessage(), 0, $e);
            } finally {
                if ($connected && $zk !== null) {
                    if ($disabled && method_exists($zk, 'enableDevice')) {
                        try {
                            $zk->enableDevice();
                        } catch (\Throwable) {
                            // Ensure disconnect still runs even if enableDevice throws
                        }
                    }
                    if (method_exists($zk, 'disconnect')) {
                        try {
                            $zk->disconnect();
                        } catch (\Throwable) {
                            // Ignore disconnect cleanup error
                        }
                    }
                }
            }

            if (!is_array($allLogs)) {
                return 0;
            }

            return $this->syncStaffFromRawLogs($allLogs, $targetDateStr);
        });
    }

    /**
     * Upsert staff attendance rows from an already-fetched raw `getAttendance()` log array.
     * Shared by both `syncLogs()` and `MonitorAttendance::processPollingCycle()` (single device pull).
     *
     * @param  array<int, array<string, mixed>>  $allLogs
     */
    public function syncStaffFromRawLogs(
        array $allLogs,
        string $targetDateStr,
        string $remarksBase = 'Biometric Swipe (Live)'
    ): int {
        $groupedLogs = [];
        foreach ($allLogs as $log) {
            if (isset($log['timestamp']) && str_starts_with((string) $log['timestamp'], $targetDateStr)) {
                $uid = $log['id'];
                $time = Carbon::parse($log['timestamp'], self::TIMEZONE)->format('H:i:s');
                if (!isset($groupedLogs[$uid])) {
                    $groupedLogs[$uid] = [];
                }
                $groupedLogs[$uid][] = $time;
            }
        }

        $synced = 0;
        $registryService = app(\App\Services\BiometricRegistryService::class);
        $timingResolver = app(\App\Services\StaffTimingResolver::class);
        $defaultShift = $timingResolver->getDefaultStaffShift();
        $deviceId = config('services.zkteco.device_id', 'k60_main');

        foreach ($groupedLogs as $biometricId => $times) {
            $pin = (string) $biometricId;
            $res = $registryService->resolvePersonByPin($deviceId, $pin);
            $teacher = null;

            if ($res->isActive()) {
                if ($res->personType() === 'teacher') {
                    $teacher = $res->person();
                } else {
                    // Belongs to active student or other non-staff profile; do not create staff attendance
                    continue;
                }
            } elseif ($res->canUseLegacyFallback()) {
                // Legacy Fallback: Only permitted when registry has NO record for this PIN (STATUS_MISSING)
                $teacher = Teacher::where('biometric_id', $biometricId)->first();
                if (!$teacher && (int) $biometricId > 10000) {
                    $teacherId = (int) $biometricId - 10000;
                    $teacher = Teacher::find($teacherId);
                }
            } else {
                // Known non-active mapping: UNRESOLVED, RESERVED, RETIRED, INACTIVE, AMBIGUOUS
                Log::info("Staff attendance sync skipped for terminal PIN '{$pin}': " . $res->reason());
                continue;
            }

            if (!$teacher) {
                continue; // Skip logs for unregistered device IDs
            }

            $shift = $timingResolver->resolveEffectiveShift($teacher, $defaultShift);
            $evaluated = $this->evaluateStaffPunches($times, $shift, $targetDateStr);
            if ($evaluated['check_in'] === null) {
                continue;
            }

            $existing = StaffAttendance::where('teacher_id', $teacher->id)
                ->where('date', $targetDateStr)
                ->first();

            $remarks = $this->preserveMissingOutTag(
                $existing?->remarks,
                $remarksBase,
                $evaluated['check_out'] !== null
            );

            StaffAttendance::updateOrCreate(
                [
                    'teacher_id' => $teacher->id,
                    'date'       => $targetDateStr,
                ],
                [
                    'check_in'  => $evaluated['check_in'],
                    'check_out' => $evaluated['check_out'],
                    'status'    => $evaluated['status'],
                    'remarks'   => $remarks,
                ]
            );

            $synced++;
        }

        if ($targetDateStr === Carbon::today(self::TIMEZONE)->toDateString()) {
            $this->markStaffSyncedNow();
        }

        return $synced;
    }

    /**
     * Preserve existing `[Missing Out Punch]` or `[Resolve: Missing Out Punch]` tag on re-sync
     * whenever `check_out` is still missing. Drops the tag cleanly once a valid `check_out` arrives.
     */
    public function preserveMissingOutTag(?string $existingRemarks, string $baseRemarks, bool $hasCheckOut): string
    {
        if ($hasCheckOut || $existingRemarks === null || trim($existingRemarks) === '') {
            return $baseRemarks;
        }

        $tag = null;
        if (str_contains($existingRemarks, self::MISSING_OUT_TAG)) {
            $tag = self::MISSING_OUT_TAG;
        } elseif (str_contains($existingRemarks, self::LEGACY_MISSING_OUT_TAG)) {
            $tag = self::LEGACY_MISSING_OUT_TAG;
        }

        if ($tag === null || str_contains($baseRemarks, $tag)) {
            return $baseRemarks;
        }

        return $baseRemarks . ' | ' . $tag;
    }

    /**
     * Evaluate same-day raw staff punches with chronological sorting, rapid double-tap debounce,
     * minimum check-out stay gap, and shift `out_time` gating (all anchored in Asia/Dhaka).
     *
     * @param  array<int, string>  $rawTimes
     * @return array{check_in: ?string, check_out: ?string, status: string}
     */
    public function evaluateStaffPunches(
        array $rawTimes,
        ?\App\Models\Shift $shift,
        string $targetDateStr,
        int $debounceMinutes = self::STAFF_DEBOUNCE_MINUTES,
        int $minCheckoutGapMinutes = self::STAFF_MIN_CHECKOUT_GAP_MINUTES
    ): array {
        $parsed = [];
        foreach ($rawTimes as $raw) {
            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                continue;
            }
            try {
                $timeOnly = preg_match('/^\d{1,2}:\d{2}(?::\d{2})?$/', $trimmed)
                    ? $trimmed
                    : Carbon::parse($trimmed, self::TIMEZONE)->format('H:i:s');
                $parsed[] = Carbon::parse("{$targetDateStr} {$timeOnly}", self::TIMEZONE);
            } catch (\Throwable) {
                continue;
            }
        }

        if (empty($parsed)) {
            return [
                'check_in'  => null,
                'check_out' => null,
                'status'    => 'Absent',
            ];
        }

        usort($parsed, static fn (Carbon $a, Carbon $b): int => $a->getTimestamp() <=> $b->getTimestamp());

        // Collapse rapid double-taps within < debounceMinutes of the previous kept punch
        $debounceSeconds = max(0, $debounceMinutes) * 60;
        $kept = [$parsed[0]];
        for ($i = 1, $total = count($parsed); $i < $total; $i++) {
            $candidate = $parsed[$i];
            $prevKept = $kept[count($kept) - 1];
            if (($candidate->getTimestamp() - $prevKept->getTimestamp()) < $debounceSeconds) {
                continue;
            }
            $kept[] = $candidate;
        }

        $checkInCarbon = $kept[0];
        $checkOut = null;

        if (count($kept) >= 2) {
            $minGapSeconds = max(0, $minCheckoutGapMinutes) * 60;
            $shiftOutCarbon = ($shift && !empty($shift->out_time))
                ? Carbon::parse("{$targetDateStr} {$shift->out_time}", self::TIMEZONE)
                : null;

            $latestCarbon = $kept[count($kept) - 1];
            $meetsMinGap = ($latestCarbon->getTimestamp() - $checkInCarbon->getTimestamp()) >= $minGapSeconds;
            $meetsShiftOutTime = $shiftOutCarbon === null || $latestCarbon->greaterThanOrEqualTo($shiftOutCarbon);

            if ($meetsMinGap && $meetsShiftOutTime) {
                $checkOut = $latestCarbon->format('H:i:s');
            }
        }

        $status = 'Present';
        if ($shift) {
            $schedInTime = $shift->in_time_end ?: $shift->in_time_start;
            if (!empty($schedInTime)) {
                $status = app(\App\Services\StaffTimingResolver::class)
                    ->evaluateCheckInStatus($checkInCarbon, (string) $schedInTime, $targetDateStr)['status'];
            }
        }

        return [
            'check_in'  => $checkInCarbon->format('H:i:s'),
            'check_out' => $checkOut,
            'status'    => $status,
        ];
    }
    /**
     * Simulate logs for local verification and setup demo
     */
    public function generateSimulationLogs(Carbon $date)
    {
        if (app()->isProduction()) {
            \Illuminate\Support\Facades\Log::error('ZKTeco generateSimulationLogs: Blocked in production to prevent synthetic attendance creation.');
            return 0;
        }

        $teachers = Teacher::all();
        $synced = 0;

        foreach ($teachers as $teacher) {
            // Assign a dummy biometric_id if empty
            if (empty($teacher->biometric_id)) {
                $teacher->update(['biometric_id' => 100 + $teacher->id]);
            }

            // Simulate check-in (8:00 AM to 9:25 AM)
            $checkInHour = rand(8, 9);
            $checkInMin = rand(0, 59);
            if ($checkInHour === 9 && $checkInMin > 25) {
                $checkInMin = rand(0, 20); // Keep max at 9:20 for predictability
            }
            $checkInTime = Carbon::create($date->year, $date->month, $date->day, $checkInHour, $checkInMin, 0);

            // Simulate check-out (4:30 PM to 5:45 PM)
            $checkOutHour = rand(16, 17);
            $checkOutMin = rand(0, 59);
            if ($checkOutHour === 16 && $checkOutMin < 30) {
                $checkOutMin = rand(30, 59);
            }
            $checkOutTime = Carbon::create($date->year, $date->month, $date->day, $checkOutHour, $checkOutMin, 0);

            $shift = app(\App\Services\StaffTimingResolver::class)->resolveEffectiveShift($teacher);

            $status = 'Present';
            if ($shift) {
                $schedInTime = $shift->in_time_end ?: $shift->in_time_start;
                if (!empty($schedInTime)) {
                    $status = app(\App\Services\StaffTimingResolver::class)
                        ->evaluateCheckInStatus($checkInTime, (string) $schedInTime, $date->format('Y-m-d'))['status'];
                }
            }

            // Randomly simulate an absent staff (5% chance)
            $isAbsent = (rand(1, 100) <= 5);
            if ($isAbsent) {
                StaffAttendance::updateOrCreate(
                    [
                        'teacher_id' => $teacher->id,
                        'date' => $date->format('Y-m-d')
                    ],
                    [
                        'check_in' => null,
                        'check_out' => null,
                        'status' => 'Absent',
                        'remarks' => 'Absent (Auto-simulated)'
                    ]
                );
            } else {
                StaffAttendance::updateOrCreate(
                    [
                        'teacher_id' => $teacher->id,
                        'date' => $date->format('Y-m-d')
                    ],
                    [
                        'check_in' => $checkInTime->format('H:i:s'),
                        'check_out' => $checkOutTime->format('H:i:s'),
                        'status' => $status,
                        'remarks' => 'Biometric Swipe (Simulated)'
                    ]
                );
            }
            $synced++;
        }

        return $synced;
    }

    /**
     * Get raw student attendance logs grouped by card number (and cache raw log buffer on this instance
     * so `MonitorAttendance::processPollingCycle()` can sync staff from the exact same single pull).
     *
     * @throws ZktecoBusyException
     */
    public function getRawLogsByCard($dateString = null)
    {
        $date = $dateString ? Carbon::parse($dateString, self::TIMEZONE) : Carbon::today(self::TIMEZONE);
        $targetDateStr = $date->format('Y-m-d');
        $this->lastRawSnapshot = null;

        if ($this->mode === 'simulation') {
            if (app()->isProduction()) {
                Log::error('ZKTeco getRawLogsByCard: Simulation mode is blocked in production to prevent synthetic attendance creation.');
                return [];
            }

            $cards = [];
            // Get all students with card numbers
            $students = \App\Models\Student::whereNotNull('card_number')->get();
            foreach ($students as $student) {
                // 85% chance of card swipe present
                if (rand(1, 100) <= 85) {
                    $checkInHour = rand(8, 9);
                    $checkInMin = rand(0, 59);
                    if ($checkInHour === 9 && $checkInMin > 30) {
                        $checkInMin = rand(0, 20); // Limit late range
                    }
                    $checkIn = Carbon::create($date->year, $date->month, $date->day, $checkInHour, $checkInMin, 0, self::TIMEZONE)->format('H:i:s');
                    $cards[$student->card_number] = [$checkIn];
                    $cards["card:{$student->card_number}"] = [$checkIn];
                    $cards["student:{$student->id}"] = [$checkIn];
                }
            }
            return $cards;
        }

        return $this->withDeviceLock(function () use ($targetDateStr): array {
            $zk = null;
            $connected = false;
            $disabled = false;

            try {
                $zk = $this->makeClient();

                if (!$zk->connect()) {
                    throw new \Exception("Unable to establish connection with Biometric Device at {$this->ip}:{$this->port}");
                }
                $connected = true;

                $zk->disableDevice();
                $disabled = true;

                $allLogs = $zk->getAttendance();
                $users = $zk->getUser();
            } catch (ZktecoBusyException $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new \Exception('Biometric sync failed: ' . $e->getMessage(), 0, $e);
            } finally {
                if ($connected && $zk !== null) {
                    if ($disabled && method_exists($zk, 'enableDevice')) {
                        try {
                            $zk->enableDevice();
                        } catch (\Throwable) {
                            // Ensure disconnect still runs even if enableDevice throws
                        }
                    }
                    if (method_exists($zk, 'disconnect')) {
                        try {
                            $zk->disconnect();
                        } catch (\Throwable) {
                            // Ignore disconnect cleanup error
                        }
                    }
                }
            }

            if (!is_array($allLogs)) {
                return [];
            }

            // Retain raw logs for single-pull reuse inside MonitorAttendance::processPollingCycle()
            $this->lastRawSnapshot = [
                'date' => $targetDateStr,
                'logs' => $allLogs,
            ];

            if (!is_array($users)) {
                return [];
            }

            $userCardMap = [];
            foreach ($users as $user) {
                if (isset($user['userid']) && !empty($user['cardno'])) {
                    $userCardMap[$user['userid']] = trim($user['cardno']);
                }
            }

            $cards = [];
            $registryService = app(\App\Services\BiometricRegistryService::class);
            $deviceId = config('services.zkteco.device_id', 'k60_main');

            foreach ($allLogs as $log) {
                if (isset($log['timestamp']) && str_starts_with($log['timestamp'], $targetDateStr)) {
                    $uid = (string) $log['id'];
                    $time = Carbon::parse($log['timestamp'], self::TIMEZONE)->format('H:i:s');

                    // 1. PIN Resolution via Centralized Biometric Registry
                    $pinRes = $registryService->resolvePersonByPin($deviceId, $uid);
                    if ($pinRes->isActive()) {
                        if ($pinRes->personType() === 'student') {
                            $studentId = $pinRes->personId();
                            $cards["student:{$studentId}"][] = $time;
                        }
                        // Active staff PINs (e.g. 569, 10006) are intentionally excluded from student cards
                    } elseif ($pinRes->canUseLegacyFallback()) {
                        // Legacy fallback for student ID punch ONLY if completely missing from registry and NOT staff 569
                        if ((int) $uid !== 569) {
                            $cards["id:{$uid}"][] = $time;
                        }
                    } else {
                        // Unresolved (PIN 21), retired (217, 218), inactive, or reserved PINs are strictly suppressed
                        Log::info("Student log skipped for terminal PIN '{$uid}': " . $pinRes->reason());
                    }

                    // 2. RFID Card Resolution via Centralized Biometric Registry
                    if (isset($userCardMap[$uid]) && trim($userCardMap[$uid]) !== '' && trim($userCardMap[$uid]) !== '0') {
                        $cardNo = trim($userCardMap[$uid]);

                        $cardRes = $registryService->resolvePersonByCard($deviceId, $cardNo);
                        if ($cardRes->isActive()) {
                            if ($cardRes->personType() === 'student') {
                                $studentId = $cardRes->personId();
                                $cards["student:{$studentId}"][] = $time;
                                $cards["card:{$cardNo}"][] = $time;
                                $cards[$cardNo][] = $time;
                            }
                            // Active staff RFID card (e.g. Imtiaz Ahmed card) is excluded from student attendance
                        } elseif ($cardRes->canUseLegacyFallback()) {
                            $cards["card:{$cardNo}"][] = $time;
                            $cards[$cardNo][] = $time;
                        } else {
                            Log::info("Student card punch skipped for Card '{$cardNo}': " . $cardRes->reason());
                        }
                    }
                }
            }

            return $cards;
        });
    }

    /**
     * Strictly read-only diagnostic check for ZKTeco device reachability and clock alignment.
     * NEVER calls setTime(), clearAttendance(), setUser(), or any mutating device command.
     *
     * @return array{
     *     reachable: bool,
     *     mode: string,
     *     ip: ?string,
     *     port: ?int,
     *     device_time: ?string,
     *     server_time: string,
     *     drift_seconds: ?int,
     *     clock_supported: bool,
     *     error: ?string
     * }
     */
    public function getDeviceClockInfo(): array
    {
        $serverCarbon = Carbon::now('Asia/Dhaka');
        $base = [
            'reachable'       => false,
            'mode'            => (string) $this->mode,
            'ip'              => $this->ip !== null ? (string) $this->ip : null,
            'port'            => $this->port !== null ? (int) $this->port : null,
            'device_time'     => null,
            'server_time'     => $serverCarbon->format('Y-m-d H:i:s'),
            'drift_seconds'   => null,
            'clock_supported' => false,
            'error'           => null,
        ];

        if ($this->mode === 'simulation') {
            if (app()->isProduction()) {
                return array_merge($base, [
                    'error' => 'Simulation mode is strictly blocked in production.',
                ]);
            }

            return array_merge($base, [
                'reachable'       => true,
                'device_time'     => $serverCarbon->format('Y-m-d H:i:s'),
                'drift_seconds'   => 0,
                'clock_supported' => true,
            ]);
        }

        try {
            return $this->withDeviceLock(function () use ($base): array {
                $zk = null;
                $connected = false;

                try {
                    $zk = $this->makeClient();

                    if (!$zk->connect()) {
                        return array_merge($base, [
                            'error' => "Unable to establish connection with ZKTeco device at {$this->ip}:{$this->port}.",
                        ]);
                    }

                    $connected = true;
                    $clockSupported = method_exists($zk, 'getTime');
                    $rawDeviceTime = $clockSupported ? $zk->getTime() : false;
                    $serverCarbon = Carbon::now('Asia/Dhaka');

                    if (!$clockSupported) {
                        return array_merge($base, [
                            'reachable'       => true,
                            'server_time'     => $serverCarbon->format('Y-m-d H:i:s'),
                            'clock_supported' => false,
                            'error'           => 'ZKTeco SDK does not expose read-only getTime().',
                        ]);
                    }

                    if (!is_string($rawDeviceTime) || trim($rawDeviceTime) === '') {
                        return array_merge($base, [
                            'reachable'       => true,
                            'server_time'     => $serverCarbon->format('Y-m-d H:i:s'),
                            'clock_supported' => true,
                            'error'           => 'Device connected, but getTime() returned an empty or invalid response.',
                        ]);
                    }

                    $deviceCarbon = Carbon::parse(trim($rawDeviceTime), 'Asia/Dhaka');
                    $driftSeconds = (int) abs($deviceCarbon->diffInSeconds($serverCarbon, false));

                    return array_merge($base, [
                        'reachable'       => true,
                        'device_time'     => $deviceCarbon->format('Y-m-d H:i:s'),
                        'server_time'     => $serverCarbon->format('Y-m-d H:i:s'),
                        'drift_seconds'   => $driftSeconds,
                        'clock_supported' => true,
                    ]);
                } catch (\Throwable $e) {
                    return array_merge($base, [
                        'reachable'       => $connected,
                        'server_time'     => Carbon::now('Asia/Dhaka')->format('Y-m-d H:i:s'),
                        'clock_supported' => $zk !== null && method_exists($zk, 'getTime'),
                        'error'           => $e->getMessage(),
                    ]);
                } finally {
                    if ($connected && $zk !== null && method_exists($zk, 'disconnect')) {
                        try {
                            $zk->disconnect();
                        } catch (\Throwable) {
                            // Ignore disconnect cleanup error in read-only diagnostic check
                        }
                    }
                }
            });
        } catch (ZktecoBusyException $e) {
            return array_merge($base, [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
