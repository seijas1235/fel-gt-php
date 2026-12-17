<?php

declare(strict_types=1);

namespace TechPos\FelGt\Support;

use TechPos\FelGt\Exceptions\ValidationException;

/**
 * Lanza una ValidationException con todos los errores acumulados, si los hay.
 */
final class Validation
{
    /**
     * @param list<string> $errors
     *
     * @throws ValidationException
     */
    public static function noErrors(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationException::withErrors($errors);
        }
    }
}
