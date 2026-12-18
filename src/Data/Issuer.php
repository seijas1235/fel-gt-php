<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Support\Nit;
use Technovation\FelGt\Support\Validation;

/**
 * Emisor del documento. Sus datos fiscales se entregan en cada llamada.
 */
final readonly class Issuer
{
    /**
     * @param list<Phrase> $phrases
     */
    public function __construct(
        public string $taxId,
        public string $legalName,
        public string $tradeName,
        public string $establishmentCode,
        public Address $address,
        public VatAffiliation $vatAffiliation,
        public ?string $email = null,
        public array $phrases = [],
    ) {
        $errors = [];

        if (!Nit::isValid($taxId)) {
            $errors[] = 'emisor.nit: formato o dígito verificador inválido';
        }

        if (trim($legalName) === '') {
            $errors[] = 'emisor.razon_social: obligatoria';
        }

        if (trim($tradeName) === '') {
            $errors[] = 'emisor.nombre_comercial: obligatorio';
        }

        if (trim($establishmentCode) === '') {
            $errors[] = 'emisor.codigo_establecimiento: obligatorio';
        }

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'emisor.correo: formato inválido';
        }

        foreach ($phrases as $phrase) {
            if (!$phrase instanceof Phrase) {
                $errors[] = 'emisor.frases: cada elemento debe ser Phrase';
                break;
            }
        }

        Validation::noErrors($errors);
    }
}
