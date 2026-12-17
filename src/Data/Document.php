<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use DateTimeImmutable;
use TechPos\FelGt\Enums\Currency;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Enums\PricePolicy;
use TechPos\FelGt\Support\GuatemalaClock;
use TechPos\FelGt\Support\IdempotencyKey;
use TechPos\FelGt\Support\Money;
use TechPos\FelGt\Support\Validation;

/**
 * Documento tributario a emitir. La fecha se guarda en America/Guatemala.
 * La clave `reference` es la idempotencia: reintentar con la misma clave no duplica el DTE.
 */
final readonly class Document
{
    public DateTimeImmutable $issuedAt;

    /**
     * @param list<Item> $items
     * @param list<Phrase> $phrases
     * @param list<Complement> $complements
     * @param array<string, string> $addenda
     */
    public function __construct(
        public DocumentType $type,
        DateTimeImmutable $issuedAt,
        public Currency $currency,
        public Issuer $issuer,
        public Receiver $receiver,
        public array $items,
        public IdempotencyKey $reference,
        public PricePolicy $pricePolicy = PricePolicy::VatIncluded,
        public array $phrases = [],
        public ?ReferenceNote $referenceNote = null,
        public array $complements = [],
        public array $addenda = [],
        public ?string $grandTotal = null,
    ) {
        $errors = [];

        if ($items === [] && !$type->allowsWithoutItems()) {
            $errors[] = 'documento.items: al menos un ítem';
        }

        if ($items === [] && $type->allowsWithoutItems()
            && ($grandTotal === null || !Money::isDecimal($grandTotal) || Money::compare($grandTotal, '0') <= 0)) {
            $errors[] = 'documento.total: obligatorio sin ítems (decimal mayor que 0)';
        }

        if ($items !== [] && $grandTotal !== null) {
            $errors[] = 'documento.total: solo se informa cuando el documento no tiene ítems';
        }

        foreach ($items as $item) {
            if (!$item instanceof Item) {
                $errors[] = 'documento.items: cada elemento debe ser Item';

                break;
            }

            if ($item->withoutTax && !$type->allowsItemsWithoutTax()) {
                $errors[] = 'documento.items: item sin impuesto solo admitido en FPEQ, FCAP, NABN, RECI y RDON';

                break;
            }
        }

        if ($type->requiresReferenceNote() && $referenceNote === null) {
            $errors[] = 'documento.referencia_nota: obligatoria para ' . $type->value;
        }

        Validation::noErrors($errors);

        $this->issuedAt = GuatemalaClock::convert($issuedAt);
    }
}
