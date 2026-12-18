<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\FelGtManager;

/**
 * Certifica una FACT de prueba en el ambiente de pruebas de Digifact y la anula.
 *
 * Variables requeridas: FEL_GT_INTEGRATION_DIGIFACT_NIT, _USER y _PASSWORD. Opcional:
 * FEL_GT_INTEGRATION_DIGIFACT_BASE_URL (si no, la URL oficial de pruebas de config/fel-gt.php).
 * La anulación mediante CancelFelGT sigue pendiente de confirmación con un emisor de pruebas.
 */
final class DigifactIntegrationTest extends FelIntegrationTestCase
{
    public function test_certifies_a_test_invoice_and_voids_it(): void
    {
        $env = $this->requireEnvironment([
            'FEL_GT_INTEGRATION_DIGIFACT_NIT',
            'FEL_GT_INTEGRATION_DIGIFACT_USER',
            'FEL_GT_INTEGRATION_DIGIFACT_PASSWORD',
        ]);

        $credentials = new DigifactCredentials(
            taxId: $env['FEL_GT_INTEGRATION_DIGIFACT_NIT'],
            user: $env['FEL_GT_INTEGRATION_DIGIFACT_USER'],
            password: $env['FEL_GT_INTEGRATION_DIGIFACT_PASSWORD'],
            environment: Environment::Test,
            baseUrl: $this->optionalEnvironment('FEL_GT_INTEGRATION_DIGIFACT_BASE_URL'),
        );

        $nit = $env['FEL_GT_INTEGRATION_DIGIFACT_NIT'];
        $document = $this->testInvoice($nit, $this->optionalEnvironment('FEL_GT_INTEGRATION_ISSUER_NAME'));
        $driver = $this->app->make(FelGtManager::class)->driver('digifact');

        $issued = $driver->issue($document, $credentials);

        $this->assertTrue($issued->success);
        $this->assertNotSame('', $issued->uuid);

        $voided = $driver->void(new VoidRequest(
            uuid: $issued->uuid,
            reason: 'Anulacion de prueba con datos ficticios',
            date: new DateTimeImmutable('now', new DateTimeZone('America/Guatemala')),
            issuerTaxId: $nit,
            originIssuedAt: $document->issuedAt,
        ), $credentials);

        $this->assertTrue($voided->confirmed);
    }
}
