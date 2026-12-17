<?php

declare(strict_types=1);

namespace TechPos\FelGt\Enums;

/**
 * Modo de redondeo de los importes calculados.
 *
 * - PerLine (por defecto): cada línea se redondea a 2 decimales (MontoGravable = round((P-D)/1.12, 2),
 *   MontoImpuesto = round(MontoGravable x 0.12, 2)) y los totales suman las líneas ya redondeadas.
 *   Es el método con que certifica TechPOS en producción (docs/DECISIONES-F2.md, punto 8 del informe de reglas).
 * - PerDocument: las líneas conservan 6 decimales y solo los totales se redondean a 2.
 */
enum Rounding: string
{
    case PerLine = 'per_line';
    case PerDocument = 'per_document';
}