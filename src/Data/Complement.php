<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Support\Validation;

/**
 * Complemento generico (`Complementos/Complemento`). Los drivers traducen los valores
 * al XML o JSON del complemento concreto (cambiaria, exportacion, retenciones...).
 */
final readonly class Complement
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(
        public string $name,
        public array $values = [],
    ) {
        Validation::noErrors(trim($name) === '' ? ['complemento.nombre: obligatorio'] : []);
    }
}
