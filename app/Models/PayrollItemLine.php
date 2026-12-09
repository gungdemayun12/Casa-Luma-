<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItemLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_item_id', 'type', 'category', 'label', 'quantity', 'rate',
        'amount', 'origin', 'is_manual', 'note',
    ];

    protected $casts = [
        'quantity' => 'float',
        'rate' => 'integer',
        'amount' => 'integer',
        'is_manual' => 'boolean',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class, 'payroll_item_id');
    }
}
