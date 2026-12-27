<?php

namespace App\Modules\Settings;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Core\Qris;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $tab = (string) $request->query('tab', 'unit');

        if (in_array($tab, ['qris', 'cabang'], true) && ! $user->isOwner()) {
            abort(403);
        }

        if (! in_array($tab, ['unit', 'voucher', 'cabang', 'qris'], true)) {
            $tab = 'unit';
        }

        $activeBranchId = BranchContext::activeBranchId($user);

        $units = BranchContext::applyScope(
            Unit::query()
                ->with(['branch', 'bookings' => fn ($q) => $q->where('status', 'active')])
                ->orderBy('branch_id')
                ->orderBy('name')
        )->get();

        $vouchersQuery = Voucher::query()->with('branches:id,name,code')->orderByDesc('id');
        if ($activeBranchId !== null) {
            $vouchersQuery->where(function ($q) use ($activeBranchId) {
                $q->where('apply_all_branches', true)
                    ->orWhereHas('branches', fn ($bq) => $bq->where('branches.id', $activeBranchId));
            });
        }

        $static = $user->isOwner() ? (string) Setting::get('qris_static', '') : '';
        $qrisReady = $user->isOwner() && Qris::isValid($static);

        return view('settings.index', [
            'tab' => $tab,
            'units' => $units,
            'vouchers' => $vouchersQuery->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'users' => $user->isOwner() ? User::query()->with('branch')->orderBy('role')->orderBy('name')->get() : collect(),
            'activeBranchId' => $activeBranchId,
            'qrisReady' => $qrisReady,
            'merchant' => $qrisReady ? Qris::merchantName($static) : null,
        ]);
    }

    public function saveQris(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'qris_payload' => ['required', 'string', 'max:2000'],
        ]);

        $payload = trim($data['qris_payload']);

        if (! Qris::isValid($payload)) {
            return redirect()
                ->route('settings.index', ['tab' => 'qris'])
                ->withErrors(['qris_payload' => 'Kode QRIS tidak valid (harus diawali 000201 dan CRC benar). Pastikan gambar QRIS statis jelas terbaca.'])
                ->withInput();
        }

        Setting::put('qris_static', $payload);

        ActivityRecorder::record('settings.qris', 'Memperbarui QRIS statis ('.(Qris::merchantName($payload) ?? '-').')', null);

        return redirect()
            ->route('settings.index', ['tab' => 'qris'])
            ->with('status', 'QRIS statis disimpan. Pembayaran pesanan kini memakai QRIS dinamis.');
    }

    public function deleteQris(): RedirectResponse
    {
        Setting::forget('qris_static');

        ActivityRecorder::record('settings.qris', 'Menghapus QRIS statis', null);

        return redirect()
            ->route('settings.index', ['tab' => 'qris'])
            ->with('status', 'QRIS statis dihapus.');
    }
}
