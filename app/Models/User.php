<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'company_id', 'name', 'email', 'password', 'is_active', 'is_super_admin',
        'mfa_secret', 'mfa_recovery_codes', 'mfa_confirmed_at', 'failed_login_attempts',
        'locked_until', 'last_login_at', 'last_session_hash', 'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
        'last_session_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'mfa_recovery_codes' => 'array',
            'mfa_confirmed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function setMfaSecretAttribute(?string $value): void
    {
        $this->attributes['mfa_secret'] = $value ? Crypt::encryptString($value) : null;
    }

    public function getMfaSecretAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function isPrivileged(): bool
    {
        return $this->hasAnyRole(['super_admin', 'hr_admin']) || $this->can('payroll.approve');
    }

    public function isAdminLike(): bool
    {
        return $this->hasAnyRole(['super_admin', 'hr_admin']);
    }

    public function needsMfa(): bool
    {
        return $this->isPrivileged() || $this->hasMfaEnabled();
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_secret !== null && $this->mfa_confirmed_at !== null;
    }

    public function primaryRole(): string
    {
        return $this->getRoleNames()->first() ?? 'employee';
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
