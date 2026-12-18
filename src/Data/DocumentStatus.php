<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Enums\DocumentState;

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
