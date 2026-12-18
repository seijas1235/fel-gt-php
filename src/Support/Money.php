<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

/**
 * Aritmetica decimal exacta con bcmath. Los importes son cadenas decimales; nunca floats.
 * El redondeo es medio hacia arriba (lejos de cero en negativos).
 */
final class Money
{
    public const LINE_SCALE = 6;

    public const TOTAL_SCALE = 2;

    private const OPERATION_SCALE = 20;

    public static function isDecimal(string $value): bool
    {
        return preg_match('/^-?\d+(\.\d+)?$/', $value) === 1;
    }

    public static function add(string $left, string $right): string
    {
        return bcadd($left, $right, self::OPERATION_SCALE);
    }

    public static function sub(string $left, string $right): string
    {
        return bcsub($left, $right, self::OPERATION_SCALE);
    }

    public static function mul(string $left, string $right): string
    {
        return bcmul($left, $right, self::OPERATION_SCALE);
    }

    public static function div(string $left, string $right): string
    {
        return bcdiv($left, $right, self::OPERATION_SCALE);
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, self::OPERATION_SCALE);
    }

    /**
     * @param list<string> $values
     */
    public static function sum(array $values): string
    {
        $total = '0';

        foreach ($values as $value) {
            $total = self::add($total, $value);
        }

        return $total;
    }

    /**
     * Redondea a la escala indicada. Devuelve exactamente `$scale` decimales.
     */
    public static function round(string $value, int $scale): string
    {
        $negative = str_starts_with($value, '-');
        $absolute = $negative ? substr($value, 1) : $value;
        $half = '0.' . str_repeat('0', $scale) . '5';
        $rounded = bcadd($absolute, $half, $scale);

        if ($negative && bccomp($rounded, '0', $scale) !== 0) {
            return '-' . $rounded;
        }

        return $rounded;
    }
}
