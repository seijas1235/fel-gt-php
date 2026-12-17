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
}
