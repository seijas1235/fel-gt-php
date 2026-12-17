<?php

declare(strict_types=1);

namespace TechPos\FelGt\Enums;

/**
 * Naturaleza del item (`Item/@BienOServicio`). Valores provisionales, por verificar.
 */
enum ItemType: string
{
    case Good = 'B';
    case Service = 'S';
}
