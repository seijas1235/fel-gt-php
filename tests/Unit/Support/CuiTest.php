<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Support\Cui;

final class CuiTest extends TestCase
{
    public function test_valid_cui_with_correct_verifier_and_department(): void
    {
        $this->assertTrue(Cui::isValid('1234567890101'));
        $this->assertTrue(Cui::isValid('1234567 89 0101'));
    }

    public function test_wrong_verifier_is_rejected(): void
    {
        $this->assertFalse(Cui::isValid('1234567880101'));
    }

    public function test_department_out_of_range_is_rejected(): void
    {
        $this->assertFalse(Cui::isValid('1234567892301'));
        $this->assertFalse(Cui::isValid('1234567890001'));
    }

    public function test_municipality_zero_is_rejected(): void
    {
        $this->assertFalse(Cui::isValid('1234567890100'));
    }

    public function test_wrong_length_or_non_digits_are_rejected(): void
    {
        $this->assertFalse(Cui::isValid('123456789010'));
        $this->assertFalse(Cui::isValid('12345678901012'));
        $this->assertFalse(Cui::isValid('123456789010A'));
        $this->assertFalse(Cui::isValid(''));
    }
}
