<?php

namespace App\Core;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class BranchContext
{
    public static function activeBranchId(?User $user = null): ?int
    {
        $user ??= Auth::user();
        if (! $user) {
            return null;
        }

        if ($user->isAdminToko()) {
            return $user->branch_id;
        }

        $allowed = $user->accessibleBranchIds();
        if ($allowed !== null && count($allowed) === 1) {
            return $allowed[0];
        }

        $selected = session('owner_branch_id');
        if (is_numeric($selected)) {
            $id = (int) $selected;
            if ($user->canAccessBranch($id)) {
                return $id;
            }
            session()->forget('owner_branch_id');
        }

        return null;
    }

    public static function resolveWriteBranchId(?int $requestedBranchId, ?User $user = null): int
    {
        $user ??= Auth::user();
        if ($user->isAdminToko()) {
            return (int) $user->branch_id;
        }

        if ($requestedBranchId && $user->canAccessBranch($requestedBranchId)) {
            return $requestedBranchId;
        }

        $active = self::activeBranchId($user);
        if ($active && $user->canAccessBranch($active)) {
            return $active;
        }

        return (int) self::accessibleBranchesQuery($user)->value('id');
    }

    public static function accessibleBranchesQuery(?User $user = null, bool $onlyActive = false): Builder
    {
        $user ??= Auth::user();
        $query = Branch::query()->orderBy('name');

        if ($onlyActive) {
            $query->where('is_active', true);
        }

        $allowed = $user?->accessibleBranchIds();
        if ($allowed !== null) {
            $query->whereIn('id', $allowed ?: [-1]);
        }

        return $query;
    }

    public static function applyScope(Builder $query, string $column = 'branch_id', ?User $user = null): Builder
    {
        $user ??= Auth::user();
        $branchId = self::activeBranchId($user);
        if ($branchId !== null) {
            return $query->where($column, $branchId);
        }

        $allowed = $user?->accessibleBranchIds();
        if ($allowed !== null) {
            return $query->whereIn($column, $allowed ?: [-1]);
        }

        return $query;
    }
}
