<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Tipos de identificación del receptor. Cada certificador admite su propio subconjunto.
 */
enum IdentificationType: string
{
    case Nit = 'NIT';
    case Cui = 'CUI';
    case Passport = 'PASAPORTE';
    case ConsumerFinal = 'CF';
    case Foreign = 'EXT';
}
