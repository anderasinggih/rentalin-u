<?php

namespace App\Core;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BlobStorage
{
    /**
     * Unggah file ke Vercel Blob jika BLOB_READ_WRITE_TOKEN tersedia,
     * atau ke disk public lokal sebagai fallback dev/testing.
     *
     * @return array{disk: string, url: string, filename: string, mime_type: ?string, size_bytes: int}
     */
    public static function upload(UploadedFile $file, string $folder = 'blacklist'): array
    {
        $originalName = $file->getClientOriginalName() ?: ('lampiran-'.Str::random(8));
        $mime = $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream';
        $size = (int) ($file->getSize() ?: 0);

        $token = (string) config('services.vercel_blob.token', '');
        if ($token !== '') {
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
            $pathname = trim($folder, '/').'/'.date('Ymd').'/'.Str::lower(Str::random(6)).'-'.$safeName;

            $headers = [
                'x-api-version' => '13',
                'x-vercel-blob-access' => 'public',
                'x-add-random-suffix' => '1',
                'x-content-type' => $mime,
            ];

            $parts = explode('_', $token);
            if (! empty($parts[3])) {
                $headers['x-vercel-blob-store-id'] = $parts[3];
            }

            $response = Http::withToken($token)
                ->withHeaders($headers)
                ->timeout(20)
                ->withBody((string) file_get_contents($file->getRealPath()), $mime)
                ->put('https://vercel.com/api/blob/?pathname='.rawurlencode($pathname));

            if (! $response->successful() || ! $response->json('url')) {
                throw new \RuntimeException('Gagal mengunggah lampiran ke storage: '.$response->body());
            }

            return [
                'disk' => 'vercel_blob',
                'url' => (string) $response->json('url'),
                'filename' => $originalName,
                'mime_type' => $mime,
                'size_bytes' => $size,
            ];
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
                // Best-effort cleanup so DB delete never fails
            }
        }
    }
}
