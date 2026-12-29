<?php

namespace App\Modules\Activity;

use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $search = trim((string) $request->query('q', ''));
        $branchFilter = $user->hasBranchScopeSwitcher() ? $request->query('branch', BranchContext::activeBranchId($user) ?? 'all') : $user->branch_id;

        $query = ActivityLog::query()->with(['user', 'branch'])->orderByDesc('created_at')->orderByDesc('id');
        $allowedIds = $user->accessibleBranchIds();

        if ($user->isAdminToko()) {
            $query->where('branch_id', $user->branch_id);
        } elseif (is_numeric($branchFilter)) {
            $branchId = (int) $branchFilter;
            if (! $user->canAccessBranch($branchId)) {
                abort(403);
            }
            $query->where('branch_id', $branchId);
        } elseif ($allowedIds !== null) {
            $query->whereIn('branch_id', $allowedIds ?: [-1]);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('branch', fn ($bq) => $bq->where('name', 'like', "%{$search}%"));
            });
        }

        return view('activity.index', [
            'logs' => $query->paginate(30)->withQueryString(),
            'search' => $search,
            'branchFilter' => $branchFilter,
            'branches' => BranchContext::accessibleBranchesQuery($user)->get(),
        ]);
    }
}
