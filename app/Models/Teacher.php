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
}