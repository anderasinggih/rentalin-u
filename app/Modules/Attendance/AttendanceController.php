<?php

namespace App\Modules\Attendance;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $todayIn = AttendanceLog::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->where('type', 'in')
            ->latest('id')
            ->first();

        $todayOut = AttendanceLog::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->where('type', 'out')
            ->latest('id')
            ->first();

        $logsQuery = AttendanceLog::query()
            ->with(['user:id,name,role', 'branch:id,name,code'])
            ->orderByDesc('work_date')
            ->orderByDesc('id');

        if ($user->hasBranchScopeSwitcher()) {
            BranchContext::applyScope($logsQuery, 'branch_id', $user);
        } else {
            $logsQuery->where('user_id', $user->id);
        }

        $logs = $logsQuery->limit(50)->get();
        $appsScriptUrl = trim((string) Setting::get('attendance.apps_script_url', ''));

        return view('attendance.index', [
            'today' => $today,
            'scheduleIn' => $user->effectiveAttendanceIn(),
            'scheduleOut' => $user->effectiveAttendanceOut(),
            'todayIn' => $todayIn,
            'todayOut' => $todayOut,
            'logs' => $logs,
            'appsScriptReady' => $appsScriptUrl !== '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:in,out'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'location_text' => ['nullable', 'string', 'max:255'],
            'photo_base64' => ['required', 'string', 'max:1500000'], // maks ~1MB base64 setelah kompresi client-side
        ]);

        $user = Auth::user();
        $now = Carbon::now('Asia/Jakarta');
        $workDate = $now->toDateString();
        $type = $data['type'];

        $scheduled = $type === 'in' ? $user->effectiveAttendanceIn() : $user->effectiveAttendanceOut();
        $target = Carbon::parse("{$workDate} {$scheduled}:00", 'Asia/Jakarta');

        // Tanpa toleransi
        $status = 'tepat_waktu';
        $diffMinutes = 0;
        if ($type === 'in' && $now->greaterThan($target)) {
            $status = 'telat';
            $diffMinutes = max(1, (int) ceil($target->diffInSeconds($now) / 60));
        } elseif ($type === 'out' && $now->lessThan($target)) {
            $status = 'pulang_awal';
            $diffMinutes = max(1, (int) ceil($now->diffInSeconds($target) / 60));
        }

        $branchId = $user->isAdminToko()
            ? $user->branch_id
            : (BranchContext::activeBranchId($user) ?? $user->branch_id);
        $branchName = $branchId
            ? (Branch::query()->whereKey($branchId)->value('name') ?? '-')
            : ($user->hasAllBranches() ? 'Semua Cabang' : 'Cabang');

        $lat = round((float) $data['latitude'], 7);
        $lng = round((float) $data['longitude'], 7);
        $locationText = trim((string) ($data['location_text'] ?? ''));
        if ($locationText === '') {
            $locationText = "{$lat}, {$lng}";
        }
        $mapsUrl = "https://maps.google.com/?q={$lat},{$lng}";

        $cleanBase64 = preg_replace('/^data:image\/[a-zA-Z0-9+]+;base64,/', '', $data['photo_base64']) ?? '';
        if ($cleanBase64 === '' || base64_decode($cleanBase64, true) === false) {
            return back()->withErrors(['photo_base64' => 'Foto kamera tidak valid. Silakan ambil foto ulang.'])->withInput();
        }

        $statusLabel = match ($status) {
            'telat' => "Telat {$diffMinutes} mnt",
            'pulang_awal' => "Pulang Awal {$diffMinutes} mnt",
            default => 'Tepat Waktu',
        };

        $appsScriptUrl = trim((string) Setting::get('attendance.apps_script_url', ''));
        if (app()->environment('production') && $appsScriptUrl === '') {
            return back()->withErrors(['apps_script' => 'URL Google Apps Script Absensi belum diatur Owner di Pengaturan > Absensi.']);
        }

        $photoUrl = null;
        $sheetSynced = false;

        if ($appsScriptUrl !== '') {
            $safeUser = preg_replace('/[^A-Za-z0-9_-]/', '_', strtolower($user->name));
            $filename = "absen_{$type}_{$workDate}_{$now->format('His')}_{$safeUser}.jpg";

            $response = Http::acceptJson()
                ->timeout(25)
                ->post($appsScriptUrl, [
                    'work_date' => $workDate,
                    'branch' => $branchName,
                    'user_name' => $user->name,
                    'user_role' => $user->roleLabel(),
                    'type' => $type === 'in' ? 'Masuk' : 'Pulang',
                    'scheduled_time' => $scheduled,
                    'actual_time' => $now->format('H:i:s'),
                    'status_label' => $statusLabel,
                    'diff_minutes' => $diffMinutes,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'maps_url' => $mapsUrl,
                    'location_text' => $locationText,
                    'photo_base64' => $cleanBase64,
                    'photo_filename' => $filename,
                ]);

            if (! $response->successful() || $response->json('ok') === false) {
                $errMsg = $response->json('error') ?: 'Gagal mengirim data absensi ke Google Spreadsheet.';

                return back()->withErrors(['apps_script' => $errMsg]);
            }

            $photoUrl = $response->json('photo_url') ?: null;
            $sheetSynced = true;
        }

        AttendanceLog::create([
            'user_id' => $user->id,
            'branch_id' => $branchId,
            'work_date' => $workDate,
            'type' => $type,
            'scheduled_time' => $scheduled,
            'actual_time' => $now->format('H:i:s'),
            'status' => $status,
            'diff_minutes' => $diffMinutes,
            'latitude' => $lat,
            'longitude' => $lng,
            'location_text' => $locationText,
            'photo_url' => is_string($photoUrl) ? $photoUrl : null,
            'sheet_synced' => $sheetSynced,
        ]);

        $typeText = $type === 'in' ? 'Masuk' : 'Pulang';
        ActivityRecorder::record('attendance.'.$type, "Absen {$typeText} ({$statusLabel}) — {$locationText}", $branchId);

        return redirect()->route('attendance.index')->with('status', "Absen {$typeText} berhasil dicatat ({$statusLabel}).");
    }
}
