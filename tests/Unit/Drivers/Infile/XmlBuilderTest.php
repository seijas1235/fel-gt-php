<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Infile;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Catalogs\PhraseRules;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Complement;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\ReferenceNote;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Drivers\Infile\AnnulmentXmlBuilder;
use Technovation\FelGt\Drivers\Infile\ComplementXmlWriter;
use Technovation\FelGt\Drivers\Infile\XmlBuilder;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\PricePolicy;
use Technovation\FelGt\Enums\Rounding;
use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Tax\TaxCalculator;

final class XmlBuilderTest extends TestCase
{
    public function test_fact_with_iva_included_breaks_down_base_and_tax(): void
    {
        $xpath = InfileFixtures::xpath($this->build(InfileFixtures::document()));

        $this->assertSame('0.1', InfileFixtures::value($xpath, '/dte:GTDocumento/@Version'));
        $this->assertSame('FACT', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('GTQ', InfileFixtures::value($xpath, '//dte:DatosGenerales/@CodigoMoneda'));
        $this->assertSame('12345679', InfileFixtures::value($xpath, '//dte:Emisor/@NITEmisor'));
        $this->assertSame('GEN', InfileFixtures::value($xpath, '//dte:Emisor/@AfiliacionIVA'));
        $this->assertSame('7654321-8', InfileFixtures::value($xpath, '//dte:Receptor/@IDReceptor'));
        $this->assertSame('1', InfileFixtures::value($xpath, '//dte:Frase/@CodigoEscenario'));
        $this->assertSame('1', InfileFixtures::value($xpath, '//dte:Frase/@TipoFrase'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:Item/dte:Precio'));
        $this->assertSame('200.00', InfileFixtures::value($xpath, '//dte:Impuesto/dte:MontoGravable'));
        $this->assertSame('1', InfileFixtures::value($xpath, '//dte:Impuesto/dte:CodigoUnidadGravable'));
        $this->assertSame('24.00', InfileFixtures::value($xpath, '//dte:Impuesto/dte:MontoImpuesto'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:Item/dte:Total'));
        $this->assertSame('IVA', InfileFixtures::value($xpath, '//dte:TotalImpuesto/@NombreCorto'));
        $this->assertSame('24.00', InfileFixtures::value($xpath, '//dte:TotalImpuesto/@TotalMontoImpuesto'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
        $this->assertSame('', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Exp'));
    }

    public function test_exempt_item_uses_unit_code_two_and_no_tax_amount(): void
    {
        $document = InfileFixtures::document([
            'items' => [InfileFixtures::item('112.00', [Tax::exempt(TaxType::Iva)])],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('2', InfileFixtures::value($xpath, '//dte:Impuesto/dte:CodigoUnidadGravable'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:Impuesto/dte:MontoGravable'));
        $this->assertSame('0.00', InfileFixtures::value($xpath, '//dte:Impuesto/dte:MontoImpuesto'));
        $this->assertSame('0.00', InfileFixtures::value($xpath, '//dte:TotalImpuesto/@TotalMontoImpuesto'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    public function test_usd_document_uses_currency_code_and_per_unit_tax_with_quantity(): void
    {
        $item = InfileFixtures::item('112.00', [Tax::ivaAfecto(), new Tax(TaxType::BebidasNoAlcoholicas, '1', null, '0.50')]);
        $document = InfileFixtures::document(['currency' => Currency::Dollar, 'items' => [$item]]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('USD', InfileFixtures::value($xpath, '//dte:DatosGenerales/@CodigoMoneda'));
        $this->assertSame('2', InfileFixtures::value($xpath, '//dte:Impuesto[dte:NombreCorto="BEBIDAS NO ALCOHOLICAS"]/dte:CantidadUnidadesGravables'));
        $this->assertSame('1.00', InfileFixtures::value($xpath, '//dte:Impuesto[dte:NombreCorto="BEBIDAS NO ALCOHOLICAS"]/dte:MontoImpuesto'));
        $this->assertSame('2', InfileFixtures::value($xpath, 'count(//dte:Impuesto)'));
    }

    public function test_fcam_requires_cambiaria_and_writes_each_abono(): void
    {
        $cambiaria = new Complement('Cambiaria', [
            'NumeroAbono.1' => '1',
            'FechaVencimiento.1' => '2027-01-17',
            'MontoAbono.1' => '112.00',
            'NumeroAbono.2' => '2',
            'FechaVencimiento.2' => '2027-02-17',
            'MontoAbono.2' => '112.00',
        ]);
        $document = InfileFixtures::document([
            'type' => DocumentType::CambiariaInvoice,
            'complements' => [$cambiaria],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('FCAM', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('2', InfileFixtures::value($xpath, 'count(//cfc:Abono)'));
        $this->assertSame('2027-02-17', InfileFixtures::value($xpath, '(//cfc:FechaVencimiento)[2]'));
        $this->assertSame('Cambiaria', InfileFixtures::value($xpath, '//dte:Complemento[@IDComplemento="Cambiaria"]/@NombreComplemento'));

        $this->assertValidationError(
            InfileFixtures::document(['type' => DocumentType::CambiariaInvoice]),
            'Cambiaria'
        );
    }

    public function test_fesp_writes_special_retentions_and_receiver_special_type(): void
    {
        $especial = new Complement('Especial', [
            'RetencionISR' => '10.00',
            'RetencionIVA' => '5.00',
            'TotalMenosRetenciones' => '100.00',
            'TipoEspecial' => 'CUI',
        ]);
        $document = InfileFixtures::document([
            'type' => DocumentType::SpecialInvoice,
            'phrases' => [],
            'complements' => [$especial],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('FESP', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('CUI', InfileFixtures::value($xpath, '//dte:Receptor/@TipoEspecial'));
        $this->assertSame('10.00', InfileFixtures::value($xpath, '//cfe:RetencionISR'));
        $this->assertSame('100.00', InfileFixtures::value($xpath, '//cfe:TotalMenosRetenciones'));

        $this->assertValidationError(
            InfileFixtures::document(['type' => DocumentType::SpecialInvoice, 'phrases' => [], 'complements' => []]),
            'complemento Especial: obligatorio en FESP'
        );
    }

    public function test_fesp_rejects_tipo_especial_outside_xsd_enumeration(): void
    {
        $especial = new Complement('Especial', ['TipoEspecial' => 'TIPO-FICTICIO']);

        $this->assertValidationError(
            InfileFixtures::document([
                'type' => DocumentType::SpecialInvoice,
                'phrases' => [],
                'complements' => [$especial],
            ]),
            'no permitido; use CUI o EXT'
        );
    }

    public function test_credit_note_writes_reference_note_with_origin_data(): void
    {
        $note = new ReferenceNote(
            '00000000-0000-4000-8000-000000000001',
            'A',
            '100',
            new DateTimeImmutable('2026-12-01 09:00:00', new DateTimeZone('America/Guatemala')),
            'Devolución ficticia',
        );
        $document = InfileFixtures::document([
            'type' => DocumentType::CreditNote,
            'phrases' => [],
            'referenceNote' => $note,
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('NCRE', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('00000000-0000-4000-8000-000000000001', InfileFixtures::value($xpath, '//cno:ReferenciasNota/@NumeroAutorizacionDocumentoOrigen'));
        $this->assertSame('A', InfileFixtures::value($xpath, '//cno:ReferenciasNota/@SerieDocumentoOrigen'));
        $this->assertSame('100', InfileFixtures::value($xpath, '//cno:ReferenciasNota/@NumeroDocumentoOrigen'));
        $this->assertSame('Devolución ficticia', InfileFixtures::value($xpath, '//cno:ReferenciasNota/@MotivoAjuste'));
        $this->assertSame('2026-12-01T09:00:00-06:00', InfileFixtures::value($xpath, '//cno:ReferenciasNota/@FechaEmisionDocumentoOrigen'));
    }

    public function test_debit_note_is_built_the_same_way(): void
    {
        $note = new ReferenceNote(
            '00000000-0000-4000-8000-000000000002',
            'B',
            '7',
            new DateTimeImmutable('2026-12-02 09:00:00'),
            'Intereses ficticios',
        );
        $xpath = InfileFixtures::xpath($this->build(InfileFixtures::document([
            'type' => DocumentType::DebitNote,
            'phrases' => [],
            'referenceNote' => $note,
        ])));

        $this->assertSame('NDEB', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('7', InfileFixtures::value($xpath, '//cno:ReferenciasNota/@NumeroDocumentoOrigen'));
    }

    public function test_credit_note_requires_reference_note_in_the_dto(): void
    {
        $this->expectException(ValidationException::class);

        InfileFixtures::document(['type' => DocumentType::CreditNote, 'phrases' => []]);
    }

    public function test_reference_note_on_invoice_is_rejected_by_the_builder(): void
    {
        $note = new ReferenceNote(
            '00000000-0000-4000-8000-000000000003',
            'A',
            '1',
            new DateTimeImmutable('2026-12-01'),
            'Motivo',
        );

        $this->assertValidationError(InfileFixtures::document(['referenceNote' => $note]), 'solo aplica a NCRE y NDEB');
    }

    public function test_nabn_with_item_without_tax_writes_items_total_and_no_taxes(): void
    {
        $document = InfileFixtures::document([
            'type' => DocumentType::CreditAdvice,
            'items' => [$this->itemWithoutTax()],
            'phrases' => [],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('NABN', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
        $this->assertSame('1', InfileFixtures::value($xpath, 'count(//dte:Item)'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:TotalImpuesto)'));
    }

    public function test_every_document_type_without_items_is_rejected_at_construction(): void
    {
        foreach ([DocumentType::CreditAdvice, DocumentType::Receipt, DocumentType::DonationReceipt] as $type) {
            $this->assertDocumentRejected(['type' => $type, 'items' => [], 'phrases' => [new Phrase(4, 5)]], 'al menos un ítem');
        }
    }

    public function test_invoice_without_items_is_rejected(): void
    {
        $this->assertDocumentRejected(['items' => []], 'al menos un ítem');
    }

    public function test_receipt_requires_exempt_phrase_within_allowed_scenarios(): void
    {
        $base = ['type' => DocumentType::Receipt, 'items' => [$this->itemWithoutTax()]];

        $this->assertValidationError(InfileFixtures::document($base + ['phrases' => []]), 'falta la frase de tipo 4');
        $this->assertValidationError(InfileFixtures::document($base + ['phrases' => [new Phrase(4, 1)]]), 'no permitida en recibos');

        $xpath = InfileFixtures::xpath($this->build(InfileFixtures::document($base + ['phrases' => [new Phrase(4, 5)]])));

        $this->assertSame('RECI', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('4', InfileFixtures::value($xpath, '//dte:Frase/@TipoFrase'));
        $this->assertSame('5', InfileFixtures::value($xpath, '//dte:Frase/@CodigoEscenario'));
    }

    public function test_donation_receipt_uses_phrase_four_and_items_total(): void
    {
        $xpath = InfileFixtures::xpath($this->build(InfileFixtures::document([
            'type' => DocumentType::DonationReceipt,
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(4, 4)],
        ])));

        $this->assertSame('RDON', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    public function test_export_sets_exp_flag_writes_incoterm_and_requires_exempt_items(): void
    {
        $export = new Complement('Exportacion', [
            'NombreExportador' => 'EXPORTADOR FICTICIO',
            'INCOTERM' => 'FOB',
            'NombreComprador' => 'COMPRADOR FICTICIO',
        ]);
        $document = InfileFixtures::document([
            'items' => [InfileFixtures::item('112.00', [Tax::exempt(TaxType::Iva)])],
            'phrases' => [new Phrase(1, 1), new Phrase(4, 1)],
            'complements' => [$export],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('SI', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Exp'));
        $this->assertSame('FOB', InfileFixtures::value($xpath, '//cex:INCOTERM'));
        $this->assertSame('1', InfileFixtures::value($xpath, '//cex:Exportacion/@Version'));
        $this->assertSame('EXPORTADOR FICTICIO', InfileFixtures::value($xpath, '//cex:NombreExportador'));
    }

    public function test_export_rejects_missing_phrase_four_one_bad_incoterm_and_taxable_items(): void
    {
        $exempt = [InfileFixtures::item('112.00', [Tax::exempt(TaxType::Iva)])];
        $withoutPhrase = InfileFixtures::document([
            'items' => $exempt,
            'complements' => [new Complement('Exportacion', ['INCOTERM' => 'FOB'])],
        ]);
        $badIncoterm = InfileFixtures::document([
            'items' => $exempt,
            'phrases' => [new Phrase(1, 1), new Phrase(4, 1)],
            'complements' => [new Complement('Exportacion', ['INCOTERM' => 'XXX'])],
        ]);
        $taxable = InfileFixtures::document([
            'phrases' => [new Phrase(1, 1), new Phrase(4, 1)],
            'complements' => [new Complement('Exportacion', ['INCOTERM' => 'FOB'])],
        ]);

        $this->assertValidationError($withoutPhrase, 'exige la frase 4/1');
        $this->assertValidationError($badIncoterm, 'INCOTERM inválido');
        $this->assertValidationError($taxable, 'debe ser exento');
    }

    public function test_export_is_not_allowed_on_receipts_or_notes(): void
    {
        $document = InfileFixtures::document([
            'type' => DocumentType::Receipt,
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(4, 1)],
            'complements' => [new Complement('Exportacion', ['INCOTERM' => 'FOB'])],
        ]);

        $this->assertValidationError($document, 'no permitido en RECI');
    }

    public function test_phrase_one_three_requires_resolution_attributes_and_writes_them(): void
    {
        $missing = InfileFixtures::document(['phrases' => [new Phrase(1, 3)]]);
        $this->assertValidationError($missing, 'NumeroResolucion');

        $complete = InfileFixtures::document([
            'phrases' => [new Phrase(1, 3, ['NumeroResolucion' => 'RES-FICTICIA-1', 'FechaResolucion' => '2026-01-01'])],
        ]);
        $xpath = InfileFixtures::xpath($this->build($complete));

        $this->assertSame('RES-FICTICIA-1', InfileFixtures::value($xpath, '//dte:Frase/@NumeroResolucion'));
        $this->assertSame('2026-01-01', InfileFixtures::value($xpath, '//dte:Frase/@FechaResolucion'));
    }

    public function test_invoice_requires_regime_phrase_one(): void
    {
        $this->assertValidationError(InfileFixtures::document(['phrases' => []]), 'falta la frase de tipo 1');
    }

    public function test_special_characters_are_escaped_and_round_trip(): void
    {
        $name = 'EMISOR & "CÍA" <ficticia> \'x\'';
        $issuer = new Issuer(
            taxId: InfileFixtures::ISSUER_NIT,
            legalName: $name,
            tradeName: 'COMERCIAL & CÍA',
            establishmentCode: '1',
            address: InfileFixtures::issuer()->address,
            vatAffiliation: VatAffiliation::General,
        );
        $item = new Item(ItemType::Service, 'Servicio "A" & <B>', '1', 'UND', '10.00', '0', [Tax::ivaAfecto()]);
        $xpath = InfileFixtures::xpath($this->build(InfileFixtures::document(['issuer' => $issuer, 'items' => [$item]])));

        $this->assertSame($name, InfileFixtures::value($xpath, '//dte:Emisor/@NombreEmisor'));
        $this->assertSame('Servicio "A" & <B>', InfileFixtures::value($xpath, '//dte:Descripcion'));
    }

    public function test_control_characters_are_rejected(): void
    {
        $item = new Item(ItemType::Good, "Producto\x01", '1', 'UND', '10.00', '0', [Tax::ivaAfecto()]);

        $this->assertValidationError(InfileFixtures::document(['items' => [$item]]), 'caracteres no permitidos');
    }

    public function test_internal_sequence_goes_in_sat_adenda_not_in_dte(): void
    {
        $xml = $this->build(InfileFixtures::document(['addenda' => ['CorrelativoInterno' => 'FACT-A-000000123']]));
        $xpath = InfileFixtures::xpath($xml);

        $this->assertSame('FACT-A-000000123', InfileFixtures::value($xpath, '/dte:GTDocumento/dte:SAT/dte:Adenda/dte:CorrelativoInterno'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:DatosEmision//dte:CorrelativoInterno)'));
    }

    public function test_addenda_names_must_be_xml_names(): void
    {
        $this->assertValidationError(
            InfileFixtures::document(['addenda' => ['Correlativo Interno' => 'x']]),
            'nombre XML inválido'
        );
    }

    public function test_complement_not_supported_by_the_driver_is_rejected(): void
    {
        $this->assertValidationError(
            InfileFixtures::document(['complements' => [new Complement('CobroXCuentaAjena', [])]]),
            'no soportado por el driver Infile'
        );
    }

    public function test_annulment_requires_original_document_data(): void
    {
        $builder = new AnnulmentXmlBuilder(InfileFixtures::settings());
        $request = new \Technovation\FelGt\Data\VoidRequest(
            '00000000-0000-4000-8000-000000000001',
            'Error ficticio',
            new DateTimeImmutable('2026-12-17 10:00:00'),
        );

        $this->expectException(ValidationException::class);

        $builder->build($request);
    }

    public function test_phrase_rules_are_pure_and_report_all_errors(): void
    {
        $document = InfileFixtures::document([
            'phrases' => [new Phrase(1, 3), new Phrase(4, 1)],
        ]);

        $errors = (new PhraseRules())->check($document);

        $this->assertCount(2, $errors);
    }

    public function test_fpeq_item_without_tax_has_no_tax_block_and_writes_phrase_3_1(): void
    {
        $document = InfileFixtures::document([
            'type' => DocumentType::SmallTaxpayerInvoice,
            'issuer' => $this->smallTaxpayerIssuer(),
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(3, 1)],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('FPEQ', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('PEQ', InfileFixtures::value($xpath, '//dte:Emisor/@AfiliacionIVA'));
        $this->assertSame('3', InfileFixtures::value($xpath, '//dte:Frase/@TipoFrase'));
        $this->assertSame('1', InfileFixtures::value($xpath, '//dte:Frase/@CodigoEscenario'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:Impuestos)'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:Impuesto)'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:TotalImpuesto)'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:Item/dte:Total'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    public function test_fpeq_without_phrase_3_1_is_a_validation_error(): void
    {
        $this->assertValidationError(
            InfileFixtures::document([
                'type' => DocumentType::SmallTaxpayerInvoice,
                'items' => [$this->itemWithoutTax()],
                'phrases' => [new Phrase(1, 1)],
            ]),
            'falta la frase 3/1 requerida en FPEQ',
        );
    }

    public function test_fcap_requires_cambiaria_complement_and_writes_each_abono(): void
    {
        $this->assertValidationError(
            InfileFixtures::document([
                'type' => DocumentType::SmallTaxpayerCambiaria,
                'items' => [$this->itemWithoutTax()],
                'phrases' => [new Phrase(3, 1)],
            ]),
            'complemento Cambiaria: obligatorio en FCAP',
        );

        $document = InfileFixtures::document([
            'type' => DocumentType::SmallTaxpayerCambiaria,
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(3, 1)],
            'complements' => [new Complement('Cambiaria', [
                'NumeroAbono.1' => '1',
                'FechaVencimiento.1' => '2027-01-15',
                'MontoAbono.1' => '224.00',
            ])],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('FCAP', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('1', InfileFixtures::value($xpath, 'count(//cfc:Abono)'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//cfc:MontoAbono'));
    }

    public function test_nabn_with_item_without_tax_writes_the_item_total_and_no_taxes(): void
    {
        $document = InfileFixtures::document([
            'type' => DocumentType::CreditAdvice,
            'items' => [$this->itemWithoutTax()],
            'phrases' => [],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('NABN', InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
        $this->assertSame('1', InfileFixtures::value($xpath, 'count(//dte:Item)'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:Impuesto)'));
        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:TotalImpuestos)'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    public function test_recibo_and_donation_receipt_with_items_keep_the_item_total(): void
    {
        foreach ([[DocumentType::Receipt, 4, 6], [DocumentType::DonationReceipt, 4, 4]] as [$type, $phraseType, $scenario]) {
            $document = InfileFixtures::document([
                'type' => $type,
                'items' => [$this->itemWithoutTax()],
                'phrases' => [new Phrase($phraseType, $scenario)],
            ]);
            $xpath = InfileFixtures::xpath($this->build($document));

            $this->assertSame($type->value, InfileFixtures::value($xpath, '//dte:DatosGenerales/@Tipo'));
            $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
            $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:Impuesto)'));
        }
    }

    public function test_receipt_item_without_tax_has_no_tax_block(): void
    {
        $document = InfileFixtures::document([
            'type' => DocumentType::Receipt,
            'items' => [$this->itemWithoutTax()],
            'phrases' => [new Phrase(4, 6)],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('0', InfileFixtures::value($xpath, 'count(//dte:Impuestos)'));
        $this->assertSame('224.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    public function test_builder_returns_utf8_declaration(): void
    {
        $xml = $this->build(InfileFixtures::document());

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
    }

    private function itemWithoutTax(): Item
    {
        return new Item(ItemType::Good, 'Producto ficticio', '2', 'UND', '112.00', '0', [], true);
    }

    private function smallTaxpayerIssuer(): Issuer
    {
        return new Issuer(
            taxId: InfileFixtures::ISSUER_NIT,
            legalName: 'EMISOR FICTICIO SOCIEDAD ANONIMA',
            tradeName: 'EMISOR FICTICIO',
            establishmentCode: '1',
            address: new Address('Calle ficticia 1-23', 'Municipio ficticio', 'Departamento ficticio', '01001'),
            vatAffiliation: VatAffiliation::SmallTaxpayer,
            email: 'emisor@example.test',
        );
    }

    public function test_per_line_rounding_is_the_default_and_sums_rounded_lines(): void
    {
        $document = InfileFixtures::document([
            'items' => array_fill(0, 2, InfileFixtures::item('1.00', null, '1')),
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('0.89', InfileFixtures::value($xpath, '(//dte:Impuesto/dte:MontoGravable)[1]'));
        $this->assertSame('0.11', InfileFixtures::value($xpath, '(//dte:Impuesto/dte:MontoImpuesto)[1]'));
        $this->assertSame('0.22', InfileFixtures::value($xpath, '//dte:TotalImpuesto/@TotalMontoImpuesto'));
        $this->assertSame('2.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    public function test_per_document_rounding_keeps_six_decimals_per_line(): void
    {
        $document = InfileFixtures::document([
            'items' => array_fill(0, 2, InfileFixtures::item('1.00', null, '1')),
        ]);
        $xpath = InfileFixtures::xpath($this->build($document, Rounding::PerDocument));

        $this->assertSame('0.892857', InfileFixtures::value($xpath, '(//dte:Impuesto/dte:MontoGravable)[1]'));
        $this->assertSame('0.107143', InfileFixtures::value($xpath, '(//dte:Impuesto/dte:MontoImpuesto)[1]'));
        $this->assertSame('0.21', InfileFixtures::value($xpath, '//dte:TotalImpuesto/@TotalMontoImpuesto'));
    }

    public function test_vat_excluded_prices_add_the_tax_on_top_per_line(): void
    {
        $document = InfileFixtures::document([
            'pricePolicy' => PricePolicy::VatExcluded,
            'items' => [InfileFixtures::item('100.00', null, '1')],
        ]);
        $xpath = InfileFixtures::xpath($this->build($document));

        $this->assertSame('100.00', InfileFixtures::value($xpath, '//dte:Impuesto/dte:MontoGravable'));
        $this->assertSame('12.00', InfileFixtures::value($xpath, '//dte:Impuesto/dte:MontoImpuesto'));
        $this->assertSame('112.00', InfileFixtures::value($xpath, '//dte:Item/dte:Total'));
        $this->assertSame('112.00', InfileFixtures::value($xpath, '//dte:GranTotal'));
    }

    private function build(Document $document, Rounding $rounding = Rounding::PerLine): string
    {
        $settings = InfileFixtures::settings();
        $builder = new XmlBuilder(
            $settings,
            new TaxCalculator($rounding),
            new PhraseRules(),
            new ComplementXmlWriter($settings->namespaces, $settings->dteNamespace),
        );

        return $builder->build($document);
    }

    /**
     * Los documentos se validan al construirse: el rechazo ocurre en `InfileFixtures::document()`.
     *
     * @param array<string, mixed> $overrides
     */
    private function assertDocumentRejected(array $overrides, string $fragment): void
    {
        try {
            InfileFixtures::document($overrides);
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($fragment, implode(' | ', $exception->errors()));

            return;
        }

        $this->fail("Se esperaba un error de validación que contenga «{$fragment}».");
    }

    private function assertValidationError(Document $document, string $fragment): void
    {
        try {
            $this->build($document);
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($fragment, implode(' | ', $exception->errors()));

            return;
        }

        $this->fail("Se esperaba un error de validación que contenga «{$fragment}».");
    }
}
