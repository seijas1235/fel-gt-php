<?php

declare(strict_types=1);

namespace Technovation\FelGt\Contracts;

use Technovation\FelGt\Data\Person;
use Technovation\FelGt\Data\Taxpayer;

/**
 * Consulta de NIT y CUI al certificador. Opcional: solo la implementan los drivers que la ofrecen.
 */
interface TaxpayerLookup
{
    public function lookupTaxId(string $nit, Credentials $credentials): ?Taxpayer;

    public function lookupCui(string $cui, Credentials $credentials): ?Person;
}
