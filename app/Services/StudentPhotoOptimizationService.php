<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pure PHP GD + EXIF student photo optimizer.
 * Compresses and proportionally resizes portrait/student uploads to crisp web & 300+ DPI print
 * dimensions (default 400x480 JPEG @ q80, ~20-35 KB) with EXIF auto-orientation and metadata stripping.
 */
class StudentPhotoOptimizationService
{
    public const DEFAULT_MAX_WIDTH = 400;
    public const DEFAULT_MAX_HEIGHT = 480;
    public const DEFAULT_QUALITY = 80;
    public const DEFAULT_SKIP_BELOW_KB = 60;
    public const MAX_SOURCE_PIXELS = 60_000_000;

    public const PROTECTED_PLACEHOLDERS = [
        'img/boy.png',
        'img/girl.png',
        'img/boy_thumb.png',
        'img/girl_thumb.png',
        'img/default-student.png',
        'student_photos/boy.png',
        'student_photos/girl.png',
    ];

    /**
     * Validate, auto-orient, proportionally resize, and store an uploaded student photo as baseline JPEG on the `public` disk.
     */
    public function storeOptimizedUploadedPhoto(
        UploadedFile $file,
        string $directory = 'student_photos',
        int $maxWidth = self::DEFAULT_MAX_WIDTH,
        int $maxHeight = self::DEFAULT_MAX_HEIGHT,
        int $quality = self::DEFAULT_QUALITY
    ): string {
        $realPath = $file->getRealPath();
        if (!is_string($realPath) || $realPath === '' || !is_file($realPath) || !is_readable($realPath)) {
            throw new RuntimeException('Uploaded photo could not be read from temporary storage.');
        }

        $mime = $this->detectValidatedImageMime($realPath);
        if ($mime === null) {
            throw new RuntimeException('Uploaded photo is not a valid JPEG, PNG, or WebP image.');
        }

        $rendered = $this->renderOptimizedJpegBytes($realPath, $mime, $maxWidth, $maxHeight, $quality);

        $cleanDir = trim(str_replace('\\', '/', $directory), '/');
        if ($cleanDir === '' || str_contains($cleanDir, '..')) {
            $cleanDir = 'student_photos';
        }

        $relativePath = $cleanDir . '/' . Str::random(40) . '.jpg';
        $written = Storage::disk('public')->put($relativePath, $rendered['bytes']);
        if (!$written) {
            throw new RuntimeException('Failed to store optimized student photo to public disk.');
        }

        return $relativePath;
    }

    /**
     * Safely optimize an existing photo file on disk (atomic temp-file swap when not dry-run).
     *
     * @return array{
     *     status: 'optimized'|'skipped'|'failed',
     *     before_bytes: int,
     *     after_bytes: int,
     *     before_dims: string,
     *     after_dims: string,
     *     reason: string
     * }
     */
    public function optimizeExistingFile(
        string $absolutePath,
        int $maxWidth = self::DEFAULT_MAX_WIDTH,
        int $maxHeight = self::DEFAULT_MAX_HEIGHT,
        int $quality = self::DEFAULT_QUALITY,
        int $skipBelowKb = self::DEFAULT_SKIP_BELOW_KB,
        bool $dryRun = false,
        ?callable $beforeOverwrite = null
    ): array {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return $this->result('failed', 0, 0, '0x0', '0x0', 'unreadable_file');
        }

        $beforeBytes = (int) (filesize($absolutePath) ?: 0);
        if ($beforeBytes <= 0) {
            return $this->result('failed', 0, 0, '0x0', '0x0', 'empty_file');
        }

        $mime = $this->detectValidatedImageMime($absolutePath);
        if ($mime === null) {
            return $this->result('failed', $beforeBytes, $beforeBytes, '0x0', '0x0', 'invalid_image_mime');
        }

        $sizeInfo = @getimagesize($absolutePath);
        if (!is_array($sizeInfo) || empty($sizeInfo[0]) || empty($sizeInfo[1])) {
            return $this->result('failed', $beforeBytes, $beforeBytes, '0x0', '0x0', 'invalid_dimensions');
        }

