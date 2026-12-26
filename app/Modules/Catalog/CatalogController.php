<?php

namespace App\Modules\Catalog;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Unit;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(): View
    {
        $activeBranchId = BranchContext::activeBranchId();
        $units = BranchContext::applyScope(
            Unit::query()->with(['branch', 'bookings' => fn ($q) => $q->where('status', 'active')])->orderBy('branch_id')->orderBy('name')
        )->get();

        $vouchersQuery = Voucher::query()->with('branches:id,name,code')->orderByDesc('id');
        if ($activeBranchId !== null) {
            $vouchersQuery->where(function ($q) use ($activeBranchId) {
                $q->where('apply_all_branches', true)
                    ->orWhereHas('branches', fn ($bq) => $bq->where('branches.id', $activeBranchId));
            });
        }

        return view('catalog.index', [
            'units' => $units,
            'vouchers' => $vouchersQuery->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'activeBranchId' => $activeBranchId,
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:150'],
            'daily_rate' => ['nullable', 'integer', 'min:0'],
        ]);

        $branchId = BranchContext::resolveWriteBranchId(isset($data['branch_id']) ? (int) $data['branch_id'] : null);
        $unit = Unit::create([
            'branch_id' => $branchId,
            'name' => trim($data['name']),
            'daily_rate' => (int) ($data['daily_rate'] ?? 100000),
            'status' => 'ready',
        ]);

        ActivityRecorder::record('unit.created', "Menambah unit {$unit->name} (Rp ".number_format($unit->daily_rate, 0, ',', '.').'/24j)', $branchId);

        return back()->with('status', "Unit {$unit->name} ditambahkan.");
    }

    public function toggleUnitStatus(Unit $unit): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isAdminToko() && $unit->branch_id !== $user->branch_id) {
            abort(403);
        }

        $next = $unit->status === 'ready' ? 'maintenance' : 'ready';
        $unit->update(['status' => $next]);

        ActivityRecorder::record('unit.status', "Mengubah status unit {$unit->name} menjadi {$next}", $unit->branch_id);

        return back()->with('status', "Status {$unit->name} diubah ke {$next}.");
    }

    public function destroyUnit(Unit $unit): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isAdminToko() && $unit->branch_id !== $user->branch_id) {
            abort(403);
        }

        if ($unit->bookings()->exists()) {
            return back()->withErrors(['unit' => 'Unit memiliki riwayat pesanan, tidak bisa dihapus. Gunakan status Maintenance.']);
        }

        $name = $unit->name;
        $branchId = $unit->branch_id;
        $unit->delete();

        ActivityRecorder::record('unit.deleted', "Menghapus unit {$name}", $branchId);

        return back()->with('status', "Unit {$name} dihapus.");
    }

    public function storeVoucher(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:vouchers,code'],
            'name' => ['required', 'string', 'max:120'],
            'discount_type' => ['required', 'in:fixed,percent,free_duration'],
            'discount_value' => ['required', 'integer', 'min:1'],
            'max_discount' => ['nullable', 'integer', 'min:0'],
            'min_duration_hours' => ['nullable', 'integer', 'min:0'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'apply_all_branches' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        $applyAll = $user->isOwner() && $request->boolean('apply_all_branches');
        $branchIds = $user->isAdminToko() ? [$user->branch_id] : array_map('intval', $data['branch_ids'] ?? []);

        if (! $applyAll && empty($branchIds)) {
            return back()->withErrors(['branch_ids' => 'Pilih minimal 1 cabang atau centang Semua Cabang.']);
        }

        $voucher = Voucher::create([
            'code' => strtoupper(preg_replace('/\s+/', '', $data['code'])),
            'name' => trim($data['name']),
            'discount_type' => $data['discount_type'],
            'discount_value' => (int) $data['discount_value'],
            'max_discount' => $data['discount_type'] === 'percent' && ! empty($data['max_discount']) ? (int) $data['max_discount'] : null,
            'min_duration_hours' => ! empty($data['min_duration_hours']) ? (int) $data['min_duration_hours'] : null,
            'quota' => ! empty($data['quota']) ? (int) $data['quota'] : null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'apply_all_branches' => $applyAll,
            'is_active' => true,
        ]);

        if (! $applyAll) {
            $voucher->branches()->sync($branchIds);
        }

        ActivityRecorder::record(
            'voucher.created',
            "Membuat voucher {$voucher->code} ({$voucher->name})",
            $applyAll ? null : ($branchIds[0] ?? null)
        );

        return back()->with('status', "Voucher {$voucher->code} dibuat.");
    }

    public function updateVoucher(Request $request, Voucher $voucher): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isAdminToko() && ! $voucher->appliesToBranch($user->branch_id)) {
            abort(403);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:vouchers,code,'.$voucher->id],
            'name' => ['required', 'string', 'max:120'],
            'discount_type' => ['required', 'in:fixed,percent,free_duration'],
            'discount_value' => ['required', 'integer', 'min:1'],
            'max_discount' => ['nullable', 'integer', 'min:0'],
            'min_duration_hours' => ['nullable', 'integer', 'min:0'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'apply_all_branches' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        $applyAll = $user->isOwner() && $request->boolean('apply_all_branches');
        $branchIds = $user->isAdminToko() ? [$user->branch_id] : array_map('intval', $data['branch_ids'] ?? []);

        if (! $applyAll && empty($branchIds)) {
            return back()->withErrors(['branch_ids' => 'Pilih minimal 1 cabang atau centang Semua Cabang.']);
        }

        $voucher->update([
            'code' => strtoupper(preg_replace('/\s+/', '', $data['code'])),
            'name' => trim($data['name']),
            'discount_type' => $data['discount_type'],
            'discount_value' => (int) $data['discount_value'],
            'max_discount' => $data['discount_type'] === 'percent' && ! empty($data['max_discount']) ? (int) $data['max_discount'] : null,
            'min_duration_hours' => ! empty($data['min_duration_hours']) ? (int) $data['min_duration_hours'] : null,
            'quota' => ! empty($data['quota']) ? (int) $data['quota'] : null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'apply_all_branches' => $applyAll,
        ]);

        $voucher->branches()->sync($applyAll ? [] : $branchIds);

        ActivityRecorder::record(
            'voucher.updated',
            "Memperbarui voucher {$voucher->code} ({$voucher->name})",
            $applyAll ? null : ($branchIds[0] ?? null)
        );

        return back()->with('status', "Voucher {$voucher->code} diperbarui.");
    }

    public function toggleVoucher(Voucher $voucher): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isAdminToko() && ! $voucher->appliesToBranch($user->branch_id)) {
            abort(403);
        }

        $voucher->update(['is_active' => ! $voucher->is_active]);
        $state = $voucher->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityRecorder::record('voucher.toggled', "Voucher {$voucher->code} {$state}", $user->branch_id);

        return back()->with('status', "Voucher {$voucher->code} {$state}.");
    }

    public function destroyVoucher(Voucher $voucher): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isAdminToko() && ! $voucher->appliesToBranch($user->branch_id)) {
            abort(403);
        }

        $code = $voucher->code;
        $voucher->delete();

        ActivityRecorder::record('voucher.deleted', "Menghapus voucher {$code}", $user->branch_id);

        return back()->with('status', "Voucher {$code} dihapus.");
    }
}
