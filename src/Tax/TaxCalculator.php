<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tax;

use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\DocumentTotals;
use TechPos\FelGt\Data\Item;
use TechPos\FelGt\Data\ItemTotals;
use TechPos\FelGt\Data\Tax;
use TechPos\FelGt\Data\TaxAmount;
use TechPos\FelGt\Enums\PricePolicy;
use TechPos\FelGt\Exceptions\ValidationException;
use TechPos\FelGt\Support\Money;

/**
 * Calculo de impuestos y totales (regimen general) con bcmath.
 *
 * Reglas:
 * - Importe bruto = cantidad x precio unitario; neto = bruto - descuento (escala 6).
 * - Impuesto por unidad = cantidad x monto por unidad (escala 6).
 * - Precios con IVA incluido: el impuesto porcentual se extrae del neto una vez
 *   descontados los impuestos por unidad; la base se redondea a 6 y el impuesto es el
 *   remanente, para que base + impuestos cuadre con el neto.
 * - Precios sin IVA: base = neto; impuesto porcentual = base x tasa (escala 6); el total de linea
 *   es base + impuestos.
 * - Totales de documento: suma de totales de linea y de impuestos por nombre, redondeados a 2.
 * - Item sin impuesto (`withoutTax`, sin `taxes`): base = neto, sin impuestos, total de linea = neto.
 *
 * Calculadoras especiales (exportacion, donacion, especial) quedan fuera de esta version.
 */
final class TaxCalculator
{
    public function calculateItem(Item $item, PricePolicy $policy): ItemTotals
    {
        $scale = Money::LINE_SCALE;
        $gross = Money::round(Money::mul($item->quantity, $item->unitPrice), $scale);

        if (Money::compare($item->discount, $gross) > 0) {
            throw ValidationException::withErrors([
                'descuento: mayor que el importe bruto del ítem "' . $item->description . '"',
            ]);
        }

        $net = Money::round(Money::sub($gross, $item->discount), $scale);
        $perUnitTotal = $this->perUnitTotal($item);
        $percentageTax = $item->percentageTax();

        if ($policy === PricePolicy::VatIncluded) {
            $taxable = Money::round(Money::sub($net, $perUnitTotal), $scale);

            if (Money::compare($taxable, '0') < 0) {
                throw ValidationException::withErrors([
                    'impuestos: por unidad mayores que el precio del ítem "' . $item->description . '"',
                ]);
            }

            if ($percentageTax !== null) {
                $base = Money::round(Money::div($taxable, Money::add('1', (string) $percentageTax->rate)), $scale);
                $percentageAmount = Money::round(Money::sub($taxable, $base), $scale);
            } else {
                $base = $taxable;
                $percentageAmount = Money::round('0', $scale);
            }

            $lineTotal = $net;
        } else {
            $base = $net;
            $percentageAmount = $percentageTax !== null
                ? Money::round(Money::mul($base, (string) $percentageTax->rate), $scale)
                : Money::round('0', $scale);
            $lineTotal = Money::round(Money::add(Money::add($base, $percentageAmount), $perUnitTotal), $scale);
        }

        $taxes = [];

        foreach ($item->taxes as $tax) {
            $taxes[] = $this->taxAmount($item, $tax, $base, $percentageAmount);
        }

        return new ItemTotals(
            gross: $gross,
            discount: Money::round($item->discount, $scale),
            net: $net,
            base: $base,
            lineTotal: $lineTotal,
            taxes: $taxes,
        );
    }

    public function calculateDocument(Document $document): DocumentTotals
    {
        $lines = [];

        foreach ($document->items as $item) {
            $lines[] = $this->calculateItem($item, $document->pricePolicy);
        }

        $lineTotals = array_map(static fn (ItemTotals $line): string => $line->lineTotal, $lines);
        $grandTotal = Money::round(Money::sum($lineTotals), Money::TOTAL_SCALE);

        $taxTotals = [];

        foreach ($lines as $line) {
            foreach ($line->taxes as $taxAmount) {
                $key = $taxAmount->type->value;
                $taxTotals[$key] = Money::add($taxTotals[$key] ?? '0', $taxAmount->amount);
            }
        }

        foreach ($taxTotals as $key => $total) {
            $taxTotals[$key] = Money::round($total, Money::TOTAL_SCALE);
        }

        return new DocumentTotals($grandTotal, $taxTotals, $lines);
    }

    private function perUnitTotal(Item $item): string
    {
        $total = '0';

        foreach ($item->taxes as $tax) {
            if (!$tax->isExempt() && !$tax->isPercentage()) {
                $total = Money::add($total, $this->perUnitAmount($item, $tax));
            }
        }

        return Money::round($total, Money::LINE_SCALE);
    }

    private function perUnitAmount(Item $item, Tax $tax): string
    {
        return Money::round(Money::mul($item->quantity, (string) $tax->perUnitAmount), Money::LINE_SCALE);
    }

    private function taxAmount(Item $item, Tax $tax, string $base, string $percentageAmount): TaxAmount
    {
        if ($tax->isExempt()) {
            return new TaxAmount($tax->type, $tax->unitCode, $base, Money::round('0', Money::LINE_SCALE));
        }

        if ($tax->isPercentage()) {
            return new TaxAmount($tax->type, $tax->unitCode, $base, $percentageAmount);
        }

        return new TaxAmount(
            $tax->type,
            $tax->unitCode,
            $base,
            $this->perUnitAmount($item, $tax),
            $item->quantity,
        );
    }
}