        $srcWidth = (int) $sizeInfo[0];
        $srcHeight = (int) $sizeInfo[1];
        $beforeDims = "{$srcWidth}x{$srcHeight}";

        if (($srcWidth * $srcHeight) > self::MAX_SOURCE_PIXELS) {
            return $this->result('failed', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'exceeds_max_pixels');
        }

        $orientation = $this->readExifOrientation($absolutePath, $mime);
        $withinBounds = ($srcWidth <= $maxWidth && $srcHeight <= $maxHeight);
        $normalOrientation = ($orientation === 1);
        $smallEnough = ($beforeBytes <= ($skipBelowKb * 1024));

        if ($withinBounds && $normalOrientation && $smallEnough) {
            return $this->result('skipped', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'already_optimized');
        }

        try {
            $rendered = $this->renderOptimizedJpegBytes($absolutePath, $mime, $maxWidth, $maxHeight, $quality);
        } catch (\Throwable $e) {
            return $this->result('failed', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, $e->getMessage());
        }

        $afterBytes = strlen($rendered['bytes']);
        $afterDims = $rendered['after_dims'];

        if ($afterBytes <= 0) {
            return $this->result('failed', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'empty_output');
        }

        // Never inflate a file that is already within target dimensions and normal orientation
        if ($withinBounds && $normalOrientation && $afterBytes >= $beforeBytes) {
            return $this->result('skipped', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'output_not_smaller');
        }

        if ($dryRun) {
            return $this->result('optimized', $beforeBytes, $afterBytes, $beforeDims, $afterDims, 'dry_run');
        }

        if ($beforeOverwrite !== null && $beforeOverwrite($absolutePath) === false) {
            return $this->result('failed', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'backup_failed');
        }

        $tmpPath = $absolutePath . '.opt_' . Str::random(8) . '.tmp';
        $written = @file_put_contents($tmpPath, $rendered['bytes'], LOCK_EX);
        if ($written === false || $written !== $afterBytes) {
            @unlink($tmpPath);

            return $this->result('failed', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'temp_write_failed');
        }

        if (!@rename($tmpPath, $absolutePath)) {
            $copied = @copy($tmpPath, $absolutePath);
            @unlink($tmpPath);
            if (!$copied) {
                return $this->result('failed', $beforeBytes, $beforeBytes, $beforeDims, $beforeDims, 'atomic_replace_failed');
            }
        }

        clearstatcache(true, $absolutePath);

