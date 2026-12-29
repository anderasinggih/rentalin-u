<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'branch_id', 'work_date', 'type', 'scheduled_time', 'actual_time',
    'status', 'diff_minutes', 'latitude', 'longitude', 'location_text', 'photo_url', 'sheet_synced',
])]
class AttendanceLog extends Model
{
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'diff_minutes' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'sheet_synced' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'telat' => 'Telat '.$this->diff_minutes.' mnt',
            'pulang_awal' => 'Pulang Awal '.$this->diff_minutes.' mnt',
            default => 'Tepat Waktu',
        };
    }

    public function mapsUrl(): string
    {
        return 'https://maps.google.com/?q='.$this->latitude.','.$this->longitude;
    }
}
