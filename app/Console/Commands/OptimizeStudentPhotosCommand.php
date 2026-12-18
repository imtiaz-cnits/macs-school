<?php

namespace App\Console\Commands;

use App\Services\StudentPhotoOptimizationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OptimizeStudentPhotosCommand extends Command
{
    protected $signature = 'macs:optimize-student-photos
        {--dry-run : Preview savings without modifying any files}
        {--backup : Archive original photos to storage/app/private/photo_backups/ before optimizing}
        {--max-width=400 : Maximum pixel width}
        {--max-height=480 : Maximum pixel height}
        {--quality=80 : JPEG quality (50-95)}
        {--skip-below-kb=60 : Skip files already within bounds and under this KB size}
        {--cleanup-orphans : Delete student_photos files not referenced by any student row (opt-in)}';

    protected $description = 'Safely optimize existing student_photos on the public disk in-place with optional private backup and dry-run preview.';

    public function handle(StudentPhotoOptimizationService $optimizer): int
    {
        @ini_set('memory_limit', '512M');

        $dryRun = (bool) $this->option('dry-run');
        $backup = (bool) $this->option('backup');
        $cleanupOrphans = (bool) $this->option('cleanup-orphans');
        $maxWidth = max(64, (int) $this->option('max-width'));
        $maxHeight = max(64, (int) $this->option('max-height'));
        $quality = max(50, min(95, (int) $this->option('quality')));
        $skipBelowKb = max(1, (int) $this->option('skip-below-kb'));

        $publicDisk = Storage::disk('public');
        $localDisk = Storage::disk('local');

        $allFiles = $publicDisk->files('student_photos');
        $candidates = array_values(array_filter($allFiles, static function (string $relPath): bool {
            $base = basename($relPath);
            if ($base === '' || str_starts_with($base, '.') || str_ends_with(strtolower($base), '.tmp')) {
                return false;
            }

            $normalized = strtolower(ltrim(str_replace('\\', '/', $relPath), '/'));

            return !in_array($normalized, StudentPhotoOptimizationService::PROTECTED_PLACEHOLDERS, true);
        }));

        // Read raw `students.photo` values directly from DB (bypassing model accessors)
        $referencedMap = DB::table('students')
            ->whereNotNull('photo')
            ->pluck('photo')
            ->map(static fn ($val): string => strtolower(ltrim(str_replace('\\', '/', trim((string) $val)), '/')))
            ->filter(static fn (string $path): bool => $path !== '')
            ->flip()
            ->all();

        $backupFolderRel = 'photo_backups/student_photos_' . now()->format('Ymd_His');
        $backupCreated = false;
        $backedUpCount = 0;

        $totalScanned = count($candidates);
        $optimizedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;
        $orphanDetectedCount = 0;
        $orphanDeletedCount = 0;
        $orphanBytes = 0;
        $totalBeforeBytes = 0;
        $totalAfterBytes = 0;

        $this->info(sprintf(
            'Scanning %d student_photos file(s) [mode=%s, max=%dx%d, quality=%d, skip<=%dKB, backup=%s, cleanup-orphans=%s]...',
            $totalScanned,
            $dryRun ? 'DRY-RUN' : 'LIVE',
            $maxWidth,
            $maxHeight,
            $quality,
            $skipBelowKb,
            ($backup && !$dryRun) ? 'ON' : 'OFF',
            $cleanupOrphans ? 'ON' : 'OFF'
        ));

        foreach ($candidates as $relPath) {
            $normalizedLower = strtolower(ltrim(str_replace('\\', '/', $relPath), '/'));
            $absPath = $publicDisk->path($relPath);
            $isOrphan = !isset($referencedMap[$normalizedLower]);

            if ($isOrphan) {
                $orphanDetectedCount++;
                $size = is_file($absPath) ? (int) (filesize($absPath) ?: 0) : 0;
                $orphanBytes += $size;

                if ($cleanupOrphans && !$dryRun) {
                    if ($backup && is_file($absPath)) {
                        $localDisk->put($backupFolderRel . '/orphans/' . basename($relPath), (string) file_get_contents($absPath));
                        $backupCreated = true;
                        $backedUpCount++;
                    }
                    if ($publicDisk->delete($relPath)) {
                        $orphanDeletedCount++;
                        $totalBeforeBytes += $size;
                        continue;
                    }
                }
            }

            if (!is_file($absPath)) {
                $failedCount++;
                continue;
            }

            // Single-pass optimization: invokes private backup strictly BEFORE atomic overwrite (only when file will be modified)
            $backupRelFile = $backupFolderRel . '/' . basename($relPath);
            $beforeOverwrite = null;
            if ($backup && !$dryRun) {
                $beforeOverwrite = static function (string $sourcePath) use ($localDisk, $backupRelFile, &$backupCreated, &$backedUpCount): bool {
                    $saved = $localDisk->put($backupRelFile, (string) file_get_contents($sourcePath));
                    if ($saved) {
                        $backupCreated = true;
                        $backedUpCount++;
                    }

                    return $saved;
                };
            }

            $result = $optimizer->optimizeExistingFile($absPath, $maxWidth, $maxHeight, $quality, $skipBelowKb, $dryRun, $beforeOverwrite);
            $totalBeforeBytes += $result['before_bytes'];
            $totalAfterBytes += $result['after_bytes'];

            if ($result['status'] === 'optimized') {
                $optimizedCount++;
            } elseif ($result['status'] === 'skipped') {
                $skippedCount++;
            } else {
                $failedCount++;
            }
        }

        $savedBytes = max(0, $totalBeforeBytes - $totalAfterBytes);
        $savedPct = $totalBeforeBytes > 0 ? round(($savedBytes / $totalBeforeBytes) * 100, 1) : 0.0;

        $rows = [
            ['Mode', $dryRun ? 'DRY-RUN (no files modified)' : 'LIVE (optimized in-place)'],
            ['Total Scanned', (string) $totalScanned],
            ['Optimized', (string) $optimizedCount],
            ['Skipped (Already Optimal)', (string) $skippedCount],
            ['Failed / Non-Image', (string) $failedCount],
            ['Orphans Detected', sprintf('%d (%.2f MB)', $orphanDetectedCount, $orphanBytes / 1048576)],
            ['Orphans Deleted', (string) $orphanDeletedCount],
            ['Total Size Before', sprintf('%.2f MB', $totalBeforeBytes / 1048576)],
            ['Total Size After', sprintf('%.2f MB', $totalAfterBytes / 1048576)],
            ['Total Saved', sprintf('%.2f MB (%.1f%%)', $savedBytes / 1048576, $savedPct)],
            ['Private Backup', $backupCreated ? ($localDisk->path($backupFolderRel) . " ({$backedUpCount} files)") : 'None'],
        ];

        $this->table(['Metric', 'Value'], $rows);

        return self::SUCCESS;
    }
}
