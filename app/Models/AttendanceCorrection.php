<?php

namespace App\Models;

use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrection extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'work_date', 'type', 'requested_in_at', 'requested_out_at',
        'reason', 'attachment_path', 'status', 'approved_by', 'approved_at',
        'rejection_note', 'original_snapshot', 'adjusted_snapshot',
    ];

    protected $casts = [
        'work_date' => 'date',
        'requested_in_at' => 'datetime',
        'requested_out_at' => 'datetime',
        'approved_at' => 'datetime',
        'status' => CorrectionStatus::class,
        'type' => CorrectionType::class,
        'original_snapshot' => 'array',
        'adjusted_snapshot' => 'array',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
