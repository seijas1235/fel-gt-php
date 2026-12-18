<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\Nit;

final class NitDemoTest extends TestCase
{
    public function test_demo_nit_is_accepted_with_and_without_separators_and_case(): void
    {
        $this->assertTrue(Nit::isValid('1000000000K'));
        $this->assertTrue(Nit::isValid('1000000000k'));
        $this->assertTrue(Nit::isValid('1000000000-K'));
        $this->assertTrue(Nit::isValid(' 1000000000 - k '));
    }

    public function test_demo_nit_does_not_change_check_digit_calculation(): void
    {
        $this->assertSame('0', Nit::checkDigit('1000000000'));
        $this->assertFalse(Nit::isValid('1000000000-1'));
    }

    public function test_real_nit_with_wrong_check_digit_is_still_rejected(): void
    {
        $this->assertFalse(Nit::isValid('1234567-8'));
        $this->assertFalse(Nit::isValid('12345678'));
        $this->assertFalse(Nit::isValid('1234567890-1'));
    }

    public function test_issuer_with_demo_nit_is_constructed(): void
    {
        $issuer = new Issuer(
            taxId: '1000000000K',
            legalName: 'Emisor de demostración',
            tradeName: 'Demo',
            establishmentCode: '1',
            address: new Address('Ciudad', 'Guatemala', 'Guatemala'),
            vatAffiliation: VatAffiliation::General,
        );

        $this->assertSame('1000000000K', $issuer->taxId);
    }

    public function test_issuer_with_real_invalid_nit_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        new Issuer(
            taxId: '1234567-8',
            legalName: 'Emisor',
            tradeName: 'Emisor',
            establishmentCode: '1',
            address: new Address('Ciudad', 'Guatemala', 'Guatemala'),
            vatAffiliation: VatAffiliation::General,
        );
    }
}
