<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use DateTimeImmutable;
use Technovation\FelGt\Support\GuatemalaClock;
use Technovation\FelGt\Support\Validation;

/**
 * Referencia al documento afectado por una nota de credito o debito (`ReferenciasNota`).
 */
final readonly class ReferenceNote
{
    public DateTimeImmutable $originIssuedAt;

    public function __construct(
        public string $authorizationUuid,
        public string $series,
        public string $number,
        DateTimeImmutable $originIssuedAt,
        public string $reason,
    ) {
        $errors = [];

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $authorizationUuid) !== 1) {
            $errors[] = 'referencia.uuid: formato UUID inválido';
        }

        if (trim($series) === '') {
            $errors[] = 'referencia.serie: obligatoria';
        }

        if (trim($number) === '') {
            $errors[] = 'referencia.numero: obligatorio';
        }

        if (trim($reason) === '') {
            $errors[] = 'referencia.motivo: obligatorio';
        }

        Validation::noErrors($errors);

        $this->originIssuedAt = GuatemalaClock::convert($originIssuedAt);
    }
}
