<?php

namespace App\Models;

use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentCustomFee extends Model
{
    use HasFactory, LogsUserActivity;

    protected $fillable = [
        'student_id',
        'fee_category_id',
        'session_year_id',
        'amount',
    ];

    protected $casts = [
        'session_year_id' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FeeCategory::class, 'fee_category_id');
    }

    public function sessionYear(): BelongsTo
    {
        return $this->belongsTo(SessionYear::class, 'session_year_id');
    }

    public function scopeForSession(Builder $query, int $sessionYearId): Builder
    {
        return $query->where('session_year_id', $sessionYearId);
    }
}
