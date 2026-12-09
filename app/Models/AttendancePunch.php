<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\PunchType;
use App\Enums\TrustLevel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'attendance_day_id', 'schedule_id', 'device_id', 'type',
        'punched_at', 'work_date', 'latitude', 'longitude', 'accuracy_m', 'distance_m',
        'selfie_path', 'selfie_hash', 'qr_token_hash', 'clock_skew_seconds',
        'signature_valid', 'signature', 'risk_flags', 'trust_level', 'status',
        'rejection_code', 'idempotency_key', 'payload_hash', 'source', 'ip_address', 'user_agent',
    ];

    protected $casts = [
        'punched_at' => UtcDateTime::class,
        'work_date' => 'date',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'accuracy_m' => 'integer',
        'distance_m' => 'integer',
        'clock_skew_seconds' => 'integer',
        'signature_valid' => 'boolean',
        'risk_flags' => 'array',
        'type' => PunchType::class,
        'trust_level' => TrustLevel::class,
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendanceDay(): BelongsTo
    {
        return $this->belongsTo(AttendanceDay::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
