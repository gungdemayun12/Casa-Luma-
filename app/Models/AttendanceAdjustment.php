<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceAdjustment extends Model
{
    protected $fillable = [
        'attendance_day_id', 'correction_id', 'field', 'before_value', 'after_value', 'note',
    ];

    public function attendanceDay(): BelongsTo
    {
        return $this->belongsTo(AttendanceDay::class);
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(AttendanceCorrection::class);
    }
}