        return $this->result('optimized', $beforeBytes, $afterBytes, $beforeDims, $afterDims, 'optimized');
    }

    /**
     * Safely delete a replaced uploaded photo from `public` disk, strictly protecting shared placeholders.
     */
    public function deleteReplacedPhoto(?string $relativePath): void
    {
        if ($relativePath === null) {
            return;
        }

        $normalized = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if (
            $normalized === ''
            || str_contains($normalized, "\0")
            || str_contains($normalized, '..')
            || str_contains($normalized, '://')
        ) {
            return;
        }

        $lower = strtolower($normalized);
        if (str_starts_with($lower, 'img/') || in_array($lower, self::PROTECTED_PLACEHOLDERS, true)) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($normalized)) {
            $disk->delete($normalized);
        }
    }

    /**
     * Verify BOTH binary magic bytes AND finfo MIME type for JPEG/PNG/WebP.
     */
    public function detectValidatedImageMime(string $absolutePath): ?string
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return null;
        }

        $header = fread($handle, 16);
        fclose($handle);

        if (!is_string($header) || strlen($header) < 12) {
            return null;
        }

        $magicMime = null;
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            $magicMime = 'image/jpeg';
        } elseif (str_starts_with($header, "\x89PNG\r\n\x1A\n")) {
            $magicMime = 'image/png';
        } elseif (str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP') {
            $magicMime = 'image/webp';
        }

        if ($magicMime === null) {
            return null;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($absolutePath);
        if (!is_string($detected) || !in_array($detected, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return $detected === $magicMime ? $magicMime : null;
    }

    /**
     * Load source image via GD, fix EXIF orientation, proportionally downscale (never upscale),
     * composite transparency onto white, and encode baseline JPEG stripping EXIF/ICC metadata.
     *
     * @return array{bytes: string, before_dims: string, after_dims: string, orientation: int}
     */
    private function renderOptimizedJpegBytes(
        string $absolutePath,
        string $mime,
        int $maxWidth,
        int $maxHeight,
        int $quality
    ): array {
        $sizeInfo = @getimagesize($absolutePath);
        if (!is_array($sizeInfo) || empty($sizeInfo[0]) || empty($sizeInfo[1])) {
            throw new RuntimeException('Unable to read image dimensions.');
        }

        $rawWidth = (int) $sizeInfo[0];
        $rawHeight = (int) $sizeInfo[1];
        if (($rawWidth * $rawHeight) > self::MAX_SOURCE_PIXELS) {
            throw new RuntimeException('Image resolution exceeds safety limit.');
        }

        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($absolutePath),
            'image/png'  => @imagecreatefrompng($absolutePath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            default      => false,
        };

        if ($src === false) {
            throw new RuntimeException('GD failed to decode image.');
        }

        $orientation = $this->readExifOrientation($absolutePath, $mime);
        $beforeDims = "{$rawWidth}x{$rawHeight}";

        try {
            $src = $this->applyExifOrientation($src, $orientation);
            $sw = max(1, imagesx($src));
            $sh = max(1, imagesy($src));

            $safeMaxW = max(32, $maxWidth);
            $safeMaxH = max(32, $maxHeight);
            $scale = min($safeMaxW / $sw, $safeMaxH / $sh, 1.0);
            $nw = max(1, (int) round($sw * $scale));
            $nh = max(1, (int) round($sh * $scale));

            $dst = imagecreatetruecolor($nw, $nh);
            if ($dst === false) {
                throw new RuntimeException('GD failed to allocate target canvas.');
            }

            try {
                // Crisp white matte background for transparent PNG/WebP images
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
                imagealphablending($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);

                // Baseline JPEG (non-progressive) for maximum DomPDF compatibility
                imageinterlace($dst, false);

                $clampedQuality = max(50, min(95, $quality));
                ob_start();
                $encoded = imagejpeg($dst, null, $clampedQuality);
                $bytes = (string) ob_get_clean();

                if (!$encoded || $bytes === '') {
                    throw new RuntimeException('GD failed to encode optimized JPEG.');
                }

                return [
                    'bytes'       => $bytes,
                    'before_dims' => $beforeDims,
                    'after_dims'  => "{$nw}x{$nh}",
                    'orientation' => $orientation,
                ];
            } finally {
                imagedestroy($dst);
            }
        } finally {
            imagedestroy($src);
        }
    }

    private function readExifOrientation(string $absolutePath, string $mime): int
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($absolutePath, 'IFD0', false, false);
        if (!is_array($exif) || !isset($exif['Orientation'])) {
            return 1;
        }

        $orientation = (int) $exif['Orientation'];

        return in_array($orientation, [1, 3, 6, 8], true) ? $orientation : 1;
    }

    /**
     * @param  \GdImage  $image
     * @return \GdImage
     */
    private function applyExifOrientation($image, int $orientation)
    {
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * @return array{
     *     status: 'optimized'|'skipped'|'failed',
     *     before_bytes: int,
     *     after_bytes: int,
     *     before_dims: string,
     *     after_dims: string,
     *     reason: string
     * }
     */
    private function result(
        string $status,
        int $beforeBytes,
        int $afterBytes,
        string $beforeDims,
        string $afterDims,
        string $reason
    ): array {
        return [
            'status'       => $status,
            'before_bytes' => $beforeBytes,
            'after_bytes'  => $afterBytes,
            'before_dims'  => $beforeDims,
            'after_dims'   => $afterDims,
            'reason'       => $reason,
        ];
    }
}
