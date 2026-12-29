@extends('layouts.app')

@section('title', 'Absensi — Rentalin')

@section('content')
<div class="space-y-5 max-w-5xl mx-auto">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="text-xl font-bold tracking-tight">Absensi</h1>
      <p class="text-xs text-base-content/60 mt-0.5">
        Jadwal kamu: Masuk <strong>{{ $scheduleIn }}</strong> • Pulang <strong>{{ $scheduleOut }}</strong> (tanpa toleransi)
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-1.5 text-xs">
      <span class="badge badge-sm {{ $todayIn ? ($todayIn->status === 'telat' ? 'badge-warning' : 'badge-success') : 'badge-ghost border border-base-300' }}">
        Masuk: {{ $todayIn ? substr($todayIn->actual_time, 0, 5) : '-' }}
      </span>
      <span class="badge badge-sm {{ $todayOut ? ($todayOut->status === 'pulang_awal' ? 'badge-warning' : 'badge-success') : 'badge-ghost border border-base-300' }}">
        Pulang: {{ $todayOut ? substr($todayOut->actual_time, 0, 5) : '-' }}
      </span>
      @if($canViewTeam)
        <button type="button" onclick="toggleAttendanceComposer()" id="toggleAbsenBtn"
          class="btn btn-sm btn-primary rounded-full px-4">
          + Absen Saya
        </button>
      @endif
    </div>
  </div>

  @if(!$appsScriptReady && app()->environment('production'))
    <div class="bg-warning/15 border border-warning/40 text-warning rounded-2xl px-4 py-3 text-xs">
      URL Google Apps Script belum dipasang Owner di Pengaturan → Absensi.
    </div>
  @endif

  {{-- FORM ABSENSI KAMERA + GPS (terbuka otomatis untuk staff, bisa dibuka Owner/Supervisor lewat tombol + Absen Saya) --}}
  <form id="attendanceForm" method="POST" action="{{ route('attendance.store') }}"
    class="{{ $canViewTeam ? 'hidden' : '' }} border border-base-300 rounded-2xl bg-base-100 p-4 space-y-4 max-w-2xl">
    @csrf
    <input type="hidden" name="type" id="attTypeInput" value="in">
    <input type="hidden" name="latitude" id="attLatInput">
    <input type="hidden" name="longitude" id="attLngInput">
    <input type="hidden" name="location_text" id="attLocTextInput">
    <input type="hidden" name="photo_base64" id="attPhotoInput">

    <div class="space-y-2">
      <div class="flex items-center justify-between text-xs">
        <span class="font-medium text-base-content/80">1. Foto Selfie Langsung</span>
        <span id="attCamStatus" class="text-[11px] text-base-content/55">Menyalakan kamera...</span>
      </div>

      <div class="relative rounded-2xl overflow-hidden border border-base-300 bg-base-200 flex items-center justify-center min-h-56">
        <video id="attVideo" autoplay playsinline muted class="w-full h-auto max-h-80 object-contain"></video>
        <img id="attPhotoPreview" alt="Preview foto absensi" class="hidden w-full h-auto max-h-80 object-contain">
        <div id="attCamFallbackWrap" class="hidden p-5 text-center space-y-2">
          <p class="text-xs text-base-content/65">Kamera web tidak dapat dibuka otomatis.</p>
          <label class="btn btn-sm btn-secondary rounded-full cursor-pointer">
            Buka Kamera HP
            <input id="attNativeCam" type="file" accept="image/*" capture="user" class="hidden">
          </label>
        </div>
      </div>

      <div class="flex items-center justify-between gap-2">
        <button type="button" id="attCaptureBtn" onclick="captureAttendancePhoto()" class="btn btn-sm btn-secondary rounded-full px-4">
          Ambil Foto
        </button>
        <button type="button" id="attRetakeBtn" onclick="retakeAttendancePhoto()" class="hidden btn btn-sm btn-ghost rounded-full">
          Foto Ulang
        </button>
        <span id="attPhotoSize" class="text-[11px] text-base-content/55"></span>
      </div>
    </div>

    <div class="pt-3 border-t border-base-300/60 space-y-1.5">
      <div class="flex items-center justify-between gap-2">
        <span class="text-xs font-medium text-base-content/80">2. Koordinat &amp; Lokasi GPS</span>
        <button type="button" onclick="refreshAttendanceLocation()" class="btn btn-xs btn-ghost rounded-full">Refresh Lokasi</button>
      </div>
      <div class="bg-base-200 border border-base-300 rounded-xl px-3 py-2 text-xs space-y-0.5">
        <div id="attGpsCoords" class="font-medium text-base-content">Mencari titik GPS...</div>
        <div id="attGpsAddr" class="text-[11px] text-base-content/65 break-words">Izinkan akses lokasi pada browser.</div>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-2 pt-1">
      <button type="button" onclick="submitAttendance('in')" id="btnClockIn"
        class="btn btn-primary rounded-full">
        Absen Masuk
      </button>
      <button type="button" onclick="submitAttendance('out')" id="btnClockOut"
        class="btn btn-secondary rounded-full">
        Absen Pulang
      </button>
    </div>
  </form>

  {{-- DATA & FILTER ABSENSI (OWNER & SUPERVISOR SESUAI CABANG) --}}
  @if($canViewTeam)
    <div class="space-y-3">
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
        <div class="border border-base-300 rounded-2xl bg-base-100 px-3.5 py-2.5">
          <div class="text-[11px] opacity-60">Total Absen</div>
          <div class="text-lg font-bold">{{ $summary['total'] }}</div>
        </div>
        <div class="border border-base-300 rounded-2xl bg-base-100 px-3.5 py-2.5">
          <div class="text-[11px] opacity-60">Tepat Waktu</div>
          <div class="text-lg font-bold text-success">{{ $summary['on_time'] }}</div>
        </div>
        <div class="border border-base-300 rounded-2xl bg-base-100 px-3.5 py-2.5">
          <div class="text-[11px] opacity-60">Telat</div>
          <div class="text-lg font-bold text-warning">{{ $summary['late'] }}</div>
        </div>
        <div class="border border-base-300 rounded-2xl bg-base-100 px-3.5 py-2.5">
          <div class="text-[11px] opacity-60">Pulang Awal</div>
          <div class="text-lg font-bold text-warning">{{ $summary['early_out'] }}</div>
        </div>
      </div>

      <form method="GET" action="{{ route('attendance.index') }}" class="flex flex-wrap items-center gap-2">
        <input type="date" name="from" value="{{ $fromDate }}" class="input input-sm bg-base-100 border border-base-300 rounded-full w-auto" title="Dari tanggal">
        <input type="date" name="to" value="{{ $toDate }}" class="input input-sm bg-base-100 border border-base-300 rounded-full w-auto" title="Sampai tanggal">
        <select name="user_id" onchange="this.form.submit()" class="select select-sm bg-base-100 border border-base-300 rounded-full w-full sm:w-44">
          <option value="">Semua Karyawan</option>
          @foreach($teamUsers as $tu)
            <option value="{{ $tu->id }}" {{ $filterUserId === $tu->id ? 'selected' : '' }}>{{ $tu->name }}</option>
          @endforeach
        </select>
        <select name="type" onchange="this.form.submit()" class="select select-sm bg-base-100 border border-base-300 rounded-full w-32">
          @foreach(['all' => 'Masuk & Pulang', 'in' => 'Masuk', 'out' => 'Pulang'] as $k => $l)
            <option value="{{ $k }}" {{ $filterType === $k ? 'selected' : '' }}>{{ $l }}</option>
          @endforeach
        </select>
        <select name="status" onchange="this.form.submit()" class="select select-sm bg-base-100 border border-base-300 rounded-full w-36">
          @foreach(['all' => 'Semua Status', 'tepat_waktu' => 'Tepat Waktu', 'telat' => 'Telat', 'pulang_awal' => 'Pulang Awal'] as $k => $l)
            <option value="{{ $k }}" {{ $filterStatus === $k ? 'selected' : '' }}>{{ $l }}</option>
          @endforeach
        </select>
        <button type="submit" class="btn btn-sm btn-secondary rounded-full px-4">Filter</button>
        <a href="{{ route('attendance.index') }}" class="btn btn-sm btn-ghost rounded-full">Reset</a>
      </form>
    </div>
  @endif

  {{-- TABEL / DAFTAR DATA ABSENSI --}}
  <div class="border border-base-300 rounded-2xl bg-base-100 overflow-hidden">
    <div class="px-4 py-3 border-b border-base-300 flex items-center justify-between gap-2">
      <h2 class="text-sm font-semibold">{{ $canViewTeam ? 'Data Absensi Karyawan' : 'Riwayat Absensi Saya' }}</h2>
      <span class="text-[11px] text-base-content/55">{{ $logs->total() }} catatan</span>
    </div>

    <div class="hidden md:block overflow-x-auto">
      <table class="table table-sm w-full">
        <thead>
          <tr class="text-xs opacity-60">
            <th>Tanggal &amp; Jam</th>
            <th>Nama</th>
            <th>Cabang</th>
            <th>Tipe</th>
            <th>Status</th>
            <th>Lokasi &amp; Foto</th>
          </tr>
        </thead>
        <tbody class="text-xs">
          @forelse($logs as $log)
            <tr>
              <td class="whitespace-nowrap">
                <div class="font-medium">{{ $log->work_date?->format('d M Y') }}</div>
                <div class="text-[11px] opacity-60">{{ substr($log->actual_time, 0, 5) }} (Jadwal {{ $log->scheduled_time }})</div>
              </td>
              <td>
                <div class="font-semibold">{{ $log->user?->name ?? '-' }}</div>
                <div class="text-[11px] opacity-55">{{ $log->user?->roleLabel() }}</div>
              </td>
              <td class="whitespace-nowrap">{{ $log->branch?->name ?? '-' }}</td>
              <td>
                <span class="badge badge-xs {{ $log->type === 'in' ? 'badge-primary' : 'badge-secondary' }}">
                  {{ $log->type === 'in' ? 'Masuk' : 'Pulang' }}
                </span>
              </td>
              <td>
                <span class="badge badge-xs {{ $log->status === 'tepat_waktu' ? 'badge-success' : 'badge-warning' }}">
                  {{ $log->statusLabel() }}
                </span>
              </td>
              <td class="max-w-xs">
                <div class="truncate text-[11px] opacity-75">{{ $log->location_text }}</div>
                <div class="flex items-center gap-2 mt-0.5">
                  <a href="{{ $log->mapsUrl() }}" target="_blank" rel="noopener" class="text-[11px] text-primary hover:underline">Maps</a>
                  @if($log->photo_url)
                    <a href="{{ $log->photo_url }}" target="_blank" rel="noopener" class="text-[11px] text-primary hover:underline">Foto Drive</a>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="text-center py-6 opacity-55">Belum ada data absensi pada rentang ini.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{-- MOBILE LIST --}}
    <div class="md:hidden divide-y divide-base-300">
      @forelse($logs as $log)
        <div class="px-4 py-3 space-y-1 text-xs">
          <div class="flex items-center justify-between gap-2">
            <span class="font-semibold">{{ $log->user?->name ?? '-' }}</span>
            <div class="flex items-center gap-1">
              <span class="badge badge-xs {{ $log->type === 'in' ? 'badge-primary' : 'badge-secondary' }}">
                {{ $log->type === 'in' ? 'Masuk' : 'Pulang' }}
              </span>
              <span class="badge badge-xs {{ $log->status === 'tepat_waktu' ? 'badge-success' : 'badge-warning' }}">
                {{ $log->statusLabel() }}
              </span>
            </div>
          </div>
          <div class="text-[11px] text-base-content/65">
            {{ $log->work_date?->format('d M Y') }} • {{ substr($log->actual_time, 0, 5) }} ({{ $log->scheduled_time }}) • {{ $log->branch?->name ?? '-' }}
          </div>
          <div class="flex items-center justify-between gap-2 pt-0.5">
            <span class="text-[11px] opacity-60 truncate">{{ $log->location_text }}</span>
            <div class="flex items-center gap-2 shrink-0">
              <a href="{{ $log->mapsUrl() }}" target="_blank" rel="noopener" class="text-[11px] text-primary hover:underline">Maps</a>
              @if($log->photo_url)
                <a href="{{ $log->photo_url }}" target="_blank" rel="noopener" class="text-[11px] text-primary hover:underline">Foto</a>
              @endif
            </div>
          </div>
        </div>
      @empty
        <div class="px-4 py-6 text-center text-xs text-base-content/55">Belum ada data absensi.</div>
      @endforelse
    </div>
  </div>

  @if($logs->hasPages())
    <div>{{ $logs->links() }}</div>
  @endif
