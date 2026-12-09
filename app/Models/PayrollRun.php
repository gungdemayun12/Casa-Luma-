<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id', 'period', 'status', 'created_by', 'approved_by', 'approved_at',
        'total_gross', 'total_deductions', 'total_net', 'revision', 'parent_id', 'cancel_reason',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'total_gross' => 'integer',
        'total_deductions' => 'integer',
        'total_net' => 'integer',
        'revision' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }
}
