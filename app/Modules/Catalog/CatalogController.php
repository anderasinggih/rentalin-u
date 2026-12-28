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

class CatalogController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('settings.index', ['tab' => 'unit']);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $data = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:150'],
            'daily_rate' => ['nullable', 'integer', 'min:0'],
            'half_day_rate' => ['nullable', 'integer', 'min:0'],
        ]);

        if (! empty($data['branch_id']) && ! $user->canAccessBranch((int) $data['branch_id'])) {
            abort(403);
        }

        $branchId = BranchContext::resolveWriteBranchId(isset($data['branch_id']) ? (int) $data['branch_id'] : null, $user);
        if (! Branch::query()->whereKey($branchId)->where('is_active', true)->exists()) {
            return redirect()->route('settings.index', ['tab' => 'unit'])->withErrors(['branch_id' => 'Cabang sedang dinonaktifkan.']);
        }

        $unit = Unit::create([
            'branch_id' => $branchId,
            'name' => trim($data['name']),
            'daily_rate' => (int) ($data['daily_rate'] ?? 100000),
            'half_day_rate' => ! empty($data['half_day_rate']) ? (int) $data['half_day_rate'] : null,
            'status' => 'ready',
        ]);

        ActivityRecorder::record('unit.created', "Menambah unit {$unit->name} (Rp ".number_format($unit->daily_rate, 0, ',', '.').'/24j)', $branchId);

        return redirect()->route('settings.index', ['tab' => 'unit'])->with('status', "Unit {$unit->name} ditambahkan.");
    }

    public function updateUnit(Request $request, Unit $unit): RedirectResponse
    {
        if (! Auth::user()->canAccessBranch($unit->branch_id)) {
            abort(403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'daily_rate' => ['required', 'integer', 'min:0'],
            'half_day_rate' => ['nullable', 'integer', 'min:0'],
        ]);

        $unit->update([
            'name' => trim($data['name']),
            'daily_rate' => (int) $data['daily_rate'],
            'half_day_rate' => ! empty($data['half_day_rate']) ? (int) $data['half_day_rate'] : null,
        ]);

        ActivityRecorder::record('unit.updated', "Mengubah unit {$unit->name} (24j Rp ".number_format($unit->daily_rate, 0, ',', '.').', 12j '.($unit->half_day_rate ? 'Rp '.number_format($unit->half_day_rate, 0, ',', '.') : 'otomatis').')', $unit->branch_id);

        return redirect()->route('settings.index', ['tab' => 'unit'])->with('status', "Unit {$unit->name} diperbarui.");
    }

    public function toggleUnitStatus(Unit $unit): RedirectResponse
    {
        if (! Auth::user()->canAccessBranch($unit->branch_id)) {
            abort(403);
        }

        $next = $unit->status === 'ready' ? 'maintenance' : 'ready';
        $unit->update(['status' => $next]);

        ActivityRecorder::record('unit.status', "Mengubah status unit {$unit->name} menjadi {$next}", $unit->branch_id);

        return redirect()->route('settings.index', ['tab' => 'unit'])->with('status', "Status {$unit->name} diubah ke {$next}.");
    }

    public function destroyUnit(Unit $unit): RedirectResponse
    {
        if (! Auth::user()->canAccessBranch($unit->branch_id)) {
            abort(403);
        }

        if ($unit->bookings()->exists()) {
            return redirect()->route('settings.index', ['tab' => 'unit'])->withErrors(['unit' => 'Unit memiliki riwayat pesanan, tidak bisa dihapus. Gunakan status Maintenance.']);
        }

        $name = $unit->name;
        $branchId = $unit->branch_id;
        $unit->delete();

        ActivityRecorder::record('unit.deleted', "Menghapus unit {$name}", $branchId);

        return redirect()->route('settings.index', ['tab' => 'unit'])->with('status', "Unit {$name} dihapus.");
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
            'is_multiple' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        $applyAll = $user->hasAllBranches() && $request->boolean('apply_all_branches');
        $branchIds = $user->isAdminToko()
            ? [$user->branch_id]
            : array_values(array_unique(array_map('intval', $data['branch_ids'] ?? [])));

        foreach ($branchIds as $bid) {
            if (! $user->canAccessBranch($bid)) {
                abort(403);
            }
        }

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
            'is_multiple' => $request->boolean('is_multiple'),
        ]);

        if (! $applyAll) {
            $voucher->branches()->sync($branchIds);
        }

        ActivityRecorder::record(
            'voucher.created',
            "Membuat voucher {$voucher->code} ({$voucher->name})",
            $applyAll ? null : ($branchIds[0] ?? null)
        );

        return redirect()->route('settings.index', ['tab' => 'voucher'])->with('status', "Voucher {$voucher->code} dibuat.");
    }

    public function updateVoucher(Request $request, Voucher $voucher): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeVoucher($voucher);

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
            'is_multiple' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        $applyAll = $user->hasAllBranches() && $request->boolean('apply_all_branches');
        $branchIds = $user->isAdminToko()
            ? [$user->branch_id]
            : array_values(array_unique(array_map('intval', $data['branch_ids'] ?? [])));

        foreach ($branchIds as $bid) {
            if (! $user->canAccessBranch($bid)) {
                abort(403);
            }
        }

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
            'is_multiple' => $request->boolean('is_multiple'),
        ]);

        $voucher->branches()->sync($applyAll ? [] : $branchIds);

        ActivityRecorder::record(
            'voucher.updated',
            "Memperbarui voucher {$voucher->code} ({$voucher->name})",
            $applyAll ? null : ($branchIds[0] ?? null)
        );

        return redirect()->route('settings.index', ['tab' => 'voucher'])->with('status', "Voucher {$voucher->code} diperbarui.");
    }

    public function toggleVoucher(Voucher $voucher): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeVoucher($voucher);

        $voucher->update(['is_active' => ! $voucher->is_active]);
        $state = $voucher->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityRecorder::record('voucher.toggled', "Voucher {$voucher->code} {$state}", $user->branch_id);

        return redirect()->route('settings.index', ['tab' => 'voucher'])->with('status', "Voucher {$voucher->code} {$state}.");
    }

    public function destroyVoucher(Voucher $voucher): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeVoucher($voucher);

        $code = $voucher->code;
        $voucher->delete();

        ActivityRecorder::record('voucher.deleted', "Menghapus voucher {$code}", $user->branch_id);

        return redirect()->route('settings.index', ['tab' => 'voucher'])->with('status', "Voucher {$code} dihapus.");
    }

    private function authorizeVoucher(Voucher $voucher): void
    {
        $user = Auth::user();
        if ($user->hasAllBranches()) {
            return;
        }

        if ($voucher->apply_all_branches) {
            abort(403, 'Voucher lintas semua cabang hanya dapat diubah Owner Semua Cabang.');
        }

        $hasOverlap = $voucher->branches()->pluck('branches.id')
            ->contains(fn ($id) => $user->canAccessBranch((int) $id));

        if (! $hasOverlap) {
            abort(403);
        }
    }
}
