<?php

namespace App\Console\Commands;

use App\Services\Imports\StudentBulkImportService;
use Illuminate\Console\Command;
use Throwable;

class ImportStudentsXlsxCommand extends Command
{
    protected $signature = 'macs:import-students-xlsx
        {file : Path to the .xlsx student spreadsheet}
        {--branch= : Target branch name or ID override (e.g., "Ekdanto Branch" or 4)}
        {--session= : Optional session override (e.g., 2026)}
        {--user-id= : User ID recorded as creator (defaults to first active Admin user)}
        {--dry-run : Preview import, conversions, and warnings without writing to DB}
        {--commit : Execute transactional database import (safe dry-run runs if omitted)}';

    protected $description = 'Safely preview (--dry-run) or transactionally bulk-import students from an Excel (.xlsx) file with Bijoy-to-Unicode conversion and idempotency.';

    public function handle(StudentBulkImportService $importService): int
    {
        $file = (string) $this->argument('file');
        if (!is_file($file)) {
            $baseCandidate = base_path($file);
            if (is_file($baseCandidate)) {
                $file = $baseCandidate;
            }
        }

        if (!is_file($file)) {
            $this->error("Spreadsheet file not found: {$file}");
            return self::FAILURE;
        }

        $commit = (bool) $this->option('commit') && !(bool) $this->option('dry-run');
        $userIdOpt = $this->option('user-id');
        $userId = ($userIdOpt !== null && is_numeric($userIdOpt)) ? (int) $userIdOpt : null;

        $this->info($commit
            ? 'Running macs:import-students-xlsx in COMMIT mode (transactional, idempotent)...'
            : 'Running macs:import-students-xlsx in DRY-RUN mode (zero database writes)...'
        );

        try {
            $result = $importService->import($file, [
                'branch'  => $this->option('branch'),
                'session' => $this->option('session'),
                'user_id' => $userId,
                'commit'  => $commit,
            ]);
        } catch (Throwable $e) {
            $this->error('Import failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        $stats = $result['stats'];

        $this->newLine();
        $this->table(
            ['Metric', 'Value'],
            [
                ['Mode', strtoupper((string) $stats['mode'])],
                ['Source File / Sheet', "{$stats['file']} ({$stats['sheet_name']})"],
                ['Target Branch(es)', implode(', ', array_keys($result['branch_usage'])) ?: 'N/A'],
                ['Target Session(s)', implode(', ', array_keys($result['session_usage'])) ?: 'N/A'],
                ['Total Data Rows Scanned', (string) $stats['total_excel_rows']],
                ['Skipped Blank Separator Rows', (string) $stats['skipped_blank_rows']],
                ['Skipped Empty Student-ID Rows', (string) $stats['skipped_empty_identity_rows']],
                ['Valid Student Rows', (string) $stats['valid_rows']],
                ['Skipped Existing (Idempotent)', (string) $stats['skipped_existing']],
                ['Ready to Insert', (string) $stats['ready_to_insert']],
                ['Inserted', (string) $stats['inserted']],
                ['Student IDs Uppercased (0p/0n -> 0P/0N)', (string) $stats['identities_uppercased']],
                ['Gender Split (Male / Female)', "{$result['gender_counts']['Male']} Male / {$result['gender_counts']['Female']} Female"],
                ['Bengali Fields Audited (Bijoy -> UTF-8)', "{$stats['bengali_fields_total']} total ({$stats['bengali_fields_converted']} converted, {$stats['bengali_fields_already_utf8']} already UTF-8, {$stats['bengali_fields_with_artifacts']} artifacts)"],
                ['Mobiles (Single / Dual-Split / N/A)', "{$stats['mobile_single_valid']} / {$stats['mobile_dual_split']} / {$stats['mobile_missing_or_invalid']}"],
                ['SMS Status (Active / Inactive)', "{$stats['sms_active']} / {$stats['sms_inactive']}"],
                ['Birth Certificate (Non-Null / ...00 Truncated / Non-17)', "{$stats['bcn_non_null']} / {$stats['bcn_float_truncated_00']} / {$stats['bcn_non_17_digits']}"],
                ['Summary Audit Log Written', $stats['audit_log_recorded'] ? 'YES (1 entry)' : 'NO'],
            ]
        );

        if (!empty($result['class_counts'])) {
            $classRows = [];
            foreach ($result['class_counts'] as $className => $cnt) {
                $classRows[] = [$className, (string) $cnt];
            }
            $this->newLine();
            $this->info('Class Breakdown:');
            $this->table(['Class', 'Students'], $classRows);
        }

        if (!empty($result['warnings'])) {
            $this->newLine();
            $this->warn('Office Follow-Up Warnings (' . count($result['warnings']) . '):');
            $warnRows = array_map(
                static fn (array $w): array => [
                    (string) $w['excel_row'],
                    (string) $w['code'],
                    (string) $w['class'],
                    (string) $w['roll'],
                    (string) $w['student_identity'],
                    (string) $w['detail'],
                ],
                $result['warnings']
            );
            $this->table(['Excel Row', 'Warning Code', 'Class', 'Roll', 'Student ID', 'Detail'], $warnRows);
        }

        if (!empty($result['errors'])) {
            $this->newLine();
            $this->error('Blocking Errors (' . count($result['errors']) . '):');
            foreach ($result['errors'] as $err) {
                $this->line("  - {$err}");
            }
            return self::FAILURE;
        }

        $this->newLine();
        if ($commit) {
            $this->info("Bulk import completed cleanly: {$stats['inserted']} inserted, {$stats['skipped_existing']} skipped (already existed).");
        } else {
            $this->info('Dry-run completed with 0 blocking errors and 0 database writes. Re-run with --commit when ready.');
        }

        return self::SUCCESS;
    }
}
