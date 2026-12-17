<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use DateTimeImmutable;

/**
 * Resultado de una anulacion.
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
    ) {
    }
}
