<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Menu;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Permissions live in the database. Returning null lets normal policies still run.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ? true : null);

        View::composer(['layouts.app', 'dashboard'], function ($view) {
            $view->with('menu', Menu::for(auth()->user()));
        });
    }
}
