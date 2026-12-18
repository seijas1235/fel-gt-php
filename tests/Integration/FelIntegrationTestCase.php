<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Orchestra\Testbench\TestCase;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\FelGtServiceProvider;
use Technovation\FelGt\Support\IdempotencyKey;
use Technovation\FelGt\Tests\Unit\Drivers\Infile\InfileFixtures;

/**
 * Base de las pruebas de integracion opt-in. Se omiten si faltan variables de entorno; nunca llevan
 * credenciales en el repositorio. Usar solo credenciales de AMBIENTE DE PRUEBAS del certificador.
 */
abstract class FelIntegrationTestCase extends TestCase
{
    /**
     * @param \Illuminate\Foundation\Application $app
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [FelGtServiceProvider::class];
    }

    /**
     * Lee las variables indicadas. Si falta alguna, la prueba se omite y se nombran solo las variables.
     *
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    protected function requireEnvironment(array $names): array
    {
        $values = [];
        $missing = [];

        foreach ($names as $name) {
            $value = getenv($name);

            if (!is_string($value) || trim($value) === '') {
                $missing[] = $name;

                continue;
            }

            $values[$name] = trim($value);
        }

        if ($missing !== []) {
            $this->markTestSkipped('Prueba de integracion omitida. Faltan variables: ' . implode(', ', $missing) . '.');
        }

        return $values;
    }

    protected function optionalEnvironment(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * FACT de prueba con datos ficticios y el NIT del emisor de la variable de entorno.
     */
    protected function testInvoice(string $issuerNit, ?string $legalName = null): Document
    {
        $issuer = new Issuer(
            taxId: $issuerNit,
            legalName: $legalName ?? 'EMISOR FICTICIO SOCIEDAD ANONIMA',
            tradeName: 'EMISOR FICTICIO',
            establishmentCode: '1',
            address: new Address('Calle ficticia 1-23', 'Municipio ficticio', 'Departamento ficticio', '01001'),
            vatAffiliation: VatAffiliation::General,
        );

        return InfileFixtures::document([
            'issuer' => $issuer,
            'issuedAt' => new DateTimeImmutable('now', new DateTimeZone('America/Guatemala')),
            'reference' => new IdempotencyKey('IT-' . bin2hex(random_bytes(8))),
        ]);
    }
}
