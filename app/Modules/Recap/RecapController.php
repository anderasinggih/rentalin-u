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

        // Owner / Administrator / Supervisor can filter 'all' or specific branch directly on Recap page
        if ($user->hasBranchScopeSwitcher() && $request->has('branch')) {
            $reqBr = $request->query('branch');
            if (is_numeric($reqBr)) {
                if (! $user->canAccessBranch((int) $reqBr)) {
                    abort(403);
                }
                session(['owner_branch_id' => (int) $reqBr]);
            } else {
                session(['owner_branch_id' => null]);
            }
        }

        $activeBranchId = BranchContext::activeBranchId($user);

        $orders = BranchContext::applyScope(
            Booking::query()->whereBetween('pickup_at', [$monthStart, $monthEnd]),
            'branch_id',
            $user
        )->get();

        $notes = BranchContext::applyScope(
            MoneyNote::query()->whereBetween('trans_date', [$monthStart->toDateString(), $monthEnd->toDateString()]),
            'branch_id',
            $user
        )->get();

        $units = Unit::sortForDisplay(
            BranchContext::applyScope(
                Unit::query()->with('branch'),
                'branch_id',
                $user
            )->get(),
            $user->hasBranchScopeSwitcher() && $activeBranchId === null
        );

        $totalIn = (int) $notes->where('type', 'income')->sum('amount');
        $qrisIn = (int) $notes->where('type', 'income')->where('payment_method', 'QRIS')->sum('amount');
        $totalOut = (int) $notes->where('type', 'expense')->sum('amount');

        $branches = BranchContext::accessibleBranchesQuery($user)->get();
        $branchComparison = collect();
        $totalsAll = ['orders' => 0, 'income' => 0, 'expense' => 0, 'net' => 0];

        if ($user->hasBranchScopeSwitcher()) {
            $allowedIds = $branches->pluck('id')->all();

            $allOrdersQuery = Booking::query()->whereBetween('pickup_at', [$monthStart, $monthEnd]);
            $allNotesQuery = MoneyNote::query()->whereBetween('trans_date', [$monthStart->toDateString(), $monthEnd->toDateString()]);

            if (! $user->hasAllBranches()) {
                $allOrdersQuery->whereIn('branch_id', $allowedIds ?: [-1]);
                $allNotesQuery->whereIn('branch_id', $allowedIds ?: [-1]);
            }

            $allOrders = $allOrdersQuery->get();
            $allNotes = $allNotesQuery->get();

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
