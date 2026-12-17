<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use TechPos\FelGt\Enums\DocumentState;

/**
 * Estado de un DTE consultado al certificador.
 */
final readonly class DocumentStatus
{
    public function __construct(
        public string $uuid,
        public DocumentState $state,
        public ?string $certifiedXml = null,
    ) {
    }
}
