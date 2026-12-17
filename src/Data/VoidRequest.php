<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use DateTimeImmutable;
use TechPos\FelGt\Support\GuatemalaClock;
use TechPos\FelGt\Support\Validation;

/**
 * Solicitud de anulacion de un DTE ya certificado.
 *
 * Los tres últimos datos son los del DTE original y los exige la anulación de Infile
 * (NITEmisor, IDReceptor y FechaEmisionDocumentoAnular). Son opcionales para no romper
 * a quien solo usa el UUID; el driver que los necesite los valida al anular.
 */
final readonly class VoidRequest
{
    public DateTimeImmutable $date;

    public function __construct(
        public string $uuid,
        public string $reason,
        DateTimeImmutable $date,
        public ?string $issuerTaxId = null,
        public ?string $receiverId = null,
        public ?DateTimeImmutable $originIssuedAt = null,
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
