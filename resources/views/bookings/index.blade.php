@extends('layouts.app')

@section('title', 'Pesanan — Rentalin')

@section('content')
  @php
    $isReadOnly = auth()->user()->isSupervisor();
    $totalSeconds = max(1, $windowStart->diffInSeconds($windowEnd));
    $dayMap = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $prevStart = $windowStart->copy()->subDays(3)->toDateString();
    $nextStart = $windowStart->copy()->addDays(3)->toDateString();
    $todayStart = now()->subDay()->toDateString();
  @endphp

  @if(auth()->user()->isOwner() && $waitingCount > 0)
    <a href="{{ route('bookings.index', ['pay' => 'waiting']) }}" class="block bg-warning text-warning-content rounded-2xl px-4 py-2.5 text-sm font-semibold no-print">
      {{ $waitingCount }} pembayaran menunggu ACC Anda. Klik untuk melihat.
    </a>
  @endif

  <!-- KALENDER GANTT MENYAMBUNG -->
  <section class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex flex-wrap items-center gap-1.5">
        <h1 class="text-lg font-bold mr-2">Jadwal Unit</h1>
        <a href="{{ route('bookings.index', ['start' => $prevStart, 'status' => $statusFilter, 'pay' => $payFilter, 'q' => $search]) }}" class="btn btn-xs btn-ghost rounded-full">Sebelumnya</a>
        <a href="{{ route('bookings.index', ['start' => $todayStart, 'status' => $statusFilter, 'pay' => $payFilter, 'q' => $search]) }}" class="btn btn-xs btn-secondary rounded-full">Hari Ini</a>
        <a href="{{ route('bookings.index', ['start' => $nextStart, 'status' => $statusFilter, 'pay' => $payFilter, 'q' => $search]) }}" class="btn btn-xs btn-ghost rounded-full">Berikutnya</a>
        <form method="GET" action="{{ route('bookings.index') }}" class="inline-flex items-center">
          <input type="hidden" name="status" value="{{ $statusFilter }}" />
          @if($payFilter)<input type="hidden" name="pay" value="{{ $payFilter }}" />@endif
          @if($search !== '')<input type="hidden" name="q" value="{{ $search }}" />@endif
          <input type="date" name="start" value="{{ $windowStart->toDateString() }}" onchange="this.form.submit()" aria-label="Filter tanggal kalender" class="input input-xs bg-base-200 border border-base-300 rounded-full w-34 px-2.5" />
        </form>
        <span class="text-xs opacity-60 ml-1 hidden md:inline">
          {{ $days->first()->format('d M') }} – {{ $days->last()->format('d M Y') }}
        </span>
      </div>

      <div class="flex items-center gap-3">
        <div class="hidden sm:flex items-center gap-1.5 text-xs">
          <span class="badge badge-xs badge-warning font-semibold">Belum Lunas</span>
          <span class="badge badge-xs badge-success font-semibold">Siap Ambil</span>
          <span class="badge badge-xs badge-primary font-semibold">Disewa</span>
          <span class="badge badge-xs badge-neutral">Selesai</span>
        </div>
        @unless($isReadOnly)
          <button onclick="openBookingModal()" class="btn btn-sm btn-primary rounded-full px-4">
            Tambah Pesanan
          </button>
        @endunless
      </div>
    </div>

    <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
      <div class="overflow-x-auto cal-scroll">
        <div class="min-w-[780px] sm:min-w-[920px]">
          <!-- Header Tanggal -->
          <div class="flex bg-base-100 border-b border-base-300 text-xs font-semibold">
            <div class="sticky left-0 z-20 bg-base-100 w-28 sm:w-44 md:w-56 shrink-0 px-2 sm:px-3.5 py-2.5 border-r border-base-300">Unit</div>
            <div class="flex-1 grid grid-cols-7">
              @foreach($days as $day)
                <div class="px-2 py-2.5 text-center border-r border-base-300 last:border-r-0 {{ $day->isToday() ? 'bg-primary text-primary-content' : 'opacity-75' }}">
                  {{ $dayMap[$day->dayOfWeek] }} {{ $day->format('d M') }}
                </div>
              @endforeach
            </div>
          </div>

          <!-- Baris Unit -->
          @forelse($units as $unit)
            @if($unit->status === 'maintenance')
              <div class="flex border-b border-base-300 last:border-b-0 min-h-[48px]">
                <div class="sticky left-0 z-20 bg-base-200 w-28 sm:w-44 md:w-56 shrink-0 px-2 sm:px-3.5 py-2.5 sm:py-3 border-r border-base-300 text-[11px] sm:text-sm font-medium flex items-center justify-between gap-1 leading-tight">
                  <span class="line-clamp-2 break-words sm:truncate min-w-0" title="{{ $unit->name }}">{{ $unit->name }}</span>
                  @if($activeBranchId === null && $unit->branch)
                    <span class="text-[10px] sm:text-[11px] opacity-50 shrink-0">{{ $unit->branch->code }}</span>
                  @endif
                </div>
                <div class="flex-1 bg-base-100 flex items-center justify-center text-xs opacity-50">Maintenance</div>
              </div>
            @else
              @php
                $unitBookings = $calendarBookings->get($unit->id, collect());
                $laneEnds = [];
                $placed = [];

                foreach ($unitBookings as $b) {
                    $snapStart = $b->pickup_at->copy()->startOfDay();
                    $snapEnd = $b->return_at->format('H:i:s') === '00:00:00' && $b->return_at->gt($snapStart)
                        ? $b->return_at->copy()->startOfDay()
                        : $b->return_at->copy()->startOfDay()->addDay();

                    $lane = -1;
                    foreach ($laneEnds as $idx => $endTime) {
                        if ($endTime->lte($snapStart)) {
                            $lane = $idx;
                            $laneEnds[$idx] = $snapEnd;
                            break;
                        }
                    }
                    if ($lane === -1) {
                        $lane = count($laneEnds);
                        $laneEnds[] = $snapEnd;
                    }

                    $clampedStart = $snapStart->lt($windowStart) ? $windowStart : $snapStart;
                    $clampedEnd = $snapEnd->gt($windowEnd) ? $windowEnd : $snapEnd;
                    $leftPct = ($windowStart->diffInSeconds($clampedStart) / $totalSeconds) * 100;
                    $widthPct = max(100 / 7, ($clampedStart->diffInSeconds($clampedEnd) / $totalSeconds) * 100);

                    $placed[] = [
                        'booking' => $b,
                        'lane' => $lane,
                        'left' => $leftPct,
                        'width' => $widthPct,
                        'clipLeft' => $snapStart->lt($windowStart),
                        'clipRight' => $snapEnd->gt($windowEnd),
                    ];
                }

                $rowHeight = max(50, count($placed) ? (count($laneEnds) * 36) + 12 : 50);
              @endphp

              <div class="flex border-b border-base-300 last:border-b-0" style="min-height: {{ $rowHeight }}px;">
                <div class="sticky left-0 z-20 bg-base-200 w-28 sm:w-44 md:w-56 shrink-0 px-2 sm:px-3.5 py-2.5 sm:py-3 border-r border-base-300 text-[11px] sm:text-sm font-medium flex items-center justify-between gap-1 leading-tight">
                  <span class="line-clamp-2 break-words sm:truncate min-w-0" title="{{ $unit->name }}">{{ $unit->name }}</span>
                  @if($activeBranchId === null && $unit->branch)
                    <span class="text-[10px] sm:text-[11px] opacity-50 shrink-0">{{ $unit->branch->code }}</span>
                  @endif
                </div>
                <div class="flex-1 relative">
                  <!-- Background Grid Harian -->
                  <div class="absolute inset-0 grid grid-cols-7">
                    @foreach($days as $day)
                      <div
                        @unless($isReadOnly)
                          onclick="openBookingModal({{ $unit->branch_id }}, {{ $unit->id }}, '{{ $day->format('Y-m-d') }}T10:00', '{{ $day->format('Y-m-d') }}T22:00')"
                          title="Klik untuk tambah pesanan {{ $unit->name }} pada {{ $day->format('d M') }}"
                        @endunless
                        class="border-r border-base-300 last:border-r-0 {{ $isReadOnly ? '' : 'hover:bg-base-100 cursor-pointer transition-colors' }}"
                      ></div>
                    @endforeach
                  </div>

                  <!-- Foreground Continuous Bars -->
                  @foreach($placed as $item)
                    @php
                      $b = $item['booking'];
                      $barClass = $b->status === 'active'
                          ? 'bg-primary text-primary-content'
                          : ($b->status === 'returned'
                              ? 'bg-base-100 text-base-content border border-base-300 opacity-75'
                              : ($b->payment_status === 'paid' ? 'bg-success text-success-content' : 'bg-warning text-warning-content'));
                      $roundClass = ($item['clipLeft'] ? 'rounded-l-none' : 'rounded-l-lg') . ' ' . ($item['clipRight'] ? 'rounded-r-none' : 'rounded-r-lg');
                      $topPx = 6 + ($item['lane'] * 36);
                      $padL = $item['clipLeft'] ? 0 : 2;
                      $padR = $item['clipRight'] ? 0 : 2;
                      $barHref = $b->payment_status !== 'paid' ? route('bookings.pay', $b) : $b->publicInvoiceUrl();
                    @endphp
                    <a
                      href="{{ $barHref }}"
                      @if($b->payment_status === 'paid') target="_blank" @endif
                      style="left: calc({{ number_format($item['left'], 4, '.', '') }}% + {{ $padL }}px); width: calc({{ number_format($item['width'], 4, '.', '') }}% - {{ $padL + $padR }}px); top: {{ $topPx }}px; height: 30px;"
                      class="absolute z-10 px-2.5 flex items-center justify-between gap-2 overflow-hidden text-xs {{ $barClass }} {{ $roundClass }}"
                      title="{{ $b->customer_name }} ({{ $b->pickup_at->format('d M H:i') }} – {{ $b->return_at->format('d M H:i') }})"
                    >
                      <span class="font-bold truncate">{{ $b->customer_name }}</span>
                      <span class="text-[10px] opacity-90 whitespace-nowrap hidden sm:inline">{{ $b->pickup_at->format('H:i') }}–{{ $b->return_at->format('H:i') }}</span>
                    </a>
                  @endforeach
                </div>
              </div>
            @endif
          @empty
            <div class="py-8 text-center text-xs opacity-60">Belum ada unit pada cabang ini.</div>
          @endforelse
        </div>
      </div>
    </div>
  </section>

  <!-- DAFTAR PESANAN -->
  <section class="space-y-3">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-1">
        @foreach(['open' => 'Aktif', 'booked' => 'Belum Diambil', 'active' => 'Sedang Disewa', 'returned' => 'Selesai'] as $key => $label)
          <a href="{{ route('bookings.index', ['start' => $windowStart->toDateString(), 'status' => $key, 'q' => $search]) }}"
             class="btn btn-xs rounded-full whitespace-nowrap {{ ($statusFilter === $key && ! $payFilter) ? 'btn-primary' : 'btn-ghost' }}">
            {{ $label }}
          </a>
        @endforeach
        <a href="{{ route('bookings.index', ['start' => $windowStart->toDateString(), 'pay' => 'waiting', 'q' => $search]) }}"
           class="btn btn-xs rounded-full whitespace-nowrap {{ $payFilter === 'waiting' ? 'btn-primary' : 'btn-ghost' }}">
          Menunggu ACC ({{ $waitingCount }})
        </a>
      </div>

      <form method="GET" action="{{ route('bookings.index') }}" class="flex gap-1.5">
        <input type="hidden" name="start" value="{{ $windowStart->toDateString() }}" />
        <input type="hidden" name="status" value="{{ $statusFilter }}" />
        <input name="q" value="{{ $search }}" type="search" placeholder="Cari nama atau unit..." class="input input-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-60 px-4" />
      </form>
    </div>

    <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
      <div class="overflow-x-auto">
        <table class="table table-sm w-full">
          <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
            <tr>
              <th class="min-w-[200px] w-[22%]">Nama</th>
              <th class="min-w-[190px] w-[21%]">Unit</th>
              <th>Pengambilan</th>
              <th>Pengembalian</th>
              <th class="text-right">Total</th>
              <th>Status</th>
              <th class="text-right"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-base-300">
            @forelse($bookings as $b)
              <tr>
                <td class="min-w-[200px] whitespace-nowrap">
                  <div class="font-semibold text-sm">{{ $b->customer_name }}</div>
                  @if($b->customer_phone)
                    <div class="text-xs opacity-55">{{ $b->customer_phone }}</div>
                  @endif
                </td>
                <td class="min-w-[190px] whitespace-nowrap">
                  <div class="text-sm font-medium">{{ $b->unit?->name ?? '-' }}</div>
                  @if($activeBranchId === null && $b->branch)
                    <div class="text-xs opacity-50">{{ $b->branch->name }}</div>
                  @endif
                </td>
                <td class="text-xs sm:text-sm whitespace-nowrap">{{ $b->pickup_at->format('d M, H:i') }}</td>
                <td class="text-xs sm:text-sm whitespace-nowrap">{{ $b->return_at->format('d M, H:i') }}</td>
                <td class="text-right whitespace-nowrap">
                  <div class="text-sm font-bold">Rp {{ number_format($b->total_amount, 0, ',', '.') }}</div>
                  @if($b->voucher || $b->discount_amount > 0)
                    <div class="text-[11px] text-success">
                      {{ $b->voucher ? $b->voucher->code.' • ' : '' }}-Rp {{ number_format($b->discount_amount, 0, ',', '.') }}
                    </div>
                  @endif
                  @if($b->dp_amount > 0)
                    <div class="text-[11px] opacity-70">DP Rp {{ number_format($b->dp_amount, 0, ',', '.') }}</div>
                    @if($b->payment_status !== 'paid' && $b->remainingAmount() > 0)
                      <div class="text-[11px] font-semibold text-warning">Kurang Rp {{ number_format($b->remainingAmount(), 0, ',', '.') }}</div>
                    @endif
                  @endif
                </td>
                <td class="whitespace-nowrap">
                  @if($b->status === 'returned')
                    <span class="badge badge-xs badge-neutral">Selesai</span>
                  @elseif($b->status === 'active')
                    <span class="badge badge-xs badge-primary font-semibold">Sedang Disewa</span>
                  @elseif($b->payment_status === 'paid')
                    <span class="badge badge-xs badge-success font-semibold">Lunas • Siap Ambil</span>
                  @elseif($b->payment_status === 'waiting')
                    <span class="badge badge-xs badge-warning font-semibold">Menunggu ACC</span>
                  @else
                    <span class="badge badge-xs badge-error font-semibold">Belum Bayar</span>
                  @endif
                </td>
                <td class="text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1">
                    @unless($isReadOnly)
                      {{-- SATU TOMBOL AKSI UTAMA SESUAI TAHAP URUTAN: Bayar QRIS -> ACC Bayar -> Diambil -> Kembali --}}
                      @if($b->status === 'booked' && $b->payment_status === 'unpaid')
                        <a href="{{ route('bookings.pay', $b) }}" class="btn btn-xs btn-warning rounded-full">Bayar QRIS</a>
                      @elseif($b->status === 'booked' && $b->payment_status === 'waiting')
                        @if(auth()->user()->isOwner())
                          <form method="POST" action="{{ route('bookings.pay.approve', $b) }}" onsubmit="return confirm('Pastikan dana Rp {{ number_format($b->remainingAmount(), 0, ',', '.') }} sudah masuk. ACC pembayaran?')">
                            @csrf
                            <button type="submit" class="btn btn-xs btn-primary rounded-full">ACC Bayar</button>
                          </form>
                          <form method="POST" action="{{ route('bookings.pay.reject', $b) }}" onsubmit="return confirm('Tolak pengajuan pembayaran ini?')">
                            @csrf
                            <button type="submit" class="btn btn-xs btn-ghost text-error rounded-full">Tolak</button>
                          </form>
                        @else
                          <a href="{{ route('bookings.pay', $b) }}" class="btn btn-xs btn-secondary rounded-full">Detail QRIS</a>
                        @endif
                      @elseif($b->status === 'booked' && $b->payment_status === 'paid')
                        <form method="POST" action="{{ route('bookings.status', $b) }}">
                          @csrf @method('PATCH')
                          <input type="hidden" name="status" value="active" />
                          <button type="submit" class="btn btn-xs btn-primary rounded-full">Diambil</button>
                        </form>
                      @elseif($b->status === 'active')
                        <form method="POST" action="{{ route('bookings.status', $b) }}">
                          @csrf @method('PATCH')
                          <input type="hidden" name="status" value="returned" />
                          <button type="submit" class="btn btn-xs btn-primary rounded-full">Kembali</button>
                        </form>
                      @endif
                    @elseif($b->payment_status !== 'paid')
                      <a href="{{ route('bookings.pay', $b) }}" class="btn btn-xs btn-ghost rounded-full opacity-75">Detail</a>
                    @endunless

                    {{-- TAUTAN SEKUNDER (TENANG & TIDAK BERSAING DENGAN TOMBOL UTAMA) --}}
                    <a href="{{ $b->publicInvoiceUrl() }}" target="_blank" class="btn btn-xs btn-ghost rounded-full opacity-75 hover:opacity-100">Invoice</a>
                    <a href="{{ $b->waShareUrl() }}" target="_blank" rel="noopener" class="btn btn-xs btn-ghost text-success rounded-full opacity-85 hover:opacity-100">WA</a>

                    @unless($isReadOnly)
                      <form method="POST" action="{{ route('bookings.destroy', $b) }}" onsubmit="return confirm('Hapus pesanan ini?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-45 hover:opacity-100 hover:text-error">Hapus</button>
                      </form>
                    @endunless
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="7" class="text-center py-8 text-xs opacity-50">Tidak ada pesanan.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- MODAL PESANAN BARU + PARSING TEKS WA + RINCIAN TOTAL -->
  <dialog id="bookingModal" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box max-w-md bg-base-200 border border-base-300 p-5 rounded-3xl">
      <div class="flex items-center justify-between mb-4">
        <h3 class="font-bold text-base">Pesanan Baru</h3>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      <form method="POST" action="{{ route('bookings.store') }}" class="space-y-3">
        @csrf

        <!-- Parser Teks WhatsApp -->
        <div class="space-y-1.5">
          <div class="flex items-center justify-between">
            <span class="text-xs opacity-70">Paste teks WhatsApp (opsional)</span>
            <button type="button" onclick="fillWaSample()" class="btn btn-xs btn-ghost rounded-full">Contoh WA</button>
          </div>
          <textarea id="waPasteBox" name="raw_text" rows="3" oninput="parseWaText(this.value)" placeholder="Tempel chat pesanan dari WA..." class="textarea bg-base-100 border border-base-300 rounded-2xl w-full text-xs leading-relaxed"></textarea>
        </div>

        @if(auth()->user()->isOwner() && $activeBranchId === null)
          <div>
            <label class="text-xs opacity-60 pl-1">Cabang</label>
            <select id="bfBranch" name="branch_id" onchange="syncBranchDropdowns()" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
              @foreach($branches as $br)
                <option value="{{ $br->id }}">{{ $br->name }}</option>
              @endforeach
            </select>
          </div>
        @else
          <input id="bfBranch" type="hidden" name="branch_id" value="{{ $activeBranchId ?? auth()->user()->branch_id }}" />
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <div>
            <label class="text-xs opacity-60 pl-1">Nama Penyewa</label>
            <input id="bfName" name="customer_name" type="text" required placeholder="Nama penyewa" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">No. WhatsApp</label>
            <input id="bfPhone" name="customer_phone" type="tel" placeholder="0812xxxxxxxx" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div>
          <label class="text-xs opacity-60 pl-1">Unit</label>
          <select id="bfUnit" name="unit_id" onchange="onUnitChange()" required class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5"></select>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="text-xs opacity-60 pl-1">Pengambilan</label>
            <input id="bfPickup" name="pickup_at" type="datetime-local" onchange="recalcSummary()" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Pengembalian</label>
            <input id="bfReturn" name="return_at" type="datetime-local" onchange="recalcSummary()" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="text-xs opacity-60 pl-1">Tarif 24 Jam (Rp)</label>
            <input id="bfRate" name="daily_rate" type="number" min="0" step="5000" oninput="recalcSummary()" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Tarif 12 Jam (Rp)</label>
            <input id="bfRate12" name="half_day_rate" type="number" min="0" step="5000" placeholder="Otomatis" oninput="recalcSummary()" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <div>
            <label class="text-xs opacity-60 pl-1">Voucher Promo</label>
            <select id="bfVoucher" name="voucher_id" onchange="recalcSummary()" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5"></select>
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Sudah DP (Rp)</label>
            <input id="bfDp" name="dp_amount" type="number" min="0" step="5000" placeholder="0" oninput="recalcSummary()" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <!-- Rincian Hitungan Live -->
        <div class="bg-base-100 border border-base-300 rounded-2xl p-3.5 space-y-1.5 text-xs">
          <div class="flex justify-between">
            <span class="opacity-60">Durasi Sewa</span>
            <span id="sumDuration" class="font-medium">-</span>
          </div>
          <div id="sumTierRow" class="flex justify-between gap-3 hidden">
            <span class="opacity-60 shrink-0">Rincian Tarif</span>
            <span id="sumTier" class="font-medium text-right"></span>
          </div>
          <div class="flex justify-between">
            <span class="opacity-60">Subtotal</span>
            <span id="sumSubtotal" class="font-medium">Rp 0</span>
          </div>
          <div id="sumDiscountRow" class="flex justify-between text-success hidden">
            <span id="sumDiscountLabel">Voucher</span>
            <span id="sumDiscountVal" class="font-semibold">- Rp 0</span>
          </div>
          <div id="sumVoucherNote" class="text-[11px] text-warning hidden"></div>
          <div class="flex justify-between items-baseline pt-2 mt-1 border-t border-base-300">
            <span class="font-semibold">Total Sewa</span>
            <span id="sumTotal" class="font-bold text-sm">Rp 0</span>
          </div>
          <div id="sumDpRow" class="flex justify-between text-info hidden">
            <span>Sudah DP</span>
            <span id="sumDpVal" class="font-semibold">- Rp 0</span>
          </div>
          <div id="sumRemainingRow" class="flex justify-between items-baseline hidden">
            <span class="font-bold text-sm">Kurang Bayar</span>
            <span id="sumRemaining" class="font-bold text-base text-warning">Rp 0</span>
          </div>
        </div>

        <div class="bg-base-100 border border-base-300 rounded-2xl p-3 text-xs space-y-1">
          <div class="font-semibold">Pembayaran: QRIS Dinamis</div>
          <div class="opacity-65">Setelah disimpan, QR dengan nominal otomatis akan tampil. Pembayaran lunas setelah di-ACC Owner.</div>
          <div id="qrisWarn" class="text-warning font-medium hidden">
            QRIS cabang ini belum diatur Owner.
            @if(auth()->user()->isOwner())
              <a href="{{ route('settings.index', ['tab' => 'qris']) }}" class="underline">Atur sekarang</a>
            @endif
          </div>
        </div>

        <div class="pt-2 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('bookingModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
          <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan</button>
        </div>
      </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
  </dialog>
