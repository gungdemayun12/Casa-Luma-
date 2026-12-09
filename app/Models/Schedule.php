<?php

namespace App\Models;

use App\Support\Access\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id', 'employee_id', 'shift_id', 'work_location_id',
        'work_date', 'status', 'published_at', 'published_by',
    ];

    protected $casts = [
        'work_date' => 'date',
        'published_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function scopeVisibleEmployee(Builder $query, User $user): Builder
    {
        return DataScope::apply($query, $user, 'employee_id');
    }
}
