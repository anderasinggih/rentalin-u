<?php

namespace App\Core;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BlobStorage
{
    public static function hasRemoteDriver(): bool
    {
        return trim((string) config('services.rentspace_media.upload_url', '')) !== '';
    }

    /**
     * Unggah file media ke server RentSpace (RENTSPACE_MEDIA_UPLOAD_URL),
     * atau ke disk public lokal saat dev/testing agar Vercel tidak terbebani storage/memory.
     *
     * @return array{disk: string, url: string, filename: string, mime_type: ?string, size_bytes: int}
     */
    public static function upload(UploadedFile $file, string $folder = 'blacklist'): array
    {
        $originalName = $file->getClientOriginalName() ?: ('lampiran-'.Str::random(8));
        $mime = $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream';
        $size = (int) ($file->getSize() ?: 0);

        $uploadUrl = trim((string) config('services.rentspace_media.upload_url', ''));
        if ($uploadUrl !== '') {
            $token = trim((string) config('services.rentspace_media.token', ''));
            $stream = fopen($file->getRealPath(), 'r');

            try {
                $pending = Http::acceptJson()->timeout(30);
                if ($token !== '') {
                    $pending = $pending->withToken($token)->withHeaders(['X-Api-Key' => $token]);
                }

                $response = $pending
                    ->attach('file', $stream, $originalName, ['Content-Type' => $mime])
                    ->post($uploadUrl, ['folder' => trim($folder, '/')]);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $remoteUrl = $response->json('url') ?? $response->json('data.url');
            if (! $response->successful() || ! is_string($remoteUrl) || $remoteUrl === '') {
                throw new \RuntimeException('Gagal mengunggah lampiran ke RentSpace: '.$response->body());
            }

            return [
                'disk' => 'rentspace',
                'url' => $remoteUrl,
                'filename' => (string) ($response->json('filename') ?? $response->json('data.filename') ?? $originalName),
                'mime_type' => (string) ($response->json('mime_type') ?? $response->json('data.mime_type') ?? $mime),
                'size_bytes' => (int) ($response->json('size_bytes') ?? $response->json('data.size_bytes') ?? $size),
            ];
        }

        if (app()->environment('production')) {
            throw new \RuntimeException('Endpoint media RentSpace (RENTSPACE_MEDIA_UPLOAD_URL) belum dikonfigurasi.');
        }

        $path = Storage::disk('public')->putFile($folder, $file);

        return [
            'disk' => 'public',
            'url' => (string) $path,
            'filename' => $originalName,
            'mime_type' => $mime,
            'size_bytes' => $size,
        ];
    }

    public static function delete(string $disk, string $urlOrPath): void
    {
        if ($disk === 'public') {
            Storage::disk('public')->delete($urlOrPath);

            return;
        }

        if (in_array($disk, ['rentspace', 'external'], true)) {
            $deleteUrl = trim((string) config('services.rentspace_media.delete_url', ''));
            if ($deleteUrl === '') {
                return;
            }

            $token = trim((string) config('services.rentspace_media.token', ''));
            try {
                $pending = Http::acceptJson()->timeout(10);
                if ($token !== '') {
                    $pending = $pending->withToken($token)->withHeaders(['X-Api-Key' => $token]);
                }
                $pending->post($deleteUrl, ['url' => $urlOrPath]);
            } catch (\Throwable) {
                // Best-effort cleanup so DB delete never fails
            }

            return;
        }

        if ($disk === 'vercel_blob') {
            $token = (string) config('services.vercel_blob.token', '');
            if ($token === '') {
                return;
            }

            $headers = ['x-api-version' => '13'];
            $parts = explode('_', $token);
            if (! empty($parts[3])) {
                $headers['x-vercel-blob-store-id'] = $parts[3];
            }

            try {
                Http::withToken($token)
                    ->withHeaders($headers)
                    ->timeout(10)
                    ->post('https://vercel.com/api/blob/delete', ['urls' => [$urlOrPath]]);
            } catch (\Throwable) {
                // Best-effort cleanup
            }
        }
    }
}
