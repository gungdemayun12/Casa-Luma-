<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataConsent extends Model
{
    protected $fillable = ['employee_id', 'type', 'version', 'text', 'accepted_at', 'ip_address'];

    protected $casts = ['accepted_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
