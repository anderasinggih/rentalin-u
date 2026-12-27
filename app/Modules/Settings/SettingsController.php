<?php

namespace App\Modules\Settings;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Core\Qris;
use App\Http\Controllers\Controller;
use App\Models\Branch;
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

        $unitSearch = trim((string) $request->query('uq', ''));
        $unitStatus = (string) $request->query('us', 'all');
        $unitBranch = $user->isOwner() && is_numeric($request->query('ub')) ? (int) $request->query('ub') : null;

        $unitsQuery = BranchContext::applyScope(
            Unit::query()
                ->with(['branch', 'bookings' => fn ($q) => $q->where('status', 'active')])
                ->orderBy('branch_id')
                ->orderBy('name')
        );

        if ($unitSearch !== '') {
            $unitsQuery->where('name', 'like', "%{$unitSearch}%");
        }
        if ($unitBranch !== null) {
            $unitsQuery->where('branch_id', $unitBranch);
        }
        if ($unitStatus === 'maintenance') {
            $unitsQuery->where('status', 'maintenance');
        } elseif ($unitStatus === 'rented') {
            $unitsQuery->where('status', 'ready')->whereHas('bookings', fn ($q) => $q->where('status', 'active'));
        } elseif ($unitStatus === 'ready') {
            $unitsQuery->where('status', 'ready')->whereDoesntHave('bookings', fn ($q) => $q->where('status', 'active'));
        } else {
            $unitStatus = 'all';
        }

        $units = $unitsQuery->get();

        $unitTotal = $units->count();
        $unitQ = trim((string) $request->query('q', ''));
        $unitStatus = (string) $request->query('ustatus', '');
        $unitBranch = $user->isOwner() && $activeBranchId === null ? (int) $request->query('ubranch', 0) : 0;

        $units = $units->filter(function (Unit $u) use ($unitQ, $unitStatus, $unitBranch) {
            if ($unitQ !== '' && ! str_contains(mb_strtolower($u->name), mb_strtolower($unitQ))) {
                return false;
            }
            if ($unitBranch && $u->branch_id !== $unitBranch) {
                return false;
            }

            return match ($unitStatus) {
                'maintenance' => $u->status === 'maintenance',
                'rented' => $u->status === 'ready' && $u->bookings->isNotEmpty(),
                'ready' => $u->status === 'ready' && $u->bookings->isEmpty(),
                default => true,
            };
        })->values();

        $vouchersQuery = Voucher::query()->with('branches:id,name,code')->orderByDesc('id');
        if ($activeBranchId !== null) {
            $vouchersQuery->where(function ($q) use ($activeBranchId) {
                $q->where('apply_all_branches', true)
                    ->orWhereHas('branches', fn ($bq) => $bq->where('branches.id', $activeBranchId));
            });
        }

        $allBranches = Branch::query()->withCount(['units', 'bookings', 'users'])->orderBy('name')->get();
        $qrisBranches = $user->isOwner()
            ? $allBranches->map(function (Branch $b) {
                $ok = Qris::isValid((string) $b->qris_static);

                return ['branch' => $b, 'ready' => $ok, 'merchant' => $ok ? Qris::merchantName((string) $b->qris_static) : null];
            })
            : collect();

        return view('settings.index', [
            'tab' => $tab,
            'unitTotal' => $unitTotal,
            'unitFilter' => ['q' => $unitQ, 'status' => $unitStatus, 'branch' => $unitBranch],
            'units' => $units,
            'unitSearch' => $unitSearch,
            'unitStatus' => $unitStatus,
            'unitBranch' => $unitBranch,
            'vouchers' => $vouchersQuery->get(),
            'branches' => $allBranches,
            'users' => $user->isOwner() ? User::query()->with('branch')->orderBy('role')->orderBy('name')->get() : collect(),
            'activeBranchId' => $activeBranchId,
            'qrisBranches' => $qrisBranches,
        ]);
    }

    public function saveQris(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'qris_payload' => ['required', 'string', 'max:2000'],
        ]);

        $branch = Branch::query()->findOrFail($data['branch_id']);
        $payload = trim($data['qris_payload']);

        if (! Qris::isValid($payload)) {
            return redirect()
                ->route('settings.index', ['tab' => 'qris'])
                ->withErrors(['qris_payload' => 'Kode QRIS tidak valid (harus diawali 000201 dan CRC benar). Pastikan gambar QRIS statis jelas terbaca.'])
                ->withInput();
        }

        $branch->update(['qris_static' => $payload]);

        ActivityRecorder::record('settings.qris', "Memperbarui QRIS cabang {$branch->name} (".(Qris::merchantName($payload) ?? '-').')', $branch->id);

        return redirect()
            ->route('settings.index', ['tab' => 'qris'])
            ->with('status', "QRIS cabang {$branch->name} disimpan. Pembayaran cabang ini kini memakai QRIS dinamis miliknya.");
    }

    public function deleteQris(Branch $branch): RedirectResponse
    {
        $branch->update(['qris_static' => null]);

        ActivityRecorder::record('settings.qris', "Menghapus QRIS cabang {$branch->name}", $branch->id);

        return redirect()
            ->route('settings.index', ['tab' => 'qris'])
            ->with('status', "QRIS cabang {$branch->name} dihapus.");
    }
}
