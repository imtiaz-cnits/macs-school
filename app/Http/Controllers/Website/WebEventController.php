<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Website\WebEvent;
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
            ->with(['creator:id,name', 'updater:id,name']);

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
        $uploaded = $this->handleOptionalBanner($request);
        $userId = $request->user()?->getKey();

        $event = DB::transaction(function () use ($validated, $uploaded, $userId): WebEvent {
            $isPublished = $validated['status'] === WebEvent::STATUS_PUBLISHED;

            $event = WebEvent::create([
                'slug'           => $validated['slug'],
                'event_date'     => $validated['event_date'],
                'tag_bn'         => $validated['tag_bn'],
                'tag_en'         => $validated['tag_en'],
                'tag_tone'       => $validated['tag_tone'],
                'date_box_tone'  => $validated['date_box_tone'],
                'title_bn'       => $validated['title_bn'],
                'title_en'       => $validated['title_en'],
                'subtitle_bn'    => $validated['subtitle_bn'],
                'subtitle_en'    => $validated['subtitle_en'],
                'modal_title_bn' => ($validated['modal_title_bn'] ?? null) ?: null,
                'modal_title_en' => ($validated['modal_title_en'] ?? null) ?: null,
                'modal_body_bn'  => $validated['modal_body_bn'],
                'modal_body_en'  => $validated['modal_body_en'],
                'banner_path'    => $uploaded['path'] ?? null,
                'status'         => $validated['status'],
                'published_at'   => $isPublished ? now() : null,
                'sort_order'     => $validated['sort_order'],
                'created_by'     => $userId,
                'updated_by'     => $userId,
            ]);

            if ($isPublished) {
                $this->activityLogger->logAction(
                    'website.event.published',
                    'Website',
                    "Published website event {$event->title_en} ({$event->slug})",
                    $event,
                    null,
                    ['status' => $event->status, 'event_date' => $event->event_date?->format('Y-m-d')],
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
        $validated = $this->validateEvent($request, $webEvent);
        $uploaded = $this->handleOptionalBanner($request);
        $removeBanner = $request->boolean('remove_banner');
        $userId = $request->user()?->getKey();

        $oldBannerToDelete = null;

        DB::transaction(function () use ($webEvent, $validated, $uploaded, $removeBanner, $userId, &$oldBannerToDelete): void {
            $wasPublished = $webEvent->status === WebEvent::STATUS_PUBLISHED;
            $isPublished = $validated['status'] === WebEvent::STATUS_PUBLISHED;

            $bannerPath = $webEvent->banner_path;
            if ($uploaded !== null) {
                if ($bannerPath !== null && $bannerPath !== $uploaded['path']) {
                    $oldBannerToDelete = $bannerPath;
                }
                $bannerPath = $uploaded['path'];
            } elseif ($removeBanner && $bannerPath !== null) {
                $oldBannerToDelete = $bannerPath;
                $bannerPath = null;
            }

            $publishedAt = $webEvent->published_at;
            if ($isPublished && $publishedAt === null) {
                $publishedAt = now();
            }

            $webEvent->update([
                'slug'           => $validated['slug'],
                'event_date'     => $validated['event_date'],
                'tag_bn'         => $validated['tag_bn'],
                'tag_en'         => $validated['tag_en'],
                'tag_tone'       => $validated['tag_tone'],
                'date_box_tone'  => $validated['date_box_tone'],
                'title_bn'       => $validated['title_bn'],
                'title_en'       => $validated['title_en'],
                'subtitle_bn'    => $validated['subtitle_bn'],
                'subtitle_en'    => $validated['subtitle_en'],
                'modal_title_bn' => ($validated['modal_title_bn'] ?? null) ?: null,
                'modal_title_en' => ($validated['modal_title_en'] ?? null) ?: null,
                'modal_body_bn'  => $validated['modal_body_bn'],
                'modal_body_en'  => $validated['modal_body_en'],
                'banner_path'    => $bannerPath,
                'status'         => $validated['status'],
                'published_at'   => $publishedAt,
                'sort_order'     => $validated['sort_order'],
                'updated_by'     => $userId,
            ]);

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

        if ($oldBannerToDelete !== null) {
            $this->mediaService->deleteIfUnreferenced($oldBannerToDelete);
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
        $titleEn = $webEvent->title_en;
        $slug = $webEvent->slug;
        $wasPublished = $webEvent->status === WebEvent::STATUS_PUBLISHED;
        $bannerPath = $webEvent->banner_path;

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

        if ($bannerPath !== null) {
            $this->mediaService->deleteIfUnreferenced($bannerPath);
        }

        return redirect()
            ->route('website.events.index')
            ->with('success', "Event \"{$titleEn}\" deleted successfully.");
    }

    public function previewBanner(WebEvent $webEvent): Response
    {
        $mediaKey = $this->mediaService->toMediaKey($webEvent->banner_path);
        if ($mediaKey === null || !str_starts_with($mediaKey, WebsiteMediaService::BUCKET_EVENTS . '/')) {
            abort(404, 'Banner not found.');
        }

        $relativePath = substr($mediaKey, strlen(WebsiteMediaService::BUCKET_EVENTS . '/'));
        $resolved = $this->mediaService->resolveForStreaming(WebsiteMediaService::BUCKET_EVENTS, $relativePath);
        if ($resolved === null) {
            abort(404, 'Banner not found.');
        }

        return Storage::disk($resolved['disk'])->response($resolved['storage_path'], $resolved['filename'], [
            'Content-Type'           => $resolved['mime_type'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
            'slug'           => ['required', 'string', 'max:190', 'regex:/^[a-z0-9-]+$/', $uniqueSlug],
            'event_date'     => ['required', 'date'],
            'tag_bn'         => ['required', 'string', 'max:100'],
            'tag_en'         => ['required', 'string', 'max:100'],
            'tag_tone'       => ['required', Rule::in(WebEvent::TAG_TONES)],
            'date_box_tone'  => ['required', Rule::in(WebEvent::DATE_BOX_TONES)],
            'title_bn'       => ['required', 'string', 'max:255'],
            'title_en'       => ['required', 'string', 'max:255'],
            'subtitle_bn'    => ['required', 'string', 'max:255'],
            'subtitle_en'    => ['required', 'string', 'max:255'],
            'modal_title_bn' => ['nullable', 'string', 'max:255'],
            'modal_title_en' => ['nullable', 'string', 'max:255'],
            'modal_body_bn'  => ['required', 'string', 'max:10000'],
            'modal_body_en'  => ['required', 'string', 'max:10000'],
            'banner'         => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'sort_order'     => ['required', 'integer', 'min:-9999', 'max:9999'],
            'status'         => ['required', Rule::in(WebEvent::STATUSES)],
        ]);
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
            return $this->mediaService->store($request->file('banner'), WebsiteMediaService::BUCKET_EVENTS);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'banner' => $e->getMessage(),
            ]);
        }
    }
}
