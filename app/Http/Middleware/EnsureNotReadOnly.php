<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isSupervisor()) {
            abort(403, 'Akun Supervisor hanya memiliki akses baca.');
        }

        return $next($request);
    }
}
