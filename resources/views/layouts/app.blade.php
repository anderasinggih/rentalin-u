<!DOCTYPE html>
<html lang="id" translate="no" class="notranslate" data-theme="rentalin-dark">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <meta name="theme-color" content="#0a0a0c" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
  <meta name="apple-mobile-web-app-title" content="Rentalin" />
  <title>@yield('title', 'Rentalin')</title>

  <link rel="manifest" href="/manifest.webmanifest" />
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-base-100 text-base-content min-h-screen pb-24 md:pb-12">

  <!-- TOP HEADER (Minimal di Mobile anti-overflow, Lengkap di Desktop) -->
  <header class="sticky top-0 z-30 bg-base-100 border-b border-base-300 no-print">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-2">
      <!-- Left: Brand (+ Branch subtitle on mobile, Nav links on desktop) -->
      <div class="flex items-center gap-4 min-w-0">
        <a href="{{ route('bookings.index') }}" class="leading-tight min-w-0">
          <div class="font-bold text-base sm:text-lg tracking-tight whitespace-nowrap">Rentalin</div>
          <div class="md:hidden text-[11px] opacity-60 truncate">
            @if(auth()->user()->isOwner())
              {{ $navActiveBranchId ? ($navBranches->firstWhere('id', $navActiveBranchId)?->name ?? 'Cabang') : 'Semua Cabang' }}
            @else
              {{ auth()->user()->branch?->name ?? '-' }}
            @endif
          </div>
        </a>

        <nav class="hidden md:flex items-center gap-1">
          <a href="{{ route('bookings.index') }}" class="btn btn-sm rounded-full whitespace-nowrap {{ request()->routeIs('bookings.*') ? 'btn-primary' : 'btn-ghost' }}">Pesanan</a>
          <a href="{{ route('catalog.index') }}" class="btn btn-sm rounded-full whitespace-nowrap {{ request()->routeIs('catalog.*') ? 'btn-primary' : 'btn-ghost' }}">Unit &amp; Voucher</a>
          <a href="{{ route('finance.index') }}" class="btn btn-sm rounded-full whitespace-nowrap {{ request()->routeIs('finance.*') ? 'btn-primary' : 'btn-ghost' }}">Keuangan</a>
          <a href="{{ route('recap.index') }}" class="btn btn-sm rounded-full whitespace-nowrap {{ request()->routeIs('recap.*') ? 'btn-primary' : 'btn-ghost' }}">Rekap</a>
          <a href="{{ route('activity.index') }}" class="btn btn-sm rounded-full whitespace-nowrap {{ request()->routeIs('activity.*') ? 'btn-primary' : 'btn-ghost' }}">Aktivitas</a>
        </nav>
      </div>

      <!-- Right Controls -->
      <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
        <!-- Desktop-only Branch Switcher & Cabang/Akun -->
        <div class="hidden md:flex items-center gap-1.5">
          @if(auth()->user()->isOwner())
            <form method="POST" action="{{ route('owner.switch-branch') }}">
              @csrf
              <select name="branch_id" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full font-medium w-36">
                <option value="all" {{ $navActiveBranchId === null ? 'selected' : '' }}>Semua Cabang</option>
                @foreach($navBranches as $br)
                  <option value="{{ $br->id }}" {{ $navActiveBranchId === $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
                @endforeach
              </select>
            </form>

            <button onclick="document.getElementById('accountModal').showModal()" class="btn btn-sm btn-ghost rounded-full hidden lg:inline-flex whitespace-nowrap">
              Cabang &amp; Akun
            </button>
          @else
            <span class="badge badge-sm badge-neutral font-medium">
              {{ auth()->user()->branch?->name ?? '-' }}
            </span>
          @endif
        </div>

        <!-- In-Web Notification Dropdown (Compact on mobile & desktop, strictly single-line) -->
        <div class="dropdown dropdown-end shrink-0">
          <button type="button" tabindex="0" id="notifTriggerBtn" class="btn btn-xs sm:btn-sm btn-secondary rounded-full inline-flex items-center justify-center whitespace-nowrap flex-nowrap w-max min-w-max shrink-0 px-3 leading-none">
            <span id="notifTriggerLabel" class="inline-block whitespace-nowrap leading-none">Notif (0)</span>
          </button>
          <div tabindex="0" class="dropdown-content bg-base-200 z-40 mt-2 w-[calc(100vw-2rem)] max-w-sm rounded-2xl p-4 border border-base-300">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-base-300">
              <span class="text-sm font-bold whitespace-nowrap">Pengingat &amp; Alarm</span>
              <div class="flex items-center gap-1.5 shrink-0">
                <select id="leadTimeSelect" onchange="RentalinNotif.fetchDue()" class="select select-xs bg-base-100 border border-base-300 rounded-full w-24">
                  <option value="30">30 mnt</option>
                  <option value="60" selected>1 jam</option>
                  <option value="180">3 jam</option>
                </select>
                <button id="alarmMuteBtn" onclick="RentalinNotif.toggleMute()" class="btn btn-xs btn-secondary rounded-full whitespace-nowrap">Suara On</button>
                <button onclick="RentalinNotif.playAlarm(true)" class="btn btn-xs btn-ghost rounded-full whitespace-nowrap">Tes</button>
              </div>
            </div>
            <div id="notifDropdownList" class="divide-y divide-base-300 max-h-72 overflow-y-auto">
              <div class="py-4 text-center text-xs opacity-60">Memuat pengingat...</div>
            </div>
          </div>
        </div>

        <!-- Mobile-only Menu Trigger (Opens clean iOS bottom sheet) -->
        <button onclick="document.getElementById('mobileMenuModal').showModal()" class="btn btn-xs btn-ghost border border-base-300 rounded-full md:hidden whitespace-nowrap px-3">
          Menu
        </button>

        <!-- Desktop-only Theme & Logout -->
        <button id="themeToggleBtn" onclick="RentalinTheme.toggle()" class="btn btn-sm btn-ghost rounded-full whitespace-nowrap hidden md:inline-flex">
          Terang
        </button>

        @if(auth()->user()->isOwner())
          <a href="{{ route('settings.index') }}" class="btn btn-sm btn-ghost rounded-full whitespace-nowrap hidden md:inline-flex">Pengaturan</a>
        @endif
        <form method="POST" action="{{ route('logout') }}" class="hidden md:block">
          @csrf
          <button type="submit" class="btn btn-sm btn-ghost rounded-full whitespace-nowrap opacity-70 hover:opacity-100">Keluar</button>
        </form>
      </div>
    </div>
  </header>

  <main class="max-w-6xl mx-auto px-4 sm:px-6 pt-5 space-y-6">
    @if(session('status'))
      <div class="bg-base-200 border border-base-300 rounded-2xl px-4 py-2.5 text-sm font-medium no-print">
        {{ session('status') }}
      </div>
    @endif

    @if($errors->any())
      <div class="bg-error text-error-content rounded-2xl px-4 py-3 text-xs space-y-1 no-print">
        @foreach($errors->all() as $err)
          <div>{{ $err }}</div>
        @endforeach
      </div>
    @endif

    <!-- Live In-Web Reminder Banner -->
    <section id="inWebBanner" class="hidden no-print"></section>

    @yield('content')
  </main>

  <!-- NATIVE iOS-STYLE BOTTOM TAB BAR (MOBILE ONLY) -->
  <nav aria-label="Navigasi Utama" class="fixed bottom-0 inset-x-0 z-40 md:hidden bg-base-100 border-t border-base-300 ios-tabbar no-print">
    <div class="grid grid-cols-5 h-14 max-w-lg mx-auto px-1">
      @php
        $tabs = [
          ['route' => 'bookings.index', 'match' => 'bookings.*', 'label' => 'Pesanan'],
          ['route' => 'catalog.index', 'match' => 'catalog.*', 'label' => 'Unit'],
          ['route' => 'finance.index', 'match' => 'finance.*', 'label' => 'Kas'],
          ['route' => 'recap.index', 'match' => 'recap.*', 'label' => 'Rekap'],
          ['route' => 'activity.index', 'match' => 'activity.*', 'label' => 'Aktivitas'],
        ];
      @endphp
      @foreach($tabs as $t)
        @php $isActive = request()->routeIs($t['match']); @endphp
        <a href="{{ route($t['route']) }}"
           class="flex flex-col items-center justify-center gap-1 select-none active:scale-95 transition-transform {{ $isActive ? 'text-primary font-bold' : 'text-base-content opacity-55' }}">
          <span class="w-5 h-0.5 rounded-full {{ $isActive ? 'bg-primary' : 'bg-transparent' }}"></span>
          <span class="text-[11px] leading-none whitespace-nowrap">{{ $t['label'] }}</span>
        </a>
      @endforeach
    </div>
  </nav>

  <!-- MOBILE iOS BOTTOM SHEET MENU (Branch Switcher, Akun, Tema, Keluar) -->
  <dialog id="mobileMenuModal" class="modal modal-bottom md:hidden no-print">
    <div class="modal-box bg-base-200 border-t border-base-300 rounded-t-3xl rounded-b-none p-5 space-y-4">
      <div class="w-10 h-1 bg-base-300 rounded-full mx-auto -mt-1"></div>

      <div class="flex items-center justify-between">
        <div>
          <div class="font-bold text-sm">{{ auth()->user()->name }}</div>
          <div class="text-xs opacity-60">{{ auth()->user()->isOwner() ? 'Owner' : 'Admin Cabang ' . (auth()->user()->branch?->name ?? '') }}</div>
        </div>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      @if(auth()->user()->isOwner())
        <div class="space-y-2 pt-2 border-t border-base-300">
          <div class="text-xs opacity-60">Filter Cabang</div>
          <form method="POST" action="{{ route('owner.switch-branch') }}">
            @csrf
            <select name="branch_id" onchange="this.form.submit()" class="select select-sm bg-base-100 border border-base-300 rounded-xl w-full font-medium">
              <option value="all" {{ $navActiveBranchId === null ? 'selected' : '' }}>Semua Cabang</option>
              @foreach($navBranches as $br)
                <option value="{{ $br->id }}" {{ $navActiveBranchId === $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
              @endforeach
            </select>
          </form>
        </div>

        <a href="{{ route('settings.index') }}" class="btn btn-sm btn-secondary rounded-xl w-full justify-between">
          <span>Pengaturan QRIS</span>
          <span class="opacity-60 text-xs">Buka</span>
        </a>

        <button type="button" onclick="document.getElementById('mobileMenuModal').close(); document.getElementById('accountModal').showModal();" class="btn btn-sm btn-secondary rounded-xl w-full justify-between">
          <span>Kelola Cabang &amp; Akun</span>
          <span class="opacity-60 text-xs">Buka</span>
        </button>
      @endif

      <div class="grid grid-cols-2 gap-2 pt-2 border-t border-base-300">
        <button id="themeToggleBtnMobile" type="button" onclick="RentalinTheme.toggle()" class="btn btn-sm btn-secondary rounded-xl">
          Mode Terang
        </button>
        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="btn btn-sm btn-error rounded-xl w-full">Keluar</button>
        </form>
      </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
  </dialog>

  @if(auth()->user()->isOwner())
    <!-- MODAL OWNER: CABANG & AKUN -->
    <dialog id="accountModal" class="modal modal-bottom sm:modal-middle no-print">
      <div class="modal-box max-w-lg bg-base-200 border border-base-300 p-5 rounded-3xl space-y-5">
        <div class="flex items-center justify-between">
          <h3 class="font-bold text-base">Cabang &amp; Akun</h3>
          <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
        </div>

        <div class="space-y-2.5">
          <div class="text-xs opacity-60">Daftar Cabang</div>
          <div class="flex flex-wrap gap-1.5">
            @foreach($navBranches as $br)
              <span class="badge badge-sm badge-neutral">{{ $br->name }} ({{ $br->code }})</span>
            @endforeach
          </div>
          <form method="POST" action="{{ route('branches.store') }}" class="flex gap-2 pt-1">
            @csrf
            <input name="name" type="text" required placeholder="Nama cabang baru" class="input input-sm bg-base-100 border border-base-300 rounded-full flex-1 w-auto min-w-0 px-4" />
            <input name="code" type="text" required maxlength="16" placeholder="Kode" class="input input-sm bg-base-100 border border-base-300 rounded-full w-24 uppercase px-3" />
            <button type="submit" class="btn btn-sm btn-primary rounded-full px-4">Tambah</button>
          </form>
        </div>

        <div class="space-y-2.5 pt-4 border-t border-base-300">
          <div class="text-xs opacity-60">Daftar Akun</div>
          <div class="divide-y divide-base-300 max-h-44 overflow-y-auto">
            @foreach($navUsers as $u)
              <div class="py-2 flex items-center justify-between text-xs sm:text-sm">
                <div>
                  <span class="font-medium">{{ $u->name }}</span>
                  <span class="opacity-50 ml-1">{{ $u->email }}</span>
                </div>
                <span class="text-xs opacity-70">{{ $u->isOwner() ? 'Owner' : ($u->branch?->name ?? '-') }}</span>
              </div>
            @endforeach
          </div>

          <form method="POST" action="{{ route('users.store') }}" class="space-y-2 pt-2">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <input name="name" type="text" required placeholder="Nama akun" class="input input-sm bg-base-100 border border-base-300 rounded-full w-full px-4" />
              <input name="email" type="email" required placeholder="Email login" class="input input-sm bg-base-100 border border-base-300 rounded-full w-full px-4" />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
              <input name="password" type="password" required minlength="6" placeholder="Password" class="input input-sm bg-base-100 border border-base-300 rounded-full w-full px-4" />
              <select name="role" onchange="document.getElementById('newUserBranchSel').disabled = this.value === 'owner'" class="select select-sm bg-base-100 border border-base-300 rounded-full w-full">
                <option value="admin_toko">Admin Toko</option>
                <option value="owner">Owner</option>
              </select>
              <select id="newUserBranchSel" name="branch_id" class="select select-sm bg-base-100 border border-base-300 rounded-full w-full">
                @foreach($navBranches as $br)
                  <option value="{{ $br->id }}">{{ $br->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="flex justify-end">
              <button type="submit" class="btn btn-sm btn-primary rounded-full px-5">Buat Akun</button>
            </div>
          </form>
        </div>
      </div>
      <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>
  @endif

  <script>
    // PWA Service Worker Registration
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/sw.js').catch(() => {});
    }

    // Theme Persistence (Default: rentalin-dark)
    const RentalinTheme = {
      syncLabels(theme) {
        const btn = document.getElementById('themeToggleBtn');
        if (btn) btn.textContent = theme === 'rentalin-dark' ? 'Terang' : 'Gelap';
        const mobBtn = document.getElementById('themeToggleBtnMobile');
        if (mobBtn) mobBtn.textContent = theme === 'rentalin-dark' ? 'Mode Terang' : 'Mode Gelap';
      },
      init() {
        const saved = localStorage.getItem('rentalin_theme') || 'rentalin-dark';
        document.documentElement.setAttribute('data-theme', saved);
        this.syncLabels(saved);
      },
      toggle() {
        const curr = document.documentElement.getAttribute('data-theme');
        const next = curr === 'rentalin-dark' ? 'rentalin-light' : 'rentalin-dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('rentalin_theme', next);
        this.syncLabels(next);
      }
    };
    RentalinTheme.init();

    // In-Web Notification Polling + Mutable Alarm Chime
    const RentalinNotif = {
      items: [],
      dismissed: new Set(),
      muted: localStorage.getItem('rentalin_alarm_muted') === '1',
      csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',

      toggleMute() {
        this.muted = !this.muted;
        localStorage.setItem('rentalin_alarm_muted', this.muted ? '1' : '0');
        this.render();
      },

      playAlarm(force = false) {
        if (this.muted && !force) return;
        try {
          const ctx = new (window.AudioContext || window.webkitAudioContext)();
          [880, 1175, 880].forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'triangle';
            osc.frequency.value = freq;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(ctx.currentTime + idx * 0.16);
            osc.stop(ctx.currentTime + idx * 0.16 + 0.12);
          });
        } catch (e) {}
      },

      dismiss(key) {
        this.dismissed.add(key);
        this.render();
      },

      diffLabel(min) {
        if (min < 0) return `Lewat ${Math.abs(min)} menit`;
        if (min === 0) return 'Sekarang';
        return `${min} menit lagi`;
      },

      async fetchDue() {
        const lead = document.getElementById('leadTimeSelect')?.value || 60;
        try {
          const res = await fetch(`{{ route('notifications.due') }}?lead=${lead}`, { headers: { 'Accept': 'application/json' } });
          if (!res.ok) return;
          const data = await res.json();
          this.items = data.items || [];
          this.render();
        } catch (e) {}
      },

      render() {
        const trig = document.getElementById('notifTriggerBtn');
        const trigLabel = document.getElementById('notifTriggerLabel');
        if (trigLabel) {
          trigLabel.textContent = `Notif (${this.items.length})`;
        } else if (trig) {
          trig.textContent = `Notif (${this.items.length})`;
        }
        trig.classList.toggle('btn-error', this.items.length > 0);
        trig.classList.toggle('btn-secondary', this.items.length === 0);

        const muteBtn = document.getElementById('alarmMuteBtn');
        if (muteBtn) {
          muteBtn.textContent = this.muted ? 'Silent' : 'Suara On';
          muteBtn.classList.toggle('btn-neutral', this.muted);
          muteBtn.classList.toggle('btn-secondary', !this.muted);
        }

        const dd = document.getElementById('notifDropdownList');
        if (!this.items.length) {
          dd.innerHTML = `<div class="py-4 text-center text-xs opacity-60">Tidak ada jadwal jatuh tempo.</div>`;
        } else {
          dd.innerHTML = this.items.map(it => `
            <div class="py-3 flex items-center justify-between gap-2">
              <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                  <span class="badge badge-xs ${it.type === 'Ambil' ? 'badge-warning' : 'badge-error'} font-bold">${it.type}</span>
                  <span class="text-sm font-semibold truncate">${it.customer}</span>
                </div>
                <div class="text-xs opacity-80 truncate mt-0.5">${it.unit}</div>
                <div class="text-xs ${it.diff_min < 0 ? 'text-error font-semibold' : 'opacity-60'}">${this.diffLabel(it.diff_min)} • ${it.schedule}</div>
              </div>
              <form method="POST" action="${it.status_url}">
                <input type="hidden" name="_token" value="${this.csrf}" />
                <input type="hidden" name="_method" value="PATCH" />
                <input type="hidden" name="status" value="${it.next_status}" />
                <button type="submit" class="btn btn-xs btn-primary rounded-full shrink-0">${it.action_label}</button>
              </form>
            </div>
          `).join('');
        }

        const active = this.items.filter(i => !this.dismissed.has(i.key));
        const banner = document.getElementById('inWebBanner');
        if (!active.length) {
          banner.classList.add('hidden');
          banner.innerHTML = '';
          return;
        }

        banner.classList.remove('hidden');
        banner.innerHTML = `
          <div class="bg-base-200 border border-base-300 rounded-2xl px-4 py-2 space-y-1">
            <div class="flex items-center justify-between pb-1.5 border-b border-base-300 text-xs">
              <span class="font-semibold">Alarm Pengingat (${active.length})</span>
              <div class="flex items-center gap-1.5">
                <button onclick="RentalinNotif.playAlarm(true)" class="btn btn-xs btn-ghost rounded-full whitespace-nowrap">Bunyikan</button>
                <button onclick="RentalinNotif.toggleMute()" class="btn btn-xs ${this.muted ? 'btn-neutral' : 'btn-secondary'} rounded-full whitespace-nowrap">
                  ${this.muted ? 'Mode Silent' : 'Silent Alarm'}
                </button>
              </div>
            </div>
            <div class="divide-y divide-base-300">
              ${active.map(it => `
                <div class="py-2 flex flex-wrap items-center justify-between gap-2">
                  <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm">
                    <span class="badge badge-sm ${it.type === 'Ambil' ? 'badge-warning' : 'badge-error'} font-bold">${it.type}</span>
                    <span class="font-semibold">${it.customer}</span>
                    <span class="opacity-75">${it.unit}</span>
                    <span class="opacity-60">(${this.diffLabel(it.diff_min)})</span>
                  </div>
                  <div class="flex items-center gap-1.5">
                    <form method="POST" action="${it.status_url}">
                      <input type="hidden" name="_token" value="${this.csrf}" />
                      <input type="hidden" name="_method" value="PATCH" />
                      <input type="hidden" name="status" value="${it.next_status}" />
                      <button type="submit" class="btn btn-xs btn-primary rounded-full whitespace-nowrap">${it.action_label}</button>
                    </form>
                    <button onclick="RentalinNotif.dismiss('${it.key}')" class="btn btn-xs btn-ghost rounded-full whitespace-nowrap">Tutup</button>
                  </div>
                </div>
              `).join('')}
            </div>
          </div>
        `;
      }
    };

    RentalinNotif.fetchDue();
    setInterval(() => RentalinNotif.fetchDue(), 30000);
    setInterval(() => {
      if (!RentalinNotif.muted && RentalinNotif.items.some(i => !RentalinNotif.dismissed.has(i.key))) {
        RentalinNotif.playAlarm(false);
      }
    }, 20000);
  </script>

  @stack('scripts')
</body>
</html>
