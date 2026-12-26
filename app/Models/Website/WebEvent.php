<?php

namespace App\Models\Website;

use App\Models\User;
use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebEvent extends Model
{
    use LogsUserActivity;

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    /** @var list<string> */
    public const TAG_TONES = ['emerald', 'amber', 'blue', 'rose'];

    /** @var list<string> */
    public const DATE_BOX_TONES = ['emerald', 'amber', 'blue', 'slate', 'rose'];

    protected $table = 'web_events';

    /** @var list<string> */
    protected $fillable = [
        'slug',
        'event_date',
        'event_time',
        'tag_bn',
        'tag_en',
        'tag_tone',
        'date_box_tone',
        'title_bn',
        'title_en',
        'subtitle_bn',
        'subtitle_en',
        'location_bn',
        'location_en',
        'modal_title_bn',
        'modal_title_en',
        'modal_body_bn',
        'modal_body_en',
        'banner_path',
        'show_in_gallery',
        'status',
        'published_at',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'event_date'      => 'date',
        'published_at'    => 'datetime',
        'show_in_gallery' => 'boolean',
        'sort_order'      => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function media(): HasMany
    {
        return $this->hasMany(WebEventMedia::class, 'web_event_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function activityModule(): string
    {
        return 'Website';
    }

    public function activityLabel(): string
    {
        return trim($this->title_en . ' (' . $this->slug . ')');
    }
}
