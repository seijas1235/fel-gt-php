<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Tax;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\PricePolicy;
use Technovation\FelGt\Enums\Rounding;
use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\IdempotencyKey;
use Technovation\FelGt\Tax\TaxCalculator;

final class TaxCalculatorTest extends TestCase
{
    private TaxCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas de esta clase verifican el modo alterno per_document (6 decimales por linea).
        // El modo por defecto per_line tiene sus propias pruebas al final.
        $this->calculator = new TaxCalculator(Rounding::PerDocument);
    }

    public function test_default_rounding_is_per_line(): void
    {
        $this->assertSame(Rounding::PerLine, (new TaxCalculator())->rounding());
    }

    public function test_per_line_two_lines_of_one_quetzal_give_vat_of_twenty_two_cents(): void
    {
        $document = $this->document([
            $this->item('1', '1.00', tax: Tax::ivaAfecto()),
            $this->item('1', '1.00', tax: Tax::ivaAfecto()),
        ]);

        $totals = (new TaxCalculator())->calculateDocument($document);

        $this->assertSame('0.89', $totals->lines[0]->base);
        $this->assertSame('0.11', $totals->lines[0]->taxes[0]->amount);
        $this->assertSame('1.00', $totals->lines[0]->lineTotal);
        $this->assertSame('0.22', $totals->taxTotals['IVA']);
        $this->assertSame('2.00', $totals->grandTotal);
    }

    public function test_per_document_two_lines_of_one_quetzal_keep_the_old_result(): void
    {
        $document = $this->document([
            $this->item('1', '1.00', tax: Tax::ivaAfecto()),
            $this->item('1', '1.00', tax: Tax::ivaAfecto()),
        ]);

        $totals = $this->calculator->calculateDocument($document);

        $this->assertSame('0.21', $totals->taxTotals['IVA']);
    }

    public function test_per_line_single_line_of_122_gives_vat_of_13_07(): void
    {
        $totals = (new TaxCalculator())->calculateItem($this->item('1', '122.00', tax: Tax::ivaAfecto()), PricePolicy::VatIncluded);

        $this->assertSame('108.93', $totals->base);
        $this->assertSame('13.07', $totals->taxes[0]->amount);
        $this->assertSame('122.00', $totals->lineTotal);
    }

    public function test_per_line_vat_total_is_the_sum_of_rounded_lines(): void
    {
        $items = array_fill(0, 10, $this->item('1', '1.00', tax: Tax::ivaAfecto()));

        $perLine = (new TaxCalculator(Rounding::PerLine))->calculateDocument($this->document($items));
        $perDocument = (new TaxCalculator(Rounding::PerDocument))->calculateDocument($this->document($items));

        $this->assertSame('1.10', $perLine->taxTotals['IVA']);
        $this->assertSame('1.07', $perDocument->taxTotals['IVA']);
        $this->assertSame('10.00', $perLine->grandTotal);
        $this->assertSame('10.00', $perDocument->grandTotal);
    }

    public function test_per_line_vat_excluded_adds_rounded_vat_on_top(): void
    {
        $calculator = new TaxCalculator();

        $simple = $calculator->calculateItem($this->item('2', '100.00', tax: Tax::ivaAfecto()), PricePolicy::VatExcluded);
        $cents = $calculator->calculateItem($this->item('1', '0.33', tax: Tax::ivaAfecto()), PricePolicy::VatExcluded);

        $this->assertSame('200.00', $simple->base);
        $this->assertSame('24.00', $simple->taxes[0]->amount);
        $this->assertSame('224.00', $simple->lineTotal);
        $this->assertSame('0.33', $cents->base);
        $this->assertSame('0.04', $cents->taxes[0]->amount);
        $this->assertSame('0.37', $cents->lineTotal);
    }

    public function test_per_line_exempt_item_has_vat_zero_in_both_policies(): void
    {
        $calculator = new TaxCalculator();
        $exempt = $this->item('3', '10.00', discount: '5', tax: Tax::exempt(TaxType::Iva));

        $included = $calculator->calculateItem($exempt, PricePolicy::VatIncluded);
        $excluded = $calculator->calculateItem($exempt, PricePolicy::VatExcluded);

        $this->assertSame('25.00', $included->base);
        $this->assertSame('0.00', $included->taxes[0]->amount);
        $this->assertSame('25.00', $included->lineTotal);
        $this->assertSame('25.00', $excluded->lineTotal);
        $this->assertSame(Tax::UNIT_EXEMPT, $excluded->taxes[0]->unitCode);
    }

    public function test_per_line_discount_is_rounded_to_two_decimals_before_the_tax(): void
    {
        $totals = (new TaxCalculator())->calculateItem(
            $this->item('1', '100.00', discount: '10', tax: Tax::ivaAfecto()),
            PricePolicy::VatIncluded,
        );

        $this->assertSame('10.00', $totals->discount);
        $this->assertSame('80.36', $totals->base);
        $this->assertSame('9.64', $totals->taxes[0]->amount);
        $this->assertSame('90.00', $totals->lineTotal);
    }

    public function test_iva_included_extracts_base_from_the_total(): void
    {
        $totals = $this->calculator->calculateItem($this->item('1', '112.00', tax: Tax::ivaAfecto()), PricePolicy::VatIncluded);

        $this->assertSame('112.000000', $totals->gross);
        $this->assertSame('100.000000', $totals->base);
        $this->assertSame('112.000000', $totals->lineTotal);
        $this->assertSame('12.000000', $totals->taxes[0]->amount);
    }

    public function test_iva_included_rounds_base_to_six_decimals_and_keeps_the_remainder_as_tax(): void
    {
        $totals = $this->calculator->calculateItem($this->item('3', '10.00', tax: Tax::ivaAfecto()), PricePolicy::VatIncluded);

        $this->assertSame('26.785714', $totals->base);
        $this->assertSame('3.214286', $totals->taxes[0]->amount);
        $this->assertSame('30.000000', $totals->lineTotal);
    }

    public function test_iva_excluded_adds_twelve_percent_on_top_of_the_price(): void
    {
        $totals = $this->calculator->calculateItem($this->item('2', '100.00', tax: Tax::ivaAfecto()), PricePolicy::VatExcluded);

        $this->assertSame('200.000000', $totals->base);
        $this->assertSame('24.000000', $totals->taxes[0]->amount);
        $this->assertSame('224.000000', $totals->lineTotal);
    }

    public function test_exempt_item_has_no_tax_and_total_equals_base(): void
    {
        $exempt = $this->item('1', '100.00', tax: Tax::exempt(TaxType::Iva));

        $included = $this->calculator->calculateItem($exempt, PricePolicy::VatIncluded);
        $excluded = $this->calculator->calculateItem($exempt, PricePolicy::VatExcluded);

        $this->assertSame('100.000000', $included->base);
        $this->assertSame('0.000000', $included->taxes[0]->amount);
        $this->assertSame('100.000000', $included->lineTotal);
        $this->assertSame('100.000000', $excluded->base);
        $this->assertSame('0.000000', $excluded->taxes[0]->amount);
        $this->assertSame('100.000000', $excluded->lineTotal);
        $this->assertSame(Tax::UNIT_EXEMPT, $included->taxes[0]->unitCode);
    }

    public function test_per_unit_tax_is_added_and_reported_with_quantity(): void
    {
        $beverages = new Tax(TaxType::BebidasNoAlcoholicas, Tax::UNIT_TAXABLE, null, '1.50');
        $totals = $this->calculator->calculateItem(
            $this->item('2', '50.00', tax: Tax::ivaAfecto(), extra: [$beverages]),
            PricePolicy::VatExcluded,
        );

        $this->assertSame('100.000000', $totals->base);
        $this->assertSame('12.000000', $totals->taxes[0]->amount);
        $this->assertSame('3.000000', $totals->taxes[1]->amount);
        $this->assertSame('2', $totals->taxes[1]->quantity);
        $this->assertSame('115.000000', $totals->lineTotal);
    }

    public function test_per_unit_tax_included_is_removed_before_extracting_iva(): void
    {
        $beverages = new Tax(TaxType::BebidasNoAlcoholicas, Tax::UNIT_TAXABLE, null, '3.00');
        $totals = $this->calculator->calculateItem(
            $this->item('1', '112.00', tax: Tax::ivaAfecto(), extra: [$beverages]),
            PricePolicy::VatIncluded,
        );

        $this->assertSame('97.321429', $totals->base);
        $this->assertSame('11.678571', $totals->taxes[0]->amount);
        $this->assertSame('3.000000', $totals->taxes[1]->amount);
        $this->assertSame('112.000000', $totals->lineTotal);
    }

    public function test_discount_applies_before_tax_in_both_policies(): void
    {
        $included = $this->calculator->calculateItem(
            $this->item('1', '100.00', discount: '10', tax: Tax::ivaAfecto()),
            PricePolicy::VatIncluded,
        );
        $excluded = $this->calculator->calculateItem(
            $this->item('1', '100.00', discount: '10', tax: Tax::ivaAfecto()),
            PricePolicy::VatExcluded,
        );

        $this->assertSame('80.357143', $included->base);
        $this->assertSame('9.642857', $included->taxes[0]->amount);
        $this->assertSame('90.000000', $included->lineTotal);
        $this->assertSame('90.000000', $excluded->base);
        $this->assertSame('10.800000', $excluded->taxes[0]->amount);
    }

    public function test_item_without_tax_has_no_taxes_and_total_equals_base(): void
    {
        $withoutTax = new Item(ItemType::Good, 'Producto sin IVA', '2', 'UND', '50.00', '10.00', [], true);

        $included = $this->calculator->calculateItem($withoutTax, PricePolicy::VatIncluded);
        $excluded = $this->calculator->calculateItem($withoutTax, PricePolicy::VatExcluded);

        $this->assertSame([], $included->taxes);
        $this->assertSame('90.000000', $included->base);
        $this->assertSame('90.000000', $included->lineTotal);
        $this->assertSame([], $excluded->taxes);
        $this->assertSame('90.000000', $excluded->base);
        $this->assertSame('90.000000', $excluded->lineTotal);
    }

    public function test_discount_greater_than_gross_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->calculator->calculateItem(
            $this->item('1', '100.00', discount: '100.01', tax: Tax::ivaAfecto()),
            PricePolicy::VatIncluded,
        );
    }

    public function test_per_unit_taxes_greater_than_included_price_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $beverages = new Tax(TaxType::BebidasAlcoholicas, Tax::UNIT_TAXABLE, null, '5.00');

        $this->calculator->calculateItem(
            $this->item('1', '1.00', tax: Tax::ivaAfecto(), extra: [$beverages]),
            PricePolicy::VatIncluded,
        );
    }

    public function test_document_totals_round_to_two_decimals_and_group_taxes_by_name(): void
    {
        $document = $this->document([
            $this->item('1', '112.00', tax: Tax::ivaAfecto()),
            $this->item('3', '10.00', tax: Tax::ivaAfecto()),
            $this->item('1', '50.00', tax: Tax::exempt(TaxType::Iva)),
        ]);

        $totals = $this->calculator->calculateDocument($document);

        $this->assertCount(3, $totals->lines);
        $this->assertSame('192.00', $totals->grandTotal);
        $this->assertSame('15.21', $totals->taxTotals['IVA']);
    }

    /**
     * @param list<Tax> $extra
     */
    private function item(string $quantity, string $unitPrice, string $discount = '0', ?Tax $tax = null, array $extra = []): Item
    {
        $taxes = $tax === null ? [] : [$tax];

        return new Item(
            type: ItemType::Good,
            description: 'Producto de prueba',
            quantity: $quantity,
            unit: 'UND',
            unitPrice: $unitPrice,
            discount: $discount,
            taxes: array_merge($taxes, $extra),
        );
    }

    /**
     * @param list<Item> $items
     */
    private function document(array $items): Document
    {
        return new Document(
            type: DocumentType::Invoice,
            issuedAt: new \DateTimeImmutable('2026-12-17 10:00:00', new \DateTimeZone('UTC')),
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
            items: $items,
            reference: new IdempotencyKey('PRUEBA-0001'),
            pricePolicy: PricePolicy::VatIncluded,
        );
    }
}
