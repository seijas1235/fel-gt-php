<?php

declare(strict_types=1);

namespace Technovation\FelGt\Exceptions;

/**
 * El certificador o la SAT rechazaron el documento. Los mensajes son los del certificador.
 */
class RejectedByCertifierException extends FelException
{
    /**
     * @param list<string> $certifierMessages
     */
    public function __construct(string $message, private readonly array $certifierMessages = [])
    {
        parent::__construct($message);
    }

    /**
     * @return list<string>
     */
    public function certifierMessages(): array
    {
        return $this->certifierMessages;
    }
}
