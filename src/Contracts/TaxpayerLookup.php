<?php

declare(strict_types=1);

namespace TechPos\FelGt\Contracts;

use TechPos\FelGt\Data\Person;
use TechPos\FelGt\Data\Taxpayer;

/**
 * Consulta de NIT y CUI al certificador. Opcional: solo la implementan los drivers que la ofrecen.
 */
interface TaxpayerLookup
{
    public function lookupTaxId(string $nit, Credentials $credentials): ?Taxpayer;

    public function lookupCui(string $cui, Credentials $credentials): ?Person;
}
