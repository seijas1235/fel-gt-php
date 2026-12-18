<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Support\Money;
use Technovation\FelGt\Support\Validation;

/**
 * Declaracion de un impuesto sobre un item.
 *
 * - Afecto (unidad 1) con `rate` (porcentual, p. ej. "0.12") o con `perUnitAmount` (por cantidad).
 * - Exento (unidad 2): sin tasa ni monto.
 */
final readonly class Tax
{
    public const UNIT_TAXABLE = '1';

    public const UNIT_EXEMPT = '2';

    public function __construct(
        public TaxType $type,
        public string $unitCode = self::UNIT_TAXABLE,
        public ?string $rate = null,
        public ?string $perUnitAmount = null,
    ) {
        $errors = [];

        if (!in_array($unitCode, [self::UNIT_TAXABLE, self::UNIT_EXEMPT], true)) {
            $errors[] = 'impuesto.unidad_gravable: debe ser 1 (afecto) o 2 (exento)';
        } elseif ($unitCode === self::UNIT_EXEMPT) {
            if ($rate !== null || $perUnitAmount !== null) {
                $errors[] = 'impuesto: un impuesto exento no lleva tasa ni monto por unidad';
            }
        } else {
            if (($rate === null) === ($perUnitAmount === null)) {
                $errors[] = 'impuesto: un impuesto afecto requiere exactamente una tasa o un monto por unidad';
            }

            if ($rate !== null && (!Money::isDecimal($rate) || Money::compare($rate, '0') <= 0 || Money::compare($rate, '1') > 0)) {
                $errors[] = 'impuesto.tasa: decimal mayor que 0 y no mayor que 1';
            }

            if ($perUnitAmount !== null && (!Money::isDecimal($perUnitAmount) || Money::compare($perUnitAmount, '0') < 0)) {
                $errors[] = 'impuesto.monto_por_unidad: decimal no negativo';
            }
        }

        Validation::noErrors($errors);
    }

    public static function ivaAfecto(): self
    {
        return new self(TaxType::Iva, self::UNIT_TAXABLE, '0.12');
    }

    public static function exempt(TaxType $type): self
    {
        return new self($type, self::UNIT_EXEMPT);
    }

    public function isExempt(): bool
    {
        return $this->unitCode === self::UNIT_EXEMPT;
    }

    public function isPercentage(): bool
    {
        return $this->rate !== null;
    }
}
