<?php

declare(strict_types=1);

namespace Technovation\FelGt\Exceptions;

/**
 * Red, timeout o error 5xx del certificador. Es el unico caso reintentable.
 */
class ServiceUnavailableException extends FelException
{
}
