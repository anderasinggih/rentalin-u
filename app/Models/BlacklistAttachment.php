<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['blacklist_post_id', 'disk', 'url', 'filename', 'mime_type', 'size_bytes'])]
class BlacklistAttachment extends Model
{
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlacklistPost::class, 'blacklist_post_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function publicUrl(): string
    {
        if (in_array($this->disk, ['vercel_blob', 'external'], true)) {
            return $this->url;
        }

        return route('blacklist.attachment', $this);
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size_bytes;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0).' KB';
        }

        return $bytes.' B';
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'filename' => $this->filename,
            'mime_type' => $this->mime_type,
            'size_bytes' => (int) $this->size_bytes,
            'is_image' => $this->isImage(),
            'url' => $this->publicUrl(),
        ];
    }
}
