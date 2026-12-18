<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Infile;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Drivers\Infile\InfileProvider;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Exceptions\InvalidResponseException;
use Technovation\FelGt\Exceptions\ValidationException;

/**
 * URLs completas por operacion (`urls`), identificador de anulacion, UUID de la anulacion y XML certificado.
 */
final class InfileOperationUrlsTest extends TestCase
{
    private const SIGN_HOST = 'https://firmador-prueba.invalid/firma/v1';
    private const CERTIFY_HOST = 'https://certificador-prueba.invalid/fel/certificacion/v2';
    private const VOID_HOST = 'https://anulador-prueba.invalid/fel/anulacion/v2/dte/';
    private const UNIFIED_URL = 'https://unificado-prueba.invalid/proceso/unificado';
    private const DOC_UUID = '00000000-0000-4000-8000-000000000001';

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
     * @param array<string, string> $urls
     */
    private function credentials(array $urls, ?string $baseUrl = null, array $paths = []): InfileCredentials
    {
        return new InfileCredentials(
            InfileFixtures::USER,
            InfileFixtures::SIGNING_KEY,
            InfileFixtures::API_KEY,
            InfileFixtures::IDENTIFIER,
            Environment::Test,
            $baseUrl,
            $paths,
            $urls,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode(InfileFixtures::fixture($name), true, 512, JSON_THROW_ON_ERROR);
    }

    private function voidRequest(?string $identifier = null): VoidRequest
    {
        return new VoidRequest(
            self::DOC_UUID,
            'Error ficticio',
            new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            InfileFixtures::ISSUER_NIT,
            InfileFixtures::RECEIVER_NIT,
            new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('America/Guatemala')),
            $identifier,
        );
    }

    public function test_unified_url_is_used_as_given(): void
    {
        Http::fake([self::UNIFIED_URL => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200)]);

