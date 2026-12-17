<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use DateTimeImmutable;
use TechPos\FelGt\Support\GuatemalaClock;
use TechPos\FelGt\Support\Validation;

/**
 * Solicitud de anulacion de un DTE ya certificado.
 */
final readonly class VoidRequest
{
    public DateTimeImmutable $date;

    public function __construct(
        public string $uuid,
        public string $reason,
        DateTimeImmutable $date,
    ) {
        $errors = [];

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) !== 1) {
            $errors[] = 'anulacion.uuid: formato UUID inválido';
        }

        if (trim($reason) === '') {
            $errors[] = 'anulacion.motivo: obligatorio';
        }

        Validation::noErrors($errors);

        $this->date = GuatemalaClock::convert($date);
    }
}
