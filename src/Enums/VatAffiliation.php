<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Afiliacion al IVA del emisor (`Emisor/@AfiliacionIVA`).
 */
enum VatAffiliation: string
{
    case General = 'GEN';
    case SmallTaxpayer = 'PEQ';
    case Exempt = 'EXE';
}
