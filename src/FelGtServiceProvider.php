<?php

declare(strict_types=1);

namespace TechPos\FelGt;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use TechPos\FelGt\Contracts\Provider;
use TechPos\FelGt\Drivers\Infile\InfileProvider;

/**
 * Registra el manager como singleton, el driver Infile y publica la configuracion. Sin migraciones ni rutas.
 * El driver Digifact se registrará en F4.
 */
final class FelGtServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/fel-gt.php', 'fel-gt');

        $this->app->singleton(FelGtManager::class, function (Application $app): FelGtManager {
            $manager = new FelGtManager((string) $app['config']->get('fel-gt.default', 'infile'));

            $manager->extend('infile', function () use ($app): Provider {
                return InfileProvider::fromConfig(
                    (array) $app['config']->get('fel-gt.drivers.infile', []),
                    $this->logger($app),
                );
            });

            return $manager;
        });

        $this->app->alias(FelGtManager::class, 'fel-gt');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/fel-gt.php' => config_path('fel-gt.php'),
        ], 'fel-gt-config');
    }

    /**
     * Logger de metadatos del driver. Sin canal configurado no se registra nada.
     */
    private function logger(Application $app): ?Closure
    {
        $channel = $app['config']->get('fel-gt.logging.channel');

        if (!is_string($channel) || $channel === '') {
            return null;
        }

        return static function (array $context) use ($channel): void {
            Log::channel($channel)->info('FEL driver', $context);
        };
    }
}
