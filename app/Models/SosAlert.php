<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SosAlert extends Model
{
    public const CATEGORIES = [
        'Personal danger', 'Medical emergency', 'Fire', 'Suspicious activity', 'Theft', 'Other',
    ];

    protected $fillable = ['guard_id', 'guard_name', 'employee_no', 'request_id'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'location_received_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function status(): string
    {
        return $this->resolved_at ? 'resolved' : ($this->acknowledged_at ? 'acknowledged' : 'pending');
    }
}
