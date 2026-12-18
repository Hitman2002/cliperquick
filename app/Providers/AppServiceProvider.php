<?php

namespace App\Providers;

use App\Models\User;
use App\Services\MediaEngine\ChannelMonitoringSource;
use App\Services\MediaEngine\MediaEngineClientInterface;
use App\Services\MediaEngine\PersistentMockMediaEngineClient;
use App\Services\SportsDataClient;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PersistentMockMediaEngineClient::class);

        $this->app->singleton(MediaEngineClientInterface::class, function (): MediaEngineClientInterface {
            if (config('media_engine.driver') !== 'mock') {
                throw new \LogicException('Media Engine integration is disabled.');
            }

            return $this->app->make(PersistentMockMediaEngineClient::class);
        });

        $this->app->singleton(ChannelMonitoringSource::class, function (): ChannelMonitoringSource {
            if (config('media_engine.driver') !== 'mock') {
                throw new \LogicException('Media Engine integration is disabled.');
            }

            return $this->app->make(PersistentMockMediaEngineClient::class);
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
        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
            $expiresInMinutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            if ($user->invitation_pending) {
                return (new MailMessage)
                    ->subject('Pozivnica za CliperQuick')
                    ->greeting('Pozvani ste u CliperQuick')
                    ->line('Kreiran vam je nalog. Postavite lozinku da biste mogli da se prijavite.')
                    ->action('Postavite lozinku', $url)
                    ->line('Link važi '.$expiresInMinutes.' minuta.');
            }

            return (new MailMessage)
                ->subject('Promena lozinke za CliperQuick')
                ->line('Zatražena je promena lozinke za vaš nalog.')
                ->action('Promenite lozinku', $url)
                ->line('Link važi '.$expiresInMinutes.' minuta.');
        });
    }
}
