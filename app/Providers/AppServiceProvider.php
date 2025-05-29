<?php

namespace App\Providers;

use App\Policies\RolePolicy;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use App\Permission\CustomPermissionRegistrar;
use Spatie\Permission\PermissionRegistrar;
use Illuminate\Support\Facades\DB;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Gate::policy(Role::class,RolePolicy::class);
        $this->app->bind(PermissionRegistrar::class, CustomPermissionRegistrar::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super-Admin') ? true : null;
        });

        DB::listen(function($query) {
            \Log::info("Query: " . $query->sql . " | Bindings: " . json_encode($query->bindings));
        });
    }
}
