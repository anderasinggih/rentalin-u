<?php

namespace App\Providers;

use App\Core\BranchContext;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.rentalin');

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', function ($view) {
            $user = Auth::user();
            $view->with([
                'navBranches' => $user?->hasBranchScopeSwitcher() ? BranchContext::accessibleBranchesQuery($user)->get() : collect(),
                'navActiveBranchId' => BranchContext::activeBranchId($user),
            ]);
        });
    }
}
