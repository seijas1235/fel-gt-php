<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use DateTimeImmutable;

/**
 * Resultado de una anulacion. `uuid` es el del documento original; `voidUuid` es el UUID o numero de
 * autorizacion de la anulacion que devuelve el certificador (null si la respuesta no lo trae).
 */
final readonly class VoidResult
{
    /**
     * @param list<string> $warnings
     */
    public function __construct(
        public bool $confirmed,
        public string $uuid,
        public ?DateTimeImmutable $voidedAt = null,
        public array $warnings = [],
        public ?string $voidUuid = null,
    ) {
    }
}
