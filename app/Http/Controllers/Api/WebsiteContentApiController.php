<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Website\WebEventResource;
use App\Http\Resources\Website\WebNoticeResource;
use App\Models\Website\WebEvent;
use App\Models\Website\WebNotice;
use App\Services\Website\WebsiteMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class WebsiteContentApiController extends Controller
{
    private const MAX_LIMIT = 100;

    /**
     * GET /api/v1/website/notices
     * Returns strictly published notices ordered by pinned, notice date desc, id desc.
     */
    public function notices(Request $request): JsonResponse
    {
        $query = WebNotice::query()
            ->published()
            ->orderByDesc('is_pinned')
            ->orderByDesc('notice_date')
            ->orderByDesc('id');

        $category = trim((string) $request->query('category', ''));
        if ($category !== '' && in_array($category, WebNotice::CATEGORIES, true)) {
            $query->where('category', $category);
        }

        $total = (clone $query)->count();

        $limitRaw = $request->query('limit');
        if ($limitRaw !== null && $limitRaw !== '') {
            $limit = max(1, min(self::MAX_LIMIT, (int) $limitRaw));
            $query->limit($limit);
        } else {
            $query->limit(self::MAX_LIMIT);
        }

        $items = $query->get();

        return response()->json([
            'data' => WebNoticeResource::collection($items)->resolve($request),
            'meta' => [
                'total'       => $total,
                'generatedAt' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/website/events
     * Returns strictly published events ordered by sort_order asc, event_date desc, id desc.
     */
    public function events(Request $request): JsonResponse
    {
        $query = WebEvent::query()
            ->published()
            ->with('media')
            ->orderBy('sort_order')
            ->orderByDesc('event_date')
            ->orderByDesc('id');

        $total = (clone $query)->count();

        $limitRaw = $request->query('limit');
        if ($limitRaw !== null && $limitRaw !== '') {
            $limit = max(1, min(self::MAX_LIMIT, (int) $limitRaw));
            $query->limit($limit);
        } else {
            $query->limit(self::MAX_LIMIT);
        }

        $items = $query->get();

        return response()->json([
            'data' => WebEventResource::collection($items)->resolve($request),
            'meta' => [
                'total'       => $total,
                'generatedAt' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/website/media?bucket={bucket}&path={path}
     * Extensionless query-based media endpoint so Nginx/aaPanel static file regexes
     * (`\.(jpg|jpeg|png|webp)$`) never intercept proxied event/gallery media URLs.
     */
    public function mediaByQuery(Request $request, WebsiteMediaService $mediaService): Response
    {
        $bucket = trim((string) $request->query('bucket', ''));
        $path = ltrim(trim((string) $request->query('path', '')), '/');

        return $this->media($bucket, $path, $mediaService);
    }

    /**
     * GET /api/v1/website/media/{bucket}/{path}
     * Server-to-server binary proxy source for isolated `website/{notices|events}` media only.
     */
    public function media(string $bucket, string $path, WebsiteMediaService $mediaService): Response
    {
        $resolved = $mediaService->resolveForStreaming($bucket, $path);

        if ($resolved === null) {
            return response()->json([
                'error' => 'Media file not found.',
                'code'  => 'WEBSITE_MEDIA_NOT_FOUND',
            ], 404);
        }

        $disk = Storage::disk($resolved['disk']);
        $disposition = $resolved['mime_type'] === 'application/pdf'
            ? 'inline; filename="' . $resolved['filename'] . '"'
            : 'inline';

        $headers = [
            'Content-Type'           => $resolved['mime_type'],
            'Content-Disposition'    => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'public, max-age=31536000, immutable',
            'Accept-Ranges'          => 'bytes',
        ];

        $fullPath = $disk->path($resolved['storage_path']);
        if (is_file($fullPath)) {
            return response()->file($fullPath, $headers);
        }

        return $disk->response($resolved['storage_path'], $resolved['filename'], $headers);
    }
}
