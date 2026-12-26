@extends('layouts.app')

@section('title', 'Unit & Voucher — Rentalin')

@section('content')
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

    <!-- KOLOM UNIT -->
    <div class="lg:col-span-5 space-y-3">
      <div class="flex items-center justify-between">
        <h1 class="text-lg font-bold">Unit</h1>
        @if(auth()->user()->isOwner())
          <button onclick="document.getElementById('accountModal').showModal()" class="btn btn-xs btn-ghost rounded-full lg:hidden">Cabang &amp; Akun</button>
        @endif
      </div>

      <form method="POST" action="{{ route('units.store') }}" class="space-y-2">
        @csrf
        <input name="name" type="text" required placeholder="Nama HH (mis: iPhone 13 Pink #2)" class="input input-sm bg-base-200 border border-base-300 rounded-full w-full px-4" />
        <div class="flex flex-wrap gap-2">
          @if(auth()->user()->isOwner() && $activeBranchId === null)
            <select name="branch_id" class="select select-sm bg-base-200 border border-base-300 rounded-full flex-1 min-w-[120px]">
              @foreach($branches as $br)
                <option value="{{ $br->id }}">{{ $br->name }}</option>
              @endforeach
            </select>
          @endif
          <input name="daily_rate" type="number" min="0" step="5000" placeholder="Tarif / 24 jam (Rp)" class="input input-sm bg-base-200 border border-base-300 rounded-full flex-1 min-w-[130px] px-4" />
          <button type="submit" class="btn btn-sm btn-primary rounded-full px-5 whitespace-nowrap">Tambah</button>
        </div>
      </form>

      <div class="bg-base-200 border border-base-300 rounded-2xl divide-y divide-base-300 overflow-hidden">
        @forelse($units as $u)
          <div class="px-4 py-3 flex items-center justify-between gap-3">
            <div class="min-w-0">
              <div class="text-sm font-medium truncate">{{ $u->name }}</div>
              <div class="text-xs opacity-55">
                Rp {{ number_format($u->daily_rate, 0, ',', '.') }}/24 jam
                @if($activeBranchId === null && $u->branch)
                  • {{ $u->branch->name }}
                @endif
              </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
              @if($u->status === 'maintenance')
                <span class="badge badge-xs badge-neutral">Maintenance</span>
              @elseif($u->bookings->isNotEmpty())
                <span class="badge badge-xs badge-primary font-semibold">Disewa</span>
              @else
                <span class="badge badge-xs badge-success font-semibold">Ready</span>
              @endif

              <form method="POST" action="{{ route('units.toggle', $u) }}">
                @csrf @method('PATCH')
                <button type="submit" class="btn btn-xs btn-ghost rounded-full">{{ $u->status === 'ready' ? 'Maint' : 'Ready' }}</button>
              </form>

              <form method="POST" action="{{ route('units.destroy', $u) }}" onsubmit="return confirm('Hapus unit ini?')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-50 hover:opacity-100">Hapus</button>
              </form>
            </div>
          </div>
        @empty
          <div class="px-4 py-8 text-center text-xs opacity-50">Belum ada unit.</div>
        @endforelse
      </div>
    </div>

    <!-- KOLOM VOUCHER PROMO -->
    <div class="lg:col-span-7 space-y-3">
      <div class="flex items-center justify-between">
        <h2 class="text-lg font-bold">Voucher Promo</h2>
        <button onclick="openVoucherModal()" class="btn btn-sm btn-primary rounded-full px-4 whitespace-nowrap">
          Buat Voucher
        </button>
      </div>

      <div class="bg-base-200 border border-base-300 rounded-2xl divide-y divide-base-300 overflow-hidden">
        @forelse($vouchers as $v)
          @php
            $branchText = $v->apply_all_branches
                ? 'Semua Cabang'
                : ($v->branches->pluck('name')->implode(', ') ?: 'Belum dipilih');
            $minTxt = $v->min_duration_hours ? "Min. {$v->min_duration_hours} jam" : 'Tanpa minimal sewa';
            $quotaTxt = $v->quota ? "Terpakai {$v->used_count}/{$v->quota}" : "Terpakai {$v->used_count} (tanpa batas)";
            $periodTxt = ($v->starts_at || $v->ends_at)
                ? ($v->starts_at?->format('d M Y') ?? '...').' s/d '.($v->ends_at?->format('d M Y') ?? '...')
                : 'Berlaku seterusnya';
            $editPayload = [
                'id' => $v->id,
                'action' => route('vouchers.update', $v),
                'code' => $v->code,
                'name' => $v->name,
                'discount_type' => $v->discount_type,
                'discount_value' => $v->discount_value,
                'max_discount' => $v->max_discount,
                'min_duration_hours' => $v->min_duration_hours,
                'quota' => $v->quota,
                'starts_at' => $v->starts_at?->toDateString(),
                'ends_at' => $v->ends_at?->toDateString(),
                'apply_all_branches' => $v->apply_all_branches,
                'branch_ids' => $v->branches->pluck('id')->all(),
            ];
          @endphp

          <div class="px-4 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1 min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span class="badge badge-sm badge-primary font-bold tracking-wide">{{ $v->code }}</span>
                <span class="text-sm font-bold">{{ $v->name }}</span>
              </div>
              <div class="text-xs font-medium">{{ $v->valueLabel() }} • {{ $minTxt }}</div>
              <div class="text-xs opacity-60">Cabang: {{ $branchText }} • {{ $quotaTxt }} • {{ $periodTxt }}</div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
              <form method="POST" action="{{ route('vouchers.toggle', $v) }}">
                @csrf @method('PATCH')
                <button type="submit" class="btn btn-xs rounded-full {{ $v->is_active ? 'btn-success' : 'btn-neutral' }}">
                  {{ $v->is_active ? 'Aktif' : 'Nonaktif' }}
                </button>
              </form>

              <button type="button" onclick='openVoucherModal(@json($editPayload))' class="btn btn-xs btn-ghost rounded-full">Edit</button>

              <form method="POST" action="{{ route('vouchers.destroy', $v) }}" onsubmit="return confirm('Hapus voucher {{ $v->code }}?')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-50 hover:opacity-100">Hapus</button>
              </form>
            </div>
          </div>
        @empty
          <div class="px-4 py-8 text-center text-xs opacity-50">Belum ada voucher promo.</div>
        @endforelse
      </div>
    </div>

  </div>

  <!-- MODAL BUAT / EDIT VOUCHER -->
  <dialog id="voucherModal" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box max-w-lg bg-base-200 border border-base-300 p-5 rounded-3xl">
      <div class="flex items-center justify-between mb-4">
        <h3 id="vfTitle" class="font-bold text-base">Buat Voucher Promo</h3>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      <form id="voucherForm" method="POST" action="{{ route('vouchers.store') }}" class="space-y-3.5">
        @csrf
        <input id="vfMethod" type="hidden" name="_method" value="POST" />

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="text-xs opacity-60 pl-1">Kode Voucher</label>
            <input id="vfCode" name="code" type="text" required placeholder="mis: MAHASISWA20" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5 uppercase font-bold" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Nama Promo</label>
            <input id="vfName" name="name" type="text" required placeholder="mis: Diskon Mahasiswa" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="text-xs opacity-60 pl-1">Jenis Diskon</label>
            <select id="vfType" name="discount_type" onchange="syncVoucherTypeUI()" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
              <option value="fixed">Potongan Harga (Rp)</option>
              <option value="percent">Diskon Persen (%)</option>
              <option value="free_duration">Gratis Durasi (Jam)</option>
            </select>
          </div>
          <div>
            <label id="vfValueLabel" class="text-xs opacity-60 pl-1">Nominal Potongan (Rp)</label>
            <input id="vfValue" name="discount_value" type="number" min="1" required placeholder="20000" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div id="vfMaxDiscWrap" class="hidden">
            <label class="text-xs opacity-60 pl-1">Maks. Potongan (Rp)</label>
            <input id="vfMaxDisc" name="max_discount" type="number" min="0" placeholder="50000" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Min. Sewa (Jam)</label>
            <input id="vfMinHours" name="min_duration_hours" type="number" min="0" placeholder="0 (bebas)" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Kuota Pemakaian</label>
            <input id="vfQuota" name="quota" type="number" min="1" placeholder="Tanpa batas" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="text-xs opacity-60 pl-1">Berlaku Mulai</label>
            <input id="vfStartsAt" name="starts_at" type="date" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
          <div>
            <label class="text-xs opacity-60 pl-1">Berlaku Sampai</label>
            <input id="vfEndsAt" name="ends_at" type="date" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
          </div>
        </div>

        <div class="bg-base-100 border border-base-300 rounded-2xl p-3.5 space-y-2.5">
          <div class="flex items-center justify-between">
            <span class="text-xs font-semibold">Berlaku di Cabang</span>
            @if(auth()->user()->isOwner())
              <label class="flex items-center gap-2 cursor-pointer text-xs">
                <input id="vfAllBranches" name="apply_all_branches" value="1" type="checkbox" onchange="syncBranchBoxState()" class="checkbox checkbox-xs checkbox-primary" />
                <span>Semua Cabang</span>
              </label>
            @endif
          </div>
          <div id="vfBranchCheckboxes" class="flex flex-wrap gap-2">
            @foreach($branches as $br)
              @php $locked = auth()->user()->isAdminToko() && auth()->user()->branch_id !== $br->id; @endphp
              <label class="flex items-center gap-2 px-3 py-1.5 rounded-full bg-base-200 border border-base-300 text-xs cursor-pointer {{ $locked ? 'opacity-40 pointer-events-none' : '' }}">
                <input type="checkbox" name="branch_ids[]" value="{{ $br->id }}" class="vf-branch-cb checkbox checkbox-xs checkbox-primary" {{ auth()->user()->branch_id === $br->id ? 'checked' : '' }} />
                <span>{{ $br->name }}</span>
              </label>
            @endforeach
          </div>
        </div>

        <div class="pt-2 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('voucherModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
          <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan Voucher</button>
        </div>
      </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
  </dialog>
