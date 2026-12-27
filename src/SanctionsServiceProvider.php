<?php

declare(strict_types=1);

namespace Sanctions;

use GuzzleHttp\Client;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Sanctions\Console\UpdateSanctions;

final class SanctionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/sanctions.php', 'sanctions');
        $this->app->bindIf(SanctionsFile::class, static fn (): SanctionsFile => new SanctionsFile(new Client));
    }

    public function boot(): void
    {
        // Config is read when the scheduler resolves, so a value set after boot still counts.
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            if (config('sanctions.schedule')) {
                // Hourly, so that a new app has a list within the hour and a failed download is tried again.
                $schedule->command('sanctions:update --if-due')->hourly()->withoutOverlapping(60)->onOneServer()->runInBackground();
            }
        });

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([UpdateSanctions::class]);
        $this->publishes([__DIR__ . '/../config/sanctions.php' => config_path('sanctions.php')], 'sanctions-config');
        $this->publishesMigrations([__DIR__ . '/../database/migrations' => database_path('migrations')], 'sanctions-migrations');
    }
}
