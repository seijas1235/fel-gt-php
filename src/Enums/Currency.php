<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Monedas soportadas por los ejemplos oficiales (`CodigoMoneda`).
 */
enum Currency: string
{
    case Quetzal = 'GTQ';
    case Dollar = 'USD';
}
