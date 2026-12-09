<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'date', 'name', 'is_national'];

    protected $casts = ['date' => 'date', 'is_national' => 'boolean'];
}
