<?php

declare(strict_types=1);

namespace Technovation\FelGt\Catalogs;

/**
 * Descripciones de una parte del catálogo FEL. Una combinación numérica puede ser válida aunque no aparezca aquí.
 */
final class Phrases
{
    /**
     * @var array<string, string>
     */
    private const KNOWN = [
        '1-1' => 'Régimen general',
        '1-3' => 'Régimen especial de ISR (con resolución)',
        '2-1' => 'Documentos cambiarios y de timbre',
        '3-1' => 'Pequeño contribuyente',
        '4-1' => 'Exportación',
        '4-4' => 'Recibo por donación',
        '4-5' => 'Recibo',
        '4-6' => 'Recibo',
        '4-10' => 'Documento exento en moneda extranjera',
        '4-11' => 'Factura especial exenta',
        '5-1' => 'Factura especial con retenciones',
    ];

    public static function isKnown(int $type, int $scenario): bool
    {
        return isset(self::KNOWN[self::key($type, $scenario)]);
    }

    public static function describe(int $type, int $scenario): ?string
    {
        return self::KNOWN[self::key($type, $scenario)] ?? null;
    }

    private static function key(int $type, int $scenario): string
    {
        return $type . '-' . $scenario;
    }
}
