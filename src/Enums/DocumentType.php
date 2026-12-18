<?php

declare(strict_types=1);

namespace Technovation\FelGt\Enums;

/**
 * Tipos de documento tributario electronico (codigos de `DatosGenerales/@Tipo`).
 */
enum DocumentType: string
{
    case Invoice = 'FACT';
    case CambiariaInvoice = 'FCAM';
    case SmallTaxpayerInvoice = 'FPEQ';
    case SmallTaxpayerCambiaria = 'FCAP';
    case SpecialInvoice = 'FESP';
    case CreditAdvice = 'NABN';
    case CreditNote = 'NCRE';
    case DebitNote = 'NDEB';
    case Receipt = 'RECI';
    case DonationReceipt = 'RDON';
    case Export = 'FEXP';

    /**
     * Indica si el tipo exige la referencia al documento afectado (ReferenceNote).
     */
    public function requiresReferenceNote(): bool
    {
        return match ($this) {
            self::CreditNote, self::DebitNote => true,
            default => false,
        };
    }

    /**
     * Indica si el tipo admite ítems sin impuesto (`Item::$withoutTax`). Régimen simplificado (FPEQ, FCAP)
     * y los tipos sin IVA de la matriz 2.4.6 (NABN, RECI, RDON) no llevan impuesto en la línea.
     * Todos los tipos exigen al menos un ítem (XSD SAT y NUCSchema de Digifact).
     */
    public function allowsItemsWithoutTax(): bool
    {
        return match ($this) {
            self::SmallTaxpayerInvoice, self::SmallTaxpayerCambiaria,
            self::CreditAdvice, self::Receipt, self::DonationReceipt => true,
            default => false,
        };
    }
}
