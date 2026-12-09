<?php

namespace App\Models;

use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id', 'name', 'start_time', 'end_time', 'crosses_midnight',
        'break_minutes', 'late_tolerance_minutes', 'early_leave_tolerance_minutes',
        'overtime_tolerance_minutes', 'color', 'is_active',
    ];

    protected $casts = [
        'crosses_midnight' => 'boolean',
        'is_active' => 'boolean',
        'break_minutes' => 'integer',
        'late_tolerance_minutes' => 'integer',
        'early_leave_tolerance_minutes' => 'integer',
        'overtime_tolerance_minutes' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function startAt(string $workDate): CarbonImmutable
    {
        return CompanyTime::at($workDate, substr((string) $this->start_time, 0, 8));
    }

    public function endAt(string $workDate): CarbonImmutable
    {
        $end = CompanyTime::at($workDate, substr((string) $this->end_time, 0, 8));

        if ($this->crosses_midnight && $end->lessThanOrEqualTo($this->startAt($workDate))) {
            $end = $end->addDay();
        }

        return $end;
    }

    public function durationMinutes(): int
    {
        $minutes = (int) $this->startAt('2000-01-01')->diffInMinutes($this->endAt('2000-01-01'), false);

        return $minutes > 0 ? $minutes : $minutes + 1440;
    }

    public static function detectCrossesMidnight(string $start, string $end): bool
    {
        return strtotime($end) <= strtotime($start);
    }
}
