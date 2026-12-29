@extends('layouts.app')

@section('content')
<div class="space-y-4">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold tracking-tight">Daftar Blacklist</h1>
      <p class="text-xs text-base-content/60 mt-0.5">Catatan bersama Rentalin &amp; RentSpace.</p>
    </div>
    <button type="button" onclick="document.getElementById('blacklistPostModal').showModal()"
      class="btn btn-sm btn-primary rounded-full px-4 shrink-0">
      + Posting
    </button>
  </div>

  {{-- PENCARIAN --}}
  <form method="GET" action="{{ route('blacklist.index') }}" class="flex items-center gap-2">
    <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama, no. HP, atau catatan..."
      class="input input-bordered rounded-full w-full h-10 bg-base-100 text-sm px-4">
    <button type="submit" class="btn btn-secondary rounded-full h-10 px-4 shrink-0">Cari</button>
    @if($search !== '')
      <a href="{{ route('blacklist.index') }}" class="btn btn-ghost rounded-full h-10 px-3 shrink-0 text-xs">Reset</a>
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
            <form method="POST" action="{{ route('blacklist.destroy', $post) }}"
              onsubmit="return confirm('Hapus postingan blacklist ini?')">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn btn-xs btn-ghost text-error rounded-full">Hapus</button>
            </form>
          @endif
        </div>

        @if($post->subject_name || $post->subject_phone)
          <div class="flex flex-wrap items-center gap-2 text-xs bg-base-200 border border-base-300 rounded-xl px-3 py-2">
            <span class="text-base-content/60">Terlapor:</span>
            @if($post->subject_name)
              <strong class="text-error">{{ $post->subject_name }}</strong>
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
                  <img src="{{ $fileUrl }}" alt="{{ $att->filename }}" class="w-full h-40 object-cover" loading="lazy">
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
                      <form method="POST" action="{{ route('blacklist.comments.destroy', $comment) }}"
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

          <form method="POST" action="{{ route('blacklist.comments.store', $post) }}" class="flex items-center gap-2 pt-1">
            @csrf
            <input type="text" name="body" required placeholder="Tulis komentar..."
              class="input input-sm input-bordered rounded-full w-full h-9 bg-base-200 px-3.5">
            <button type="submit" class="btn btn-sm btn-outline rounded-full h-9 px-4 shrink-0">Kirim</button>
          </form>
        </div>
      </article>
    @empty
      <div class="border border-base-300 rounded-2xl bg-base-100 p-8 text-center text-sm text-base-content/60">
        Belum ada catatan blacklist.
      </div>
    @endforelse
  </div>

  @if($posts->hasPages())
    <div class="pt-2">
      {{ $posts->links() }}
    </div>
  @endif
</div>

{{-- MODAL TAMBAH POSTINGAN (+ POSTING) --}}
<dialog id="blacklistPostModal" class="modal modal-bottom sm:modal-middle no-print">
  <div class="modal-box max-w-lg bg-base-200 border border-base-300 rounded-t-3xl sm:rounded-3xl p-5 space-y-4">
    <div class="w-10 h-1 bg-base-300 rounded-full mx-auto -mt-1 sm:hidden"></div>

    <div class="flex items-center justify-between gap-2">
      <div>
        <h2 class="text-base font-bold">Tambah Catatan Blacklist</h2>
        <p class="text-xs text-base-content/60">{{ auth()->user()->name }}</p>
      </div>
      <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
    </div>

    <form id="blacklistComposerForm" method="POST" action="{{ route('blacklist.store') }}" enctype="multipart/form-data"
      data-direct-upload-url="{{ $directUploadUrl ?? '' }}" class="space-y-3">
      @csrf
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="text-xs text-base-content/70 block mb-1">Nama Terlapor (Opsional)</label>
          <input type="text" name="subject_name" value="{{ old('subject_name') }}" placeholder="Contoh: Budi Santoso"
            class="input input-sm input-bordered w-full h-10 bg-base-100">
        </div>
        <div>
          <label class="text-xs text-base-content/70 block mb-1">No. HP / Identitas (Opsional)</label>
          <input type="text" name="subject_phone" value="{{ old('subject_phone') }}" placeholder="Contoh: 0812xxxx / NIK"
            class="input input-sm input-bordered w-full h-10 bg-base-100">
        </div>
      </div>

      <div>
        <label class="text-xs text-base-content/70 block mb-1">Kronologi / Catatan</label>
        <textarea name="body" rows="3" placeholder="Tulis kronologi atau catatan..."
          class="textarea textarea-bordered w-full bg-base-100 text-sm">{{ old('body') }}</textarea>
      </div>

      @if($remoteMediaEnabled)
        <div>
          <label class="text-xs text-base-content/70 block mb-1">Lampiran Media (disimpan di RentSpace, maks 10MB/file)</label>
          <input id="blacklistFilesInput" type="file" name="files[]" multiple
            class="file-input file-input-sm file-input-bordered w-full bg-base-100">
        </div>
      @else
        <div class="space-y-2">
          <div>
            <label class="text-xs text-base-content/70 block mb-1">Link Media RentSpace / Foto (Opsional)</label>
            <input type="text" name="attachment_urls_text" value="{{ old('attachment_urls_text') }}"
              placeholder="https://..." class="input input-sm input-bordered w-full h-10 bg-base-100">
          </div>
          @if(!app()->environment('production'))
            <div>
              <label class="text-xs text-base-content/70 block mb-1">Atau Unggah File (Mode Lokal)</label>
              <input id="blacklistFilesInput" type="file" name="files[]" multiple
                class="file-input file-input-sm file-input-bordered w-full bg-base-100">
            </div>
          @endif
        </div>
      @endif

      <div id="directUploadInputs"></div>

      <div class="flex items-center justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('blacklistPostModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
        <button id="blacklistSubmitBtn" type="submit" class="btn btn-sm btn-primary rounded-full px-5">Posting</button>
      </div>
    </form>
  </div>
  <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

@if($errors->hasAny(['subject_name', 'subject_phone', 'body', 'files', 'files.*', 'attachment_urls_text']))
<script>
  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('blacklistPostModal')?.showModal();
  });
</script>
@endif

@if($directUploadUrl)
<script>
  (function () {
    const form = document.getElementById('blacklistComposerForm');
    const fileInput = document.getElementById('blacklistFilesInput');
    const hiddenBox = document.getElementById('directUploadInputs');
    const submitBtn = document.getElementById('blacklistSubmitBtn');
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
          fd.append('folder', 'blacklist');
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
