<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\ResolvedIssuer;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ConfigurationException;
use Technovation\FelGt\Support\ConfigIssuerResolver;

final class ConfigIssuerResolverTest extends TestCase
{
    private const SECRET = 'SECRETO-FICTICIO-987';

    public function test_infile_issuer_is_built_from_the_single_issuer_values(): void
    {
        $resolved = (new ConfigIssuerResolver($this->infileConfig()))->resolve('cualquier-clave');

        $this->assertInstanceOf(ResolvedIssuer::class, $resolved);
        $this->assertSame('1234567-9', $resolved->issuer->taxId);
        $this->assertSame('EMISOR FICTICIO SOCIEDAD ANONIMA', $resolved->issuer->legalName);
        $this->assertSame(VatAffiliation::General, $resolved->issuer->vatAffiliation);
        $this->assertSame('Calle ficticia 1-23', $resolved->issuer->address->line);
        $this->assertSame('infile', $resolved->credentials->driver());
        $this->assertInstanceOf(InfileCredentials::class, $resolved->credentials);
        $this->assertSame(Environment::Production, $resolved->credentials->environment());
        $this->assertNull($resolved->credentials->baseUrl);
    }

    public function test_digifact_issuer_uses_the_password_and_the_issuer_nit(): void
    {
        $config = $this->infileConfig(['driver' => 'digifact', 'password' => self::SECRET, 'environment' => '']);

        $resolved = (new ConfigIssuerResolver($config))->resolve();

        $this->assertInstanceOf(DigifactCredentials::class, $resolved->credentials);
        $this->assertSame('digifact', $resolved->credentials->driver());
        $this->assertSame(Environment::Test, $resolved->credentials->environment());
    }

    public function test_the_issuer_key_is_ignored_because_there_is_only_one_issuer(): void
    {
        $resolver = new ConfigIssuerResolver($this->infileConfig());

        $this->assertSame(
            $resolver->resolve('10')->issuer->taxId,
            $resolver->resolve('20')->issuer->taxId,
        );
    }

    public function test_optional_base_url_is_passed_to_the_credentials(): void
    {
        $resolved = (new ConfigIssuerResolver($this->infileConfig(['base_url' => 'https://infile-produccion.invalid'])))->resolve();

        $this->assertSame('https://infile-produccion.invalid', $resolved->credentials->baseUrl);
    }

    public function test_missing_fields_are_named_without_showing_any_value(): void
    {
        $config = $this->infileConfig(['signing_key' => '', 'legal_name' => '']);

        try {
            (new ConfigIssuerResolver($config))->resolve();
            $this->fail('Se esperaba ConfigurationException.');
        } catch (ConfigurationException $exception) {
            $this->assertStringContainsString('signing_key: obligatorio', $exception->getMessage());
            $this->assertStringContainsString('legal_name: obligatorio', $exception->getMessage());
            $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());
        }
    }

    public function test_an_empty_config_fails_asking_for_the_driver(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('/driver: obligatorio/');

        (new ConfigIssuerResolver([]))->resolve();
    }

    public function test_unknown_driver_is_rejected(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('/driver: debe ser infile o digifact/');

        (new ConfigIssuerResolver($this->infileConfig(['driver' => 'otro'])))->resolve();
    }

    public function test_invalid_environment_and_vat_affiliation_are_rejected(): void
    {
        foreach ([['environment' => 'staging'], ['vat_affiliation' => 'XYZ']] as $override) {
            try {
                (new ConfigIssuerResolver($this->infileConfig($override)))->resolve();
                $this->fail('Se esperaba ConfigurationException para ' . array_key_first($override));
            } catch (ConfigurationException $exception) {
                $this->assertStringContainsString(array_key_first($override) . ':', $exception->getMessage());
                $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());
            }
        }
    }

    public function test_invalid_nit_is_reported_by_the_issuer_validation(): void
    {
        $this->expectException(\Technovation\FelGt\Exceptions\ValidationException::class);

        (new ConfigIssuerResolver($this->infileConfig(['tax_id' => '1234567-0'])))->resolve();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function infileConfig(array $overrides = []): array
    {
        return array_replace_recursive([
            'driver' => 'infile',
            'environment' => 'produccion',
            'tax_id' => '1234567-9',
            'legal_name' => 'EMISOR FICTICIO SOCIEDAD ANONIMA',
            'trade_name' => 'EMISOR FICTICIO',
            'establishment_code' => '1',
            'vat_affiliation' => 'GEN',
            'email' => 'emisor@example.test',
            'address' => [
                'line' => 'Calle ficticia 1-23',
                'municipality' => 'Municipio ficticio',
                'department' => 'Departamento ficticio',
                'postal_code' => '01001',
            ],
            'base_url' => null,
            'user' => 'USUARIO-FICTICIO',
            'password' => self::SECRET,
            'signing_key' => self::SECRET,
            'api_key' => self::SECRET,
            'identifier' => 'IDENT-FICTICIO',
        ], $overrides);
    }
}
