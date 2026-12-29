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
          @php $isSingleImg = $post->attachments->count() === 1 && $post->attachments->first()->isImage(); @endphp
          <div class="{{ $isSingleImg ? 'pt-1' : 'grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1' }}">
            @foreach($post->attachments as $att)
              @php $fileUrl = $att->publicUrl(); @endphp
              @if($att->isImage())
                <a href="{{ $fileUrl }}" target="_blank" rel="noopener"
                  class="block border border-base-300 rounded-xl overflow-hidden bg-base-200/60 hover:border-primary transition {{ $isSingleImg ? 'max-w-lg' : '' }}">
                  <img src="{{ $fileUrl }}" alt="{{ $att->filename }}"
                    class="w-full h-auto {{ $isSingleImg ? 'max-h-[75vh]' : 'max-h-96' }} object-contain mx-auto" loading="lazy">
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

        {{-- KOMENTAR ALA IG (DEFAULT TERTUTUP + PREVIEW KOMENTAR KECIL) --}}
        @php
          $commentCount = $post->comments->count();
          $isCommentsOpen = (int) session('open_post_id') === (int) $post->id;
          $previewComments = $post->comments->slice(-2);
        @endphp
        <div class="pt-2 border-t border-base-300/60 space-y-1.5">
          <div class="flex items-center justify-between">
            <button type="button" onclick="toggleFeedComments({{ $post->id }})"
              class="inline-flex items-center gap-1.5 text-xs text-base-content/75 hover:text-base-content transition py-0.5">
              <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
              </svg>
              <span class="text-[11px] font-medium">{{ $commentCount }}</span>
            </button>
          </div>

          @if($commentCount > 0)
            <div id="comments-preview-{{ $post->id }}" onclick="toggleFeedComments({{ $post->id }})"
              class="{{ $isCommentsOpen ? 'hidden' : '' }} cursor-pointer space-y-0.5">
              @if($commentCount > 2)
                <div class="text-[11px] text-base-content/50">Lihat semua {{ $commentCount }} komentar</div>
              @endif
              @foreach($previewComments as $comment)
                <p class="text-[11px] leading-snug text-base-content/80 line-clamp-2 break-words">
                  <span class="font-semibold text-base-content">{{ $comment->author_name }}</span>
                  {{ $comment->body }}
                </p>
              @endforeach
            </div>
          @endif

          <div id="comments-box-{{ $post->id }}" class="{{ $isCommentsOpen ? '' : 'hidden' }} space-y-2 pt-1">
            @if($commentCount > 0)
              <div class="space-y-1.5 pl-2 border-l border-base-300">
                @foreach($post->comments as $comment)
                  <div class="text-[11px] leading-snug space-y-0.5">
                    <div class="flex items-center justify-between gap-2">
                      <div class="flex flex-wrap items-center gap-1 min-w-0 text-base-content/60">
                        <span class="font-semibold text-base-content">{{ $comment->author_name }}</span>
                        @if($comment->source === 'rentspace')
                          <span class="text-[10px] px-1.5 py-0.2 rounded bg-base-200 border border-base-300">RentSpace</span>
                        @endif
                        <span class="text-[10px]">{{ $comment->created_at?->timezone('Asia/Jakarta')->format('d/m H:i') }}</span>
                      </div>
                      @if($comment->canBeDeletedBy(auth()->user()))
                        <form method="POST" action="{{ route('feed.comments.destroy', $comment) }}"
                          onsubmit="return confirm('Hapus komentar ini?')">
                          @csrf
                          @method('DELETE')
                          <button type="submit" class="text-[10px] text-error hover:underline shrink-0">Hapus</button>
                        </form>
                      @endif
                    </div>
                    <p class="text-base-content/85 whitespace-pre-line break-words">{{ $comment->body }}</p>
                  </div>
                @endforeach
              </div>
            @endif

            <form method="POST" action="{{ route('feed.comments.store', $post) }}" class="flex items-center gap-2 pt-0.5">
              @csrf
              <input id="comment-input-{{ $post->id }}" type="text" name="body" required placeholder="Tambahkan komentar..."
                class="input input-xs input-bordered rounded-full w-full h-8 bg-base-200 px-3 text-xs">
              <button type="submit" class="btn btn-xs btn-ghost text-primary rounded-full h-8 px-3 shrink-0">Kirim</button>
            </form>
          </div>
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
        <label class="text-xs text-base-content/70 block mb-1">Foto / File (Opsional, otomatis dikompres)</label>
        <input id="feedFilesInput" type="file" name="files[]" multiple
          class="file-input file-input-sm file-input-bordered w-full bg-base-100">
        <div id="feedFilePreview" class="hidden grid grid-cols-2 sm:grid-cols-3 gap-2 pt-2"></div>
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

