<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Contracts\Credentials;

/**
 * Par emisor + credenciales devuelto por el resolver de la aplicacion.
 */
final readonly class ResolvedIssuer
{
    public function __construct(
        public Issuer $issuer,
        public Credentials $credentials,
    ) {
    }
}
