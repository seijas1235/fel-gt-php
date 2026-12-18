<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

/**
 * Contribuyente devuelto por la consulta de NIT.
 */
final readonly class Taxpayer
{
    public function __construct(
        public string $taxId,
        public string $name,
        public bool $active = true,
    ) {
    }
}
