<?php

namespace App\Models;

use App\Support\PatrolChecklist;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class PatrolLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'guard_id',
        'checkpoint_id',
        'rfid_uid',
        'checkpoint_code',
        'rfid_status',
        'status',
        'area_selfie_path',
        'area_selfie_mime_type',
        'area_selfie_image_data',
        'area_selfie_captured_at',
        'area_selfie_latitude',
        'area_selfie_longitude',
        'area_selfie_accuracy',
        'scanned_at',
        'device_saved_at',
        'synced_at',
        'sync_digest',
        'notes',
    ];

    protected $casts = [
        'scanned_at' => 'datetime',
        'device_saved_at' => 'datetime',
        'synced_at' => 'datetime',
        'superseded_at' => 'datetime',
        'area_selfie_captured_at' => 'datetime',
        'area_selfie_latitude' => 'decimal:7',
        'area_selfie_longitude' => 'decimal:7',
        'area_selfie_accuracy' => 'decimal:2',
    ];

    public function securityGuard(): BelongsTo
    {
        return $this->belongsTo(Guard::class, 'guard_id');
    }

    public function checkpoint(): BelongsTo
    {
        return $this->belongsTo(Checkpoint::class);
    }

    public function checklistResponse(): HasOne
    {
        return $this->hasOne(ChecklistResponse::class);
    }

    public function checklistProofPhotos(): HasMany
    {
        return $this->hasMany(ChecklistProofPhoto::class)->orderBy('sort_order');
    }

    public function incidentReport(): HasOne
    {
        return $this->hasOne(IncidentReport::class);
    }

    public function notificationReads(): MorphMany
    {
        return $this->morphMany(NotificationRead::class, 'notifiable');
    }

    public function checklistSummary(): string
    {
        if (! $this->checklistResponse) {
            return 'No checklist yet';
        }

        $items = PatrolChecklist::statusSummaries($this->checklistResponse);

        if ($items->isEmpty()) {
            return 'Checklist saved';
        }

        $issueCount = $items
            ->where('status', PatrolChecklist::STATUS_ISSUE)
            ->count();

        if ($issueCount > 0) {
            return $issueCount.' '.Str::plural('issue', $issueCount).' found';
        }

        return 'Completed checklist';
    }

    public function checklistPhotoCount(): int
    {
        if (! $this->checklistResponse) {
            return 0;
        }

        return $this->checklistResponse->proofPhotos?->count() ?? 0;
    }
}
