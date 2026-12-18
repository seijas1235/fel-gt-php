<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Ambiente del certificador. Las URLs se toman de la configuracion por ambiente.
 */
enum Environment: string
{
    case Test = 'pruebas';
    case Production = 'produccion';
}
