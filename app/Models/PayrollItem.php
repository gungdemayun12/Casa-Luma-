<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_run_id', 'employee_id', 'attendance_snapshot', 'salary_snapshot',
        'gross', 'deductions', 'net',
    ];

    protected $casts = [
        'attendance_snapshot' => 'array',
        'salary_snapshot' => 'array',
        'gross' => 'integer',
        'deductions' => 'integer',
        'net' => 'integer',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollItemLine::class);
    }
}
