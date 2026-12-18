<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Tipos de impuesto. El valor es el `NombreCorto` que usa el XML SAT.
 * Que un impuesto sea porcentual o por unidad lo decide la tasa o el monto
 * declarado en cada `Tax`, no el tipo.
 */
enum TaxType: string
{
    case Iva = 'IVA';
    case Petroleo = 'PETROLEO';
    case TurismoHospedaje = 'TURISMO HOSPEDAJE';
    case TurismoPasajes = 'TURISMO PASAJES';
    case TimbrePrensa = 'TIMBRE DE PRENSA';
    case BebidasNoAlcoholicas = 'BEBIDAS NO ALCOHOLICAS';
    case BebidasAlcoholicas = 'BEBIDAS ALCOHOLICAS';
    case Tabaco = 'TABACO';
    case TarifaPortuaria = 'TARIFA PORTUARIA';

    public function isValueAddedTax(): bool
    {
        return $this === self::Iva;
    }
}
