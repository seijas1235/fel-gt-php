<?php

declare(strict_types=1);

namespace Technovation\FelGt;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Technovation\FelGt\Contracts\Provider;
use Technovation\FelGt\Drivers\Digifact\DigifactProvider;
use Technovation\FelGt\Data\ResolvedIssuer;
use Technovation\FelGt\Drivers\Infile\InfileProvider;
use Technovation\FelGt\Enums\Rounding;
use Technovation\FelGt\Exceptions\ConfigurationException;
use Technovation\FelGt\Support\ConfigIssuerResolver;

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
                    $this->rounding($app),
                );
            });

            $manager->extend('digifact', function () use ($app): Provider {
                return DigifactProvider::fromConfig(
                    (array) $app['config']->get('fel-gt.drivers.digifact', []),
                    $this->logger($app),
                    $this->tokenCache($app),
                    $this->rounding($app),
                );
            });

            $this->registerIssuerMode($manager, $app);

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
     * Modo `single`: registra un resolver que devuelve el unico emisor de `fel-gt.single_issuer`.
     * En modo `multi` no se registra ninguno: cada llamada debe entregar su emisor y sus credenciales.
     */
    private function registerIssuerMode(FelGtManager $manager, Application $app): void
    {
        $mode = $app['config']->get('fel-gt.mode', 'multi');

        if ($mode === 'multi') {
            return;
        }

        if ($mode !== 'single') {
            throw new ConfigurationException('fel-gt.mode debe ser "multi" o "single".');
        }

        $manager->resolveIssuerUsing(function (string $issuerKey) use ($app): ResolvedIssuer {
            $singleIssuer = (array) $app['config']->get('fel-gt.single_issuer', []);

            return (new ConfigIssuerResolver($singleIssuer))->resolve($issuerKey);
        });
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
     * Modo de redondeo (`fel-gt.rounding`): per_line (por defecto) o per_document.
     */
    private function rounding(Application $app): Rounding
    {
        $value = $app['config']->get('fel-gt.rounding', Rounding::PerLine->value);
        $rounding = is_string($value) ? Rounding::tryFrom($value) : null;

        if ($rounding === null) {
            throw new ConfigurationException('fel-gt.rounding debe ser "per_line" o "per_document".');
        }

        return $rounding;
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
