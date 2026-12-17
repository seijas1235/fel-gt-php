<?php

declare(strict_types=1);

namespace TechPos\FelGt;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use TechPos\FelGt\Contracts\Provider;
use TechPos\FelGt\Drivers\Digifact\DigifactProvider;
use TechPos\FelGt\Drivers\Infile\InfileProvider;

/**
 * Registra el manager como singleton, los drivers Infile y Digifact, y publica la configuracion. Sin migraciones ni rutas.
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

            $manager->extend('digifact', function () use ($app): Provider {
                return DigifactProvider::fromConfig(
                    (array) $app['config']->get('fel-gt.drivers.digifact', []),
                    $this->logger($app),
                    $this->tokenCache($app),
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
     * Caché de tokens de Digifact. Sin `fel-gt.token_cache_store` el token se guarda en memoria del proceso.
     */
    private function tokenCache(Application $app): ?CacheRepository
    {
        $store = $app['config']->get('fel-gt.token_cache_store');

        if (!is_string($store) || $store === '') {
            return null;
        }

        return $app['cache']->store($store);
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
