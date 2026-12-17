<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Schema;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TechPos\FelGt\Catalogs\PhraseRules;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\Item;
use TechPos\FelGt\Data\Phrase;
use TechPos\FelGt\Data\Receiver;
use TechPos\FelGt\Data\Tax;
use TechPos\FelGt\Drivers\Digifact\DigifactJsonBuilder;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Enums\IdentificationType;
use TechPos\FelGt\Enums\ItemType;
use TechPos\FelGt\Enums\PricePolicy;
use TechPos\FelGt\Tax\TaxCalculator;
use TechPos\FelGt\Tests\Unit\Drivers\Digifact\DigifactFixtures;

/**
 * Valida el JSON NUC que arma DigifactJsonBuilder contra el esquema oficial de Digifact.
 *
 * El esquema no se incluye en el repositorio (su licencia de redistribuciÃ³n no estÃ¡ confirmada).
 * DescÃ¡rguelo de https://documentacion.digifact.com/gt/nuc/esquemas y apunte FEL_GT_NUC_SCHEMA_JSON a Ã©l.
 * Sin la variable, o si el archivo no existe, la prueba se omite.
 */
final class DigifactNucSchemaTest extends TestCase
{
    private const SCHEMA_ENV = 'FEL_GT_NUC_SCHEMA_JSON';

    /**
     * @return array<string, array{0: DocumentType}>
     */
    public static function documentTypes(): array
    {
        return [
            'FACT factura' => [DocumentType::Invoice],
            'FCAM cambiaria' => [DocumentType::CambiariaInvoice],
            'FPEQ pequeÃ±o contribuyente' => [DocumentType::SmallTaxpayerInvoice],
            'FESP especial' => [DocumentType::SpecialInvoice],
            'NCRE nota de crÃ©dito' => [DocumentType::CreditNote],
            'NDEB nota de dÃ©bito' => [DocumentType::DebitNote],
            'NABN abono' => [DocumentType::CreditAdvice],
            'RECI recibo' => [DocumentType::Receipt],
        ];
    }

    #[DataProvider('documentTypes')]
    public function test_documento_generado_valida_contra_el_esquema_oficial(DocumentType $type): void
    {
        $this->assertValidAgainstSchema($this->builderOutput($this->documentFor($type)));
    }

    public function test_factura_con_descuento_y_consumidor_final_valida(): void
    {
        $item = new Item(
            type: ItemType::Good,
            description: 'Producto ficticio',
            quantity: '3',
            unit: 'UNI',
            unitPrice: '50.00',
            discount: '10.00',
            taxes: [Tax::ivaAfecto()],
        );
        $receiver = new Receiver(
            identificationType: IdentificationType::ConsumerFinal,
            identifier: 'CF',
            name: 'CONSUMIDOR FINAL',
            address: null,
            email: null,
        );

        $document = DigifactFixtures::document(DocumentType::Invoice, [
            'items' => [$item],
            'receiver' => $receiver,
        ]);

        $this->assertValidAgainstSchema($this->builderOutput($document));
    }

    public function test_precios_sin_iva_incluido_validan(): void
    {
        $document = DigifactFixtures::document(DocumentType::Invoice, [
            'pricePolicy' => PricePolicy::VatExcluded,
            'items' => [
                DigifactFixtures::item('Servicio ficticio A', '100.00'),
                DigifactFixtures::item('Servicio ficticio B', '0.33'),
            ],
        ]);

        $nuc = $this->builderOutput($document);

        $this->assertValidAgainstSchema($nuc);
        $this->assertSame('24.00', $nuc['Items'][0]['Taxes']['Tax'][0]['Amount']);
        $this->assertSame('224.00', $nuc['Items'][0]['Totals']['TotalItem']);
    }

    public function test_diez_lineas_con_redondeo_por_linea_validan(): void
    {
        $items = array_fill(0, 10, DigifactFixtures::item('Servicio ficticio', '1.00'));
        $nuc = $this->builderOutput(DigifactFixtures::document(DocumentType::Invoice, ['items' => $items]));

        $this->assertValidAgainstSchema($nuc);
        $this->assertSame('2.10', $nuc['Totals']['TotalTaxes']['TotalTax'][0]['Amount']);
        $this->assertSame('20.00', $nuc['Totals']['GrandTotal']['InvoiceTotal']);
    }

