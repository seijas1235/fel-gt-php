<?php

declare(strict_types=1);

namespace TechPos\FelGt\Enums;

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
     * Indica si el tipo puede emitirse sin ítems; en ese caso el total se informa en el documento.
     * Los ejemplos oficiales de NABN, RECI y RDON no traen ítems (docs/CATALOGO-EJEMPLOS-INFILE.md, cap. 2).
     */
    public function allowsWithoutItems(): bool
    {
        return match ($this) {
            self::CreditAdvice, self::Receipt, self::DonationReceipt => true,
            default => false,
        };
    }
}
