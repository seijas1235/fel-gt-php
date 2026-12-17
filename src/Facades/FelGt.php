<?php

declare(strict_types=1);

namespace TechPos\FelGt\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Fachada del manager. Ejemplo: FelGt::driver('infile').
 *
 * @see \TechPos\FelGt\FelGtManager
 */
final class FelGt extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'fel-gt';
    }
}
