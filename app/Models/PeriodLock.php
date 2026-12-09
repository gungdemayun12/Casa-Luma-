<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodLock extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id', 'period', 'status', 'locked_by', 'locked_at',
        'unlocked_by', 'unlocked_at', 'unlock_reason',
    ];

    protected $casts = [
        'locked_at' => 'datetime',
        'unlocked_at' => 'datetime',
    ];

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function unlockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlocked_by');
    }

    public static function isLocked(string $period): bool
    {
        return static::query()->where('period', $period)->where('status', 'locked')->exists();
    }

    public static function isDateLocked(string $date): bool
    {
        return self::isLocked(CarbonImmutable::parse($date)->format('Y-m'));
    }

    /**
     * Return the first locked month inside a date range, checking every month
     * between the boundaries so bulk operations cannot skip interior locks.
     */
    public static function lockedMonthInRange(string $startDate, string $endDate): ?string
    {
        $cursor = CarbonImmutable::parse($startDate)->startOfMonth();
        $end = CarbonImmutable::parse($endDate)->endOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $period = $cursor->format('Y-m');
            if (self::isLocked($period)) {
                return $period;
            }
            $cursor = $cursor->addMonthNoOverflow();
        }

        return null;
    }
}
