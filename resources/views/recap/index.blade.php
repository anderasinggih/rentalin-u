@extends('layouts.app')

@section('title', 'Rekap — Rentalin')

@section('content')
  <section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      @if(auth()->user()->hasBranchScopeSwitcher())
        <div class="flex flex-wrap items-center gap-1.5">
          <a href="{{ route('recap.index', ['month' => $month, 'branch' => 'all']) }}"
             class="btn btn-sm rounded-full whitespace-nowrap {{ $activeBranchId === null ? 'btn-primary' : 'btn-ghost' }}">
            Semua Cabang
          </a>
          @foreach($branches as $br)
            <a href="{{ route('recap.index', ['month' => $month, 'branch' => $br->id]) }}"
               class="btn btn-sm rounded-full whitespace-nowrap {{ $activeBranchId === $br->id ? 'btn-primary' : 'btn-ghost' }}">
              {{ $br->name }}
            </a>
          @endforeach
        </div>
      @else
        <h1 class="text-lg font-bold">Rekap Cabang {{ auth()->user()->branch?->name }}</h1>
      @endif

      <form method="GET" action="{{ route('recap.index') }}">
        <input name="month" type="month" value="{{ $month }}" onchange="this.form.submit()" class="input input-sm bg-base-200 border border-base-300 rounded-full w-auto px-4" />
      </form>
    </div>

    <div class="bg-base-200 border border-base-300 rounded-2xl grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-base-300 overflow-hidden">
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Pesanan</div>
        <div class="text-lg sm:text-2xl font-bold mt-1 whitespace-nowrap">{{ $totalOrders }}</div>
        <div class="text-xs opacity-60 mt-1">{{ $activeOrders }} disewa, {{ $returnedOrders }} selesai</div>
      </div>
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Pemasukan</div>
        <div class="text-lg sm:text-2xl font-bold text-success mt-1 whitespace-nowrap">Rp {{ number_format($totalIn, 0, ',', '.') }}</div>
        <div class="text-xs opacity-60 mt-1 truncate">QRIS Rp {{ number_format($qrisIn, 0, ',', '.') }}</div>
      </div>
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Pengeluaran</div>
        <div class="text-lg sm:text-2xl font-bold text-error mt-1 whitespace-nowrap">Rp {{ number_format($totalOut, 0, ',', '.') }}</div>
        <div class="text-xs opacity-60 mt-1">{{ $expenseCount }} catatan keluar</div>
      </div>
      <div class="p-4 min-w-0">
        <div class="text-xs opacity-60">Kas Bersih</div>
        <div class="text-lg sm:text-2xl font-bold mt-1 whitespace-nowrap">Rp {{ number_format($net, 0, ',', '.') }}</div>
        <div class="text-xs opacity-60 mt-1">{{ $readyUnitsCount }} dari {{ $totalUnitsCount }} unit ready</div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
      @if(auth()->user()->hasBranchScopeSwitcher())
        <div class="lg:col-span-7 space-y-3">
          <div class="flex items-center justify-between">
            <h2 class="text-base font-bold">Rekap Per Cabang</h2>
            @if($activeBranchId !== null)
              <a href="{{ route('recap.index', ['month' => $month, 'branch' => 'all']) }}" class="btn btn-xs btn-ghost rounded-full">Tampilkan Semua Cabang</a>
            @endif
          </div>

          <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
            <div class="overflow-x-auto">
              <table class="table table-sm">
                <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
                  <tr>
                    <th>Cabang</th>
                    <th class="text-right">Pesanan</th>
                    <th class="text-right">Pemasukan</th>
                    <th class="text-right">Pengeluaran</th>
                    <th class="text-right">Bersih</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-base-300">
                  @foreach($branchComparison as $row)
                    @php $sel = $activeBranchId === $row['branch']->id; @endphp
                    <tr onclick="window.location='{{ route('recap.index', ['month' => $month, 'branch' => $sel ? 'all' : $row['branch']->id]) }}'" class="cursor-pointer hover:bg-base-100 {{ $sel ? 'bg-base-100 font-semibold' : '' }}">
                      <td class="text-sm">{{ $row['branch']->name }}</td>
                      <td class="text-right text-sm">{{ $row['orders'] }}</td>
                      <td class="text-right text-sm text-success whitespace-nowrap">Rp {{ number_format($row['income'], 0, ',', '.') }}</td>
                      <td class="text-right text-sm text-error whitespace-nowrap">Rp {{ number_format($row['expense'], 0, ',', '.') }}</td>
                      <td class="text-right text-sm font-bold whitespace-nowrap">Rp {{ number_format($row['net'], 0, ',', '.') }}</td>
                    </tr>
                  @endforeach
                </tbody>
                <tfoot class="bg-base-100 border-t border-base-300 font-bold">
                  <tr>
                    <td class="text-sm">Total Semua Cabang</td>
                    <td class="text-right text-sm">{{ $totalsAll['orders'] }}</td>
                    <td class="text-right text-sm text-success whitespace-nowrap">Rp {{ number_format($totalsAll['income'], 0, ',', '.') }}</td>
                    <td class="text-right text-sm text-error whitespace-nowrap">Rp {{ number_format($totalsAll['expense'], 0, ',', '.') }}</td>
                    <td class="text-right text-sm whitespace-nowrap">Rp {{ number_format($totalsAll['net'], 0, ',', '.') }}</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      @endif

      <div class="{{ auth()->user()->hasBranchScopeSwitcher() ? 'lg:col-span-5' : 'lg:col-span-12' }} space-y-3">
        <h2 class="text-base font-bold">Pemakaian Unit</h2>
        <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
          <div class="overflow-x-auto">
            <table class="table table-sm">
              <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
                <tr>
                  <th>Unit</th>
                  <th>Cabang</th>
                  <th class="text-right">Disewa</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-base-300">
                @forelse($units as $u)
                  <tr>
                    <td class="text-sm font-medium whitespace-nowrap">{{ $u->name }}</td>
                    <td class="text-xs opacity-70 whitespace-nowrap">{{ $u->branch?->name ?? '-' }}</td>
                    <td class="text-right text-sm font-semibold whitespace-nowrap">{{ $unitCounts->get($u->id, 0) }}x</td>
                  </tr>
                @empty
                  <tr><td colspan="3" class="text-center py-6 text-xs opacity-50">Belum ada unit.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </section>
@endsection
