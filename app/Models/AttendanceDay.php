<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\AttendanceStatus;
use App\Enums\TrustLevel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceDay extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'schedule_id', 'work_date', 'status', 'first_in_at',
        'last_out_at', 'late_minutes', 'early_leave_minutes', 'worked_minutes',
        'overtime_minutes', 'break_minutes', 'trust_level', 'flags', 'calculated_at',
        'reviewed_at', 'reviewed_by', 'review_note',
    ];

    protected $casts = [
        'work_date' => 'date',
        'first_in_at' => UtcDateTime::class,
        'last_out_at' => UtcDateTime::class,
        'calculated_at' => UtcDateTime::class,
        'reviewed_at' => 'datetime',
        'status' => AttendanceStatus::class,
        'trust_level' => TrustLevel::class,
        'flags' => 'array',
        'late_minutes' => 'integer',
        'early_leave_minutes' => 'integer',
        'worked_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'break_minutes' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(AttendanceAdjustment::class);
    }

    public function hasFlag(string $flag): bool
    {
        return in_array($flag, $this->flags ?? [], true);
    }

    public function isException(): bool
    {
        return $this->trust_level !== TrustLevel::Verified
            || $this->hasFlag('missing_out')
            || $this->hasFlag('off_schedule')
            || $this->hasFlag('outside_geofence')
            || $this->hasFlag('unregistered_device');
    }
}
