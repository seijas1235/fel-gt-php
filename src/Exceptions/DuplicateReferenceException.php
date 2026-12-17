<?php

declare(strict_types=1);

namespace TechPos\FelGt\Exceptions;

/**
 * La referencia (idempotencia) ya fue enviada. Los drivers la tratan como emision previa.
 */
class DuplicateReferenceException extends FelException
{
}
