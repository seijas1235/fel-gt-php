<?php

declare(strict_types=1);

namespace Technovation\FelGt\Contracts;

use Technovation\FelGt\Enums\Environment;

/**
 * Credenciales de un emisor ante un certificador. Se pasan en cada llamada;
 * el paquete nunca guarda credenciales globales.
 */
interface Credentials
{
    /**
     * Nombre del driver al que pertenecen (infile | digifact).
     */
    public function driver(): string;

    public function environment(): Environment;
}
