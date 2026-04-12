<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnomalyAlert extends Model
{
    protected $fillable = [
        'user_id', 'type', 'severity', 'data', 'description', 'resolved', 'resolved_at',
    ];

    protected $casts = [
        'data' => 'array',
        'resolved' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}