<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Unit\Drivers\Infile;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Drivers\Infile\InfileProvider;
use TechPos\FelGt\Enums\Environment;

/**
 * Override de URL base y rutas por llamada en Infile: sin `.env` ni configuracion global del emisor.
 */
final class InfileEndpointTest extends TestCase
{
    private const OVERRIDE_BASE = 'https://emisor-prueba.invalid/infile';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function provider(array $config = []): InfileProvider
    {
        return InfileProvider::fromConfig(InfileFixtures::config(['retry_sleep_ms' => 0] + $config));
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode(InfileFixtures::fixture($name), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_unified_flow_uses_the_base_url_and_path_given_by_the_call(): void
    {
        Http::fake([
            self::OVERRIDE_BASE . '/proceso' => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $credentials = new InfileCredentials(
            InfileFixtures::USER,
            InfileFixtures::SIGNING_KEY,
            InfileFixtures::API_KEY,
            InfileFixtures::IDENTIFIER,
            Environment::Test,
            self::OVERRIDE_BASE,
            ['unified' => '/proceso'],
        );

        $result = $this->provider()->issue(InfileFixtures::document(), $credentials);

        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::OVERRIDE_BASE . '/proceso');
    }

    public function test_separate_flow_uses_the_overridden_sign_and_certify_paths(): void
    {
        Http::fake([
            self::OVERRIDE_BASE . '/firmar' => Http::response($this->fixture('firma-ok.json'), 200),
            self::OVERRIDE_BASE . '/certificar' => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $credentials = new InfileCredentials(
            InfileFixtures::USER,
            InfileFixtures::SIGNING_KEY,
            InfileFixtures::API_KEY,
            InfileFixtures::IDENTIFIER,
            Environment::Test,
            self::OVERRIDE_BASE,
            ['sign' => '/firmar', 'certify' => '/certificar'],
        );

        $result = $this->provider(['flow' => 'separado'])->issue(InfileFixtures::document(), $credentials);

        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::OVERRIDE_BASE . '/firmar');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::OVERRIDE_BASE . '/certificar');
    }

    public function test_without_override_the_configured_url_and_path_are_used(): void
    {
        Http::fake([
            'https://infile-pruebas.invalid/por-confirmar/proceso-unificado' => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://infile-pruebas.invalid/por-confirmar/proceso-unificado');
    }
}
