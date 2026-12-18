<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Enums\TaxType;

/**
 * Resultado calculado de un impuesto sobre un item (base gravable, monto y cantidad si aplica).
 */
final readonly class TaxAmount
{
    public function __construct(
        public TaxType $type,
        public string $unitCode,
        public string $base,
        public string $amount,
        public ?string $quantity = null,
    ) {
    }
}
