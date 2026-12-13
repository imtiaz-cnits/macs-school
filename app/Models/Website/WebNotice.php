<?php

namespace App\Models\Website;

use App\Models\User;
use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebNotice extends Model
{
    use LogsUserActivity;

    public const CATEGORY_IMPORTANT = 'important';
    public const CATEGORY_HOLIDAY   = 'holiday';
    public const CATEGORY_EXAM      = 'exam';
    public const CATEGORY_OTHERS    = 'others';

    /** @var list<string> */
    public const CATEGORIES = [
        self::CATEGORY_IMPORTANT,
        self::CATEGORY_HOLIDAY,
        self::CATEGORY_EXAM,
        self::CATEGORY_OTHERS,
    ];

    /** @var array<string, array{bn: string, en: string}> */
    public const CATEGORY_LABELS = [
        self::CATEGORY_IMPORTANT => ['bn' => 'জরুরি', 'en' => 'Important'],
        self::CATEGORY_HOLIDAY   => ['bn' => 'ছুটি', 'en' => 'Holiday'],
        self::CATEGORY_EXAM      => ['bn' => 'পরীক্ষা', 'en' => 'Exam'],
        self::CATEGORY_OTHERS    => ['bn' => 'অন্যান্য', 'en' => 'Others'],
    ];

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    protected $table = 'web_notices';

    /** @var list<string> */
    protected $fillable = [
        'memo_no',
        'title_bn',
        'title_en',
        'category',
        'notice_date',
        'issued_by_bn',
        'issued_by_en',
        'target_audience_bn',
        'target_audience_en',
        'summary_bn',
        'summary_en',
        'details_json',
        'attachment_path',
        'attachment_name',
        'attachment_size_bytes',
        'is_pinned',
        'is_urgent',
        'status',
        'published_at',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'notice_date'           => 'date',
        'details_json'          => 'array',
        'attachment_size_bytes' => 'integer',
        'is_pinned'             => 'boolean',
        'is_urgent'             => 'boolean',
        'published_at'          => 'datetime',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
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
        return trim($this->memo_no . ' — ' . $this->title_en);
    }

    /**
     * @return array{bn: string, en: string}
     */
    public function categoryLabel(): array
    {
        return self::CATEGORY_LABELS[$this->category] ?? self::CATEGORY_LABELS[self::CATEGORY_OTHERS];
    }

    public function formattedFileSize(): ?string
    {
        $bytes = $this->attachment_size_bytes;
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }

        if ($bytes >= 1024) {
            return (int) round($bytes / 1024) . ' KB';
        }

        return $bytes . ' B';
    }
}
