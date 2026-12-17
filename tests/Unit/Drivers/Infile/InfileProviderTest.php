<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Unit\Drivers\Infile;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use TechPos\FelGt\Contracts\Credentials;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Drivers\Infile\InfileProvider;
use TechPos\FelGt\Data\Phrase;
use TechPos\FelGt\Enums\Currency;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\Enums\VatAffiliation;
use TechPos\FelGt\Exceptions\AuthenticationException;
use TechPos\FelGt\Exceptions\ConfigurationException;
use TechPos\FelGt\Exceptions\RejectedByCertifierException;
use TechPos\FelGt\Exceptions\ServiceUnavailableException;
use TechPos\FelGt\Exceptions\UnsupportedOperationException;
use TechPos\FelGt\Exceptions\ValidationException;

final class InfileProviderTest extends TestCase
{
    private const BASE = 'https://infile-pruebas.invalid';
    private const UNIFIED = self::BASE . '/por-confirmar/proceso-unificado';
    private const SIGN = self::BASE . '/por-confirmar/firma';
    private const CERTIFY = self::BASE . '/por-confirmar/certificacion';
    private const VOID = self::BASE . '/fel/anulacion/v2/dte/';

    /**
     * @var list<array<string, mixed>>
     */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->logs = [];
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function provider(array $config = []): InfileProvider
    {
        return InfileProvider::fromConfig(
            InfileFixtures::config(['retry_sleep_ms' => 0] + $config),
            function (array $context): void {
                $this->logs[] = $context;
            },
        );
    }

