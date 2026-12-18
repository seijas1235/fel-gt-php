<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Infile;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Drivers\Infile\InfileProvider;
use Technovation\FelGt\Enums\Environment;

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
            'https://infile-pruebas.invalid/proceso-unificado' => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://infile-pruebas.invalid/proceso-unificado');
    }

    public function test_default_configuration_points_to_the_documented_infile_hosts_and_paths(): void
    {
        $settings = InfileFixtures::settings();
        $defaults = (require dirname(__DIR__, 4) . '/config/fel-gt.php')['drivers']['infile'];

        $this->assertSame('https://certificador.feel.com.gt', $defaults['urls']['pruebas']);
        $this->assertSame('https://certificador.feel.com.gt', $defaults['urls']['produccion']);
        $this->assertSame('https://signer-emisores.feel.com.gt', $defaults['sign_urls']['pruebas']);
        $this->assertSame('/sign_solicitud_firmas/firma_xml', $defaults['paths']['sign']);
        $this->assertSame('/fel/certificacion/v2/dte/', $defaults['paths']['certify']);
        $this->assertSame('/fel/anulacion/v2/dte/', $defaults['paths']['void']);
        $this->assertSame('separado', $defaults['flow']);
        $this->assertSame('/sign_solicitud_firmas/firma_xml', $settings->path('sign'));
    }

    public function test_sign_uses_the_signer_host_unless_the_call_brings_its_own_base_url(): void
    {
        $settings = InfileFixtures::settings();

        $this->assertSame(
            'https://firmador-pruebas.invalid/sign_solicitud_firmas/firma_xml',
            $settings->operationUrl('sign', InfileFixtures::credentials()),
        );
        $this->assertSame(
            'https://infile-pruebas.invalid/fel/certificacion/v2/dte/',
            $settings->operationUrl('certify', InfileFixtures::credentials()),
        );
    }
}
