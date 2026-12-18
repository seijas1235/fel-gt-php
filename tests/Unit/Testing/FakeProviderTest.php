<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Testing;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentState;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Support\IdempotencyKey;
use Technovation\FelGt\Testing\FakeProvider;
use Technovation\FelGt\Data\VoidRequest;

final class FakeProviderTest extends TestCase
{
    public function test_issue_records_document_and_find_reports_certified(): void
    {
        $fake = new FakeProvider();
        $credentials = new InfileCredentials('usuario-ficticio', 'llave-ficticia', 'api-ficticia', 'id-ficticio');

        $result = $fake->issue($this->document(), $credentials);

        $this->assertTrue($result->success);
        $this->assertCount(1, $fake->issued());
        $fake->assertIssued(1);
        $this->assertSame(DocumentState::Certified, $fake->find($result->uuid, $credentials)->state);
        $this->assertSame(DocumentState::NotFound, $fake->find('00000000-0000-4000-8000-999999999999', $credentials)->state);
    }

    public function test_void_is_recorded_and_nothing_issued_assertion_passes_on_empty_provider(): void
    {
        $fake = new FakeProvider();
        $credentials = new InfileCredentials('usuario-ficticio', 'llave-ficticia', 'api-ficticia', 'id-ficticio');

        $fake->assertNothingIssued();

        $result = $fake->void(
            new VoidRequest('00000000-0000-4000-8000-000000000001', 'Error en el monto', new DateTimeImmutable()),
            $credentials,
        );

        $this->assertTrue($result->confirmed);
        $this->assertCount(1, $fake->voided());
        $this->assertTrue($fake->supports(DocumentType::Invoice));
    }

    public function test_issue_returns_a_fictitious_certified_xml_with_totals_and_vat(): void
    {
        $fake = new FakeProvider();
        $credentials = new InfileCredentials('usuario-ficticio', 'llave-ficticia', 'api-ficticia', 'id-ficticio');

        $result = $fake->issue($this->document(), $credentials);

        $this->assertNotNull($result->certifiedXml);
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML((string) $result->certifiedXml));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('dte', 'http://www.sat.gob.gt/dte/fel/0.2.0');
        $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

        $this->assertSame('10.00', $xpath->evaluate('string(//dte:Totales/dte:GranTotal)'));
        $this->assertSame('1.07', $xpath->evaluate('string(//dte:TotalImpuestos/dte:TotalImpuesto[@NombreCorto="IVA"]/@TotalMontoImpuesto)'));
        $this->assertSame($result->uuid, $xpath->evaluate('string(//dte:Certificacion/dte:NumeroAutorizacion)'));
        $this->assertNotSame('', $xpath->evaluate('string(//ds:Signature)'));
    }

    public function test_void_returns_a_fictitious_void_uuid_different_from_the_document_uuid(): void
    {
        $fake = new FakeProvider();
        $credentials = new InfileCredentials('usuario-ficticio', 'llave-ficticia', 'api-ficticia', 'id-ficticio');

        $result = $fake->void(
            new VoidRequest('00000000-0000-4000-8000-000000000001', 'Error en el monto', new DateTimeImmutable()),
            $credentials,
        );

        $this->assertNotNull($result->voidUuid);
        $this->assertNotSame($result->uuid, $result->voidUuid);
    }

    private function document(): Document
    {
        return new Document(
            type: DocumentType::Invoice,
            issuedAt: new DateTimeImmutable('2026-12-17 10:00:00'),
            currency: Currency::Quetzal,
            issuer: new Issuer(
                taxId: '1234567-9',
                legalName: 'EMPRESA FICTICIA SA',
                tradeName: 'EMPRESA FICTICIA',
                establishmentCode: '1',
                address: new Address('Calle ficticia 1', 'Municipio ficticio', 'Departamento ficticio'),
                vatAffiliation: VatAffiliation::General,
            ),
            receiver: new Receiver(IdentificationType::ConsumerFinal, 'CF', 'CONSUMIDOR FINAL'),
            items: [new Item(ItemType::Good, 'Producto', '1', 'UND', '10.00', '0', [Tax::ivaAfecto()])],
            reference: new IdempotencyKey('PRUEBA-0001'),
        );
    }
}
