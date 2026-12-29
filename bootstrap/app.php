<?php

use App\Http\Middleware\BlacklistApiAuth;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureBranchActive;
use App\Http\Middleware\EnsureNotReadOnly;
use App\Http\Middleware\EnsureOwner;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'administrator' => EnsureAdministrator::class,
            'owner' => EnsureOwner::class,
            'branch.active' => EnsureBranchActive::class,
            'writable' => EnsureNotReadOnly::class,
            'blacklist.api' => BlacklistApiAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $e): bool {
            error_log('[RENTALIN] '.$e::class.': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());

            return false;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
