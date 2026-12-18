<?php

declare(strict_types=1);

namespace Technovation\FelGt\Exceptions;

/**
 * Error de validacion local, antes de enviar nada al certificador.
 */
class ValidationException extends FelException
{
    /**
     * @param list<string> $errors
     */
    public function __construct(string $message = 'Datos inválidos', private readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @param list<string> $errors
     */
    public static function withErrors(array $errors): self
    {
        return new self('Datos inválidos: ' . implode('; ', $errors), $errors);
    }
}
