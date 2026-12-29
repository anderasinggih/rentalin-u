@extends('layouts.app')

@section('title', 'Pengaturan — Rentalin')

@section('content')
  @php
    $isAdmin = auth()->user()->isAdministrator();
    $isOwner = auth()->user()->isOwner();
    $isReadOnly = auth()->user()->isSupervisor();
    $hasBranchFilter = auth()->user()->hasBranchScopeSwitcher();
    $isAllBranches = auth()->user()->hasAllBranches();
    $subTabs = [
      'unit' => 'Unit (' . $unitTotal . ')',
      'voucher' => 'Voucher Promo (' . $vouchers->count() . ')',
    ];
    if ($isOwner) {
      $subTabs['cabang'] = 'Cabang & Akun';
      $subTabs['qris'] = 'QRIS Pembayaran';
      $subTabs['absensi'] = 'Absensi';
    }
  @endphp

  <section class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h1 class="text-lg font-bold">Pengaturan</h1>
        <p class="text-xs opacity-60">
          @if($isOwner)
            Kelola unit, voucher promo, cabang, akun pengguna, dan QRIS statis toko.
          @elseif($isReadOnly)
            Lihat daftar unit dan voucher promo cabang yang dikelola (mode baca).
          @else
            Kelola daftar unit dan voucher promo Cabang {{ auth()->user()->branch?->name ?? '-' }}.
          @endif
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-1.5">
        @foreach($subTabs as $key => $label)
          <a href="{{ route('settings.index', ['tab' => $key]) }}"
             class="btn btn-sm rounded-full {{ $tab === $key ? 'btn-primary' : 'btn-secondary' }}">
            {{ $label }}
          </a>
        @endforeach
      </div>
    </div>

    {{-- TAB 1: UNIT --}}
    @if($tab === 'unit')
      <div class="max-w-4xl space-y-4">
        @unless($isReadOnly)
          <form method="POST" action="{{ route('units.store') }}" class="flex flex-col sm:flex-row flex-wrap gap-2">
            @csrf
            <input name="name" type="text" required placeholder="Nama HH (mis: iPhone 13 Pink #2)" class="input input-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-auto sm:flex-1 min-w-0 px-4" />
            @if($isOwner && $activeBranchId === null)
              <select name="branch_id" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40">
                @foreach($branches as $br)
                  <option value="{{ $br->id }}">{{ $br->name }}</option>
                @endforeach
              </select>
            @endif
            <input name="daily_rate" type="number" min="0" step="5000" placeholder="Tarif 24 jam (Rp)" class="input input-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40 px-4" />
            <input name="half_day_rate" type="number" min="0" step="5000" placeholder="Tarif 12 jam (Rp)" class="input input-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40 px-4" />
            <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Tambah Unit</button>
          </form>
          <p class="text-xs opacity-55 pl-1">Tarif 12 jam dikenakan untuk sewa sampai 12 jam. Kosongkan jika harga 12 jam mengikuti perhitungan otomatis dari tarif 24 jam.</p>
        @endunless

        <form method="GET" action="{{ route('settings.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2">
          <input type="hidden" name="tab" value="unit" />
          <input name="uq" value="{{ $unitSearch }}" type="search" placeholder="Cari nama unit..." class="input input-sm bg-base-200 border border-base-300 rounded-full flex-1 w-auto min-w-0 px-4" />
          @if($hasBranchFilter)
            <select name="ub" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40">
              <option value="">Semua Cabang</option>
              @foreach($branches as $br)
                <option value="{{ $br->id }}" {{ $unitBranch === $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
              @endforeach
            </select>
          @endif
          <select name="us" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40">
            @foreach(['all' => 'Semua Status', 'ready' => 'Ready', 'rented' => 'Sedang Disewa', 'maintenance' => 'Maintenance'] as $k => $l)
              <option value="{{ $k }}" {{ $unitStatus === $k ? 'selected' : '' }}>{{ $l }}</option>
            @endforeach
          </select>
          <button type="submit" class="btn btn-sm btn-secondary rounded-full px-4">Cari</button>
          @if($unitSearch !== '' || $unitStatus !== 'all' || $unitBranch !== null)
            <a href="{{ route('settings.index', ['tab' => 'unit']) }}" class="btn btn-sm btn-ghost rounded-full">Reset</a>
          @endif
        </form>

        <div class="bg-base-200 border border-base-300 rounded-2xl divide-y divide-base-300 overflow-hidden">
          @forelse($units as $u)
            @php $unitEditPayload = ['action' => route('units.update', $u), 'name' => $u->name, 'daily_rate' => $u->daily_rate, 'half_day_rate' => $u->half_day_rate]; @endphp
            <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
              <div class="min-w-0 space-y-1">
                <div class="flex items-center justify-between sm:justify-start gap-2">
                  <div class="text-sm font-medium truncate">{{ $u->name }}</div>
                  @if($u->status === 'maintenance')
                    <span class="badge badge-xs badge-neutral shrink-0 sm:hidden">Maintenance</span>
                  @elseif($u->bookings->isNotEmpty())
                    <span class="badge badge-xs badge-primary font-semibold shrink-0 sm:hidden">Disewa</span>
                  @else
                    <span class="badge badge-xs badge-success font-semibold shrink-0 sm:hidden">Ready</span>
                  @endif
                </div>
                <div class="text-xs opacity-60 leading-relaxed">
                  24 jam Rp {{ number_format($u->daily_rate, 0, ',', '.') }}
                  • 12 jam {{ $u->half_day_rate ? 'Rp '.number_format($u->half_day_rate, 0, ',', '.') : 'otomatis' }}
                  @if($activeBranchId === null && $u->branch)
                    • {{ $u->branch->name }}
                  @endif
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 pt-1 sm:pt-0 border-t border-base-300/60 sm:border-t-0">
                @if($u->status === 'maintenance')
                  <span class="hidden sm:inline-flex badge badge-xs badge-neutral">Maintenance</span>
                @elseif($u->bookings->isNotEmpty())
                  <span class="hidden sm:inline-flex badge badge-xs badge-primary font-semibold">Disewa</span>
                @else
                  <span class="hidden sm:inline-flex badge badge-xs badge-success font-semibold">Ready</span>
                @endif

                @unless($isReadOnly)
                  <button type="button" onclick='openUnitModal(@json($unitEditPayload))' class="btn btn-xs btn-secondary sm:btn-ghost rounded-full">Edit</button>

                  <form method="POST" action="{{ route('units.toggle', $u) }}">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-xs btn-secondary sm:btn-ghost rounded-full">{{ $u->status === 'ready' ? 'Set Maint' : 'Set Ready' }}</button>
                  </form>

                  <form method="POST" action="{{ route('units.destroy', $u) }}" onsubmit="return confirm('Hapus unit ini?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-xs btn-ghost rounded-full text-error/80 sm:text-current sm:opacity-50 hover:opacity-100">Hapus</button>
                  </form>
                @endunless
              </div>
            </div>
          @empty
            <div class="px-4 py-8 text-center text-xs opacity-50">Tidak ada unit{{ ($unitSearch !== '' || $unitStatus !== 'all' || $unitBranch !== null) ? ' yang cocok dengan filter' : '' }}.</div>
          @endforelse
        </div>
      </div>

      @unless($isReadOnly)
        <dialog id="unitModal" class="modal modal-bottom sm:modal-middle">
        <div class="modal-box max-w-sm bg-base-200 border border-base-300 p-5 rounded-3xl">
          <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-base">Edit Unit</h3>
            <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
          </div>
          <form id="unitForm" method="POST" action="" class="space-y-3">
            @csrf @method('PUT')
            <div>
              <label class="text-xs opacity-60 pl-1">Nama Unit</label>
              <input id="ueName" name="name" type="text" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
            </div>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="text-xs opacity-60 pl-1">Tarif 24 Jam (Rp)</label>
                <input id="ueRate" name="daily_rate" type="number" min="0" step="5000" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
              </div>
              <div>
                <label class="text-xs opacity-60 pl-1">Tarif 12 Jam (Rp)</label>
                <input id="ueRate12" name="half_day_rate" type="number" min="0" step="5000" placeholder="Otomatis" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
              </div>
            </div>
            <div class="pt-2 flex justify-end gap-2">
              <button type="button" onclick="document.getElementById('unitModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan</button>
            </div>
          </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
      </dialog>
      @endunless
    @endif

    {{-- TAB 2: VOUCHER PROMO --}}
    @if($tab === 'voucher')
      <div class="max-w-4xl space-y-4">
        <div class="flex items-center justify-between">
          <div class="text-xs opacity-60">Voucher dapat dibatasi per cabang, durasi sewa minimal, kuota, dan periode aktif.</div>
          @unless($isReadOnly)
            <button type="button" onclick="openVoucherModal()" class="btn btn-sm btn-primary rounded-full px-4">
              Buat Voucher
            </button>
          @endunless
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
                  'is_multiple' => $v->is_multiple,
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

              @if(! $isReadOnly && ($isAllBranches || ! $v->apply_all_branches))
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
              @endif
            </div>
          @empty
            <div class="px-4 py-8 text-center text-xs opacity-50">Belum ada voucher promo.</div>
          @endforelse
        </div>
      </div>

      @unless($isReadOnly)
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

            <div class="bg-base-100 border border-base-300 rounded-2xl p-3.5 space-y-1.5">
              <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold">
                <input id="vfMultiple" name="is_multiple" value="1" type="checkbox" class="checkbox checkbox-xs checkbox-primary" />
                <span>Berlaku kelipatan durasi</span>
              </label>
              <p class="text-[11px] opacity-60">Potongan harga dihitung per minimal sewa (atau 24 jam). Gratis durasi berlaku tiap kelipatan minimal sewa + durasi gratis.</p>
            </div>

            <div class="bg-base-100 border border-base-300 rounded-2xl p-3.5 space-y-2.5">
              <div class="flex items-center justify-between">
                <span class="text-xs font-semibold">Berlaku di Cabang</span>
                @if($isAllBranches)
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
      @endunless
    @endif

    {{-- TAB 3: CABANG & AKUN (OWNER ONLY) --}}
    @if($tab === 'cabang' && $isOwner)
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
        <!-- Daftar & Tambah Cabang -->
        <div class="lg:col-span-5 space-y-3">
          <h2 class="text-base font-bold">Cabang Toko</h2>

          @if($isAdmin)
            <form method="POST" action="{{ route('branches.store') }}" class="flex flex-wrap sm:flex-nowrap gap-2">
              @csrf
              <input name="name" type="text" required placeholder="Nama cabang baru (mis: Semarang)" class="input input-sm bg-base-200 border border-base-300 rounded-full flex-1 w-auto min-w-0 px-4" />
              <input name="code" type="text" required maxlength="16" placeholder="Kode" class="input input-sm bg-base-200 border border-base-300 rounded-full w-24 uppercase px-3" />
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-4">Tambah</button>
            </form>
          @endif

          <div class="bg-base-200 border border-base-300 rounded-2xl divide-y divide-base-300 overflow-hidden">
            @forelse($branches as $br)
              @php $branchEditPayload = ['action' => route('branches.update', $br), 'name' => $br->name, 'code' => $br->code]; @endphp
              <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <div class="min-w-0">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-sm truncate">{{ $br->name }}</span>
                    <span class="badge badge-xs badge-neutral font-semibold">{{ $br->code }}</span>
                    @unless($br->is_active)
                      <span class="badge badge-xs badge-error font-semibold">Nonaktif</span>
                    @endunless
                  </div>
                  <div class="text-xs opacity-55 mt-0.5">
                    {{ $br->units_count ?? 0 }} unit • {{ $br->bookings_count ?? 0 }} pesanan • {{ $br->users_count ?? 0 }} akun
                  </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 pt-1 sm:pt-0 border-t border-base-300/60 sm:border-t-0">
                <button type="button" onclick='openBranchModal(@json($branchEditPayload))' class="btn btn-xs btn-ghost rounded-full">Edit</button>
                @if($isAdmin)
                  <form method="POST" action="{{ route('branches.toggle', $br) }}">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-xs rounded-full {{ $br->is_active ? 'btn-ghost' : 'btn-success' }}">{{ $br->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                  </form>
                  @if($branches->count() > 1)
                    <form method="POST" action="{{ route('branches.destroy', $br) }}" onsubmit="return confirm('Hapus cabang {{ $br->name }} beserta unit, pesanan, catatan keuangan, dan akun admin cabangnya?')">
                      @csrf @method('DELETE')
                      <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-55 hover:opacity-100 hover:text-error">Hapus</button>
                    </form>
                  @endif
                @endif
                </div>
              </div>
            @empty
              <div class="px-4 py-6 text-center text-xs opacity-50">Belum ada cabang.</div>
            @endforelse
          </div>
        </div>

        <!-- Daftar & Buat Akun -->
        <div class="lg:col-span-7 space-y-3">
          <h2 class="text-base font-bold">Akun Pengguna</h2>

          <form method="POST" action="{{ route('users.store') }}" class="bg-base-200 border border-base-300 rounded-2xl p-4 space-y-3">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <div>
                <label class="text-xs opacity-60 pl-1">Nama Pengguna</label>
                <input name="name" type="text" required placeholder="Nama lengkap" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5 px-3.5" />
              </div>
              <div>
                <label class="text-xs opacity-60 pl-1">Email Login</label>
                <input name="email" type="email" required placeholder="nama@rentalin.test" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5 px-3.5" />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div>
                <label class="text-xs opacity-60 pl-1">Password</label>
                <input name="password" type="password" required minlength="6" placeholder="Min. 6 karakter" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5 px-3.5" />
              </div>
              <div>
                <label class="text-xs opacity-60 pl-1">Role</label>
                <select id="newUserRole" name="role" onchange="syncNewUserRole()" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
                  <option value="admin_toko">Admin Toko</option>
                  <option value="supervisor">Supervisor (Read-Only)</option>
                  @if($isAllBranches)
                    <option value="owner">Owner</option>
                  @endif
                  @if($isAdmin)
                    <option value="administrator">Administrator</option>
                  @endif
                </select>
              </div>
              <div id="newUserSingleWrap">
                <label class="text-xs opacity-60 pl-1">Akses Cabang</label>
                <select id="newUserBranchSel" name="branch_id" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
                  @foreach($branches as $br)
                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                  @endforeach
                </select>
              </div>
            </div>

            <div id="newUserOwnerBranchesWrap" class="hidden bg-base-100 border border-base-300 rounded-2xl p-3 space-y-2">
              <div class="flex items-center justify-between">
                <span class="text-xs font-semibold">Cabang yang Dikelola</span>
                @if($isAllBranches)
                  <label class="flex items-center gap-2 cursor-pointer text-xs">
                    <input id="newUserAllBranches" name="all_branches" value="1" type="checkbox" onchange="syncNewOwnerAll()" class="checkbox checkbox-xs checkbox-primary" />
                    <span>Semua Cabang</span>
                  </label>
                @endif
              </div>
              <div id="newUserOwnerBranchList" class="flex flex-wrap gap-2">
                @foreach($branches as $br)
                  <label class="flex items-center gap-2 px-3 py-1.5 rounded-full bg-base-200 border border-base-300 text-xs cursor-pointer">
                    <input type="checkbox" name="branch_ids[]" value="{{ $br->id }}" class="checkbox checkbox-xs checkbox-primary" />
                    <span>{{ $br->name }}</span>
                  </label>
                @endforeach
              </div>
            </div>

            <div class="flex justify-end pt-1">
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Buat Akun</button>
            </div>
          </form>

          <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
            <div class="overflow-x-auto">
              <table class="table table-sm">
                <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
                  <tr>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Cabang</th>
                    <th class="text-right"></th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-base-300">
                  @foreach($users as $u)
                    @php
                      $scopeLabel = $u->hasAllBranches()
                          ? 'Semua Cabang'
                          : (($u->isOwner() || $u->isSupervisor()) ? ($u->branches->pluck('name')->implode(', ') ?: 'Belum diatur') : ($u->branch?->name ?? '-'));
                      $roleBadge = match ($u->role) {
                          'administrator' => 'badge-warning',
                          'owner' => 'badge-primary',
                          'supervisor' => 'badge-info',
                          default => 'badge-neutral',
                      };
                      $userEditPayload = [
                          'action' => route('users.update', $u),
                          'name' => $u->name,
                          'email' => $u->email,
                          'role' => $u->role,
                          'branch_id' => $u->branch_id,
                          'all_branches' => $u->all_branches,
                          'branch_ids' => $u->branches->pluck('id')->all(),
                          'is_self' => $u->id === auth()->id(),
                      ];
                    @endphp
                    <tr>
                      <td class="text-sm font-medium whitespace-nowrap">{{ $u->name }}</td>
                      <td class="text-xs opacity-75 whitespace-nowrap">{{ $u->email }}</td>
                      <td class="whitespace-nowrap">
                        <span class="badge badge-xs {{ $roleBadge }} font-semibold">
                          {{ $u->roleLabel() }}
                        </span>
                      </td>
                      <td class="text-xs opacity-75">{{ $scopeLabel }}</td>
                      <td class="text-right whitespace-nowrap">
                        <div class="inline-flex items-center gap-1">
                          @if(($isAdmin || ! $u->isAdministrator()) && ($isAllBranches || ! $u->isOwner()))
                            <button type="button" onclick='openUserModal(@json($userEditPayload))' class="btn btn-xs btn-ghost rounded-full">Edit</button>
                          @endif
                          @if($u->id !== auth()->id() && ($isAdmin || ! $u->isAdministrator()) && ($isAllBranches || ! $u->isOwner()))
                            <form method="POST" action="{{ route('users.destroy', $u) }}" onsubmit="return confirm('Hapus akun {{ $u->name }} ({{ $u->email }})?')">
                              @csrf @method('DELETE')
                              <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-55 hover:opacity-100 hover:text-error">Hapus</button>
                            </form>
                          @endif
                        </div>
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    @endif

    @if($tab === 'cabang' && $isOwner)
      <dialog id="branchModal" class="modal modal-bottom sm:modal-middle">
        <div class="modal-box max-w-sm bg-base-200 border border-base-300 p-5 rounded-3xl">
          <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-base">Edit Cabang</h3>
            <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
          </div>
          <form id="branchForm" method="POST" action="" class="space-y-3">
            @csrf @method('PUT')
            <div>
              <label class="text-xs opacity-60 pl-1">Nama Cabang</label>
              <input id="bcName" name="name" type="text" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
            </div>
            <div>
              <label class="text-xs opacity-60 pl-1">Kode</label>
              <input id="bcCode" name="code" type="text" required maxlength="16" class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5 uppercase" />
            </div>
            <div class="pt-2 flex justify-end gap-2">
              <button type="button" onclick="document.getElementById('branchModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan</button>
            </div>
          </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
      </dialog>

      <dialog id="userModal" class="modal modal-bottom sm:modal-middle">
        <div class="modal-box max-w-md bg-base-200 border border-base-300 p-5 rounded-3xl">
          <div class="flex items-center justify-between mb-4">
            <h3 id="euTitle" class="font-bold text-base">Edit Akun</h3>
            <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
          </div>
          <form id="userForm" method="POST" action="" class="space-y-3">
            @csrf @method('PUT')
            <div>
              <label class="text-xs opacity-60 pl-1">Nama Pengguna</label>
              <input id="euName" name="name" type="text" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5" />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <div>
                <label class="text-xs opacity-60 pl-1">Role</label>
                <input type="hidden" id="euRoleFallback" name="role" value="owner" disabled />
                <select id="euRole" name="role" onchange="syncEditUserRole()" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
                  <option value="admin_toko">Admin Toko</option>
                  <option value="supervisor">Supervisor (Read-Only)</option>
                  @if($isAllBranches)
                    <option value="owner">Owner</option>
                  @endif
                  @if($isAdmin)
                    <option value="administrator">Administrator</option>
                  @endif
                </select>
              </div>
              <div id="euSingleWrap">
                <label class="text-xs opacity-60 pl-1">Akses Cabang</label>
                <select id="euBranch" name="branch_id" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full mt-0.5">
                  @foreach($branches as $br)
                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            <div id="euOwnerBranchesWrap" class="hidden bg-base-100 border border-base-300 rounded-2xl p-3 space-y-2">
              <div class="flex items-center justify-between">
                <span class="text-xs font-semibold">Cabang yang Dikelola</span>
                @if($isAllBranches)
                  <label class="flex items-center gap-2 cursor-pointer text-xs">
                    <input id="euAllBranches" name="all_branches" value="1" type="checkbox" onchange="syncEditOwnerAll()" class="checkbox checkbox-xs checkbox-primary" />
                    <span>Semua Cabang</span>
                  </label>
                @endif
              </div>
              <div id="euOwnerBranchList" class="flex flex-wrap gap-2">
                @foreach($branches as $br)
                  <label class="flex items-center gap-2 px-3 py-1.5 rounded-full bg-base-200 border border-base-300 text-xs cursor-pointer">
                    <input type="checkbox" name="branch_ids[]" value="{{ $br->id }}" class="eu-branch-cb checkbox checkbox-xs checkbox-primary" />
                    <span>{{ $br->name }}</span>
                  </label>
                @endforeach
              </div>
            </div>
            <div class="pt-2 flex justify-end gap-2">
              <button type="button" onclick="document.getElementById('userModal').close()" class="btn btn-sm btn-ghost rounded-full">Batal</button>
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan</button>
            </div>
          </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
      </dialog>
    @endif

    {{-- TAB 4: QRIS PER CABANG (OWNER ONLY) --}}
    @if($tab === 'qris' && $isOwner)
      <div class="max-w-2xl space-y-4">
        <div class="bg-base-200 border border-base-300 rounded-2xl divide-y divide-base-300 overflow-hidden">
          @foreach($qrisBranches as $row)
            <div class="px-4 py-3 flex items-center justify-between gap-3">
              <div class="min-w-0">
                <div class="text-sm font-medium">{{ $row['branch']->name }}</div>
                @if($row['ready'])
                  <div class="text-xs text-success">Aktif • {{ $row['merchant'] ?? '-' }}</div>
                @else
                  <div class="text-xs text-warning">Belum diatur</div>
                @endif
              </div>
              @if($row['ready'])
                <form method="POST" action="{{ route('settings.qris.destroy', $row['branch']) }}" onsubmit="return confirm('Hapus QRIS cabang {{ $row['branch']->name }}?')">
                  @csrf @method('DELETE')
                  <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-60 hover:opacity-100 hover:text-error">Hapus</button>
                </form>
              @endif
            </div>
          @endforeach
        </div>

        <div class="bg-base-200 border border-base-300 rounded-2xl p-4 space-y-4">
          <div class="text-sm font-bold">Upload / Ganti QRIS Statis</div>

          <div class="space-y-1.5">
            <label for="qrisBranch" class="text-xs opacity-65 pl-1">Untuk cabang</label>
            <select id="qrisBranch" form="qrisForm" name="branch_id" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full">
              @foreach($branches as $br)
                <option value="{{ $br->id }}" {{ (string) old('branch_id', $activeBranchId) === (string) $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="space-y-1.5">
            <label for="qrisFile" class="text-xs opacity-65 pl-1">Gambar QRIS statis (foto atau screenshot)</label>
            <input id="qrisFile" type="file" accept="image/*" class="file-input file-input-sm bg-base-100 border border-base-300 rounded-xl w-full" />
            <p id="qrisDecodeMsg" class="text-xs opacity-65 pl-1"></p>
            <canvas id="qrisCanvas" class="hidden"></canvas>
          </div>

          <form id="qrisForm" method="POST" action="{{ route('settings.qris') }}" class="space-y-2">
            @csrf
            <label for="qrisPayload" class="text-xs opacity-65 pl-1">Kode QRIS (terisi otomatis setelah upload, atau tempel manual)</label>
            <textarea id="qrisPayload" name="qris_payload" rows="4" required placeholder="000201010211..." class="textarea bg-base-100 border border-base-300 rounded-2xl w-full text-xs">{{ old('qris_payload') }}</textarea>
            <div class="flex justify-end">
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan QRIS Cabang</button>
            </div>
          </form>
        </div>

        <div class="text-xs opacity-60 space-y-1 leading-relaxed">
          <div>Setiap cabang punya QRIS sendiri, jadi pembayaran tiap cabang masuk ke rekening/merchant masing-masing.</div>
          <div>Pastikan dana sudah masuk di mutasi atau aplikasi merchant QRIS cabang tersebut sebelum menekan ACC.</div>
        </div>
      </div>
    @endif

    {{-- TAB 5: PENGATURAN ABSENSI (OWNER ONLY) --}}
    @if($tab === 'absensi' && $isOwner)
      <div class="max-w-3xl space-y-5">
        <form method="POST" action="{{ route('settings.attendance') }}" class="space-y-4">
          @csrf
          <div class="bg-base-200 border border-base-300 rounded-2xl p-4 space-y-3">
            <div class="text-sm font-semibold">Jam Kerja Default &amp; Spreadsheet Webhook</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="text-xs opacity-65 block mb-1">Jam Masuk Default</label>
                <input type="time" name="default_in" required value="{{ old('default_in', $attendanceDefaultIn) }}"
                  class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full">
              </div>
              <div>
                <label class="text-xs opacity-65 block mb-1">Jam Pulang Default</label>
                <input type="time" name="default_out" required value="{{ old('default_out', $attendanceDefaultOut) }}"
                  class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full">
              </div>
            </div>

            <div>
              <label class="text-xs opacity-65 block mb-1">URL Google Apps Script (Web App)</label>
              <input type="url" name="apps_script_url" value="{{ old('apps_script_url', $attendanceAppsScriptUrl) }}"
                placeholder="https://script.google.com/macros/s/.../exec"
                class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full">
              <p class="text-[11px] opacity-55 mt-1">Tanpa toleransi keterlambatan. Foto selfie &amp; data koordinat langsung masuk ke Google Drive dan Google Spreadsheet milikmu.</p>
            </div>
          </div>

          <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
            <div class="px-4 py-3 border-b border-base-300">
              <div class="text-sm font-semibold">Custom Jam Per Orang (Opsional)</div>
              <p class="text-[11px] opacity-60">Kosongkan bila mengikuti jam default ({{ $attendanceDefaultIn }} – {{ $attendanceDefaultOut }}).</p>
            </div>
            <div class="divide-y divide-base-300">
              @foreach($users as $u)
                <div class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div class="min-w-0">
                    <div class="text-sm font-medium truncate">{{ $u->name }}</div>
                    <div class="text-[11px] opacity-55">{{ $u->roleLabel() }}</div>
                  </div>
                  <div class="flex items-center gap-2 shrink-0">
                    <input type="time" name="user_in[{{ $u->id }}]" value="{{ $u->attendance_in_time }}"
                      class="input input-xs bg-base-100 border border-base-300 rounded-lg w-28" title="Jam Masuk Custom">
                    <span class="text-xs opacity-50">–</span>
                    <input type="time" name="user_out[{{ $u->id }}]" value="{{ $u->attendance_out_time }}"
                      class="input input-xs bg-base-100 border border-base-300 rounded-lg w-28" title="Jam Pulang Custom">
                  </div>
                </div>
              @endforeach
            </div>
          </div>

          <div class="flex justify-end">
            <button type="submit" class="btn btn-sm btn-primary rounded-full px-6">Simpan Pengaturan Absensi</button>
          </div>
        </form>

        <details class="bg-base-200 border border-base-300 rounded-2xl p-4 text-xs space-y-3">
          <summary class="cursor-pointer font-semibold text-sm">Panduan &amp; Kode Google Apps Script (Copy-Paste)</summary>
          <ol class="list-decimal pl-4 space-y-1 opacity-80">
            <li>Buka Google Spreadsheet untuk rekap absensi, lalu klik menu <strong>Extensions → Apps Script</strong>.</li>
            <li>Hapus isi kode lama, tempel kode di bawah ini, lalu tekan Save.</li>
            <li>Klik <strong>Deploy → New deployment → Type: Web app</strong> (<em>Execute as: Me</em>, <em>Who has access: Anyone</em>).</li>
            <li>Salin Web App URL yang muncul lalu tempel ke kolom <strong>URL Google Apps Script</strong> di atas dan klik Simpan.</li>
          </ol>
          <textarea readonly rows="16" onclick="this.select()" class="textarea textarea-bordered w-full bg-base-100 font-mono text-[11px] leading-relaxed">function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    var ss = SpreadsheetApp.getActiveSpreadsheet();
    var sheet = ss.getSheetByName('Absensi') || ss.insertSheet('Absensi');

    if (sheet.getLastRow() === 0) {
      sheet.appendRow([
        'Tanggal', 'Cabang', 'Nama', 'Role', 'Tipe', 'Jadwal',
        'Aktual', 'Status (Tanpa Toleransi)', 'Selisih (Menit)',
        'Koordinat', 'Google Maps', 'Lokasi', 'Link Foto', 'Preview'
      ]);
      sheet.setFrozenRows(1);
    }

    var photoUrl = '';
    var previewFormula = '';
    if (data.photo_base64) {
      var folders = DriveApp.getFoldersByName('Absensi Rentalin');
      var folder = folders.hasNext() ? folders.next() : DriveApp.createFolder('Absensi Rentalin');
      var bytes = Utilities.base64Decode(data.photo_base64);
      var blob = Utilities.newBlob(bytes, 'image/jpeg', data.photo_filename || ('absen_' + Date.now() + '.jpg'));
      var file = folder.createFile(blob);
      file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
      photoUrl = file.getUrl();
      previewFormula = '=IMAGE("https://drive.google.com/uc?export=view&id=' + file.getId() + '")';
    }

    var row = [
      data.work_date || '',
      data.branch || '',
      data.user_name || '',
      data.user_role || '',
      data.type || '',
      data.scheduled_time || '',
      data.actual_time || '',
      data.status_label || '',
      data.diff_minutes || 0,
      (data.latitude || '') + ', ' + (data.longitude || ''),
      data.maps_url || '',
      data.location_text || '',
      photoUrl,
      previewFormula
    ];

    sheet.appendRow(row);
    sheet.setRowHeight(sheet.getLastRow(), 72);

    return ContentService
      .createTextOutput(JSON.stringify({ ok: true, photo_url: photoUrl }))
      .setMimeType(ContentService.MimeType.JSON);
  } catch (err) {
    return ContentService
      .createTextOutput(JSON.stringify({ ok: false, error: err.message }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}</textarea>
        </details>
      </div>
    @endif
  </section>
@endsection

@unless($isReadOnly)
@push('scripts')
<script>
  const STORE_VOUCHER_URL = "{{ route('vouchers.store') }}";

  function openVoucherModal(data = null) {
    const modal = document.getElementById('voucherModal');
    if (!modal) return;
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

    const multCb = document.getElementById('vfMultiple');
    if (multCb) multCb.checked = Boolean(data?.is_multiple);

    const selected = data?.branch_ids || [];
    document.querySelectorAll('.vf-branch-cb').forEach(cb => {
      if (data) cb.checked = selected.includes(Number(cb.value));
    });

    syncVoucherTypeUI();
    syncBranchBoxState();
    modal.showModal();
  }

  function syncNewUserRole() {
    const roleEl = document.getElementById('newUserRole');
    if (!roleEl) return;
    const role = roleEl.value;
    const single = document.getElementById('newUserSingleWrap');
    const multi = document.getElementById('newUserOwnerBranchesWrap');
    if (single) single.classList.toggle('hidden', role !== 'admin_toko');
    if (multi) multi.classList.toggle('hidden', role !== 'owner' && role !== 'supervisor');
  }

  function syncNewOwnerAll() {
    const allCb = document.getElementById('newUserAllBranches');
    const list = document.getElementById('newUserOwnerBranchList');
    if (!allCb || !list) return;
    list.classList.toggle('opacity-40', allCb.checked);
    list.classList.toggle('pointer-events-none', allCb.checked);
  }

  function openUserModal(data) {
    document.getElementById('userForm').action = data.action;
    document.getElementById('euTitle').textContent = `Edit Akun (${data.email})`;
    document.getElementById('euName').value = data.name;
    const roleEl = document.getElementById('euRole');
    const fb = document.getElementById('euRoleFallback');
    roleEl.value = data.role;
    roleEl.disabled = Boolean(data.is_self);
    if (fb) { fb.disabled = !data.is_self; fb.value = data.role; }
    if (data.branch_id) document.getElementById('euBranch').value = String(data.branch_id);

    const allCb = document.getElementById('euAllBranches');
    if (allCb) allCb.checked = Boolean(data.all_branches);

    const selected = data.branch_ids || [];
    document.querySelectorAll('.eu-branch-cb').forEach(cb => {
      cb.checked = selected.includes(Number(cb.value));
    });

    syncEditUserRole();
    syncEditOwnerAll();
    document.getElementById('userModal').showModal();
  }

  function syncEditUserRole() {
    const roleEl = document.getElementById('euRole');
    if (!roleEl) return;
    const role = roleEl.value;
    const single = document.getElementById('euSingleWrap');
    const multi = document.getElementById('euOwnerBranchesWrap');
    if (single) single.classList.toggle('hidden', role !== 'admin_toko');
    if (multi) multi.classList.toggle('hidden', role !== 'owner' && role !== 'supervisor');
  }

  function syncEditOwnerAll() {
    const allCb = document.getElementById('euAllBranches');
    const list = document.getElementById('euOwnerBranchList');
    if (!allCb || !list) return;
    list.classList.toggle('opacity-40', allCb.checked);
    list.classList.toggle('pointer-events-none', allCb.checked);
  }

  function openUnitModal(data) {
    document.getElementById('unitForm').action = data.action;
    document.getElementById('ueName').value = data.name;
    document.getElementById('ueRate').value = data.daily_rate;
    document.getElementById('ueRate12').value = data.half_day_rate || '';
    document.getElementById('unitModal').showModal();
  }

  function openBranchModal(data) {
    document.getElementById('branchForm').action = data.action;
    document.getElementById('bcName').value = data.name;
    document.getElementById('bcCode').value = data.code;
    document.getElementById('branchModal').showModal();
  }

  function syncVoucherTypeUI() {
    const typeEl = document.getElementById('vfType');
    if (!typeEl) return;
    const type = typeEl.value;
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

  const qrisFileInput = document.getElementById('qrisFile');
  if (qrisFileInput) {
    qrisFileInput.addEventListener('change', (e) => {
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
  }
</script>
@endpush
@endunless
