<?php

namespace App\Models;

use App\Support\AdminMenuAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_USER = 'user';

    public const ROLE_VENDOR = 'vendor';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_SEO = 'seo';

    public const ROLE_STAFF = 'staff';

    public const ACCOUNT_INACTIVE = 'inactive';

    public const ACCOUNT_ACTIVE = 'active';

    protected $fillable = [
        'name', 'email', 'password', 'role', 'admin_permissions', 'phone', 'phone_verified_at',
        'otp_code', 'otp_expires_at', 'wallet_balance', 'dark_mode',
        'google_id', 'facebook_id', 'avatar',
        'verification_code', 'verification_expires_at', 'account_status',
    ];

    protected $hidden = [
        'password', 'remember_token', 'otp_code', 'verification_code',
    ];

    protected $casts = [
        'admin_permissions' => 'array',
        'email_verified_at' => 'datetime',
        'verification_expires_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'otp_expires_at' => 'datetime',
        'wallet_balance' => 'decimal:2',
        'dark_mode' => 'boolean',
    ];

    public function vendor(): HasOne
    {
        return $this->hasOne(Vendor::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnModel::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isSeo(): bool
    {
        return $this->role === self::ROLE_SEO;
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    public function isInternalUser(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SEO, self::ROLE_STAFF], true);
    }

    /**
     * Resolved list of admin menu/page keys this user can access.
     *
     * @return list<string>
     */
    public function effectiveAdminPermissions(): array
    {
        if (! $this->isInternalUser()) {
            return [];
        }

        if ($this->admin_permissions === null) {
            return AdminMenuAccess::defaultsForRole((string) $this->role);
        }

        return AdminMenuAccess::sanitize($this->admin_permissions);
    }

    public function hasFullAdminAccess(): bool
    {
        if (! $this->isInternalUser()) {
            return false;
        }

        return count($this->effectiveAdminPermissions()) >= count(AdminMenuAccess::allKeys());
    }

    public function canAccessAdminModule(string $module): bool
    {
        if (! $this->canAccessAdmin()) {
            return false;
        }

        return in_array($module, $this->effectiveAdminPermissions(), true);
    }

    /**
     * @param  list<string>  $modules
     */
    public function canAccessAnyAdminModule(array $modules): bool
    {
        if (! $this->canAccessAdmin()) {
            return false;
        }

        $allowed = $this->effectiveAdminPermissions();
        foreach ($modules as $module) {
            if (in_array($module, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    public function canAccessAdmin(): bool
    {
        if (! $this->isInternalUser()) {
            return false;
        }

        if ($this->account_status === self::ACCOUNT_INACTIVE) {
            return false;
        }

        return $this->effectiveAdminPermissions() !== [];
    }

    public function adminRoleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN => __('Administrator'),
            self::ROLE_SEO => __('SEO Executive'),
            self::ROLE_STAFF => __('Internal User'),
            self::ROLE_VENDOR => __('Vendor'),
            default => __('Customer'),
        };
    }

    public function adminHomeRoute(): string
    {
        return AdminMenuAccess::defaultHomeRoute($this);
    }

    public function adminHomeUrl(): string
    {
        return route($this->adminHomeRoute());
    }

    public function isVendor(): bool
    {
        return $this->role === self::ROLE_VENDOR;
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null
            && $this->account_status === self::ACCOUNT_ACTIVE;
    }

    public function markEmailAsVerified(): void
    {
        $this->forceFill([
            'email_verified_at' => $this->freshTimestamp(),
            'account_status' => self::ACCOUNT_ACTIVE,
            'verification_code' => null,
            'verification_expires_at' => null,
        ])->save();
    }

    public function clearEmailVerificationCode(): void
    {
        $this->forceFill([
            'verification_code' => null,
            'verification_expires_at' => null,
        ])->save();
    }

    /** Signed up via Google — no email OTP required. */
    public function registeredViaGoogle(): bool
    {
        return ! empty($this->google_id);
    }

    public function isAccountActive(): bool
    {
        return $this->account_status === self::ACCOUNT_ACTIVE;
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar) {
            return null;
        }
        if (Str::startsWith($this->avatar, ['http://', 'https://'])) {
            return $this->avatar;
        }

        return asset('storage/'.$this->avatar);
    }
}
