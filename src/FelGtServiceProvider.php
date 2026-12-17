<?php

declare(strict_types=1);

namespace TechPos\FelGt;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Registra el manager como singleton y publica la configuracion. Sin migraciones ni rutas.
 * Los drivers se registran en F3/F4; hasta entonces `driver()` lanza ConfigurationException.
 */
final class FelGtServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/fel-gt.php', 'fel-gt');

        $this->app->singleton(FelGtManager::class, function (Application $app): FelGtManager {
            return new FelGtManager((string) $app['config']->get('fel-gt.default', 'infile'));
        });

        $this->app->alias(FelGtManager::class, 'fel-gt');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/fel-gt.php' => config_path('fel-gt.php'),
        ], 'fel-gt-config');
    }
}
