<?php

namespace App\Modules\Finance;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MoneyNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request): View
    {
        $typeFilter = $request->query('type', 'all');
        $baseQuery = BranchContext::applyScope(MoneyNote::query());

        $totalIn = (int) (clone $baseQuery)->where('type', 'income')->sum('amount');
        $totalOut = (int) (clone $baseQuery)->where('type', 'expense')->sum('amount');

        $notesQuery = BranchContext::applyScope(
            MoneyNote::query()->with(['branch', 'creator'])->orderByDesc('trans_date')->orderByDesc('id')
        );

        if (in_array($typeFilter, ['income', 'expense'], true)) {
            $notesQuery->where('type', $typeFilter);
        }

        return view('finance.index', [
            'notes' => $notesQuery->paginate(30)->withQueryString(),
            'totalIn' => $totalIn,
            'totalOut' => $totalOut,
            'net' => $totalIn - $totalOut,
            'typeFilter' => $typeFilter,
            'branches' => BranchContext::accessibleBranchesQuery(Auth::user())->get(),
            'activeBranchId' => BranchContext::activeBranchId(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'in:QRIS,Tunai,Transfer'],
            'trans_date' => ['nullable', 'date'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        if (! empty($data['branch_id']) && ! Auth::user()->canAccessBranch((int) $data['branch_id'])) {
            abort(403);
        }

        $branchId = BranchContext::resolveWriteBranchId(isset($data['branch_id']) ? (int) $data['branch_id'] : null);

        // Pemasukan hanya berasal dari pembayaran QRIS dinamis yang di-ACC Owner.
        if (Auth::user()->isAdminToko() && $data['type'] === 'income') {
            return back()
                ->withErrors(['type' => 'Pemasukan dicatat otomatis dari pembayaran QRIS yang di-ACC Owner.'])
                ->withInput();
        }

        $entry = MoneyNote::create([
            'branch_id' => $branchId,
            'created_by' => Auth::id(),
            'type' => $data['type'],
            'amount' => (int) $data['amount'],
            'payment_method' => $data['payment_method'],
            'trans_date' => $data['trans_date'] ?? now()->toDateString(),
            'note' => trim($data['note']),
        ]);

        $label = $entry->type === 'income' ? 'Pemasukan' : 'Pengeluaran';
        ActivityRecorder::record(
            'money.created',
            "Mencatat {$label} Rp ".number_format($entry->amount, 0, ',', '.')." ({$entry->payment_method}) - {$entry->note}",
            $branchId
        );

        return back()->with('status', 'Catatan keuangan disimpan.');
    }

    public function destroy(MoneyNote $moneyNote): RedirectResponse
    {
        if (! Auth::user()->canAccessBranch($moneyNote->branch_id)) {
            abort(403);
        }

        $desc = "Menghapus catatan keuangan: {$moneyNote->note} (Rp ".number_format($moneyNote->amount, 0, ',', '.').')';
        $branchId = $moneyNote->branch_id;
        $moneyNote->delete();

        ActivityRecorder::record('money.deleted', $desc, $branchId);

        return back()->with('status', 'Catatan keuangan dihapus.');
    }
}