        $this->provider()->issue(InfileFixtures::document(), $this->credentials(['unified' => self::UNIFIED_URL]));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::UNIFIED_URL);
    }

    public function test_separate_flow_signs_and_certifies_on_different_hosts(): void
    {
        Http::fake([
            self::SIGN_HOST => Http::response($this->fixture('firma-ok.json'), 200),
            self::CERTIFY_HOST => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $credentials = $this->credentials(['sign' => self::SIGN_HOST, 'certify' => self::CERTIFY_HOST]);
        $result = $this->provider(['flow' => 'separado'])->issue(InfileFixtures::document(), $credentials);

        $this->assertSame(self::DOC_UUID, $result->uuid);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SIGN_HOST && isset($request->data()['llave']));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::CERTIFY_HOST && $request->hasHeader('Llave', InfileFixtures::API_KEY));
    }

    public function test_void_signs_on_the_signer_host_and_cancels_on_the_void_host(): void
    {
        Http::fake([
            self::SIGN_HOST => Http::response($this->fixture('firma-ok.json'), 200),
            self::VOID_HOST => Http::response(['resultado' => true, 'uuid' => '00000000-0000-4000-9000-000000000009', 'fecha' => '2026-12-17T10:00:00-06:00'], 200),
        ]);

        $result = $this->provider()->void($this->voidRequest(), $this->credentials(['sign' => self::SIGN_HOST, 'void' => self::VOID_HOST]));

        $this->assertTrue($result->confirmed);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SIGN_HOST && $request->data()['es_anulacion'] === 'S');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::VOID_HOST);
    }

    public function test_urls_take_priority_over_base_url_and_paths_and_the_rest_falls_back_to_them(): void
    {
        $base = 'https://emisor-prueba.invalid/infile';
        Http::fake([
            self::SIGN_HOST => Http::response($this->fixture('firma-ok.json'), 200),
            $base . '/certificar' => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $credentials = $this->credentials(['sign' => self::SIGN_HOST], $base, ['sign' => '/ignorada', 'certify' => '/certificar']);
        $this->provider(['flow' => 'separado'])->issue(InfileFixtures::document(), $credentials);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SIGN_HOST);
        Http::assertSent(fn (Request $request): bool => $request->url() === $base . '/certificar');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/ignorada'));
    }

    public function test_invalid_operation_urls_are_rejected_by_the_credentials(): void
    {
        $cases = [
            'http fuera de pruebas locales' => ['sign' => 'http://firmador.example.com/firma'],
            'credenciales embebidas' => ['certify' => 'https://usuario:clave@certificador.example.com/x'],
            'consulta' => ['void' => 'https://anulador.example.com/x?token=1'],
            'sin esquema' => ['unified' => 'anulador.example.com/x'],
            'operacion desconocida' => ['otra' => 'https://anulador.example.com/x'],
        ];

        foreach ($cases as $label => $urls) {
            try {
                $this->credentials($urls);
                $this->fail("Debía rechazar: {$label}");
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('urls.', implode(';', $exception->errors()), $label);
            }
        }
    }

    public function test_http_to_localhost_is_allowed_only_in_test_environment(): void
    {
        $this->assertSame('http://localhost:8080/firma', $this->credentials(['sign' => 'http://localhost:8080/firma'])->urls['sign']);

        $this->expectException(ValidationException::class);

        new InfileCredentials('u', 'k', 'a', 'i', Environment::Production, null, [], ['sign' => 'http://localhost:8080/firma']);
    }

    public function test_urls_are_not_exposed_with_secrets_in_debug_output(): void
    {
        $dump = print_r($this->credentials(['sign' => self::SIGN_HOST]), true);

        $this->assertStringNotContainsString(InfileFixtures::API_KEY, $dump);
        $this->assertStringContainsString(self::SIGN_HOST, $dump);
    }

    public function test_void_uses_the_consumer_identifier_when_given(): void
    {
        Http::fake([
            '*/firma' => Http::response($this->fixture('firma-ok.json'), 200),
            '*/anular' => Http::response(['resultado' => true, 'uuid' => '00000000-0000-4000-9000-000000000009'], 200),
        ]);
        $credentials = $this->credentials(['sign' => 'https://f.invalid/firma', 'void' => 'https://a.invalid/anular']);

        $this->provider()->void($this->voidRequest('ANUL-EMPRESA-7-DOC-15'), $credentials);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://a.invalid/anular'
            && $request->hasHeader('Identificador', 'ANUL-EMPRESA-7-DOC-15'));
    }

    public function test_void_identifier_defaults_to_anul_plus_uuid(): void
    {
        $this->assertSame('ANUL-' . self::DOC_UUID, $this->voidRequest()->effectiveIdentifier());
    }

    public function test_blank_void_identifier_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->voidRequest('   ');
    }

    public function test_void_result_exposes_the_void_authorization_uuid_apart_from_the_document_uuid(): void
    {
        Http::fake([
            '*/firma' => Http::response($this->fixture('firma-ok.json'), 200),
            '*/anular' => Http::response(['resultado' => true, 'uuid' => '00000000-0000-4000-9000-000000000009'], 200),
        ]);
        $credentials = $this->credentials(['sign' => 'https://f.invalid/firma', 'void' => 'https://a.invalid/anular']);

        $result = $this->provider()->void($this->voidRequest(), $credentials);

        $this->assertSame(self::DOC_UUID, $result->uuid);
        $this->assertSame('00000000-0000-4000-9000-000000000009', $result->voidUuid);
    }

    public function test_void_uuid_is_null_when_the_response_does_not_carry_it(): void
    {
        Http::fake([
            '*/firma' => Http::response($this->fixture('firma-ok.json'), 200),
            '*/anular' => Http::response(['resultado' => true], 200),
        ]);
        $credentials = $this->credentials(['sign' => 'https://f.invalid/firma', 'void' => 'https://a.invalid/anular']);

        $this->assertNull($this->provider()->void($this->voidRequest(), $credentials)->voidUuid);
    }

    public function test_issue_exposes_the_certified_xml(): void
    {
        Http::fake([self::UNIFIED_URL => Http::response($this->fixture('respuesta-certificacion-ok.json'), 200)]);

        $result = $this->provider()->issue(InfileFixtures::document(), $this->credentials(['unified' => self::UNIFIED_URL]));

        $this->assertStringStartsWith('<dte:GTDocumento', (string) $result->certifiedXml);
    }

    public function test_certified_xml_in_base64_is_decoded(): void
    {
        $body = $this->fixture('respuesta-certificacion-ok.json');
        $xml = (string) $body['xml_certificado'];
        $body['xml_certificado'] = base64_encode($xml);
        Http::fake([self::UNIFIED_URL => Http::response($body, 200)]);

        $result = $this->provider()->issue(InfileFixtures::document(), $this->credentials(['unified' => self::UNIFIED_URL]));

        $this->assertSame($xml, $result->certifiedXml);
    }

    public function test_successful_response_without_certified_xml_is_an_invalid_response_error(): void
    {
        $body = $this->fixture('respuesta-certificacion-ok.json');
        unset($body['xml_certificado']);
        Http::fake([self::UNIFIED_URL => Http::response($body, 200)]);

        $this->expectException(InvalidResponseException::class);

        $this->provider()->issue(InfileFixtures::document(), $this->credentials(['unified' => self::UNIFIED_URL]));
    }

    public function test_certified_xml_that_is_neither_xml_nor_base64_xml_is_an_invalid_response_error(): void
    {
        $body = $this->fixture('respuesta-certificacion-ok.json');
        $body['xml_certificado'] = 'esto no es xml';
        Http::fake([self::UNIFIED_URL => Http::response($body, 200)]);

        $this->expectException(InvalidResponseException::class);

        $this->provider()->issue(InfileFixtures::document(), $this->credentials(['unified' => self::UNIFIED_URL]));
    }
}