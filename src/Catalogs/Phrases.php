<?php

declare(strict_types=1);

namespace TechPos\FelGt\Catalogs;

/**
 * Frases y escenarios observados en los ejemplos INFILE (docs/CATALOGO-EJEMPLOS-INFILE.md, cap. 2).
 * Solo se conocen descripciones de algunas combinaciones; el resto debe verificarse contra
 * la tabla SAT vigente. Otras combinaciones numericas validas no se rechazan.
 */
final class Phrases
{
    /**
     * @var array<string, string>
     */
    private const KNOWN = [
        '1-1' => 'Régimen general',
        '1-3' => 'Régimen especial de ISR (con resolución)',
        '2-1' => 'Escenario observado en documentos cambiarios y de timbre (por confirmar)',
        '3-1' => 'Pequeño contribuyente (por confirmar)',
        '4-1' => 'Exportación (por confirmar)',
        '4-4' => 'Recibo por donación (por confirmar)',
        '4-5' => 'Recibo (por confirmar)',
        '4-6' => 'Recibo (por confirmar)',
        '4-10' => 'Documento exento en moneda extranjera (por confirmar)',
        '4-11' => 'Factura especial exenta (por confirmar)',
        '5-1' => 'Factura especial con retenciones (por confirmar)',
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
