@extends('layouts.app')

@section('content')
<div class="space-y-4">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold tracking-tight">Feed</h1>
      <p class="text-xs text-base-content/60 mt-0.5">Berbagi foto, info, dan catatan Rentalin &amp; RentSpace.</p>
    </div>
    <button type="button" onclick="document.getElementById('feedPostModal').showModal()"
      class="btn btn-sm btn-primary rounded-full px-4 shrink-0">
      + Posting
    </button>
  </div>

  {{-- PENCARIAN --}}
  <form method="GET" action="{{ route('feed.index') }}" class="flex items-center gap-2">
    <input type="text" name="q" value="{{ $search }}" placeholder="Cari caption atau pengirim..."
      class="input input-bordered rounded-full w-full h-10 bg-base-100 text-sm px-4">
    <button type="submit" class="btn btn-secondary rounded-full h-10 px-4 shrink-0">Cari</button>
    @if($search !== '')
      <a href="{{ route('feed.index') }}" class="btn btn-ghost rounded-full h-10 px-3 shrink-0 text-xs">Reset</a>
    @endif
  </form>

  {{-- DAFTAR POSTINGAN --}}
  <div class="space-y-3">
    @forelse($posts as $post)
      <article class="border border-base-300 rounded-2xl bg-base-100 p-4 space-y-3">
        <div class="flex items-start justify-between gap-2 pb-2 border-b border-base-300/60">
          <div class="space-y-0.5 min-w-0">
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
              <span class="font-semibold text-sm text-base-content">{{ $post->author_name }}</span>
              @if($post->author_role && !str_contains($post->author_name, $post->author_role))
                <span class="badge badge-xs badge-outline">{{ $post->author_role }}</span>
              @endif
              @if($post->author_branch)
                <span class="text-base-content/60">{{ $post->author_branch }}</span>
              @endif
              <span class="badge badge-xs {{ $post->source === 'rentspace' ? 'badge-secondary' : 'badge-ghost border border-base-300' }}">
                {{ $post->source === 'rentspace' ? 'RentSpace' : 'Rentalin' }}
              </span>
            </div>
            <div class="text-[11px] text-base-content/50">
              {{ $post->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
            </div>
          </div>

          @if($post->canBeDeletedBy(auth()->user()))
            <form method="POST" action="{{ route('feed.destroy', $post) }}"
              onsubmit="return confirm('Hapus postingan ini?')">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn btn-xs btn-ghost text-error rounded-full">Hapus</button>
            </form>
          @endif
        </div>

        @if($post->subject_name || $post->subject_phone)
          <div class="flex flex-wrap items-center gap-2 text-xs bg-base-200 border border-base-300 rounded-xl px-3 py-2">
            @if($post->subject_name)
              <strong class="text-base-content">{{ $post->subject_name }}</strong>
            @endif
            @if($post->subject_phone)
              <span class="text-base-content/75">{{ $post->subject_phone }}</span>
            @endif
          </div>
        @endif

        @if($post->body)
          <div class="text-sm leading-relaxed whitespace-pre-line break-words">{{ $post->body }}</div>
        @endif

        @if($post->attachments->isNotEmpty())
          <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 pt-1">
            @foreach($post->attachments as $att)
              @php $fileUrl = $att->publicUrl(); @endphp
              @if($att->isImage())
                <a href="{{ $fileUrl }}" target="_blank" rel="noopener"
                  class="block border border-base-300 rounded-xl overflow-hidden bg-base-200 hover:border-primary transition">
                  <img src="{{ $fileUrl }}" alt="{{ $att->filename }}" class="w-full h-44 object-cover" loading="lazy">
                  <div class="px-2.5 py-1.5 text-[11px] truncate text-base-content/70">{{ $att->filename }} ({{ $att->humanSize() }})</div>
                </a>
              @else
                <a href="{{ $fileUrl }}" target="_blank" rel="noopener"
                  class="flex items-center justify-between gap-2 border border-base-300 rounded-xl px-3 py-2 bg-base-200 hover:border-primary transition text-xs">
                  <span class="truncate font-medium">{{ $att->filename }} <span class="text-base-content/50 font-normal">({{ $att->humanSize() }})</span></span>
                  <span class="text-[11px] text-primary shrink-0">Buka</span>
                </a>
              @endif
            @endforeach
          </div>
        @endif

        {{-- KOMENTAR --}}
        <div class="pt-3 border-t border-base-300/60 space-y-2.5">
          <div class="text-xs font-medium text-base-content/65">
            Komentar ({{ $post->comments->count() }})
          </div>

          @if($post->comments->isNotEmpty())
            <div class="space-y-2">
              @foreach($post->comments as $comment)
                <div class="bg-base-200/70 border border-base-300/60 rounded-xl px-3 py-2 text-xs space-y-1">
                  <div class="flex items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                      <span class="font-semibold text-base-content">{{ $comment->author_name }}</span>
                      @if($comment->author_role && !str_contains($comment->author_name, $comment->author_role))
                        <span class="badge badge-xs badge-outline">{{ $comment->author_role }}</span>
                      @endif
                      @if($comment->author_branch)
                        <span class="text-base-content/60">{{ $comment->author_branch }}</span>
                      @endif
                      <span class="badge badge-xs {{ $comment->source === 'rentspace' ? 'badge-secondary' : 'badge-ghost border border-base-300' }}">
                        {{ $comment->source === 'rentspace' ? 'RentSpace' : 'Rentalin' }}
                      </span>
                      <span class="text-[11px] text-base-content/50">
                        {{ $comment->created_at?->timezone('Asia/Jakarta')->format('d/m H:i') }}
                      </span>
                    </div>
                    @if($comment->canBeDeletedBy(auth()->user()))
                      <form method="POST" action="{{ route('feed.comments.destroy', $comment) }}"
                        onsubmit="return confirm('Hapus komentar ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-[11px] text-error hover:underline shrink-0">Hapus</button>
                      </form>
                    @endif
                  </div>
                  <p class="text-base-content/90 whitespace-pre-line break-words">{{ $comment->body }}</p>
                </div>
              @endforeach
            </div>
          @endif

          <form method="POST" action="{{ route('feed.comments.store', $post) }}" class="flex items-center gap-2 pt-1">
            @csrf
            <input type="text" name="body" required placeholder="Tulis komentar..."
              class="input input-sm input-bordered rounded-full w-full h-9 bg-base-200 px-3.5">
            <button type="submit" class="btn btn-sm btn-outline rounded-full h-9 px-4 shrink-0">Kirim</button>
          </form>
        </div>
      </article>
    @empty
      <div class="border border-base-300 rounded-2xl bg-base-100 p-8 text-center text-sm text-base-content/60">
        Belum ada postingan.
      </div>
    @endforelse
  </div>

  @if($posts->hasPages())
    <div class="pt-2">
      {{ $posts->links() }}
    </div>
  @endif
</div>

{{-- MODAL BUAT POSTINGAN (+ POSTING) --}}
<dialog id="feedPostModal" class="modal modal-bottom sm:modal-middle no-print">
  <div class="modal-box max-w-lg bg-base-200 border border-base-300 rounded-t-3xl sm:rounded-3xl p-5 space-y-4">
    <div class="w-10 h-1 bg-base-300 rounded-full mx-auto -mt-1 sm:hidden"></div>

    <div class="flex items-center justify-between gap-2">
      <div>
        <h2 class="text-base font-bold">Buat Postingan</h2>
        <p class="text-xs text-base-content/60">{{ auth()->user()->name }}</p>
      </div>
      <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
    </div>

    <form id="feedComposerForm" method="POST" action="{{ route('feed.store') }}" enctype="multipart/form-data"
      data-direct-upload-url="{{ $directUploadUrl ?? '' }}" class="space-y-3">
      @csrf
      <div>
        <label class="text-xs text-base-content/70 block mb-1">Caption</label>
        <textarea name="body" rows="4" placeholder="Tulis caption, info, atau catatan..."
          class="textarea textarea-bordered w-full bg-base-100 text-sm">{{ old('body') }}</textarea>
      </div>

      <div>
        <label class="text-xs text-base-content/70 block mb-1">Foto / File (Opsional, maks 10MB/file)</label>
        <input id="feedFilesInput" type="file" name="files[]" multiple
          class="file-input file-input-sm file-input-bordered w-full bg-base-100">
      </div>

      <div id="directUploadInputs"></div>

      <div class="flex items-center justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('feedPostModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
        <button id="feedSubmitBtn" type="submit" class="btn btn-sm btn-primary rounded-full px-5">Posting</button>
      </div>
    </form>
  </div>
  <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

@if($errors->hasAny(['body', 'files', 'files.*', 'attachment_urls', 'attachment_urls_text']))
<script>
  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('feedPostModal')?.showModal();
  });
