<?php

namespace App\Modules\Blacklist;

use App\Core\ActivityRecorder;
use App\Core\BlobStorage;
use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\BlacklistAttachment;
use App\Models\BlacklistComment;
use App\Models\BlacklistPost;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class BlacklistController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $source = (string) $request->query('source', 'all');

        $query = BlacklistPost::query()
            ->with(['attachments', 'comments'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (in_array($source, ['rentalin', 'rentspace'], true)) {
            $query->where('source', $source);
        } else {
            $source = 'all';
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

        return view('blacklist.index', [
            'posts' => $query->paginate(20)->withQueryString(),
            'search' => $search,
            'source' => $source,
            'totalPosts' => BlacklistPost::query()->count(),
            'remoteMediaEnabled' => BlobStorage::hasRemoteDriver(),
            'directUploadUrl' => config('services.rentspace_media.direct_upload')
                ? config('services.rentspace_media.upload_url')
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject_name' => ['nullable', 'string', 'max:150'],
            'subject_phone' => ['nullable', 'string', 'max:50'],
            'body' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240'],
            'attachment_urls' => ['nullable', 'array', 'max:5'],
            'attachment_urls.*' => ['nullable', 'string', 'max:2000'],
            'attachment_urls_text' => ['nullable', 'string', 'max:4000'],
        ]);

        $uploadedFiles = $request->file('files', []);
        if (! empty($uploadedFiles) && app()->environment('production') && ! BlobStorage::hasRemoteDriver()) {
            return back()
                ->withErrors(['files' => 'Server media RentSpace (RENTSPACE_MEDIA_UPLOAD_URL) belum dikonfigurasi.'])
                ->withInput();
        }

        $pastedUrls = preg_split('/[\r\n,]+/', (string) ($data['attachment_urls_text'] ?? '')) ?: [];
        $externalItems = array_values(array_filter(array_merge($data['attachment_urls'] ?? [], $pastedUrls)));
        $hasText = ! empty(trim((string) ($data['subject_name'] ?? ''))) || ! empty(trim((string) ($data['body'] ?? '')));

        if (! $hasText && empty($uploadedFiles) && empty($externalItems)) {
            return back()->withErrors(['body' => 'Tulis caption atau pilih minimal 1 file.'])->withInput();
        }

        $user = Auth::user();
        $activeBranchId = BranchContext::activeBranchId($user);
        $branchLabel = null;
        if ($user->isAdminToko()) {
            $branchLabel = $user->branch?->name ?? '-';
        } elseif ($activeBranchId) {
            $branchLabel = Branch::query()->whereKey($activeBranchId)->value('name');
        } elseif ($user->hasAllBranches()) {
            $branchLabel = 'Semua Cabang';
        } else {
            $branchLabel = $user->branches()->pluck('name')->implode(', ') ?: 'Cabang';
        }

        $post = BlacklistPost::create([
            'user_id' => $user->id,
            'branch_id' => $activeBranchId ?? $user->branch_id,
            'source' => 'rentalin',
            'author_name' => $user->name,
            'author_role' => $user->roleLabel(),
            'author_branch' => $branchLabel,
            'subject_name' => ! empty($data['subject_name']) ? trim($data['subject_name']) : null,
            'subject_phone' => ! empty($data['subject_phone']) ? trim($data['subject_phone']) : null,
            'body' => ! empty($data['body']) ? trim($data['body']) : null,
        ]);

        foreach ($uploadedFiles as $file) {
            $stored = BlobStorage::upload($file, 'blacklist');
            $post->attachments()->create($stored);
        }
        BlacklistAttachment::attachExternalItems($post, $externalItems);

        $label = $post->subject_name ?: ($post->body ? \Illuminate\Support\Str::limit($post->body, 40) : 'Postingan');
        ActivityRecorder::record('feed.created', "Membuat postingan: {$label}", $post->branch_id);

        return redirect()->route('feed.index')->with('status', 'Postingan diterbitkan.');
    }

    public function destroy(BlacklistPost $post): RedirectResponse
    {
        if (! $post->canBeDeletedBy(Auth::user())) {
            abort(403, 'Hanya Owner atau pembuat postingan yang dapat menghapus.');
        }

        $post->loadMissing('attachments');
        foreach ($post->attachments as $att) {
            BlobStorage::delete($att->disk, $att->url);
        }

        $label = $post->subject_name ?: ($post->body ? \Illuminate\Support\Str::limit($post->body, 40) : 'Postingan');
        $branchId = $post->branch_id;
        $post->delete();

        ActivityRecorder::record('feed.deleted', "Menghapus postingan: {$label}", $branchId);

        return back()->with('status', 'Postingan dihapus.');
    }

    public function storeComment(Request $request, BlacklistPost $post): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $user = Auth::user();
        $branchLabel = $user->isAdminToko()
            ? ($user->branch?->name ?? '-')
            : ($user->hasAllBranches() ? 'Semua Cabang' : ($user->branches()->pluck('name')->implode(', ') ?: 'Cabang'));

        $post->comments()->create([
            'user_id' => $user->id,
            'source' => 'rentalin',
            'author_name' => $user->name,
            'author_role' => $user->roleLabel(),
            'author_branch' => $branchLabel,
            'body' => trim($data['body']),
        ]);

        return back()->with('status', 'Komentar ditambahkan.')->with('open_post_id', $post->id);
    }

    public function destroyComment(BlacklistComment $comment): RedirectResponse
    {
        if (! $comment->canBeDeletedBy(Auth::user())) {
            abort(403, 'Hanya Owner atau pembuat komentar yang dapat menghapus.');
        }

        $postId = $comment->blacklist_post_id;
        $comment->delete();

        return back()->with('status', 'Komentar dihapus.')->with('open_post_id', $postId);
    }

    public function downloadAttachment(BlacklistAttachment $attachment): Response
    {
        if (in_array($attachment->disk, ['rentspace', 'vercel_blob', 'external'], true)) {
            return redirect()->away($attachment->url);
        }

        abort_unless(Storage::disk('public')->exists($attachment->url), 404);

        return Storage::disk('public')->response($attachment->url, $attachment->filename);
    }
}
