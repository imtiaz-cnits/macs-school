<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

use App\Services\ZktecoService;
use App\Models\Student;
use App\Models\Teacher;

class ZKtecoSyncUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zkteco:sync-users {--student-id= : Sync only a specific student ID} {--staff-id= : Sync only a specific teacher/staff ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync students and teachers from Laravel database to ZKTeco biometric device';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $zkService = app(ZktecoService::class);
        $ip = $zkService->getIp();
        $port = $zkService->getPort();
        $mode = $zkService->getMode();

        $this->info("==================================================");
        $this->info("   ZKTeco Biometric User Synchronization Tool     ");
        $this->info("==================================================");
        $this->info("Target Device: {$ip}:{$port}");
        $this->info("Device Mode:   " . strtoupper($mode));
        $this->info("--------------------------------------------------");

        $studentId = $this->option('student-id');
        $staffId = $this->option('staff-id');

        // Immediate Guard: Student ID 569 is permanently reserved for staff biometric identity
        if ($studentId && (int)$studentId === 569) {
            $this->error("❌ Student ID 569 is reserved for staff biometric identity and cannot be synced.");
            return;
        }

        if ($mode === 'simulation') {
            $this->warn("Device is in SIMULATION mode. Sync skipped.");
            return;
        }

        try {
            $zk = app()->bound(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                ? app(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                : new \Jmrashed\Zkteco\Lib\ZKTeco($ip, $port);

            if (!$zk->connect()) {
                $this->error("❌ Unable to connect to biometric device.");
                return;
            }

            $zk->disableDevice();

            $this->info("Fetching database records...");

            if ($studentId) {
                $students = Student::where('id', $studentId)->get();
                $teachers = collect(); // empty collection for teachers when syncing single student
                if ($students->isEmpty()) {
                    $this->error("❌ Student with ID {$studentId} not found in database.");
                    $zk->enableDevice();
                    $zk->disconnect();
                    return;
                }
            } elseif ($staffId) {
                $students = collect(); // empty collection for students when syncing single staff
                $teachers = Teacher::with('user')->where('id', $staffId)->get();
                if ($teachers->isEmpty()) {
                    $this->error("❌ Staff/Teacher with ID {$staffId} not found in database.");
                    $zk->enableDevice();
                    $zk->disconnect();
                    return;
                }
            } else {
                $students = Student::all();
                $teachers = Teacher::with('user')->get();
            }

            $this->info("Fetching users from device...");
            $deviceUsers = $zk->getUser();
            $deviceUserMap = [];
            if (is_array($deviceUsers)) {
                foreach ($deviceUsers as $u) {
                    if (isset($u['userid'])) {
                        $deviceUserMap[(int)$u['userid']] = $u;
                    }
                }
            }

            $this->info("Uploading/Syncing " . $students->count() . " students to device...");
            $studentCount = 0;
            $studentDbUpdates = 0;
            foreach ($students as $student) {
                // Protected ID Guard: Student ID 569 is reserved for staff biometric identity
                if ((int)$student->id === 569) {
                    $this->warn("⚠️ Skipping Student ID 569: ID is reserved for Staff Biometric Registration.");
                    continue;
                }

                $uid = $student->id;
                $userid = $student->id;
                
                // Clean name for ZKTeco screen compatibility (alphanumeric only, max 24 chars)
                $cleanName = substr(preg_replace('/[^A-Za-z0-9\s]/', '', $student->student_name), 0, 24);
                if (empty($cleanName)) {
                    $cleanName = "Student " . $student->id;
                }

                // Check device for existing card number
                $deviceCard = null;
                if (isset($deviceUserMap[$student->id])) {
                    $cardVal = trim($deviceUserMap[$student->id]['cardno'] ?? '');
                    if ($cardVal !== '' && $cardVal !== '0' && $cardVal !== '0000000000') {
                        $deviceCard = $cardVal;
                    }
                }

                // Determine correct card number
                if (!empty($student->card_number)) {
                    // Recover if DB has User ID as card number (mistake from update_card_numbers.php)
                    if (((int)$student->card_number === (int)$student->id) && $deviceCard && ((int)$deviceCard !== (int)$student->id)) {
                        $existing = Student::where('card_number', $deviceCard)->where('id', '!=', $student->id)->exists();
                        if (!$existing) {
                            $student->update(['card_number' => $deviceCard]);
                            $cardno = preg_replace('/[^0-9]/', '', $deviceCard);
                            $studentDbUpdates++;
                        } else {
                            $this->warn("⚠️ Card {$deviceCard} is already assigned to another student in DB. Skipping DB update for {$student->student_name}.");
                            $cardno = preg_replace('/[^0-9]/', '', $student->card_number);
                        }
                    } else {
                        $cardno = preg_replace('/[^0-9]/', '', $student->card_number);
                    }
                } else {
                    if ($deviceCard) {
                        $existing = Student::where('card_number', $deviceCard)->where('id', '!=', $student->id)->exists();
                        if (!$existing) {
                            $student->update(['card_number' => $deviceCard]);
                            $cardno = preg_replace('/[^0-9]/', '', $deviceCard);
                            $studentDbUpdates++;
                            $this->info("Syncing Card {$deviceCard} from Device to DB for: {$student->student_name}");
                        } else {
                            $this->warn("⚠️ Card {$deviceCard} is already assigned to another student in DB. Skipping DB update for {$student->student_name}.");
                            $cardno = 0;
                        }
                    } else {
                        $cardno = 0;
                    }
                }

                // Upload student
                $zk->setUser($uid, $userid, $cleanName, '', 0, $cardno);
                $studentCount++;
            }
            $this->info("✅ Successfully synced {$studentCount} students (Updated {$studentDbUpdates} card numbers in DB).");

            $this->info("Uploading/Syncing " . $teachers->count() . " teachers/staff to device...");
            $teacherCount = 0;
            foreach ($teachers as $teacher) {
                // To avoid overlap with students (ID 1-1000), teachers get uid starting at 10000
                $deviceId = $teacher->biometric_id ? (int)preg_replace('/[^0-9]/', '', $teacher->biometric_id) : (10000 + $teacher->id);
                $uid = $deviceId;
                $userid = $deviceId;
                
                // Persist biometric_id if not set
                if (empty($teacher->biometric_id)) {
                    $teacher->update(['biometric_id' => (string)$deviceId]);
                }

                $teacherName = trim((string) ($teacher->name ?? '')) ?: ($teacher->user?->name ?? ('Staff ' . $teacher->id));
                $cleanName = substr(preg_replace('/[^A-Za-z0-9\s]/', '', $teacherName), 0, 24);
                if (empty($cleanName)) {
                    $cleanName = "Staff " . $teacher->id;
                }

                $cardno = 0; // Teachers do not have a card_number column in the database

                // Upload teacher
                $zk->setUser($uid, $userid, $cleanName, '', 0, $cardno);
                $this->info("   Synced Staff: {$cleanName} (Device ID: {$deviceId})");
                $teacherCount++;
            }
            $this->info("✅ Successfully synced {$teacherCount} teachers/staff.");

            $zk->enableDevice();
            $zk->disconnect();
            $this->info("==================================================");
            $this->info(" 🎉 [SUCCESS] User synchronization complete!");
            $this->info("==================================================");

        } catch (\Exception $e) {
            $this->error("❌ Error: " . $e->getMessage());
        }
    }
}
