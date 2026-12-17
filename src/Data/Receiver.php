<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use TechPos\FelGt\Enums\IdentificationType;
use TechPos\FelGt\Support\Cui;
use TechPos\FelGt\Support\Nit;
use TechPos\FelGt\Support\Validation;

/**
 * Receptor del documento. Un NIT o CUI se valida en formato y digito verificador.
 */
final readonly class Receiver
{
    public function __construct(
        public IdentificationType $identificationType,
        public string $identifier,
        public string $name,
        public ?Address $address = null,
        public ?string $email = null,
    ) {
        $errors = [];

        if ($identificationType === IdentificationType::Nit && !Nit::isValid($identifier)) {
            $errors[] = 'receptor.nit: formato o dígito verificador inválido';
        } elseif ($identificationType === IdentificationType::Cui && !Cui::isValid($identifier)) {
            $errors[] = 'receptor.cui: formato o dígito verificador inválido';
        } elseif ($identificationType === IdentificationType::ConsumerFinal && !Nit::isConsumerFinal($identifier)) {
            $errors[] = 'receptor.identificador: consumidor final debe ser CF';
        } elseif (trim($identifier) === '') {
            $errors[] = 'receptor.identificador: obligatorio';
        }

        if (trim($name) === '') {
            $errors[] = 'receptor.nombre: obligatorio';
        }

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'receptor.correo: formato inválido';
        }

        Validation::noErrors($errors);
    }
}
