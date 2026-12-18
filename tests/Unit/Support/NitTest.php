<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Support\Nit;

final class NitTest extends TestCase
{
    public function test_valid_nit_with_numeric_check_digit(): void
    {
        $this->assertTrue(Nit::isValid('1234567-9'));
        $this->assertTrue(Nit::isValid('12345679'));
        $this->assertTrue(Nit::isValid(' 1234567 - 9 '));
    }

    public function test_valid_nit_with_k_check_digit(): void
    {
        $this->assertSame('K', Nit::checkDigit('6'));
        $this->assertTrue(Nit::isValid('6-K'));
        $this->assertTrue(Nit::isValid('6-k'));
    }

    public function test_wrong_check_digit_is_rejected(): void
    {
        $this->assertFalse(Nit::isValid('1234567-8'));
        $this->assertFalse(Nit::isValid('6-9'));
    }

    public function test_malformed_nit_is_rejected(): void
    {
        $this->assertFalse(Nit::isValid(''));
        $this->assertFalse(Nit::isValid('-9'));
        $this->assertFalse(Nit::isValid('1234567890-1'));
        $this->assertFalse(Nit::isValid('12A4567-9'));
        $this->assertFalse(Nit::isValid('CF'));
    }

    public function test_consumer_final_is_recognised_separately(): void
    {
        $this->assertTrue(Nit::isConsumerFinal('cf'));
        $this->assertFalse(Nit::isConsumerFinal('1234567-9'));
        $this->assertFalse(Nit::isValid(Nit::CONSUMER_FINAL));
    }
}
