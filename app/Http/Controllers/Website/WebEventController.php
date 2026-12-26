<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Website\WebEvent;
use App\Models\Website\WebEventMedia;
use App\Services\ActivityLogger;
use App\Services\Website\WebsiteMediaService;
use App\Services\Website\WebsiteRevalidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class WebEventController extends Controller
{
    public function __construct(
        private readonly WebsiteMediaService $mediaService,
        private readonly WebsiteRevalidationService $revalidationService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function index(Request $request): View
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => trim((string) $request->query('status', '')),
        ];

        $query = WebEvent::query()
            ->with(['creator:id,name', 'updater:id,name', 'media']);

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function ($q) use ($term): void {
                $q->where('slug', 'like', "%{$term}%")
                    ->orWhere('title_bn', 'like', "%{$term}%")
                    ->orWhere('title_en', 'like', "%{$term}%")
                    ->orWhere('subtitle_bn', 'like', "%{$term}%")
                    ->orWhere('subtitle_en', 'like', "%{$term}%")
                    ->orWhere('tag_bn', 'like', "%{$term}%")
                    ->orWhere('tag_en', 'like', "%{$term}%");
            });
        }

        if ($filters['status'] !== '' && in_array($filters['status'], WebEvent::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }

        $events = $query
            ->orderBy('sort_order')
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total'     => WebEvent::count(),
            'published' => WebEvent::where('status', WebEvent::STATUS_PUBLISHED)->count(),
            'draft'     => WebEvent::where('status', WebEvent::STATUS_DRAFT)->count(),
            'archived'  => WebEvent::where('status', WebEvent::STATUS_ARCHIVED)->count(),
        ];

        $canManage = (bool) $request->user()?->hasAccess('website.events.manage');
        $canRevalidate = (bool) $request->user()?->hasAccess('website.cache.revalidate');

        return view('pages.website.events.index', compact(
            'events',
            'filters',
            'stats',
            'canManage',
            'canRevalidate'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateEvent($request);
        $uploadedBanner = $this->handleOptionalBanner($request);
        $preparedMedia = $this->prepareGallerySlides($request);
        $userId = $request->user()?->getKey();

        $event = DB::transaction(function () use ($request, $validated, $uploadedBanner, $preparedMedia, $userId): WebEvent {
            $isPublished = $validated['status'] === WebEvent::STATUS_PUBLISHED;
            $showInGallery = $request->has('show_in_gallery')
                ? $request->boolean('show_in_gallery')
                : true;

            $event = WebEvent::create([
                'slug'            => $validated['slug'],
                'event_date'      => $validated['event_date'],
                'event_time'      => ($validated['event_time'] ?? null) ?: null,
                'tag_bn'          => $validated['tag_bn'],
                'tag_en'          => $validated['tag_en'],
                'tag_tone'        => $validated['tag_tone'],
                'date_box_tone'   => $validated['date_box_tone'],
                'title_bn'        => $validated['title_bn'],
                'title_en'        => $validated['title_en'],
                'subtitle_bn'     => $validated['subtitle_bn'],
                'subtitle_en'     => $validated['subtitle_en'],
                'location_bn'     => ($validated['location_bn'] ?? null) ?: null,
                'location_en'     => ($validated['location_en'] ?? null) ?: null,
                'modal_title_bn'  => ($validated['modal_title_bn'] ?? null) ?: null,
                'modal_title_en'  => ($validated['modal_title_en'] ?? null) ?: null,
                'modal_body_bn'   => $validated['modal_body_bn'],
                'modal_body_en'   => $validated['modal_body_en'],
                'banner_path'     => $uploadedBanner['path'] ?? null,
                'show_in_gallery' => $showInGallery,
                'status'          => $validated['status'],
                'published_at'    => $isPublished ? now() : null,
                'sort_order'      => $validated['sort_order'],
                'created_by'      => $userId,
                'updated_by'      => $userId,
            ]);

            foreach ($preparedMedia['rows'] as $row) {
                $event->media()->create($row);
            }

            if ($isPublished) {
                $this->activityLogger->logAction(
                    'website.event.published',
                    'Website',
                    "Published website event {$event->title_en} ({$event->slug})",
                    $event,
                    null,
                    [
                        'status'        => $event->status,
                        'event_date'    => $event->event_date?->format('Y-m-d'),
                        'gallery_count' => count($preparedMedia['rows']),
                    ],
                    ['status']
                );

                $this->revalidationService->revalidateAfterCommit(['events'], 'max', ['/', '/notices']);
            }

            return $event;
        });

        return redirect()
            ->route('website.events.index')
            ->with('success', "Event \"{$event->title_en}\" created successfully.");
    }

    public function update(Request $request, WebEvent $webEvent): RedirectResponse
    {
        $webEvent->load('media');
        $validated = $this->validateEvent($request, $webEvent);
        $uploadedBanner = $this->handleOptionalBanner($request);
        $removeBanner = $request->boolean('remove_banner');
        $preparedMedia = $this->prepareGallerySlides($request, $webEvent);
        $userId = $request->user()?->getKey();

        $pathsToCleanup = [];

        DB::transaction(function () use ($request, $webEvent, $validated, $uploadedBanner, $removeBanner, $preparedMedia, $userId, &$pathsToCleanup): void {
            $wasPublished = $webEvent->status === WebEvent::STATUS_PUBLISHED;
            $isPublished = $validated['status'] === WebEvent::STATUS_PUBLISHED;

            $bannerPath = $webEvent->banner_path;
            if ($uploadedBanner !== null) {
                if ($bannerPath !== null && $bannerPath !== $uploadedBanner['path']) {
                    $pathsToCleanup[] = $bannerPath;
                }
                $bannerPath = $uploadedBanner['path'];
            } elseif ($removeBanner && $bannerPath !== null) {
                $pathsToCleanup[] = $bannerPath;
                $bannerPath = null;
            }

            $publishedAt = $webEvent->published_at;
            if ($isPublished && $publishedAt === null) {
                $publishedAt = now();
            }

            $showInGallery = $request->has('show_in_gallery')
                ? $request->boolean('show_in_gallery')
                : (bool) ($webEvent->show_in_gallery ?? true);

            $webEvent->update([
                'slug'            => $validated['slug'],
                'event_date'      => $validated['event_date'],
                'event_time'      => $request->has('event_time')
                    ? (($validated['event_time'] ?? null) ?: null)
                    : $webEvent->event_time,
                'tag_bn'          => $validated['tag_bn'],
                'tag_en'          => $validated['tag_en'],
                'tag_tone'        => $validated['tag_tone'],
                'date_box_tone'   => $validated['date_box_tone'],
                'title_bn'        => $validated['title_bn'],
                'title_en'        => $validated['title_en'],
                'subtitle_bn'     => $validated['subtitle_bn'],
                'subtitle_en'     => $validated['subtitle_en'],
                'location_bn'     => $request->has('location_bn')
                    ? (($validated['location_bn'] ?? null) ?: null)
                    : $webEvent->location_bn,
                'location_en'     => $request->has('location_en')
                    ? (($validated['location_en'] ?? null) ?: null)
                    : $webEvent->location_en,
                'modal_title_bn'  => ($validated['modal_title_bn'] ?? null) ?: null,
                'modal_title_en'  => ($validated['modal_title_en'] ?? null) ?: null,
                'modal_body_bn'   => $validated['modal_body_bn'],
                'modal_body_en'   => $validated['modal_body_en'],
                'banner_path'     => $bannerPath,
                'show_in_gallery' => $showInGallery,
                'status'          => $validated['status'],
                'published_at'    => $publishedAt,
                'sort_order'      => $validated['sort_order'],
                'updated_by'      => $userId,
            ]);

            if ($preparedMedia['should_sync']) {
                $existingById = $webEvent->media->keyBy('id');
                $keptIds = [];

                foreach ($preparedMedia['rows'] as $row) {
                    $existingId = $row['_existing_id'] ?? null;
                    unset($row['_existing_id']);

                    if ($existingId !== null && $existingById->has($existingId)) {
                        /** @var WebEventMedia $existingItem */
                        $existingItem = $existingById->get($existingId);

                        if ($existingItem->file_path && $existingItem->file_path !== ($row['file_path'] ?? null)) {
                            $pathsToCleanup[] = $existingItem->file_path;
                        }
                        if ($existingItem->thumbnail_path && $existingItem->thumbnail_path !== ($row['thumbnail_path'] ?? null)) {
                            $pathsToCleanup[] = $existingItem->thumbnail_path;
                        }

                        $existingItem->update($row);
                        $keptIds[] = $existingItem->id;
                    } else {
                        $created = $webEvent->media()->create($row);
                        $keptIds[] = $created->id;
                    }
                }

                $toDelete = $webEvent->media->filter(
                    static fn (WebEventMedia $m): bool => !in_array($m->id, $keptIds, true)
                );

                foreach ($toDelete as $removedItem) {
                    if ($removedItem->file_path) {
                        $pathsToCleanup[] = $removedItem->file_path;
                    }
                    if ($removedItem->thumbnail_path) {
                        $pathsToCleanup[] = $removedItem->thumbnail_path;
                    }
                    $removedItem->delete();
                }
            }

            if ($wasPublished !== $isPublished) {
                $eventType = $isPublished ? 'website.event.published' : 'website.event.unpublished';
                $verb = $isPublished ? 'Published' : 'Unpublished';
                $this->activityLogger->logAction(
                    $eventType,
                    'Website',
                    "{$verb} website event {$webEvent->title_en} ({$webEvent->slug})",
                    $webEvent,
                    ['status' => $wasPublished ? WebEvent::STATUS_PUBLISHED : 'non-published'],
                    ['status' => $webEvent->status],
                    ['status']
                );
            }

            if ($wasPublished || $isPublished) {
                $mode = ($wasPublished && !$isPublished) ? 'expire' : 'max';
                $this->revalidationService->revalidateAfterCommit(['events'], $mode, ['/', '/notices']);
            }
        });

        foreach (array_unique($pathsToCleanup) as $oldPath) {
            $this->mediaService->deleteIfUnreferenced($oldPath);
        }

        return redirect()
            ->route('website.events.index')
            ->with('success', "Event \"{$webEvent->title_en}\" updated successfully.");
    }

    public function toggleStatus(Request $request, WebEvent $webEvent): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(WebEvent::STATUSES)],
        ]);

        $newStatus = (string) $validated['status'];
        $oldStatus = (string) $webEvent->status;

        if ($newStatus !== $oldStatus) {
            DB::transaction(function () use ($webEvent, $newStatus, $oldStatus, $request): void {
                $webEvent->update([
                    'status'       => $newStatus,
                    'published_at' => $newStatus === WebEvent::STATUS_PUBLISHED
                        ? ($webEvent->published_at ?? now())
                        : $webEvent->published_at,
                    'updated_by'   => $request->user()?->getKey(),
                ]);

                $isNowPublished = $newStatus === WebEvent::STATUS_PUBLISHED;
                $wasPublished = $oldStatus === WebEvent::STATUS_PUBLISHED;

                $eventType = $isNowPublished ? 'website.event.published' : 'website.event.unpublished';
                $this->activityLogger->logAction(
                    $eventType,
                    'Website',
                    "Changed website event {$webEvent->title_en} status from {$oldStatus} to {$newStatus}",
                    $webEvent,
                    ['status' => $oldStatus],
                    ['status' => $newStatus],
                    ['status']
                );

                if ($wasPublished || $isNowPublished) {
                    $mode = ($wasPublished && !$isNowPublished) ? 'expire' : 'max';
                    $this->revalidationService->revalidateAfterCommit(['events'], $mode, ['/', '/notices']);
                }
            });
        }

        return redirect()
            ->route('website.events.index')
            ->with('success', "Event \"{$webEvent->title_en}\" status changed to " . ucfirst($newStatus) . '.');
    }

    public function destroy(WebEvent $webEvent): RedirectResponse
    {
        $webEvent->load('media');
        $titleEn = $webEvent->title_en;
        $slug = $webEvent->slug;
        $wasPublished = $webEvent->status === WebEvent::STATUS_PUBLISHED;

        $pathsToCleanup = [];
        if ($webEvent->banner_path !== null) {
            $pathsToCleanup[] = $webEvent->banner_path;
        }
        foreach ($webEvent->media as $item) {
            if ($item->file_path) {
                $pathsToCleanup[] = $item->file_path;
            }
            if ($item->thumbnail_path) {
                $pathsToCleanup[] = $item->thumbnail_path;
            }
        }

        DB::transaction(function () use ($webEvent, $titleEn, $slug, $wasPublished): void {
            $this->activityLogger->logAction(
                'website.event.deleted',
                'Website',
                "Deleted website event {$titleEn} ({$slug})",
                $webEvent,
                ['slug' => $slug, 'status' => $webEvent->status],
                null,
                []
            );

            $webEvent->delete();

            if ($wasPublished) {
                $this->revalidationService->revalidateAfterCommit(['events'], 'expire', ['/', '/notices']);
            }
        });

        foreach (array_unique($pathsToCleanup) as $storedPath) {
            $this->mediaService->deleteIfUnreferenced($storedPath);
        }

        return redirect()
            ->route('website.events.index')
            ->with('success', "Event \"{$titleEn}\" deleted successfully.");
    }

    public function previewBanner(WebEvent $webEvent): Response
    {
        return $this->streamEventStoredFile($webEvent->banner_path, 'Banner not found.');
    }

    public function previewMedia(WebEvent $webEvent, WebEventMedia $webEventMedia, string $variant = 'file'): Response
    {
        if ($webEventMedia->web_event_id !== $webEvent->id) {
            abort(404, 'Media item not found.');
        }

        $targetPath = $variant === 'thumbnail'
            ? $webEventMedia->thumbnail_path
            : $webEventMedia->file_path;

        return $this->streamEventStoredFile($targetPath, 'Media file not found.');
    }

    private function streamEventStoredFile(?string $storedPath, string $notFoundMessage): Response
    {
        $mediaKey = $this->mediaService->toMediaKey($storedPath);
        if ($mediaKey === null || !str_starts_with($mediaKey, WebsiteMediaService::BUCKET_EVENTS . '/')) {
            abort(404, $notFoundMessage);
        }

        $relativePath = substr($mediaKey, strlen(WebsiteMediaService::BUCKET_EVENTS . '/'));
        $resolved = $this->mediaService->resolveForStreaming(WebsiteMediaService::BUCKET_EVENTS, $relativePath);
        if ($resolved === null) {
            abort(404, $notFoundMessage);
        }

        $headers = [
            'Content-Type'           => $resolved['mime_type'],
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges'          => 'bytes',
        ];

        $disk = Storage::disk($resolved['disk']);
        $fullPath = $disk->path($resolved['storage_path']);
        if (is_file($fullPath)) {
            return response()->file($fullPath, $headers);
        }

        return $disk->response($resolved['storage_path'], $resolved['filename'], $headers);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateEvent(Request $request, ?WebEvent $existing = null): array
    {
        $rawSlug = trim((string) $request->input('slug', ''));
        $normalizedSlug = $rawSlug !== ''
            ? Str::slug($rawSlug)
            : $this->generateUniqueSlug((string) $request->input('title_en', 'event'), $existing?->id);

        $request->merge(['slug' => $normalizedSlug]);

        $uniqueSlug = Rule::unique('web_events', 'slug');
        if ($existing !== null) {
            $uniqueSlug->ignore($existing->id);
        }

        return $request->validate([
            'slug'                          => ['required', 'string', 'max:190', 'regex:/^[a-z0-9-]+$/', $uniqueSlug],
            'event_date'                    => ['required', 'date'],
            'event_time'                    => ['nullable', 'string', 'max:60'],
            'tag_bn'                        => ['required', 'string', 'max:100'],
            'tag_en'                        => ['required', 'string', 'max:100'],
            'tag_tone'                      => ['required', Rule::in(WebEvent::TAG_TONES)],
            'date_box_tone'                 => ['required', Rule::in(WebEvent::DATE_BOX_TONES)],
            'title_bn'                      => ['required', 'string', 'max:255'],
            'title_en'                      => ['required', 'string', 'max:255'],
            'subtitle_bn'                   => ['required', 'string', 'max:255'],
            'subtitle_en'                   => ['required', 'string', 'max:255'],
            'location_bn'                   => ['nullable', 'string', 'max:255'],
            'location_en'                   => ['nullable', 'string', 'max:255'],
            'modal_title_bn'                => ['nullable', 'string', 'max:255'],
            'modal_title_en'                => ['nullable', 'string', 'max:255'],
            'modal_body_bn'                 => ['required', 'string', 'max:10000'],
            'modal_body_en'                 => ['required', 'string', 'max:10000'],
            'banner'                        => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'show_in_gallery'               => ['nullable', 'boolean'],
            'sort_order'                    => ['required', 'integer', 'min:-9999', 'max:9999'],
            'status'                        => ['required', Rule::in(WebEvent::STATUSES)],
            'gallery_items_submitted'       => ['nullable', 'boolean'],
            'gallery_items'                 => ['nullable', 'array', 'max:30'],
            'gallery_items.*.id'            => ['nullable', 'integer'],
            'gallery_items.*.media_type'    => ['required_with:gallery_items', Rule::in(WebEventMedia::TYPES)],
            'gallery_items.*.file'          => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'max:204800'],
            'gallery_items.*.thumbnail'     => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'gallery_items.*.remove_thumbnail' => ['nullable', 'boolean'],
            'gallery_items.*.video_url'     => ['nullable', 'url', 'max:500', 'regex:/^https:\/\//i'],
            'gallery_items.*.title_bn'      => ['nullable', 'string', 'max:255'],
            'gallery_items.*.title_en'      => ['nullable', 'string', 'max:255'],
            'gallery_items.*.description_bn' => ['nullable', 'string', 'max:5000'],
            'gallery_items.*.description_en' => ['nullable', 'string', 'max:5000'],
            'gallery_items.*.event_tag_bn'  => ['nullable', 'string', 'max:100'],
            'gallery_items.*.event_tag_en'  => ['nullable', 'string', 'max:100'],
            'gallery_items.*.slide_date'    => ['nullable', 'date'],
            'gallery_items.*.slide_time'    => ['nullable', 'string', 'max:60'],
            'gallery_items.*.duration'      => ['nullable', 'string', 'max:40'],
            'gallery_items.*.sort_order'    => ['nullable', 'integer', 'min:-9999', 'max:9999'],
        ]);
    }

    /**
     * Validate & store any uploaded multi-media gallery slides (photos & videos).
     * Preserves existing slide files when editing unless explicitly replaced/removed.
     *
     * @return array{should_sync: bool, rows: list<array<string, mixed>>}
     */
    private function prepareGallerySlides(Request $request, ?WebEvent $existingEvent = null): array
    {
        $submittedFlag = $request->boolean('gallery_items_submitted');
        $rawItems = $request->input('gallery_items');
        $hasItems = is_array($rawItems);

        if (!$submittedFlag && !$hasItems) {
            return ['should_sync' => false, 'rows' => []];
        }

        if (!$hasItems || count($rawItems) === 0) {
            return ['should_sync' => true, 'rows' => []];
        }

        $existingById = $existingEvent !== null
            ? $existingEvent->media->keyBy('id')
            : collect();

        $rows = [];
        $orderCounter = 0;

        foreach ($rawItems as $index => $itemInput) {
            if (!is_array($itemInput)) {
                continue;
            }

            $mediaType = ($itemInput['media_type'] ?? WebEventMedia::TYPE_PHOTO) === WebEventMedia::TYPE_VIDEO
                ? WebEventMedia::TYPE_VIDEO
                : WebEventMedia::TYPE_PHOTO;

            $existingId = isset($itemInput['id']) && is_numeric($itemInput['id'])
                ? (int) $itemInput['id']
                : null;
            /** @var WebEventMedia|null $existingMedia */
            $existingMedia = ($existingId !== null && $existingById->has($existingId))
                ? $existingById->get($existingId)
                : null;

            $filePath = $existingMedia?->file_path;
            $thumbnailPath = $existingMedia?->thumbnail_path;

            // If type changed on an existing record without uploading a replacement file, clear incompatible file path
            if ($existingMedia !== null && $existingMedia->media_type !== $mediaType) {
                $filePath = null;
                if ($mediaType === WebEventMedia::TYPE_PHOTO) {
                    $thumbnailPath = null;
                }
            }

            $uploadedFile = $request->file("gallery_items.{$index}.file");
            if ($uploadedFile !== null) {
                $allowedMimes = $mediaType === WebEventMedia::TYPE_VIDEO
                    ? WebsiteMediaService::EVENT_VIDEO_MIMES
                    : WebsiteMediaService::EVENT_IMAGE_MIMES;

                try {
                    $stored = $this->mediaService->store($uploadedFile, WebsiteMediaService::BUCKET_EVENTS, $allowedMimes);
                    $filePath = $stored['path'];
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages([
                        "gallery_items.{$index}.file" => 'Gallery slide #' . ($orderCounter + 1) . ': ' . $e->getMessage(),
                    ]);
                }
            }

            if ($mediaType === WebEventMedia::TYPE_VIDEO) {
                $removeThumb = filter_var($itemInput['remove_thumbnail'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($removeThumb) {
                    $thumbnailPath = null;
                }

                $uploadedThumb = $request->file("gallery_items.{$index}.thumbnail");
                if ($uploadedThumb !== null) {
                    try {
                        $storedThumb = $this->mediaService->store(
                            $uploadedThumb,
                            WebsiteMediaService::BUCKET_EVENTS,
                            WebsiteMediaService::EVENT_IMAGE_MIMES
                        );
                        $thumbnailPath = $storedThumb['path'];
                    } catch (InvalidArgumentException $e) {
                        throw ValidationException::withMessages([
                            "gallery_items.{$index}.thumbnail" => 'Gallery slide #' . ($orderCounter + 1) . ' thumbnail: ' . $e->getMessage(),
                        ]);
                    }
                }
            } else {
                $thumbnailPath = null;
            }

            $videoUrl = $mediaType === WebEventMedia::TYPE_VIDEO
                ? trim((string) ($itemInput['video_url'] ?? ''))
                : '';
            $videoUrl = $videoUrl !== '' ? $videoUrl : null;

            if ($mediaType === WebEventMedia::TYPE_PHOTO && $filePath === null) {
                throw ValidationException::withMessages([
                    "gallery_items.{$index}.file" => 'Gallery photo slide #' . ($orderCounter + 1) . ' requires an image file (JPG, PNG, or WebP).',
                ]);
            }

            if ($mediaType === WebEventMedia::TYPE_VIDEO && $filePath === null && $videoUrl === null) {
                throw ValidationException::withMessages([
                    "gallery_items.{$index}.file" => 'Gallery video slide #' . ($orderCounter + 1) . ' requires an uploaded MP4/WebM file or an HTTPS video URL.',
                ]);
            }

            $sortOrder = isset($itemInput['sort_order']) && is_numeric($itemInput['sort_order'])
                ? (int) $itemInput['sort_order']
                : $orderCounter;

            $row = [
                'media_type'     => $mediaType,
                'file_path'      => $filePath,
                'thumbnail_path' => $thumbnailPath,
                'video_url'      => $videoUrl,
                'title_bn'       => trim((string) ($itemInput['title_bn'] ?? '')) ?: null,
                'title_en'       => trim((string) ($itemInput['title_en'] ?? '')) ?: null,
                'description_bn' => trim((string) ($itemInput['description_bn'] ?? '')) ?: null,
                'description_en' => trim((string) ($itemInput['description_en'] ?? '')) ?: null,
                'event_tag_bn'   => trim((string) ($itemInput['event_tag_bn'] ?? '')) ?: null,
                'event_tag_en'   => trim((string) ($itemInput['event_tag_en'] ?? '')) ?: null,
                'slide_date'     => trim((string) ($itemInput['slide_date'] ?? '')) ?: null,
                'slide_time'     => trim((string) ($itemInput['slide_time'] ?? '')) ?: null,
                'duration'       => $mediaType === WebEventMedia::TYPE_VIDEO
                    ? (trim((string) ($itemInput['duration'] ?? '')) ?: null)
                    : null,
                'sort_order'     => $sortOrder,
            ];

            if ($existingMedia !== null) {
                $row['_existing_id'] = $existingMedia->id;
            }

            $rows[] = $row;
            $orderCounter++;
        }

        return ['should_sync' => true, 'rows' => $rows];
    }

    private function generateUniqueSlug(string $titleEn, ?int $ignoreId = null): string
    {
        $base = Str::slug($titleEn);
        if ($base === '') {
            $base = 'event';
        }
        $base = substr($base, 0, 170);

        $candidate = $base;
        $counter = 2;

        while (
            WebEvent::where('slug', $candidate)
                ->when($ignoreId !== null, static fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $candidate = $base . '-' . $counter;
            $counter++;
        }

        return $candidate;
    }

    /**
     * @return array{path: string, media_key: string, original_name: string, size_bytes: int, mime_type: string}|null
     */
    private function handleOptionalBanner(Request $request): ?array
    {
        if (!$request->hasFile('banner')) {
            return null;
        }

        try {
            return $this->mediaService->store(
                $request->file('banner'),
                WebsiteMediaService::BUCKET_EVENTS,
                WebsiteMediaService::EVENT_IMAGE_MIMES
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'banner' => $e->getMessage(),
            ]);
        }
    }
}
