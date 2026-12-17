<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Unit;

use Orchestra\Testbench\TestCase;
use TechPos\FelGt\FelGtManager;
use TechPos\FelGt\FelGtServiceProvider;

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

    public function test_configuration_contains_no_secret_keys(): void
    {
        $config = $this->app['config']->get('fel-gt');
        $flattened = $this->flatten($config);

        foreach (array_keys($flattened) as $key) {
            $this->assertDoesNotMatchRegularExpression('/password|secret|signing|api_?key|token(?!_cache)/i', $key);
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
