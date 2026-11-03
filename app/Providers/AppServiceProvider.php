<?php

namespace App\Providers;

use App\Services\SportsDataClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SportsDataClient::class, fn () => new SportsDataClient(
            baseUrl: config('services.sportsdata.base_url'),
            apiKey: config('services.sportsdata.key'),
            account: config('services.sportsdata.account'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
