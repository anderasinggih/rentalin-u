<?php

namespace App\Modules\Settings;

use App\Core\ActivityRecorder;
use App\Core\Qris;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $static = (string) Setting::get('qris_static', '');
        $ready = Qris::isValid($static);

        return view('settings.index', [
            'qrisReady' => $ready,
            'merchant' => $ready ? Qris::merchantName($static) : null,
        ]);
    }

    public function saveQris(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'qris_payload' => ['required', 'string', 'max:2000'],
        ]);

        $payload = trim($data['qris_payload']);

        if (! Qris::isValid($payload)) {
            return back()
                ->withErrors(['qris_payload' => 'Kode QRIS tidak valid (harus diawali 000201 dan CRC benar). Pastikan gambar QRIS statis jelas terbaca.'])
                ->withInput();
        }

        Setting::put('qris_static', $payload);

        ActivityRecorder::record('settings.qris', 'Memperbarui QRIS statis ('.(Qris::merchantName($payload) ?? '-').')', null);

        return back()->with('status', 'QRIS statis disimpan. Pembayaran pesanan kini memakai QRIS dinamis.');
    }

    public function deleteQris(): RedirectResponse
    {
        Setting::forget('qris_static');

        ActivityRecorder::record('settings.qris', 'Menghapus QRIS statis', null);

        return back()->with('status', 'QRIS statis dihapus.');
    }
}