</script>
@endif

@if($directUploadUrl)
<script>
  (function () {
    const form = document.getElementById('feedComposerForm');
    const fileInput = document.getElementById('feedFilesInput');
    const hiddenBox = document.getElementById('directUploadInputs');
    const submitBtn = document.getElementById('feedSubmitBtn');
    const uploadUrl = form?.dataset.directUploadUrl;
    if (!form || !fileInput || !uploadUrl) return;

    let uploading = false;
    form.addEventListener('submit', async function (e) {
      if (uploading || !fileInput.files || fileInput.files.length === 0) return;
      e.preventDefault();
      uploading = true;
      const origText = submitBtn.textContent;
      submitBtn.disabled = true;
      submitBtn.textContent = 'Mengunggah...';

      try {
        hiddenBox.innerHTML = '';
        for (const file of Array.from(fileInput.files).slice(0, 5)) {
          const fd = new FormData();
          fd.append('file', file);
          fd.append('folder', 'feed');
          const res = await fetch(uploadUrl, { method: 'POST', body: fd });
          const json = await res.json();
          const payload = json.data || json;
          if (!res.ok || !payload.url) {
            throw new Error(json.message || 'Gagal mengunggah file ke RentSpace.');
          }
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'attachment_urls[]';
          input.value = JSON.stringify({
            url: payload.url,
            filename: payload.filename || file.name,
            mime_type: payload.mime_type || file.type || null,
            size_bytes: payload.size_bytes || file.size || 0,
          });
          hiddenBox.appendChild(input);
        }
        fileInput.value = '';
        form.submit();
      } catch (err) {
        uploading = false;
        submitBtn.disabled = false;
        submitBtn.textContent = origText;
        alert(err?.message || 'Gagal mengunggah media ke RentSpace.');
      }
    });
  })();
</script>
@endif
@endsection
