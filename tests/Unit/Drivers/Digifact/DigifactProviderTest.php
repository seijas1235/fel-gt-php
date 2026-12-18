<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Digifact;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Data\Complement;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Drivers\Digifact\DigifactProvider;
use Technovation\FelGt\Enums\DocumentState;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Exceptions\AuthenticationException;
use Technovation\FelGt\Exceptions\ConfigurationException;
use Technovation\FelGt\Exceptions\DuplicateReferenceException;
use Technovation\FelGt\Exceptions\RejectedByCertifierException;
use Technovation\FelGt\Exceptions\ServiceUnavailableException;
use Technovation\FelGt\Exceptions\UnsupportedOperationException;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\IdempotencyKey;

final class DigifactProviderTest extends TestCase
{
    /**
     * @var list<array<string, scalar|null>>
     */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->logs = [];
        Http::preventStrayRequests();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function provider(array $config = []): DigifactProvider
    {
        return DigifactProvider::fromConfig(
            DigifactFixtures::config($config),
            function (array $context): void {
                $this->logs[] = $context;
            },
        );
    }

    /**
     * Login y certificación correctos, con la respuesta de certificación indicada.
     *
     * @param array<int, mixed> $certifyResponses respuestas de certificación en orden
     */
    private function fakeFlow(array $certifyResponses = []): void
    {
        $certify = Http::response(DigifactFixtures::json('certifica-ok.json'), 200);

        if ($certifyResponses !== []) {
            $certify = Http::sequence();

            foreach ($certifyResponses as [$body, $status]) {
                $certify->push($body, $status);
            }
        }

        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::CERTIFY . '*' => $certify,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sentCertifyBody(): array
    {
        $body = null;

        Http::assertSent(function (Request $request) use (&$body): bool {
            if (str_starts_with($request->url(), DigifactFixtures::CERTIFY)) {
                $body = $request->data();
            }

            return str_starts_with($request->url(), DigifactFixtures::CERTIFY);
        });

        return (array) $body;
    }

    public function test_issue_certifies_each_supported_type_and_returns_the_authorization(): void
    {
        $this->fakeFlow();

        foreach ([DocumentType::Invoice, DocumentType::CambiariaInvoice, DocumentType::SpecialInvoice, DocumentType::CreditNote, DocumentType::DebitNote] as $type) {
            $document = DigifactFixtures::document($type, [
                'referenceNote' => $type->requiresReferenceNote() ? DigifactFixtures::referenceNote() : null,
            ]);

            $result = $this->provider()->issue($document, DigifactFixtures::credentials());

            $this->assertTrue($result->success);
            $this->assertSame(DigifactFixtures::AUTH_UUID, $result->uuid);
            $this->assertSame('FIC', $result->series);
            $this->assertSame('100001', $result->number);
            $this->assertNotNull($result->certifiedAt);
            $this->assertSame('<dte:GTDocumento>FICTICIO</dte:GTDocumento>', $result->certifiedXml);
        }
    }

    public function test_issue_sends_taxid_padded_raw_token_and_plain_user(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());

        Http::assertSent(function (Request $request): bool {
            if (!str_starts_with($request->url(), DigifactFixtures::CERTIFY)) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query['TAXID'] === '000012345679'
                && $query['FORMAT'] === 'XML'
                && $query['USERNAME'] === DigifactFixtures::USER
                && $request->header('Authorization')[0] === DigifactFixtures::TOKEN;
        });
    }

    public function test_fcam_sends_one_entry_per_payment_term_in_the_complement(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(DocumentType::CambiariaInvoice), DigifactFixtures::credentials());

        $body = $this->sentCertifyBody();
        $complement = $this->complement($body, 'FCAMB');