    public function test_unified_issue_posts_signed_free_xml_with_headers_and_returns_the_uuid(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->fixtureJson('respuesta-certificacion-ok.json'), 200)]);

        $result = $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());

        $this->assertTrue($result->success);
        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);
        $this->assertSame('ABCD1234', $result->series);
        $this->assertSame('100001', $result->number);
        $this->assertNotNull($result->certifiedAt);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $xml = base64_decode((string) $request->data()['xml_dte'], true);

            return $request->url() === self::UNIFIED
                && $request->hasHeader('Usuario', InfileFixtures::USER)
                && $request->hasHeader('Llave', InfileFixtures::API_KEY)
                && $request->hasHeader('Identificador', 'TEST-0001')
                && $request->data()['nit_emisor'] === '12345679'
                && $request->data()['correo_copia'] === 'emisor@example.test'
                && is_string($xml)
                && str_contains($xml, '<dte:GTDocumento');
        });
    }

    public function test_separate_flow_signs_first_and_certifies_the_signed_document(): void
    {
        $signed = $this->fixtureJson('firma-ok.json');
        Http::fake([
            self::SIGN => Http::response($signed, 200),
            self::CERTIFY => Http::response($this->fixtureJson('respuesta-certificacion-ok.json'), 200),
        ]);

        $provider = $this->provider(['flow' => 'separado']);
        $result = $provider->issue(InfileFixtures::document(), InfileFixtures::credentials());

        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SIGN
            && $request->data()['es_anulacion'] === 'N'
            && $request->data()['alias'] === InfileFixtures::USER
            && $request->data()['llave'] === InfileFixtures::SIGNING_KEY);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::CERTIFY
            && $request->data()['xml_dte'] === 'PGRzOmFsZ28tZmljdGljaW8vPg=='
            && $request->hasHeader('Identificador', 'TEST-0001'));
    }

    public function test_each_issue_call_uses_its_own_credentials_and_nothing_is_shared(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->fixtureJson('respuesta-certificacion-ok.json'), 200)]);

        $provider = $this->provider();
        $other = new InfileCredentials('OTRO-FICTICIO', 'FIRMA-OTRA', 'API-OTRA', 'ID-OTRO', Environment::Test);

        $provider->issue(InfileFixtures::document(), InfileFixtures::credentials());
        $provider->issue(InfileFixtures::document(), $other);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Usuario', 'OTRO-FICTICIO'));
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Usuario', InfileFixtures::USER));
    }

    public function test_void_signs_the_annulment_with_es_anulacion_and_posts_it(): void
    {
        Http::fake([
            self::SIGN => Http::response($this->fixtureJson('firma-ok.json'), 200),
            self::VOID => Http::response(['resultado' => true, 'uuid' => '00000000-0000-4000-8000-000000000001', 'fecha' => '2026-12-17T10:00:00-06:00'], 200),
        ]);

        $result = $this->provider()->void($this->voidRequest(), InfileFixtures::credentials());

        $this->assertTrue($result->confirmed);
        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SIGN
            && $request->data()['es_anulacion'] === 'S');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::VOID
            && $request->data()['nit_emisor'] === '12345679'
            && $request->hasHeader('Identificador', 'ANUL-00000000-0000-4000-8000-000000000001'));
    }

    public function test_void_without_original_document_data_fails_before_any_request(): void
    {
        Http::fake();

        $this->expectException(ValidationException::class);

        try {
            $this->provider()->void(new VoidRequest(
                '00000000-0000-4000-8000-000000000001',
                'Error ficticio',
                new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            ), InfileFixtures::credentials());
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_unauthorized_response_is_an_authentication_error_and_is_not_retried(): void
    {
        Http::fake([self::UNIFIED => Http::response(['resultado' => false], 401)]);

        try {
            $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba AuthenticationException.');
        } catch (AuthenticationException) {
            Http::assertSentCount(1);
        }
    }

    public function test_server_errors_are_retried_with_the_same_identifier_then_reported_as_unavailable(): void
    {
        Http::fake([self::UNIFIED => Http::response(['error' => 'caido'], 503)]);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba ServiceUnavailableException.');
        } catch (ServiceUnavailableException) {
            Http::assertSentCount(3);
            Http::assertSent(fn (Request $request): bool => $request->hasHeader('Identificador', 'TEST-0001'));
        }
    }

    public function test_connection_failures_are_retried_and_then_reported_as_unavailable(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts): void {
            $attempts++;

            throw new ConnectionException('Tiempo agotado (ficticio)');
        });

        try {
            $this->provider(['retries' => 1])->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba ServiceUnavailableException.');
        } catch (ServiceUnavailableException) {
            $this->assertSame(2, $attempts);
        }
    }

    public function test_a_retry_after_a_server_error_can_succeed_without_creating_another_document(): void
    {
        Http::fake([
            self::UNIFIED => Http::sequence()
                ->push(['error' => 'caido'], 500)
                ->push($this->fixtureJson('respuesta-certificacion-ok.json'), 200),
        ]);

        $result = $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());

        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);
        Http::assertSentCount(2);
    }

    public function test_rejection_by_the_sat_lists_the_certifier_messages(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->fixtureJson('respuesta-rechazo-validacion.json'), 200)]);

        try {
            $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba RejectedByCertifierException.');
        } catch (RejectedByCertifierException $exception) {
            $this->assertCount(2, $exception->certifierMessages());
            $this->assertStringContainsString('Frase obligatoria', $exception->getMessage());
        }
    }

    public function test_answer_without_resultado_is_a_service_error(): void
    {
        Http::fake([self::UNIFIED => Http::response(['otra' => 'cosa'], 200)]);

        $this->expectException(ServiceUnavailableException::class);

        $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());
    }

    public function test_secrets_in_certifier_messages_are_masked(): void
    {
        Http::fake([self::UNIFIED => Http::response([
            'resultado' => false,
            'descripcion' => 'Credenciales inválidas password=ficticio123',
            'descripcion_errores' => [],
        ], 200)]);

        try {
            $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba RejectedByCertifierException.');
        } catch (RejectedByCertifierException $exception) {
            $this->assertStringNotContainsString('ficticio123', $exception->getMessage());
        }
    }

    public function test_logs_never_contain_credentials_or_fiscal_data(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->fixtureJson('respuesta-certificacion-ok.json'), 200)]);

        $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());

        $logged = json_encode($this->logs, JSON_THROW_ON_ERROR);

        foreach ([InfileFixtures::USER, InfileFixtures::SIGNING_KEY, InfileFixtures::API_KEY, InfileFixtures::IDENTIFIER, InfileFixtures::ISSUER_NIT, InfileFixtures::RECEIVER_NIT, 'emisor@example.test', 'cliente@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $logged);
        }

        $this->assertNotEmpty($this->logs);
        $this->assertSame('infile', $this->logs[0]['driver']);
    }

    public function test_unsupported_document_type_fails_before_any_request(): void
    {
        Http::fake();

        try {
            $this->provider()->issue(
                InfileFixtures::document(['type' => DocumentType::SmallTaxpayerInvoice, 'phrases' => [new Phrase(3, 1)]]),
                InfileFixtures::credentials(),
            );
            $this->fail('Se esperaba UnsupportedOperationException.');
        } catch (UnsupportedOperationException) {
            Http::assertNothingSent();
        }
    }

    public function test_credentials_of_another_driver_are_rejected(): void
    {
        $other = new class implements Credentials {
            public function driver(): string
            {
                return 'digifact';
            }

            public function environment(): Environment
            {
                return Environment::Test;
            }
        };

        $this->expectException(ConfigurationException::class);

        $this->provider()->issue(InfileFixtures::document(), $other);
    }

    public function test_supports_every_type_except_the_unsupported_ones(): void
    {
        $provider = $this->provider();

        foreach ([DocumentType::Invoice, DocumentType::CambiariaInvoice, DocumentType::SpecialInvoice, DocumentType::CreditAdvice, DocumentType::CreditNote, DocumentType::DebitNote, DocumentType::Receipt, DocumentType::DonationReceipt] as $type) {
            $this->assertTrue($provider->supports($type), $type->value);
        }

        $this->assertFalse($provider->supports(DocumentType::SmallTaxpayerInvoice));
        $this->assertFalse($provider->supports(DocumentType::SmallTaxpayerCambiaria));
        $this->assertFalse($provider->supports(DocumentType::Export));
    }

    public function test_find_is_not_supported_and_credentials_check_uses_only_local_data(): void
    {
        Http::fake();
        $provider = $this->provider();

        try {
            $provider->find('00000000-0000-4000-8000-000000000001', InfileFixtures::credentials());
            $this->fail('Se esperaba UnsupportedOperationException.');
        } catch (UnsupportedOperationException) {
            $this->assertTrue($provider->checkCredentials(InfileFixtures::credentials()));
            Http::assertNothingSent();
        }
    }

    public function test_missing_url_for_the_environment_is_a_configuration_error(): void
    {
        $provider = $this->provider(['urls' => ['pruebas' => '', 'produccion' => 'https://produccion.invalid']]);

        $this->expectException(ConfigurationException::class);

        $provider->checkCredentials(InfileFixtures::credentials(Environment::Test));
    }

    public function test_affiliation_and_currency_values_come_from_the_document(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->fixtureJson('respuesta-certificacion-ok.json'), 200)]);

        $document = InfileFixtures::document(['currency' => Currency::Dollar]);
        $this->provider()->issue($document, InfileFixtures::credentials());

        $this->assertSame(VatAffiliation::General, $document->issuer->vatAffiliation);
        Http::assertSent(fn (Request $request): bool => str_contains(base64_decode((string) $request->data()['xml_dte'], true) ?: '', 'CodigoMoneda="USD"'));
    }

    private function voidRequest(): VoidRequest
    {
        return new VoidRequest(
            '00000000-0000-4000-8000-000000000001',
            'Error de digitación ficticio',
            new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            InfileFixtures::ISSUER_NIT,
            InfileFixtures::RECEIVER_NIT,
            new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('America/Guatemala')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fixtureJson(string $name): array
    {
        return json_decode(InfileFixtures::fixture($name), true, 512, JSON_THROW_ON_ERROR);
    }
}
