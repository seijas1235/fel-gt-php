<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Support\Money;
use Technovation\FelGt\Support\Validation;

/**
 * Linea del documento. Los importes son cadenas decimales. Los totales se calculan con TaxCalculator.
 * Cada ítem admite como máximo un impuesto porcentual.
 * Un item sin impuesto exige `withoutTax = true` y `taxes = []`; Document decide si el tipo lo admite.
 */
final readonly class Item
{
    /**
     * @param list<Tax> $taxes
     */
    public function __construct(
        public ItemType $type,
        public string $description,
        public string $quantity,
        public string $unit,
        public string $unitPrice,
        public string $discount = '0',
        public array $taxes = [],
        public bool $withoutTax = false,
    ) {
        $errors = [];

        if (trim($description) === '') {
            $errors[] = 'item.descripcion: obligatoria';
        }

        if (!Money::isDecimal($quantity) || Money::compare($quantity, '0') <= 0) {
            $errors[] = 'item.cantidad: decimal mayor que 0';
        }

        if (trim($unit) === '') {
            $errors[] = 'item.unidad: obligatoria';
        }

        if (!Money::isDecimal($unitPrice) || Money::compare($unitPrice, '0') < 0) {
            $errors[] = 'item.precio_unitario: decimal no negativo';
        }

        if (!Money::isDecimal($discount) || Money::compare($discount, '0') < 0) {
            $errors[] = 'item.descuento: decimal no negativo';
        }

        if ($withoutTax && $taxes !== []) {
            $errors[] = 'item.impuestos: un item sin impuesto no lleva impuestos';
        }

        if ($taxes === [] && !$withoutTax) {
            $errors[] = 'item.impuestos: al menos un impuesto';
        }

        $percentageCount = 0;

        foreach ($taxes as $tax) {
            if (!$tax instanceof Tax) {
                $errors[] = 'item.impuestos: cada elemento debe ser Tax';

                break;
            }

            if ($tax->isPercentage()) {
                $percentageCount++;
            }
        }

        if ($percentageCount > 1) {
            $errors[] = 'item.impuestos: solo se admite un impuesto porcentual por item';
        }

        Validation::noErrors($errors);
    }

    public function percentageTax(): ?Tax
    {
        foreach ($this->taxes as $tax) {
            if ($tax->isPercentage()) {
                return $tax;
            }
        }

        return null;
    }
}
