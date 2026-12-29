<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureBranchActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->isAdministrator()) {
            return $next($request);
        }

        $blockedAdmin = $user->isAdminToko() && $user->branch && ! $user->branch->is_active;
        $blockedMultiScoped = ($user->isOwner() || $user->isSupervisor())
            && ! $user->hasAllBranches()
            && $user->branches()->exists()
            && ! $user->branches()->where('is_active', true)->exists();

        if ($blockedAdmin || $blockedMultiScoped) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Cabang Anda sedang dinonaktifkan. Hubungi Administrator.']);
        }

        return $next($request);
    }
}
