@extends('layouts.app')

@section('title', 'Aktivitas — Rentalin')

@section('content')
  <section class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h1 class="text-lg font-bold">Aktivitas</h1>
        <p class="text-xs opacity-60">
          {{ auth()->user()->hasBranchScopeSwitcher() ? 'Riwayat aktivitas cabang yang dikelola' : 'Riwayat aktivitas Cabang ' . (auth()->user()->branch?->name ?? '') }}
        </p>
      </div>

      <form method="GET" action="{{ route('activity.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full sm:w-auto">
        @if(auth()->user()->hasBranchScopeSwitcher())
          <select name="branch" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full w-full sm:w-44">
            <option value="all" {{ $branchFilter === 'all' || $branchFilter === null ? 'selected' : '' }}>Semua Cabang</option>
            @foreach($branches as $br)
              <option value="{{ $br->id }}" {{ (string) $branchFilter === (string) $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
            @endforeach
          </select>
        @endif

        <input name="q" value="{{ $search }}" type="search" placeholder="Cari aktivitas, user, unit, penyewa..." class="input input-sm bg-base-200 border border-base-300 rounded-full flex-1 sm:w-72 min-w-0 px-4" />
        <button type="submit" class="btn btn-sm btn-primary rounded-full px-4">Cari</button>
      </form>
    </div>

    <div class="bg-base-200 border border-base-300 rounded-2xl overflow-hidden">
      <div class="overflow-x-auto">
        <table class="table table-sm">
          <thead class="bg-base-100 border-b border-base-300 text-xs opacity-70">
            <tr>
              <th>Waktu</th>
              <th>Pengguna</th>
              <th>Cabang</th>
              <th>Aktivitas</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-base-300">
            @forelse($logs as $log)
              <tr>
                <td class="text-xs opacity-70 whitespace-nowrap">{{ $log->created_at?->format('d M Y, H:i') }}</td>
                <td class="text-sm font-medium whitespace-nowrap">{{ $log->user?->name ?? 'Sistem' }}</td>
                <td class="text-xs opacity-75 whitespace-nowrap">{{ $log->branch?->name ?? 'Semua Cabang' }}</td>
                <td class="text-sm">{{ $log->description }}</td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="text-center py-8 text-xs opacity-50">Belum ada catatan aktivitas.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <div>{{ $logs->links() }}</div>
  </section>
@endsection
