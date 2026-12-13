<?php

namespace App\Http\Resources\Website;

use App\Models\Website\WebNotice;
use App\Services\Website\BilingualDateFormatter;
use App\Services\Website\WebsiteMediaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebNotice */
class WebNoticeResource extends JsonResource
{
    /**
     * Serialize strictly to Next.js `NoticeItem` bilingual contract.
     * NEVER emits ERP URLs, `config('app.url')`, or `/admin` routes.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WebsiteMediaService $media */
        $media = app(WebsiteMediaService::class);

        $details = collect($this->details_json ?? [])
            ->filter(static fn ($row): bool => is_array($row) && (trim((string) ($row['bn'] ?? '')) !== '' || trim((string) ($row['en'] ?? '')) !== ''))
            ->map(static fn (array $row): array => [
                'bn' => trim((string) ($row['bn'] ?? '')),
                'en' => trim((string) ($row['en'] ?? '')),
            ])
            ->values()
            ->all();

        $noticeDate = $this->notice_date ?? now();

        return [
            'id'     => (int) $this->id,
            'memoNo' => (string) $this->memo_no,
            'title'  => [
                'bn' => (string) $this->title_bn,
                'en' => (string) $this->title_en,
            ],
            'category' => (string) $this->category,
            'catLabel' => $this->categoryLabel(),
            'date'     => BilingualDateFormatter::formatFullDate($noticeDate),
            'isoDate'  => $noticeDate->format('Y-m-d'),
            'issuedBy' => [
                'bn' => (string) $this->issued_by_bn,
                'en' => (string) $this->issued_by_en,
            ],
            'targetAudience' => [
                'bn' => (string) $this->target_audience_bn,
                'en' => (string) $this->target_audience_en,
            ],
            'summary' => [
                'bn' => (string) $this->summary_bn,
                'en' => (string) $this->summary_en,
            ],
            'details'        => $details,
            'isPinned'       => (bool) $this->is_pinned,
            'isUrgent'       => (bool) $this->is_urgent,
            'fileSize'       => $this->formattedFileSize(),
            'attachmentName' => $this->attachment_name,
            'mediaKey'       => $media->toMediaKey($this->attachment_path),
        ];
    }
}
