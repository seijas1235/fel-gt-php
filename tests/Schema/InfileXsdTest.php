<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Schema;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Catalogs\PhraseRules;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Complement;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\ReferenceNote;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Drivers\Infile\ComplementXmlWriter;
use Technovation\FelGt\Drivers\Infile\XmlBuilder;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\PricePolicy;
use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Tax\TaxCalculator;
use Technovation\FelGt\Tests\Unit\Drivers\Infile\InfileFixtures;

/**
 * Valida el XML que genera XmlBuilder contra el XSD GT_Documento 0.2.0 (SAT Guatemala).
 *
 * Los XSD oficiales y sus licencias se conservan en tests/Fixtures/xsd.
 *
 * La prueba usa una firma ficticia y contempla dos exclusiones de validación.
 *  - ds:Signature (FirmaEmisor) es obligatoria en el XSD; el XML sin firmar la añade Infile. Se
 *    inserta una firma ficticia mínima sólo para validar la estructura.
 *  - Los patrones de NITEmisor e IDReceptor en el XSD oficial 0.2.0 llevan «$» y «^» como literales, así
 *    que rechazan cualquier NIT. Se excluyen esos dos errores; el formato de NIT lo cubren las
 *    pruebas de Nit y de Support.
 *  - Los complementos (cfe, cfc, cex, cno) se validan con wildcard «strict» contra XSD que no
 *    están en el repositorio; sus elementos se excluyen.
 */
final class InfileXsdTest extends TestCase
{
    private const XSD_PATH = __DIR__ . '/../Fixtures/xsd/GT_Documento-0.2.0.xsd';

    private const SIGNATURE_XSD = __DIR__ . '/../Fixtures/xsd/xmldsig-core-schema.xsd';

    private const SIGNATURE_XSD_URI = 'http://www.w3.org/TR/2002/REC-xmldsig-core-20020212/xmldsig-core-schema.xsd';

    private const FIRMA_FICTICIA = '<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#">'
        . '<ds:SignedInfo>'
        . '<ds:CanonicalizationMethod Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"/>'
        . '<ds:SignatureMethod Algorithm="http://www.w3.org/2000/09/xmldsig#rsa-sha1"/>'
        . '<ds:Reference URI="#DatosEmision"><ds:DigestMethod Algorithm="http://www.w3.org/2000/09/xmldsig#sha1"/>'
        . '<ds:DigestValue>AAAA</ds:DigestValue></ds:Reference>'
        . '</ds:SignedInfo>'
        . '<ds:SignatureValue>AAAA</ds:SignatureValue>'
        . '</ds:Signature>';

    /** Fragmentos de error de libxml que se excluyen (ver la nota de clase). */
    private const EXCLUIDOS = [
        "attribute 'NITEmisor': [facet 'pattern']",
        "attribute 'IDReceptor': [facet 'pattern']",
    ];

    /** Namespace de los complementos (face2) que el XSD sólo valida con su propio esquema. */
    private const NAMESPACE_COMPLEMENTOS = 'sat.gob.gt/face2/';

