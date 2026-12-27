<?php

namespace App\Models;

use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Teacher extends Model
{
    use HasFactory, LogsUserActivity;
    
    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(static function (self $teacher): void {
            $ownName = trim((string) ($teacher->attributes['name'] ?? ''));
            if ($ownName === '' && !empty($teacher->user_id)) {
                $user = $teacher->relationLoaded('user') && $teacher->user
                    ? $teacher->user
                    : User::query()->find($teacher->user_id, ['id', 'name', 'email']);

                if ($user) {
                    $teacher->attributes['name'] = trim((string) $user->name);
                    if (trim((string) ($teacher->attributes['email'] ?? '')) === '' && !empty($user->email)) {
                        $teacher->attributes['email'] = trim((string) $user->email);
                    }
                }
            }
        });
    }

    /**
     * Unconditionally exclude any teacher record linked to a Super Admin account
     * (either holding the `super-admin` role or matching the protected Super Admin email).
     * Historical rows remain intact in the database so attendance/audit FKs stay safe.
     */
    public function scopeExcludeSuperAdmin(Builder $query): Builder
    {
        $protectedEmail = strtolower(trim((string) config('rbac.protected_super_admin_email', '')));

        return $query->where(static function (Builder $outer) use ($protectedEmail): void {
            $outer->whereNull('user_id')
                ->orWhereHas('user', static function (Builder $userQuery) use ($protectedEmail): void {
                    $userQuery->whereDoesntHave('roles', static function (Builder $roleQuery): void {
                        $roleQuery->where('slug', 'super-admin');
                    });

                    if ($protectedEmail !== '') {
                        $userQuery->where(static function (Builder $emailQuery) use ($protectedEmail): void {
                            $emailQuery->whereNull('email')
                                ->orWhereRaw('LOWER(email) != ?', [$protectedEmail]);
                        });
                    }
                });
        });
    }

    // যে ইউজার অ্যাকাউন্ট দিয়ে শিক্ষক লগইন করবেন
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // যে অ্যাডমিন এই শিক্ষককে সিস্টেমে অ্যাড করেছেন
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // শিক্ষকের নির্ধারিত শিফট
    public function shift()
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /**
     * Authoritative display name usable even when `user_id` is NULL.
     */
    public function getDisplayNameAttribute(): string
    {
        $ownName = trim((string) ($this->attributes['name'] ?? ''));
        if ($ownName !== '') {
            return $ownName;
        }

        if ($this->relationLoaded('user') && $this->user) {
            $userName = trim((string) ($this->user->name ?? ''));
            if ($userName !== '') {
                return $userName;
            }
        }

        return 'Staff #' . $this->id;
    }

    /**
     * Whether this profile has a linked dashboard login user account.
     */
    public function hasLoginAccount(): bool
    {
        return !empty($this->user_id);
    }
}