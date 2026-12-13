<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Website\WebNotice;
use App\Services\ActivityLogger;
use App\Services\Website\WebsiteMediaService;
use App\Services\Website\WebsiteRevalidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class WebNoticeController extends Controller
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
            'search'   => trim((string) $request->query('search', '')),
            'category' => trim((string) $request->query('category', '')),
            'status'   => trim((string) $request->query('status', '')),
        ];

        $query = WebNotice::query()
            ->with(['creator:id,name', 'updater:id,name']);

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function ($q) use ($term): void {
                $q->where('memo_no', 'like', "%{$term}%")
                    ->orWhere('title_bn', 'like', "%{$term}%")
                    ->orWhere('title_en', 'like', "%{$term}%")
                    ->orWhere('summary_bn', 'like', "%{$term}%")
                    ->orWhere('summary_en', 'like', "%{$term}%");
            });
        }

        if ($filters['category'] !== '' && in_array($filters['category'], WebNotice::CATEGORIES, true)) {
            $query->where('category', $filters['category']);
        }

        if ($filters['status'] !== '' && in_array($filters['status'], WebNotice::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }

        $notices = $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('notice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total'     => WebNotice::count(),
            'published' => WebNotice::where('status', WebNotice::STATUS_PUBLISHED)->count(),
            'draft'     => WebNotice::where('status', WebNotice::STATUS_DRAFT)->count(),
            'urgent'    => WebNotice::where('status', WebNotice::STATUS_PUBLISHED)->where('is_urgent', true)->count(),
        ];

        $canManage = (bool) $request->user()?->hasAccess('website.notices.manage');
        $canRevalidate = (bool) $request->user()?->hasAccess('website.cache.revalidate');

        return view('pages.website.notices.index', compact(
            'notices',
            'filters',
            'stats',
            'canManage',
            'canRevalidate'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateNotice($request);
        $uploaded = $this->handleOptionalAttachment($request);
        $userId = $request->user()?->getKey();

        $notice = DB::transaction(function () use ($validated, $uploaded, $userId): WebNotice {
            $isPublished = $validated['status'] === WebNotice::STATUS_PUBLISHED;

            $notice = WebNotice::create([
                'memo_no'               => $validated['memo_no'],
                'title_bn'              => $validated['title_bn'],
                'title_en'              => $validated['title_en'],
                'category'              => $validated['category'],
                'notice_date'           => $validated['notice_date'],
                'issued_by_bn'          => $validated['issued_by_bn'],
                'issued_by_en'          => $validated['issued_by_en'],
                'target_audience_bn'    => $validated['target_audience_bn'],
                'target_audience_en'    => $validated['target_audience_en'],
                'summary_bn'            => $validated['summary_bn'],
                'summary_en'            => $validated['summary_en'],
                'details_json'          => $validated['details_json'],
                'attachment_path'       => $uploaded['path'] ?? null,
                'attachment_name'       => $uploaded['original_name'] ?? null,
                'attachment_size_bytes' => $uploaded['size_bytes'] ?? null,
                'is_pinned'             => $validated['is_pinned'],
                'is_urgent'             => $validated['is_urgent'],
                'status'                => $validated['status'],
                'published_at'          => $isPublished ? now() : null,
                'created_by'            => $userId,
                'updated_by'            => $userId,
            ]);

            if ($isPublished) {
                $this->activityLogger->logAction(
                    'website.notice.published',
                    'Website',
                    "Published website notice {$notice->memo_no} ({$notice->title_en})",
                    $notice,
                    null,
                    ['status' => $notice->status, 'is_urgent' => $notice->is_urgent, 'is_pinned' => $notice->is_pinned],
                    ['status']
                );

                $mode = $notice->is_urgent ? 'expire' : 'max';
                $tags = $notice->is_urgent ? ['notices', 'ticker'] : ['notices'];
                $this->revalidationService->revalidateAfterCommit($tags, $mode, ['/', '/notices']);
            }

            return $notice;
        });

        return redirect()
            ->route('website.notices.index')
            ->with('success', "Notice \"{$notice->memo_no}\" created successfully.");
    }

    public function update(Request $request, WebNotice $webNotice): RedirectResponse
    {
        $validated = $this->validateNotice($request, $webNotice);
        $uploaded = $this->handleOptionalAttachment($request);
        $removeAttachment = $request->boolean('remove_attachment');
        $userId = $request->user()?->getKey();

        $oldPathToDelete = null;

        DB::transaction(function () use ($webNotice, $validated, $uploaded, $removeAttachment, $userId, &$oldPathToDelete): void {
            $wasPublished = $webNotice->status === WebNotice::STATUS_PUBLISHED;
            $wasUrgent = (bool) $webNotice->is_urgent;
            $isPublished = $validated['status'] === WebNotice::STATUS_PUBLISHED;

            $attachmentPath = $webNotice->attachment_path;
            $attachmentName = $webNotice->attachment_name;
            $attachmentSize = $webNotice->attachment_size_bytes;

            if ($uploaded !== null) {
                if ($attachmentPath !== null && $attachmentPath !== $uploaded['path']) {
                    $oldPathToDelete = $attachmentPath;
                }
                $attachmentPath = $uploaded['path'];
                $attachmentName = $uploaded['original_name'];
                $attachmentSize = $uploaded['size_bytes'];
            } elseif ($removeAttachment && $attachmentPath !== null) {
                $oldPathToDelete = $attachmentPath;
                $attachmentPath = null;
                $attachmentName = null;
                $attachmentSize = null;
            }

            $publishedAt = $webNotice->published_at;
            if ($isPublished && $publishedAt === null) {
                $publishedAt = now();
            }

            $webNotice->update([
                'memo_no'               => $validated['memo_no'],
                'title_bn'              => $validated['title_bn'],
                'title_en'              => $validated['title_en'],
                'category'              => $validated['category'],
                'notice_date'           => $validated['notice_date'],
                'issued_by_bn'          => $validated['issued_by_bn'],
                'issued_by_en'          => $validated['issued_by_en'],
                'target_audience_bn'    => $validated['target_audience_bn'],
                'target_audience_en'    => $validated['target_audience_en'],
                'summary_bn'            => $validated['summary_bn'],
                'summary_en'            => $validated['summary_en'],
                'details_json'          => $validated['details_json'],
                'attachment_path'       => $attachmentPath,
                'attachment_name'       => $attachmentName,
                'attachment_size_bytes' => $attachmentSize,
                'is_pinned'             => $validated['is_pinned'],
                'is_urgent'             => $validated['is_urgent'],
                'status'                => $validated['status'],
                'published_at'          => $publishedAt,
                'updated_by'            => $userId,
            ]);

            if ($wasPublished !== $isPublished) {
                $eventType = $isPublished ? 'website.notice.published' : 'website.notice.unpublished';
                $verb = $isPublished ? 'Published' : 'Unpublished';
                $this->activityLogger->logAction(
                    $eventType,
                    'Website',
                    "{$verb} website notice {$webNotice->memo_no} ({$webNotice->title_en})",
                    $webNotice,
                    ['status' => $wasPublished ? WebNotice::STATUS_PUBLISHED : 'non-published'],
                    ['status' => $webNotice->status],
                    ['status']
                );
            }

            if ($wasPublished || $isPublished) {
                $needsImmediateExpire = ($wasPublished && !$isPublished) || $webNotice->is_urgent || $wasUrgent;
                $mode = $needsImmediateExpire ? 'expire' : 'max';
                $tags = $needsImmediateExpire ? ['notices', 'ticker'] : ['notices'];
                $this->revalidationService->revalidateAfterCommit($tags, $mode, ['/', '/notices']);
            }
        });

        if ($oldPathToDelete !== null) {
            $this->mediaService->deleteIfUnreferenced($oldPathToDelete);
        }

        return redirect()
            ->route('website.notices.index')
            ->with('success', "Notice \"{$webNotice->memo_no}\" updated successfully.");
    }

    public function toggleStatus(Request $request, WebNotice $webNotice): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(WebNotice::STATUSES)],
        ]);

        $newStatus = (string) $validated['status'];
        $oldStatus = (string) $webNotice->status;

        if ($newStatus !== $oldStatus) {
            DB::transaction(function () use ($webNotice, $newStatus, $oldStatus, $request): void {
                $webNotice->update([
                    'status'       => $newStatus,
                    'published_at' => $newStatus === WebNotice::STATUS_PUBLISHED
                        ? ($webNotice->published_at ?? now())
                        : $webNotice->published_at,
                    'updated_by'   => $request->user()?->getKey(),
                ]);

                $isNowPublished = $newStatus === WebNotice::STATUS_PUBLISHED;
                $wasPublished = $oldStatus === WebNotice::STATUS_PUBLISHED;

                $eventType = $isNowPublished ? 'website.notice.published' : 'website.notice.unpublished';
                $this->activityLogger->logAction(
                    $eventType,
                    'Website',
                    "Changed website notice {$webNotice->memo_no} status from {$oldStatus} to {$newStatus}",
                    $webNotice,
                    ['status' => $oldStatus],
                    ['status' => $newStatus],
                    ['status']
                );

                if ($wasPublished || $isNowPublished) {
                    $mode = ($wasPublished && !$isNowPublished) || $webNotice->is_urgent ? 'expire' : 'max';
                    $tags = $mode === 'expire' ? ['notices', 'ticker'] : ['notices'];
                    $this->revalidationService->revalidateAfterCommit($tags, $mode, ['/', '/notices']);
                }
            });
        }

        return redirect()
            ->route('website.notices.index')
            ->with('success', "Notice \"{$webNotice->memo_no}\" status changed to " . ucfirst($newStatus) . '.');
    }

    public function destroy(WebNotice $webNotice): RedirectResponse
    {
        $memoNo = $webNotice->memo_no;
        $titleEn = $webNotice->title_en;
        $wasPublished = $webNotice->status === WebNotice::STATUS_PUBLISHED;
        $attachmentPath = $webNotice->attachment_path;

        DB::transaction(function () use ($webNotice, $memoNo, $titleEn, $wasPublished): void {
            $this->activityLogger->logAction(
                'website.notice.deleted',
                'Website',
                "Deleted website notice {$memoNo} ({$titleEn})",
                $webNotice,
                ['memo_no' => $memoNo, 'status' => $webNotice->status],
                null,
                []
            );

            $webNotice->delete();

            if ($wasPublished) {
                $this->revalidationService->revalidateAfterCommit(['notices', 'ticker'], 'expire', ['/', '/notices']);
            }
        });

        if ($attachmentPath !== null) {
            $this->mediaService->deleteIfUnreferenced($attachmentPath);
        }

        return redirect()
            ->route('website.notices.index')
            ->with('success', "Notice \"{$memoNo}\" deleted successfully.");
    }

    public function downloadAttachment(WebNotice $webNotice): Response
    {
        $mediaKey = $this->mediaService->toMediaKey($webNotice->attachment_path);
        if ($mediaKey === null || !str_starts_with($mediaKey, WebsiteMediaService::BUCKET_NOTICES . '/')) {
            abort(404, 'Attachment not found.');
        }

        $relativePath = substr($mediaKey, strlen(WebsiteMediaService::BUCKET_NOTICES . '/'));
        $resolved = $this->mediaService->resolveForStreaming(WebsiteMediaService::BUCKET_NOTICES, $relativePath);
        if ($resolved === null) {
            abort(404, 'Attachment not found.');
        }

        $downloadName = $webNotice->attachment_name ?: $resolved['filename'];

        return Storage::disk($resolved['disk'])->response($resolved['storage_path'], $downloadName, [
            'Content-Type'           => $resolved['mime_type'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Manual "Sync Website" action accessible from Notices/Events page headers.
     */
    public function revalidateCache(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', Rule::in(['all', 'notices', 'events', 'results'])],
        ]);

        $scope = (string) ($validated['scope'] ?? 'all');
        $tags = match ($scope) {
            'notices' => ['notices', 'ticker'],
            'events'  => ['events'],
            'results' => ['results-filters'],
            default   => ['notices', 'ticker', 'events', 'results-filters'],
        };

        $paths = $scope === 'results' ? ['/'] : ['/', '/notices'];
        $result = $this->revalidationService->revalidate($tags, 'expire', $paths);

        $this->activityLogger->logAction(
            'website.cache.revalidated',
            'Website',
            'Triggered manual public website cache sync (' . implode(', ', $tags) . ') — status: ' . ($result['status'] ?? 'unknown'),
            null,
            null,
            ['tags' => $tags, 'result_status' => $result['status'] ?? 'unknown'],
            ['tags']
        );

        $flashMessage = match ($result['status'] ?? 'unknown') {
            'ok'      => 'Public website cache revalidated successfully.',
            'skipped' => 'Website revalidation webhook is not configured yet (WEBSITE_REVALIDATE_URL / SECRET empty).',
            default   => 'Website revalidation request could not reach the public site; changes remain saved in ERP.',
        };

        $flashKey = ($result['status'] ?? '') === 'ok' ? 'success' : 'warning';

        return back()->with($flashKey, $flashMessage);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateNotice(Request $request, ?WebNotice $existing = null): array
    {
        $uniqueMemo = Rule::unique('web_notices', 'memo_no');
        if ($existing !== null) {
            $uniqueMemo->ignore($existing->id);
        }

        $validated = $request->validate([
            'memo_no'            => ['required', 'string', 'max:100', $uniqueMemo],
            'title_bn'           => ['required', 'string', 'max:255'],
            'title_en'           => ['required', 'string', 'max:255'],
            'category'           => ['required', Rule::in(WebNotice::CATEGORIES)],
            'notice_date'        => ['required', 'date'],
            'issued_by_bn'       => ['required', 'string', 'max:180'],
            'issued_by_en'       => ['required', 'string', 'max:180'],
            'target_audience_bn' => ['required', 'string', 'max:180'],
            'target_audience_en' => ['required', 'string', 'max:180'],
            'summary_bn'         => ['required', 'string', 'max:5000'],
            'summary_en'         => ['required', 'string', 'max:5000'],
            'details_bn'         => ['nullable', 'array', 'max:30'],
            'details_bn.*'       => ['nullable', 'string', 'max:1000'],
            'details_en'         => ['nullable', 'array', 'max:30'],
            'details_en.*'       => ['nullable', 'string', 'max:1000'],
            'details_json'       => ['nullable', 'array', 'max:30'],
            'details_json.*.bn'  => ['nullable', 'string', 'max:1000'],
            'details_json.*.en'  => ['nullable', 'string', 'max:1000'],
            'attachment'         => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'is_pinned'          => ['nullable', 'boolean'],
            'is_urgent'          => ['nullable', 'boolean'],
            'status'             => ['required', Rule::in(WebNotice::STATUSES)],
        ]);

        // Normalize bullet details from either `details_json` (API/test style) or parallel `details_bn[]`/`details_en[]` inputs
        $details = [];
        if (is_array($request->input('details_json'))) {
            foreach ($request->input('details_json') as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $bn = trim((string) ($row['bn'] ?? ''));
                $en = trim((string) ($row['en'] ?? ''));
                if ($bn !== '' || $en !== '') {
                    $details[] = ['bn' => $bn, 'en' => $en];
                }
            }
        } else {
            $bnList = (array) $request->input('details_bn', []);
            $enList = (array) $request->input('details_en', []);
            $max = max(count($bnList), count($enList));
            for ($i = 0; $i < $max; $i++) {
                $bn = trim((string) ($bnList[$i] ?? ''));
                $en = trim((string) ($enList[$i] ?? ''));
                if ($bn !== '' || $en !== '') {
                    $details[] = ['bn' => $bn, 'en' => $en];
                }
            }
        }

        $validated['details_json'] = $details;
        $validated['is_pinned'] = $request->boolean('is_pinned');
        $validated['is_urgent'] = $request->boolean('is_urgent');

        return $validated;
    }

    /**
     * @return array{path: string, media_key: string, original_name: string, size_bytes: int, mime_type: string}|null
     */
    private function handleOptionalAttachment(Request $request): ?array
    {
        if (!$request->hasFile('attachment')) {
            return null;
        }

        try {
            return $this->mediaService->store($request->file('attachment'), WebsiteMediaService::BUCKET_NOTICES);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'attachment' => $e->getMessage(),
            ]);
        }
    }
}
