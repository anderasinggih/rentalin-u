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
  <header class="sticky top-0 z-30 bg-base-100 border-b border-base-300 ios-topbar no-print">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-2">
      <!-- Left: Brand (+ Branch subtitle on mobile, Nav links on desktop) -->
      <div class="flex items-center gap-4 min-w-0">
        <a href="{{ route('bookings.index') }}" class="leading-tight min-w-0">
          <div class="font-bold text-base sm:text-lg tracking-tight whitespace-nowrap">Rentalin</div>
          <div class="md:hidden text-[11px] opacity-60 truncate">
            @if(auth()->user()->hasBranchScopeSwitcher())
              @if($navBranches->count() > 1)
                {{ $navActiveBranchId ? ($navBranches->firstWhere('id', $navActiveBranchId)?->name ?? 'Cabang') : 'Semua Cabang' }}
              @else
                {{ $navBranches->first()?->name ?? '-' }}
              @endif
            @else
              {{ auth()->user()->branch?->name ?? '-' }}
            @endif
          </div>
        </a>

        <nav class="hidden md:flex items-center gap-1">
          <a href="{{ route('bookings.index') }}" class="btn btn-sm rounded-full {{ request()->routeIs('bookings.*') ? 'btn-primary' : 'btn-ghost' }}">Pesanan</a>
          <a href="{{ route('finance.index') }}" class="btn btn-sm rounded-full {{ request()->routeIs('finance.*') ? 'btn-primary' : 'btn-ghost' }}">Keuangan</a>
          <a href="{{ route('recap.index') }}" class="btn btn-sm rounded-full {{ request()->routeIs('recap.*') ? 'btn-primary' : 'btn-ghost' }}">Rekap</a>
          <a href="{{ route('activity.index') }}" class="btn btn-sm rounded-full {{ request()->routeIs('activity.*') ? 'btn-primary' : 'btn-ghost' }}">Aktivitas</a>
          <a href="{{ route('feed.index') }}" class="btn btn-sm rounded-full {{ request()->routeIs('feed.*', 'blacklist.*') ? 'btn-primary' : 'btn-ghost' }}">Feed</a>
          <a href="{{ route('settings.index') }}" class="btn btn-sm rounded-full {{ request()->routeIs('settings.*', 'catalog.*') ? 'btn-primary' : 'btn-ghost' }}">Pengaturan</a>
          @if(auth()->user()->isAdministrator())
            <a href="{{ route('admin.analytics') }}" class="btn btn-sm rounded-full {{ request()->routeIs('admin.*') ? 'btn-primary' : 'btn-ghost' }}">Analisis &amp; CRM</a>
          @endif
        </nav>
      </div>

      <!-- Right Controls -->
      <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
        <!-- Desktop-only Branch Switcher -->
        <div class="hidden md:flex items-center gap-1.5">
          @if(auth()->user()->hasBranchScopeSwitcher() && $navBranches->count() > 1)
            <form method="POST" action="{{ route('owner.switch-branch') }}">
              @csrf
              <select name="branch_id" onchange="this.form.submit()" class="select select-sm bg-base-200 border border-base-300 rounded-full font-medium w-40">
                <option value="all" {{ $navActiveBranchId === null ? 'selected' : '' }}>Semua Cabang</option>
                @foreach($navBranches as $br)
                  <option value="{{ $br->id }}" {{ $navActiveBranchId === $br->id ? 'selected' : '' }}>{{ $br->name }}</option>
                @endforeach
              </select>
            </form>
          @else
            <span class="badge badge-sm badge-neutral font-medium">
              {{ auth()->user()->hasBranchScopeSwitcher() ? ($navBranches->first()?->name ?? 'Semua Cabang') : (auth()->user()->branch?->name ?? '-') }}
            </span>
          @endif
        </div>

        <!-- Quick Attendance Button -->
        <a href="{{ route('attendance.index') }}" class="btn btn-xs sm:btn-sm rounded-full inline-flex items-center justify-center whitespace-nowrap shrink-0 px-2.5 sm:px-3 leading-none {{ request()->routeIs('attendance.*') ? 'btn-primary' : 'btn-ghost border border-base-300' }}">
          Absen
        </a>

        <!-- In-Web Notification Modal Trigger (Compact on mobile & desktop, strictly single-line) -->
        <button type="button" id="notifTriggerBtn" onclick="document.getElementById('notifModal').showModal()" class="btn btn-xs sm:btn-sm btn-secondary rounded-full inline-flex items-center justify-center whitespace-nowrap flex-nowrap w-max min-w-max shrink-0 px-3 leading-none">
          <span id="notifTriggerLabel" class="inline-block whitespace-nowrap leading-none">Notif (0)</span>
        </button>

        <!-- Mobile-only Menu Trigger (Opens clean iOS bottom sheet) -->
        <button onclick="document.getElementById('mobileMenuModal').showModal()" class="btn btn-xs btn-ghost border border-base-300 rounded-full md:hidden whitespace-nowrap px-3">
          Menu
        </button>

        <!-- Desktop-only Theme & Logout -->
        <button id="themeToggleBtn" onclick="RentalinTheme.toggle()" class="btn btn-sm btn-ghost rounded-full hidden md:inline-flex">
          Terang
        </button>

        <form method="POST" action="{{ route('logout') }}" class="hidden md:block">
          @csrf
          <button type="submit" class="btn btn-sm btn-ghost rounded-full opacity-70 hover:opacity-100">Keluar</button>
        </form>
      </div>
    </div>
  </header>

  <main class="max-w-7xl mx-auto px-4 sm:px-6 pt-5 pb-24 md:pb-8 space-y-6">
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
  <nav aria-label="Navigasi Utama" class="fixed bottom-0 inset-x-0 z-40 md:hidden bg-base-100/95 backdrop-blur-md border-t border-base-300 ios-tabbar no-print">
    @php
      $tabs = [
        ['route' => 'bookings.index', 'match' => 'bookings.*', 'label' => 'Pesanan', 'icon' => 'bookings'],
        ['route' => 'finance.index', 'match' => 'finance.*', 'label' => 'Kas', 'icon' => 'finance'],
        ['route' => 'recap.index', 'match' => 'recap.*', 'label' => 'Rekap', 'icon' => 'recap'],
        ['route' => 'activity.index', 'match' => 'activity.*', 'label' => 'Aktivitas', 'icon' => 'activity'],
        ['route' => 'feed.index', 'match' => ['feed.*', 'blacklist.*'], 'label' => 'Feed', 'icon' => 'feed'],
        ['route' => 'settings.index', 'match' => 'settings.*', 'label' => 'Setelan', 'icon' => 'settings'],
      ];
    @endphp
    <div class="grid grid-cols-6 h-15 max-w-lg mx-auto px-1">
      @foreach($tabs as $t)
        @php $isActive = request()->routeIs($t['match']); @endphp
        <a href="{{ route($t['route']) }}"
           class="flex flex-col items-center justify-center gap-1 select-none active:scale-95 transition-transform px-0.5 {{ $isActive ? 'text-primary font-semibold' : 'text-base-content/55 hover:text-base-content' }}">
          <span class="flex items-center justify-center w-8 h-6 rounded-full {{ $isActive ? 'bg-primary/15' : '' }}">
            @switch($t['icon'])
              @case('bookings')
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                @break
              @case('finance')
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M16 12h2M2 10h20"/></svg>
                @break
              @case('recap')
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg>
                @break
              @case('activity')
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                @break
              @case('feed')
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                @break
              @case('settings')
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 0 1-4 0v-.2a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 0 1 0-4h.2a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 0 1 4 0v.2a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c0 .7.4 1.3 1.1 1.5H21a2 2 0 0 1 0 4h-.2a1.7 1.7 0 0 0-1.4 1.5z"/></svg>
                @break
            @endswitch
          </span>
          <span class="text-[10px] leading-none tracking-tight whitespace-nowrap">{{ $t['label'] }}</span>
        </a>
      @endforeach
    </div>
  </nav>

  <!-- MODAL PENGINGAT & ALARM (Native dialog agar select durasi tidak pernah menutup modal) -->
  <dialog id="notifModal" class="modal modal-bottom sm:modal-middle no-print">
    <div class="modal-box max-w-md bg-base-200 border border-base-300 rounded-t-3xl sm:rounded-3xl p-5 space-y-3">
      <div class="w-10 h-1 bg-base-300 rounded-full mx-auto -mt-1 sm:hidden"></div>

      <div class="flex items-center justify-between gap-2">
        <span class="text-base font-bold">Pengingat &amp; Alarm</span>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-base-300">
        <div class="flex items-center gap-2">
          <label for="leadTimeSelect" class="text-xs opacity-65">Rentang:</label>
          <select id="leadTimeSelect" onchange="RentalinNotif.setLead(this.value)" class="select select-xs bg-base-100 border border-base-300 rounded-full w-24">
            <option value="30">30 mnt</option>
            <option value="60">1 jam</option>
            <option value="180">3 jam</option>
          </select>
        </div>
        <div class="flex items-center gap-1.5">
          <button id="alarmMuteBtn" type="button" onclick="RentalinNotif.toggleMute()" class="btn btn-xs btn-secondary rounded-full">Suara On</button>
          <button type="button" onclick="RentalinNotif.playAlarm(true)" class="btn btn-xs btn-ghost rounded-full">Tes</button>
        </div>
      </div>

      <div id="notifDropdownList" class="divide-y divide-base-300 max-h-80 overflow-y-auto">
        <div class="py-4 text-center text-xs opacity-60">Memuat pengingat...</div>
      </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
  </dialog>

  <!-- MOBILE iOS BOTTOM SHEET MENU (Branch Switcher, Akun, Tema, Keluar) -->
  <dialog id="mobileMenuModal" class="modal modal-bottom md:hidden no-print">
    <div class="modal-box bg-base-200 border-t border-base-300 rounded-t-3xl rounded-b-none p-5 space-y-4">
      <div class="w-10 h-1 bg-base-300 rounded-full mx-auto -mt-1"></div>

      <div class="flex items-center justify-between">
        <div>
          <div class="font-bold text-sm">{{ auth()->user()->name }}</div>
          <div class="text-xs opacity-60">{{ auth()->user()->isAdminToko() ? 'Admin Cabang ' . (auth()->user()->branch?->name ?? '') : auth()->user()->roleLabel() }}</div>
        </div>
        <form method="dialog"><button class="btn btn-xs btn-ghost rounded-full">Tutup</button></form>
      </div>

      @if(auth()->user()->hasBranchScopeSwitcher() && $navBranches->count() > 1)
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
      @endif

      @if(auth()->user()->isAdministrator())
        <div class="pt-2 border-t border-base-300">
          <a href="{{ route('admin.analytics') }}" class="btn btn-sm btn-outline w-full rounded-xl {{ request()->routeIs('admin.*') ? 'btn-primary' : '' }}">
            Analisis &amp; CRM
          </a>
        </div>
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
      lead: localStorage.getItem('rentalin_notif_lead') || '60',
      readOnly: @json(auth()->user()->isSupervisor()),
      csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',

      setLead(val) {
        this.lead = ['30', '60', '180'].includes(String(val)) ? String(val) : '60';
        localStorage.setItem('rentalin_notif_lead', this.lead);
        this.fetchDue();
      },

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

      diffLabel(min, type) {
        if (type === 'ACC') return 'Perlu konfirmasi';
        if (min < 0) return `Lewat ${Math.abs(min)} menit`;
        if (min === 0) return 'Sekarang';
        return `${min} menit lagi`;
      },

      actionHtml(it) {
        if (this.readOnly) {
          return '';
        }
        if (it.action_type === 'link') {
          return `<a href="${it.action_url}" class="btn btn-xs btn-warning rounded-full shrink-0">${it.action_label}</a>`;
        }
        if (it.action_type === 'post') {
          return `
            <form method="POST" action="${it.action_url}" onsubmit="return confirm('Pastikan dana QRIS sudah masuk. ACC pembayaran?')">
              <input type="hidden" name="_token" value="${this.csrf}" />
              <button type="submit" class="btn btn-xs btn-primary rounded-full shrink-0">${it.action_label}</button>
            </form>
          `;
        }
        return `
          <form method="POST" action="${it.action_url}">
            <input type="hidden" name="_token" value="${this.csrf}" />
            <input type="hidden" name="_method" value="PATCH" />
            <input type="hidden" name="status" value="${it.next_status}" />
            <button type="submit" class="btn btn-xs btn-primary rounded-full shrink-0">${it.action_label}</button>
          </form>
        `;
      },

      async fetchDue() {
        const sel = document.getElementById('leadTimeSelect');
        if (sel && sel.value !== this.lead) {
          sel.value = this.lead;
        }
        try {
          const res = await fetch(`{{ route('notifications.due') }}?lead=${this.lead}`, { headers: { 'Accept': 'application/json' } });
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
                  <span class="badge badge-xs ${it.badge_class || 'badge-warning'} font-bold">${it.type}</span>
                  <span class="text-sm font-semibold truncate">${it.customer}</span>
                </div>
                <div class="text-xs opacity-80 truncate mt-0.5">${it.unit}</div>
                <div class="text-xs ${it.diff_min < 0 && it.type !== 'ACC' ? 'text-error font-semibold' : 'opacity-60'}">${this.diffLabel(it.diff_min, it.type)} • ${it.schedule}</div>
              </div>
              ${this.actionHtml(it)}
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
              <span class="font-semibold">Pengingat Aktif (${active.length})</span>
              <div class="flex items-center gap-1.5">
                <button onclick="RentalinNotif.playAlarm(true)" class="btn btn-xs btn-ghost rounded-full">Bunyikan</button>
                <button onclick="RentalinNotif.toggleMute()" class="btn btn-xs ${this.muted ? 'btn-neutral' : 'btn-secondary'} rounded-full">
                  ${this.muted ? 'Mode Silent' : 'Silent Alarm'}
                </button>
              </div>
            </div>
            <div class="divide-y divide-base-300">
              ${active.map(it => `
                <div class="py-2 flex flex-wrap items-center justify-between gap-2">
                  <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm">
                    <span class="badge badge-xs ${it.badge_class || 'badge-warning'} font-bold">${it.type}</span>
                    <span class="font-semibold">${it.customer}</span>
                    <span class="opacity-75">${it.unit}</span>
                    <span class="opacity-60">(${this.diffLabel(it.diff_min, it.type)})</span>
                  </div>
                  <div class="flex items-center gap-1.5">
                    ${this.actionHtml(it)}
                    <button onclick="RentalinNotif.dismiss('${it.key}')" class="btn btn-xs btn-ghost rounded-full">Tutup</button>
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
