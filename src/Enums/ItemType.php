<?php

declare(strict_types=1);

namespace TechPos\FelGt\Enums;

/**
 * Naturaleza del ítem en el atributo XML `BienOServicio`.
 */
enum ItemType: string
{
    case Good = 'B';
    case Service = 'S';
}
