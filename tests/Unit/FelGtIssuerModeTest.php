<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit;

use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Data\ResolvedIssuer;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Exceptions\ConfigurationException;
use Technovation\FelGt\FelGtManager;
use Technovation\FelGt\FelGtServiceProvider;
use Technovation\FelGt\Tests\Unit\Drivers\Infile\InfileFixtures;

final class FelGtIssuerModeTest extends TestCase
{
    /**
     * @param \Illuminate\Foundation\Application $app
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [FelGtServiceProvider::class];
    }

    public function test_default_mode_is_multi_and_has_no_global_issuer(): void
    {
        $manager = $this->app->make(FelGtManager::class);

        $this->assertSame('multi', $this->app['config']->get('fel-gt.mode'));

        $this->expectException(ConfigurationException::class);

        $manager->resolveIssuer('10');
    }

    public function test_single_mode_resolves_the_configured_issuer_for_any_key(): void
    {
        $this->useSingleIssuer();

        $manager = $this->app->make(FelGtManager::class);
        $resolved = $manager->resolveIssuer('cualquier-clave');

        $this->assertInstanceOf(ResolvedIssuer::class, $resolved);
        $this->assertSame('EMISOR FICTICIO SOCIEDAD ANONIMA', $resolved->issuer->legalName);
        $this->assertSame('infile', $resolved->credentials->driver());
    }

    public function test_single_mode_with_missing_values_fails_when_resolving(): void
    {
        $this->app['config']->set('fel-gt.mode', 'single');

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('/driver: obligatorio/');

        $this->app->make(FelGtManager::class)->resolveIssuer('10');
    }

    public function test_an_explicit_resolver_replaces_the_single_issuer(): void
    {
        $this->useSingleIssuer();

        $manager = $this->app->make(FelGtManager::class);
        $manager->resolveIssuerUsing(static fn (): ResolvedIssuer => new ResolvedIssuer(
            InfileFixtures::issuer(),
            InfileFixtures::credentials(Environment::Production),
        ));

        $resolved = $manager->resolveIssuer('10');

        $this->assertSame(Environment::Production, $resolved->credentials->environment());
    }

    public function test_an_unknown_mode_is_a_configuration_error(): void
    {
        $this->app['config']->set('fel-gt.mode', 'otro');

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('/fel-gt.mode/');

        $this->app->make(FelGtManager::class);
    }

    private function useSingleIssuer(): void
    {
        $this->app['config']->set('fel-gt.mode', 'single');
        $this->app['config']->set('fel-gt.single_issuer', [
            'driver' => 'infile',
            'environment' => 'pruebas',
            'tax_id' => '1234567-9',
            'legal_name' => 'EMISOR FICTICIO SOCIEDAD ANONIMA',
            'trade_name' => 'EMISOR FICTICIO',
            'establishment_code' => '1',
            'vat_affiliation' => 'GEN',
            'email' => null,
            'address' => [
                'line' => 'Calle ficticia 1-23',
                'municipality' => 'Municipio ficticio',
                'department' => 'Departamento ficticio',
                'postal_code' => '',
            ],
            'base_url' => null,
            'user' => 'USUARIO-FICTICIO',
            'password' => null,
            'signing_key' => 'LLAVE-FIRMA-FICTICIA',
            'api_key' => 'LLAVE-API-FICTICIA',
            'identifier' => 'IDENT-FICTICIO',
        ]);
    }
}
