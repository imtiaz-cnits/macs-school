<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\AccessControlService;
use App\Traits\LogsUserActivity;
use HasinHayder\Tyro\Concerns\HasTyroRoles;
use HasinHayder\Tyro\Models\Role;
use HasinHayder\Tyro\Support\TyroCache;
use HasinHayder\TyroDashboard\Traits\HasProfilePhoto;
use HasinHayder\TyroLogin\Traits\HasTwoFactorAuth;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasTwoFactorAuth, HasProfilePhoto;
    use HasTyroRoles {
        removeRole as protected tyroRemoveRole;
        suspend as protected tyroSuspend;
    }


    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, LogsUserActivity, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // ইউজারের শিক্ষক প্রোফাইল পাওয়ার জন্য
    public function teacherProfile()
    {
        return $this->hasOne(Teacher::class, 'user_id');
    }

    /**
     * Get the URL to the user's profile photo.
     *
     * @return string
     */
    public function getProfilePhotoUrlAttribute()
    {
        if (isset($this->use_gravatar) && $this->use_gravatar && $this->email) {
            return $this->gravatar_url;
        }

        if ($this->profile_photo_path) {
            return str_starts_with($this->profile_photo_path, 'http')
                ? $this->profile_photo_path
                : '/storage/' . $this->profile_photo_path;
        }

        return $this->defaultProfilePhotoUrl();
    }

    /**
     * Multi-layer model-level protection guards for the default developer Super Admin.
     */
    protected static function booted(): void
    {
        static::deleting(function (self $user): void {
            if ($user->isProtectedSuperAdmin()) {
                throw new AuthorizationException('The protected Super Admin account cannot be deleted.');
            }
        });

        static::updating(function (self $user): void {
            if (!$user->isProtectedSuperAdmin()) {
                return;
            }

            if ($user->isDirty('suspended_at') && $user->suspended_at !== null) {
                throw new AuthorizationException('The protected Super Admin account cannot be suspended.');
            }

            if ($user->isDirty('email')) {
                $protectedEmail = strtolower(trim((string) config('rbac.protected_super_admin_email', 'imtiaz@macsschool.edu.bd')));
                $newEmail = strtolower(trim((string) ($user->email ?? '')));
                if ($newEmail !== $protectedEmail) {
                    throw new AuthorizationException('The protected Super Admin email address cannot be modified.');
                }
            }

            if ($user->isDirty('password') && Auth::check() && (int) Auth::id() !== (int) $user->getKey()) {
                throw new AuthorizationException('Another user cannot change the protected Super Admin password.');
            }
        });
    }

    /**
     * Whether this user is the protected developer Super Admin (`imtiaz@macsschool.edu.bd`).
     */
    public function isProtectedSuperAdmin(): bool
    {
        $protectedEmail = strtolower(trim((string) config('rbac.protected_super_admin_email', 'imtiaz@macsschool.edu.bd')));
        if ($protectedEmail === '') {
            return false;
        }

        $originalEmail = strtolower(trim((string) ($this->getOriginal('email') ?? '')));
        $currentEmail = strtolower(trim((string) ($this->email ?? '')));

        return $originalEmail === $protectedEmail || $currentEmail === $protectedEmail;
    }

    /**
     * Whether this user holds unrestricted Super Admin authority.
     */
    public function isSuperAdmin(): bool
    {
        if ($this->suspended_at !== null) {
            return false;
        }

        return $this->isProtectedSuperAdmin() || $this->hasRole('super-admin');
    }

    /**
     * Check granular RBAC permission via AccessControlService (role + per-user overrides).
     */
    public function hasAccess(string $permission): bool
    {
        return app(AccessControlService::class)->hasAccess($this, $permission);
    }

    /**
     * Check whether the user holds at least one of the specified granular permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function hasAnyAccess(array $permissions): bool
    {
        return app(AccessControlService::class)->hasAnyAccess($this, $permissions);
    }

    /**
     * Highest RBAC hierarchy level among this user's assigned roles.
     */
    public function maxRoleHierarchyLevel(): int
    {
        return app(AccessControlService::class)->maxRoleHierarchyLevel($this);
    }

    /**
     * Optional per-user manual permission overrides (allow / deny).
     */
    public function privilegeOverrides(): HasMany
    {
        return $this->hasMany(UserPrivilegeOverride::class, 'user_id');
    }

    /**
     * Override Tyro's suspend() to enforce protected Super Admin immunity.
     */
    public function suspend(?string $reason = null): int
    {
        if ($this->isProtectedSuperAdmin()) {
            throw new AuthorizationException('The protected Super Admin account cannot be suspended.');
        }

        $revoked = $this->tyroSuspend($reason);
        app(AccessControlService::class)->forgetUserCache($this);

        return $revoked;
    }

    /**
     * Override Tyro's removeRole() to block removing `super-admin` from the protected Super Admin.
     */
    public function removeRole(Role $role): void
    {
        if ($this->isProtectedSuperAdmin() && (string) $role->slug === 'super-admin') {
            throw new AuthorizationException('The super-admin role cannot be removed from the protected Super Admin account.');
        }

        $this->tyroRemoveRole($role);
        app(AccessControlService::class)->forgetUserCache($this);
    }

    /**
     * Safe role sync helper that enforces protected Super Admin role preservation and refreshes caches.
     *
     * @param  array<int, int|string|Role>  $roles
     */
    public function syncRoles(array $roles): void
    {
        $roleIds = [];
        foreach ($roles as $r) {
            if ($r instanceof Role) {
                $roleIds[] = (int) $r->getKey();
            } elseif (is_numeric($r)) {
                $roleIds[] = (int) $r;
            } elseif (is_string($r) && trim($r) !== '') {
                $found = Role::where('slug', trim($r))->first();
                if ($found) {
                    $roleIds[] = (int) $found->getKey();
                }
            }
        }
        $roleIds = array_values(array_unique(array_filter($roleIds)));

        if ($this->isProtectedSuperAdmin()) {
            $superRoleId = Role::where('slug', 'super-admin')->value('id');
            if ($superRoleId !== null && !in_array((int) $superRoleId, $roleIds, true)) {
                throw new AuthorizationException('The super-admin role cannot be removed from the protected Super Admin account.');
            }
        }

        $this->roles()->sync($roleIds);
        TyroCache::forgetUser($this->getKey());
        $this->flushTyroRuntimeCache();
        app(AccessControlService::class)->forgetUserCache($this);
    }
}
