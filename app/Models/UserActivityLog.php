<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class UserActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'user_activity_logs';

    protected $fillable = [
        'actor_user_id',
        'actor_name_snapshot',
        'actor_email_snapshot',
        'actor_role_snapshot',
        'impersonator_user_id',
        'event_type',
        'module',
        'subject_type',
        'subject_id',
        'subject_label',
        'description',
        'old_values',
        'new_values',
        'changed_fields',
        'ip_address',
        'user_agent',
        'request_method',
        'request_url',
        'created_at',
    ];

    protected $casts = [
        'actor_user_id'        => 'integer',
        'impersonator_user_id' => 'integer',
        'subject_id'           => 'integer',
        'old_values'           => 'array',
        'new_values'           => 'array',
        'changed_fields'       => 'array',
        'created_at'           => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('User activity logs are immutable.');
        });

        static::deleting(static function (): void {
            throw new LogicException('User activity logs are immutable.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_user_id');
    }
}