@endsection

@push('scripts')
<script>
  const READY_UNITS = @json($readyUnitsJson);
  const ACTIVE_VOUCHERS = @json($vouchersJson);
  const QRIS_BRANCH_IDS = @json($qrisBranchIds);

  function fmtRp(n) {
    return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  }

  function openBookingModal(branchId = null, unitId = null, pickup = null, ret = null) {
    document.getElementById('waPasteBox').value = '';
    document.getElementById('bfName').value = '';
    document.getElementById('bfPhone').value = '';
    document.getElementById('bfDp').value = '';

    const brEl = document.getElementById('bfBranch');
    if (branchId && brEl.tagName === 'SELECT') brEl.value = String(branchId);

    const now = new Date();
    const pad = v => String(v).padStart(2, '0');
    const toLocal = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

    document.getElementById('bfPickup').value = pickup || toLocal(new Date(now.getTime() + 60 * 60000));
    document.getElementById('bfReturn').value = ret || toLocal(new Date(now.getTime() + 25 * 60 * 60000));

    syncBranchDropdowns(unitId);
    document.getElementById('bookingModal').showModal();
  }

  function syncBranchDropdowns(selectedUnitId = null) {
    const branchId = Number(document.getElementById('bfBranch').value);
    const units = READY_UNITS.filter(u => u.branch_id === branchId);
    const uSel = document.getElementById('bfUnit');
    uSel.innerHTML = units.map(u => `<option value="${u.id}" ${Number(selectedUnitId) === u.id ? 'selected' : ''}>${u.name}</option>`).join('');

    const eligible = ACTIVE_VOUCHERS.filter(v => {
      if (v.quota !== null && v.used_count >= v.quota) return false;
      return v.apply_all_branches || (v.branch_ids || []).includes(branchId);
    });
    document.getElementById('bfVoucher').innerHTML = `<option value="">Tanpa Voucher</option>` +
      eligible.map(v => `<option value="${v.id}">${v.code} — ${v.name} (${v.label})</option>`).join('');

    document.getElementById('qrisWarn').classList.toggle('hidden', QRIS_BRANCH_IDS.includes(branchId));
    onUnitChange();
  }

  function onUnitChange() {
    const uId = Number(document.getElementById('bfUnit').value);
    const u = READY_UNITS.find(x => x.id === uId);
    if (u) {
      document.getElementById('bfRate').value = u.daily_rate || 0;
      document.getElementById('bfRate12').value = u.half_day_rate || '';
    }
    recalcSummary();
  }

  function recalcSummary() {
    const pVal = document.getElementById('bfPickup').value;
    const rVal = document.getElementById('bfReturn').value;
    const rate = Math.max(0, Number(document.getElementById('bfRate').value || 0));
    const rate12 = Math.max(0, Number(document.getElementById('bfRate12').value || 0));
    const vId = Number(document.getElementById('bfVoucher').value || 0);
    const vc = ACTIVE_VOUCHERS.find(v => v.id === vId);

    if (!pVal || !rVal || new Date(rVal) <= new Date(pVal)) {
      document.getElementById('sumDuration').textContent = '-';
      document.getElementById('sumTierRow').classList.add('hidden');
      document.getElementById('sumSubtotal').textContent = 'Rp 0';
      document.getElementById('sumTotal').textContent = 'Rp 0';
      document.getElementById('sumDiscountRow').classList.add('hidden');
      document.getElementById('sumVoucherNote').classList.add('hidden');
      document.getElementById('sumDpRow').classList.add('hidden');
      document.getElementById('sumRemainingRow').classList.add('hidden');
      return;
    }

    const hours = Math.max(1, Math.round((new Date(rVal) - new Date(pVal)) / 3600000));
    let subtotal;
    let tierTxt = '';
    if (!rate12) {
      subtotal = Math.round(((rate / 24) * hours) / 500) * 500;
    } else {
      const days = Math.floor(hours / 24);
      const rest = hours % 24;
      subtotal = days * rate;
      const parts = [];
      if (days > 0) parts.push(`${days} hari x ${fmtRp(rate)}`);
      if (rest > 0) {
        if (rest <= 12) { subtotal += rate12; parts.push(`${rest} jam (tarif 12 jam) ${fmtRp(rate12)}`); }
        else { subtotal += rate; parts.push(`${rest} jam (dihitung 1 hari) ${fmtRp(rate)}`); }
      }
      tierTxt = parts.join(' + ');
    }
    let discount = 0;
    let note = '';
    let multiplier = 1;

    if (vc) {
      if (vc.min_duration_hours && hours < vc.min_duration_hours) {
        note = `Voucher ${vc.code} butuh minimal sewa ${vc.min_duration_hours} jam (saat ini ${hours} jam).`;
      } else {
        if (vc.is_multiple) {
          const base = vc.min_duration_hours || 24;
          const step = vc.discount_type === 'free_duration' ? (base + vc.discount_value) : base;
          multiplier = step > 0 ? Math.max(1, Math.floor(hours / step)) : 1;
        }

        if (vc.discount_type === 'fixed') {
          discount = Math.min(subtotal, multiplier * vc.discount_value);
        } else if (vc.discount_type === 'percent') {
          discount = Math.round(subtotal * (vc.discount_value / 100));
          if (vc.max_discount) discount = Math.min(discount, multiplier * vc.max_discount);
        } else if (vc.discount_type === 'free_duration') {
          const freeH = Math.min(hours, multiplier * vc.discount_value);
          discount = Math.round(((rate / 24) * freeH) / 500) * 500;
        }
      }
    }

    const total = Math.max(0, subtotal - discount);
    const rawDp = Math.max(0, Number(document.getElementById('bfDp').value || 0));
    const dp = Math.min(total, rawDp);
    const remaining = Math.max(0, total - dp);
    const daysTxt = hours >= 24 ? ` (${(hours / 24).toFixed(hours % 24 === 0 ? 0 : 1)} hari)` : '';

    document.getElementById('sumDuration').textContent = `${hours} jam${daysTxt}`;
    document.getElementById('sumTier').textContent = tierTxt;
    document.getElementById('sumTierRow').classList.toggle('hidden', !tierTxt);
    document.getElementById('sumSubtotal').textContent = fmtRp(subtotal);
    document.getElementById('sumTotal').textContent = fmtRp(total);

    const dpRow = document.getElementById('sumDpRow');
    const remRow = document.getElementById('sumRemainingRow');
    if (dp > 0) {
      dpRow.classList.remove('hidden');
      remRow.classList.remove('hidden');
      document.getElementById('sumDpVal').textContent = `- ${fmtRp(dp)}`;
      const remEl = document.getElementById('sumRemaining');
      remEl.textContent = remaining === 0 ? 'Rp 0 (Lunas)' : fmtRp(remaining);
      remEl.className = remaining === 0 ? 'font-bold text-base text-success' : 'font-bold text-base text-warning';
    } else {
      dpRow.classList.add('hidden');
      remRow.classList.add('hidden');
    }

    const dRow = document.getElementById('sumDiscountRow');
    if (vc && discount > 0) {
      dRow.classList.remove('hidden');
      document.getElementById('sumDiscountLabel').textContent = `Voucher (${vc.code}${multiplier > 1 ? ' • ' + multiplier + 'x' : ''})`;
      document.getElementById('sumDiscountVal').textContent = `- ${fmtRp(discount)}`;
    } else {
      dRow.classList.add('hidden');
    }

    const nEl = document.getElementById('sumVoucherNote');
    if (note) {
      nEl.textContent = note;
      nEl.classList.remove('hidden');
    } else {
      nEl.classList.add('hidden');
    }
  }

  function fillWaSample() {
    const sample = `Nama Lengkap : Rina Amelia\nNo.WA Aktif : 081299887766\nTanggal & Jam Pengambilan : 27 Desember / 13.00 WIB\nTanggal & Jam Pengembalian : 29 Desember / 13.00 WIB\nUnit yang di sewa : iPhone 13 Pink\nVoucher : MAHASISWA20`;
    document.getElementById('waPasteBox').value = sample;
    parseWaText(sample);
  }

  function parseIndoDateTime(raw) {
    if (!raw) return null;
    const clean = raw.toLowerCase().replace(/wib|wita|wit/g, '').trim();
    const months = {
      januari: 1, jan: 1, februari: 2, feb: 2, maret: 3, mar: 3, april: 4, apr: 4, mei: 5,
      juni: 6, jun: 6, juli: 7, jul: 7, agustus: 8, agu: 8, ags: 8, september: 9, sep: 9,
      oktober: 10, okt: 10, november: 11, nov: 11, desember: 12, des: 12, dec: 12
    };
    let y = new Date().getFullYear(), m = null, d = null;
    const num = clean.match(/(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](\d{2,4}))?/);
    if (num) {
      d = Number(num[1]); m = Number(num[2]);
      if (num[3]) y = num[3].length === 2 ? 2000 + Number(num[3]) : Number(num[3]);
    } else {
      const w = clean.match(/(\d{1,2})\s+([a-z]+)(?:\s+(\d{4}))?/);
      if (w && months[w[2]]) {
        d = Number(w[1]); m = months[w[2]];
        if (w[3]) y = Number(w[3]);
      }
    }
    let hh = 10, mm = 0;
    const tail = clean.includes('/') && !num ? clean.split('/').pop() : clean;
    const tm = tail.match(/(\d{1,2})[:\.](\d{2})\s*$/m) || tail.match(/(?:jam|\s)(\d{1,2})[:\.](\d{2})/);
    if (tm) { hh = Math.min(23, Number(tm[1])); mm = Math.min(59, Number(tm[2])); }
    if (!d || !m) return null;
    const p = v => String(v).padStart(2, '0');
    return `${y}-${p(m)}-${p(d)}T${p(hh)}:${p(mm)}`;
  }

  function parseWaText(text) {
    if (!text || !text.trim()) return;
    const mName = text.match(/nama(?:\s+lengkap|\s+penyewa)?\s*[:=]\s*(.+)/i);
    if (mName) document.getElementById('bfName').value = mName[1].trim();

    const mPhone = text.match(/(?:no\.?\s*wa(?:\s*aktif)?|whatsapp|no\.?\s*hp)\s*[:=]\s*(.+)/i);
    if (mPhone) document.getElementById('bfPhone').value = mPhone[1].trim();

    const mPickup = text.match(/(?:tanggal\s*&?\s*jam\s*pengambilan|pengambilan|tgl\s*ambil|ambil)\s*[:=]\s*(.+)/i);
    if (mPickup) { const dt = parseIndoDateTime(mPickup[1]); if (dt) document.getElementById('bfPickup').value = dt; }

    const mReturn = text.match(/(?:tanggal\s*&?\s*jam\s*pengembalian|pengembalian|tgl\s*kembali|kembali)\s*[:=]\s*(.+)/i);
    if (mReturn) { const dt = parseIndoDateTime(mReturn[1]); if (dt) document.getElementById('bfReturn').value = dt; }

    const mUnit = text.match(/(?:unit(?:\s+yang\s+di\s*sewa)?|tipe(?:\s+hp|\s+iphone)?|hp)\s*[:=]\s*(.+)/i);
    if (mUnit) {
      const tokens = mUnit[1].toLowerCase().replace(/[^a-z0-9\s]/g, ' ').split(/\s+/).filter(Boolean);
      const branchId = Number(document.getElementById('bfBranch').value);
      let best = null, bestScore = 0;
      READY_UNITS.filter(u => u.branch_id === branchId).forEach(u => {
        const low = u.name.toLowerCase();
        let score = 0;
        tokens.forEach(t => { if (low.includes(t)) score += t.length >= 2 ? 3 : 1; });
        if (score > bestScore) { bestScore = score; best = u; }
      });
      if (best) document.getElementById('bfUnit').value = best.id;
    }

    const mVoucher = text.match(/(?:voucher|kode\s*voucher|promo)\s*[:=]\s*(.+)/i);
    if (mVoucher) {
      const q = mVoucher[1].toLowerCase().trim();
      const opts = Array.from(document.getElementById('bfVoucher').options);
      const hit = opts.find(o => o.value && o.text.toLowerCase().includes(q));
      if (hit) document.getElementById('bfVoucher').value = hit.value;
    }

    onUnitChange();
  }
</script>
@endpush
