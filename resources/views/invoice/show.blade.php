<!DOCTYPE html>
<html lang="id" translate="no" class="notranslate" data-theme="rentalin-dark">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{{ $booking->invoiceNumber() }} — Rentalin</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-base-100 text-base-content min-h-screen py-8 px-4">

  <div class="max-w-md mx-auto space-y-4">
    <div class="bg-base-200 border border-base-300 rounded-3xl p-6 space-y-5">
      <div class="flex items-start justify-between border-b border-base-300 pb-4">
        <div>
          <div class="font-bold text-xl tracking-tight">Rentalin</div>
          <div class="text-xs opacity-65 mt-0.5">Cabang {{ $booking->branch?->name ?? '-' }}</div>
        </div>
        <div class="text-right">
          <div class="font-bold text-xs">{{ $booking->invoiceNumber() }}</div>
          <div class="text-xs opacity-65 mt-0.5">
            {{ match($booking->status) { 'booked' => 'Booking', 'active' => 'Sedang Disewa', 'returned' => 'Selesai', default => 'Batal' } }}
          </div>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-4 text-xs">
        <div>
          <div class="opacity-60">Penyewa</div>
          <div class="font-semibold text-sm mt-0.5">{{ $booking->customer_name }}</div>
          @if($booking->customer_phone)
            <div class="opacity-70 mt-0.5">{{ $booking->customer_phone }}</div>
          @endif
        </div>
        <div>
          <div class="opacity-60">Unit</div>
          <div class="font-semibold text-sm mt-0.5">{{ $booking->unit?->name ?? '-' }}</div>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-4 text-xs border-y border-base-300 py-4">
        <div>
          <div class="opacity-60">Pengambilan</div>
          <div class="font-medium mt-0.5">{{ $booking->pickup_at->format('d M Y, H:i') }}</div>
        </div>
        <div>
          <div class="opacity-60">Pengembalian</div>
          <div class="font-medium mt-0.5">{{ $booking->return_at->format('d M Y, H:i') }}</div>
        </div>
      </div>

      <div class="space-y-2 text-xs">
        <div class="flex justify-between">
          <span class="opacity-65">Subtotal</span>
          <span class="font-medium">Rp {{ number_format($booking->subtotal, 0, ',', '.') }}</span>
        </div>
        @if($booking->discount_amount > 0)
          <div class="flex justify-between text-success">
            <span>Voucher {{ $booking->voucher ? '('.$booking->voucher->code.')' : '' }}</span>
            <span class="font-semibold">- Rp {{ number_format($booking->discount_amount, 0, ',', '.') }}</span>
          </div>
        @endif
        <div class="flex justify-between items-baseline pt-3 border-t border-base-300">
          <span class="font-bold text-sm">Total Sewa</span>
          <span class="font-bold text-lg">Rp {{ number_format($booking->total_amount, 0, ',', '.') }}</span>
        </div>
        @if($booking->dp_amount > 0)
          <div class="flex justify-between text-info">
            <span>Sudah DP</span>
            <span class="font-semibold">- Rp {{ number_format($booking->dp_amount, 0, ',', '.') }}</span>
          </div>
          <div class="flex justify-between items-baseline pt-1">
            <span class="font-bold text-sm">Kurang Bayar</span>
            <span class="font-bold text-lg text-warning">Rp {{ number_format($booking->remainingAmount(), 0, ',', '.') }}</span>
          </div>
        @endif
      </div>
    </div>

    @if($booking->payment_status === 'paid')
      <div class="bg-success text-success-content rounded-2xl px-4 py-3 text-sm font-bold text-center">LUNAS</div>
    @elseif($qrisPayload)
      <div class="bg-base-200 border border-base-300 rounded-3xl p-5 space-y-3 text-center no-print">
        <div class="text-sm font-bold">Bayar via QRIS</div>
        <div class="text-xs opacity-65">{{ $merchant ?? 'Merchant' }} • Rp {{ number_format($booking->remainingAmount(), 0, ',', '.') }}</div>
        <div class="inline-block bg-white p-3 rounded-2xl">
          <canvas id="qrCanvas" data-payload="{{ $qrisPayload }}"></canvas>
        </div>
        <div class="text-xs opacity-60">Scan dengan e-wallet atau m-banking. Nominal sudah terisi otomatis. Setelah membayar, tunggu konfirmasi dari toko.</div>
      </div>
    @elseif($booking->payment_status === 'waiting')
      <div class="bg-warning text-warning-content rounded-2xl px-4 py-3 text-sm font-medium text-center no-print">Pembayaran sedang diverifikasi toko.</div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-2 no-print">
      <button onclick="copyUrl()" class="btn btn-sm btn-secondary rounded-full px-4">Salin Link</button>
      <div class="flex items-center gap-2">
        <button onclick="window.print()" class="btn btn-sm btn-secondary rounded-full px-4">Print / PDF</button>
        <a href="{{ $booking->waShareUrl() }}" target="_blank" rel="noopener" class="btn btn-sm btn-success rounded-full px-4">Kirim WA</a>
      </div>
    </div>
  </div>

  <script>
    window.addEventListener('DOMContentLoaded', () => {
      const c = document.getElementById('qrCanvas');
      if (c && window.QRCode) {
        window.QRCode.toCanvas(c, c.dataset.payload, { width: 260, margin: 1, errorCorrectionLevel: 'M' });
      }
    });

    function copyUrl() {
      navigator.clipboard?.writeText(window.location.href);
      alert('Link invoice disalin.');
    }
  </script>
</body>
</html>
