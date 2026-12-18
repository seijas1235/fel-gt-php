<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

use Technovation\FelGt\Exceptions\ValidationException;

/**
 * Referencia de emisión. Reutiliza la misma clave al reintentar la misma operación.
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
