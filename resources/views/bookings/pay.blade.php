@extends('layouts.app')

@section('title', 'Pembayaran QRIS — Rentalin')

@section('content')
  @php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $isOwner = auth()->user()->isOwner();
    $isReadOnly = auth()->user()->isSupervisor();
    $remaining = $booking->remainingAmount();
  @endphp

  <section class="max-w-md mx-auto space-y-4">
    <div class="flex items-center justify-between">
      <h1 class="text-lg font-bold">Pembayaran QRIS</h1>
      <a href="{{ route('bookings.index') }}" class="btn btn-xs btn-ghost rounded-full">Kembali</a>
    </div>

    <div class="bg-base-200 border border-base-300 rounded-2xl divide-y divide-base-300 overflow-hidden text-sm">
      <div class="px-4 py-2.5 flex justify-between gap-3"><span class="opacity-60">Penyewa</span><span class="font-semibold text-right">{{ $booking->customer_name }}</span></div>
      <div class="px-4 py-2.5 flex justify-between gap-3"><span class="opacity-60">Unit</span><span class="font-medium text-right">{{ $booking->unit?->name ?? '-' }}</span></div>
      <div class="px-4 py-2.5 flex justify-between gap-3"><span class="opacity-60">Jadwal</span><span class="text-right text-xs sm:text-sm">{{ $booking->pickup_at->format('d M, H:i') }} – {{ $booking->return_at->format('d M, H:i') }}</span></div>
      <div class="px-4 py-2.5 flex justify-between gap-3"><span class="opacity-60">Subtotal</span><span>{{ $rp($booking->subtotal) }}</span></div>
      @if($booking->discount_amount > 0)
        <div class="px-4 py-2.5 flex justify-between gap-3 text-success"><span>Voucher {{ $booking->voucher ? '('.$booking->voucher->code.')' : '' }}</span><span class="font-semibold">- {{ $rp($booking->discount_amount) }}</span></div>
      @endif
      <div class="px-4 py-3 flex justify-between items-baseline gap-3"><span class="font-bold">Total Sewa</span><span class="font-bold text-lg">{{ $rp($booking->total_amount) }}</span></div>
      @if($booking->dp_amount > 0)
        <div class="px-4 py-2.5 flex justify-between gap-3 text-info"><span>Sudah DP</span><span class="font-semibold">- {{ $rp($booking->dp_amount) }}</span></div>
        <div class="px-4 py-3 flex justify-between items-baseline gap-3"><span class="font-bold">Kurang Bayar</span><span class="font-bold text-lg text-warning">{{ $rp($remaining) }}</span></div>
      @endif
    </div>

    @if($booking->payment_status === 'paid')
      <div class="bg-success text-success-content rounded-2xl px-4 py-3 text-center">
        <div class="font-bold">LUNAS</div>
        <div class="text-xs opacity-90">
          Di-ACC {{ $booking->approver?->name ?? 'Owner' }}{{ $booking->paid_at ? ' • '.$booking->paid_at->format('d M Y, H:i') : '' }}
        </div>
      </div>
    @elseif(! $qrisReady)
      <div class="bg-error text-error-content rounded-2xl px-4 py-3 text-sm">
        QRIS statis belum diatur, QR pembayaran belum bisa dibuat.
        @if($isOwner)
          <a href="{{ route('settings.index', ['tab' => 'qris']) }}" class="underline font-semibold">Atur QRIS sekarang</a>
        @else
          Minta Owner mengunggah QRIS di menu Pengaturan.
        @endif
      </div>
    @else
      <div class="bg-base-200 border border-base-300 rounded-2xl p-5 text-center space-y-3">
        <div class="text-sm font-bold">Scan untuk membayar</div>
        <div class="text-xs opacity-65">{{ $merchant ?? 'Merchant' }} • {{ $rp($remaining) }}</div>
        <div class="inline-block bg-white p-3 rounded-2xl">
          <canvas id="qrCanvas" data-payload="{{ $qrisPayload }}"></canvas>
        </div>
        <div class="text-xs opacity-60">Nominal sudah terisi otomatis. Bisa dibayar dari e-wallet atau m-banking apa pun.</div>
      </div>
    @endif

    @if($booking->payment_status === 'waiting')
      <div class="bg-warning text-warning-content rounded-2xl px-4 py-3 text-sm font-medium">
        Menunggu ACC Owner{{ $booking->payment_requested_at ? ' • diajukan '.$booking->payment_requested_at->format('d M, H:i') : '' }}.
      </div>
    @endif

    <div class="flex flex-wrap items-center justify-end gap-2">
      <a href="{{ $booking->publicInvoiceUrl() }}" target="_blank" class="btn btn-sm btn-ghost rounded-full">Invoice</a>
      <a href="{{ $booking->waShareUrl() }}" target="_blank" rel="noopener" class="btn btn-sm btn-ghost text-success rounded-full">Kirim WA</a>

      @if($booking->payment_status === 'unpaid' && ! $isOwner && ! $isReadOnly)
        <form method="POST" action="{{ route('bookings.pay.request', $booking) }}">
          @csrf
          <button type="submit" class="btn btn-sm btn-primary rounded-full">Pelanggan sudah bayar, ajukan ACC</button>
        </form>
      @endif

      @if($isOwner && $booking->payment_status !== 'paid')
        @if($booking->payment_status === 'waiting')
          <form method="POST" action="{{ route('bookings.pay.reject', $booking) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-ghost text-error rounded-full">Tolak</button>
          </form>
        @endif
        <form method="POST" action="{{ route('bookings.pay.approve', $booking) }}" onsubmit="return confirm('Pastikan dana sudah masuk ke rekening/QRIS toko. Lanjut ACC?')">
          @csrf
          <button type="submit" class="btn btn-sm btn-primary rounded-full">ACC Pembayaran</button>
        </form>
      @elseif($booking->payment_status === 'paid' && $booking->status === 'booked' && ! $isReadOnly)
        <form method="POST" action="{{ route('bookings.status', $booking) }}">
          @csrf @method('PATCH')
          <input type="hidden" name="status" value="active" />
          <button type="submit" class="btn btn-sm btn-primary rounded-full">Tandai Sudah Diambil</button>
        </form>
      @endif
    </div>
  </section>
@endsection

@push('scripts')
<script>
  window.addEventListener('DOMContentLoaded', () => {
    const c = document.getElementById('qrCanvas');
    if (c && window.QRCode) {
      window.QRCode.toCanvas(c, c.dataset.payload, { width: 260, margin: 1, errorCorrectionLevel: 'M' });
    }
  });
</script>
@endpush
