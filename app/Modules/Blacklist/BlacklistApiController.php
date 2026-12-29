<?php

namespace App\Modules\Blacklist;

use App\Core\BlobStorage;
use App\Http\Controllers\Controller;
use App\Models\BlacklistPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlacklistApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $phone = trim((string) $request->query('phone', ''));
        $source = trim((string) $request->query('source', ''));
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));

        $query = BlacklistPost::query()
            ->with(['attachments', 'comments'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($source !== '') {
            $query->where('source', $source);
        }

        if ($phone !== '') {
            $digits = preg_replace('/\D+/', '', $phone);
            $tail = strlen($digits) >= 8 ? substr($digits, -8) : $phone;
            $query->where('subject_phone', 'like', "%{$tail}%");
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('subject_name', 'like', "%{$search}%")
                    ->orWhere('subject_phone', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%")
                    ->orWhere('author_name', 'like', "%{$search}%")
                    ->orWhere('author_branch', 'like', "%{$search}%");
            });
        }

        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (BlacklistPost $p) => $p->toApiArray())->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(BlacklistPost $post): JsonResponse
    {
        $post->load(['attachments', 'comments']);

        return response()->json(['data' => $post->toApiArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source' => ['nullable', 'string', 'max:30'],
            'external_id' => ['nullable', 'string', 'max:120'],
            'author_name' => ['required', 'string', 'max:120'],
            'author_role' => ['nullable', 'string', 'max:40'],
            'author_branch' => ['nullable', 'string', 'max:100'],
            'subject_name' => ['nullable', 'string', 'max:150'],
            'subject_phone' => ['nullable', 'string', 'max:50'],
            'body' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240'],
            'attachment_urls' => ['nullable', 'array', 'max:5'],
        ]);

        $uploadedFiles = $request->file('files', []);
        $externalUrls = $data['attachment_urls'] ?? [];
        $hasText = ! empty(trim((string) ($data['subject_name'] ?? ''))) || ! empty(trim((string) ($data['body'] ?? '')));

        if (! $hasText && empty($uploadedFiles) && empty($externalUrls)) {
            return response()->json(['message' => 'Isi tulisan/nama atau lampirkan minimal 1 file/URL.'], 422);
        }

        $post = BlacklistPost::create([
            'source' => strtolower(trim((string) ($data['source'] ?? 'rentspace'))),
            'external_id' => $data['external_id'] ?? null,
            'author_name' => trim($data['author_name']),
            'author_role' => ! empty($data['author_role']) ? trim($data['author_role']) : 'Mitra',
            'author_branch' => ! empty($data['author_branch']) ? trim($data['author_branch']) : 'RentSpace',
            'subject_name' => ! empty($data['subject_name']) ? trim($data['subject_name']) : null,
            'subject_phone' => ! empty($data['subject_phone']) ? trim($data['subject_phone']) : null,
            'body' => ! empty($data['body']) ? trim($data['body']) : null,
        ]);

        foreach ($uploadedFiles as $file) {
            $post->attachments()->create(BlobStorage::upload($file, 'blacklist'));
        }

        foreach ($externalUrls as $item) {
            $url = is_array($item) ? (string) ($item['url'] ?? '') : (string) $item;
            if (! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $post->attachments()->create([
                'disk' => 'external',
                'url' => $url,
                'filename' => is_array($item) && ! empty($item['filename']) ? (string) $item['filename'] : (basename(parse_url($url, PHP_URL_PATH) ?: '') ?: 'lampiran'),
                'mime_type' => is_array($item) ? ($item['mime_type'] ?? null) : null,
                'size_bytes' => is_array($item) ? (int) ($item['size_bytes'] ?? 0) : 0,
            ]);
        }

        $post->load(['attachments', 'comments']);

        return response()->json(['data' => $post->toApiArray()], 201);
    }

    public function storeComment(Request $request, BlacklistPost $post): JsonResponse
    {
        $data = $request->validate([
            'source' => ['nullable', 'string', 'max:30'],
            'author_name' => ['required', 'string', 'max:120'],
            'author_role' => ['nullable', 'string', 'max:40'],
            'author_branch' => ['nullable', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $post->comments()->create([
            'source' => strtolower(trim((string) ($data['source'] ?? 'rentspace'))),
            'author_name' => trim($data['author_name']),
            'author_role' => ! empty($data['author_role']) ? trim($data['author_role']) : 'Mitra',
            'author_branch' => ! empty($data['author_branch']) ? trim($data['author_branch']) : 'RentSpace',
            'body' => trim($data['body']),
        ]);

        return response()->json(['data' => $comment->toApiArray()], 201);
    }

    public function destroy(BlacklistPost $post): JsonResponse
    {
        $post->loadMissing('attachments');
        foreach ($post->attachments as $att) {
            BlobStorage::delete($att->disk, $att->url);
        }
        $post->delete();

        return response()->json(['deleted' => true]);
    }
}
