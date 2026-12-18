<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

/**
 * CUI (DPI) de Guatemala de 13 digitos: 8 correlativos, 1 verificador (modulo 11
 * con pesos 2..9), 2 digitos de departamento (01-22) y 2 de municipio.
 * Solo valida formato, verificador y rango de departamento; no el catalogo de municipios.
 */
final class Cui
{
    public static function normalize(string $value): string
    {
        return (string) preg_replace('/\s/', '', $value);
    }

    public static function isValid(string $value): bool
    {
        $cui = self::normalize($value);

        if (preg_match('/^\d{13}$/', $cui) !== 1) {
            return false;
        }

        $sum = 0;

        for ($index = 0; $index < 8; $index++) {
            $sum += ((int) $cui[$index]) * ($index + 2);
        }

        $verifier = $sum % 11;

        if ($verifier === 10 || (int) $cui[8] !== $verifier) {
            return false;
        }

        $department = (int) substr($cui, 9, 2);
        $municipality = (int) substr($cui, 11, 2);

        return $department >= 1 && $department <= 22 && $municipality >= 1;
    }
}
