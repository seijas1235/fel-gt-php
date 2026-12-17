<?php

declare(strict_types=1);

namespace TechPos\FelGt\Enums;

/**
 * Politica de precios del documento: si el precio unitario ya incluye el IVA.
 */
enum PricePolicy: string
{
    case VatIncluded = 'incluido';
    case VatExcluded = 'excluido';
}
