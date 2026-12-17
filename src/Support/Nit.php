<?php

declare(strict_types=1);

namespace TechPos\FelGt\Support;

/**
 * NIT de Guatemala: cuerpo numerico y digito verificador por modulo 11.
 * Pesos desde 2 en el digito mas a la derecha. Residuo 10 se escribe K.
 */
final class Nit
{
    public const CONSUMER_FINAL = 'CF';

    public static function normalize(string $value): string
    {
        return strtoupper((string) preg_replace('/[\s-]/', '', $value));
    }

    public static function isConsumerFinal(string $value): bool
    {
        return self::normalize($value) === self::CONSUMER_FINAL;
    }

    public static function checkDigit(string $body): string
    {
        $length = strlen($body);
        $sum = 0;

        for ($index = 0; $index < $length; $index++) {
            $sum += ((int) $body[$index]) * ($length + 1 - $index);
        }

        $remainder = (11 - ($sum % 11)) % 11;

        return $remainder === 10 ? 'K' : (string) $remainder;
    }

    public static function isValid(string $value): bool
    {
        $nit = self::normalize($value);

        if (preg_match('/^(\d{1,9})([0-9K])$/', $nit, $matches) !== 1) {
            return false;
        }

        return self::checkDigit($matches[1]) === $matches[2];
    }
}
