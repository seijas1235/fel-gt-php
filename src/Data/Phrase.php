<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Support\Validation;

/**
 * Frase SAT (`Frases/Frase`): tipo y escenario, con atributos opcionales
 * (p. ej. FechaResolucion y NumeroResolucion en la frase 1/3).
 */
final readonly class Phrase
{
    /**
     * @param array<string, string> $attributes
     */
    public function __construct(
        public int $type,
        public int $scenario,
        public array $attributes = [],
    ) {
        $errors = [];

        if ($type < 1) {
            $errors[] = 'frase.tipo: debe ser un entero positivo';
        }

        if ($scenario < 1) {
            $errors[] = 'frase.escenario: debe ser un entero positivo';
        }

        Validation::noErrors($errors);
    }
}
