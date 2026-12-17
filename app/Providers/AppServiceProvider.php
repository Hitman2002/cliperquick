<?php

namespace App\Providers;

use App\Services\MediaEngine\MediaEngineClientInterface;
use App\Services\MediaEngine\MockMediaEngineClient;
use App\Services\SportsDataClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MediaEngineClientInterface::class, function (): MediaEngineClientInterface {
            if (config('media_engine.driver') !== 'mock') {
                throw new \LogicException('Media Engine integration is disabled.');
            }

            return new MockMediaEngineClient;
        });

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
