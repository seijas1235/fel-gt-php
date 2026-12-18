<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Support\Money;

final class MoneyTest extends TestCase
{
    public function test_round_uses_half_up_at_the_requested_scale(): void
    {
        $this->assertSame('1.24', Money::round('1.235', 2));
        $this->assertSame('1.23', Money::round('1.234', 2));
        $this->assertSame('1.23', Money::round('1.2349999', 2));
        $this->assertSame('6', Money::round('5.5', 0));
        $this->assertSame('5', Money::round('5.4', 0));
    }

    public function test_round_to_six_decimals_keeps_exact_scale(): void
    {
        $this->assertSame('0.000001', Money::round('0.0000005', 6));
        $this->assertSame('26.785714', Money::round('26.78571428571428', 6));
        $this->assertSame('30.000000', Money::round('30', 6));
    }

    public function test_round_rounds_negative_values_away_from_zero_and_avoids_negative_zero(): void
    {
        $this->assertSame('-1.24', Money::round('-1.235', 2));
        $this->assertSame('0.000000', Money::round('-0.0000001', 6));
    }

    public function test_arithmetic_is_exact_for_decimal_strings(): void
    {
        $this->assertSame('0.30', Money::round(Money::add('0.1', '0.2'), 2));
        $this->assertSame('0.70', Money::round(Money::sub('1', '0.3'), 2));
        $this->assertSame('0.30', Money::round(Money::mul('0.1', '3'), 2));
        $this->assertSame('1.000000000000000001', Money::round(Money::add('0.999999999999999999', '0.000000000000000002'), 18));
    }

    public function test_compare_and_sum(): void
    {
        $this->assertSame(-1, Money::compare('0.99', '1'));
        $this->assertSame(0, Money::compare('1.00', '1'));
        $this->assertSame(1, Money::compare('1.01', '1'));
        $this->assertSame('3.30', Money::round(Money::sum(['1.1', '1.1', '1.1']), 2));
    }

    public function test_is_decimal_accepts_only_plain_decimal_strings(): void
    {
        $this->assertTrue(Money::isDecimal('10'));
        $this->assertTrue(Money::isDecimal('-1.5'));
        $this->assertTrue(Money::isDecimal('0.000001'));
        $this->assertFalse(Money::isDecimal('1.'));
        $this->assertFalse(Money::isDecimal('.5'));
        $this->assertFalse(Money::isDecimal('1e3'));
        $this->assertFalse(Money::isDecimal('abc'));
        $this->assertFalse(Money::isDecimal(''));
    }
}
