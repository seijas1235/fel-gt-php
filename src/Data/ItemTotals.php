<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

/**
 * Totales calculados de un item, con escala de 6 decimales.
 */
final readonly class ItemTotals
{
    /**
     * @param list<TaxAmount> $taxes
     */
    public function __construct(
        public string $gross,
        public string $discount,
        public string $net,
        public string $base,
        public string $lineTotal,
        public array $taxes,
    ) {
    }
}
