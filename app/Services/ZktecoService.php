<?php

namespace App\Services;

use App\Models\Teacher;
use App\Models\StaffAttendance;
use Carbon\Carbon;

class ZktecoService
{
    public const TIMEZONE = 'Asia/Dhaka';
    public const STAFF_DEBOUNCE_MINUTES = 10;
    public const STAFF_MIN_CHECKOUT_GAP_MINUTES = 15;

    protected $ip;
    protected $port;
    protected $timeout;
    protected $mode;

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
     * Synchronize attendance logs for a specific date
     */
    public function syncLogs($dateString = null)
    {
        $date = $dateString ? Carbon::parse($dateString, 'Asia/Dhaka') : Carbon::today('Asia/Dhaka');

        if ($this->mode === 'simulation') {
            if (app()->isProduction()) {
                \Illuminate\Support\Facades\Log::error('ZKTeco syncLogs: Simulation mode is blocked in production to prevent fake attendance creation.');
                return 0;
            }

            return $this->generateSimulationLogs($date);
        }

        // Live connection logic using ZKTeco library
        try {
            $zk = app()->bound(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                ? app(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                : new \Jmrashed\Zkteco\Lib\ZKTeco($this->ip, $this->port);
            
            if (!$zk->connect()) {
                throw new \Exception("Unable to establish connection with Biometric Device at {$this->ip}:{$this->port}");
            }
            
            // Disable device to prevent changes while downloading log
            $zk->disableDevice();
            
            $allLogs = $zk->getAttendance();
            
            // Re-enable device immediately
            $zk->enableDevice();
            $zk->disconnect();
            
            if (!is_array($allLogs)) {
                return 0;
            }
            
            $targetDateStr = $date->format('Y-m-d');
            $filteredLogs = [];
            
            // Filter logs matching target date
            foreach ($allLogs as $log) {
                // Log contains keys: 'id', 'state', 'timestamp', 'type'
                if (isset($log['timestamp']) && str_starts_with($log['timestamp'], $targetDateStr)) {
                    $filteredLogs[] = $log;
                }
            }
            
            // Group by biometric user ID
            $groupedLogs = [];
            foreach ($filteredLogs as $log) {
                $uid = $log['id'];
                $time = Carbon::parse($log['timestamp'], self::TIMEZONE)->format('H:i:s');
                if (!isset($groupedLogs[$uid])) {
                    $groupedLogs[$uid] = [];
                }
                $groupedLogs[$uid][] = $time;
            }
            
            $synced = 0;
            $registryService = app(\App\Services\BiometricRegistryService::class);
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
                    if (!$teacher && (int)$biometricId > 10000) {
                        $teacherId = (int)$biometricId - 10000;
                        $teacher = Teacher::find($teacherId);
                    }
                } else {
                    // Known non-active mapping: UNRESOLVED, RESERVED, RETIRED, INACTIVE, AMBIGUOUS
                    // Legacy fallback is strictly prohibited to prevent false attendance assignment.
                    \Illuminate\Support\Facades\Log::info("Staff attendance sync skipped for terminal PIN '{$pin}': " . $res->reason());
                    continue;
                }
                
                if (!$teacher) {
                    continue; // Skip logs for unregistered device IDs
                }
                
                $shift = app(\App\Services\StaffTimingResolver::class)->resolveEffectiveShift($teacher);

                $evaluated = $this->evaluateStaffPunches($times, $shift, $targetDateStr);
                if ($evaluated['check_in'] === null) {
                    continue;
                }

                StaffAttendance::updateOrCreate(
                    [
                        'teacher_id' => $teacher->id,
                        'date' => $targetDateStr
                    ],
                    [
                        'check_in' => $evaluated['check_in'],
                        'check_out' => $evaluated['check_out'],
                        'status' => $evaluated['status'],
                        'remarks' => 'Biometric Swipe (Live)'
                    ]
                );
                
                $synced++;
            }
            
            return $synced;
            
        } catch (\Exception $e) {
            throw new \Exception("Biometric sync failed: " . $e->getMessage());
        }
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

        $attendanceService = app(\App\Services\AttendanceService::class);
        $status = $shift ? $attendanceService->calculateStatus($checkInCarbon, $shift) : 'Present';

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

            $attendanceService = app(\App\Services\AttendanceService::class);
            $shift = app(\App\Services\StaffTimingResolver::class)->resolveEffectiveShift($teacher);

            $status = 'Present';
            if ($shift) {
                $status = $attendanceService->calculateStatus($checkInTime, $shift);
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
     * Get raw attendance logs grouped by card number
     */
    public function getRawLogsByCard($dateString = null)
    {
        $date = $dateString ? Carbon::parse($dateString, 'Asia/Dhaka') : Carbon::today('Asia/Dhaka');

        if ($this->mode === 'simulation') {
            if (app()->isProduction()) {
                \Illuminate\Support\Facades\Log::error('ZKTeco getRawLogsByCard: Simulation mode is blocked in production to prevent synthetic attendance creation.');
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

        try {
            $zk = app()->bound(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                ? app(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                : new \Jmrashed\Zkteco\Lib\ZKTeco($this->ip, $this->port);
            
            if (!$zk->connect()) {
                throw new \Exception("Unable to establish connection with Biometric Device at {$this->ip}:{$this->port}");
            }
            
            $zk->disableDevice();
            $allLogs = $zk->getAttendance();
            $users = $zk->getUser();
            $zk->enableDevice();
            $zk->disconnect();
            
            if (!is_array($allLogs) || !is_array($users)) {
                return [];
            }
            
            $userCardMap = [];
            foreach ($users as $user) {
                if (isset($user['userid']) && !empty($user['cardno'])) {
                    $userCardMap[$user['userid']] = trim($user['cardno']);
                }
            }
            
            $targetDateStr = $date->format('Y-m-d');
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
                        if ((int)$uid !== 569) {
                            $cards["id:{$uid}"][] = $time;
                        }
                    } else {
                        // Unresolved (PIN 21), retired (217, 218), inactive, or reserved PINs are strictly suppressed
                        \Illuminate\Support\Facades\Log::info("Student log skipped for terminal PIN '{$uid}': " . $pinRes->reason());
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
                            \Illuminate\Support\Facades\Log::info("Student card punch skipped for Card '{$cardNo}': " . $cardRes->reason());
                        }
                    }
                }
            }
            
            return $cards;
            
        } catch (\Exception $e) {
            throw new \Exception("Biometric sync failed: " . $e->getMessage());
        }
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

        $zk = null;
        $connected = false;

        try {
            $zk = app()->bound(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                ? app(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                : new \Jmrashed\Zkteco\Lib\ZKTeco($this->ip, $this->port);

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
    }
}
