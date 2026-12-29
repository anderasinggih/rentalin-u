@extends('layouts.app')

@section('title', 'Absensi — Rentalin')

@section('content')
<div class="space-y-5 max-w-3xl mx-auto">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="text-xl font-bold tracking-tight">Absensi Karyawan</h1>
      <p class="text-xs text-base-content/60 mt-0.5">
        Jadwal kamu: Masuk <strong>{{ $scheduleIn }}</strong> • Pulang <strong>{{ $scheduleOut }}</strong> (tanpa toleransi)
      </p>
    </div>
    <div class="flex items-center gap-1.5 text-xs">
      <span class="badge badge-sm {{ $todayIn ? ($todayIn->status === 'telat' ? 'badge-warning' : 'badge-success') : 'badge-ghost border border-base-300' }}">
        Masuk: {{ $todayIn ? substr($todayIn->actual_time, 0, 5) : '-' }}
      </span>
      <span class="badge badge-sm {{ $todayOut ? ($todayOut->status === 'pulang_awal' ? 'badge-warning' : 'badge-success') : 'badge-ghost border border-base-300' }}">
        Pulang: {{ $todayOut ? substr($todayOut->actual_time, 0, 5) : '-' }}
      </span>
    </div>
  </div>

  @if(!$appsScriptReady && app()->environment('production'))
    <div class="bg-warning/15 border border-warning/40 text-warning rounded-2xl px-4 py-3 text-xs">
      URL Google Apps Script belum dipasang Owner di Pengaturan → Absensi.
    </div>
  @endif

  {{-- FORM ABSENSI KAMERA + GPS --}}
  <form id="attendanceForm" method="POST" action="{{ route('attendance.store') }}"
    class="border border-base-300 rounded-2xl bg-base-100 p-4 space-y-4">
    @csrf
    <input type="hidden" name="type" id="attTypeInput" value="in">
    <input type="hidden" name="latitude" id="attLatInput">
    <input type="hidden" name="longitude" id="attLngInput">
    <input type="hidden" name="location_text" id="attLocTextInput">
    <input type="hidden" name="photo_base64" id="attPhotoInput">

    {{-- KAMERA LIVE --}}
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

    {{-- GPS & LOKASI --}}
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

    {{-- TOMBOL KIRIM MASUK / PULANG --}}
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

  {{-- RIWAYAT RINGKAS --}}
  <div class="border border-base-300 rounded-2xl bg-base-100 overflow-hidden">
    <div class="px-4 py-3 border-b border-base-300 flex items-center justify-between">
      <h2 class="text-sm font-semibold">Riwayat Terbaru</h2>
      <span class="text-[11px] text-base-content/55">Detail foto lengkap di Spreadsheet</span>
    </div>
    <div class="divide-y divide-base-300">
      @forelse($logs as $log)
        <div class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="min-w-0 space-y-0.5">
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="font-semibold">{{ $log->user?->name ?? '-' }}</span>
              <span class="badge badge-xs {{ $log->type === 'in' ? 'badge-primary' : 'badge-secondary' }}">
                {{ $log->type === 'in' ? 'Masuk' : 'Pulang' }}
              </span>
              <span class="badge badge-xs {{ $log->status === 'tepat_waktu' ? 'badge-success' : 'badge-warning' }}">
                {{ $log->statusLabel() }}
              </span>
              @if($log->branch)
                <span class="text-base-content/55">{{ $log->branch->name }}</span>
              @endif
            </div>
            <div class="text-[11px] text-base-content/60 truncate max-w-md">
              {{ $log->work_date?->format('d M Y') }} • {{ substr($log->actual_time, 0, 5) }} (Jadwal {{ $log->scheduled_time }}) • {{ $log->location_text }}
            </div>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <a href="{{ $log->mapsUrl() }}" target="_blank" rel="noopener" class="text-[11px] text-primary hover:underline">Maps</a>
            @if($log->photo_url)
              <a href="{{ $log->photo_url }}" target="_blank" rel="noopener" class="text-[11px] text-primary hover:underline">Foto</a>
            @endif
          </div>
        </div>
      @empty
        <div class="px-4 py-6 text-center text-xs text-base-content/55">Belum ada catatan absensi.</div>
      @endforelse
    </div>
  </div>
</div>

<script>
  let attStream = null;
  let attGpsReady = false;
  let attSubmitting = false;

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
    startAttendanceCamera();
    refreshAttendanceLocation();
  });
</script>
@endsection
