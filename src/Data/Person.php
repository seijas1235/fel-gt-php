<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

/**
 * Persona devuelta por la consulta de CUI.
 */
final readonly class Person
{
    public function __construct(
        public string $cui,
        public string $name,
    ) {
    }
}
