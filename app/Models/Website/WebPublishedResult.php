<?php

namespace App\Models\Website;

use App\Models\Classes;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolated Student Portal exam result publication registry keyed by `(exam_id, class_id)`.
 *
 * Intentionally does NOT attach `LogsUserActivity` because every publish/unpublish/bulk-publish
 * mutation records an explicit, richer `ActivityLogger::logAction()` entry under `module = 'Website'`.
 */
class WebPublishedResult extends Model
{
    protected $table = 'web_published_results';

    /** @var list<string> */
    protected $fillable = [
        'exam_id',
        'class_id',
        'is_published',
        'published_at',
        'published_by',
        'unpublished_at',
        'unpublished_by',
        'publish_note',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'exam_id'        => 'integer',
        'class_id'       => 'integer',
        'is_published'   => 'boolean',
        'published_at'   => 'datetime',
        'published_by'   => 'integer',
        'unpublished_at' => 'datetime',
        'unpublished_by' => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function unpublisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unpublished_by');
    }

    public function activityModule(): string
    {
        return 'Website';
    }

    public function activityLabel(): string
    {
        $examName = $this->relationLoaded('exam') && $this->exam
            ? trim((string) $this->exam->name)
            : "Exam #{$this->exam_id}";

        $className = $this->relationLoaded('schoolClass') && $this->schoolClass
            ? trim((string) $this->schoolClass->class_name)
            : "Class #{$this->class_id}";

        return "Portal Result ({$examName} — {$className})";
    }
}
