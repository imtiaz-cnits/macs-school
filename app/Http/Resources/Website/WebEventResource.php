<?php

namespace App\Http\Resources\Website;

use App\Models\Website\WebEvent;
use App\Services\Website\BilingualDateFormatter;
use App\Services\Website\WebsiteMediaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebEvent */
class WebEventResource extends JsonResource
{
    /**
     * Serialize strictly to Next.js `NewsEventItem` bilingual contract.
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

        return [
            'id'        => (int) $this->id,
            'slug'      => (string) $this->slug,
            'eventDate' => $eventDate->format('Y-m-d'),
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
            'modalTitle' => [
                'bn' => $modalTitleBn !== '' ? $modalTitleBn : (string) $this->title_bn,
                'en' => $modalTitleEn !== '' ? $modalTitleEn : (string) $this->title_en,
            ],
            'modalBody' => [
                'bn' => (string) $this->modal_body_bn,
                'en' => (string) $this->modal_body_en,
            ],
            'mediaKey' => $media->toMediaKey($this->banner_path),
        ];
    }
}
