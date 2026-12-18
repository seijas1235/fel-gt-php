<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Support\Validation;

/**
 * Direccion de emisor o receptor (`DireccionEmisor` / `DireccionReceptor`).
 */
final readonly class Address
{
    public function __construct(
        public string $line,
        public string $municipality,
        public string $department,
        public string $postalCode = '',
        public string $country = 'GT',
    ) {
        $errors = [];

        if (trim($line) === '') {
            $errors[] = 'direccion.linea: obligatoria';
        }

        if (trim($municipality) === '') {
            $errors[] = 'direccion.municipio: obligatorio';
        }

        if (trim($department) === '') {
            $errors[] = 'direccion.departamento: obligatorio';
        }

        Validation::noErrors($errors);
    }
}
