<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Digifact;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Drivers\Digifact\DigifactProvider;
use Technovation\FelGt\Drivers\Digifact\TokenStore;
use Technovation\FelGt\Exceptions\AuthenticationException;

final class DigifactAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function provider(array $config = [], mixed $cache = null): DigifactProvider
    {
        return DigifactProvider::fromConfig(DigifactFixtures::config($config), null, $cache);
    }

    private function loginCount(): int
    {
        $count = 0;

        Http::assertSent(function (Request $request) use (&$count): bool {
            if (str_starts_with($request->url(), DigifactFixtures::LOGIN)) {
                $count++;
            }

            return true;
        });

        return $count;
    }

    public function test_each_issuer_gets_its_own_login_and_token(): void
    {
        $tokens = [];

        Http::fake(function (Request $request) use (&$tokens) {
            if (str_starts_with($request->url(), DigifactFixtures::LOGIN)) {
                $nit = (string) $request->data()['Username'];
                $token = 'TOKEN-' . substr($nit, 3, 12);
                $tokens[] = $token;

                return Http::response(['Token' => $token, 'expira_en' => '12/31/2099 11:59:59 PM'], 200);
            }

            return Http::response(DigifactFixtures::json('certifica-ok.json'), 200);
        });

        $provider = $this->provider();
        $provider->issue(DigifactFixtures::document(), DigifactFixtures::credentials(DigifactFixtures::ISSUER_NIT));
        $provider->issue(DigifactFixtures::document(), DigifactFixtures::credentials(DigifactFixtures::SECOND_ISSUER_NIT));
        $provider->issue(DigifactFixtures::document(), DigifactFixtures::credentials(DigifactFixtures::ISSUER_NIT));

        $this->assertSame(2, $this->loginCount(), 'Cada emisor inicia sesión una vez; el token se reutiliza.');
        $this->assertCount(2, array_unique($tokens));
    }

    public function test_token_is_cached_in_the_configured_cache_store_with_an_issuer_key(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::CERTIFY . '*' => Http::response(DigifactFixtures::json('certifica-ok.json'), 200),
        ]);

        $store = Cache::store('array');
        $this->provider([], $store)->issue(DigifactFixtures::document(), DigifactFixtures::credentials());

        $key = (new TokenStore($store))->keyFor(DigifactFixtures::credentials(), DigifactFixtures::BASE);

        $this->assertSame(DigifactFixtures::TOKEN, $store->get($key));
        $this->assertStringNotContainsString('12345679', $key);
        $this->assertStringNotContainsString(DigifactFixtures::USER, $key);
    }

    public function test_expired_token_is_renewed_once_and_the_call_is_repeated(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::sequence()
                ->push(DigifactFixtures::json('login-ok.json'), 200)
                ->push(['Token' => 'TOKEN-NUEVO', 'expira_en' => '12/31/2099 11:59:59 PM'], 200),
            DigifactFixtures::CERTIFY . '*' => Http::sequence()
                ->push('', 401)
                ->push(DigifactFixtures::json('certifica-ok.json'), 200),
        ]);

        $result = $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());

        $this->assertTrue($result->success);
        $this->assertSame(2, $this->loginCount());

        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), DigifactFixtures::CERTIFY)
                && $request->header('Authorization')[0] === 'TOKEN-NUEVO';
        });
    }

    public function test_second_401_after_renewal_is_an_authentication_exception(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::CERTIFY . '*' => Http::response('', 401),
        ]);

        $this->expectException(AuthenticationException::class);

        $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());
    }

    public function test_login_without_token_is_rejected_without_leaking_the_password(): void
    {
        Http::fake([DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-rechazo.json'), 200)]);

        try {
            $this->provider()->checkCredentials(DigifactFixtures::credentials());
            $this->fail('Se esperaba AuthenticationException.');
        } catch (AuthenticationException $exception) {
            $this->assertStringContainsString('Credenciales incorrectas', $exception->getMessage());
            $this->assertStringNotContainsString(DigifactFixtures::PASSWORD, $exception->getMessage());
        }
    }

    public function test_login_http_401_is_an_authentication_exception(): void
    {
        Http::fake([DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-rechazo.json'), 401)]);

        $this->expectException(AuthenticationException::class);

        $this->provider()->checkCredentials(DigifactFixtures::credentials());
    }

    public function test_login_sends_the_full_login_username_and_password(): void
    {
        Http::fake([DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200)]);

        $this->provider()->checkCredentials(DigifactFixtures::credentials());

        Http::assertSent(function (Request $request): bool {
            return $request->url() === DigifactFixtures::LOGIN
                && $request->data()['Username'] === 'GT.000012345679.' . DigifactFixtures::USER
                && $request->data()['Password'] === DigifactFixtures::PASSWORD;
        });
    }

    public function test_expiry_is_read_in_guatemala_time_and_falls_back_to_the_default(): void
    {
        $parsed = TokenStore::parseExpiry('12/31/2099 11:59:59 PM', 3600);

        $this->assertSame('2099-12-31 23:59:59', $parsed->setTimezone(new DateTimeZone('America/Guatemala'))->format('Y-m-d H:i:s'));

        $fallback = TokenStore::parseExpiry('no es fecha', 3600);

        $this->assertGreaterThan(time() + 3500, $fallback->getTimestamp());
        $this->assertLessThanOrEqual(time() + 3700, $fallback->getTimestamp());
    }

    public function test_token_is_not_stored_when_it_expires_within_the_margin(): void
    {
        $store = new TokenStore(null, 300);
        $key = 'fel-gt:digifact:token:prueba';

        $store->put($key, 'TOKEN-CORTO', new DateTimeImmutable('+2 minutes'));

        $this->assertNull($store->get($key));
    }
}