<script>
  function toggleFeedComments(postId) {
    const box = document.getElementById('comments-box-' + postId);
    const preview = document.getElementById('comments-preview-' + postId);
    if (!box) return;
    const isHidden = box.classList.contains('hidden');
    box.classList.toggle('hidden', !isHidden);
    if (preview) preview.classList.toggle('hidden', isHidden);
    if (isHidden) {
      document.getElementById('comment-input-' + postId)?.focus();
    }
  }

  (function () {
    const form = document.getElementById('feedComposerForm');
    const fileInput = document.getElementById('feedFilesInput');
    const previewBox = document.getElementById('feedFilePreview');
    const hiddenBox = document.getElementById('directUploadInputs');
    const submitBtn = document.getElementById('feedSubmitBtn');
    const uploadUrl = form?.dataset.directUploadUrl || '';
    if (!form || !fileInput || !previewBox || !submitBtn) return;

    let selectedEntries = [];
    let pendingCompression = Promise.resolve();
    let uploading = false;

    function formatBytes(bytes) {
      if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
      if (bytes >= 1024) return Math.round(bytes / 1024) + ' KB';
      return bytes + ' B';
    }

    function compressImageClientSide(file, maxEdge = 1600, quality = 0.82) {
      const compressible = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
      if (!compressible.includes((file.type || '').toLowerCase())) {
        return Promise.resolve(file);
      }

      return new Promise((resolve) => {
        const objUrl = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
          URL.revokeObjectURL(objUrl);
          try {
            let { width, height } = img;
            const resized = width > maxEdge || height > maxEdge;
            if (resized) {
              if (width >= height) {
                height = Math.round((height * maxEdge) / width);
                width = maxEdge;
              } else {
                width = Math.round((width * maxEdge) / height);
                height = maxEdge;
              }
            }

            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) return resolve(file);
            ctx.drawImage(img, 0, 0, width, height);

            canvas.toBlob((blob) => {
              if (!blob || (!resized && blob.size >= file.size)) {
                return resolve(file);
              }
              const baseName = (file.name || 'foto').replace(/\.[^.]+$/, '');
              resolve(new File([blob], baseName + '.jpg', { type: 'image/jpeg' }));
            }, 'image/jpeg', quality);
          } catch {
            resolve(file);
          }
        };
        img.onerror = () => {
          URL.revokeObjectURL(objUrl);
          resolve(file);
        };
        img.src = objUrl;
      });
    }

    function syncInputFiles() {
      if (typeof DataTransfer === 'undefined') return;
      const dt = new DataTransfer();
      selectedEntries.forEach((item) => dt.items.add(item.file));
      fileInput.files = dt.files;
    }

    function renderPreviews() {
      if (selectedEntries.length === 0) {
        previewBox.innerHTML = '';
        previewBox.classList.add('hidden');
        return;
      }

      previewBox.classList.remove('hidden');
      previewBox.innerHTML = '';
      selectedEntries.forEach((entry, idx) => {
        const card = document.createElement('div');
        card.className = 'relative border border-base-300 rounded-xl bg-base-100 overflow-hidden p-1.5 space-y-1';

        if (entry.previewUrl) {
          const img = document.createElement('img');
          img.src = entry.previewUrl;
          img.alt = entry.file.name;
          img.className = 'w-full h-auto max-h-36 object-contain rounded-lg mx-auto bg-base-200';
          card.appendChild(img);
        }

        const meta = document.createElement('div');
        meta.className = 'flex items-center justify-between gap-1 text-[10px] text-base-content/70 px-0.5';
        const info = document.createElement('span');
        info.className = 'truncate';
        info.textContent = entry.originalSize > entry.file.size
          ? `${formatBytes(entry.originalSize)} → ${formatBytes(entry.file.size)}`
          : `${entry.file.name} (${formatBytes(entry.file.size)})`;

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'text-error font-semibold shrink-0 px-1';
        delBtn.textContent = '×';
        delBtn.title = 'Hapus file';
        delBtn.onclick = () => {
          if (entry.previewUrl) URL.revokeObjectURL(entry.previewUrl);
          selectedEntries.splice(idx, 1);
          syncInputFiles();
          renderPreviews();
        };

        meta.appendChild(info);
        meta.appendChild(delBtn);
        card.appendChild(meta);
        previewBox.appendChild(card);
      });
    }

    fileInput.addEventListener('change', () => {
      selectedEntries.forEach((e) => { if (e.previewUrl) URL.revokeObjectURL(e.previewUrl); });
      selectedEntries = [];
      const rawFiles = Array.from(fileInput.files || []).slice(0, 5);
      if (rawFiles.length === 0) {
        renderPreviews();
        return;
      }

      const origText = submitBtn.textContent;
      submitBtn.disabled = true;
      submitBtn.textContent = 'Memproses...';

      pendingCompression = Promise.all(rawFiles.map(async (orig) => {
        const compressed = await compressImageClientSide(orig);
        const previewUrl = compressed.type.startsWith('image/') ? URL.createObjectURL(compressed) : null;
        return { file: compressed, originalSize: orig.size || compressed.size, previewUrl };
      })).then((entries) => {
        selectedEntries = entries;
        syncInputFiles();
        renderPreviews();
      }).finally(() => {
        submitBtn.disabled = false;
        submitBtn.textContent = origText;
      });
    });

    form.addEventListener('submit', async function (e) {
      if (uploading) return;
      e.preventDefault();
      await pendingCompression;

      if (!uploadUrl || selectedEntries.length === 0) {
        uploading = true;
        form.submit();
        return;
      }

      uploading = true;
      const origText = submitBtn.textContent;
      submitBtn.disabled = true;
      submitBtn.textContent = 'Mengunggah...';

      try {
        hiddenBox.innerHTML = '';
        for (const entry of selectedEntries) {
          const fd = new FormData();
          fd.append('file', entry.file);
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
            filename: payload.filename || entry.file.name,
            mime_type: payload.mime_type || entry.file.type || null,
            size_bytes: payload.size_bytes || entry.file.size || 0,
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
@endsection
