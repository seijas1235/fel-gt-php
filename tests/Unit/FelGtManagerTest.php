<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\ResolvedIssuer;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ConfigurationException;
use Technovation\FelGt\FelGtManager;
use Technovation\FelGt\Testing\FakeProvider;

final class FelGtManagerTest extends TestCase
{
    public function test_unknown_driver_is_a_configuration_error(): void
    {
        $manager = new FelGtManager('infile');

        $this->expectException(ConfigurationException::class);

        $manager->driver();
    }

    public function test_registered_driver_is_resolved_once_and_default_is_used(): void
    {
        $manager = new FelGtManager('fake');
        $manager->extend('fake', static fn (): FakeProvider => new FakeProvider());

        $this->assertTrue($manager->hasDriver('fake'));
        $this->assertSame($manager->driver(), $manager->driver('fake'));
        $this->assertInstanceOf(FakeProvider::class, $manager->driver());
    }

    public function test_factory_must_return_a_provider(): void
    {
        $manager = new FelGtManager('bad');
        $manager->extend('bad', static fn (): object => new \stdClass());

        $this->expectException(ConfigurationException::class);

        $manager->driver();
    }

    public function test_issuer_resolver_returns_issuer_and_credentials_per_key(): void
    {
        $manager = new FelGtManager();
        $manager->resolveIssuerUsing(fn (string $key): array => [
            $this->issuer('EMPRESA ' . $key),
            new InfileCredentials('usuario-' . $key, 'llave-' . $key, 'api-' . $key, 'id-' . $key),
        ]);

        $first = $manager->resolveIssuer('10');
        $second = $manager->resolveIssuer('20');

        $this->assertInstanceOf(ResolvedIssuer::class, $first);
        $this->assertSame('EMPRESA 10', $first->issuer->legalName);
        $this->assertSame('EMPRESA 20', $second->issuer->legalName);
        $this->assertNotSame($first->credentials, $second->credentials);
    }

    public function test_issuer_resolver_must_be_registered_and_well_shaped(): void
    {
        $manager = new FelGtManager();

        try {
            $manager->resolveIssuer('10');
            $this->fail('Se esperaba ConfigurationException sin resolver.');
        } catch (ConfigurationException) {
            $this->addToAssertionCount(1);
        }

        $manager->resolveIssuerUsing(fn (string $key): array => ['solo-uno']);

        $this->expectException(ConfigurationException::class);

        $manager->resolveIssuer('10');
    }

    private function issuer(string $legalName): Issuer
    {
        return new Issuer(
            taxId: '1234567-9',
            legalName: $legalName,
            tradeName: 'COMERCIAL FICTICIA',
            establishmentCode: '1',
            address: new Address('Calle ficticia 1', 'Municipio ficticio', 'Departamento ficticio'),
            vatAffiliation: VatAffiliation::General,
        );
    }
}
