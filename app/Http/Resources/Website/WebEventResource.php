<?php

namespace App\Http\Resources\Website;

use App\Models\Website\WebEvent;
use App\Models\Website\WebEventMedia;
use App\Services\Website\BilingualDateFormatter;
use App\Services\Website\WebsiteMediaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebEvent */
class WebEventResource extends JsonResource
{
    /**
     * Serialize strictly to Next.js `NewsEventItem` + Gallery bilingual contract.
     * NEVER emits ERP URLs, `config('app.url')`, or `/admin` routes.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WebsiteMediaService $media */
        $media = app(WebsiteMediaService::class);

        $eventDate = $this->event_date ?? now();

        $modalTitleBn = trim((string) ($this->modal_title_bn ?? ''));
        $modalTitleEn = trim((string) ($this->modal_title_en ?? ''));

        $locationBn = trim((string) ($this->location_bn ?? ''));
        $locationEn = trim((string) ($this->location_en ?? ''));
        $location = ($locationBn !== '' || $locationEn !== '')
            ? [
                'bn' => $locationBn !== '' ? $locationBn : $locationEn,
                'en' => $locationEn !== '' ? $locationEn : $locationBn,
            ]
            : null;

        $eventTime = BilingualDateFormatter::formatTime($this->event_time);
        $formattedDate = BilingualDateFormatter::formatFullDate($eventDate);

        $mediaItems = $this->relationLoaded('media')
            ? $this->media
            : collect();

        $gallerySlides = $mediaItems
            ->map(function (WebEventMedia $item) use ($media, $eventDate, $eventTime, $location): ?array {
                $isVideo = $item->isVideo();
                $mediaKey = $isVideo
                    ? $media->toMediaKey($item->thumbnail_path)
                    : $media->toMediaKey($item->file_path);
                $videoMediaKey = $isVideo ? $media->toMediaKey($item->file_path) : null;
                $videoUrl = $isVideo ? self::sanitizeExternalHttpsUrl($item->video_url) : null;

                if (!$isVideo && $mediaKey === null) {
                    return null;
                }
                if ($isVideo && $videoMediaKey === null && $videoUrl === null && $mediaKey === null) {
                    return null;
                }

                $slideTitleBn = trim((string) ($item->title_bn ?? ''));
                $slideTitleEn = trim((string) ($item->title_en ?? ''));
                $slideDescBn = trim((string) ($item->description_bn ?? ''));
                $slideDescEn = trim((string) ($item->description_en ?? ''));
                $slideTagBn = trim((string) ($item->event_tag_bn ?? ''));
                $slideTagEn = trim((string) ($item->event_tag_en ?? ''));

                return [
                    'id'    => $this->slug . '-slide-' . $item->id,
                    'type'  => $isVideo ? WebEventMedia::TYPE_VIDEO : WebEventMedia::TYPE_PHOTO,
                    'title' => [
                        'bn' => $slideTitleBn !== '' ? $slideTitleBn : (string) $this->title_bn,
                        'en' => $slideTitleEn !== '' ? $slideTitleEn : (string) $this->title_en,
                    ],
                    'description' => [
                        'bn' => $slideDescBn !== '' ? $slideDescBn : (string) $this->modal_body_bn,
                        'en' => $slideDescEn !== '' ? $slideDescEn : (string) $this->modal_body_en,
                    ],
                    'eventTag' => [
                        'bn' => $slideTagBn !== '' ? $slideTagBn : (string) $this->tag_bn,
                        'en' => $slideTagEn !== '' ? $slideTagEn : (string) $this->tag_en,
                    ],
                    'date'          => BilingualDateFormatter::formatFullDate($item->slide_date ?? $eventDate),
                    'time'          => BilingualDateFormatter::formatTime($item->slide_time) ?? $eventTime,
                    'location'      => $location,
                    'duration'      => $isVideo ? BilingualDateFormatter::formatDuration($item->duration) : null,
                    'mediaKey'      => $mediaKey,
                    'videoMediaKey' => $videoMediaKey,
                    'videoUrl'      => $videoUrl,
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'id'        => (int) $this->id,
            'slug'      => (string) $this->slug,
            'eventDate' => $eventDate->format('Y-m-d'),
            'date'      => $formattedDate,
            'eventTime' => $eventTime,
            'day'       => BilingualDateFormatter::formatDay($eventDate),
            'monthYear' => BilingualDateFormatter::formatMonthYear($eventDate),
            'tag'       => [
                'bn' => (string) $this->tag_bn,
                'en' => (string) $this->tag_en,
            ],
            'tagTone'     => (string) $this->tag_tone,
            'dateBoxTone' => (string) $this->date_box_tone,
            'title'       => [
                'bn' => (string) $this->title_bn,
                'en' => (string) $this->title_en,
            ],
            'subtitle' => [
                'bn' => (string) $this->subtitle_bn,
                'en' => (string) $this->subtitle_en,
            ],
            'location'   => $location,
            'modalTitle' => [
                'bn' => $modalTitleBn !== '' ? $modalTitleBn : (string) $this->title_bn,
                'en' => $modalTitleEn !== '' ? $modalTitleEn : (string) $this->title_en,
            ],
            'modalBody' => [
                'bn' => (string) $this->modal_body_bn,
                'en' => (string) $this->modal_body_en,
            ],
            'mediaKey'      => $media->toMediaKey($this->banner_path),
            'showInGallery' => (bool) ($this->show_in_gallery ?? true),
            'gallerySlides' => $gallerySlides,
        ];
    }

    private static function sanitizeExternalHttpsUrl(?string $url): ?string
    {
        $trimmed = trim((string) ($url ?? ''));
        if ($trimmed === '') {
            return null;
        }

        if (!preg_match('/^https:\/\//i', $trimmed)) {
            return null;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : null;
    }
}