@endsection

@push('scripts')
<script>
  const STORE_VOUCHER_URL = "{{ route('vouchers.store') }}";

  function openVoucherModal(data = null) {
    const form = document.getElementById('voucherForm');
    form.action = data ? data.action : STORE_VOUCHER_URL;
    document.getElementById('vfMethod').value = data ? 'PUT' : 'POST';
    document.getElementById('vfTitle').textContent = data ? `Edit Voucher ${data.code}` : 'Buat Voucher Promo';

    document.getElementById('vfCode').value = data?.code || '';
    document.getElementById('vfName').value = data?.name || '';
    document.getElementById('vfType').value = data?.discount_type || 'fixed';
    document.getElementById('vfValue').value = data?.discount_value || '';
    document.getElementById('vfMaxDisc').value = data?.max_discount || '';
    document.getElementById('vfMinHours').value = data?.min_duration_hours || '';
    document.getElementById('vfQuota').value = data?.quota || '';
    document.getElementById('vfStartsAt').value = data?.starts_at || '';
    document.getElementById('vfEndsAt').value = data?.ends_at || '';

    const allCb = document.getElementById('vfAllBranches');
    if (allCb) allCb.checked = Boolean(data?.apply_all_branches);

    const selected = data?.branch_ids || [];
    document.querySelectorAll('.vf-branch-cb').forEach(cb => {
      if (data) cb.checked = selected.includes(Number(cb.value));
    });

    syncVoucherTypeUI();
    syncBranchBoxState();
    document.getElementById('voucherModal').showModal();
  }

  function syncVoucherTypeUI() {
    const type = document.getElementById('vfType').value;
    const lbl = document.getElementById('vfValueLabel');
    const maxWrap = document.getElementById('vfMaxDiscWrap');
    if (type === 'fixed') {
      lbl.textContent = 'Nominal Potongan (Rp)';
      maxWrap.classList.add('hidden');
    } else if (type === 'percent') {
      lbl.textContent = 'Diskon (%)';
      maxWrap.classList.remove('hidden');
    } else {
      lbl.textContent = 'Gratis Durasi (Jam)';
      maxWrap.classList.add('hidden');
    }
  }

  function syncBranchBoxState() {
    const allCb = document.getElementById('vfAllBranches');
    if (!allCb) return;
    const wrap = document.getElementById('vfBranchCheckboxes');
    wrap.classList.toggle('opacity-40', allCb.checked);
    wrap.classList.toggle('pointer-events-none', allCb.checked);
  }
</script>
@endpush
