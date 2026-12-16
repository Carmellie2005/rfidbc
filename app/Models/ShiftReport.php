<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShiftReport extends Model
{
    protected $fillable = [
        'duty_date', 'starts_at', 'ends_at', 'generated_at', 'snapshot', 'pdf_base64',
    ];

    protected $hidden = ['pdf_base64'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'generated_at' => 'datetime',
        'approved_at' => 'datetime',
        'snapshot' => 'array',
        'revision' => 'integer',
    ];

    public function reference(): string
    {
        return 'STR-'.$this->duty_date;
    }

    public function filename(): string
    {
        return $this->reference().($this->approved_at ? '-approved' : '-draft').'.pdf';
    }

    public function pdf(): string
    {
        $pdf = base64_decode($this->pdf_base64, true);
        if (! $pdf || ! str_starts_with($pdf, '%PDF-')) {
            throw new \RuntimeException('Unreadable shift report PDF.');
        }

        return $pdf;
    }

    public function statusLabel(): string
    {
        return $this->approved_at ? 'Archived' : 'Pending review';
    }
}
