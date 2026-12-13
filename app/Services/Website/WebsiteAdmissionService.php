<?php

namespace App\Services\Website;

use App\Models\Website\WebAdmissionApplication;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class WebsiteAdmissionService
{
    public const KIND_PHOTO    = 'photo';
    public const KIND_DOCUMENT = 'document';

    private const PRIVATE_PREFIX = 'website_private/admissions';

    private const TRACKING_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** @var array<string, array<string, string>> */
    private const ALLOWED_MIME_MAP = [
        self::KIND_PHOTO => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ],
        self::KIND_DOCUMENT => [
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
        ],
    ];

    /** @var array<string, int> */
    private const MAX_BYTES = [
        self::KIND_PHOTO    => 2 * 1024 * 1024, // 2 MB
        self::KIND_DOCUMENT => 4 * 1024 * 1024, // 4 MB
    ];

    public function __construct(
        private readonly BangladeshiPhoneNormalizer $phoneNormalizer,
    ) {
    }

    public function disk(): string
    {
        return (string) config('website.admissions.private_disk', 'local');
    }

    public function normalizePhone(?string $raw): ?string
    {
        return $this->phoneNormalizer->normalize($raw);
    }

    public function generateUniqueTrackingId(string $sessionYear): string
    {
        $year = now()->format('Y');
        if (preg_match('/(\d{4})/', $sessionYear, $m) === 1) {
            $year = $m[1];
        }

        $alphabet = self::TRACKING_ALPHABET;
        $maxIndex = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }
            $candidate = "MACS-{$year}-{$code}";

            if (!WebAdmissionApplication::where('tracking_id', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'MACS-' . $year . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    }

    /**
     * Validate & store a base64-encoded attachment onto the PRIVATE local disk
     * after strict magic-byte, finfo MIME, and size verification (blocks SVG/HTML/XML).
     *
     * @param  array{filename?: mixed, contentBase64?: mixed}|null  $payload
     * @return array{path: string, original_name: string, size_bytes: int, mime_type: string}|null
     */
    public function storeBase64Attachment(?array $payload, string $kind): ?array
    {
        if ($payload === null) {
            return null;
        }

        if (!isset(self::ALLOWED_MIME_MAP[$kind], self::MAX_BYTES[$kind])) {
            throw new InvalidArgumentException('Unsupported admission attachment kind.');
        }

        $rawBase64 = trim((string) ($payload['contentBase64'] ?? ''));
        if ($rawBase64 === '') {
            return null;
        }

        // Strip optional data URI prefix if sent accidentally
        if (str_contains($rawBase64, ',')) {
            $parts = explode(',', $rawBase64, 2);
            $rawBase64 = trim($parts[1] ?? '');
        }

        $maxBytes = self::MAX_BYTES[$kind];
        // Base64 expands binary by ~4/3; reject huge strings before decoding
        if (strlen($rawBase64) > (int) ceil($maxBytes * 1.45)) {
            throw new InvalidArgumentException(
                $kind === self::KIND_PHOTO
                    ? 'Student photo exceeds the 2 MB limit.'
                    : 'Document exceeds the 4 MB limit.'
            );
        }

        $binary = base64_decode($rawBase64, true);
        if ($binary === false || $binary === '') {
            throw new InvalidArgumentException('Uploaded file data is invalid or corrupted.');
        }

        $sizeBytes = strlen($binary);
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            throw new InvalidArgumentException(
                $kind === self::KIND_PHOTO
                    ? 'Student photo exceeds the 2 MB limit.'
                    : 'Document exceeds the 4 MB limit.'
            );
        }

        $mimeType = $this->detectValidatedMimeFromBytes($binary, $kind);
        if ($mimeType === null) {
            throw new InvalidArgumentException(
                $kind === self::KIND_PHOTO
                    ? 'Student photo must be a valid JPG, PNG, or WebP image.'
                    : 'Document must be a valid PDF, JPG, PNG, or WebP file.'
            );
        }

        $extension = self::ALLOWED_MIME_MAP[$kind][$mimeType];
        $contentHash = substr(hash('sha256', $binary), 0, 32);
        $monthDir = now()->format('Y-m');
        $storagePath = self::PRIVATE_PREFIX . "/{$kind}s/{$monthDir}/{$contentHash}.{$extension}";

        $disk = Storage::disk($this->disk());
        if (!$disk->exists($storagePath)) {
            $disk->put($storagePath, $binary);
        }

        $rawFilename = (string) ($payload['filename'] ?? ($kind === self::KIND_PHOTO ? 'student-photo' : 'birth-document'));
        $originalName = $this->sanitizeFilename($rawFilename, $extension);

        return [
            'path'          => $storagePath,
            'original_name' => $originalName,
            'size_bytes'    => $sizeBytes,
            'mime_type'     => $mimeType,
        ];
    }

    /**
     * Resolve a stored private attachment path safely for RBAC-authenticated ERP staff streaming.
     *
     * @return array{disk: string, storage_path: string, mime_type: string, filename: string}|null
     */
    public function resolvePrivateFile(?string $storedPath, string $kind): ?array
    {
        if ($storedPath === null || trim($storedPath) === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($storedPath));
        $expectedPrefix = self::PRIVATE_PREFIX . "/{$kind}s/";

        if (
            !str_starts_with($normalized, $expectedPrefix)
            || str_contains($normalized, '..')
            || str_contains($normalized, "\0")
            || !preg_match('/^[A-Za-z0-9._\/-]+$/', $normalized)
        ) {
            return null;
        }

        $diskName = $this->disk();
        $disk = Storage::disk($diskName);
        if (!$disk->exists($normalized)) {
            return null;
        }

        $binary = (string) $disk->get($normalized);
        $mimeType = $this->detectValidatedMimeFromBytes($binary, $kind);
        if ($mimeType === null) {
            return null;
        }

        return [
            'disk'         => $diskName,
            'storage_path' => $normalized,
            'mime_type'    => $mimeType,
            'filename'     => basename($normalized),
        ];
    }

    /**
     * Delete a private attachment only when no other admission application references it.
     */
    public function deleteFileIfUnreferenced(?string $storedPath, string $kind): void
    {
        if ($storedPath === null || trim($storedPath) === '') {
            return;
        }

        $normalized = str_replace('\\', '/', trim($storedPath));
        $expectedPrefix = self::PRIVATE_PREFIX . "/{$kind}s/";
        if (!str_starts_with($normalized, $expectedPrefix) || str_contains($normalized, '..')) {
            return;
        }

        $column = $kind === self::KIND_PHOTO ? 'photo_path' : 'document_path';
        if (WebAdmissionApplication::where($column, $normalized)->exists()) {
            return;
        }

        $disk = Storage::disk($this->disk());
        if ($disk->exists($normalized)) {
            $disk->delete($normalized);
        }
    }

    private function detectValidatedMimeFromBytes(string $binary, string $kind): ?string
    {
        $allowed = self::ALLOWED_MIME_MAP[$kind] ?? [];
        if (empty($allowed)) {
            return null;
        }

        $header = substr($binary, 0, 64);
        $headerLower = strtolower(ltrim($header));
        if (
            str_contains($headerLower, '<svg')
            || str_starts_with($headerLower, '<?xml')
            || str_starts_with($headerLower, '<html')
            || str_starts_with($headerLower, '<!doctype')
            || str_starts_with($headerLower, '<?php')
        ) {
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
        }

        if ($magicMime === null || !array_key_exists($magicMime, $allowed)) {
            return null;
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = (string) finfo_buffer($finfo, $binary);
                finfo_close($finfo);

                if ($detected !== '' && $detected !== 'application/octet-stream' && $detected !== $magicMime) {
                    return null;
                }
            }
        }

        return $magicMime;
    }

    private function sanitizeFilename(string $rawName, string $fallbackExt): string
    {
        $base = pathinfo($rawName, PATHINFO_FILENAME);
        $clean = preg_replace('/[^A-Za-z0-9._\-\s]/u', '', (string) $base);
        $clean = trim((string) preg_replace('/\s+/', '-', (string) $clean), '.-');

        if ($clean === '') {
            $clean = 'admission-file';
        }

        return substr($clean, 0, 150) . '.' . $fallbackExt;
    }
}
