@extends('layouts.app')

@section('title', 'Analisis & CRM — Rentalin')

@section('content')
  @php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $billingLabels = ['trial' => 'Trial', 'active' => 'Aktif', 'due' => 'Jatuh Tempo', 'suspended' => 'Suspend'];
    $billingBadge = fn ($s, $overdue) => match (true) {
      $s === 'suspended' => 'badge-error',
      $s === 'due' || $overdue => 'badge-warning',
      $s === 'trial' => 'badge-info',
      default => 'badge-success',
    };
    $segLabels = ['vip' => 'VIP', 'reguler' => 'Reguler', 'watchlist' => 'Perlu Cek'];
    $segBadge = fn ($s) => match ($s) {
      'vip' => 'badge-primary',
      'watchlist' => 'badge-error',
      default => 'badge-neutral',
    };
  @endphp

  <section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-lg font-bold">Analisis &amp; CRM Platform</h1>
        <p class="text-xs opacity-60">Ringkasan cabang klien, status langganan, dan profiling penyewa lintas cabang.</p>
      </div>

      <form method="GET" action="{{ route('admin.analytics') }}" class="flex items-center gap-2">
        <input type="hidden" name="bq" value="{{ $branchQuery }}" />
        <input type="hidden" name="bs" value="{{ $billingFilter }}" />
        <input type="hidden" name="cq" value="{{ $custQuery }}" />
        <input type="hidden" name="cs" value="{{ $custSegment }}" />
        @if($custBranch)<input type="hidden" name="cb" value="{{ $custBranch }}" />@endif
        <input name="month" type="month" value="{{ $month }}" onchange="this.form.submit()" class="input input-sm bg-base-200 border border-base-300 rounded-full w-auto px-4" />
      </form>
    </div>

    <!-- KPI RINGKAS -->
    <div class="bg-base-200 border border-base-300 rounded-2xl grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-base-300 overflow-hidden">
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Cabang Aktif</div>
        <div class="text-lg sm:text-2xl font-bold mt-1">{{ $activeBranchCount }} / {{ $totalBranchCount }}</div>
        <div class="text-xs {{ $dueOrSuspendedCount > 0 ? 'text-warning' : 'opacity-60' }} mt-1">{{ $dueOrSuspendedCount }} perlu perhatian</div>
      </div>
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Tagihan Bulanan (MRR)</div>
        <div class="text-lg sm:text-2xl font-bold text-success mt-1 whitespace-nowrap">{{ $rp($mrr) }}</div>
        <div class="text-xs opacity-60 mt-1">Dari cabang aktif</div>
      </div>
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Transaksi Klien ({{ $month }})</div>
        <div class="text-lg sm:text-2xl font-bold mt-1">{{ $platformOrders }} order</div>
        <div class="text-xs opacity-60 mt-1 truncate">GMV {{ $rp($platformGmv) }}</div>
      </div>
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Profil Penyewa Unik</div>
        <div class="text-lg sm:text-2xl font-bold mt-1">{{ $totalCustomers }}</div>
        <div class="text-xs opacity-60 mt-1">{{ $repeatCustomers }} repeat order</div>
      </div>
    </div>

    <!-- BAGIAN 1: CRM KLIEN & KESEHATAN CABANG -->
    <div class="space-y-3">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
          <h2 class="text-base font-bold">CRM Klien &amp; Cabang</h2>
          <p class="text-xs opacity-60">Pantau penggunaan tiap cabang, jadwal jatuh tempo klien, dan catatan follow-up.</p>
        </div>

        <form method="GET" action="{{ route('admin.analytics') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2">
          <input type="hidden" name="month" value="{{ $month }}" />
          <input type="hidden" name="cq" value="{{ $custQuery }}" />
          <input type="hidden" name="cs" value="{{ $custSegment }}" />
          @if($custBranch)<input type="hidden" name="cb" value="{{ $custBranch }}" />@endif
          <input name="bq" value="{{ $branchQuery }}" type="search" placeholder="Cari cabang, PIC, WA..." class="input input-sm bg-base-200 border border-base-300 rounded-full flex-1 sm:w-52 min-w-0 px-4" />
          <select name="bs" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-36">
            @foreach(['all' => 'Semua Billing', 'active' => 'Aktif', 'trial' => 'Trial', 'overdue' => 'Jatuh Tempo', 'suspended' => 'Suspend'] as $k => $l)
              <option value="{{ $k }}" {{ $billingFilter === $k ? 'selected' : '' }}>{{ $l }}</option>
            @endforeach
          </select>
          <button type="submit" class="btn btn-sm btn-secondary rounded-full px-4">Filter</button>
        </form>
      </div>

      <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="table table-sm w-full">
            <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
              <tr>
                <th>Cabang &amp; Klien</th>
                <th>Langganan</th>
                <th>Performa ({{ $month }})</th>
                <th>Aktivitas Terakhir</th>
                <th class="text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-base-300">
              @forelse($branchRows as $row)
                @php
                  /** @var \App\Models\Branch $br */
                  $br = $row['branch'];
                  $crmPayload = [
                    'action' => route('admin.branch.crm', $br),
                    'name' => $br->name,
                    'pic_name' => $br->pic_name ?? '',
                    'pic_phone' => $br->pic_phone ?? '',
                    'monthly_fee' => (int) $br->monthly_fee,
                    'billing_status' => $br->billing_status ?: 'active',
                    'next_billing_at' => $br->next_billing_at?->toDateString() ?? '',
                    'crm_notes' => $br->crm_notes ?? '',
                  ];
                  $picWa = $br->picWaUrl();
                @endphp
                <tr>
                  <td class="min-w-[200px]">
                    <div class="flex items-center gap-1.5">
                      <span class="font-semibold text-sm">{{ $br->name }}</span>
                      <span class="badge badge-xs badge-neutral">{{ $br->code }}</span>
                      @unless($br->is_active)
                        <span class="badge badge-xs badge-error font-semibold">Nonaktif</span>
                      @endunless
                    </div>
                    <div class="text-xs opacity-75 mt-0.5">
                      PIC: {{ $br->pic_name ?: ($row['owners'] ?: '-') }}
                      @if($br->pic_phone) • {{ $br->pic_phone }} @endif
                    </div>
                    @if($br->crm_notes)
                      <div class="text-[11px] opacity-55 mt-0.5 line-clamp-1">{{ $br->crm_notes }}</div>
                    @endif
                  </td>

                  <td class="whitespace-nowrap">
                    <div class="flex items-center gap-1.5">
                      <span class="badge badge-xs {{ $billingBadge($br->billing_status, $row['is_overdue']) }} font-semibold">
                        {{ $row['is_overdue'] && $br->billing_status === 'active' ? 'Jatuh Tempo' : ($billingLabels[$br->billing_status] ?? $br->billing_status) }}
                      </span>
                      <span class="text-xs font-bold">{{ $rp($br->monthly_fee) }}/bln</span>
                    </div>
                    <div class="text-xs mt-1 {{ $row['is_overdue'] ? 'text-warning font-semibold' : 'opacity-60' }}">
                      Tempo: {{ $br->next_billing_at ? $br->next_billing_at->format('d M Y') : 'Belum diatur' }}
                    </div>
                  </td>

                  <td class="whitespace-nowrap text-xs">
                    <div class="font-semibold">{{ $row['orders'] }} pesanan • {{ $br->units_count }} unit</div>
                    <div class="opacity-65">Omzet {{ $rp($row['gmv']) }}</div>
                  </td>

                  <td class="whitespace-nowrap text-xs">
                    @if($row['last_active'])
                      <div class="{{ $row['is_idle'] ? 'text-warning font-semibold' : '' }}">
                        {{ $row['last_active']->format('d M Y, H:i') }}
                      </div>
                      <div class="opacity-55">{{ $row['is_idle'] ? 'Pasif > 7 hari' : 'Aktif' }}</div>
                    @else
                      <span class="opacity-50">Belum ada transaksi</span>
                    @endif
                  </td>

                  <td class="text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1">
                      <button type="button" onclick='openBranchCrmModal(@json($crmPayload))' class="btn btn-xs btn-secondary rounded-full">CRM</button>
                      <form method="POST" action="{{ route('admin.branch.renew', $br) }}" onsubmit="return confirm('Perpanjang langganan cabang {{ $br->name }} +1 bulan?')">
                        @csrf
                        <button type="submit" class="btn btn-xs btn-primary rounded-full">+1 Bln</button>
                      </form>
                      @if($picWa)
                        <a href="{{ $picWa }}" target="_blank" rel="noopener" class="btn btn-xs btn-ghost text-success rounded-full">WA</a>
                      @endif
                      <form method="POST" action="{{ route('branches.toggle', $br) }}">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn btn-xs btn-ghost rounded-full {{ $br->is_active ? 'text-error' : 'text-success' }}">
                          {{ $br->is_active ? 'Suspend' : 'Aktifkan' }}
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center py-8 text-xs opacity-50">Tidak ada cabang sesuai filter.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- BAGIAN 2: CRM PROFILING PENYEWA -->
    <div class="space-y-3">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
          <h2 class="text-base font-bold">CRM Profiling Penyewa</h2>
          <p class="text-xs opacity-60">Profil pelanggan akhir lintas cabang berdasarkan riwayat pesanan &amp; total belanja.</p>
        </div>

        <form method="GET" action="{{ route('admin.analytics') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2">
          <input type="hidden" name="month" value="{{ $month }}" />
          <input type="hidden" name="bq" value="{{ $branchQuery }}" />
          <input type="hidden" name="bs" value="{{ $billingFilter }}" />
          <input name="cq" value="{{ $custQuery }}" type="search" placeholder="Cari nama, WA, unit, catatan..." class="input input-sm bg-base-200 border border-base-300 rounded-full flex-1 sm:w-56 min-w-0 px-4" />
          <select name="cs" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-36">
            @foreach(['all' => 'Semua Segmen', 'vip' => 'VIP', 'reguler' => 'Reguler', 'watchlist' => 'Perlu Cek'] as $k => $l)
              <option value="{{ $k }}" {{ $custSegment === $k ? 'selected' : '' }}>{{ $l }}</option>
            @endforeach
          </select>
          <select name="cb" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40">
            <option value="">Semua Cabang</option>
            @foreach($branches as $br)
              <option value="{{ $br->id }}" {{ $custBranch === $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
            @endforeach
          </select>
          <button type="submit" class="btn btn-sm btn-secondary rounded-full px-4">Filter</button>
        </form>
      </div>

      <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="table table-sm w-full">
            <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
              <tr>
                <th>Penyewa</th>
                <th>Segmen</th>
                <th>Cabang &amp; Unit Favorit</th>
                <th class="text-right">Frekuensi &amp; LTV</th>
                <th>Catatan CRM</th>
                <th class="text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-base-300">
              @forelse($customers as $c)
                @php
                  $cPayload = [
                    'identifier' => $c['identifier'],
                    'display_name' => $c['name'],
                    'phone' => $c['phone'] ?? '',
                    'segment' => $c['segment'],
                    'notes' => $c['notes'] ?? '',
                  ];
                @endphp
                <tr>
                  <td class="min-w-[180px] whitespace-nowrap">
                    <div class="font-semibold text-sm">{{ $c['name'] }}</div>
                    <div class="text-xs opacity-60">{{ $c['phone'] ?: 'Tanpa No. WA' }}</div>
                  </td>

                  <td class="whitespace-nowrap">
                    <span class="badge badge-xs {{ $segBadge($c['segment']) }} font-semibold">{{ $segLabels[$c['segment']] ?? $c['segment'] }}</span>
                    @if($c['unpaid'] > 0)
                      <div class="text-[11px] text-warning mt-1">{{ $c['unpaid'] }} belum lunas</div>
                    @endif
                  </td>

                  <td class="text-xs">
                    <div class="font-medium">{{ $c['top_unit'] }}</div>
                    <div class="opacity-60">{{ $c['branches_label'] }}</div>
                  </td>

                  <td class="text-right whitespace-nowrap">
                    <div class="text-sm font-bold">{{ $rp($c['total_spend']) }}</div>
                    <div class="text-xs opacity-60">{{ $c['orders'] }}x sewa • {{ $c['last_rent_at']?->format('d M Y') }}</div>
                  </td>

                  <td class="text-xs opacity-75 max-w-xs">
                    {{ $c['notes'] ?: '-' }}
                  </td>

                  <td class="text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1">
                      <button type="button" onclick='openCustomerModal(@json($cPayload))' class="btn btn-xs btn-secondary rounded-full">Profil</button>
                      @if($c['wa_url'])
                        <a href="{{ $c['wa_url'] }}" target="_blank" rel="noopener" class="btn btn-xs btn-ghost text-success rounded-full">WA</a>
                      @endif
                    </div>
                  </td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-center py-8 text-xs opacity-50">Belum ada data penyewa.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  <!-- MODAL CRM CABANG / KLIEN -->
  <dialog id="branchCrmModal" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box max-w-md bg-base-200 border border-base-300 p-5 rounded-3xl">
      <div class="flex items-center justify-between mb-4">
        <h3 id="crmBranchTitle" class="font-bold text-base">CRM Klien Cabang</h3>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      <form id="branchCrmForm" method="POST" action="" class="space-y-3">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <div>
            <label class="text-xs opacity-60 pl-1">Nama PIC / Klien</label>
            <input id="cbPicName" name="pic_name" type="text" placeholder="Nama pemilik cabang" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">No. WA Klien</label>
            <input id="cbPicPhone" name="pic_phone" type="tel" placeholder="0812xxxxxxxx" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
          <div>
            <label class="text-xs opacity-60 pl-1">Biaya / Bulan (Rp)</label>
            <input id="cbFee" name="monthly_fee" type="number" min="0" step="10000" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Status Billing</label>
            <select id="cbStatus" name="billing_status" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
              <option value="active">Aktif</option>
              <option value="trial">Trial</option>
              <option value="due">Jatuh Tempo</option>
              <option value="suspended">Suspend</option>
            </select>
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Jatuh Tempo</label>
            <input id="cbNext" name="next_billing_at" type="date" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div>
          <label class="text-xs opacity-60 pl-1">Catatan CRM</label>
          <textarea id="cbNotes" name="crm_notes" rows="3" placeholder="Catatan perjanjian, paket, atau follow-up..." class="textarea bg-base-100 border border-base-300 rounded-2xl w-full text-xs mt-0.5"></textarea>
        </div>

        <div class="pt-2 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('branchCrmModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
          <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan CRM</button>
        </div>
      </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
  </dialog>

  <!-- MODAL CRM PROFIL PENYEWA -->
  <dialog id="customerCrmModal" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box max-w-md bg-base-200 border border-base-300 p-5 rounded-3xl">
      <div class="flex items-center justify-between mb-4">
        <h3 class="font-bold text-base">Profil CRM Penyewa</h3>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      <form method="POST" action="{{ route('admin.customer.upsert') }}" class="space-y-3">
        @csrf @method('PUT')
        <input id="cpId" type="hidden" name="identifier" />

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <div>
            <label class="text-xs opacity-60 pl-1">Nama Penyewa</label>
            <input id="cpName" name="display_name" type="text" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">No. WhatsApp</label>
            <input id="cpPhone" name="phone" type="tel" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div>
          <label class="text-xs opacity-60 pl-1">Segmen</label>
          <select id="cpSegment" name="segment" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
            <option value="reguler">Reguler</option>
            <option value="vip">VIP</option>
            <option value="watchlist">Perlu Cek</option>
          </select>
        </div>

        <div>
          <label class="text-xs opacity-60 pl-1">Catatan Profiling</label>
          <textarea id="cpNotes" name="notes" rows="3" placeholder="Kebiasaan penyewa, preferensi unit, atau catatan khusus..." class="textarea bg-base-100 border border-base-300 rounded-2xl w-full text-xs mt-0.5"></textarea>
        </div>

        <div class="pt-2 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('customerCrmModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
          <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan Profil</button>
        </div>
      </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
  </dialog>
@endsection

@push('scripts')
<script>
  function openBranchCrmModal(d) {
    document.getElementById('branchCrmForm').action = d.action;
    document.getElementById('crmBranchTitle').textContent = `CRM Klien — ${d.name}`;
    document.getElementById('cbPicName').value = d.pic_name || '';
    document.getElementById('cbPicPhone').value = d.pic_phone || '';
    document.getElementById('cbFee').value = d.monthly_fee ?? 0;
    document.getElementById('cbStatus').value = d.billing_status || 'active';
    document.getElementById('cbNext').value = d.next_billing_at || '';
    document.getElementById('cbNotes').value = d.crm_notes || '';
    document.getElementById('branchCrmModal').showModal();
  }

  function openCustomerModal(d) {
    document.getElementById('cpId').value = d.identifier;
    document.getElementById('cpName').value = d.display_name || '';
    document.getElementById('cpPhone').value = d.phone || '';
    document.getElementById('cpSegment').value = d.segment || 'reguler';
    document.getElementById('cpNotes').value = d.notes || '';
    document.getElementById('customerCrmModal').showModal();
  }
</script>
@endpush
