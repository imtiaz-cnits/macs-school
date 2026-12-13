<?php

namespace App\Services\Website;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WebsiteRevalidationService
{
    /**
     * Trigger a signed Next.js on-demand cache revalidation webhook.
     *
     * Never throws — offline/slow public website must never break ERP saves.
     *
     * @param  list<string>  $tags
     * @param  'max'|'expire'  $mode
     * @param  list<string>  $paths
     * @return array<string, mixed>
     */
    public function revalidate(array $tags, string $mode = 'max', array $paths = []): array
    {
        $url = trim((string) config('website.revalidate_url', ''));
        $secret = trim((string) config('website.revalidate_secret', ''));

        $cleanTags = array_values(array_unique(array_filter(
            array_map(static fn ($t): string => trim((string) $t), $tags),
            static fn (string $t): bool => $t !== ''
        )));

        $cleanPaths = array_values(array_unique(array_filter(
            array_map(static fn ($p): string => trim((string) $p), $paths),
            static fn (string $p): bool => $p !== ''
        )));

        $normalizedMode = $mode === 'expire' ? 'expire' : 'max';

        if ($url === '' || $secret === '') {
            return [
                'status' => 'skipped',
                'reason' => 'not_configured',
                'tags'   => $cleanTags,
                'mode'   => $normalizedMode,
                'paths'  => $cleanPaths,
            ];
        }

        $body = (string) json_encode([
            'tags'  => $cleanTags,
            'mode'  => $normalizedMode,
            'paths' => $cleanPaths,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $timeout = max(1, (int) config('website.revalidate_timeout', 3));

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'Accept'                   => 'application/json',
                    'X-MACS-Webhook-Timestamp' => $timestamp,
                    'X-MACS-Webhook-Signature' => $signature,
                ])
                ->withBody($body, 'application/json')
                ->post($url);

            if ($response->successful()) {
                return [
                    'status'      => 'ok',
                    'http_status' => $response->status(),
                    'tags'        => $cleanTags,
                    'mode'        => $normalizedMode,
                    'paths'       => $cleanPaths,
                ];
            }

            Log::warning('Website cache revalidation webhook returned non-2xx status.', [
                'http_status' => $response->status(),
                'tags'        => $cleanTags,
                'mode'        => $normalizedMode,
            ]);

            return [
                'status'      => 'failed',
                'http_status' => $response->status(),
                'tags'        => $cleanTags,
                'mode'        => $normalizedMode,
                'paths'       => $cleanPaths,
            ];
        } catch (Throwable $e) {
            Log::warning('Website cache revalidation webhook failed.', [
                'error' => $e->getMessage(),
                'tags'  => $cleanTags,
                'mode'  => $normalizedMode,
            ]);

            return [
                'status' => 'error',
                'reason' => 'request_exception',
                'tags'   => $cleanTags,
                'mode'   => $normalizedMode,
                'paths'  => $cleanPaths,
            ];
        }
    }

    /**
     * Dispatch webhook only after any surrounding DB transaction commits.
     *
     * @param  list<string>  $tags
     * @param  'max'|'expire'  $mode
     * @param  list<string>  $paths
     */
    public function revalidateAfterCommit(array $tags, string $mode = 'max', array $paths = []): void
    {
        DB::afterCommit(function () use ($tags, $mode, $paths): void {
            $this->revalidate($tags, $mode, $paths);
        });
    }
}
