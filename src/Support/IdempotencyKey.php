<?php

declare(strict_types=1);

namespace TechPos\FelGt\Support;

use TechPos\FelGt\Exceptions\ValidationException;

/**
 * Clave de idempotencia estable de una emision. Reintentar con la misma clave no duplica el DTE.
 * Formato provisional: 1 a 64 caracteres alfanumericos, guion o guion bajo.
 */
final readonly class IdempotencyKey
{
    public function __construct(public string $value)
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value) !== 1) {
            throw ValidationException::withErrors([
                'referencia: 1 a 64 caracteres alfanuméricos, guion o guion bajo',
            ]);
        }
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
