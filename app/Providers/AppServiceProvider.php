<?php

namespace App\Providers;

use App\Models\Service;
use App\Policies\ServicePolicy;
use App\View\Composers\BusinessComposer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.app');

        Gate::policy(Service::class, ServicePolicy::class);

        View::composer(['layouts.app', 'layouts.guest'], BusinessComposer::class);
    }
}
