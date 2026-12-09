<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Equipment extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'category',
        'total_quantity',
        'is_active',
        'is_requestable',
    ];

    protected $casts = [
        'total_quantity' => 'integer',
        'is_active' => 'boolean',
        'is_requestable' => 'boolean',
    ];
}
  