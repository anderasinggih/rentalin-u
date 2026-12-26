<?php

namespace App\Core;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;

class ActivityRecorder
{
    public static function record(string $action, string $description, ?int $branchId = null): void
    {
        $user = Auth::user();

        ActivityLog::create([
            'branch_id' => $branchId ?? ($user?->branch_id),
            'user_id' => $user?->id,
            'action' => $action,
            'description' => $description,
            'created_at' => now(),
        ]);
    }
}
