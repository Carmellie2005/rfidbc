<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncidentReportImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'incident_report_id',
        'incident_evidence_id',
        'image_path',
        'original_name',
        'mime_type',
        'image_data',
        'source',
        'sort_order',
        'latitude',
        'longitude',
        'captured_at',
    ];

    protected $casts = [
        'captured_at' => 'datetime',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    public function incidentReport(): BelongsTo
    {
        return $this->belongsTo(IncidentReport::class);
    }

    public function incidentEvidence(): BelongsTo
    {
        return $this->belongsTo(IncidentEvidence::class);
    }
}
