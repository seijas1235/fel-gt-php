<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Digifact;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Drivers\Digifact\DigifactProvider;
use Technovation\FelGt\Drivers\Digifact\TokenStore;
use Technovation\FelGt\Enums\Environment;

/**
 * Override de URL base y rutas por llamada en Digifact, rutas oficiales y aislamiento del token por URL.
 */
final class DigifactEndpointTest extends TestCase
{
    private const TEST_BASE = 'https://testnucgt.digifact.com/api';
    private const PRODUCTION_BASE = 'https://nucgt.digifact.com/gt.com.apinuc/api';
    private const OVERRIDE_BASE = 'https://emisor-prueba.invalid/fel';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function provider(mixed $cache = null): DigifactProvider
    {
        return DigifactProvider::fromConfig(DigifactFixtures::config(['retry_sleep_ms' => 0]), null, $cache);
    }

    private function credentials(string $baseUrl = self::OVERRIDE_BASE, array $paths = [], Environment $environment = Environment::Test): DigifactCredentials
    {
        return new DigifactCredentials(DigifactFixtures::ISSUER_NIT, DigifactFixtures::USER, DigifactFixtures::PASSWORD, $environment, $baseUrl, $paths);
    }

    public function test_base_url_and_paths_given_by_the_call_replace_the_configuration(): void
    {
        Http::fake([
            self::OVERRIDE_BASE . '/auth/token' => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            self::OVERRIDE_BASE . '/certificar*' => Http::response(DigifactFixtures::json('certifica-ok.json'), 200),
        ]);

        $result = $this->provider()->issue(
            DigifactFixtures::document(),
            $this->credentials(self::OVERRIDE_BASE, ['login' => '/auth/token', 'certify' => '/certificar']),
        );

        $this->assertTrue($result->success);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::OVERRIDE_BASE . '/certificar?'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'testnucgt.digifact.com'));
    }

    public function test_official_test_routes_send_json_to_the_nuc_endpoints(): void
    {
        Http::fake([
            self::TEST_BASE . '/login/get_token' => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            self::TEST_BASE . '/v2/transform/nuc_json*' => Http::response(DigifactFixtures::json('certifica-ok.json'), 200),
            self::TEST_BASE . '/GetDocument*' => Http::response(DigifactFixtures::json('consulta-ok.json'), 200),
        ]);

        $provider = $this->provider();
        $provider->issue(DigifactFixtures::document(), $this->credentials(self::TEST_BASE));
        $provider->find(DigifactFixtures::AUTH_UUID, $this->credentials(self::TEST_BASE));

        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), self::TEST_BASE . '/v2/transform/nuc_json?')
                && $request->method() === 'POST'
                && str_contains($request->header('Content-Type')[0] ?? '', 'application/json');
        });
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'GET'
                && str_starts_with($request->url(), self::TEST_BASE . '/GetDocument?')
                && str_contains($request->url(), 'AUTHNUMBER=' . DigifactFixtures::AUTH_UUID)
                && str_contains($request->url(), 'TAXID=000012345679');
        });
    }

    public function test_production_login_uses_the_production_base_url(): void
    {
        Http::fake([
            self::PRODUCTION_BASE . '/login/get_token' => Http::response(DigifactFixtures::json('login-ok.json'), 200),
        ]);

        $this->provider()->checkCredentials($this->credentials(self::PRODUCTION_BASE, [], Environment::Production));

        Http::assertSent(fn (Request $request): bool => $request->url() === self::PRODUCTION_BASE . '/login/get_token');
    }

    public function test_same_issuer_with_another_base_url_logs_in_again_and_gets_its_own_cache_key(): void
    {
        $logins = [];

        Http::fake(function (Request $request) use (&$logins) {
            if (str_ends_with(strtok($request->url(), '?'), '/login/get_token')) {
                $logins[] = $request->url();

                return Http::response(['Token' => 'TOKEN-' . count($logins), 'expira_en' => '12/31/2099 11:59:59 PM'], 200);
            }

            return Http::response(DigifactFixtures::json('certifica-ok.json'), 200);
        });

        $provider = $this->provider(Cache::store('array'));
        $first = 'https://a-emisor.invalid/api';
        $second = 'https://b-emisor.invalid/api';

        $provider->issue(DigifactFixtures::document(), $this->credentials($first));
        $provider->issue(DigifactFixtures::document(), $this->credentials($second));
        $provider->issue(DigifactFixtures::document(), $this->credentials($first));

        $this->assertCount(2, $logins, 'Cada URL base tiene su propio token; el segundo envio reutiliza el de la primera.');

        $store = new TokenStore(null);
        $this->assertNotSame(
            $store->keyFor($this->credentials($first), $first),
            $store->keyFor($this->credentials($first), $second),
        );
    }

    public function test_token_cache_key_does_not_contain_the_base_url_or_the_secrets(): void
    {
        $key = (new TokenStore(null))->keyFor($this->credentials(self::OVERRIDE_BASE), self::OVERRIDE_BASE);

        $this->assertStringNotContainsString('emisor-prueba', $key);
        $this->assertStringNotContainsString(DigifactFixtures::PASSWORD, $key);
        $this->assertStringNotContainsString(DigifactFixtures::USER, $key);
    }
}
