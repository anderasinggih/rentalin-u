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
        if (in_array($this->disk, ['rentspace', 'vercel_blob', 'external'], true)) {
            return $this->url;
        }

        return route('blacklist.attachment', $this);
    }

    /**
     * @param  array<int, string|array<string, mixed>>  $items
     */
    public static function attachExternalItems(BlacklistPost $post, array $items): void
    {
        foreach ($items as $item) {
            if (is_string($item) && str_starts_with(trim($item), '{')) {
                $decoded = json_decode($item, true);
                if (is_array($decoded)) {
                    $item = $decoded;
                }
            }

            $url = is_array($item) ? (string) ($item['url'] ?? '') : trim((string) $item);
            if (! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            $post->attachments()->create([
                'disk' => 'rentspace',
                'url' => $url,
                'filename' => is_array($item) && ! empty($item['filename'])
                    ? (string) $item['filename']
                    : (basename(parse_url($url, PHP_URL_PATH) ?: '') ?: 'lampiran'),
                'mime_type' => is_array($item) ? ($item['mime_type'] ?? null) : null,
                'size_bytes' => is_array($item) ? (int) ($item['size_bytes'] ?? 0) : 0,
            ]);
        }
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
