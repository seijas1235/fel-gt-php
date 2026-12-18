<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use DateTimeImmutable;
use Technovation\FelGt\Support\GuatemalaClock;
use Technovation\FelGt\Support\Validation;

/**
 * Solicitud de anulacion de un DTE ya certificado.
 *
 * Los tres últimos datos son los del DTE original y los exige la anulación de Infile
 * (NITEmisor, IDReceptor y FechaEmisionDocumentoAnular). Son opcionales para no romper
 * a quien solo usa el UUID; el driver que los necesite los valida al anular.
 *
 * `identifier` es la clave de idempotencia de la anulacion que fija el consumidor (la usa Infile como
 * cabecera `Identificador`); sin ella se usa `ANUL-{uuid}`.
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
        public ?string $identifier = null,
    ) {
        $errors = [];

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) !== 1) {
            $errors[] = 'anulacion.uuid: formato UUID inválido';
        }

        if (trim($reason) === '') {
            $errors[] = 'anulacion.motivo: obligatorio';
        }

        if ($identifier !== null && (trim($identifier) === '' || strlen($identifier) > 100)) {
            $errors[] = 'anulacion.identificador: no vacio y de hasta 100 caracteres';
        }

        Validation::noErrors($errors);

        $this->date = GuatemalaClock::convert($date);
    }

    /**
     * Identificador efectivo de la anulacion: el del consumidor o `ANUL-{uuid}`.
     */
    public function effectiveIdentifier(): string
    {
        return $this->identifier ?? 'ANUL-' . $this->uuid;
    }
}
