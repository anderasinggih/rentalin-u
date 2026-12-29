@extends('layouts.app')

@section('title', 'Catatan Keuangan — Rentalin')

@section('content')
  <section class="space-y-5">
    <div class="bg-base-200 border border-base-300 rounded-2xl grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-base-300 overflow-hidden">
      <div class="p-4">
        <div class="text-xs opacity-60">Pemasukan</div>
        <div class="text-xl sm:text-2xl font-bold text-success mt-0.5 whitespace-nowrap">Rp {{ number_format($totalIn, 0, ',', '.') }}</div>
      </div>
      <div class="p-4">
        <div class="text-xs opacity-60">Pengeluaran</div>
        <div class="text-xl sm:text-2xl font-bold text-error mt-0.5 whitespace-nowrap">Rp {{ number_format($totalOut, 0, ',', '.') }}</div>
      </div>
      <div class="p-4">
        <div class="text-xs opacity-60">Saldo</div>
        <div class="text-xl sm:text-2xl font-bold mt-0.5 whitespace-nowrap">Rp {{ number_format($net, 0, ',', '.') }}</div>
      </div>
    </div>

    @unless(auth()->user()->isSupervisor())
      <form method="POST" action="{{ route('finance.store') }}" class="flex flex-col sm:flex-row flex-wrap gap-2">
        @csrf
        <select name="type" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-36 font-medium">
          @if(auth()->user()->isOwner())<option value="income">Pemasukan</option>@endif
          <option value="expense">Pengeluaran</option>
        </select>

        @if(auth()->user()->isOwner() && $activeBranchId === null)
          <select name="branch_id" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-36">
            @foreach($branches as $br)
              <option value="{{ $br->id }}">{{ $br->name }}</option>
            @endforeach
          </select>
        @endif

        <input name="amount" type="number" min="1" step="500" required placeholder="Nominal (Rp)" class="input input-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-40 px-4" />
        <select name="payment_method" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-28">
          <option value="QRIS">QRIS</option>
          <option value="Tunai">Tunai</option>
          <option value="Transfer">Transfer</option>
        </select>
        <input name="note" type="text" required placeholder="Tulis catatan keuangan..." class="input input-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-auto sm:flex-1 min-w-0 px-4" />
        <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Simpan</button>
      </form>
    @endunless

    <div class="space-y-3">
      <div class="flex items-center gap-1">
        @foreach(['all' => 'Semua', 'income' => 'Pemasukan', 'expense' => 'Pengeluaran'] as $key => $label)
          <a href="{{ route('finance.index', ['type' => $key]) }}" class="btn btn-xs rounded-full {{ $typeFilter === $key ? 'btn-primary' : 'btn-ghost' }}">{{ $label }}</a>
        @endforeach
      </div>

      <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="table table-sm">
            <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
              <tr>
                <th>Tanggal</th>
                <th>Catatan</th>
                <th>Cabang</th>
                <th>Pencatat</th>
                <th>Metode</th>
                <th class="text-right">Nominal</th>
                @unless(auth()->user()->isSupervisor())<th></th>@endunless
              </tr>
            </thead>
            <tbody class="divide-y divide-base-300">
              @forelse($notes as $m)
                <tr>
                  <td class="text-xs opacity-70 whitespace-nowrap">{{ $m->trans_date->format('d M Y') }}</td>
                  <td class="text-sm font-medium min-w-[180px]">{{ $m->note }}</td>
                  <td class="text-xs opacity-75 whitespace-nowrap">{{ $m->branch?->name ?? '-' }}</td>
                  <td class="text-xs opacity-70 whitespace-nowrap">{{ $m->creator?->name ?? '-' }}</td>
                  <td class="text-xs opacity-75 whitespace-nowrap">{{ $m->payment_method }}</td>
                  <td class="text-right text-sm font-bold whitespace-nowrap {{ $m->type === 'income' ? 'text-success' : 'text-error' }}">
                    {{ $m->type === 'income' ? '+' : '-' }} Rp {{ number_format($m->amount, 0, ',', '.') }}
                  </td>
                  @unless(auth()->user()->isSupervisor())
                    <td class="text-right whitespace-nowrap">
                      <form method="POST" action="{{ route('finance.destroy', $m) }}" onsubmit="return confirm('Hapus catatan ini?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-xs btn-ghost rounded-full opacity-50 hover:opacity-100">Hapus</button>
                      </form>
                    </td>
                  @endunless
                </tr>
              @empty
                <tr><td colspan="{{ auth()->user()->isSupervisor() ? 6 : 7 }}" class="text-center py-8 text-xs opacity-50">Belum ada catatan keuangan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      <div>{{ $notes->links() }}</div>
    </div>
  </section>
@endsection
