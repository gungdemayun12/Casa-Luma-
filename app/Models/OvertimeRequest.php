<?php

namespace App\Models;

use App\Enums\DayType;
use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'work_date', 'planned_minutes', 'approved_minutes', 'day_type',
        'reason', 'status', 'approved_by', 'approved_at', 'rejection_note',
    ];

    protected $casts = [
        'work_date' => 'date',
        'planned_minutes' => 'integer',
        'approved_minutes' => 'integer',
        'day_type' => DayType::class,
        'status' => RequestStatus::class,
        'approved_at' => 'datetime',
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