</div>

<script>
  let attStream = null;
  let attGpsReady = false;
  let attSubmitting = false;
  const canViewTeam = {{ $canViewTeam ? 'true' : 'false' }};

  function toggleAttendanceComposer() {
    const form = document.getElementById('attendanceForm');
    const btn = document.getElementById('toggleAbsenBtn');
    if (!form) return;
    const isHidden = form.classList.contains('hidden');
    form.classList.toggle('hidden', !isHidden);
    if (btn) btn.textContent = isHidden ? 'Tutup Kamera' : '+ Absen Saya';
    if (isHidden) {
      if (!attStream) startAttendanceCamera();
      if (!attGpsReady) refreshAttendanceLocation();
    }
  }

  async function startAttendanceCamera() {
    const video = document.getElementById('attVideo');
    const status = document.getElementById('attCamStatus');
    const fallback = document.getElementById('attCamFallbackWrap');
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      video.classList.add('hidden');
      fallback.classList.remove('hidden');
      status.textContent = 'Pakai tombol kamera HP';
      return;
    }
    try {
      attStream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } },
        audio: false,
      });
      video.srcObject = attStream;
      status.textContent = 'Kamera siap';
    } catch {
      video.classList.add('hidden');
      fallback.classList.remove('hidden');
      status.textContent = 'Izin kamera diblokir / gunakan Kamera HP';
    }
  }

  function compressDataUrlFromImageSource(srcEl, width, height) {
    const maxEdge = 1024;
    let w = width;
    let h = height;
    if (w > maxEdge || h > maxEdge) {
      if (w >= h) { h = Math.round((h * maxEdge) / w); w = maxEdge; }
      else { w = Math.round((w * maxEdge) / h); h = maxEdge; }
    }
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(srcEl, 0, 0, w, h);
    return canvas.toDataURL('image/jpeg', 0.78);
  }

  function setCapturedPhoto(dataUrl) {
    document.getElementById('attPhotoInput').value = dataUrl;
    const preview = document.getElementById('attPhotoPreview');
    preview.src = dataUrl;
    preview.classList.remove('hidden');
    document.getElementById('attVideo').classList.add('hidden');
    document.getElementById('attCamFallbackWrap').classList.add('hidden');
    document.getElementById('attCaptureBtn').classList.add('hidden');
    document.getElementById('attRetakeBtn').classList.remove('hidden');
    const approxKb = Math.round((dataUrl.length * 0.75) / 1024);
    document.getElementById('attPhotoSize').textContent = `Foto siap (~${approxKb} KB)`;
    document.getElementById('attCamStatus').textContent = 'Foto diambil';
  }

  function captureAttendancePhoto() {
    const video = document.getElementById('attVideo');
    if (!video || !video.videoWidth) {
      alert('Kamera belum siap. Tunggu sebentar atau klik Buka Kamera HP.');
      return;
    }
    const dataUrl = compressDataUrlFromImageSource(video, video.videoWidth, video.videoHeight);
    setCapturedPhoto(dataUrl);
  }

  function retakeAttendancePhoto() {
    document.getElementById('attPhotoInput').value = '';
    document.getElementById('attPhotoPreview').classList.add('hidden');
    document.getElementById('attCaptureBtn').classList.remove('hidden');
    document.getElementById('attRetakeBtn').classList.add('hidden');
    document.getElementById('attPhotoSize').textContent = '';
    const video = document.getElementById('attVideo');
    if (attStream) {
      video.classList.remove('hidden');
      document.getElementById('attCamStatus').textContent = 'Kamera siap';
    } else {
      document.getElementById('attCamFallbackWrap').classList.remove('hidden');
    }
  }

  document.getElementById('attNativeCam')?.addEventListener('change', (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      const dataUrl = compressDataUrlFromImageSource(img, img.width, img.height);
      URL.revokeObjectURL(url);
      setCapturedPhoto(dataUrl);
    };
    img.src = url;
  });

  function refreshAttendanceLocation() {
    const coordsEl = document.getElementById('attGpsCoords');
    const addrEl = document.getElementById('attGpsAddr');
    if (!navigator.geolocation) {
      coordsEl.textContent = 'Browser tidak mendukung GPS.';
      return;
    }
    coordsEl.textContent = 'Mengambil koordinat GPS...';
    navigator.geolocation.getCurrentPosition(async (pos) => {
      const lat = Number(pos.coords.latitude.toFixed(7));
      const lng = Number(pos.coords.longitude.toFixed(7));
      const acc = Math.round(pos.coords.accuracy || 0);
      document.getElementById('attLatInput').value = String(lat);
      document.getElementById('attLngInput').value = String(lng);
      attGpsReady = true;
      coordsEl.textContent = `${lat}, ${lng} (akurasi ±${acc}m)`;
      addrEl.textContent = 'Mengambil nama lokasi...';

      try {
        const ctrl = new AbortController();
        setTimeout(() => ctrl.abort(), 4500);
        const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`, {
          signal: ctrl.signal,
          headers: { 'Accept': 'application/json' },
        });
        const json = await res.json();
        const label = json.display_name || `${lat}, ${lng}`;
        document.getElementById('attLocTextInput').value = label.slice(0, 240);
        addrEl.textContent = label;
      } catch {
        document.getElementById('attLocTextInput').value = `${lat}, ${lng}`;
        addrEl.textContent = 'Koordinat GPS terkunci.';
      }
    }, () => {
      attGpsReady = false;
      coordsEl.textContent = 'Gagal membaca lokasi.';
      addrEl.textContent = 'Pastikan GPS aktif & izin lokasi diizinkan di browser.';
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
  }

  function submitAttendance(type) {
    if (attSubmitting) return;
    if (!document.getElementById('attPhotoInput').value) {
      alert('Ambil foto selfie terlebih dahulu.');
      return;
    }
    if (!attGpsReady || !document.getElementById('attLatInput').value) {
      alert('Koordinat GPS belum didapat. Klik Refresh Lokasi dan izinkan akses GPS.');
      return;
    }
    attSubmitting = true;
    document.getElementById('attTypeInput').value = type;
    const btnIn = document.getElementById('btnClockIn');
    const btnOut = document.getElementById('btnClockOut');
    btnIn.disabled = true;
    btnOut.disabled = true;
    (type === 'in' ? btnIn : btnOut).textContent = 'Mengirim...';
    document.getElementById('attendanceForm').submit();
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!canViewTeam) {
      startAttendanceCamera();
      refreshAttendanceLocation();
    }
  });
</script>
@endsection
