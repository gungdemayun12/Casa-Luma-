<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkLocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id', 'name', 'address', 'latitude', 'longitude',
        'radius_m', 'mode', 'wifi_ssid', 'wifi_bssid', 'is_active',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'radius_m' => 'integer',
        'is_active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(LocationProofToken::class);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null && $this->radius_m > 0;
    }

    public function requiresQr(): bool
    {
        return in_array($this->mode, ['gps_and_qr', 'gps_qr_and_wifi'], true);
    }

    public function requiresWifi(): bool
    {
        return $this->mode === 'gps_qr_and_wifi';
    }
}
