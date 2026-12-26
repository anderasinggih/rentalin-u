<?php

namespace App\Modules\Recap;

use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\MoneyNote;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RecapController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $month = (string) $request->query('month', now()->format('Y-m'));
        $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        // Owner can filter 'all' or specific branch directly on Recap page
        if ($user->isOwner() && $request->has('branch')) {
            $reqBr = $request->query('branch');
            session(['owner_branch_id' => is_numeric($reqBr) ? (int) $reqBr : null]);
        }

        $activeBranchId = BranchContext::activeBranchId($user);

        $ordersQuery = Booking::query()->whereBetween('pickup_at', [$monthStart, $monthEnd]);
        $notesQuery = MoneyNote::query()->whereBetween('trans_date', [$monthStart->toDateString(), $monthEnd->toDateString()]);
        $unitsQuery = Unit::query()->with('branch');

        if ($activeBranchId !== null) {
            $ordersQuery->where('branch_id', $activeBranchId);
            $notesQuery->where('branch_id', $activeBranchId);
            $unitsQuery->where('branch_id', $activeBranchId);
        }

        $orders = $ordersQuery->get();
        $notes = $notesQuery->get();
        $units = $unitsQuery->orderBy('branch_id')->orderBy('name')->get();

        $totalIn = (int) $notes->where('type', 'income')->sum('amount');
        $qrisIn = (int) $notes->where('type', 'income')->where('payment_method', 'QRIS')->sum('amount');
        $totalOut = (int) $notes->where('type', 'expense')->sum('amount');

        $branches = Branch::query()->orderBy('name')->get();
        $branchComparison = collect();
        $totalsAll = ['orders' => 0, 'income' => 0, 'expense' => 0, 'net' => 0];

        if ($user->isOwner()) {
            $allOrders = Booking::query()->whereBetween('pickup_at', [$monthStart, $monthEnd])->get();
            $allNotes = MoneyNote::query()->whereBetween('trans_date', [$monthStart->toDateString(), $monthEnd->toDateString()])->get();

            $branchComparison = $branches->map(function (Branch $branch) use ($allOrders, $allNotes) {
                $oCount = $allOrders->where('branch_id', $branch->id)->count();
                $bIn = (int) $allNotes->where('branch_id', $branch->id)->where('type', 'income')->sum('amount');
                $bOut = (int) $allNotes->where('branch_id', $branch->id)->where('type', 'expense')->sum('amount');

                return [
                    'branch' => $branch,
                    'orders' => $oCount,
                    'income' => $bIn,
                    'expense' => $bOut,
                    'net' => $bIn - $bOut,
                ];
            });

            $totalsAll = [
                'orders' => $branchComparison->sum('orders'),
                'income' => $branchComparison->sum('income'),
                'expense' => $branchComparison->sum('expense'),
                'net' => $branchComparison->sum('net'),
            ];
        }

        $unitCounts = $orders->groupBy('unit_id')->map->count();

        return view('recap.index', [
            'month' => $month,
            'branches' => $branches,
            'activeBranchId' => $activeBranchId,
            'totalOrders' => $orders->count(),
            'activeOrders' => $orders->where('status', 'active')->count(),
            'returnedOrders' => $orders->where('status', 'returned')->count(),
            'totalIn' => $totalIn,
            'qrisIn' => $qrisIn,
            'totalOut' => $totalOut,
            'expenseCount' => $notes->where('type', 'expense')->count(),
            'net' => $totalIn - $totalOut,
            'readyUnitsCount' => $units->where('status', 'ready')->count(),
            'totalUnitsCount' => $units->count(),
            'branchComparison' => $branchComparison,
            'totalsAll' => $totalsAll,
            'units' => $units,
            'unitCounts' => $unitCounts,
        ]);
    }
}
