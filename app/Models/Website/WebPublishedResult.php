<?php

namespace App\Models\Website;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolated exam result publication registry keyed by `(branch_id, exam_id, class_id)`
 * with explicit `result_mode` (`single` | `combined`).
 *
 * Intentionally does NOT attach `LogsUserActivity` because every publish/unpublish/bulk-publish
 * mutation records an explicit, richer `ActivityLogger::logAction()` entry under `module = 'Website'`.
 */
class WebPublishedResult extends Model
{
    public const MODE_SINGLE = 'single';
    public const MODE_COMBINED = 'combined';

    protected $table = 'web_published_results';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'exam_id',
        'class_id',
        'result_mode',
        'is_published',
        'published_at',
        'published_by',
        'unpublished_at',
        'unpublished_by',
        'publish_note',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'branch_id'      => 'integer',
        'exam_id'        => 'integer',
        'class_id'       => 'integer',
        'result_mode'    => 'string',
        'is_published'   => 'boolean',
        'published_at'   => 'datetime',
        'published_by'   => 'integer',
        'unpublished_at' => 'datetime',
        'unpublished_by' => 'integer',
    ];

    public static function defaultResultModeForExam(?string $examName): string
    {
        return preg_match('/\b(annual|final|3rd|third)\b/i', (string) ($examName ?? '')) === 1
            ? self::MODE_COMBINED
            : self::MODE_SINGLE;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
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
        $branchName = $this->relationLoaded('branch') && $this->branch
            ? trim((string) $this->branch->branch_name)
            : "Branch #{$this->branch_id}";

        $examName = $this->relationLoaded('exam') && $this->exam
            ? trim((string) $this->exam->name)
            : "Exam #{$this->exam_id}";

        $className = $this->relationLoaded('schoolClass') && $this->schoolClass
            ? trim((string) $this->schoolClass->class_name)
            : "Class #{$this->class_id}";

        return "Portal Result ({$branchName} · {$examName} — {$className})";
    }
}