    public function test_factura_con_varias_lineas_y_cui_valida(): void
    {
        $receiver = new Receiver(
            identificationType: IdentificationType::Cui,
            identifier: '1234567890101',
            name: 'CLIENTE CUI FICTICIO',
            address: DigifactFixtures::receiver()->address,
            email: null,
        );

        $document = DigifactFixtures::document(DocumentType::Invoice, [
            'receiver' => $receiver,
            'items' => [
                DigifactFixtures::item('Servicio ficticio A', '112.00'),
                DigifactFixtures::item('Servicio ficticio B', '56.00'),
            ],
        ]);

        $this->assertValidAgainstSchema($this->builderOutput($document));
    }

    public function test_el_validador_rechaza_un_documento_incompleto(): void
    {
        $nuc = $this->builderOutput(DigifactFixtures::document(DocumentType::Invoice));
        unset($nuc['Seller']['Name']);

        $errors = $this->schemaErrors($nuc);

        $this->assertNotSame([], $errors, 'Un documento sin Seller.Name debe fallar el esquema.');
        $this->assertContains('/Seller/Name', array_column($errors, 'pointer'));
    }

    /**
     * @return array<string, mixed>
     */
    private function builderOutput(Document $document): array
    {
        $builder = new DigifactJsonBuilder(new TaxCalculator(), new PhraseRules());

        return $builder->certify($document);
    }

    /**
     * Documento ficticio vÃ¡lido para el tipo. FPEQ, NABN y RECI van con Ã­tems sin impuesto (sin bloque de
     * impuestos), que es lo que el driver envÃ­a para esos tipos con Ã­tems.
     */
    private function documentFor(DocumentType $type): Document
    {
        return match ($type) {
            DocumentType::SmallTaxpayerInvoice => DigifactFixtures::document($type, [
                'items' => [$this->itemWithoutTax()],
                'phrases' => [new Phrase(3, 1)],
            ]),
            DocumentType::CreditAdvice => DigifactFixtures::document($type, [
                'items' => [$this->itemWithoutTax()],
                'phrases' => [],
            ]),
            DocumentType::Receipt => DigifactFixtures::document($type, [
                'items' => [$this->itemWithoutTax()],
                'phrases' => [new Phrase(4, 2)],
            ]),
            default => DigifactFixtures::document($type),
        };
    }

    private function itemWithoutTax(): Item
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
     * @param array<string, mixed> $nuc
     */
    private function assertValidAgainstSchema(array $nuc): void
    {
        $errors = $this->schemaErrors($nuc);

        $this->assertSame([], $errors, $this->formatErrors($errors));
    }

    /**
     * @param array<string, mixed> $nuc
     *
     * @return list<array{property: string, pointer: string, message: string, constraint: string}>
     */
    private function schemaErrors(array $nuc): array
    {
        $schemaPath = $this->schemaPath();
        $schema = json_decode((string) file_get_contents($schemaPath));
        $this->assertIsObject($schema, 'El esquema NUC no es JSON vÃ¡lido: ' . $schemaPath);

        $data = json_decode((string) json_encode($nuc));

        $validator = new Validator();
        $validator->validate($data, $schema, Constraint::CHECK_MODE_NORMAL);

        return $validator->isValid() ? [] : $validator->getErrors();
    }

    /**
     * @param list<array{property: string, pointer: string, message: string, constraint: string}> $errors
     */
    private function formatErrors(array $errors): string
    {
        $lines = array_map(
            static fn (array $error): string => sprintf('%s: %s', $error['pointer'] === '' ? '/' : $error['pointer'], $error['message']),
            $errors,
        );

        return "El JSON NUC no cumple el esquema oficial:\n" . implode("\n", $lines);
    }

    private function schemaPath(): string
    {
        $path = getenv(self::SCHEMA_ENV);

        if (!is_string($path) || $path === '' || !is_file($path)) {
            $this->markTestSkipped(
                self::SCHEMA_ENV . ' no apunta a NUCSchema.json. DescÃ¡rguelo de https://documentacion.digifact.com/gt/nuc/esquemas.'
            );
        }

        return $path;
    }
}

