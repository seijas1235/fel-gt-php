<?php

declare(strict_types=1);

namespace TechPos\FelGt\Enums;

/**
 * Tipo de identificacion del receptor. Los valores de cadena son provisionales
 * y deben verificarse contra el manual SAT vigente (ver docs/DECISIONES-F2.md).
 */
enum IdentificationType: string
{
    case Nit = 'NIT';
    case Cui = 'CUI';
    case Passport = 'PASAPORTE';
    case ConsumerFinal = 'CF';
    case Foreign = 'EXT';
}
