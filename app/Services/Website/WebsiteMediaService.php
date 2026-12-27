<?php

namespace App\Services\Website;

use App\Models\Website\WebEvent;
use App\Models\Website\WebEventMedia;
use App\Models\Website\WebNotice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class WebsiteMediaService
{
    public const BUCKET_NOTICES = 'notices';
    public const BUCKET_EVENTS  = 'events';

    /** @var list<string> */
    public const ALLOWED_BUCKETS = [
        self::BUCKET_NOTICES,
        self::BUCKET_EVENTS,
    ];

    /** @var list<string> */
    public const EVENT_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /** @var list<string> */
    public const EVENT_VIDEO_MIMES = [
        'video/mp4',
        'video/webm',
    ];

    /** @var array<string, array<string, string>> */
    private const BUCKET_MIME_MAP = [
        self::BUCKET_NOTICES => [
            'application/pdf' => 'pdf',
        ],
        self::BUCKET_EVENTS => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'video/mp4'  => 'mp4',
            'video/webm' => 'webm',
        ],
    ];

    /** @var array<string, int> */
    private const BUCKET_MAX_BYTES = [
        self::BUCKET_NOTICES => 10 * 1024 * 1024,  // 10 MB
        self::BUCKET_EVENTS  => 200 * 1024 * 1024, // 200 MB (videos); images capped at 5 MB below
    ];

    /** @var array<string, int> */
    private const MIME_MAX_BYTES = [
        'application/pdf' => 10 * 1024 * 1024,  // 10 MB
        'image/jpeg'      => 5 * 1024 * 1024,   // 5 MB
        'image/png'       => 5 * 1024 * 1024,   // 5 MB
        'image/webp'      => 5 * 1024 * 1024,   // 5 MB
        'video/mp4'       => 200 * 1024 * 1024, // 200 MB
        'video/webm'      => 200 * 1024 * 1024, // 200 MB
    ];

    public function isVideoMime(string $mimeType): bool
    {
        return str_starts_with(strtolower($mimeType), 'video/');
    }

    public function disk(): string
    {
        return (string) config('website.storage_disk', 'public');
    }

    public function prefix(): string
    {
        return trim((string) config('website.storage_prefix', 'website'), '/');
    }

    /**
     * Store an uploaded file under `website/{bucket}/{YYYY-MM}/{contentHash}.{ext}`
     * after strict bucket, size, MIME, and magic-byte validation.
     *
     * @param  list<string>|null  $allowedMimes  Optional subset of MIME types allowed for this upload field
     * @return array{path: string, media_key: string, original_name: string, size_bytes: int, mime_type: string}
     */
    public function store(UploadedFile $file, string $bucket, ?array $allowedMimes = null): array
    {
        if (!in_array($bucket, self::ALLOWED_BUCKETS, true)) {
            throw new InvalidArgumentException('Unsupported website media bucket.');
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || !is_file($realPath)) {
            throw new InvalidArgumentException('Uploaded file could not be read.');
        }

        $mimeType = $this->detectValidatedMime($realPath, $bucket);
        if ($mimeType === null) {
            throw new InvalidArgumentException('Uploaded file type is not permitted for this section.');
        }

        if ($allowedMimes !== null && !in_array($mimeType, $allowedMimes, true)) {
            throw new InvalidArgumentException('Uploaded file format does not match the selected media type.');
        }

        $sizeBytes = (int) ($file->getSize() ?: filesize($realPath));
        $maxBytes = self::MIME_MAX_BYTES[$mimeType] ?? self::BUCKET_MAX_BYTES[$bucket];
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            $maxMb = (int) round($maxBytes / (1024 * 1024));
            throw new InvalidArgumentException("Uploaded file exceeds the allowed {$maxMb} MB size limit.");
        }

        $extension = self::BUCKET_MIME_MAP[$bucket][$mimeType];
        $contentHash = substr((string) hash_file('sha256', $realPath), 0, 32);
        $monthDir = now()->format('Y-m');
        $filename = $contentHash . '.' . $extension;

        $mediaKey = "{$bucket}/{$monthDir}/{$filename}";
        $storagePath = $this->prefix() . '/' . $mediaKey;

        $disk = Storage::disk($this->disk());
        if (!$disk->exists($storagePath)) {
            $stream = fopen($realPath, 'rb');
            if ($stream === false) {
                throw new InvalidArgumentException('Unable to open uploaded file stream.');
            }

            try {
                $disk->put($storagePath, $stream);
            } finally {
                fclose($stream);
            }
        }

        $originalName = $this->sanitizeOriginalFilename($file->getClientOriginalName(), $extension);

        return [
            'path'          => $storagePath,
            'media_key'     => $mediaKey,
            'original_name' => $originalName,
            'size_bytes'    => $sizeBytes,
            'mime_type'     => $mimeType,
        ];
    }

    /**
     * Convert stored disk path (`website/notices/2026-12/hash.pdf`) into a relative
     * public mediaKey (`notices/2026-12/hash.pdf`) with ZERO ERP host/URL exposure.
     */
    public function toMediaKey(?string $storedPath): ?string
    {
        if ($storedPath === null || trim($storedPath) === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($storedPath));
        $prefix = $this->prefix() . '/';

        if (!str_starts_with($normalized, $prefix)) {
            return null;
        }

        $relative = substr($normalized, strlen($prefix));
        $parts = explode('/', $relative, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$bucket, $subPath] = $parts;
        if (!$this->isSafeBucketAndPath($bucket, $subPath)) {
            return null;
        }

        return $bucket . '/' . $subPath;
    }

    /**
     * Validate bucket + relative path and resolve safe file metadata for binary streaming.
     *
     * @return array{disk: string, storage_path: string, mime_type: string, size: int, filename: string}|null
     */
    public function resolveForStreaming(string $bucket, string $relativePath): ?array
    {
        if (!$this->isSafeBucketAndPath($bucket, $relativePath)) {
            return null;
        }

        $storagePath = $this->prefix() . '/' . $bucket . '/' . $relativePath;
        $diskName = $this->disk();
        $disk = Storage::disk($diskName);

        if (!$disk->exists($storagePath)) {
            return null;
        }

        $fullPath = $disk->path($storagePath);
        if (!is_file($fullPath)) {
            return null;
        }

        $mimeType = $this->detectValidatedMime($fullPath, $bucket);
        if ($mimeType === null) {
            return null;
        }

        return [
            'disk'         => $diskName,
            'storage_path' => $storagePath,
            'mime_type'    => $mimeType,
            'size'         => (int) $disk->size($storagePath),
            'filename'     => basename($storagePath),
        ];
    }

    /**
     * Delete a stored website media file ONLY if it belongs to our isolated prefix
     * and no remaining notice/event references the same content-hashed path.
     */
    public function deleteIfUnreferenced(?string $storedPath): void
    {
        $mediaKey = $this->toMediaKey($storedPath);
        if ($mediaKey === null || $storedPath === null) {
            return;
        }

        $stillUsed = WebNotice::where('attachment_path', $storedPath)->exists()
            || WebEvent::where('banner_path', $storedPath)->exists()
            || WebEventMedia::where('file_path', $storedPath)
                ->orWhere('thumbnail_path', $storedPath)
                ->exists();

        if ($stillUsed) {
            return;
        }

        $disk = Storage::disk($this->disk());
        if ($disk->exists($storedPath)) {
            $disk->delete($storedPath);
        }
    }

    public function isSafeBucketAndPath(string $bucket, string $relativePath): bool
    {
        if (!in_array($bucket, self::ALLOWED_BUCKETS, true)) {
            return false;
        }

        $decoded = rawurldecode($relativePath);
        foreach ([$relativePath, $decoded] as $candidate) {
            if (
                $candidate === ''
                || str_contains($candidate, "\0")
                || str_contains($candidate, '\\')
                || str_contains($candidate, '..')
                || str_starts_with($candidate, '/')
                || str_ends_with($candidate, '/')
                || str_contains($candidate, '//')
                || !preg_match('/^[A-Za-z0-9._\/-]+$/', $candidate)
            ) {
                return false;
            }
        }

        $segments = explode('/', $decoded);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Confirm both finfo MIME detection and binary file header magic bytes.
     * Explicitly rejects SVG and disguised uploads.
     */
    private function detectValidatedMime(string $absolutePath, string $bucket): ?string
    {
        $allowed = self::BUCKET_MIME_MAP[$bucket] ?? [];
        if (empty($allowed)) {
            return null;
        }

        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return null;
        }

        $header = (string) fread($handle, 64);
        fclose($handle);

        $headerLower = strtolower(ltrim($header));
        if (str_contains($headerLower, '<svg') || str_starts_with($headerLower, '<?xml') || str_starts_with($headerLower, '<html')) {
            return null;
        }

        $magicMime = null;
        if (str_starts_with($header, '%PDF-')) {
            $magicMime = 'application/pdf';
        } elseif (strlen($header) >= 3 && substr($header, 0, 3) === "\xFF\xD8\xFF") {
            $magicMime = 'image/jpeg';
        } elseif (strlen($header) >= 8 && substr($header, 0, 8) === "\x89PNG\r\n\x1A\n") {
            $magicMime = 'image/png';
        } elseif (strlen($header) >= 12 && substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP') {
            $magicMime = 'image/webp';
        } elseif (strlen($header) >= 12 && substr($header, 4, 4) === 'ftyp') {
            $magicMime = 'video/mp4';
        } elseif (strlen($header) >= 4 && substr($header, 0, 4) === "\x1A\x45\xDF\xA3") {
            $magicMime = 'video/webm';
        }

        if ($magicMime === null || !array_key_exists($magicMime, $allowed)) {
            return null;
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = (string) finfo_file($finfo, $absolutePath);
                finfo_close($finfo);

                $compatibleMimes = match ($magicMime) {
                    'image/jpeg' => ['image/jpeg', 'image/pjpeg', 'application/octet-stream'],
                    'video/mp4'  => ['video/mp4', 'application/mp4', 'video/x-m4v', 'application/octet-stream'],
                    'video/webm' => ['video/webm', 'video/x-matroska', 'application/octet-stream'],
                    default      => [$magicMime, 'application/octet-stream'],
                };

                if ($detected !== '' && !in_array($detected, $compatibleMimes, true)) {
                    return null;
                }
            }
        }

        return $magicMime;
    }

    private function sanitizeOriginalFilename(string $originalName, string $fallbackExt): string
    {
        $base = pathinfo($originalName, PATHINFO_FILENAME);
        $clean = preg_replace('/[^A-Za-z0-9._\-\s]/u', '', (string) $base);
        $clean = trim((string) preg_replace('/\s+/', '-', (string) $clean), '.-');

        if ($clean === '') {
            $clean = 'document';
        }

        return substr($clean, 0, 180) . '.' . $fallbackExt;
    }
}