    public function test_factura_fact_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento()));
    }

    public function test_factura_cambiaria_fcam_valida_contra_xsd(): void
    {
        $cambiaria = new Complement('Cambiaria', [
            'NumeroAbono.1' => '1',
            'FechaVencimiento.1' => '2027-01-17',
            'MontoAbono.1' => '112.00',
            'NumeroAbono.2' => '2',
            'FechaVencimiento.2' => '2027-02-17',
            'MontoAbono.2' => '112.00',
        ]);

        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::CambiariaInvoice,
            'complements' => [$cambiaria],
        ])));
    }

    public function test_factura_pequeno_contribuyente_fpeq_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::SmallTaxpayerInvoice,
            'phrases' => [new Phrase(3, 1)],
        ])));
    }

    public function test_factura_pequeno_cambiaria_fcap_valida_contra_xsd(): void
    {
        $cambiaria = new Complement('Cambiaria', [
            'NumeroAbono.1' => '1',
            'FechaVencimiento.1' => '2027-01-17',
            'MontoAbono.1' => '112.00',
        ]);

        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::SmallTaxpayerCambiaria,
            'phrases' => [new Phrase(3, 1)],
            'complements' => [$cambiaria],
        ])));
    }

    public function test_factura_especial_fesp_valida_contra_xsd(): void
    {
        $especial = new Complement('Especial', [
            'RetencionISR' => '10.00',
            'RetencionIVA' => '5.00',
            'TotalMenosRetenciones' => '100.00',
            'TipoEspecial' => 'CUI',
        ]);

        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::SpecialInvoice,
            'phrases' => [],
            'complements' => [$especial],
        ])));
    }

    public function test_nota_de_credito_ncre_valida_contra_xsd(): void
    {
        $note = new ReferenceNote(
            '00000000-0000-4000-8000-000000000001',
            'A',
            '100',
            new DateTimeImmutable('2026-12-01 09:00:00', new DateTimeZone('America/Guatemala')),
            'Devolución ficticia',
        );

        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::CreditNote,
            'phrases' => [],
            'referenceNote' => $note,
        ])));
    }

    public function test_nota_de_debito_ndeb_valida_contra_xsd(): void
    {
        $note = new ReferenceNote(
            '00000000-0000-4000-8000-000000000002',
            'B',
            '7',
            new DateTimeImmutable('2026-12-02 09:00:00', new DateTimeZone('America/Guatemala')),
            'Intereses ficticios',
        );

        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::DebitNote,
            'phrases' => [],
            'referenceNote' => $note,
        ])));
    }

    public function test_nota_de_abono_nabn_con_item_sin_impuesto_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::CreditAdvice,
            'items' => [$this->itemSinImpuesto()],
            'phrases' => [],
        ])));
    }

    public function test_recibo_reci_con_item_sin_impuesto_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::Receipt,
            'items' => [$this->itemSinImpuesto()],
            'phrases' => [new Phrase(4, 5)],
        ])));
    }

    public function test_recibo_donacion_rdon_con_item_sin_impuesto_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'type' => DocumentType::DonationReceipt,
            'items' => [$this->itemSinImpuesto()],
            'phrases' => [new Phrase(4, 4)],
        ])));
    }

    public function test_exportacion_con_complemento_valida_contra_xsd(): void
    {
        $export = new Complement('Exportacion', [
            'NombreExportador' => 'EXPORTADOR FICTICIO',
            'INCOTERM' => 'FOB',
            'NombreComprador' => 'COMPRADOR FICTICIO',
        ]);

        $this->assertValidAgainstXsd($this->build($this->documento([
            'items' => [InfileFixtures::item('112.00', [Tax::exempt(TaxType::Iva)])],
            'phrases' => [new Phrase(1, 1), new Phrase(4, 1)],
            'complements' => [$export],
        ])));
    }

    public function test_item_exento_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'items' => [InfileFixtures::item('112.00', [Tax::exempt(TaxType::Iva)])],
        ])));
    }

    public function test_precios_sin_iva_incluido_validan_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'pricePolicy' => PricePolicy::VatExcluded,
            'items' => [InfileFixtures::item('100.00', [Tax::ivaAfecto()]), InfileFixtures::item('0.33', [Tax::ivaAfecto()], '3')],
        ])));
    }

    public function test_precios_sin_iva_con_item_exento_validan_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'pricePolicy' => PricePolicy::VatExcluded,
            'items' => [InfileFixtures::item('100.00', [Tax::ivaAfecto()]), InfileFixtures::item('50.00', [Tax::exempt(TaxType::Iva)])],
        ])));
    }

    public function test_varias_lineas_con_redondeo_por_linea_validan_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'items' => array_fill(0, 10, InfileFixtures::item('1.00', [Tax::ivaAfecto()], '1')),
        ])));
    }

    public function test_factura_en_dolares_valida_contra_xsd(): void
    {
        $this->assertValidAgainstXsd($this->build($this->documento([
            'currency' => Currency::Dollar,
            'items' => [InfileFixtures::item('112.00', [Tax::ivaAfecto()])],
        ])));
    }

    /**
     * El driver emite la unidad gravable «BEBIDAS NO
     * ALCOHOLICAS», que el enumerado NombreCorto de este XSD 0.2.0 no incluye. Puede tratarse de una
     * versión más antigua del XSD que la que usa el driver; no se decide aquí.
     */
    public function test_bebidas_no_alcoholicas_no_esta_en_el_enumerado_del_xsd_0_2_0(): void
    {
        $item = InfileFixtures::item('112.00', [Tax::ivaAfecto(), new Tax(TaxType::BebidasNoAlcoholicas, '1', null, '0.50')]);

        $errors = $this->schemaErrors($this->build($this->documento([
            'currency' => Currency::Dollar,
            'items' => [$item],
        ])));

        $this->assertNotSame([], $errors);
        $this->assertStringContainsString('BEBIDAS NO ALCOHOLICAS', implode("\n", $errors));
    }

    public function test_el_xsd_rechaza_una_version_distinta_de_la_fijada(): void
    {
        // Prueba de control: el validador debe fallar si el documento no cumple el XSD.
        $xml = str_replace('Version="0.1"', 'Version="9.9"', $this->build($this->documento()));

        $this->assertNotSame([], $this->schemaErrors($xml));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function documento(array $overrides = []): Document
    {
        // El XSD exige CodigoPostal entero; el receptor de las fixtures no trae código postal.
        $receiver = new Receiver(
            identificationType: IdentificationType::Nit,
            identifier: InfileFixtures::RECEIVER_NIT,
            name: 'CLIENTE FICTICIO',
            address: new Address('Avenida ficticia 4-56', 'Municipio ficticio', 'Departamento ficticio', '01002'),
            email: 'cliente@example.test',
        );

        return InfileFixtures::document(['receiver' => $receiver] + $overrides);
    }

    private function build(Document $document): string
    {
        $settings = InfileFixtures::settings();
        $builder = new XmlBuilder(
            $settings,
            new TaxCalculator(),
            new PhraseRules(),
            new ComplementXmlWriter($settings->namespaces, $settings->dteNamespace),
        );

        return $builder->build($document);
    }

    private function assertValidAgainstXsd(string $xml): void
    {
        $errors = $this->schemaErrors($xml);

        $this->assertSame([], $errors, "El XML no cumple el XSD:\n" . implode("\n", $errors));
    }

    private function itemSinImpuesto(): Item
    {
        return new Item(
            type: ItemType::Service,
            description: 'Servicio ficticio sin impuesto',
            quantity: '1',
            unit: 'UNI',
            unitPrice: '100.00',
            discount: '0',
            taxes: [],
            withoutTax: true,
        );
    }

    /**
     * @return list<string> errores de libxml no excluidos, con número de línea
     */
    private function schemaErrors(string $xml): array
    {
        $this->assertFileIsReadable(self::XSD_PATH);
        $this->assertFileIsReadable(self::SIGNATURE_XSD);
        $xml = str_replace('</dte:GTDocumento>', self::FIRMA_FICTICIA . '</dte:GTDocumento>', $xml);

        $dom = new DOMDocument();
        $previousLoader = libxml_get_external_entity_loader();
        $previous = libxml_use_internal_errors(true);
        libxml_set_external_entity_loader(static function (?string $publicId, string $systemId) {
            return $systemId === self::SIGNATURE_XSD_URI ? fopen(self::SIGNATURE_XSD, 'rb') : null;
        });
        libxml_clear_errors();

        try {
            $dom->loadXML($xml, LIBXML_NONET);
            $dom->schemaValidateSource(file_get_contents(self::XSD_PATH));

            $errors = [];
            foreach (libxml_get_errors() as $error) {
                $message = trim($error->message);

                if ($this->esExcluido($message)) {
                    continue;
                }

                $errors[] = sprintf('línea %d: %s', $error->line, $message);
            }

            return $errors;
        } finally {
            libxml_set_external_entity_loader($previousLoader);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function esExcluido(string $message): bool
    {
        foreach (self::EXCLUIDOS as $fragmento) {
            if (str_contains($message, $fragmento)) {
                return true;
            }
        }

        return str_contains($message, 'strict wildcard') && str_contains($message, self::NAMESPACE_COMPLEMENTOS);
    }
}
