<?php

namespace App\Providers;

use App\Support\ProductContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\TelescopeServiceProvider as BaseTelescopeServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ProductContext::class, function (): ProductContext {
            $request = $this->app->bound('request') ? $this->app->make('request') : null;

            return ProductContext::none($request?->getHost() ?? '');
        });

        if ($this->app->environment('local') && class_exists(BaseTelescopeServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('invitation-landing', function (Request $request) {
            $limit = (int) config('flexee.invitation_landing_rate_limit_per_hour', 5);

            return Limit::perHour($limit)->by($request->ip() ?: 'unknown');
        });

        RateLimiter::for('invitation-registration', function (Request $request) {
            $limit = (int) config('flexee.invitation_registration_rate_limit_per_hour', 3);

            return Limit::perHour($limit)->by($request->ip() ?: 'unknown');
        });
    }
}
