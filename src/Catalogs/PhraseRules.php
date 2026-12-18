<?php

declare(strict_types=1);

namespace Technovation\FelGt\Catalogs;

use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Enums\DocumentType;

/**
 * Valida frases obligatorias, restricciones explícitas de escenario y la frase de exportación.
 * Las frases opcionales quedan sujetas a la validación del certificador.
 */
final class PhraseRules
{
    /**
     * Tipo de frase requerido por tipo de documento (Reglas y Validaciones FEL 1.7.1, p. 28).
     *
     * @var array<string, list<int>>
     */
    private const REQUIRED_TYPES = [
        'FACT' => [1],
        'FCAM' => [1],
        'NCRE' => [],
        'NDEB' => [],
        'NABN' => [],
        'FESP' => [],
        'FPEQ' => [],
        'FCAP' => [],
        'RECI' => [4],
        'RDON' => [4],
    ];

    /**
     * Frase concreta requerida por tipo de documento según la normativa FEL de la SAT: FPEQ y FCAP llevan 3/1
     * («no genera derecho a crédito fiscal del IVA»).
     *
     * @var array<string, list<array{int, int}>>
     */
    private const REQUIRED_PHRASES = [
        'FPEQ' => [[3, 1]],
        'FCAP' => [[3, 1]],
    ];

    /**
     * Escenarios permitidos del tipo 4 en recibos (regla FEL 2.6.6, numeral 11).
     */
    private const RECEIPT_EXEMPT_SCENARIOS = [2, 3, 5, 6, 8, 16, 20];

    /**
     * Frase 4/21 (otros cargos en boleto aéreo): solo en estos tipos (regla FEL 2.6.6, numeral 17).
     */
    private const AIR_TICKET_SCENARIO_TYPES = ['FACT', 'FCAM', 'NCRE', 'NDEB'];

    /**
     * @return list<string> errores de validación (vacía si la combinación es válida)
     */
    public function check(Document $document): array
    {
        $errors = [];
        $type = $document->type->value;
        $hasExport = $this->hasExport($document);

        foreach (self::REQUIRED_TYPES[$type] ?? [] as $requiredType) {
            if (!$this->hasType($document->phrases, $requiredType)) {
                $errors[] = "documento.frases: falta la frase de tipo {$requiredType} requerida en {$type}";
            }
        }

        foreach (self::REQUIRED_PHRASES[$type] ?? [] as [$requiredType, $requiredScenario]) {
            if (!$this->hasPhrase($document->phrases, $requiredType, $requiredScenario)) {
                $errors[] = "documento.frases: falta la frase {$requiredType}/{$requiredScenario} requerida en {$type}";
            }
        }

        if ($hasExport && !$this->hasPhrase($document->phrases, 4, 1)) {
            $errors[] = 'documento.frases: la exportación exige la frase 4/1';
        }

        foreach ($document->phrases as $phrase) {
            $errors = array_merge($errors, $this->checkPhrase($document->type, $phrase));
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function checkPhrase(DocumentType $type, Phrase $phrase): array
    {
        $errors = [];
        $label = "{$phrase->type}/{$phrase->scenario}";

        if ($phrase->type === 1 && $phrase->scenario === 3) {
            foreach (['NumeroResolucion', 'FechaResolucion'] as $required) {
                if (trim($phrase->attributes[$required] ?? '') === '') {
                    $errors[] = "frase {$label}: el atributo {$required} es obligatorio";
                }
            }
        }

        if ($type === DocumentType::Receipt && $phrase->type === 4
            && !in_array($phrase->scenario, self::RECEIPT_EXEMPT_SCENARIOS, true)) {
            $errors[] = "frase {$label}: no permitida en recibos (RECI)";
        }

        if ($phrase->type === 4 && $phrase->scenario === 21
            && !in_array($type->value, self::AIR_TICKET_SCENARIO_TYPES, true)) {
            $errors[] = "frase {$label}: solo permitida en FACT, FCAM, NCRE y NDEB";
        }

        return $errors;
    }

    private function hasExport(Document $document): bool
    {
        foreach ($document->complements as $complement) {
            if ($complement->name === 'Exportacion') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Phrase> $phrases
     */
    private function hasType(array $phrases, int $type): bool
    {
        foreach ($phrases as $phrase) {
            if ($phrase->type === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Phrase> $phrases
     */
    private function hasPhrase(array $phrases, int $type, int $scenario): bool
    {
        foreach ($phrases as $phrase) {
            if ($phrase->type === $type && $phrase->scenario === $scenario) {
                return true;
            }
        }

        return false;
    }
}
