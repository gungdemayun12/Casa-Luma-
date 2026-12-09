<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalary extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'base_salary', 'fixed_allowance', 'effective_from', 'created_by', 'note',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'base_salary' => 'integer',
        'fixed_allowance' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
