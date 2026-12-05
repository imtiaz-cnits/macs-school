<?php

namespace App\Models;

use App\Services\AccessControlService;
use App\Traits\LogsUserActivity;
use HasinHayder\Tyro\Models\Privilege;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPrivilegeOverride extends Model
{
    use LogsUserActivity;

    public const EFFECT_ALLOW = 'allow';
    public const EFFECT_DENY = 'deny';

    protected $table = 'user_privilege_overrides';

    protected $fillable = [
        'user_id',
        'privilege_id',
        'effect',
        'granted_by',
    ];

    protected $casts = [
        'user_id'      => 'integer',
        'privilege_id' => 'integer',
        'granted_by'   => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $override): void {
            app(AccessControlService::class)->forgetUserCache((int) $override->user_id);
        });

        static::deleted(function (self $override): void {
            app(AccessControlService::class)->forgetUserCache((int) $override->user_id);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function privilege(): BelongsTo
    {
        return $this->belongsTo(Privilege::class, 'privilege_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function scopeAllows(Builder $query): Builder
    {
        return $query->where('effect', self::EFFECT_ALLOW);
    }

    public function scopeDenies(Builder $query): Builder
    {
        return $query->where('effect', self::EFFECT_DENY);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
