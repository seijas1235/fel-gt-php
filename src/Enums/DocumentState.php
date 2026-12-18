<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Estado de un DTE segun la consulta al certificador.
 */
enum DocumentState: string
{
    case Certified = 'certified';
    case Voided = 'voided';
    case NotFound = 'not_found';
    case Pending = 'pending';
}