        $this->assertSame('COMPLEMENTO', $complement['Type']);
        $this->assertCount(2, $complement['AditionalData']['Data']);
        $this->assertSame(
            ['NumeroAbono', 'FechaVencimiento', 'MontoAbono'],
            array_column($complement['AditionalData']['Data'][1]['Info'], 'Name'),
        );
        $this->assertSame('2', $complement['AditionalData']['Data'][1]['Info'][0]['Value']);
        $this->assertSame('2027-02-15', $complement['AditionalData']['Data'][1]['Info'][1]['Value']);
        $this->assertSame('112.00', $complement['AditionalData']['Data'][1]['Info'][2]['Value']);
    }

    public function test_fesp_sends_the_special_retentions_and_no_phrases(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(DocumentType::SpecialInvoice), DigifactFixtures::credentials());

        $body = $this->sentCertifyBody();
        $complement = $this->complement($body, 'FESP');
        $values = array_column($complement['AditionalInfo'], 'Value', 'Name');

        $this->assertSame('11.20', $values['RetencionISR']);
        $this->assertSame('188.80', $values['TotalMenosRetenciones']);
        $this->assertArrayNotHasKey('AdditionlInfo', $body['Seller']);
    }

    public function test_notes_send_the_origin_data_and_the_reason(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(DocumentType::CreditNote, [
            'referenceNote' => DigifactFixtures::referenceNote(),
        ]), DigifactFixtures::credentials());

        $body = $this->sentCertifyBody();
        $origin = $this->complement($body, 'NCRE');
        $values = array_column($origin['AditionalInfo'], 'Value', 'Name');

        $this->assertSame(DigifactFixtures::ORIGIN_UUID, $values['NumeroAutorizacionDocumentoOrigen']);
        $this->assertSame('2026-12-01', $values['FechaEmisionDocumentoOrigen']);
        $this->assertSame('Devolución ficticia', $values['MotivoAjuste']);
        $this->assertSame('99', $values['NumeroDocumentoOrigen']);
        $this->assertSame('FIC', $values['SerieDocumentoOrigen']);
    }

    public function test_payload_carries_the_idempotency_reference_as_adenda_with_validation(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());

        $adenda = $this->complement($this->sentCertifyBody(), 'ADENDA');
        $flag = $adenda['AditionalInfo'][0];

        $this->assertSame('TEST-FACT-0001', $adenda['Code']);
        $this->assertSame('VALIDAR_REFERENCIA_INTERNA', $flag['Name']);
        $this->assertSame('VALIDAR', $flag['Value']);
    }

    public function test_unsupported_types_are_refused_before_any_request(): void
    {
        Http::fake();

        $refused = 0;

        foreach ([DocumentType::SmallTaxpayerCambiaria, DocumentType::DonationReceipt, DocumentType::Export] as $type) {
            $this->assertFalse($this->provider()->supports($type));

            try {
                $this->provider()->issue(DigifactFixtures::document($type, [
                    'items' => [DigifactFixtures::item()],
                    'phrases' => [],
                ]), DigifactFixtures::credentials());
            } catch (UnsupportedOperationException) {
                $refused++;
            }
        }

        $this->assertSame(3, $refused);
        Http::assertNothingSent();
    }

    public function test_supports_small_taxpayer_invoice_credit_advice_and_receipt(): void
    {
        foreach ([DocumentType::SmallTaxpayerInvoice, DocumentType::CreditAdvice, DocumentType::Receipt] as $type) {
            $this->assertTrue($this->provider()->supports($type), $type->value);
        }

        $this->assertFalse($this->provider()->supports(DocumentType::SmallTaxpayerCambiaria));
        $this->assertFalse($this->provider()->supports(DocumentType::DonationReceipt));
    }

    public function test_small_taxpayer_invoice_sends_items_without_tax_and_phrase_3_1(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(DocumentType::SmallTaxpayerInvoice, [
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(3, 1)],
        ]), DigifactFixtures::credentials());

        $body = $this->sentCertifyBody();

        $this->assertSame('FPEQ', $body['Header']['DocType']);
        $this->assertNull($body['Items'][0]['Taxes']);
        $this->assertSame('224.00', $body['Items'][0]['Totals']['TotalItem']);
        $this->assertSame('224.00', $body['Totals']['GrandTotal']['InvoiceTotal']);
        $this->assertContains(['Name' => 'TipoFrase', 'Data' => '1', 'Value' => '3'], $body['Seller']['AdditionlInfo']);
    }

    public function test_small_taxpayer_invoice_without_phrase_3_1_is_a_validation_error_without_request(): void
    {
        Http::fake();

        $this->expectException(ValidationException::class);

        $this->provider()->issue(DigifactFixtures::document(DocumentType::SmallTaxpayerInvoice, [
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(1, 1)],
        ]), DigifactFixtures::credentials());
    }

    public function test_credit_advice_sends_items_without_tax_and_the_items_grand_total(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(DocumentType::CreditAdvice, [
            'items' => [$this->itemWithoutTax()],
        ]), DigifactFixtures::credentials());

        $body = $this->sentCertifyBody();

        $this->assertSame('NABN', $body['Header']['DocType']);
        $this->assertCount(1, $body['Items']);
        $this->assertNull($body['Items'][0]['Taxes']);
        $this->assertSame('224.00', $body['Totals']['GrandTotal']['InvoiceTotal']);
    }

    public function test_receipt_sends_items_without_tax_and_its_receipt_phrase(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(DocumentType::Receipt, [
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(4, 6)],
        ]), DigifactFixtures::credentials());

        $body = $this->sentCertifyBody();

        $this->assertSame('RECI', $body['Header']['DocType']);
        $this->assertNull($body['Items'][0]['Taxes']);
        $this->assertSame('224.00', $body['Items'][0]['Totals']['TotalItem']);
        $this->assertContains(['Name' => 'TipoFrase', 'Data' => '1', 'Value' => '4'], $body['Seller']['AdditionlInfo']);
    }

    private function itemWithoutTax(): Item
    {
        return new Item(ItemType::Service, 'Servicio ficticio', '2', 'UNI', '112.00', '0', [], true);
    }

    public function test_non_iva_and_exempt_taxes_are_unsupported(): void
    {
        Http::fake();

        $this->expectException(UnsupportedOperationException::class);

        $this->provider()->issue(DigifactFixtures::document(DocumentType::Invoice, [
            'items' => [$this->itemWithTaxes([Tax::exempt(TaxType::TimbrePrensa)])],
        ]), DigifactFixtures::credentials());
    }

    public function test_exempt_iva_is_unsupported_until_confirmed(): void
    {
        Http::fake();

        $this->expectException(UnsupportedOperationException::class);

        $this->provider()->issue(DigifactFixtures::document(DocumentType::Invoice, [
            'items' => [$this->itemWithTaxes([new Tax(TaxType::Iva, Tax::UNIT_EXEMPT)])],
        ]), DigifactFixtures::credentials());
    }

    public function test_export_complement_and_free_addenda_are_unsupported(): void
    {
        Http::fake();

        $this->expectException(UnsupportedOperationException::class);

        $this->provider()->issue(DigifactFixtures::document(DocumentType::Invoice, [
            'complements' => [new Complement('Exportacion', ['INCOTERM' => 'FOB'])],
        ]), DigifactFixtures::credentials());
    }

    public function test_free_addenda_are_unsupported(): void
    {
        Http::fake();

        $this->expectException(UnsupportedOperationException::class);

        $this->provider()->issue(DigifactFixtures::document(DocumentType::Invoice, [
            'addenda' => ['CorrelativoInterno' => 'FAC-1'],
        ]), DigifactFixtures::credentials());
    }

    public function test_missing_cambiaria_or_special_complement_is_a_validation_error_without_request(): void
    {
        Http::fake();

        try {
            $this->provider()->issue(DigifactFixtures::document(DocumentType::CambiariaInvoice, ['complements' => []]), DigifactFixtures::credentials());
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        Http::assertNothingSent();
    }

    public function test_certifier_rejection_maps_to_rejected_exception_with_message(): void
    {
        $this->fakeFlow([[DigifactFixtures::json('certifica-rechazo.json'), 200]]);

        try {
            $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());
            $this->fail('Se esperaba RejectedByCertifierException.');
        } catch (RejectedByCertifierException $exception) {
            $this->assertStringContainsString('Error ficticio de validación', $exception->getMessage());
        }
    }

    public function test_duplicate_reference_maps_to_duplicate_exception(): void
    {
        $this->fakeFlow([[DigifactFixtures::json('certifica-duplicado.json'), 200]]);

        $this->expectException(DuplicateReferenceException::class);

        $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());
    }

    public function test_server_error_retries_with_the_same_payload_then_fails(): void
    {
        $this->fakeFlow([['', 503], ['', 503], ['', 503]]);

        try {
            $this->provider(['retries' => 2])->issue(DigifactFixtures::document(), DigifactFixtures::credentials());
            $this->fail('Se esperaba ServiceUnavailableException.');
        } catch (ServiceUnavailableException) {
            Http::assertSentCount(4); // login + 3 intentos de certificación
        }

        $bodies = [];

        Http::assertSent(function (Request $request) use (&$bodies): bool {
            if (str_starts_with($request->url(), DigifactFixtures::CERTIFY)) {
                $bodies[] = json_encode($request->data());
            }

            return true;
        });

        $this->assertCount(3, $bodies);
        $this->assertCount(1, array_unique($bodies), 'Los reintentos deben enviar el mismo cuerpo y la misma referencia.');
    }

    public function test_connection_error_is_service_unavailable(): void
    {
        Http::fake(function (Request $request) {
            if (str_starts_with($request->url(), DigifactFixtures::LOGIN)) {
                return Http::response(DigifactFixtures::json('login-ok.json'), 200);
            }

            throw new ConnectionException('Conexión ficticia cerrada');
        });

        $this->expectException(ServiceUnavailableException::class);

        $this->provider(['retries' => 0])->issue(DigifactFixtures::document(), DigifactFixtures::credentials());
    }

    public function test_void_cancels_the_authorization_with_the_issuer_data(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::VOID => Http::response(DigifactFixtures::json('anulacion-ok.json'), 200),
        ]);

        $result = $this->provider()->void($this->voidRequest(), DigifactFixtures::credentials());

        $this->assertTrue($result->confirmed);
        $this->assertSame(DigifactFixtures::AUTH_UUID, $result->uuid);

        Http::assertSent(function (Request $request): bool {
            if (!str_starts_with($request->url(), DigifactFixtures::VOID)) {
                return false;
            }

            $data = $request->data();

            return $data['TaxId'] === '12345679'
                && $data['Autorizacion'] === DigifactFixtures::AUTH_UUID
                && $data['IdReceptor'] === '76543218'
                && $data['FechaEmisionDocumentoAnular'] === '2026-12-17T10:00:00'
                && $data['MotivoAnulacion'] === 'Error ficticio'
                && $data['Username'] === DigifactFixtures::USER;
        });
    }

    public function test_void_result_exposes_the_void_authorization_apart_from_the_original_uuid(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::VOID => Http::response(DigifactFixtures::json('anulacion-ok.json'), 200),
        ]);

        $result = $this->provider()->void($this->voidRequest(), DigifactFixtures::credentials());

        $this->assertSame('00000000-0000-4000-8000-00000000d001', $result->voidUuid);
    }

    public function test_void_uuid_is_null_when_digifact_does_not_return_it(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::VOID => Http::response(['Codigo' => 1], 200),
        ]);

        $result = $this->provider()->void($this->voidRequest(), DigifactFixtures::credentials());

        $this->assertTrue($result->confirmed);
        $this->assertNull($result->voidUuid);
    }

    public function test_issue_exposes_the_decoded_certified_xml(): void
    {
        $this->fakeFlow();

        $result = $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());

        $this->assertNotNull($result->certifiedXml);
        $this->assertStringStartsWith('<', (string) $result->certifiedXml);
    }

    public function test_void_rejection_maps_to_rejected_exception(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::VOID => Http::response(DigifactFixtures::json('anulacion-rechazo.json'), 200),
        ]);

        $this->expectException(RejectedByCertifierException::class);

        $this->provider()->void($this->voidRequest(), DigifactFixtures::credentials());
    }

    public function test_void_without_original_issue_date_fails_before_any_request(): void
    {
        Http::fake();

        $this->expectException(ValidationException::class);

        $this->provider()->void(new VoidRequest(
            DigifactFixtures::AUTH_UUID,
            'Error ficticio',
            new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            DigifactFixtures::ISSUER_NIT,
            '76543218',
            null,
        ), DigifactFixtures::credentials());
    }

    public function test_find_returns_the_certified_xml_or_not_found(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::DOCUMENT . '*' => Http::sequence()
                ->push(DigifactFixtures::json('consulta-ok.json'), 200)
                ->push(DigifactFixtures::json('consulta-vacia.json'), 200),
        ]);

        $found = $this->provider()->find(DigifactFixtures::AUTH_UUID, DigifactFixtures::credentials());
        $missing = $this->provider()->find(DigifactFixtures::AUTH_UUID, DigifactFixtures::credentials());

        $this->assertSame(DocumentState::Certified, $found->state);
        $this->assertSame('<dte:GTDocumento>FICTICIO</dte:GTDocumento>', $found->certifiedXml);
        $this->assertSame(DocumentState::NotFound, $missing->state);
    }

    public function test_find_rejects_a_malformed_uuid_without_request(): void
    {
        Http::fake();

        $this->expectException(ValidationException::class);

        $this->provider()->find('no-es-uuid', DigifactFixtures::credentials());
    }

    public function test_credit_note_total_posts_to_ncredtotal_with_the_reference(): void
    {
        Http::fake([
            DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200),
            DigifactFixtures::CREDIT_NOTE_TOTAL => Http::response(DigifactFixtures::json('certifica-ok.json'), 200),
        ]);

        $result = $this->provider()->creditNoteTotal(
            DigifactFixtures::referenceNote(),
            new IdempotencyKey('NCT-0001'),
            DigifactFixtures::credentials(),
        );

        $this->assertSame(DigifactFixtures::AUTH_UUID, $result->uuid);

        Http::assertSent(function (Request $request): bool {
            if (!str_starts_with($request->url(), DigifactFixtures::CREDIT_NOTE_TOTAL)) {
                return false;
            }

            $data = $request->data();

            return $data['Authnumber'] === DigifactFixtures::ORIGIN_UUID
                && $data['ReferenciaInterna'] === 'NCT-0001'
                && $data['Formatos'] === 'xml';
        });
    }

    public function test_logs_contain_metadata_only_and_no_secrets(): void
    {
        $this->fakeFlow();

        $this->provider()->issue(DigifactFixtures::document(), DigifactFixtures::credentials());

        $encoded = json_encode($this->logs, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($this->logs);
        $this->assertStringNotContainsString(DigifactFixtures::PASSWORD, $encoded);
        $this->assertStringNotContainsString(DigifactFixtures::TOKEN, $encoded);
        $this->assertStringNotContainsString(DigifactFixtures::USER, $encoded);
        $this->assertStringNotContainsString('12345679', $encoded);
        $this->assertStringNotContainsString('emisor@example.test', $encoded);
    }

    public function test_text_with_quotes_backslashes_ampersands_and_accents_round_trips_in_json(): void
    {
        $this->fakeFlow();

        $description = 'Café "Ñandú" \\ & <tag> — 100%';

        $this->provider()->issue(DigifactFixtures::document(DocumentType::Invoice, [
            'items' => [DigifactFixtures::item($description)],
        ]), DigifactFixtures::credentials());

        $items = $this->sentCertifyBody()['Items'];

        $this->assertSame($description, $items[0]['Description']);
    }

    public function test_check_credentials_logs_in_and_returns_true(): void
    {
        Http::fake([DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-ok.json'), 200)]);

        $this->assertTrue($this->provider()->checkCredentials(DigifactFixtures::credentials()));
    }

    public function test_a_different_credential_class_is_a_configuration_error(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->provider()->issue(DigifactFixtures::document(), new InfileCredentials(
            'USUARIO', 'LLAVE-FIRMA', 'LLAVE-API', 'IDENT', Environment::Test,
        ));
    }

    public function test_login_rejection_is_an_authentication_exception(): void
    {
        Http::fake([DigifactFixtures::LOGIN => Http::response(DigifactFixtures::json('login-rechazo.json'), 200)]);

        $this->expectException(AuthenticationException::class);

        $this->provider()->checkCredentials(DigifactFixtures::credentials());
    }

    /**
     * @param list<\Technovation\FelGt\Data\Tax> $taxes
     */
    private function itemWithTaxes(array $taxes): Item
    {
        return new Item(
            type: ItemType::Service,
            description: 'Servicio ficticio',
            quantity: '1',
            unit: 'UNI',
            unitPrice: '100.00',
            discount: '0',
            taxes: $taxes,
        );
    }

    private function voidRequest(): VoidRequest
    {
        $timezone = new DateTimeZone('America/Guatemala');

        return new VoidRequest(
            DigifactFixtures::AUTH_UUID,
            'Error ficticio',
            new DateTimeImmutable('2026-12-17 12:00:00', $timezone),
            DigifactFixtures::ISSUER_NIT,
            '76543218',
            new DateTimeImmutable('2026-12-17 10:00:00', $timezone),
        );
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function complement(array $body, string $code): array
    {
        foreach ($body['AdditionalDocumentInfo']['AdditionalInfo'] as $entry) {
            if (($entry['Code'] ?? null) === $code || ($entry['Type'] ?? null) === $code) {
                return $entry;
            }
        }

        $this->fail("No se encontró el complemento {$code}.");
    }
}
