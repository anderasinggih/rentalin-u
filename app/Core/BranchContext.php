<?php

namespace App\Core;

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

        $selected = session('owner_branch_id');

        return is_numeric($selected) ? (int) $selected : null;
    }

    public static function resolveWriteBranchId(?int $requestedBranchId, ?User $user = null): int
    {
        $user ??= Auth::user();
        if ($user->isAdminToko()) {
            return (int) $user->branch_id;
        }

        if ($requestedBranchId) {
            return $requestedBranchId;
        }

        $active = self::activeBranchId($user);
        if ($active) {
            return $active;
        }

        return (int) \App\Models\Branch::query()->value('id');
    }

    public static function applyScope(Builder $query, string $column = 'branch_id', ?User $user = null): Builder
    {
        $branchId = self::activeBranchId($user);
        if ($branchId !== null) {
            $query->where($column, $branchId);
        }

        return $query;
    }
}
