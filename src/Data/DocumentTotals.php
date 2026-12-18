<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

/**
 * Totales del documento: gran total y totales por impuesto con escala de 2 decimales.
 */
final readonly class DocumentTotals
{
    /**
     * @param array<string, string> $taxTotals clave: NombreCorto del impuesto
     * @param list<ItemTotals> $lines
     */
    public function __construct(
        public string $grandTotal,
        public array $taxTotals,
        public array $lines,
    ) {
    }
}
