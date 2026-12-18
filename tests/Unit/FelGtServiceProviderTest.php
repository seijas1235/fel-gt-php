<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit;

use Orchestra\Testbench\TestCase;
use Technovation\FelGt\FelGtManager;
use Technovation\FelGt\FelGtServiceProvider;

final class FelGtServiceProviderTest extends TestCase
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

    public function test_manager_is_a_singleton_with_the_configured_default_driver(): void
    {
        $manager = $this->app->make(FelGtManager::class);

        $this->assertInstanceOf(FelGtManager::class, $manager);
        $this->assertSame($manager, $this->app->make('fel-gt'));
        $this->assertSame('infile', $manager->defaultDriver());
    }

    public function test_rounding_defaults_to_per_line_and_accepts_per_document(): void
    {
        $this->assertSame('per_line', $this->app['config']->get('fel-gt.rounding'));

        $this->app['config']->set('fel-gt.rounding', 'per_document');
        $this->app->forgetInstance(FelGtManager::class);

        $this->assertInstanceOf(\Technovation\FelGt\Contracts\Provider::class, $this->app->make(FelGtManager::class)->driver('infile'));
    }

    public function test_invalid_rounding_is_a_configuration_error(): void
    {
        $this->app['config']->set('fel-gt.rounding', 'por_mitad');
        $this->app->forgetInstance(FelGtManager::class);

        $this->expectException(\Technovation\FelGt\Exceptions\ConfigurationException::class);

        $this->app->make(FelGtManager::class)->driver('infile');
    }

    public function test_configuration_holds_no_secret_values_by_default(): void
    {
        $config = $this->app['config']->get('fel-gt');
        $flattened = $this->flatten($config);

        foreach ($flattened as $key => $value) {
            if (preg_match('/password|secret|signing|api_?key|identifier|token(?!_cache)/i', $key) === 1) {
                $this->assertTrue($value === null || $value === '', "La clave {$key} debe venir vacia por defecto.");
            }
        }
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function flatten(array $values, string $prefix = ''): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (is_array($value)) {
                $result += $this->flatten($value, $path);
            } else {
                $result[$path] = $value;
            }
        }

        return $result;
    }
}
