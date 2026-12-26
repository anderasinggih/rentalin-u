@extends('layouts.app')

@section('title', 'Pengaturan — Rentalin')

@section('content')
  <section class="max-w-xl space-y-5">
    <div>
      <h1 class="text-lg font-bold">Pengaturan</h1>
      <p class="text-xs opacity-60">Semua pembayaran memakai QRIS dinamis yang dibuat otomatis dari QRIS statis toko.</p>
    </div>

    <div class="bg-base-200 border border-base-300 rounded-2xl p-4 space-y-4">
      <div class="flex items-center justify-between gap-2">
        <div>
          <div class="text-sm font-bold">QRIS Statis</div>
          @if($qrisReady)
            <div class="text-xs opacity-65">Aktif • {{ $merchant ?? '-' }}</div>
          @else
            <div class="text-xs text-warning">Belum diatur — pesanan belum bisa menampilkan QR pembayaran.</div>
          @endif
        </div>

        @if($qrisReady)
          <form method="POST" action="{{ route('settings.qris.destroy') }}" onsubmit="return confirm('Hapus QRIS statis?')">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-xs btn-ghost rounded-full">Hapus</button>
          </form>
        @endif
      </div>

      <div class="space-y-1.5">
        <label for="qrisFile" class="text-xs opacity-65 pl-1">Upload gambar QRIS statis (foto atau screenshot)</label>
        <input id="qrisFile" type="file" accept="image/*" class="file-input file-input-sm bg-base-100 border border-base-300 rounded-xl w-full" />
        <p id="qrisDecodeMsg" class="text-xs opacity-65 pl-1"></p>
        <canvas id="qrisCanvas" class="hidden"></canvas>
      </div>

      <form method="POST" action="{{ route('settings.qris') }}" class="space-y-2">
        @csrf
        <label for="qrisPayload" class="text-xs opacity-65 pl-1">Kode QRIS (terisi otomatis setelah upload, atau tempel manual)</label>
        <textarea id="qrisPayload" name="qris_payload" rows="4" required placeholder="000201010211..." class="textarea bg-base-100 border border-base-300 rounded-2xl w-full text-xs">{{ old('qris_payload') }}</textarea>
        <div class="flex justify-end">
          <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan QRIS</button>
        </div>
      </form>
    </div>

    <div class="text-xs opacity-60 space-y-1 leading-relaxed">
      <div>Alur pembayaran: pesanan dibuat, QR dinamis muncul sesuai total, pelanggan membayar, lalu Admin Toko mengajukan ACC dan Owner mengonfirmasi.</div>
      <div>Pembayaran belum terverifikasi otomatis oleh bank, jadi cek dulu mutasi atau notifikasi QRIS sebelum menekan ACC.</div>
    </div>
  </section>
@endsection

@push('scripts')
<script>
  document.getElementById('qrisFile').addEventListener('change', (e) => {
    const file = e.target.files[0];
    const msg = document.getElementById('qrisDecodeMsg');
    if (!file) return;

    const img = new Image();
    img.onload = () => {
      const canvas = document.getElementById('qrisCanvas');
      const scale = Math.min(1, 1600 / Math.max(img.width, img.height));
      canvas.width = Math.round(img.width * scale);
      canvas.height = Math.round(img.height * scale);

      const ctx = canvas.getContext('2d');
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      const data = ctx.getImageData(0, 0, canvas.width, canvas.height);
      const code = window.jsQR ? window.jsQR(data.data, data.width, data.height, { inversionAttempts: 'attemptBoth' }) : null;

      if (code && code.data) {
        document.getElementById('qrisPayload').value = code.data;
        msg.textContent = 'QR terbaca. Periksa kodenya lalu klik Simpan QRIS.';
        msg.className = 'text-xs text-success pl-1';
      } else {
        msg.textContent = 'QR tidak terbaca. Coba gambar yang lebih jelas atau tempel kodenya manual.';
        msg.className = 'text-xs text-error pl-1';
      }
      URL.revokeObjectURL(img.src);
    };
    img.onerror = () => {
      msg.textContent = 'File gambar tidak bisa dibuka.';
      msg.className = 'text-xs text-error pl-1';
    };
    img.src = URL.createObjectURL(file);
  });
</script>
@endpush
