@if ($paginator->hasPages())
  <nav role="navigation" aria-label="Navigasi Halaman" class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
    <span class="opacity-60">
      Menampilkan {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }} data
    </span>

    <div class="flex items-center gap-1.5">
      @if ($paginator->onFirstPage())
        <span class="btn btn-xs btn-ghost rounded-full opacity-40 pointer-events-none">Sebelumnya</span>
      @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-xs btn-secondary rounded-full">Sebelumnya</a>
      @endif

      <span class="px-2 opacity-70 font-medium">
        {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}
      </span>

      @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-xs btn-secondary rounded-full">Berikutnya</a>
      @else
        <span class="btn btn-xs btn-ghost rounded-full opacity-40 pointer-events-none">Berikutnya</span>
      @endif
    </div>
  </nav>
@endif
