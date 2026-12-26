<?php

namespace App\Models\Website;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebEventMedia extends Model
{
    public const TYPE_PHOTO = 'photo';
    public const TYPE_VIDEO = 'video';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_PHOTO,
        self::TYPE_VIDEO,
    ];

    protected $table = 'web_event_media';

    /** @var list<string> */
    protected $fillable = [
        'web_event_id',
        'media_type',
        'file_path',
        'thumbnail_path',
        'video_url',
        'title_bn',
        'title_en',
        'description_bn',
        'description_en',
        'event_tag_bn',
        'event_tag_en',
        'slide_date',
        'slide_time',
        'duration',
        'sort_order',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'web_event_id' => 'integer',
        'slide_date'   => 'date',
        'sort_order'   => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(WebEvent::class, 'web_event_id');
    }

    public function isVideo(): bool
    {
        return $this->media_type === self::TYPE_VIDEO;
    }
}
