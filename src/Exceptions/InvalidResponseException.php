<?php

declare(strict_types=1);

namespace Technovation\FelGt\Exceptions;

/**
 * El certificador respondió con éxito pero la respuesta no trae un dato obligatorio (por ejemplo el XML
 * certificado). El documento pudo quedar certificado: consultarlo antes de reintentar. No es reintentable.
 */
class InvalidResponseException extends FelException
{
}